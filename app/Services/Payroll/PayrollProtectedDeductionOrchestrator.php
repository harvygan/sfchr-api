<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeAccountCharge;
use App\Models\PayrollDeductionArrear;
use App\Models\PayrollDeductionArrearResolution;
use App\Support\MoneyCents;
use App\ValueObjects\Payroll\PayrollDeductionArrearRequest;
use App\ValueObjects\Payroll\PayrollDeductionArrearSource;
use App\ValueObjects\Payroll\PayrollDeductionCapacityInput;
use App\ValueObjects\Payroll\ProtectedDeductionCandidate;
use App\ValueObjects\Payroll\ProtectedDeductionDecision;
use Illuminate\Support\Collection;

/**
 * Domain orchestration around the pure protected-deduction capacity engine.
 *
 * This class owns no generic/statutory classification: PayrollSalaryGenerationService
 * supplies net-before-protected and the current canonical CA/Retention rows;
 * Government Loan candidates are discovered from their canonical ledger domain.
 */
final class PayrollProtectedDeductionOrchestrator
{
    public function __construct(
        private readonly PayrollDeductionCapacityService $capacityService,
        private readonly PayrollDeductionPolicyService $policyService,
        private readonly PayrollDeductionArrearsService $arrearsService,
        private readonly GovernmentLoanDeductionService $governmentLoanDeductions,
        private readonly EmployeeAccountChargeDeductionService $accountChargeDeductions,
        private readonly EmployeeRetentionDeductionService $retentionDeductions,
    ) {
    }

    /**
     * @param iterable<object> $currentCashAdvanceRows
     * @param iterable<object> $currentRetentionRows
     * @return list<array<string, mixed>> Payroll-release deduction rows.
     */
    public function process(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        int $netBeforeProtectedCents,
        string $payrollRunKey,
        string $coverageType,
        ?string $coverageFrom,
        ?string $coverageTo,
        iterable $currentCashAdvanceRows,
        iterable $currentRetentionRows,
    ): array {
        $protectedRunKey = self::protectedRunKey($payrollRunKey, $employeeId);
        $groups = $this->governmentLoanDeductions->groupsForEmployee($employeeId, $year, $month, $period, $coverageType);
        $groups += $this->cashAdvanceGroups($employeeId, $currentCashAdvanceRows, $period, $coverageType);
        $groups += $this->retentionGroups($employeeId, $currentRetentionRows);

        $candidates = [];
        foreach ($groups as $key => $group) {
            $candidates[] = new ProtectedDeductionCandidate(
                key: $key,
                type: $group['type'],
                sourceReference: $group['source_id'],
                sequence: (int) ($group['sequence'] ?? $group['source_id']),
                currentDueCents: $group['current_cents'],
                arrearsDueCents: $group['arrears_cents'],
                label: $group['label'],
                scheduleReferences: $group['current_rows']->pluck($group['schedule_key'])->map(fn ($id): int => (int) $id)->all(),
            );
        }

        if ($candidates === []) {
            return [];
        }

        $result = $this->capacityService->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: $netBeforeProtectedCents,
            minimumTakeHomeCents: $this->policyService->minimumTakeHomeCents(),
            candidates: $candidates,
            context: compact('employeeId', 'month', 'year', 'period', 'payrollRunKey'),
        ));

        $releaseRows = [];
        foreach ($groups as $key => $group) {
            $decision = $result->decisionFor($key);
            if (! $decision) {
                continue;
            }

            if ($decision->status === ProtectedDeductionDecision::STATUS_DEDUCTED) {
                $releaseRows = array_merge($releaseRows, $this->postApprovedGroup(
                    group: $group,
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $period,
                    payrollRunKey: $payrollRunKey,
                    protectedRunKey: $protectedRunKey,
                    coverageType: $coverageType,
                    coverageFrom: $coverageFrom,
                    coverageTo: $coverageTo,
                ));
                continue;
            }

            if (in_array($decision->status, [
                ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME,
                ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY,
            ], true)) {
                $this->deferCurrentRows(
                    group: $group,
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $period,
                    coverageType: $coverageType,
                    protectedRunKey: $protectedRunKey,
                    reasonCode: $decision->reasonCode ?? 'minimum_take_home',
                );
            }
        }

        return $releaseRows;
    }

    public function reverseForPayrollRun(string $payrollRunKey, int $employeeId): void
    {
        $this->governmentLoanDeductions->reverseForPayrollRun($payrollRunKey, $employeeId);
        $this->arrearsService->reverseForPayrollRun(self::protectedRunKey($payrollRunKey, $employeeId));
    }

    public static function protectedRunKey(string $payrollRunKey, int $employeeId): string
    {
        return $payrollRunKey.':protected:employee:'.$employeeId;
    }

    /** @param iterable<object> $currentRows @return array<string, array<string, mixed>> */
    private function cashAdvanceGroups(int $employeeId, iterable $currentRows, int $period, string $coverageType): array
    {
        $groups = [];
        $combinedRegular = $coverageType === 'cutoff' && $period === 3;
        foreach ($currentRows as $row) {
            if (($row->charge_source_type ?? '') !== EmployeeAccountCharge::SOURCE_CASH_ADVANCE) {
                continue;
            }

            $chargeId = (int) ($row->employee_account_charge_id ?? 0);
            if (! $chargeId) {
                continue;
            }
            $atomicPeriod = $combinedRegular ? (int) ($row->atomic_payroll_period ?? 0) : 0;
            $key = $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                ? 'cash_advance:'.$chargeId.':atomic:'.$atomicPeriod
                : 'cash_advance:'.$chargeId;
            $groups[$key] ??= $this->newGroup(
                type: ProtectedDeductionCandidate::TYPE_CASH_ADVANCE,
                sourceId: $chargeId,
                label: 'Cash Advance',
                scheduleKey: 'employee_account_charge_schedule_id',
                sequence: $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                    ? $atomicPeriod
                    : $chargeId,
            );
            $groups[$key]['current_rows']->push($row);
            $groups[$key]['current_cents'] += MoneyCents::fromDecimal((string) ($row->amount ?? '0'));
        }

        foreach ($this->arrearsService->openCashAdvanceForEmployee($employeeId)->groupBy('employee_account_charge_id') as $chargeId => $arrears) {
            $chargeId = (int) $chargeId;
            $arrearGroups = $combinedRegular
                ? $arrears->groupBy(function (PayrollDeductionArrear $arrear): int {
                    $originalCutoff = (int) $arrear->original_cutoff;

                    return in_array($originalCutoff, [1, 2], true) ? $originalCutoff : 0;
                })
                : collect([0 => $arrears]);

            foreach ($arrearGroups as $atomicPeriod => $atomicArrears) {
                $atomicPeriod = (int) $atomicPeriod;
                $key = $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                    ? 'cash_advance:'.$chargeId.':atomic:'.$atomicPeriod
                    : 'cash_advance:'.$chargeId;
                $groups[$key] ??= $this->newGroup(
                    type: ProtectedDeductionCandidate::TYPE_CASH_ADVANCE,
                    sourceId: $chargeId,
                    label: 'Cash Advance',
                    scheduleKey: 'employee_account_charge_schedule_id',
                    sequence: $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                        ? $atomicPeriod
                        : $chargeId,
                );
                $groups[$key]['arrears'] = $atomicArrears->values();
                $groups[$key]['arrears_cents'] = $atomicArrears->sum(fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount));
            }
        }

        return $groups;
    }

    /** @param iterable<object> $currentRows @return array<string, array<string, mixed>> */
    private function retentionGroups(int $employeeId, iterable $currentRows): array
    {
        $groups = [];
        foreach ($currentRows as $row) {
            $settingId = (int) ($row->setting_id ?? 0);
            if (! $settingId) {
                continue;
            }
            $key = 'retention:'.$settingId;
            $groups[$key] ??= $this->newGroup(
                type: ProtectedDeductionCandidate::TYPE_RETENTION,
                sourceId: $settingId,
                label: 'Retention',
                scheduleKey: 'schedule_id',
            );
            $groups[$key]['current_rows']->push($row);
            $groups[$key]['current_cents'] += MoneyCents::fromDecimal((string) ($row->amount ?? '0'));
        }

        foreach ($this->arrearsService->openRetentionForEmployee($employeeId) as $arrear) {
            $schedule = $arrear->retentionSchedule;
            $setting = $schedule?->setting;
            if (!$schedule || !$setting || !$this->retentionDeductions->isArrearCollectible($setting, $schedule)) {
                continue;
            }

            $settingId = (int) ($schedule->employee_retention_setting_id ?? 0);
            if (! $settingId) {
                continue;
            }
            $key = 'retention:'.$settingId;
            $groups[$key] ??= $this->newGroup(
                type: ProtectedDeductionCandidate::TYPE_RETENTION,
                sourceId: $settingId,
                label: 'Retention',
                scheduleKey: 'schedule_id',
            );
            $groups[$key]['arrears']->push($arrear);
            $groups[$key]['arrears_cents'] += MoneyCents::fromDecimal((string) $arrear->remaining_amount);
        }

        return $groups;
    }

    /** @return array<string, mixed> */
    private function newGroup(string $type, int $sourceId, string $label, string $scheduleKey, ?int $sequence = null): array
    {
        return [
            'type' => $type,
            'source_id' => $sourceId,
            'label' => $label,
            'schedule_key' => $scheduleKey,
            'sequence' => $sequence ?? $sourceId,
            'current_rows' => collect(),
            'current_cents' => 0,
            'arrears' => collect(),
            'arrears_cents' => 0,
        ];
    }

    /** @param array<string, mixed> $group @return list<array<string, mixed>> */
    private function postApprovedGroup(
        array $group,
        int $employeeId,
        int $month,
        int $year,
        int $period,
        string $payrollRunKey,
        string $protectedRunKey,
        string $coverageType,
        ?string $coverageFrom,
        ?string $coverageTo,
    ): array {
        $rows = [];
        /** @var Collection<int, PayrollDeductionArrear> $arrears */
        $arrears = $group['arrears'];
        if ($arrears->isNotEmpty()) {
            $resolved = $this->arrearsService->resolveFifoArrears($arrears, (int) $group['arrears_cents'], $protectedRunKey);
            $resolutions = PayrollDeductionArrearResolution::query()
                ->with(
                    'arrear.retentionSchedule.setting',
                    'arrear.accountCharge',
                    'arrear.accountChargeSchedule',
                    'arrear.governmentLoan.agency',
                    'arrear.governmentLoan.loanType',
                    'arrear.governmentLoanSchedule',
                )
                ->whereIn('id', $resolved->pluck('id')->all())
                ->orderBy('id')
                ->get();
            foreach ($resolutions as $resolution) {
                $rows[] = $this->postArrearResolution(
                    groupType: $group['type'],
                    resolution: $resolution,
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $period,
                    payrollRunKey: $payrollRunKey,
                    coverageType: $coverageType,
                    coverageFrom: $coverageFrom,
                    coverageTo: $coverageTo,
                );
            }
        }

        foreach ($group['current_rows'] as $row) {
            $rows[] = $this->postCurrentRow(
                groupType: $group['type'],
                row: $row,
                employeeId: $employeeId,
                month: $month,
                year: $year,
                period: $period,
                payrollRunKey: $payrollRunKey,
                coverageType: $coverageType,
                coverageFrom: $coverageFrom,
                coverageTo: $coverageTo,
            );
        }

        return $rows;
    }

    /** @param array<string, mixed> $group */
    private function deferCurrentRows(
        array $group,
        int $employeeId,
        int $month,
        int $year,
        int $period,
        string $coverageType,
        string $protectedRunKey,
        string $reasonCode
    ): void
    {
        foreach ($group['current_rows'] as $row) {
            $amountCents = MoneyCents::fromDecimal((string) ($row->amount ?? '0'));
            if ($amountCents <= 0) {
                continue;
            }

            $source = match ($group['type']) {
                ProtectedDeductionCandidate::TYPE_RETENTION => new PayrollDeductionArrearSource(
                    sourceType: PayrollDeductionArrear::SOURCE_RETENTION,
                    retentionScheduleId: (int) $row->schedule_id,
                ),
                ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN => new PayrollDeductionArrearSource(
                    sourceType: PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN,
                    governmentLoanId: (int) $row->government_loan_id,
                    governmentLoanScheduleId: (int) $row->government_loan_schedule_id,
                ),
                default => new PayrollDeductionArrearSource(
                    sourceType: PayrollDeductionArrear::SOURCE_CASH_ADVANCE,
                    accountChargeId: (int) $row->employee_account_charge_id,
                    accountChargeScheduleId: (int) $row->employee_account_charge_schedule_id,
                ),
            };

            $originalPeriod = $group['type'] === ProtectedDeductionCandidate::TYPE_RETENTION
                ? (int) ($row->retention_period ?? $period)
                : ($coverageType === 'weekly'
                    ? $period + 3
                : (int) ($row->atomic_payroll_period ?? $period));

            $allowWholeMonthPeriod3 = $originalPeriod === 3
                && (($row->feature_coverage_type ?? null) === 'whole_month');

            $this->arrearsService->recordDeferred(new PayrollDeductionArrearRequest(
                employeeId: $employeeId,
                source: $source,
                originalYear: $year,
                originalMonth: $month,
                originalCutoff: $originalPeriod,
                amountDeferredCents: $amountCents,
                reasonCode: $reasonCode,
                payrollRunKey: $protectedRunKey,
                allowWholeMonthPeriod3: $allowWholeMonthPeriod3,
            ));
        }
    }

    /** @return array<string, mixed> */
    private function postArrearResolution(string $groupType, object $resolution, int $employeeId, int $month, int $year, int $period, string $payrollRunKey, string $coverageType, ?string $coverageFrom, ?string $coverageTo): array
    {
        $arrear = $resolution->arrear;
        $amount = (string) $resolution->amount;
        if ($groupType === ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN) {
            $loan = $arrear->governmentLoan;
            $schedule = $arrear->governmentLoanSchedule;
            $transaction = $this->governmentLoanDeductions->postDeduction(
                loanId: (int) $loan->id,
                scheduleId: (int) $schedule->id,
                employeeId: $employeeId,
                year: $year,
                month: $month,
                cutoff: (int) ($schedule?->cutoff ?? $period),
                amountCents: MoneyCents::fromDecimal($amount),
                payrollRunKey: $payrollRunKey,
                coverageType: $coverageType,
                coverageFrom: $coverageFrom,
                coverageTo: $coverageTo,
                arrearResolutionId: (int) $resolution->id,
            );

            return $this->governmentLoanReleaseRow($loan, $schedule, $transaction, $amount, $payrollRunKey);
        }

        if ($groupType === ProtectedDeductionCandidate::TYPE_RETENTION) {
            $schedule = $arrear->retentionSchedule;
            $setting = $schedule?->setting;
            $transaction = $this->retentionDeductions->postPayrollDeduction(
                employeeId: $employeeId, month: $month, year: $year, period: (int) ($schedule?->payroll_period ?? $period), amount: (float) $amount,
                reverseExisting: false, coverageType: $coverageType, coverageFrom: $coverageFrom, coverageTo: $coverageTo,
                payrollRunKey: $payrollRunKey, retentionSettingId: (int) ($setting?->id ?? 0) ?: null,
                retentionScheduleId: (int) ($schedule?->id ?? 0) ?: null,
                allowEndedArrear: true,
            );

            return [
                'paytype' => EmployeeRetentionDeductionService::PAYTYPE_RETENTION,
                'payid' => $this->retentionDeductions->retentionDeductionId(),
                'amount' => (float) $amount,
                'retention_source_type' => 'payroll_deduction',
                'retention_setting_id' => (int) ($setting?->id ?? 0),
                'retention_schedule_id' => (int) ($schedule?->id ?? 0),
                'employee_retention_transaction_id' => (int) $transaction->id,
                'payroll_run_key' => $payrollRunKey,
            ];
        }

        $charge = $arrear->accountCharge;
        $schedule = $arrear->accountChargeSchedule;
        $atomicPeriod = $coverageType === 'weekly'
            ? $period
            : ((int) ($arrear->original_cutoff ?? 0) > 0 && (int) ($arrear->original_cutoff ?? 0) !== 3
                ? (int) $arrear->original_cutoff
                : $period);

        $this->accountChargeDeductions->postDeduction(
            employeeId: $employeeId, month: $month, year: $year, period: $atomicPeriod,
            deductionId: (int) ($charge?->deduction_id ?? 0), amount: (float) $amount,
            chargeId: (int) ($charge?->id ?? 0), scheduleId: (int) ($schedule?->id ?? 0),
            payrollRunKey: $payrollRunKey, coverageType: $coverageType, coverageFrom: $coverageFrom, coverageTo: $coverageTo,
        );

        return [
            'paytype' => EmployeeAccountChargeDeductionService::PAYTYPE_ACCOUNT_CHARGE,
            'payid' => (int) ($charge?->deduction_id ?? 0),
            'amount' => (float) $amount,
            'employee_account_charge_id' => (int) ($charge?->id ?? 0),
            'employee_account_charge_schedule_id' => (int) ($schedule?->id ?? 0),
            'charge_source_type' => EmployeeAccountCharge::SOURCE_CASH_ADVANCE,
            'payroll_run_key' => $payrollRunKey,
            'atomic_payroll_period' => $atomicPeriod,
        ];
    }

    /** @return array<string, mixed> */
    private function postCurrentRow(string $groupType, object $row, int $employeeId, int $month, int $year, int $period, string $payrollRunKey, string $coverageType, ?string $coverageFrom, ?string $coverageTo): array
    {
        if ($groupType === ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN) {
            $transaction = $this->governmentLoanDeductions->postDeduction(
                loanId: (int) $row->government_loan_id,
                scheduleId: (int) $row->government_loan_schedule_id,
                employeeId: $employeeId,
                year: $year,
                month: $month,
                cutoff: (int) ($row->atomic_payroll_period ?? ($coverageType === 'weekly' ? $period + 3 : $period)),
                amountCents: MoneyCents::fromDecimal((string) $row->amount),
                payrollRunKey: $payrollRunKey,
                coverageType: $coverageType,
                coverageFrom: $coverageFrom,
                coverageTo: $coverageTo,
            );
            $loan = $transaction->loan()->with(['agency', 'loanType'])->firstOrFail();
            $schedule = $transaction->schedule()->firstOrFail();

            return $this->governmentLoanReleaseRow($loan, $schedule, $transaction, (string) $row->amount, $payrollRunKey);
        }

        if ($groupType === ProtectedDeductionCandidate::TYPE_RETENTION) {
            $transaction = $this->retentionDeductions->postPayrollDeduction(
                employeeId: $employeeId, month: $month, year: $year, period: (int) ($row->retention_period ?? $period), amount: (float) $row->amount,
                reverseExisting: false, coverageType: $coverageType, coverageFrom: $coverageFrom, coverageTo: $coverageTo,
                payrollRunKey: $payrollRunKey, retentionSettingId: (int) $row->setting_id,
                retentionScheduleId: (int) $row->schedule_id,
            );

            return [
                'paytype' => EmployeeRetentionDeductionService::PAYTYPE_RETENTION,
                'payid' => (int) $row->payid,
                'amount' => (float) $row->amount,
                'retention_source_type' => (string) $row->retention_source_type,
                'retention_setting_id' => (int) $row->setting_id,
                'retention_schedule_id' => (int) $row->schedule_id,
                'employee_retention_transaction_id' => (int) $transaction->id,
                'payroll_run_key' => $payrollRunKey,
            ];
        }

        $atomicPeriod = $coverageType === 'weekly'
            ? $period
            : (int) ($row->atomic_payroll_period ?? $period);

        $this->accountChargeDeductions->postDeduction(
            employeeId: $employeeId, month: $month, year: $year, period: $atomicPeriod,
            deductionId: (int) $row->payid, amount: (float) $row->amount,
            chargeId: (int) $row->employee_account_charge_id,
            scheduleId: (int) $row->employee_account_charge_schedule_id,
            payrollRunKey: $payrollRunKey, coverageType: $coverageType, coverageFrom: $coverageFrom, coverageTo: $coverageTo,
        );

        return [
            'paytype' => EmployeeAccountChargeDeductionService::PAYTYPE_ACCOUNT_CHARGE,
            'payid' => (int) $row->payid,
            'amount' => (float) $row->amount,
            'employee_account_charge_id' => (int) $row->employee_account_charge_id,
            'employee_account_charge_schedule_id' => (int) $row->employee_account_charge_schedule_id,
            'charge_source_type' => (string) $row->charge_source_type,
            'payroll_run_key' => $payrollRunKey,
            'atomic_payroll_period' => $atomicPeriod,
        ];
    }

    /** @return array<string, mixed> */
    private function governmentLoanReleaseRow(object $loan, object $schedule, object $transaction, string $amount, string $payrollRunKey): array
    {
        $label = trim(implode(' ', array_filter([
            $loan->agency?->code,
            $loan->loanType?->name,
        ]))) ?: 'Government Loan';

        return [
            'paytype' => GovernmentLoanDeductionService::PAYTYPE_GOVERNMENT_LOAN,
            'payid' => 0,
            'amount' => (float) $amount,
            'government_loan_id' => (int) $loan->id,
            'government_loan_schedule_id' => (int) $schedule->id,
            'government_loan_transaction_id' => (int) $transaction->id,
            'government_loan_label' => $label,
            'payroll_run_key' => $payrollRunKey,
        ];
    }
}
