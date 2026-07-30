<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\CashAdvance;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\EmployeeAccountChargeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeAccountChargeDeductionService
{
    public const PAYTYPE_ACCOUNT_CHARGE = 5;

    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService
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
            ->where('payroll_period', $period)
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
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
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
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);
            }
        }
    }

    public function dueRowsForEmployee(int $employeeId, int $month, int $year, int $period): Collection
    {
        return EmployeeAccountChargeSchedule::query()
            ->with(['accountCharge.deduction'])
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->where('payroll_period', $period)
            ->whereIn('status', [
                EmployeeAccountChargeSchedule::STATUS_PENDING,
                EmployeeAccountChargeSchedule::STATUS_PARTIAL,
            ])
            ->whereHas('accountCharge', function ($query) use ($employeeId) {
                $query->where('employee_id', $employeeId)
                    ->where('authorized_for_deduction', true)
                    ->where('remaining_balance', '>', 0)
                    ->whereIn('status', [
                        EmployeeAccountCharge::STATUS_APPROVED,
                        EmployeeAccountCharge::STATUS_ACTIVE,
                        EmployeeAccountCharge::STATUS_ONGOING,
                    ]);
            })
            ->orderBy('id')
            ->get()
            ->map(function (EmployeeAccountChargeSchedule $schedule) {
                $charge = $schedule->accountCharge;
                $amount = min(
                    round((float) $schedule->scheduled_amount - (float) $schedule->deducted_amount, 2),
                    round((float) $charge->remaining_balance, 2)
                );

                return (object) [
                    'payid' => (int) $charge->deduction_id,
                    'amount' => round(max(0, $amount), 2),
                    'lnid' => 0,
                    'ssscon' => (int) ($charge->deduction?->ssscon ?? 0),
                    'employee_account_charge_id' => (int) $charge->id,
                    'employee_account_charge_schedule_id' => (int) $schedule->id,
                    'charge_source_type' => (string) $charge->source_type,
                ];
            })
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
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
        ?int $actorUserId = null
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
            $actorUserId
        ) {
            $ledger = EmployeeAccountChargeDeduction::query()->updateOrCreate(
                [
                    'employee_account_charge_id' => $chargeId,
                    'payroll_month' => $month,
                    'payroll_year' => $year,
                    'payroll_period' => $period,
                ],
                [
                    'employee_account_charge_schedule_id' => $scheduleId,
                    'employee_id' => $employeeId,
                    'deduction_id' => $deductionId,
                    'amount' => round($amount, 2),
                    'payrelease_emid' => $employeeId,
                    'payrelease_payid' => $deductionId,
                    'payrelease_paytype' => self::PAYTYPE_ACCOUNT_CHARGE,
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

            $charge = EmployeeAccountCharge::find($chargeId);
            if ($charge) {
                $this->accountChargeService->recomputeChargeTotals($charge, $actorUserId);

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
            }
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

    private function cashAdvanceForCharge(EmployeeAccountCharge $charge): ?CashAdvance
    {
        if ($charge->source_type !== EmployeeAccountCharge::SOURCE_CASH_ADVANCE || !$charge->source_id) {
            return null;
        }

        return CashAdvance::find($charge->source_id);
    }
}
