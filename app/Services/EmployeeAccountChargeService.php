<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\DeductionModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeHistory;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\CashAdvancePeriodSelection;
use Carbon\Carbon;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EmployeeAccountChargeService
{
    public function __construct(
        private readonly CashAdvanceAmortizationCalculator $amortizationCalculator,
        private readonly CashAdvanceScheduleCalculator $scheduleCalculator,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
        private readonly CashAdvanceCanonicalScheduleService $canonicalCashAdvanceSchedule
    )
    {
    }

    public function approveCashAdvance(CashAdvance $cashAdvance, array $data, ?int $actorUserId = null): EmployeeAccountCharge
    {
        $actorUserId ??= Auth::id();

        if (array_key_exists('coverage_type', $data) || array_key_exists('payable_term_months', $data)) {
            return $this->approveCashAdvanceWithCanonicalTerm($cashAdvance, $data, $actorUserId);
        }

        if ($cashAdvance->isHeldByFilingGate()) {
            throw ValidationException::withMessages([
                'status' => 'This Cash Advance is held until the approval queue reopens.',
            ]);
        }

        if (!$cashAdvance->authorized_for_deduction) {
            throw ValidationException::withMessages([
                'authorization' => 'This cash advance cannot be approved because the employee did not authorize salary deduction.',
            ]);
        }

        if (
            $cashAdvance->requires_manager_approval
            && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
        ) {
            throw ValidationException::withMessages([
                'operations_manager_status' => 'This vale request must be approved by the assigned Operations Manager before HR/Payroll processing.',
            ]);
        }

        if ($cashAdvance->status !== CashAdvance::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => 'Only pending cash advance requests can be approved.',
            ]);
        }

        $approvedAmount = round((float) $data['approved_amount'], 2);
        if ($approvedAmount > round((float) $cashAdvance->requested_amount, 2)) {
            throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot exceed the requested amount.']);
        }

        $payrollType = strtolower(trim((string) ($data['payroll_type'] ?? 'regular_cutoff')));
        $isWeekly = $payrollType === 'weekly' || ($data['deduction_frequency'] ?? '') === PayrollDeductionScheduleService::FREQUENCY_WEEKLY;
        $frequency = $isWeekly
            ? PayrollDeductionScheduleService::FREQUENCY_WEEKLY
            : $this->cutoffSchedule->normalizeFrequency((string) ($data['deduction_frequency'] ?? ''));
        $manualStart = $this->usesManualStart($data)
            ? $this->canonicalCashAdvanceSchedule->resolveManualStart(
                $isWeekly ? 'weekly' : 'cutoff',
                $data,
                $this->legacySelectedPeriods($isWeekly, $frequency),
            )
            : null;
        if ($isWeekly) {
            $start = $manualStart ?? $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee((int) $cashAdvance->employee_id);
            $end = new WeeklyPayrollPeriod((int) ($data['end_year'] ?? 0), (int) ($data['end_month'] ?? 0), (int) ($data['end_pay_period'] ?? 0));
            $cutoffs = $this->cutoffSchedule->enumerateWeekly($start, $end);
        } else {
            $start = $manualStart ?? $this->cutoffSchedule->resolveNextAvailableForEmployee((int) $cashAdvance->employee_id, $frequency);
            $end = new PayrollCutoff((int) ($data['end_year'] ?? 0), (int) ($data['end_month'] ?? 0), (int) ($data['end_pay_period'] ?? 0));
            $cutoffs = $this->cutoffSchedule->enumerate($start, $end, $frequency);
        }
        $basis = 'end_cutoff';
        $numberOfPayments = count($cutoffs);
        if ($approvedAmount <= 0 || $numberOfPayments <= 0) {
            throw ValidationException::withMessages([
                'amortization' => 'The selected Start Period and End Period must produce at least one payroll deduction.',
            ]);
        }
        $deductionPerPayroll = round($approvedAmount / $numberOfPayments, 2);
        $payrollAmortizedAmount = $approvedAmount;

        if ($approvedAmount <= 0 || $deductionPerPayroll <= 0 || $numberOfPayments <= 0 || $payrollAmortizedAmount <= 0) {
            throw ValidationException::withMessages([
                'amortization' => 'Approved amount, deduction amount, and number of payments must create a payroll-deductible balance greater than zero.',
            ]);
        }

        $deductionId = (int) ($data['deduction_id'] ?? $this->cashAdvanceDeductionId());
        $startMonth = $start->month;
        $startYear = $start->year;
        $startPayPeriod = $isWeekly ? $start->period : $start->cutoff;
        $endPayPeriod = $isWeekly ? $end->period : $end->cutoff;
        $intervalDays = $this->scheduleCalculator->intervalFromFrequency($frequency);
        $remarks = $data['remarks'] ?? null;

        return DB::transaction(function () use (
            $cashAdvance,
            $approvedAmount,
            $deductionPerPayroll,
            $numberOfPayments,
            $basis,
            $start,
            $end,
            $cutoffs,
            $intervalDays,
            $frequency,
            $payrollAmortizedAmount,
            $deductionId,
            $startMonth,
            $startYear,
            $startPayPeriod,
            $endPayPeriod,
            $isWeekly,
            $remarks,
            $actorUserId
        ) {
            $cashAdvance = CashAdvance::query()
                ->whereKey($cashAdvance->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$cashAdvance->authorized_for_deduction
                || $cashAdvance->status !== CashAdvance::STATUS_PENDING
                || (
                    $cashAdvance->requires_manager_approval
                    && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => 'This vale request is no longer eligible for HR/Payroll approval.',
                ]);
            }

            $existingBalance = EmployeeAccountCharge::query()
                ->where('employee_id', (int) $cashAdvance->employee_id)
                ->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
                ->where('source_id', '!=', (int) $cashAdvance->id)
                ->whereIn('status', [
                    EmployeeAccountCharge::STATUS_APPROVED,
                    EmployeeAccountCharge::STATUS_ACTIVE,
                    EmployeeAccountCharge::STATUS_ONGOING,
                ])
                ->sum('remaining_balance');

            $cashAdvance->update([
                'approved_amount' => $approvedAmount,
                'status' => CashAdvance::STATUS_APPROVED,
                'approved_by_user_id' => $actorUserId,
                'approved_at' => now(),
                'remarks' => $remarks,
                'existing_balance_amount' => round((float) $existingBalance, 2),
            ]);

            $charge = EmployeeAccountCharge::create([
                'employee_id' => (int) $cashAdvance->employee_id,
                'source_type' => EmployeeAccountCharge::SOURCE_CASH_ADVANCE,
                'source_id' => (int) $cashAdvance->id,
                'deduction_id' => $deductionId,
                'original_amount' => (float) $cashAdvance->requested_amount,
                'approved_amount' => $approvedAmount,
                'paid_amount' => 0,
                'remaining_balance' => $payrollAmortizedAmount,
                'deduction_per_payroll' => $deductionPerPayroll,
                'amortization_basis' => $basis,
                'number_of_payments' => $numberOfPayments,
                'successful_deduction_count' => 0,
                'skipped_payroll_count' => 0,
                'additional_recurring_deduction' => 0,
                'carryover_amount' => 0,
                'start_deduction_date' => null,
                'deduction_interval_days' => $intervalDays,
                'deduction_frequency' => $frequency,
                'schedule_mode' => 'canonical_cutoff',
                'retention_amount' => 0,
                'start_month' => $startMonth,
                'start_year' => $startYear,
                'start_pay_period' => $startPayPeriod,
                'end_month' => $end->month,
                'end_year' => $end->year,
                'end_pay_period' => $endPayPeriod,
                'status' => EmployeeAccountCharge::STATUS_APPROVED,
                'authorized_for_deduction' => true,
                'authorized_at' => $cashAdvance->authorized_at,
                'authorized_by_user_id' => $cashAdvance->authorized_by_user_id,
                'approved_by_user_id' => $actorUserId,
                'approved_at' => now(),
                'remarks' => $remarks,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            $this->generateCanonicalSchedule($charge, $cutoffs, $approvedAmount, $isWeekly ? 'weekly' : 'cutoff');

            $this->writeHistory(
                charge: $charge,
                cashAdvance: $cashAdvance,
                action: 'request_approved',
                description: sprintf(
                    'Approved cash advance request: cash_advance_id=%d, employee_id=%d, approved_amount=%s, payroll_amortized_amount=%s, deduction_per_payroll=%s, payments=%d.',
                    (int) $cashAdvance->id,
                    (int) $cashAdvance->employee_id,
                    number_format($approvedAmount, 2, '.', ''),
                    number_format($payrollAmortizedAmount, 2, '.', ''),
                    number_format($deductionPerPayroll, 2, '.', ''),
                    $numberOfPayments
                ),
                oldValues: null,
                newValues: $charge->fresh()->toArray(),
                actorUserId: $actorUserId
            );

            $this->writeHistory(
                charge: $charge,
                cashAdvance: $cashAdvance,
                action: 'amortization_schedule_created',
                description: sprintf(
                    'Created cash-advance amortization plan: charge_id=%d, start_period=%s, frequency=%s, planned_payments=%d, projected_end_period=%s.',
                    (int) $charge->id,
                    $start->label(),
                    $frequency,
                    $numberOfPayments,
                    $end->label()
                ),
                oldValues: null,
                newValues: $charge->schedules()->get()->toArray(),
                actorUserId: $actorUserId
            );

            return $charge->fresh(['schedules']);
        });
    }

    private function approveCashAdvanceWithCanonicalTerm(
        CashAdvance $cashAdvance,
        array $data,
        ?int $actorUserId,
    ): EmployeeAccountCharge {
        if (! Schema::hasColumn('employee_account_charges', 'cash_advance_coverage_type')
            || ! Schema::hasTable('cash_advance_period_selections')) {
            throw ValidationException::withMessages([
                'coverage_type' => 'Weekly and calendar-term Cash Advance approval requires migration 145.',
            ]);
        }

        if (! $cashAdvance->authorized_for_deduction) {
            throw ValidationException::withMessages([
                'authorization' => 'This cash advance cannot be approved because the employee did not authorize salary deduction.',
            ]);
        }

        if ($cashAdvance->isHeldByFilingGate()) {
            throw ValidationException::withMessages([
                'status' => 'This Cash Advance is held until the approval queue reopens.',
            ]);
        }

        if (
            $cashAdvance->requires_manager_approval
            && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
        ) {
            throw ValidationException::withMessages([
                'operations_manager_status' => 'This vale request must be approved by the assigned Operations Manager before HR/Payroll processing.',
            ]);
        }

        $approvedAmount = round((float) ($data['approved_amount'] ?? 0), 2);
        if ($approvedAmount <= 0 || $approvedAmount > round((float) $cashAdvance->requested_amount, 2)) {
            throw ValidationException::withMessages([
                'approved_amount' => 'Approved amount must be greater than zero and cannot exceed the requested amount.',
            ]);
        }

        $coverageType = $this->canonicalCashAdvanceSchedule->normalizeCoverageType((string) ($data['coverage_type'] ?? ''));
        if ($coverageType === 'whole_month') {
            throw ValidationException::withMessages([
                'coverage_type' => 'The 15th & 30th of the Month frequency is legacy-only and cannot be used for new Cash Advance approvals.',
            ]);
        }
        $selectedPeriods = $this->canonicalCashAdvanceSchedule->normalizeSelections(
            $coverageType,
            regularPeriods: isset($data['regular_periods']) ? (array) $data['regular_periods'] : null,
            weeklyPeriods: isset($data['weekly_periods']) ? (array) $data['weekly_periods'] : null,
            canonicalPeriods: isset($data['selected_periods']) ? (array) $data['selected_periods'] : null,
        );
        $requestedTermMonths = (int) ($data['payable_term_months'] ?? 0);
        $allowHistoricalTerm = (int) ($cashAdvance->payable_term_months ?? 0) > CashAdvanceCanonicalScheduleService::MAX_NEW_TERM_MONTHS
            && $requestedTermMonths === (int) $cashAdvance->payable_term_months;
        $termMonths = $allowHistoricalTerm
            ? $this->canonicalCashAdvanceSchedule->validateHistoricalTerm($requestedTermMonths)
            : $this->canonicalCashAdvanceSchedule->validateTerm($requestedTermMonths);
        $manualStart = $this->usesManualStart($data)
            ? $this->canonicalCashAdvanceSchedule->resolveManualStart($coverageType, $data, $selectedPeriods)
            : null;
        $deductionId = (int) ($data['deduction_id'] ?? $this->cashAdvanceDeductionId());
        $remarks = $data['remarks'] ?? null;

        return DB::transaction(function () use (
            $cashAdvance,
            $approvedAmount,
            $coverageType,
            $selectedPeriods,
            $termMonths,
            $deductionId,
            $remarks,
            $actorUserId,
            $manualStart,
            $allowHistoricalTerm,
        ): EmployeeAccountCharge {
            $cashAdvance = CashAdvance::query()
                ->whereKey($cashAdvance->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $cashAdvance->authorized_for_deduction
                || $cashAdvance->status !== CashAdvance::STATUS_PENDING
                || $cashAdvance->isHeldByFilingGate()
                || (
                    $cashAdvance->requires_manager_approval
                    && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => 'This Cash Advance request is no longer eligible for HR/Payroll approval.',
                ]);
            }

            // Recalculate after the row lock so preview values cannot become
            // authoritative if payroll state changed before final approval.
            $plan = $this->canonicalCashAdvanceSchedule->calculate(
                (int) $cashAdvance->employee_id,
                $approvedAmount,
                $coverageType,
                $selectedPeriods,
                $termMonths,
                now(),
                $manualStart,
                $allowHistoricalTerm,
            );

            $existingBalance = EmployeeAccountCharge::query()
                ->where('employee_id', (int) $cashAdvance->employee_id)
                ->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
                ->where('source_id', '!=', (int) $cashAdvance->id)
                ->whereIn('status', [
                    EmployeeAccountCharge::STATUS_APPROVED,
                    EmployeeAccountCharge::STATUS_ACTIVE,
                    EmployeeAccountCharge::STATUS_ONGOING,
                ])
                ->sum('remaining_balance');

            $cashAdvance->update([
                'approved_amount' => $approvedAmount,
                'status' => CashAdvance::STATUS_APPROVED,
                'approved_by_user_id' => $actorUserId,
                'approved_at' => now(),
                'remarks' => $remarks,
                'existing_balance_amount' => round((float) $existingBalance, 2),
            ]);

            $start = $plan['start'];
            $end = $plan['end'];
            $charge = EmployeeAccountCharge::create([
                'employee_id' => (int) $cashAdvance->employee_id,
                'source_type' => EmployeeAccountCharge::SOURCE_CASH_ADVANCE,
                'source_id' => (int) $cashAdvance->id,
                'deduction_id' => $deductionId,
                'original_amount' => (float) $cashAdvance->requested_amount,
                'approved_amount' => $approvedAmount,
                'paid_amount' => 0,
                'remaining_balance' => $approvedAmount,
                'deduction_per_payroll' => $plan['regular_amortization'],
                'amortization_basis' => 'calendar_term',
                'number_of_payments' => $plan['installments'],
                'successful_deduction_count' => 0,
                'skipped_payroll_count' => 0,
                'additional_recurring_deduction' => 0,
                'carryover_amount' => 0,
                'start_deduction_date' => $start['canonical_date'],
                'deduction_interval_days' => $this->scheduleCalculator->intervalFromFrequency($plan['deduction_frequency']),
                'deduction_frequency' => $plan['deduction_frequency'],
                'schedule_mode' => 'canonical_term',
                'retention_amount' => 0,
                'start_month' => $start['month'],
                'start_year' => $start['year'],
                'start_pay_period' => $coverageType === 'weekly' ? $start['display_period'] : $start['payroll_period'],
                'end_month' => $end['month'],
                'end_year' => $end['year'],
                'end_pay_period' => $coverageType === 'weekly' ? $end['display_period'] : $end['payroll_period'],
                'cash_advance_coverage_type' => $coverageType,
                'cash_advance_payable_term_months' => $termMonths,
                'status' => EmployeeAccountCharge::STATUS_APPROVED,
                'authorized_for_deduction' => true,
                'authorized_at' => $cashAdvance->authorized_at,
                'authorized_by_user_id' => $cashAdvance->authorized_by_user_id,
                'approved_by_user_id' => $actorUserId,
                'approved_at' => now(),
                'remarks' => $remarks,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            foreach ($selectedPeriods as $period) {
                CashAdvancePeriodSelection::create([
                    'employee_account_charge_id' => $charge->id,
                    'coverage_type' => $coverageType,
                    'payroll_period' => $period,
                ]);
            }

            $this->generateCanonicalScheduleFromPlan($charge, $plan['occurrences']);

            $this->writeHistory(
                charge: $charge,
                cashAdvance: $cashAdvance,
                action: 'request_approved',
                description: sprintf(
                    'Approved cash advance request with %s-month calendar term: cash_advance_id=%d, approved_amount=%s, payments=%d.',
                    $termMonths,
                    (int) $cashAdvance->id,
                    number_format($approvedAmount, 2, '.', ''),
                    $plan['installments'],
                ),
                newValues: $charge->fresh()->toArray(),
                actorUserId: $actorUserId,
            );

            $this->writeHistory(
                charge: $charge,
                cashAdvance: $cashAdvance,
                action: 'amortization_schedule_created',
                description: sprintf(
                    'Created Cash Advance calendar-term schedule: start=%s, end=%s, coverage=%s, payments=%d.',
                    $start['label'],
                    $end['label'],
                    $coverageType,
                    $plan['installments'],
                ),
                newValues: $charge->schedules()->get()->toArray(),
                actorUserId: $actorUserId,
            );

            return $charge->fresh(['schedules', 'cashAdvancePeriodSelections']);
        });
    }

    /** @return list<int> */
    private function legacySelectedPeriods(bool $isWeekly, string $frequency): array
    {
        if ($isWeekly) {
            return [4, 5, 6, 7];
        }

        return match ($frequency) {
            PayrollDeductionScheduleService::FREQUENCY_MONTHLY_FIRST_CUTOFF => [1],
            PayrollDeductionScheduleService::FREQUENCY_MONTHLY_MONTH_END => [2],
            default => [1, 2],
        };
    }

    private function usesManualStart(array $data): bool
    {
        return array_key_exists('auto_start_period', $data)
            && filter_var($data['auto_start_period'], FILTER_VALIDATE_BOOLEAN) === false;
    }

    public function rejectCashAdvance(CashAdvance $cashAdvance, string $reason, ?int $actorUserId = null): void
    {
        $actorUserId ??= Auth::id();

        if ($cashAdvance->isHeldByFilingGate()) {
            throw ValidationException::withMessages([
                'status' => 'This Cash Advance is held until the approval queue reopens.',
            ]);
        }

        if (
            $cashAdvance->requires_manager_approval
            && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
        ) {
            throw ValidationException::withMessages([
                'operations_manager_status' => 'This vale request must be approved by the assigned Operations Manager before HR/Payroll processing.',
            ]);
        }

        if ($cashAdvance->status !== CashAdvance::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => 'Only pending cash advance requests can be disapproved.',
            ]);
        }

        DB::transaction(function () use ($cashAdvance, $reason, $actorUserId) {
            $cashAdvance = CashAdvance::query()
                ->whereKey($cashAdvance->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $cashAdvance->status !== CashAdvance::STATUS_PENDING
                || (
                    $cashAdvance->requires_manager_approval
                    && $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_APPROVED
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => 'This vale request is no longer eligible for HR/Payroll disapproval.',
                ]);
            }

            $old = $cashAdvance->getOriginal();

            $cashAdvance->update([
                'status' => CashAdvance::STATUS_REJECTED,
                'rejected_by_user_id' => $actorUserId,
                'rejected_at' => now(),
                'rejected_reason' => $reason,
            ]);

            $this->writeHistory(
                charge: null,
                cashAdvance: $cashAdvance,
                action: 'request_rejected',
                description: sprintf(
                    'Disapproved cash advance request: cash_advance_id=%d, employee_id=%d, reason=%s.',
                    (int) $cashAdvance->id,
                    (int) $cashAdvance->employee_id,
                    $reason
                ),
                oldValues: $old,
                newValues: $cashAdvance->fresh()->toArray(),
                actorUserId: $actorUserId
            );
        });
    }

    public function cashAdvanceDeductionId(): int
    {
        $deduction = DeductionModel::query()
            ->where('name', 'Cash Advance/Bale Deduction')
            ->orWhere('code', 'CASH_ADVANCE')
            ->orderBy('id')
            ->first();

        if ($deduction) {
            return (int) $deduction->id;
        }

        return (int) DeductionModel::query()->create([
            'code' => 'CASH_ADVANCE',
            'name' => 'Cash Advance/Bale Deduction',
            'obliga' => '0',
            'deductype' => '0',
            'contritype' => '2',
            'groupto' => '0',
            'taxable' => '0',
            'ssscon' => 0,
        ])->id;
    }

    public function recomputeChargeTotals(EmployeeAccountCharge $charge, ?int $actorUserId = null): EmployeeAccountCharge
    {
        $postedTotal = round((float) $charge->deductions()
            ->where('status', 'posted')
            ->sum('amount'), 2);

        $payrollAmortizedAmount = round(max(0, (float) $charge->approved_amount), 2);
        $paidAmount = $postedTotal;
        $remaining = round(max(0, $payrollAmortizedAmount - $postedTotal), 2);
        $old = $charge->getOriginal();
        $status = $remaining <= 0
            ? EmployeeAccountCharge::STATUS_FULLY_PAID
            : ((float) $postedTotal > 0
                ? EmployeeAccountCharge::STATUS_ONGOING
                : (in_array($charge->status, [EmployeeAccountCharge::STATUS_FULLY_PAID, EmployeeAccountCharge::STATUS_ONGOING], true)
                    ? EmployeeAccountCharge::STATUS_APPROVED
                    : $charge->status));

        $charge->update([
            'paid_amount' => $paidAmount,
            'remaining_balance' => $remaining,
            'status' => $status,
            'updated_by' => $actorUserId ?? Auth::id(),
        ]);

        if ($charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE && $charge->source_id) {
            CashAdvance::query()
                ->whereKey($charge->source_id)
                ->update([
                    'status' => $status === EmployeeAccountCharge::STATUS_FULLY_PAID
                        ? CashAdvance::STATUS_FULLY_PAID
                        : ($postedTotal > 0 ? CashAdvance::STATUS_ONGOING : CashAdvance::STATUS_APPROVED),
                ]);
        }

        $this->writeHistory(
            charge: $charge->fresh(),
            cashAdvance: $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE ? CashAdvance::find($charge->source_id) : null,
            action: $remaining <= 0 ? 'fully_paid' : 'balance_updated',
            description: sprintf(
                'Updated account charge balance: charge_id=%d, paid_amount=%s, remaining_balance=%s, status=%s.',
                (int) $charge->id,
                number_format($paidAmount, 2, '.', ''),
                number_format($remaining, 2, '.', ''),
                $status
            ),
            oldValues: $old,
            newValues: $charge->fresh()->toArray(),
            actorUserId: $actorUserId
        );

        return $charge->fresh();
    }

    public function writeHistory(
        ?EmployeeAccountCharge $charge,
        ?CashAdvance $cashAdvance,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null
    ): void {
        EmployeeAccountChargeHistory::create([
            'employee_account_charge_id' => $charge?->id,
            'cash_advance_id' => $cashAdvance?->id,
            'employee_id' => $charge?->employee_id ?? $cashAdvance?->employee_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'actor_user_id' => $actorUserId ?? Auth::id(),
            'created_at' => now(),
        ]);
    }

    private function generateSchedule(
        EmployeeAccountCharge $charge,
        int $startMonth,
        int $startYear,
        int $startPayPeriod,
        int $payments,
        float $approvedAmount,
        float $deductionPerPayroll
    ): void {
        $charge->schedules()->delete();

        $remaining = round($approvedAmount, 2);
        $month = $startMonth;
        $year = $startYear;
        $period = $startPayPeriod;

        for ($x = 1; $x <= $payments && $remaining > 0; $x++) {
            $amount = min($deductionPerPayroll, $remaining);
            $remaining = round($remaining - $amount, 2);

            EmployeeAccountChargeSchedule::create([
                'employee_account_charge_id' => (int) $charge->id,
                'payroll_month' => $month,
                'payroll_year' => $year,
                'payroll_period' => $period,
                'scheduled_amount' => round($amount, 2),
                'deducted_amount' => 0,
                'remaining_after' => $remaining,
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $this->scheduleDueDate($month, $year, $period),
            ]);

            [$month, $year, $period] = $this->nextPayrollPeriod($month, $year, $period);
        }
    }

    private function generateProjectedSchedule(EmployeeAccountCharge $charge, Carbon $startDate, int $intervalDays, int $payments, float $approvedAmount, float $deductionPerPayroll): void
    {
        $charge->schedules()->whereNull('payroll_run_key')->delete();
        $remaining = round($approvedAmount, 2);
        $frequency = $this->scheduleCalculator->normalizeFrequency($charge->deduction_frequency ?? null, $intervalDays);
        foreach ($this->scheduleCalculator->payrollDates($startDate, $frequency, $payments) as $sequence => $scheduledDate) {
            if ($remaining <= 0) break;
            $amount = round(min($deductionPerPayroll, $remaining), 2);
            EmployeeAccountChargeSchedule::create([
                'employee_account_charge_id' => $charge->id,
                'installment_sequence' => $sequence,
                'scheduled_deduction_date' => $scheduledDate->toDateString(),
                'payroll_month' => $scheduledDate->month,
                'payroll_year' => $scheduledDate->year,
                'payroll_period' => null,
                'scheduled_amount' => $amount,
                'normal_amount' => $amount,
                'deducted_amount' => 0,
                'remaining_after' => round($remaining - $amount, 2),
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $scheduledDate->toDateString(),
            ]);
            $remaining = round($remaining - $amount, 2);
        }
    }

    private function generateCanonicalSchedule(EmployeeAccountCharge $charge, array $cutoffs, float $approvedAmount, string $coverageType = 'cutoff'): void
    {
        $charge->schedules()->delete();
        $count = count($cutoffs);
        if ($count < 1) {
            throw ValidationException::withMessages(['end_pay_period' => 'At least one eligible Cash Advance deduction Cut-off is required.']);
        }

        $regular = round($approvedAmount / $count, 2);
        $remaining = round($approvedAmount, 2);
        foreach ($cutoffs as $index => $cutoff) {
            $amount = $index === $count - 1 ? $remaining : min($regular, $remaining);
            $remaining = round($remaining - $amount, 2);
            EmployeeAccountChargeSchedule::create([
                'employee_account_charge_id' => (int) $charge->id,
                'installment_sequence' => $index + 1,
                'scheduled_deduction_date' => null,
                'payroll_month' => $cutoff->month,
                'payroll_year' => $cutoff->year,
                // Regular periods use 1-2. Weekly periods use 4-8 so they
                // cannot inherit a Regular Cut-Off schedule with the same
                // visible period number.
                'payroll_period' => $coverageType === 'weekly' ? $cutoff->period + 3 : $cutoff->cutoff,
                'payroll_coverage_type' => $coverageType,
                'scheduled_amount' => round($amount, 2),
                'normal_amount' => round($amount, 2),
                'deducted_amount' => 0,
                'remaining_after' => $remaining,
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $this->scheduleDueDate($cutoff->month, $cutoff->year, $coverageType === 'weekly' ? $cutoff->period + 3 : $cutoff->cutoff, $coverageType),
            ]);
        }
    }

    /** @param list<array<string, mixed>> $occurrences */
    private function generateCanonicalScheduleFromPlan(EmployeeAccountCharge $charge, array $occurrences): void
    {
        $charge->schedules()->delete();
        $count = count($occurrences);
        if ($count < 1) {
            throw ValidationException::withMessages(['payable_term_months' => 'At least one eligible Cash Advance payroll period is required.']);
        }

        $remaining = round((float) $charge->approved_amount, 2);
        $regular = round((float) $charge->deduction_per_payroll, 2);
        $coverageType = (string) $charge->cash_advance_coverage_type;

        foreach ($occurrences as $index => $occurrence) {
            $amount = $index === $count - 1 ? $remaining : min($regular, $remaining);
            $remaining = round($remaining - $amount, 2);
            EmployeeAccountChargeSchedule::create([
                'employee_account_charge_id' => (int) $charge->id,
                'installment_sequence' => $index + 1,
                'scheduled_deduction_date' => $occurrence['canonical_date'],
                'payroll_month' => $occurrence['month'],
                'payroll_year' => $occurrence['year'],
                'payroll_period' => $occurrence['payroll_period'],
                'payroll_coverage_type' => $coverageType,
                'scheduled_amount' => round($amount, 2),
                'normal_amount' => round($amount, 2),
                'deducted_amount' => 0,
                'remaining_after' => $remaining,
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $occurrence['canonical_date'],
            ]);
        }
    }

    private function nextPayrollPeriod(int $month, int $year, int $period): array
    {
        if ($period === 1) {
            return [$month, $year, 2];
        }

        $date = Carbon::create($year, $month, 1)->addMonth();

        return [(int) $date->month, (int) $date->year, 1];
    }

    private function scheduleDueDate(int $month, int $year, int $period, string $coverageType = 'cutoff'): string
    {
        $date = Carbon::create($year, $month, 1);

        if ($coverageType === 'weekly') {
            $visiblePeriod = $period - 3;
            $daysInMonth = $date->daysInMonth;
            $day = min($visiblePeriod * 7, $daysInMonth);

            return $date->day($day)->toDateString();
        }

        return $period === 1 ? $date->day(15)->toDateString() : $date->endOfMonth()->toDateString();
    }
}
