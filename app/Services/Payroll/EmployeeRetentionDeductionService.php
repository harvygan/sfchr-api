<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionScheduleCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeRetentionDeductionService
{
    public const PAYTYPE_RETENTION = 6;
    public const DEDUCTION_CODE = 'RETENTION_SAVINGS';

    public function __construct(
        private readonly EmployeeRetentionService $retentionService
        ,private readonly RetentionScheduleCalculator $scheduleCalculator
    ) {
    }

    public function dueRowsForEmployee(int $employeeId, int $month, int $year, int $period, ?string $coverageTo = null, string $coverageType = 'cutoff'): array
    {
        $deductionId = $this->retentionDeductionId();
        if (!$deductionId) return [];
        return $this->retentionService->activeSettings($employeeId)
            ->filter(function ($setting) use ($year, $month, $period, $coverageTo, $coverageType) {
                $setting->loadMissing('retentionRequest');
                $contributed = EmployeeRetentionTransaction::query()->where('retention_setting_id', $setting->id)->sum('amount');
                $remaining = $setting->retentionRequest?->total_amount === null || (float) $setting->retentionRequest->total_amount - (float) $contributed > 0;
                return (float) $setting->deduction_amount > 0 && $remaining && $this->scheduleCalculator->isDue($setting, $year, $month, $period, $coverageTo, $coverageType);
            })->map(function ($setting) use ($deductionId, $employeeId, $month, $year, $period, $coverageType, $coverageTo) {
                $contributed = (float) EmployeeRetentionTransaction::query()
                    ->where('retention_setting_id', $setting->id)
                    ->sum('amount');
                $remaining = max(0, round((float) ($setting->retentionRequest?->total_amount ?? 0) - $contributed, 2));
                $amount = min(round((float) $setting->deduction_amount, 2), $remaining);

                return (object) [
                    'payid' => $deductionId,
                    'amount' => $amount,
                    'setting_id' => (int) $setting->id,
                    'retention_source_type' => 'payroll_deduction',
                    'payroll_run_key' => $this->payrollReference($employeeId, $month, $year, $period) . ':setting:' . $setting->id,
                    'payroll_coverage_type' => $coverageType,
                    'payroll_coverage_to' => $coverageTo,
                ];
            })->values()->all();
    }

    public function dueRowForEmployee(int $employeeId, int $month, int $year, int $period, ?string $coverageTo = null, string $coverageType = 'cutoff'): ?object
    {
        return $this->dueRowsForEmployee($employeeId, $month, $year, $period, $coverageTo, $coverageType)[0] ?? null;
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
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        return DB::transaction(function () use ($employeeId, $month, $year, $period, $amount, $actorUserId, $reverseExisting, $coverageType, $coverageFrom, $coverageTo, $payrollRunKey, $retentionSettingId) {
            if ($reverseExisting) {
                $this->reverseForPayrollScope([$employeeId], $month, $year, $period, $actorUserId);
            }

            if ($retentionSettingId && $payrollRunKey) {
                $existing = EmployeeRetentionTransaction::query()
                    ->where('retention_setting_id', $retentionSettingId)
                    ->where('payroll_run_key', $payrollRunKey)
                    ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
                    ->whereNotExists(function ($query) {
                        $query->select(DB::raw(1))->from('employee_retention_transactions as reversal')
                            ->whereRaw("reversal.reference_no = CONCAT('reversal:', employee_retention_transactions.id)");
                    })->first();
                if ($existing) return $existing;
            }

            $setting = $retentionSettingId ? EmployeeRetentionSetting::query()->whereKey($retentionSettingId)->lockForUpdate()->first() : null;
            if ($setting && $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                throw new \RuntimeException('Retention setting is no longer active.');
            }
            $request = $setting?->retentionRequest;
            $contributed = $retentionSettingId ? EmployeeRetentionTransaction::query()->where('retention_setting_id', $retentionSettingId)->sum('amount') : 0;
            $remaining = $request?->total_amount !== null ? max(0, round((float) $request->total_amount - (float) $contributed, 2)) : $amount;
            $amount = min($amount, $remaining);
            if ($amount <= 0) return $retentionSettingId ? EmployeeRetentionTransaction::query()->where('retention_setting_id', $retentionSettingId)->latest('id')->firstOrFail() : throw new \RuntimeException('Retention amount is already complete.');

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
                referenceNo: $this->payrollReference($employeeId, $month, $year, $period) . ':setting:' . ($retentionSettingId ?: 0),
                payrollMonth: $month,
                payrollYear: $year,
                payrollPeriod: $period,
                actorUserId: $actorUserId
                ,retentionSettingId: $retentionSettingId
                ,payrollRunKey: $payrollRunKey
                ,payrollCoverageType: $coverageType
                ,payrollCoverageFrom: $coverageFrom
                ,payrollCoverageTo: $coverageTo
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
                    actorUserId: $actorUserId,
                    retentionSettingId: $posted->retention_setting_id,
                    payrollRunKey: $posted->payroll_run_key,
                    payrollCoverageType: $posted->payroll_coverage_type,
                    payrollCoverageFrom: $posted->payroll_coverage_from,
                    payrollCoverageTo: $posted->payroll_coverage_to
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
                    actorUserId: $actorUserId,
                    retentionSettingId: $posted->retention_setting_id,
                    payrollRunKey: $posted->payroll_run_key,
                    payrollCoverageType: $posted->payroll_coverage_type,
                    payrollCoverageFrom: $posted->payroll_coverage_from,
                    payrollCoverageTo: $posted->payroll_coverage_to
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

}
