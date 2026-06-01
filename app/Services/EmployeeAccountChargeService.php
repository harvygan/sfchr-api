<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\DeductionModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeHistory;
use App\Models\EmployeeAccountChargeSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeAccountChargeService
{
    public function approveCashAdvance(CashAdvance $cashAdvance, array $data, ?int $actorUserId = null): EmployeeAccountCharge
    {
        $actorUserId ??= Auth::id();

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
        $deductionPerPayroll = round((float) $data['deduction_per_payroll'], 2);
        $payrollAmortizedAmount = $approvedAmount;
        $numberOfPayments = $deductionPerPayroll > 0
            ? (int) ceil($payrollAmortizedAmount / $deductionPerPayroll)
            : (int) $data['number_of_payments'];

        if ($approvedAmount <= 0 || $deductionPerPayroll <= 0 || $numberOfPayments <= 0 || $payrollAmortizedAmount <= 0) {
            throw ValidationException::withMessages([
                'amortization' => 'Approved amount, deduction amount, and number of payments must create a payroll-deductible balance greater than zero.',
            ]);
        }

        $deductionId = (int) ($data['deduction_id'] ?? $this->cashAdvanceDeductionId());
        $startMonth = (int) $data['start_month'];
        $startYear = (int) $data['start_year'];
        $startPayPeriod = (int) $data['start_pay_period'];
        $remarks = $data['remarks'] ?? null;

        return DB::transaction(function () use (
            $cashAdvance,
            $approvedAmount,
            $deductionPerPayroll,
            $numberOfPayments,
            $payrollAmortizedAmount,
            $deductionId,
            $startMonth,
            $startYear,
            $startPayPeriod,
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
                'number_of_payments' => $numberOfPayments,
                'retention_amount' => 0,
                'start_month' => $startMonth,
                'start_year' => $startYear,
                'start_pay_period' => $startPayPeriod,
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

            $this->generateSchedule(
                charge: $charge,
                startMonth: $startMonth,
                startYear: $startYear,
                startPayPeriod: $startPayPeriod,
                payments: $numberOfPayments,
                approvedAmount: $payrollAmortizedAmount,
                deductionPerPayroll: $deductionPerPayroll
            );

            $lastSchedule = $charge->schedules()
                ->orderByDesc('payroll_year')
                ->orderByDesc('payroll_month')
                ->orderByDesc('payroll_period')
                ->first();

            if ($lastSchedule) {
                $charge->update([
                    'end_month' => (int) $lastSchedule->payroll_month,
                    'end_year' => (int) $lastSchedule->payroll_year,
                    'end_pay_period' => (int) $lastSchedule->payroll_period,
                ]);
            }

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
                    'Created amortization schedule for cash advance: charge_id=%d, start=%04d-%02d period=%d, end=%04d-%02d period=%d.',
                    (int) $charge->id,
                    (int) $charge->start_year,
                    (int) $charge->start_month,
                    (int) $charge->start_pay_period,
                    (int) $charge->end_year,
                    (int) $charge->end_month,
                    (int) $charge->end_pay_period
                ),
                oldValues: null,
                newValues: $charge->schedules()->get()->toArray(),
                actorUserId: $actorUserId
            );

            return $charge->fresh(['schedules']);
        });
    }

    public function rejectCashAdvance(CashAdvance $cashAdvance, string $reason, ?int $actorUserId = null): void
    {
        $actorUserId ??= Auth::id();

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
                'status' => 'Only pending cash advance requests can be rejected.',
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
                    'status' => 'This vale request is no longer eligible for HR/Payroll rejection.',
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
                    'Rejected cash advance request: cash_advance_id=%d, employee_id=%d, reason=%s.',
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
            : ((float) $postedTotal > 0 ? EmployeeAccountCharge::STATUS_ONGOING : $charge->status);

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

    private function nextPayrollPeriod(int $month, int $year, int $period): array
    {
        if ($period === 1) {
            return [$month, $year, 2];
        }

        $date = Carbon::create($year, $month, 1)->addMonth();

        return [(int) $date->month, (int) $date->year, 1];
    }

    private function scheduleDueDate(int $month, int $year, int $period): string
    {
        $date = Carbon::create($year, $month, 1);

        return $period === 1
            ? $date->day(15)->toDateString()
            : $date->endOfMonth()->toDateString();
    }
}
