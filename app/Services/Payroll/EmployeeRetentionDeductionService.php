<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Services\EmployeeRetentionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeRetentionDeductionService
{
    public const PAYTYPE_RETENTION = 6;
    public const DEDUCTION_CODE = 'RETENTION_SAVINGS';

    public function __construct(
        private readonly EmployeeRetentionService $retentionService
    ) {
    }

    public function dueRowForEmployee(int $employeeId, int $month, int $year, int $period): ?object
    {
        $setting = $this->retentionService->activeSetting($employeeId);

        if (!$setting || (float) $setting->deduction_amount <= 0) {
            return null;
        }

        $setting->loadMissing('retentionRequest');

        if (!$this->isDueForPayrollPeriod($setting, $month, $year, $period)) {
            return null;
        }

        $deductionId = $this->retentionDeductionId();
        if (!$deductionId) {
            return null;
        }

        return (object) [
            'payid' => $deductionId,
            'amount' => round((float) $setting->deduction_amount, 2),
            'setting_id' => (int) $setting->id,
            'retention_source_type' => 'payroll_deduction',
        ];
    }

    public function postPayrollDeduction(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        float $amount,
        ?int $actorUserId = null,
        bool $reverseExisting = true
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        return DB::transaction(function () use ($employeeId, $month, $year, $period, $amount, $actorUserId, $reverseExisting) {
            if ($reverseExisting) {
                $this->reverseForPayrollScope([$employeeId], $month, $year, $period, $actorUserId);
            }

            return $this->retentionService->createTransaction(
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
                referenceNo: $this->payrollReference($employeeId, $month, $year, $period),
                payrollMonth: $month,
                payrollYear: $year,
                payrollPeriod: $period,
                actorUserId: $actorUserId
            );
        });
    }

    public function reverseTransactionsByIds(Collection|array $transactionIds, ?int $actorUserId = null): void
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

        DB::transaction(function () use ($transactionIds, $actorUserId) {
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
                    remarks: sprintf(
                        'Reversed retention payroll deduction during flexible payroll regeneration: transaction_id=%d.',
                        (int) $posted->id
                    ),
                    sourceType: 'payroll_regeneration',
                    referenceNo: $reversalReference,
                    payrollMonth: (int) $posted->payroll_month,
                    payrollYear: (int) $posted->payroll_year,
                    payrollPeriod: (int) $posted->payroll_period,
                    actorUserId: $actorUserId
                );
            }
        });
    }

    public function reverseForPayrollScope(Collection|array $employeeIds, int $month, int $year, int $period, ?int $actorUserId = null): void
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

        DB::transaction(function () use ($employeeIds, $month, $year, $period, $actorUserId) {
            $postedRows = EmployeeRetentionTransaction::query()
                ->whereIn('employee_id', $employeeIds->all())
                ->where('payroll_month', $month)
                ->where('payroll_year', $year)
                ->where('payroll_period', $period)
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
                    actorUserId: $actorUserId
                );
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

    private function isDueForPayrollPeriod(EmployeeRetentionSetting $setting, int $month, int $year, int $period): bool
    {
        if ($setting->ended_at) {
            $effectiveEndPeriod = (int) $setting->ended_at->day <= 15 ? 1 : 2;
            $effectiveEndKey = ((int) $setting->ended_at->year * 10000)
                + ((int) $setting->ended_at->month * 100)
                + $effectiveEndPeriod;
            $currentKey = ($year * 10000) + ($month * 100) + $period;

            if ($currentKey > $effectiveEndKey) {
                return false;
            }
        }

        $request = $setting->retentionRequest;

        if (!$request || !$request->start_month || !$request->start_year) {
            return true;
        }

        $startPeriod = $request->start_pay_period ?: 1;
        $currentKey = ($year * 10000) + ($month * 100) + $period;
        $startKey = ((int) $request->start_year * 10000) + ((int) $request->start_month * 100) + (int) $startPeriod;

        if ($currentKey < $startKey) {
            return false;
        }

        if (!$request->deduction_end_date) {
            return true;
        }

        $endDate = $request->deduction_end_date;
        $endPeriod = (int) $endDate->day <= 15 ? 1 : 2;
        $endKey = ((int) $endDate->year * 10000) + ((int) $endDate->month * 100) + $endPeriod;

        return $currentKey <= $endKey;
    }
}
