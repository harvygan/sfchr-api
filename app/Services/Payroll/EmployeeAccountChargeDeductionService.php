<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\CashAdvance;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\EmployeeAccountChargeService;
use App\Services\CashAdvanceScheduleCalculator;
use App\Services\CashAdvanceAdditionalDeductionResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeAccountChargeDeductionService
{
    public const PAYTYPE_ACCOUNT_CHARGE = 5;

    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService
        ,private readonly CashAdvanceScheduleCalculator $scheduleCalculator
        ,private readonly CashAdvanceAdditionalDeductionResolver $additionalDeductionResolver
    ) {
    }

    public function reverseForPayrollScope(Collection|array $employeeIds, int $month, int $year, int $period, ?int $actorUserId = null): void
    {
        $employeeIds = collect($employeeIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($employeeIds->isEmpty()) {
            return;
        }

        $deductions = EmployeeAccountChargeDeduction::query()
            ->with(['accountCharge', 'schedule'])
            ->whereIn('employee_id', $employeeIds->all())
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->when($period === 3, function ($query): void {
                $query->where(function ($scope): void {
                    $scope->where('payroll_period', 3)
                        ->orWhere(function ($cashAdvance): void {
                            $cashAdvance->whereIn('payroll_period', [1, 2])
                                ->whereHas('accountCharge', fn ($charge) => $charge->whereIn('source_type', [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN]));
                        });
                });
            }, fn ($query) => $query->where('payroll_period', $period))
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->get();

        if ($deductions->isEmpty()) {
            return;
        }

        $chargeIds = [];

        foreach ($deductions as $deduction) {
            $deduction->update([
                'status' => EmployeeAccountChargeDeduction::STATUS_REVERSED,
                'reversed_at' => now(),
            ]);

            if ($deduction->schedule) {
                $this->refreshScheduleFromPostedDeductions($deduction->schedule);
            }

            if ($deduction->accountCharge) {
                $chargeIds[] = (int) $deduction->accountCharge->id;

                $this->accountChargeService->writeHistory(
                    charge: $deduction->accountCharge,
                    cashAdvance: $this->cashAdvanceForCharge($deduction->accountCharge),
                    action: 'payroll_deduction_reversed',
                    description: sprintf(
                        'Reversed payroll deduction during payroll regeneration: charge_id=%d, month=%02d, year=%04d, period=%d, amount=%s.',
                        (int) $deduction->employee_account_charge_id,
                        $month,
                        $year,
                        $period,
                        number_format((float) $deduction->amount, 2, '.', '')
                    ),
                    oldValues: null,
                    newValues: $deduction->fresh()->toArray(),
                    actorUserId: $actorUserId
                );
            }
        }

        foreach (array_unique($chargeIds) as $chargeId) {
            $charge = EmployeeAccountCharge::find($chargeId);
            if ($charge) {
                $this->refreshSuccessfulDeductionCount($charge);
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
            }
        }
    }

    /** Reverse only account-charge postings belonging to one payroll run and employee. */
    public function reverseForPayrollRun(string $payrollRunKey, int $employeeId, ?int $actorUserId = null): void
    {
        $payrollRunKey = trim($payrollRunKey);
        if ($payrollRunKey === '') {
            throw new \LogicException('A payroll run key is required to reverse account-charge deductions safely.');
        }

        $actorUserId ??= Auth::id();
        $deductions = EmployeeAccountChargeDeduction::query()
            ->with(['accountCharge', 'schedule'])
            ->where('employee_id', $employeeId)
            ->where('payroll_run_key', $payrollRunKey)
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->lockForUpdate()
            ->get();

        if ($deductions->isEmpty()) {
            return;
        }

        $chargeIds = [];
        $carryoverByCharge = [];

        foreach ($deductions as $deduction) {
            $deduction->update([
                'status' => EmployeeAccountChargeDeduction::STATUS_REVERSED,
                'reversed_at' => now(),
            ]);

            if ($deduction->schedule) {
                $this->refreshScheduleFromPostedDeductions($deduction->schedule);
            }

            if (! $deduction->accountCharge) {
                continue;
            }

            $chargeId = (int) $deduction->accountCharge->id;
            $chargeIds[] = $chargeId;
            $carryoverByCharge[$chargeId] = ($carryoverByCharge[$chargeId] ?? 0.0)
                + (float) ($deduction->carryover_amount ?? 0);

            $this->accountChargeService->writeHistory(
                charge: $deduction->accountCharge,
                cashAdvance: $this->cashAdvanceForCharge($deduction->accountCharge),
                action: 'payroll_deduction_reversed',
                description: sprintf(
                    'Reversed payroll deduction during payroll unrelease: charge_id=%d, run_key=%s, amount=%s.',
                    $chargeId,
                    $payrollRunKey,
                    number_format((float) $deduction->amount, 2, '.', '')
                ),
                oldValues: null,
                newValues: $deduction->fresh()->toArray(),
                actorUserId: $actorUserId
            );
        }

        foreach (array_unique($chargeIds) as $chargeId) {
            $charge = EmployeeAccountCharge::query()->whereKey($chargeId)->lockForUpdate()->first();
            if (! $charge) {
                continue;
            }

            $carryover = round((float) ($carryoverByCharge[$chargeId] ?? 0), 2);
            if ($carryover > 0) {
                $charge->update([
                    'carryover_amount' => round((float) $charge->carryover_amount + $carryover, 2),
                ]);
            }

            $lastPostedAt = $charge->deductions()
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
                ->max('posted_at');
            $charge->update([
                'last_successful_deduction_date' => $lastPostedAt
                    ? Carbon::parse($lastPostedAt)->toDateString()
                    : null,
            ]);

            $this->refreshSuccessfulDeductionCount($charge);
            $charge = $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);

            if ($charge->source_type === EmployeeAccountCharge::SOURCE_GENERAL_CHARGE) {
                app(\App\Services\GeneralChargeAuthorizationService::class)
                    ->reopenAfterPayrollReversal($charge, $actorUserId);
            }
        }
    }

    public function reversePostedDeductionsByScheduleIds(Collection|array $scheduleIds, ?int $actorUserId = null): void
    {
        $scheduleIds = collect($scheduleIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($scheduleIds->isEmpty()) {
            return;
        }

        $deductions = EmployeeAccountChargeDeduction::query()
            ->with(['accountCharge', 'schedule'])
            ->whereIn('employee_account_charge_schedule_id', $scheduleIds->all())
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->get();

        if ($deductions->isEmpty()) {
            return;
        }

        $chargeIds = [];

        foreach ($deductions as $deduction) {
            $deduction->update([
                'status' => EmployeeAccountChargeDeduction::STATUS_REVERSED,
                'reversed_at' => now(),
            ]);

            if ($deduction->schedule) {
                $this->refreshScheduleFromPostedDeductions($deduction->schedule);
            }

            if ($deduction->accountCharge) {
                $chargeIds[] = (int) $deduction->accountCharge->id;

                $this->accountChargeService->writeHistory(
                    charge: $deduction->accountCharge,
                    cashAdvance: $this->cashAdvanceForCharge($deduction->accountCharge),
                    action: 'payroll_deduction_reversed',
                    description: sprintf(
                        'Reversed payroll deduction during flexible payroll regeneration: charge_id=%d, schedule_id=%d, amount=%s.',
                        (int) $deduction->employee_account_charge_id,
                        (int) $deduction->employee_account_charge_schedule_id,
                        number_format((float) $deduction->amount, 2, '.', '')
                    ),
                    oldValues: null,
                    newValues: $deduction->fresh()->toArray(),
                    actorUserId: $actorUserId
                );
            }
        }

        foreach (array_unique($chargeIds) as $chargeId) {
            $charge = EmployeeAccountCharge::find($chargeId);
            if ($charge) {
                $this->refreshSuccessfulDeductionCount($charge);
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
            }
        }
    }

    /** Reverse only ledger rows proven to belong to an unreleased legacy draft. */
    public function reverseLegacyPayrollDraftRows(Collection $payreleaseRows, ?int $actorUserId = null): void
    {
        $actorUserId ??= Auth::id();
        $deductionIds = collect();

        foreach ($payreleaseRows as $row) {
            if (! in_array(($row->charge_source_type ?? null), [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN], true)
                || empty($row->employee_account_charge_id)
                || empty($row->employee_account_charge_schedule_id)) {
                continue;
            }

            $query = EmployeeAccountChargeDeduction::query()
                ->where('employee_id', (int) $row->emid)
                ->where('employee_account_charge_id', (int) $row->employee_account_charge_id)
                ->where('employee_account_charge_schedule_id', (int) $row->employee_account_charge_schedule_id)
                ->where('payroll_month', (int) $row->lmnth)
                ->where('payroll_year', (int) $row->lyr)
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED);

            if (! empty($row->payroll_run_key)) {
                $query->where('payroll_run_key', (string) $row->payroll_run_key);
            } else {
                $periods = (int) $row->payprd === 3 ? [1, 2, 3] : [(int) $row->payprd];
                $query->whereIn('payroll_period', $periods);
            }

            $matches = $query->pluck('id');
            if (empty($row->payroll_run_key) && $matches->count() > 1) {
                throw new \LogicException('A legacy Cash Advance payroll posting cannot be matched to one draft safely; regeneration was stopped.');
            }
            $deductionIds = $deductionIds->merge($matches);
        }

        $deductions = EmployeeAccountChargeDeduction::query()
            ->with(['accountCharge', 'schedule'])
            ->whereIn('id', $deductionIds->unique()->values()->all())
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->get();
        if ($deductions->isEmpty()) {
            return;
        }

        $chargeIds = [];
        foreach ($deductions as $deduction) {
            $deduction->update([
                'status' => EmployeeAccountChargeDeduction::STATUS_REVERSED,
                'reversed_at' => now(),
            ]);
            if ($deduction->schedule) {
                $this->refreshScheduleFromPostedDeductions($deduction->schedule);
            }
            if ($deduction->accountCharge) {
                $chargeIds[] = (int) $deduction->accountCharge->id;
                $this->accountChargeService->writeHistory(
                    charge: $deduction->accountCharge,
                    cashAdvance: $this->cashAdvanceForCharge($deduction->accountCharge),
                    action: 'payroll_deduction_reversed',
                    description: sprintf(
                        'Reversed legacy unreleased payroll draft deduction: charge_id=%d, month=%02d, year=%04d, period=%d, amount=%s.',
                        (int) $deduction->employee_account_charge_id,
                        (int) $deduction->payroll_month,
                        (int) $deduction->payroll_year,
                        (int) $deduction->payroll_period,
                        number_format((float) $deduction->amount, 2, '.', '')
                    ),
                    oldValues: null,
                    newValues: $deduction->fresh()->toArray(),
                    actorUserId: $actorUserId
                );
            }
        }

        foreach (array_unique($chargeIds) as $chargeId) {
            $charge = EmployeeAccountCharge::find($chargeId);
            if ($charge) {
                $this->refreshSuccessfulDeductionCount($charge);
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
            }
        }
    }

    public function dueRowsForEmployee(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        string $coverageType = 'cutoff',
        ?string $coverageFrom = null,
        ?string $coverageTo = null,
        ?float $projectedNetBeforeCashAdvance = null,
        ?float $grossEarnings = null,
        ?string $payrollRunKey = null
    ): Collection
    {
        if ($coverageType === 'weekly' && !in_array($period, [1, 2, 3, 4, 5], true)) {
            return collect();
        }
        if ($coverageType !== 'weekly' && !in_array($period, [1, 2, 3], true)) {
            return collect();
        }

        $payrollRunKey ??= sprintf('%04d-%02d-%d-%s-%s-%s', $year, $month, $period, $coverageType, $coverageFrom ?? '', $coverageTo ?? '');
        $coverageEnd = $coverageTo ?: Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $charges = EmployeeAccountCharge::query()
            ->with(['deduction', 'additionalDeductionRequests'])
            ->where('employee_id', $employeeId)
            ->where('authorized_for_deduction', true)
            ->where('remaining_balance', '>', 0)
            ->whereIn('status', [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING])
            ->orderBy('approved_at')->orderBy('id')->get();

        $rows = collect();
        foreach ($charges as $charge) {
            if ($charge->schedule_mode === 'run_aware') {
                if ($charge->start_deduction_date && Carbon::parse($coverageEnd)->lt(Carbon::parse($charge->start_deduction_date))) continue;
                $frequency = $this->scheduleCalculator->normalizeFrequency($charge->deduction_frequency ?? null, (int) $charge->deduction_interval_days);
                if (!$this->scheduleCalculator->isEligiblePayroll($frequency, $period, $coverageType, $coverageEnd)) continue;
                $this->ensureProjectedSchedule($charge);
                $schedules = $charge->schedules()
                    ->whereNotNull('installment_sequence')
                    ->whereNotNull('scheduled_deduction_date')
                    ->whereDate('scheduled_deduction_date', '<=', $coverageEnd)
                    ->whereIn('status', [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL])
                    ->orderBy('installment_sequence')->get();
            } else {
                // Canonical account-charge schedules are owned by payroll
                // year + month + post period. Coverage type and dates remain
                // audit metadata and must not suppress a matching schedule.
                $isWholeMonthCashAdvance = $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
                    && $charge->cash_advance_coverage_type === 'whole_month';
                $schedulePeriods = $coverageType === 'weekly'
                    ? [$period + 3]
                    : ($period === 3 && in_array($charge->source_type, [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)
                        ? ($isWholeMonthCashAdvance ? [3] : [1, 2])
                        : [$period]);
                $schedules = $charge->schedules()->where('payroll_month', $month)->where('payroll_year', $year)->whereIn('payroll_period', $schedulePeriods)
                    ->when(Schema::hasColumn('employee_account_charge_schedules', 'payroll_coverage_type'), function ($query) use ($coverageType, $isWholeMonthCashAdvance) {
                        if ($coverageType === 'weekly') {
                            $query->where('payroll_coverage_type', 'weekly');
                        } elseif ($isWholeMonthCashAdvance) {
                            $query->where('payroll_coverage_type', 'whole_month');
                        } else {
                            // Preserve pre-coverage canonical schedules (NULL)
                            // and regular/custom schedules owned by the same
                            // payroll cutoff.
                            $query->where(function ($scope) use ($coverageType) {
                                $scope->whereNull('payroll_coverage_type')
                                    ->orWhereIn('payroll_coverage_type', ['cutoff', $coverageType]);
                            });
                        }
                    })
                    ->whereIn('status', [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL])
                    ->orderBy('payroll_period')
                    ->orderBy('installment_sequence')
                    ->get();
            }
            if ($schedules->isEmpty()) continue;

            $carryover = $charge->schedule_mode === 'run_aware' ? round((float) $charge->carryover_amount, 2) : 0.0;
            $dueRows = collect();
            foreach ($schedules as $index => $schedule) {
                $scheduledCutoff = $this->additionalDeductionResolver->cutoffForSchedule($schedule);
                $additional = $charge->source_type === EmployeeAccountCharge::SOURCE_COMPANY_LOAN
                    ? $this->additionalDeductionResolver->effectiveAmountForSchedule($charge, $schedule)
                    : ($scheduledCutoff
                        ? $this->additionalDeductionResolver->effectiveAmount($charge, $scheduledCutoff)
                        : 0.0);
                $baseDue = round(max(0, (float) $schedule->scheduled_amount - (float) $schedule->deducted_amount), 2);
                $amount = round($baseDue + $additional + ($index === 0 ? $carryover : 0), 2);
                if ($amount > 0) $dueRows->push([
                    'schedule' => $schedule,
                    'amount' => $amount,
                    'base' => $baseDue,
                    'additional' => $additional,
                    'carryover' => $index === 0 ? $carryover : 0,
                ]);
            }
            $totalDue = round(min((float) $charge->remaining_balance, $dueRows->sum('amount')), 2);
            if ($totalDue <= 0) continue;
            $remainingToAllocate = $totalDue;
            foreach ($dueRows as $dueRow) {
                $amount = round(min($remainingToAllocate, $dueRow['amount']), 2);
                if ($amount <= 0) continue;
                $remainingToAllocate = round($remainingToAllocate - $amount, 2);
                $baseComponent = round(min($amount, (float) $dueRow['base']), 2);
                $componentRemaining = round($amount - $baseComponent, 2);
                $additionalComponent = round(min($componentRemaining, (float) $dueRow['additional']), 2);
                $componentRemaining = round($componentRemaining - $additionalComponent, 2);
                $carryoverComponent = round(min($componentRemaining, (float) $dueRow['carryover']), 2);
                $rows->push((object) [
                    'payid' => (int) $charge->deduction_id, 'amount' => $amount, 'lnid' => 0,
                    'ssscon' => (int) ($charge->deduction?->ssscon ?? 0),
                    'employee_account_charge_id' => (int) $charge->id,
                    'employee_account_charge_schedule_id' => (int) $dueRow['schedule']->id,
                    'charge_source_type' => (string) $charge->source_type,
                    'general_charge_request_id' => $charge->source_type === EmployeeAccountCharge::SOURCE_GENERAL_CHARGE ? (int) $charge->source_id : null,
                    'feature_coverage_type' => (string) ($charge->cash_advance_coverage_type ?: 'cutoff'),
                    'base_due_amount' => $baseComponent,
                    'additional_due_amount' => $additionalComponent,
                    'carryover_due_amount' => $carryoverComponent,
                    'payroll_run_key' => $payrollRunKey,
                    'atomic_payroll_period' => $coverageType === 'cutoff' && $period === 3
                        ? (int) $dueRow['schedule']->payroll_period
                        : $period,
                ]);
            }
        }
        return $rows->values();
    }

    private function ensureProjectedSchedule(EmployeeAccountCharge $charge): void
    {
        if ($charge->schedules()->whereNotNull('installment_sequence')->exists()) return;
        $startDate = $charge->start_deduction_date ?: optional($charge->approved_at)->toDateString();
        if (!$startDate || (int) $charge->number_of_payments <= 0) return;
        $frequency = $this->scheduleCalculator->normalizeFrequency($charge->deduction_frequency ?? null, (int) $charge->deduction_interval_days ?: 15);
        $dates = $this->scheduleCalculator->payrollDates($startDate, $frequency, (int) $charge->number_of_payments);
        $remaining = round((float) $charge->approved_amount, 2);
        foreach ($dates as $sequence => $date) {
            if ($remaining <= 0) break;
            $amount = round(min((float) $charge->deduction_per_payroll, $remaining), 2);
            $charge->schedules()->create([
                'installment_sequence' => $sequence,
                'scheduled_deduction_date' => $date->toDateString(),
                'payroll_month' => $date->month,
                'payroll_year' => $date->year,
                'payroll_period' => null,
                'scheduled_amount' => $amount,
                'normal_amount' => $amount,
                'deducted_amount' => 0,
                'remaining_after' => round($remaining - $amount, 2),
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $date->toDateString(),
            ]);
            $remaining = round($remaining - $amount, 2);
        }
        $updates = [];
        if (!$charge->deduction_interval_days) $updates['deduction_interval_days'] = $this->scheduleCalculator->intervalFromFrequency($frequency);
        if (!$charge->deduction_frequency) $updates['deduction_frequency'] = $frequency;
        if ($updates) $charge->update($updates);
    }

    private function recordSkippedAttempt(EmployeeAccountCharge $charge, EmployeeAccountChargeSchedule $schedule, float $amount, string $reason): void
    {
        DB::transaction(function () use ($charge, $schedule, $amount, $reason) {
            $locked = EmployeeAccountCharge::query()->whereKey($charge->id)->lockForUpdate()->first();
            $lockedSchedule = EmployeeAccountChargeSchedule::query()->whereKey($schedule->id)->lockForUpdate()->first();
            if (!$locked || !$lockedSchedule || $lockedSchedule->status === EmployeeAccountChargeSchedule::STATUS_SKIPPED) return;
            $lockedSchedule->update(['status' => EmployeeAccountChargeSchedule::STATUS_SKIPPED, 'skip_reason' => $reason]);
            $locked->update([
                'carryover_amount' => round((float) $locked->carryover_amount + $amount, 2),
                'skipped_payroll_count' => (int) $locked->skipped_payroll_count + 1,
            ]);
        });
    }

    public function postDeduction(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        int $deductionId,
        float $amount,
        int $chargeId,
        int $scheduleId,
        ?string $payrollRunKey = null,
        string $coverageType = 'cutoff',
        ?string $coverageFrom = null,
        ?string $coverageTo = null,
        ?int $actorUserId = null,
        ?array $frozenBreakdown = null,
    ): void {
        $actorUserId ??= Auth::id();

        DB::transaction(function () use (
            $employeeId,
            $month,
            $year,
            $period,
            $deductionId,
            $amount,
            $chargeId,
            $scheduleId,
            $payrollRunKey,
            $coverageType,
            $coverageFrom,
            $coverageTo,
            $actorUserId,
            $frozenBreakdown
        ) {
            $match = ['employee_account_charge_id' => $chargeId, 'payroll_month' => $month, 'payroll_year' => $year, 'payroll_period' => $period];
            if ($payrollRunKey !== null) {
                $match['employee_account_charge_schedule_id'] = $scheduleId;
                $match['payroll_run_key'] = $payrollRunKey;
            }
            $existing = EmployeeAccountChargeDeduction::query()->where($match)->lockForUpdate()->first();
            if ($existing?->status === EmployeeAccountChargeDeduction::STATUS_POSTED) {
                return;
            }

            $charge = EmployeeAccountCharge::query()->whereKey($chargeId)->lockForUpdate()->first();
            if (! $charge) {
                return;
            }

            $amount = round(min(max(0, $amount), max(0, (float) $charge->remaining_balance)), 2);
            if ($amount <= 0) {
                return;
            }

            $breakdown = $frozenBreakdown ?? $this->dueBreakdown($chargeId, $scheduleId, $amount);
            $breakdown = [
                'base' => round(max(0, (float) ($breakdown['base'] ?? 0)), 2),
                'additional' => round(max(0, (float) ($breakdown['additional'] ?? 0)), 2),
                'carryover' => round(max(0, (float) ($breakdown['carryover'] ?? 0)), 2),
            ];
            if (round(array_sum($breakdown), 2) !== $amount) {
                throw new \LogicException('The frozen account-charge deduction breakdown does not match the payroll snapshot amount.');
            }
            $ledger = EmployeeAccountChargeDeduction::query()->updateOrCreate($match,
                [
                    'employee_account_charge_schedule_id' => $scheduleId,
                    'employee_id' => $employeeId,
                    'deduction_id' => $deductionId,
                    'amount' => round($amount, 2),
                    'payrelease_emid' => $employeeId,
                    'payrelease_payid' => $deductionId,
                    'payrelease_paytype' => self::PAYTYPE_ACCOUNT_CHARGE,
                    'payroll_run_key' => $payrollRunKey,
                    'payroll_coverage_type' => $coverageType,
                    'payroll_coverage_from' => $coverageFrom,
                    'payroll_coverage_to' => $coverageTo,
                    'base_due_amount' => $breakdown['base'],
                    'additional_due_amount' => $breakdown['additional'],
                    'carryover_amount' => $breakdown['carryover'],
                    'attempted_amount' => round($amount, 2),
                    'status' => EmployeeAccountChargeDeduction::STATUS_POSTED,
                    'posted_at' => now(),
                    'reversed_at' => null,
                    'created_by' => $actorUserId,
                ]
            );

            $schedule = EmployeeAccountChargeSchedule::find($scheduleId);
            if ($schedule) {
                $this->refreshScheduleFromPostedDeductions($schedule);
            }

            $charge->update([
                'carryover_amount' => max(0, round((float) $charge->carryover_amount - (float) $amount, 2)),
                'last_successful_deduction_date' => now()->toDateString(),
            ]);
            $this->refreshSuccessfulDeductionCount($charge);
            $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
            if ($charge->source_type === EmployeeAccountCharge::SOURCE_GENERAL_CHARGE) {
                app(\App\Services\GeneralChargeAuthorizationService::class)
                    ->completeForPaidCharge($charge->fresh());
            }

            $this->accountChargeService->writeHistory(
                charge: $charge->fresh(),
                cashAdvance: $this->cashAdvanceForCharge($charge),
                action: 'payroll_deduction_posted',
                description: sprintf(
                    'Posted payroll deduction: charge_id=%d, employee_id=%d, month=%02d, year=%04d, period=%d, amount=%s.',
                    $chargeId,
                    $employeeId,
                    $month,
                    $year,
                    $period,
                    number_format($amount, 2, '.', '')
                ),
                oldValues: null,
                newValues: $ledger->fresh()->toArray(),
                actorUserId: $actorUserId
            );
        });
    }

    private function refreshScheduleFromPostedDeductions(EmployeeAccountChargeSchedule $schedule): void
    {
        $postedAmount = round((float) $schedule->deductions()
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->sum('amount'), 2);

        $scheduledAmount = round((float) $schedule->scheduled_amount, 2);
        $status = match (true) {
            $postedAmount <= 0 => EmployeeAccountChargeSchedule::STATUS_PENDING,
            $postedAmount < $scheduledAmount => EmployeeAccountChargeSchedule::STATUS_PARTIAL,
            default => EmployeeAccountChargeSchedule::STATUS_DEDUCTED,
        };

        $schedule->update([
            'deducted_amount' => $postedAmount,
            'status' => $status,
        ]);
    }

    private function refreshSuccessfulDeductionCount(EmployeeAccountCharge $charge): void
    {
        $charge->update([
            'successful_deduction_count' => $charge->deductions()
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
                ->count(),
        ]);
    }

    /** @return array{base: float, additional: float, carryover: float} */
    private function dueBreakdown(int $chargeId, int $scheduleId, float $amount): array
    {
        $charge = EmployeeAccountCharge::query()->with('additionalDeductionRequests')->find($chargeId);
        $schedule = EmployeeAccountChargeSchedule::find($scheduleId);
        if (! $charge || ! $schedule) {
            return ['base' => round($amount, 2), 'additional' => 0.0, 'carryover' => 0.0];
        }

        $remaining = round($amount, 2);
        $base = round(min($remaining, max(0, (float) $schedule->scheduled_amount - (float) $schedule->deducted_amount)), 2);
        $remaining = round($remaining - $base, 2);
        if ($charge->source_type === EmployeeAccountCharge::SOURCE_COMPANY_LOAN) {
            $effectiveAdditional = $this->additionalDeductionResolver->effectiveAmountForSchedule($charge, $schedule);
        } else {
            $cutoff = $this->additionalDeductionResolver->cutoffForSchedule($schedule);
            $effectiveAdditional = $cutoff
                ? $this->additionalDeductionResolver->effectiveAmount($charge, $cutoff)
                : 0.0;
        }
        $additional = round(min($remaining, $effectiveAdditional), 2);
        $remaining = round($remaining - $additional, 2);
        $carryover = round(min($remaining, (float) $charge->carryover_amount), 2);

        return compact('base', 'additional', 'carryover');
    }

    private function cashAdvanceForCharge(EmployeeAccountCharge $charge): ?CashAdvance
    {
        if ($charge->source_type !== EmployeeAccountCharge::SOURCE_CASH_ADVANCE || !$charge->source_id) {
            return null;
        }

        return CashAdvance::find($charge->source_id);
    }
}
