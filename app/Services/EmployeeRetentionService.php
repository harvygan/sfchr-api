<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionService
{
    public function __construct(private readonly RetentionScheduleCalculator $scheduleCalculator)
    {
    }

    public function currentBalance(int $employeeId): float
    {
        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->sum('amount'), 2);
    }

    public function activeSetting(int $employeeId): ?EmployeeRetentionSetting
    {
        return $this->activeSettings($employeeId)->first();
    }

    public function activeSettings(int $employeeId)
    {
        return EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->with(['retentionRequest', 'stopRequest', 'schedules'])
            ->orderBy('id')
            ->get();
    }

    public function withdrawableSources(int $employeeId)
    {
        $relations = [
            'retentionRequest.periodSelections',
            'periodSelections',
            'schedules',
            'transactions',
        ];
        if (Schema::hasTable('employee_retention_withdrawal_requests')
            && Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            $relations['withdrawalRequests'] = fn ($query) => $query
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_RELEASED)
                ->orderByDesc('released_at')
                ->orderByDesc('id');
        }

        $settings = EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', [
                EmployeeRetentionSetting::STATUS_ACTIVE,
                EmployeeRetentionSetting::STATUS_COMPLETED,
                EmployeeRetentionSetting::STATUS_STOPPED,
                EmployeeRetentionSetting::STATUS_ENDED,
            ])
            ->with($relations)
            ->orderBy('id')
            ->get();

        $globalBalance = $this->currentBalance($employeeId);
        $hasLinkedTransactions = EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->whereNotNull('retention_setting_id')
            ->exists();

        $sources = $settings->filter(function (EmployeeRetentionSetting $setting): bool {
            $realized = $setting->transactions->isNotEmpty()
                || $setting->schedules->isNotEmpty()
                || $setting->started_at !== null;

            return $realized && $this->sourceBalance($setting) > 0;
        })->values();

        // Legacy unlinked transactions can only be assigned safely when there
        // are no modern linked transactions and exactly one realized source.
        if ($sources->isEmpty() && !$hasLinkedTransactions && $globalBalance > 0 && $settings->count() === 1) {
            $setting = $settings->first();
            if ($setting) {
                $setting->setAttribute('source_balance', $globalBalance);
                $sources = collect([$setting]);
            }
        }

        $sources->each(function (EmployeeRetentionSetting $setting): void {
            if (!$setting->hasAttribute('source_balance')) {
                $setting->setAttribute('source_balance', $this->sourceBalance($setting));
            }
        });

        return $sources;
    }

    public function sourceBalance(EmployeeRetentionSetting|int $setting): float
    {
        if (is_int($setting)) {
            return round((float) EmployeeRetentionTransaction::query()
                ->where('retention_setting_id', $setting)
                ->sum('amount'), 2);
        }

        if ($setting->relationLoaded('transactions')) {
            return round((float) $setting->transactions->sum('amount'), 2);
        }

        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $setting->employee_id)
            ->where('retention_setting_id', (int) $setting->id)
            ->sum('amount'), 2);
    }

    public function sourceBalanceForUpdate(int $employeeId, int $settingId): float
    {
        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->where('retention_setting_id', $settingId)
            ->lockForUpdate()
            ->sum('amount'), 2);
    }

    public function explicitEndWithdrawal(EmployeeRetentionSetting $setting): ?EmployeeRetentionWithdrawalRequest
    {
        if (!Schema::hasTable('employee_retention_withdrawal_requests')
            || !Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            return null;
        }

        $withdrawals = $setting->relationLoaded('withdrawalRequests')
            ? $setting->getRelation('withdrawalRequests')
            : $setting->withdrawalRequests()
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_RELEASED)
                ->orderByDesc('released_at')
                ->orderByDesc('id')
                ->get();

        return $withdrawals
            ->filter(fn (EmployeeRetentionWithdrawalRequest $withdrawal): bool =>
                $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_RELEASED
                && $withdrawal->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION
            )
            ->sortByDesc(fn (EmployeeRetentionWithdrawalRequest $withdrawal) =>
                optional($withdrawal->released_at)->timestamp ?? (int) $withdrawal->id
            )
            ->first();
    }

    public function isExplicitlyEnded(EmployeeRetentionSetting $setting): bool
    {
        return $setting->status === EmployeeRetentionSetting::STATUS_ENDED
            || $this->explicitEndWithdrawal($setting) !== null;
    }

    public function canChooseWithdrawalOutcome(EmployeeRetentionSetting $setting): bool
    {
        // Continue/End only make sense while payroll can still collect this
        // authorization. Completed, stopped, and explicitly ended sources
        // remain withdrawable, but only through the neutral balance-only path.
        return $setting->isPayrollCollectible();
    }

    public function effectiveEndSchedule(
        EmployeeRetentionSetting $setting,
        ?EmployeeRetentionWithdrawalRequest $withdrawal = null
    ): ?EmployeeRetentionSchedule {
        $withdrawal ??= $this->explicitEndWithdrawal($setting);
        $effectiveEndDate = $withdrawal?->effective_retention_end_date?->toDateString();
        if (!$effectiveEndDate && $setting->status === EmployeeRetentionSetting::STATUS_ENDED) {
            $effectiveEndDate = $setting->ended_at?->toDateString();
        }
        if (!$effectiveEndDate) {
            return null;
        }

        $coverageType = $this->coverageType($setting);
        $schedules = $setting->relationLoaded('schedules')
            ? $setting->schedules
            : $setting->schedules()->orderBy('installment_sequence')->get();

        return $this->scheduleForEffectiveEndDate(
            $setting,
            $effectiveEndDate,
            $schedules,
            $coverageType
        );
    }

    public function scheduleForEffectiveEndDate(
        EmployeeRetentionSetting $setting,
        ?string $effectiveEndDate,
        $schedules = null,
        ?string $coverageType = null
    ): ?EmployeeRetentionSchedule {
        if (!$effectiveEndDate) {
            return null;
        }

        $coverageType ??= $this->coverageType($setting);
        $schedules ??= $setting->relationLoaded('schedules')
            ? $setting->schedules
            : $setting->schedules()->orderBy('installment_sequence')->get();

        return collect($schedules)->first(fn (EmployeeRetentionSchedule $schedule): bool =>
            $this->scheduleCalculator->periodDate(
                (int) $schedule->payroll_year,
                (int) $schedule->payroll_month,
                (int) $schedule->payroll_period,
                (string) ($schedule->payroll_coverage_type ?: $coverageType)
            ) === $effectiveEndDate
        );
    }

    public function isScheduleCollectible(
        EmployeeRetentionSetting $setting,
        EmployeeRetentionSchedule $schedule
    ): bool {
        if (!in_array($schedule->status, [
                EmployeeRetentionSchedule::STATUS_PENDING,
                EmployeeRetentionSchedule::STATUS_REVERSED,
            ], true)) {
            return false;
        }

        if ($this->isExplicitlyEnded($setting)) {
            // A newly released End Retention moves the setting to `ended`.
            // Legacy rows may still say `active` while their released End
            // Retention history establishes the same boundary. In either
            // representation, only an installment strictly before that
            // boundary can still be collected.
            if (!in_array($setting->status, [
                EmployeeRetentionSetting::STATUS_ACTIVE,
                EmployeeRetentionSetting::STATUS_ENDED,
            ], true)) {
                return false;
            }

            $effectiveSchedule = $this->effectiveEndSchedule($setting);
            if ($effectiveSchedule) {
                return (int) $schedule->installment_sequence < (int) $effectiveSchedule->installment_sequence;
            }

            $scheduleDate = $this->scheduleCalculator->periodDate(
                (int) $schedule->payroll_year,
                (int) $schedule->payroll_month,
                (int) $schedule->payroll_period,
                (string) ($schedule->payroll_coverage_type ?: $this->coverageType($setting))
            );

            return $scheduleDate !== null
                && ($setting->ended_at === null || $scheduleDate < $setting->ended_at->toDateString());
        }

        return $setting->status === EmployeeRetentionSetting::STATUS_ACTIVE
            && $setting->ended_at === null;
    }

    private function coverageType(EmployeeRetentionSetting $setting): string
    {
        return (string) ($setting->retentionRequest?->payroll_coverage_type
            ?: ($setting->payroll_coverage_type
                ?: ($setting->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')));
    }

    public function createWithdrawalRequest(
        int $employeeId,
        float $amount,
        ?string $reason,
        ?int $actorUserId = null,
        ?string $withdrawalType = null,
        ?int $operationsManagerEmployeeId = null,
        ?string $effectiveRetentionEndDate = null,
        ?string $snapshotDeductionStartDate = null,
        ?string $snapshotDeductionEndDate = null,
        ?int $snapshotStartYear = null,
        ?int $snapshotStartMonth = null,
        ?int $snapshotStartPayPeriod = null,
        ?int $snapshotEndYear = null,
        ?int $snapshotEndMonth = null,
        ?int $snapshotEndPayPeriod = null,
        ?int $retentionSettingId = null
    ): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'requested_amount' => 'Requested amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($employeeId, $amount, $reason, $withdrawalType, $operationsManagerEmployeeId, $effectiveRetentionEndDate, $snapshotDeductionStartDate, $snapshotDeductionEndDate, $snapshotStartYear, $snapshotStartMonth, $snapshotStartPayPeriod, $snapshotEndYear, $snapshotEndMonth, $snapshotEndPayPeriod, $retentionSettingId) {
            $pendingExists = EmployeeRetentionWithdrawalRequest::query()
                ->where('employee_id', $employeeId)
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();

            if ($pendingExists) {
                throw ValidationException::withMessages([
                    'requested_amount' => 'You already have a pending retention withdrawal request.',
                ]);
            }

            $balance = $this->currentBalanceForUpdate($employeeId);
            $selectedBalance = $balance;
            $setting = null;

            if ($retentionSettingId) {
                if (!Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
                    throw ValidationException::withMessages([
                        'retention_setting_id' => 'This retention source requires the current withdrawal workflow schema.',
                    ]);
                }

                $setting = EmployeeRetentionSetting::query()
                    ->with(['retentionRequest', 'schedules', 'withdrawalRequests'])
                    ->whereKey($retentionSettingId)
                    ->where('employee_id', $employeeId)
                    ->lockForUpdate()
                    ->first();

                if (!$setting) {
                    throw ValidationException::withMessages([
                        'retention_setting_id' => 'The selected retention source was not found.',
                    ]);
                }

                $selectedBalance = $this->sourceBalanceForUpdate($employeeId, (int) $setting->id);
                $hasLinkedTransactions = EmployeeRetentionTransaction::query()
                    ->where('employee_id', $employeeId)
                    ->whereNotNull('retention_setting_id')
                    ->exists();

                if ($selectedBalance <= 0 && !$hasLinkedTransactions) {
                    $realizedCount = EmployeeRetentionSetting::query()
                        ->where('employee_id', $employeeId)
                        ->where(function ($query): void {
                            $query->whereNotNull('started_at')
                                ->orWhereHas('transactions');
                        })
                        ->count();

                    if ($realizedCount === 1) {
                        $selectedBalance = $balance;
                    }
                }

                $canChooseOutcome = $this->canChooseWithdrawalOutcome($setting);
                if (!$canChooseOutcome) {
                    if ($withdrawalType !== EmployeeRetentionWithdrawalRequest::TYPE_BALANCE_ONLY) {
                        throw ValidationException::withMessages([
                            'withdrawal_type' => 'This retention is no longer payroll-collectible. Only a remaining-balance withdrawal is allowed.',
                        ]);
                    }
                    if ($effectiveRetentionEndDate !== null) {
                        throw ValidationException::withMessages([
                            'effective_retention_end_date' => 'A non-collectible retention cannot receive another effective end period.',
                        ]);
                    }
                } elseif (!in_array($withdrawalType, [
                    EmployeeRetentionWithdrawalRequest::TYPE_CONTINUE_RETENTION,
                    EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION,
                ], true)) {
                    throw ValidationException::withMessages([
                        'withdrawal_type' => 'Choose Continue Retention or End Retention for this source.',
                    ]);
                } elseif ($withdrawalType === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION) {
                    $effectiveSchedule = $effectiveRetentionEndDate
                        ? $this->scheduleForEffectiveEndDate($setting, $effectiveRetentionEndDate)
                        : null;
                    if (!$effectiveSchedule
                        || !in_array($effectiveSchedule->status, [
                            EmployeeRetentionSchedule::STATUS_PENDING,
                            EmployeeRetentionSchedule::STATUS_REVERSED,
                        ], true)) {
                        throw ValidationException::withMessages([
                            'effective_retention_end_date' => 'Choose a valid canonical effective end period for this retention.',
                        ]);
                    }
                } elseif ($effectiveRetentionEndDate !== null) {
                    throw ValidationException::withMessages([
                        'effective_retention_end_date' => 'Continue Retention cannot include an effective end period.',
                    ]);
                }
            } elseif ($withdrawalType !== null) {
                throw ValidationException::withMessages([
                    'retention_setting_id' => 'A retention source is required for this withdrawal.',
                ]);
            }

            if ($amount > $selectedBalance) {
                throw ValidationException::withMessages([
                    'requested_amount' => $retentionSettingId
                        ? 'Requested amount cannot exceed the selected retention balance.'
                        : 'Requested amount cannot exceed your current retention balance.',
                ]);
            }

            $subjectEmployee = EmployeeModel::query()
                ->whereKey($employeeId)
                ->lockForUpdate()
                ->first();
            $subjectEmployee?->loadMissing('branchDetail');
            $withdrawalAttributes = [
                'employee_id' => $employeeId,
                'retention_setting_id' => $retentionSettingId,
                'requested_amount' => $amount,
                'current_balance_at_request' => $selectedBalance,
                'withdrawal_type' => $withdrawalType,
                'effective_retention_end_date' => $effectiveRetentionEndDate,
                'operations_manager_employee_id' => $operationsManagerEmployeeId,
                'operations_manager_status' => $operationsManagerEmployeeId
                    ? EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING
                    : null,
                'snapshot_deduction_start_date' => $snapshotDeductionStartDate,
                'snapshot_deduction_end_date' => $snapshotDeductionEndDate,
                'snapshot_start_year' => $snapshotStartYear,
                'snapshot_start_month' => $snapshotStartMonth,
                'snapshot_start_pay_period' => $snapshotStartPayPeriod,
                'snapshot_end_year' => $snapshotEndYear,
                'snapshot_end_month' => $snapshotEndMonth,
                'snapshot_end_pay_period' => $snapshotEndPayPeriod,
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_PENDING,
                'request_reason' => filled($reason) ? trim((string) $reason) : null,
            ];
            if (Schema::hasColumn('employee_retention_withdrawal_requests', 'branch_id_at_filing')) {
                $branchIdAtFiling = $subjectEmployee?->branchDetail?->getKey();
                $withdrawalAttributes['branch_id_at_filing'] = $branchIdAtFiling === null
                    ? null
                    : (int) $branchIdAtFiling;
            }

            return EmployeeRetentionWithdrawalRequest::create($withdrawalAttributes);
        });
    }

    public function approveWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Only pending retention withdrawal requests can be approved.',
                ]);
            }

            if (
                $locked->operations_manager_employee_id
                && $locked->operations_manager_status !== EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Operations Manager approval is required before HR/Payroll approval.',
                ]);
            }

            $balance = $this->currentBalanceForUpdate((int) $locked->employee_id);
            $setting = $this->lockedSettingForWithdrawal($locked);
            $this->assertWithdrawalTypeForSetting($locked, $setting);
            $selectedBalance = $this->selectedBalanceForUpdate($locked, $balance);
            if ((float) $locked->requested_amount > $selectedBalance) {
                throw ValidationException::withMessages([
                    'request' => 'The selected retention no longer has enough balance for this request.',
                ]);
            }

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_APPROVED,
                'approved_by' => $actorUserId,
                'approved_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function rejectWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, string $reason, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $reason, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Only pending retention withdrawal requests can be disapproved.',
                ]);
            }

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_REJECTED,
                'rejection_reason' => trim($reason),
                'approved_by' => $actorUserId,
                'approved_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function releaseWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === EmployeeRetentionWithdrawalRequest::STATUS_RELEASED) {
                return $locked->fresh();
            }

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'request' => 'Only approved retention withdrawal requests can be released.',
                ]);
            }

            $setting = $this->lockedSettingForWithdrawal($locked);
            $this->assertWithdrawalTypeForSetting($locked, $setting);
            $schedules = $setting
                ? $setting->schedules()->orderBy('installment_sequence')->lockForUpdate()->get()
                : collect();
            if ($setting) {
                $setting->setRelation('schedules', $schedules);
            }

            $effectiveEndSchedule = null;
            if ($locked->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION) {
                $effectiveEndSchedule = $this->effectiveEndSchedule($setting, $locked);
                if (!$effectiveEndSchedule) {
                    throw ValidationException::withMessages([
                        'request' => 'The selected effective end period no longer matches the canonical retention schedule.',
                    ]);
                }

                $postedAtOrAfterBoundary = $schedules->contains(fn (EmployeeRetentionSchedule $schedule): bool =>
                    (int) $schedule->installment_sequence >= (int) $effectiveEndSchedule->installment_sequence
                    && $schedule->status === EmployeeRetentionSchedule::STATUS_DEDUCTED
                );
                if ($postedAtOrAfterBoundary) {
                    throw ValidationException::withMessages([
                        'request' => 'The selected effective end period or a later retention period has already been posted. Payroll correction is required before this withdrawal can end the retention.',
                    ]);
                }
            }

            $balance = $this->currentBalanceForUpdate((int) $locked->employee_id);
            $selectedBalance = $this->selectedBalanceForUpdate($locked, $balance);
            if ((float) $locked->requested_amount > $selectedBalance) {
                throw ValidationException::withMessages([
                    'request' => 'The selected retention no longer has enough balance for release.',
                ]);
            }

            $withdrawalTransaction = EmployeeRetentionTransaction::query()
                ->where('withdrawal_request_id', (int) $locked->id)
                ->where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)
                ->lockForUpdate()
                ->first();

            if (!$withdrawalTransaction) {
                $withdrawalTransaction = $this->createTransaction(
                    employeeId: (int) $locked->employee_id,
                    type: EmployeeRetentionTransaction::TYPE_WITHDRAWAL,
                    amount: -1 * round((float) $locked->requested_amount, 2),
                    remarks: 'Released retention withdrawal request #' . $locked->id . '.',
                    sourceType: 'retention_withdrawal',
                    referenceNo: (string) $locked->id,
                    withdrawalRequestId: (int) $locked->id,
                    actorUserId: $actorUserId,
                    retentionSettingId: $locked->retention_setting_id
                );
            }

            if ($locked->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION && $setting && $effectiveEndSchedule) {
                $setting->update([
                    'status' => EmployeeRetentionSetting::STATUS_ENDED,
                    'ended_at' => $locked->effective_retention_end_date->toDateString() . ' 23:59:59',
                    'updated_by' => $actorUserId,
                ]);

                $schedules
                    ->filter(fn (EmployeeRetentionSchedule $schedule): bool =>
                        (int) $schedule->installment_sequence >= (int) $effectiveEndSchedule->installment_sequence
                        && in_array($schedule->status, [
                            EmployeeRetentionSchedule::STATUS_PENDING,
                            EmployeeRetentionSchedule::STATUS_REVERSED,
                        ], true)
                    )
                    ->each(fn (EmployeeRetentionSchedule $schedule) => $schedule->update([
                        'status' => EmployeeRetentionSchedule::STATUS_CANCELLED,
                    ]));

                if ($setting->retention_request_id) {
                    EmployeeRetentionRequestHistory::create([
                        'employee_retention_request_id' => (int) $setting->retention_request_id,
                        'employee_id' => (int) $setting->employee_id,
                        'action' => 'withdrawal_end_retention_released',
                        'description' => sprintf(
                            'End Retention released for setting %d at the canonical effective period %s.',
                            (int) $setting->id,
                            $this->scheduleCalculator->periodLabel(
                                (int) $effectiveEndSchedule->payroll_year,
                                (int) $effectiveEndSchedule->payroll_month,
                                (int) $effectiveEndSchedule->payroll_period,
                                (string) ($effectiveEndSchedule->payroll_coverage_type ?: 'cutoff')
                            )
                        ),
                        'new_values' => [
                            'withdrawal_request_id' => (int) $locked->id,
                            'retention_setting_id' => (int) $setting->id,
                            'effective_schedule_id' => (int) $effectiveEndSchedule->id,
                            'effective_end_date' => $locked->effective_retention_end_date->toDateString(),
                        ],
                        'actor_user_id' => $actorUserId,
                        'created_at' => now(),
                    ]);
                }
            }

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_RELEASED,
                'released_by' => $actorUserId,
                'released_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function createTransaction(
        int $employeeId,
        string $type,
        float $amount,
        ?string $remarks = null,
        ?string $sourceType = null,
        ?string $referenceNo = null,
        ?int $withdrawalRequestId = null,
        ?int $payrollMonth = null,
        ?int $payrollYear = null,
        ?int $payrollPeriod = null,
        ?int $actorUserId = null,
        ?int $retentionSettingId = null,
        ?int $retentionScheduleId = null,
        ?string $payrollRunKey = null,
        ?string $payrollCoverageType = null,
        ?string $payrollCoverageFrom = null,
        ?string $payrollCoverageTo = null
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);
        $runningBalance = round($this->currentBalanceForUpdate($employeeId) + $amount, 2);

        return EmployeeRetentionTransaction::create([
            'employee_id' => $employeeId,
            'retention_setting_id' => $retentionSettingId,
            'employee_retention_schedule_id' => $retentionScheduleId,
            'withdrawal_request_id' => $withdrawalRequestId,
            'payroll_month' => $payrollMonth,
            'payroll_year' => $payrollYear,
            'payroll_period' => $payrollPeriod,
            'payroll_run_key' => $payrollRunKey,
            'payroll_coverage_type' => $payrollCoverageType,
            'payroll_coverage_from' => $payrollCoverageFrom,
            'payroll_coverage_to' => $payrollCoverageTo,
            'transaction_type' => $type,
            'amount' => $amount,
            'running_balance' => $runningBalance,
            'remarks' => $remarks,
            'source_type' => $sourceType,
            'reference_no' => $referenceNo,
            'created_by' => $actorUserId,
        ]);
    }

    private function currentBalanceForUpdate(int $employeeId): float
    {
        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->lockForUpdate()
            ->sum('amount'), 2);
    }

    private function selectedBalanceForUpdate(EmployeeRetentionWithdrawalRequest $withdrawal, float $globalBalance): float
    {
        if (!$withdrawal->retention_setting_id) {
            return $globalBalance;
        }

        $setting = EmployeeRetentionSetting::query()
            ->whereKey((int) $withdrawal->retention_setting_id)
            ->where('employee_id', (int) $withdrawal->employee_id)
            ->lockForUpdate()
            ->first();

        if (!$setting) {
            return 0.0;
        }

        $selectedBalance = $this->sourceBalanceForUpdate(
            (int) $withdrawal->employee_id,
            (int) $withdrawal->retention_setting_id
        );
        $hasLinkedTransactions = EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $withdrawal->employee_id)
            ->whereNotNull('retention_setting_id')
            ->exists();

        if ($selectedBalance > 0 || $hasLinkedTransactions) {
            return $selectedBalance;
        }

        $realizedCount = EmployeeRetentionSetting::query()
            ->where('employee_id', (int) $withdrawal->employee_id)
            ->where(function ($query): void {
                $query->whereNotNull('started_at')
                    ->orWhereHas('transactions');
            })
            ->count();

        return $realizedCount === 1 ? $globalBalance : $selectedBalance;
    }

    private function lockedSettingForWithdrawal(EmployeeRetentionWithdrawalRequest $withdrawal): ?EmployeeRetentionSetting
    {
        if (!$withdrawal->retention_setting_id) {
            return null;
        }

        $relations = ['retentionRequest'];
        if (Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            $relations[] = 'withdrawalRequests';
        }

        $setting = EmployeeRetentionSetting::query()
            ->with($relations)
            ->whereKey((int) $withdrawal->retention_setting_id)
            ->where('employee_id', (int) $withdrawal->employee_id)
            ->lockForUpdate()
            ->first();

        if (!$setting) {
            throw ValidationException::withMessages([
                'request' => 'The selected retention source no longer exists.',
            ]);
        }

        return $setting;
    }

    private function assertWithdrawalTypeForSetting(
        EmployeeRetentionWithdrawalRequest $withdrawal,
        ?EmployeeRetentionSetting $setting
    ): void {
        if (!$setting) {
            return;
        }

        if (!$this->canChooseWithdrawalOutcome($setting)) {
            if ($withdrawal->withdrawal_type !== EmployeeRetentionWithdrawalRequest::TYPE_BALANCE_ONLY) {
                throw ValidationException::withMessages([
                    'request' => 'This retention is no longer payroll-collectible and only remaining savings may be withdrawn.',
                ]);
            }
            if ($withdrawal->effective_retention_end_date !== null) {
                throw ValidationException::withMessages([
                    'request' => 'A non-collectible retention cannot receive another end period.',
                ]);
            }
            return;
        }

        if (!in_array($withdrawal->withdrawal_type, [
            EmployeeRetentionWithdrawalRequest::TYPE_CONTINUE_RETENTION,
            EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION,
        ], true)) {
            throw ValidationException::withMessages([
                'request' => 'This retention requires a Continue Retention or End Retention outcome.',
            ]);
        }

        if ($withdrawal->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION) {
            $effectiveSchedule = $withdrawal->effective_retention_end_date
                ? $this->scheduleForEffectiveEndDate(
                    $setting,
                    $withdrawal->effective_retention_end_date->toDateString()
                )
                : null;
            if (!$effectiveSchedule
                || !in_array($effectiveSchedule->status, [
                    EmployeeRetentionSchedule::STATUS_PENDING,
                    EmployeeRetentionSchedule::STATUS_REVERSED,
                ], true)) {
                throw ValidationException::withMessages([
                    'request' => 'Choose a valid canonical effective end period for this retention.',
                ]);
            }
        } elseif ($withdrawal->effective_retention_end_date !== null) {
            throw ValidationException::withMessages([
                'request' => 'Continue Retention cannot include an effective end period.',
            ]);
        }
    }
}
