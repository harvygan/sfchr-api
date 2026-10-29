<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\PayrollDeductionArrear;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionScheduleCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeRetentionDeductionService
{
    public const PAYTYPE_RETENTION = 6;
    public const DEDUCTION_CODE = 'RETENTION_SAVINGS';

    public function __construct(
        private readonly EmployeeRetentionService $retentionService
        ,private readonly RetentionScheduleCalculator $scheduleCalculator
    ) {
    }

    public function dueRowsForEmployee(int $employeeId, int $month, int $year, int $period, ?string $coverageTo = null, string $coverageType = 'cutoff', ?float $actualGross = null, array $actualGrossByPeriod = []): array
    {
        $scheduleCoverageType = $coverageType === 'weekly' ? 'weekly' : ($coverageType === 'whole_month' ? 'whole_month' : 'cutoff');
        $combinedRegular = $coverageType === 'cutoff' && $period === 3;
        $schedulePeriods = $coverageType === 'weekly'
            ? (($period >= 1 && $period <= 5) ? [$period + 3] : [])
            : ($coverageType === 'whole_month' && $period === 3 ? [3]
            : ($combinedRegular ? [1, 2, 3] : (in_array($period, [1, 2], true) ? [$period] : [])));
        if ($schedulePeriods === []) return [];
        $deductionId = $this->retentionDeductionId();
        if (!$deductionId) return [];
        $query = EmployeeRetentionSchedule::query()
            ->with(['setting.retentionRequest', 'setting.schedules'])
            ->whereHas('setting', fn ($query) => $query
                ->where('employee_id', $employeeId)
                ->whereIn('status', [
                    EmployeeRetentionSetting::STATUS_ACTIVE,
                    EmployeeRetentionSetting::STATUS_ENDED,
                ]))
            ->where('payroll_year', $year)->where('payroll_month', $month)
            ->whereIn('status', [EmployeeRetentionSchedule::STATUS_PENDING, EmployeeRetentionSchedule::STATUS_REVERSED])
            ->whereIn('payroll_period', $schedulePeriods);
        if (Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type')) {
            $query->where(function ($scope) use ($scheduleCoverageType, $combinedRegular) {
                if ($combinedRegular) {
                    $scope->where(function ($atomic) {
                        $atomic->whereIn('payroll_period', [1, 2])
                            ->where(function ($legacy) {
                                $legacy->where('payroll_coverage_type', 'cutoff')
                                    ->orWhereNull('payroll_coverage_type');
                            });
                    })->orWhere(function ($whole) {
                        $whole->where('payroll_period', 3)
                            ->where('payroll_coverage_type', 'whole_month');
                    });
                    return;
                }

                $scope->where('payroll_coverage_type', $scheduleCoverageType);
                if ($scheduleCoverageType === 'cutoff') $scope->orWhereNull('payroll_coverage_type');
            });
        }

        return $query->get()
            ->filter(fn (EmployeeRetentionSchedule $schedule): bool =>
                $schedule->setting
                && $this->retentionService->isScheduleCollectible($schedule->setting, $schedule)
            )
            ->map(function (EmployeeRetentionSchedule $schedule) use ($deductionId, $employeeId, $month, $year, $period, $coverageType, $coverageTo, $actualGross, $actualGrossByPeriod) {
                $setting = $schedule->setting;
                $atomicPeriod = (int) $schedule->payroll_period;
                $featureCoverageType = (string) ($schedule->payroll_coverage_type ?: 'cutoff');
                $method = (string) ($setting->deduction_method ?: $setting->deduction_type);
                $amount = $method === EmployeeRetentionRequest::TYPE_PERCENTAGE
                    ? round(max(0, (float) ($featureCoverageType === 'whole_month' ? $actualGross : ($actualGrossByPeriod[$atomicPeriod] ?? $actualGross))) * ((float) $setting->deduction_percentage / 100), 2)
                    : round((float) $schedule->scheduled_amount, 2);
                if ($amount <= 0) return null;

                return (object) [
                    'payid' => $deductionId,
                    'amount' => $amount,
                    'setting_id' => (int) $setting->id,
                    'schedule_id' => (int) $schedule->id,
                    'retention_source_type' => 'payroll_deduction',
                    'retention_period' => $atomicPeriod,
                    'payroll_run_key' => $this->payrollReference($employeeId, $month, $year, $period) . ($featureCoverageType === 'whole_month' ? ':whole_month' : ':atomic:' . $atomicPeriod) . ':setting:' . $setting->id,
                    'payroll_coverage_type' => $coverageType,
                    'feature_coverage_type' => $featureCoverageType,
                    'payroll_coverage_to' => $coverageTo,
                ];
            })->filter()->values()->all();
    }

    public function dueRowForEmployee(int $employeeId, int $month, int $year, int $period, ?string $coverageTo = null, string $coverageType = 'cutoff'): ?object
    {
        return $this->dueRowsForEmployee($employeeId, $month, $year, $period, $coverageTo, $coverageType)[0] ?? null;
    }

    public function isArrearCollectible(EmployeeRetentionSetting $setting, EmployeeRetentionSchedule $schedule): bool
    {
        if (!in_array($schedule->status, [
            EmployeeRetentionSchedule::STATUS_PENDING,
            EmployeeRetentionSchedule::STATUS_REVERSED,
        ], true)) {
            return false;
        }

        if ($setting->status === EmployeeRetentionSetting::STATUS_ACTIVE) {
            return $this->retentionService->isScheduleCollectible($setting, $schedule);
        }

        if ($setting->status !== EmployeeRetentionSetting::STATUS_ENDED) {
            return false;
        }

        $effectiveEnd = $this->retentionService->effectiveEndSchedule($setting);

        return $effectiveEnd !== null
            && (int) $schedule->installment_sequence < (int) $effectiveEnd->installment_sequence;
    }

    public function postPayrollDeduction(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        float $amount,
        ?int $actorUserId = null,
        bool $reverseExisting = true
        ,?string $coverageType = null
        ,?string $coverageFrom = null
        ,?string $coverageTo = null
        ,?string $payrollRunKey = null
        ,?int $retentionSettingId = null
        ,?int $retentionScheduleId = null
        ,bool $allowEndedArrear = false
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        return DB::transaction(function () use ($employeeId, $month, $year, $period, $amount, $actorUserId, $reverseExisting, $coverageType, $coverageFrom, $coverageTo, $payrollRunKey, $retentionSettingId, $retentionScheduleId, $allowEndedArrear) {
            if ($reverseExisting) {
                $this->reverseForPayrollScope([$employeeId], $month, $year, $period, $actorUserId);
            }

            if ($retentionScheduleId && $payrollRunKey) {
                $existing = EmployeeRetentionTransaction::query()
                    ->where('employee_retention_schedule_id', $retentionScheduleId)
                    ->where('payroll_run_key', $payrollRunKey)
                    ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
                    ->whereNotExists(function ($query) {
                        $query->select(DB::raw(1))->from('employee_retention_transactions as reversal')
                            ->whereRaw("reversal.reference_no = CONCAT('reversal:', employee_retention_transactions.id)");
                    })->first();
                if ($existing) return $existing;
            }

            $setting = $retentionSettingId
                ? EmployeeRetentionSetting::query()
                    ->with(['retentionRequest'])
                    ->whereKey($retentionSettingId)
                    ->lockForUpdate()
                    ->first()
                : null;
            $schedule = $retentionScheduleId ? EmployeeRetentionSchedule::query()->whereKey($retentionScheduleId)->lockForUpdate()->firstOrFail() : null;
            if ($setting && $schedule && !$this->retentionService->isScheduleCollectible($setting, $schedule)
                && !($allowEndedArrear && $this->isArrearCollectible($setting, $schedule))) {
                throw new \RuntimeException('Retention setting is no longer active.');
            }
            if ($setting && !$schedule && $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                throw new \RuntimeException('Retention setting is no longer active.');
            }
            if ($schedule && !in_array($schedule->status, [EmployeeRetentionSchedule::STATUS_PENDING, EmployeeRetentionSchedule::STATUS_REVERSED], true)) {
                throw new \RuntimeException('Retention cutoff schedule has already been posted.');
            }
            if ($setting && $schedule
                && $setting->status === EmployeeRetentionSetting::STATUS_ACTIVE
                && !$this->retentionService->isScheduleCollectible($setting, $schedule)) {
                throw new \RuntimeException('Retention cutoff schedule is no longer collectible.');
            }
            if ($amount <= 0) throw new \RuntimeException('Retention deduction amount must be positive.');

            $transaction = $this->retentionService->createTransaction(
                employeeId: $employeeId,
                type: EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION,
                amount: $amount,
                remarks: sprintf(
                    'Posted retention savings payroll deduction: month=%02d, year=%04d, period=%d.',
                    $month,
                    $year,
                    $period
                ),
                sourceType: 'payroll',
                referenceNo: $this->payrollReference($employeeId, $month, $year, $period) . ':setting:' . ($retentionSettingId ?: 0),
                payrollMonth: $month,
                payrollYear: $year,
                payrollPeriod: $period,
                actorUserId: $actorUserId
                ,retentionSettingId: $retentionSettingId
                ,retentionScheduleId: $retentionScheduleId
                ,payrollRunKey: $payrollRunKey
                ,payrollCoverageType: $coverageType
                ,payrollCoverageFrom: $coverageFrom
                ,payrollCoverageTo: $coverageTo
            );
            if ($schedule) {
                $schedule->update(['deducted_amount' => $amount, 'status' => EmployeeRetentionSchedule::STATUS_DEDUCTED, 'payroll_run_key' => $payrollRunKey, 'posted_at' => now()]);
            }

            if ($setting && $schedule && $setting->status === EmployeeRetentionSetting::STATUS_ACTIVE) {
                $this->completeNaturallyWhenFinished($setting, $actorUserId);
            }

            return $transaction;
        });
    }

    public function reverseTransactionsByIds(Collection|array $transactionIds, ?int $actorUserId = null, ?string $reversalContext = null): void
    {
        $actorUserId ??= Auth::id();
        $transactionIds = collect($transactionIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($transactionIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($transactionIds, $actorUserId, $reversalContext) {
            $postedRows = EmployeeRetentionTransaction::query()
                ->whereIn('id', $transactionIds->all())
                ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
                ->lockForUpdate()
                ->get();

            foreach ($postedRows as $posted) {
                $reversalReference = 'reversal:' . $posted->id;
                $alreadyReversed = EmployeeRetentionTransaction::query()
                    ->where('transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)
                    ->where('reference_no', $reversalReference)
                    ->exists();

                if ($alreadyReversed) {
                    continue;
                }

                $this->retentionService->createTransaction(
                    employeeId: (int) $posted->employee_id,
                    type: EmployeeRetentionTransaction::TYPE_REVERSAL,
                    amount: -1 * round((float) $posted->amount, 2),
                    remarks: $reversalContext === 'payroll_unrelease'
                        ? sprintf('Reversed retention payroll deduction during payroll unrelease: transaction_id=%d.', (int) $posted->id)
                        : sprintf('Reversed retention payroll deduction during flexible payroll regeneration: transaction_id=%d.', (int) $posted->id),
                    sourceType: $reversalContext === 'payroll_unrelease' ? 'payroll_unrelease' : 'payroll_regeneration',
                    referenceNo: $reversalReference,
                    payrollMonth: (int) $posted->payroll_month,
                    payrollYear: (int) $posted->payroll_year,
                    payrollPeriod: (int) $posted->payroll_period,
                    actorUserId: $actorUserId,
                    retentionSettingId: $posted->retention_setting_id,
                    retentionScheduleId: $posted->employee_retention_schedule_id,
                    payrollRunKey: $posted->payroll_run_key,
                    payrollCoverageType: $posted->payroll_coverage_type,
                    payrollCoverageFrom: $this->dateString($posted->payroll_coverage_from),
                    payrollCoverageTo: $this->dateString($posted->payroll_coverage_to)
                );
                if ($posted->schedule) {
                    $posted->schedule->update(['deducted_amount' => 0, 'status' => EmployeeRetentionSchedule::STATUS_REVERSED, 'payroll_run_key' => null, 'posted_at' => null]);
                    $this->reopenNaturallyCompletedAuthorization($posted->schedule->setting, $actorUserId);
                }
            }
        });
    }

    public function reverseForPayrollRun(string $payrollRunKey, int $employeeId, ?int $actorUserId = null): void
    {
        $payrollRunKey = trim($payrollRunKey);
        if ($payrollRunKey === '') {
            throw new \LogicException('A payroll run key is required to reverse Retention deductions safely.');
        }

        $transactionIds = EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->where('payroll_run_key', $payrollRunKey)
            ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('employee_retention_transactions as reversal')
                    ->where('reversal.transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)
                    ->whereRaw("reversal.reference_no = CONCAT('reversal:', employee_retention_transactions.id)");
            })
            ->lockForUpdate()
            ->pluck('id');

        $this->reverseTransactionsByIds($transactionIds, $actorUserId, 'payroll_unrelease');
    }

    public function reverseForPayrollScope(Collection|array $employeeIds, int $month, int $year, int $period, ?int $actorUserId = null, ?string $payrollRunKey = null): void
    {
        $actorUserId ??= Auth::id();
        $employeeIds = collect($employeeIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($employeeIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($employeeIds, $month, $year, $period, $actorUserId, $payrollRunKey) {
            $postedRows = EmployeeRetentionTransaction::query()
                ->whereIn('employee_id', $employeeIds->all())
                ->when($payrollRunKey !== null, fn ($query) => $query->where('payroll_run_key', $payrollRunKey))
                ->when($payrollRunKey === null, fn ($query) => $query->where('payroll_month', $month)
                    ->where('payroll_year', $year)
                    ->where('payroll_period', $period))
                ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
                ->lockForUpdate()
                ->get();

            foreach ($postedRows as $posted) {
                $reversalReference = 'reversal:' . $posted->id;
                $alreadyReversed = EmployeeRetentionTransaction::query()
                    ->where('transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)
                    ->where('reference_no', $reversalReference)
                    ->exists();

                if ($alreadyReversed) {
                    continue;
                }

                $this->retentionService->createTransaction(
                    employeeId: (int) $posted->employee_id,
                    type: EmployeeRetentionTransaction::TYPE_REVERSAL,
                    amount: -1 * round((float) $posted->amount, 2),
                    remarks: sprintf(
                        'Reversed retention payroll deduction during payroll regeneration: month=%02d, year=%04d, period=%d.',
                        $month,
                        $year,
                        $period
                    ),
                    sourceType: 'payroll_regeneration',
                    referenceNo: $reversalReference,
                    payrollMonth: $month,
                    payrollYear: $year,
                    payrollPeriod: $period,
                    actorUserId: $actorUserId,
                    retentionSettingId: $posted->retention_setting_id,
                    retentionScheduleId: $posted->employee_retention_schedule_id,
                    payrollRunKey: $posted->payroll_run_key,
                    payrollCoverageType: $posted->payroll_coverage_type,
                    payrollCoverageFrom: $this->dateString($posted->payroll_coverage_from),
                    payrollCoverageTo: $this->dateString($posted->payroll_coverage_to)
                );
                if ($posted->schedule) {
                    $posted->schedule->update(['deducted_amount' => 0, 'status' => EmployeeRetentionSchedule::STATUS_REVERSED, 'payroll_run_key' => null, 'posted_at' => null]);
                    $this->reopenNaturallyCompletedAuthorization($posted->schedule->setting, $actorUserId);
                }
            }
        });
    }

    public function retentionDeductionId(): ?int
    {
        $row = DB::table('deduction')
            ->where('code', self::DEDUCTION_CODE)
            ->orWhere('name', 'Retention / Employee Savings')
            ->orderBy('id')
            ->first(['id']);

        return $row ? (int) $row->id : null;
    }

    private function payrollReference(int $employeeId, int $month, int $year, int $period): string
    {
        return sprintf('retention:%d:%04d:%02d:%d', $employeeId, $year, $month, $period);
    }

    private function dateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value;
    }

    private function completeNaturallyWhenFinished(EmployeeRetentionSetting $setting, ?int $actorUserId): void
    {
        if ($setting->schedules()->whereIn('status', [
            EmployeeRetentionSchedule::STATUS_PENDING,
            EmployeeRetentionSchedule::STATUS_REVERSED,
        ])->exists()) {
            return;
        }

        // A completed planned schedule is not sufficient when a protected
        // deduction was deferred. Open arrears remain collectible after the
        // planned end and keep the authorization active.
        if (\Illuminate\Support\Facades\Schema::hasTable('payroll_deduction_arrears')
            && PayrollDeductionArrear::query()
                ->where('source_type', PayrollDeductionArrear::SOURCE_RETENTION)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->whereHas('retentionSchedule', fn ($query) => $query->where('employee_retention_setting_id', $setting->id))
                ->exists()) {
            return;
        }

        $request = $setting->retentionRequest()->lockForUpdate()->first();
        if (!$request || $request->status !== EmployeeRetentionRequest::STATUS_APPROVED) {
            return;
        }

        $completedAt = now();
        $setting->update([
            'status' => EmployeeRetentionSetting::STATUS_COMPLETED,
            'ended_at' => $completedAt,
            'updated_by' => $actorUserId,
        ]);
        $old = $request->getOriginal();
        $request->update([
            'status' => EmployeeRetentionRequest::STATUS_COMPLETED,
            'completed_at' => $completedAt,
        ]);

        EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'action' => 'completed',
            'description' => sprintf(
                'Completed retention request after final scheduled payroll deduction: reference_no=%s.',
                (string) $request->reference_no
            ),
            'old_values' => $old,
            'new_values' => $request->fresh()->toArray(),
            'actor_user_id' => $actorUserId,
            'created_at' => $completedAt,
        ]);
    }

    private function reopenNaturallyCompletedAuthorization(?EmployeeRetentionSetting $setting, ?int $actorUserId): void
    {
        if (!$setting
            || $setting->status !== EmployeeRetentionSetting::STATUS_COMPLETED
            || $setting->isExplicitlyEnded()) {
            return;
        }

        $request = $setting->retentionRequest()->lockForUpdate()->first();
        if (!$request || $request->status !== EmployeeRetentionRequest::STATUS_COMPLETED) {
            return;
        }

        $setting->update([
            'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
            'ended_at' => null,
            'updated_by' => $actorUserId,
        ]);
        $old = $request->getOriginal();
        $request->update([
            'status' => EmployeeRetentionRequest::STATUS_APPROVED,
            'completed_at' => null,
        ]);

        EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'action' => 'completion_reversed',
            'description' => sprintf(
                'Reopened retention request during payroll regeneration: reference_no=%s.',
                (string) $request->reference_no
            ),
            'old_values' => $old,
            'new_values' => $request->fresh()->toArray(),
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
        ]);
    }

}
