<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\PayrollDeductionArrear;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CashAdvanceAdditionalDeductionService
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvanceAdditionalDeductionResolver $resolver,
        private readonly PayrollDeductionScheduleService $payrollCutoffs
    )
    {
    }

    /** @return list<array{key: string, label: string, date: string, schedule_id: int}> */
    public function eligibleCutoffs(EmployeeAccountCharge $charge): array
    {
        if (! $this->chargeIsEligible($charge)) {
            return [];
        }

        return $charge->schedules()
            ->whereIn('status', [
                EmployeeAccountChargeSchedule::STATUS_PENDING,
                EmployeeAccountChargeSchedule::STATUS_PARTIAL,
                EmployeeAccountChargeSchedule::STATUS_DEDUCTED,
                EmployeeAccountChargeSchedule::STATUS_SKIPPED,
            ])
            ->orderBy('installment_sequence')
            ->get()
            ->map(function (EmployeeAccountChargeSchedule $schedule) use ($charge): ?array {
                $cutoff = $this->resolver->cutoffForSchedule($schedule);
                if (! $cutoff || $this->payrollHasBeenGenerated($charge, $schedule) || $this->scheduleHasFinancialActivity($schedule)) {
                    return null;
                }
                if ($this->payrollCutoffs->isReleasedForEmployee((int) $charge->employee_id, $cutoff)) {
                    return null;
                }

                return [
                    'key' => $cutoff->key(),
                    'label' => str_replace('Cutoff', 'Cut-off', $cutoff->label()),
                    'date' => $cutoff->canonicalDate(),
                    'schedule_id' => (int) $schedule->id,
                ];
            })
            ->filter()
            ->unique('key')
            ->values()
            ->all();
    }

    public function cutoffKeyForDate(mixed $date): string
    {
        return $this->resolver->cutoffForDate($date)->key();
    }

    public function cutoffLabelForDate(mixed $date): string
    {
        return $this->resolver->displayForDate($date);
    }

    public function request(EmployeeAccountCharge $charge, int $employeeId, array $data): CashAdvanceAdditionalDeductionRequest
    {
        return DB::transaction(function () use ($charge, $employeeId, $data): CashAdvanceAdditionalDeductionRequest {
            $charge = EmployeeAccountCharge::query()->whereKey($charge->id)->lockForUpdate()->firstOrFail();
            if ((int) $charge->employee_id !== $employeeId || ! $this->chargeIsEligible($charge)) {
                throw ValidationException::withMessages(['charge' => 'This cash advance is not eligible for an additional deduction request.']);
            }
            if (empty($data['authorization_confirmed'])) throw ValidationException::withMessages(['authorization_confirmed' => 'Salary-deduction authorization is required.']);
            if (CashAdvanceAdditionalDeductionRequest::query()->where('employee_account_charge_id', $charge->id)->where('status', CashAdvanceAdditionalDeductionRequest::STATUS_PENDING)->exists()) throw ValidationException::withMessages(['charge' => 'A pending request already exists for this cash advance.']);

            $cutoff = $this->assertEligibleCutoff($charge, (string) $data['requested_effective_cutoff'], 'requested_effective_cutoff');

            return CashAdvanceAdditionalDeductionRequest::create([
                'employee_account_charge_id' => $charge->id, 'employee_id' => $employeeId,
                'requested_amount' => round((float) $data['requested_amount'], 2),
                'requested_effective_date' => $cutoff->canonicalDate(),
                'authorization_confirmed' => true, 'employee_reason' => $data['employee_reason'] ?? null,
                'status' => CashAdvanceAdditionalDeductionRequest::STATUS_PENDING,
            ]);
        });
    }

    public function review(CashAdvanceAdditionalDeductionRequest $request, bool $approve, ?float $approvedAmount, ?string $reason, ?string $effectiveDate = null, ?string $remarks = null): CashAdvanceAdditionalDeductionRequest
    {
        return DB::transaction(function () use ($request, $approve, $approvedAmount, $reason, $effectiveDate, $remarks) {
            $request = CashAdvanceAdditionalDeductionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== CashAdvanceAdditionalDeductionRequest::STATUS_PENDING) throw ValidationException::withMessages(['status' => 'This request has already been reviewed.']);
            if (!$approve && trim((string) $reason) === '') throw ValidationException::withMessages(['rejection_reason' => 'A disapproval reason is required.']);
            $amount = round((float) ($approvedAmount ?? $request->requested_amount), 2);
            if ($approve && ($amount <= 0 || $amount > (float) $request->requested_amount)) throw ValidationException::withMessages(['approved_amount' => 'Approved additional deduction must be positive and no greater than requested.']);
            $charge = $request->accountCharge()->first();
            if ($approve) {
                $charge = EmployeeAccountCharge::query()->whereKey($charge?->id)->lockForUpdate()->firstOrFail();
                if (! $this->chargeIsEligible($charge)) throw ValidationException::withMessages(['charge' => 'This cash advance is no longer eligible for an additional deduction.']);
            }
            $requestedCutoff = $this->resolver->cutoffForDate($request->requested_effective_date);
            $approvedCutoff = $approve
                ? $this->assertEligibleCutoff($charge, $effectiveDate ?: $requestedCutoff->key(), 'approved_effective_cutoff')
                : null;
            if ($approve && $approvedCutoff->compare($requestedCutoff) < 0) throw ValidationException::withMessages(['approved_effective_cutoff' => 'The approved effective Cut-off cannot precede the requested Cut-off.']);
            $effective = $approvedCutoff?->canonicalDate();
            $request->update(['status' => $approve ? CashAdvanceAdditionalDeductionRequest::STATUS_APPROVED : CashAdvanceAdditionalDeductionRequest::STATUS_REJECTED, 'approved_amount' => $approve ? $amount : null, 'approved_effective_date' => $approve ? $effective : null, 'rejection_reason' => $approve ? null : $reason, 'reviewer_remarks' => $remarks, 'reviewed_by_user_id' => Auth::id(), 'reviewed_at' => now()]);
            if ($approve) {
                $charge->update(['additional_recurring_deduction' => $amount, 'additional_deduction_effective_date' => $effective]);
                $this->recalculateProjectedSchedule($charge->fresh(['additionalDeductionRequests']));
            }
            $this->accountChargeService->writeHistory($charge, $charge?->cashAdvance, $approve ? 'additional_deduction_approved' : 'additional_deduction_rejected', $approve
                ? sprintf('Approved additional recurring deduction: charge_id=%d, amount=%0.2f, effective_cutoff=%s.', (int) ($charge?->id ?? 0), $amount, str_replace('Cutoff', 'Cut-off', $approvedCutoff?->label() ?? ''))
                : sprintf('Disapproved additional recurring deduction: charge_id=%d, reason=%s.', (int) ($charge?->id ?? 0), (string) $reason), null, $request->toArray(), Auth::id());
            return $request->fresh();
        });
    }

    public function recalculateProjectedSchedule(EmployeeAccountCharge $charge): void
    {
        $rows = $charge->schedules()
            ->whereNull('payroll_run_key')
            ->whereIn('status', [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL])
            ->orderBy('installment_sequence')
            ->lockForUpdate()
            ->get();

        $remaining = round((float) $charge->remaining_balance, 2);

        foreach ($rows as $row) {
            $cutoff = $this->resolver->cutoffForSchedule($row);
            $base = round(max(0, (float) $row->scheduled_amount - (float) $row->deducted_amount), 2);
            $additional = $cutoff ? $this->resolver->effectiveAmount($charge, $cutoff) : 0.0;
            $total = round(min($remaining, $base + $additional), 2);
            $remaining = round(max(0, $remaining - $total), 2);
            $row->update([
                'normal_amount' => $base,
                'projected_additional_amount' => $additional,
                'projected_total_amount' => $total,
                'remaining_after' => $remaining,
            ]);

            if ($remaining <= 0) {
                break;
            }
        }
    }

    /**
     * Return the canonical schedule rows that belong in the projected view.
     * Historical/generated rows remain visible, but projected rows after the
     * first zero-balance payoff row are not emitted.
     */
    public function projectedScheduleRows(EmployeeAccountCharge $charge): Collection
    {
        $schedules = $charge->relationLoaded('schedules')
            ? $charge->schedules
            : $charge->schedules()->get();

        $result = collect();
        foreach ($schedules->sortBy(fn (EmployeeAccountChargeSchedule $schedule): string => sprintf(
            '%010d-%010d',
            (int) ($schedule->installment_sequence ?? PHP_INT_MAX),
            (int) $schedule->id
        ))->values() as $schedule) {
            $result->push($schedule);

            if ($this->isFinalProjectedPayoffRow($schedule)) {
                break;
            }
        }

        return $result->values();
    }

    public function projectedCompletionLabel(EmployeeAccountCharge $charge): string
    {
        $terminal = $this->projectedScheduleRows($charge)
            ->filter(fn (EmployeeAccountChargeSchedule $schedule): bool => $this->isFinalProjectedPayoffRow($schedule))
            ->last();

        if ($terminal) {
            $cutoff = $this->resolver->cutoffForSchedule($terminal);
            if ($cutoff) {
                return str_replace('Cutoff', 'Cut-off', $cutoff->label());
            }

            return optional($terminal->scheduled_deduction_date)->format('Y-m-d') ?? '';
        }

        return $charge->endCutoffLabel()
            ?: optional($charge->schedules
                ->whereNull('payroll_run_key')
                ->whereIn('status', [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL])
                ->sortByDesc('scheduled_deduction_date')
                ->first()?->scheduled_deduction_date)->format('Y-m-d');
    }

    private function assertEligibleCutoff(EmployeeAccountCharge $charge, string $key, string $field): PayrollCutoff
    {
        $cutoff = $this->resolver->parseKey($key, $field);
        $eligible = collect($this->eligibleCutoffs($charge))->firstWhere('key', $cutoff->key());
        if (! $eligible) {
            throw ValidationException::withMessages([
                $field => 'The selected cutoff is no longer available because payroll has already been generated. Select another eligible scheduled Cut-off.',
            ]);
        }

        return $cutoff;
    }

    private function chargeIsEligible(EmployeeAccountCharge $charge): bool
    {
        return $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
            && (float) $charge->remaining_balance > 0
            && in_array($charge->status, [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING], true);
    }

    private function payrollHasBeenGenerated(EmployeeAccountCharge $charge, EmployeeAccountChargeSchedule $schedule): bool
    {
        if (! Schema::hasTable('payrelease') || ! Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')) {
            return false;
        }

        $query = DB::table('payrelease')
            ->where('emid', (int) $charge->employee_id)
            ->where('employee_account_charge_schedule_id', (int) $schedule->id);

        if (Schema::hasColumn('payrelease', 'employee_account_charge_id')) {
            $query->where('employee_account_charge_id', (int) $charge->id);
        }

        return $query->exists();
    }

    private function isFinalProjectedPayoffRow(EmployeeAccountChargeSchedule $schedule): bool
    {
        return $schedule->payroll_run_key === null
            && in_array($schedule->status, [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL], true)
            && $schedule->remaining_after !== null
            && (float) $schedule->remaining_after <= 0;
    }

    private function scheduleHasFinancialActivity(EmployeeAccountChargeSchedule $schedule): bool
    {
        $posted = $schedule->deductions()
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->get(['employee_id', 'employee_account_charge_id', 'payroll_run_key']);
        foreach ($posted as $deduction) {
            $belongsToRegenerableDraft = Schema::hasTable('payrelease')
                && DB::table('payrelease')
                    ->where('emid', $deduction->employee_id)
                    ->where('employee_account_charge_id', $deduction->employee_account_charge_id)
                    ->where('employee_account_charge_schedule_id', $schedule->id)
                    ->when($deduction->payroll_run_key, fn ($query, $runKey) => $query->where('payroll_run_key', $runKey))
                    ->where('payrel', false)
                    ->exists();
            if (! $belongsToRegenerableDraft) {
                return true;
            }
        }

        if (! Schema::hasTable('payroll_deduction_arrears')) {
            return false;
        }

        $openArrears = PayrollDeductionArrear::query()
                ->where('source_type', PayrollDeductionArrear::SOURCE_CASH_ADVANCE)
                ->where('employee_account_charge_schedule_id', $schedule->id)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->where('remaining_amount', '>', 0)
                ->get(['employee_id', 'created_payroll_run_key']);
        foreach ($openArrears as $arrear) {
            $belongsToRegenerableDraft = Schema::hasTable('payrelease')
                && DB::table('payrelease')
                    ->where('emid', $arrear->employee_id)
                    ->where('payroll_run_key', $arrear->created_payroll_run_key)
                    ->where('payrel', false)
                    ->exists();
            if (! $belongsToRegenerableDraft) {
                return true;
            }
        }

        return false;
    }
}
