<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\CashAdvanceScheduleCalculator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class CashAdvanceAdditionalDeductionService
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvanceScheduleCalculator $scheduleCalculator
    )
    {
    }
    public function request(EmployeeAccountCharge $charge, int $employeeId, array $data): CashAdvanceAdditionalDeductionRequest
    {
        if ((int) $charge->employee_id !== $employeeId || $charge->source_type !== EmployeeAccountCharge::SOURCE_CASH_ADVANCE || $charge->remaining_balance <= 0 || !in_array($charge->status, [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING], true)) {
            throw ValidationException::withMessages(['charge' => 'This cash advance is not eligible for an additional deduction request.']);
        }
        if (empty($data['authorization_confirmed'])) throw ValidationException::withMessages(['authorization_confirmed' => 'Salary-deduction authorization is required.']);
        if (CashAdvanceAdditionalDeductionRequest::query()->where('employee_account_charge_id', $charge->id)->where('status', CashAdvanceAdditionalDeductionRequest::STATUS_PENDING)->exists()) throw ValidationException::withMessages(['charge' => 'A pending request already exists for this cash advance.']);
        return CashAdvanceAdditionalDeductionRequest::create([
            'employee_account_charge_id' => $charge->id, 'employee_id' => $employeeId,
            'requested_amount' => round((float) $data['requested_amount'], 2),
            'requested_effective_date' => $data['requested_effective_date'],
            'authorization_confirmed' => true, 'employee_reason' => $data['employee_reason'] ?? null,
            'status' => CashAdvanceAdditionalDeductionRequest::STATUS_PENDING,
        ]);
    }

    public function review(CashAdvanceAdditionalDeductionRequest $request, bool $approve, ?float $approvedAmount, ?string $reason, ?string $effectiveDate = null, ?string $remarks = null): CashAdvanceAdditionalDeductionRequest
    {
        return DB::transaction(function () use ($request, $approve, $approvedAmount, $reason, $effectiveDate, $remarks) {
            $request = CashAdvanceAdditionalDeductionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== CashAdvanceAdditionalDeductionRequest::STATUS_PENDING) throw ValidationException::withMessages(['status' => 'This request has already been reviewed.']);
            if (!$approve && trim((string) $reason) === '') throw ValidationException::withMessages(['rejection_reason' => 'A rejection reason is required.']);
            $amount = round((float) ($approvedAmount ?? $request->requested_amount), 2);
            if ($approve && ($amount <= 0 || $amount > (float) $request->requested_amount)) throw ValidationException::withMessages(['approved_amount' => 'Approved additional deduction must be positive and no greater than requested.']);
            $effective = $effectiveDate ?: optional($request->requested_effective_date)->format('Y-m-d');
            if ($approve && $effective && Carbon::parse($effective)->lt(Carbon::parse($request->requested_effective_date))) throw ValidationException::withMessages(['approved_effective_date' => 'The approved effective date cannot precede the requested effective date.']);
            $charge = $request->accountCharge()->first();
            if ($approve) {
                $charge = EmployeeAccountCharge::query()->whereKey($charge?->id)->lockForUpdate()->firstOrFail();
                if ((float) $charge->remaining_balance <= 0 || !in_array($charge->status, [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING], true)) throw ValidationException::withMessages(['charge' => 'This cash advance is no longer eligible for an additional deduction.']);
            }
            $request->update(['status' => $approve ? CashAdvanceAdditionalDeductionRequest::STATUS_APPROVED : CashAdvanceAdditionalDeductionRequest::STATUS_REJECTED, 'approved_amount' => $approve ? $amount : null, 'approved_effective_date' => $approve ? $effective : null, 'rejection_reason' => $approve ? null : $reason, 'reviewer_remarks' => $remarks, 'reviewed_by_user_id' => Auth::id(), 'reviewed_at' => now()]);
            if ($approve) {
                $charge->update(['additional_recurring_deduction' => $amount, 'additional_deduction_effective_date' => $effective]);
                $this->recalculateProjectedSchedule($charge->fresh(), Carbon::parse($effective), $amount);
            }
            $this->accountChargeService->writeHistory($charge, $charge?->cashAdvance, $approve ? 'additional_deduction_approved' : 'additional_deduction_rejected', $approve
                ? sprintf('Approved additional recurring deduction: charge_id=%d, amount=%0.2f, effective_date=%s.', (int) ($charge?->id ?? 0), $amount, $effective)
                : sprintf('Rejected additional recurring deduction: charge_id=%d, reason=%s.', (int) ($charge?->id ?? 0), (string) $reason), null, $request->toArray(), Auth::id());
            return $request->fresh();
        });
    }

    private function recalculateProjectedSchedule(EmployeeAccountCharge $charge, Carbon $effectiveDate, float $additionalAmount): void
    {
        $rows = $charge->schedules()
            ->whereNull('payroll_run_key')
            ->whereIn('status', [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL])
            ->orderBy('installment_sequence')
            ->lockForUpdate()
            ->get();

        $remaining = round((float) $charge->remaining_balance, 2);
        $base = round((float) $charge->deduction_per_payroll, 2);
            $lastDate = $rows->max('scheduled_deduction_date');
        $lastSequence = (int) ($rows->max('installment_sequence') ?? -1);

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                $row->delete();
                continue;
            }
            $date = $row->scheduled_deduction_date ? Carbon::parse($row->scheduled_deduction_date) : Carbon::parse($row->due_date);
            $additional = $date->gte($effectiveDate) ? $additionalAmount : 0.0;
            $total = round(min($remaining, $base + $additional), 2);
            $remaining = round($remaining - $total, 2);
            $row->update([
                'normal_amount' => $base,
                'projected_additional_amount' => $additional,
                'projected_total_amount' => $total,
                'remaining_after' => $remaining,
            ]);
            $lastDate = $date;
        }

        $frequency = $this->scheduleCalculator->normalizeFrequency($charge->deduction_frequency ?? null, (int) $charge->deduction_interval_days);
        while ($remaining > 0 && $lastDate instanceof Carbon) {
            $lastSequence++;
            $lastDate = $this->scheduleCalculator->nextPayrollDate($lastDate, $frequency);
            $additional = $lastDate->gte($effectiveDate) ? $additionalAmount : 0.0;
            $total = round(min($remaining, $base + $additional), 2);
            $remaining = round($remaining - $total, 2);
            EmployeeAccountChargeSchedule::create([
                'employee_account_charge_id' => $charge->id,
                'installment_sequence' => $lastSequence,
                'scheduled_deduction_date' => $lastDate->toDateString(),
                'payroll_month' => $lastDate->month,
                'payroll_year' => $lastDate->year,
                'payroll_period' => null,
                'scheduled_amount' => $base,
                'normal_amount' => $base,
                'projected_additional_amount' => $additional,
                'projected_total_amount' => $total,
                'deducted_amount' => 0,
                'remaining_after' => $remaining,
                'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                'due_date' => $lastDate->toDateString(),
            ]);
        }
    }
}
