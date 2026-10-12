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
     * @return array{rows: list<array<string, mixed>>, deferred: list<array<string, mixed>>}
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
        $groups += $this->accountChargeGroups($employeeId, $currentCashAdvanceRows, $period, $coverageType);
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
            return ['rows' => [], 'deferred' => []];
        }

        $result = $this->capacityService->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: $netBeforeProtectedCents,
            minimumTakeHomeCents: $this->policyService->minimumTakeHomeCents(),
            candidates: $candidates,
            context: compact('employeeId', 'month', 'year', 'period', 'payrollRunKey'),
        ));

        $releaseRows = [];
        $deferredActions = [];
        foreach ($groups as $key => $group) {
            $decision = $result->decisionFor($key);
            if (! $decision) {
                continue;
            }

            if ($decision->status === ProtectedDeductionDecision::STATUS_DEDUCTED) {
                $releaseRows = array_merge($releaseRows, $this->planApprovedGroup(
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
                $deferredActions = array_merge($deferredActions, $this->planDeferredCurrentRows(
                    group: $group,
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $period,
                    coverageType: $coverageType,
                    protectedRunKey: $protectedRunKey,
                    reasonCode: $decision->reasonCode ?? 'minimum_take_home',
                    payrollRunKey: $payrollRunKey,
                    coverageFrom: $coverageFrom,
                    coverageTo: $coverageTo,
                ));
            }
        }

        return ['rows' => $releaseRows, 'deferred' => $deferredActions];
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
    private function accountChargeGroups(int $employeeId, iterable $currentRows, int $period, string $coverageType): array
    {
        $groups = [];
        $combinedRegular = $coverageType === 'cutoff' && $period === 3;
        foreach ($currentRows as $row) {
            $sourceType = (string) ($row->charge_source_type ?? '');
            if (! in_array($sourceType, [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)) {
                continue;
            }

            $chargeId = (int) ($row->employee_account_charge_id ?? 0);
            if (! $chargeId) {
                continue;
            }
            $atomicPeriod = $combinedRegular ? (int) ($row->atomic_payroll_period ?? 0) : 0;
            $groupType = match ($sourceType) {
                EmployeeAccountCharge::SOURCE_GENERAL_CHARGE => ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE,
                EmployeeAccountCharge::SOURCE_COMPANY_LOAN => ProtectedDeductionCandidate::TYPE_COMPANY_LOAN,
                default => ProtectedDeductionCandidate::TYPE_CASH_ADVANCE,
            };
            $key = $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                ? $groupType.':'.$chargeId.':atomic:'.$atomicPeriod
                : $groupType.':'.$chargeId;
            $groups[$key] ??= $this->newGroup(
                type: $groupType,
                sourceId: $chargeId,
                label: match ($sourceType) {
                    EmployeeAccountCharge::SOURCE_GENERAL_CHARGE => 'General Employee Charge',
                    EmployeeAccountCharge::SOURCE_COMPANY_LOAN => 'Company Loan',
                    default => 'Cash Advance',
                },
                scheduleKey: 'employee_account_charge_schedule_id',
                sequence: $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                    ? $atomicPeriod
                    : $chargeId,
            );
            $groups[$key]['current_rows']->push($row);
            $groups[$key]['current_cents'] += MoneyCents::fromDecimal((string) ($row->amount ?? '0'));
        }

        $accountChargeArrears = $this->arrearsService->openCashAdvanceForEmployee($employeeId)
            ->concat($this->arrearsService->openCompanyLoansForEmployee($employeeId));
        foreach ($accountChargeArrears->groupBy('employee_account_charge_id') as $chargeId => $arrears) {
            $chargeId = (int) $chargeId;
            $sourceType = (string) ($arrears->first()?->accountCharge?->source_type ?? $arrears->first()?->source_type ?? '');
            $groupType = $sourceType === EmployeeAccountCharge::SOURCE_COMPANY_LOAN
                ? ProtectedDeductionCandidate::TYPE_COMPANY_LOAN
                : ProtectedDeductionCandidate::TYPE_CASH_ADVANCE;
            $arrearGroups = $combinedRegular
                ? $arrears->groupBy(function (PayrollDeductionArrear $arrear): int {
                    $originalCutoff = (int) $arrear->original_cutoff;

                    return in_array($originalCutoff, [1, 2], true) ? $originalCutoff : 0;
                })
                : collect([0 => $arrears]);

            foreach ($arrearGroups as $atomicPeriod => $atomicArrears) {
                $atomicPeriod = (int) $atomicPeriod;
                $key = $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                    ? $groupType.':'.$chargeId.':atomic:'.$atomicPeriod
                    : $groupType.':'.$chargeId;
                $groups[$key] ??= $this->newGroup(
                    type: $groupType,
                    sourceId: $chargeId,
                    label: $sourceType === EmployeeAccountCharge::SOURCE_COMPANY_LOAN ? 'Company Loan' : 'Cash Advance',
                    scheduleKey: 'employee_account_charge_schedule_id',
                    sequence: $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                        ? $atomicPeriod
                        : $chargeId,
                );
                $groups[$key]['arrears'] = $atomicArrears->values();
                $groups[$key]['arrears_cents'] = $atomicArrears->sum(fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount));
            }
        }

        foreach ($this->arrearsService->openGeneralChargeForEmployee($employeeId)->groupBy('employee_account_charge_id') as $chargeId => $arrears) {
            $chargeId = (int) $chargeId;
            $arrearGroups = $combinedRegular
                ? $arrears->groupBy(fn (PayrollDeductionArrear $arrear): int => in_array((int) $arrear->original_cutoff, [1, 2], true) ? (int) $arrear->original_cutoff : 0)
                : collect([0 => $arrears]);
            foreach ($arrearGroups as $atomicPeriod => $atomicArrears) {
                $atomicPeriod = (int) $atomicPeriod;
                $key = $combinedRegular && in_array($atomicPeriod, [1, 2], true)
                    ? ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE.':'.$chargeId.':atomic:'.$atomicPeriod
                    : ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE.':'.$chargeId;
                $groups[$key] ??= $this->newGroup(
                    type: ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE,
                    sourceId: $chargeId,
                    label: 'General Employee Charge',
                    scheduleKey: 'employee_account_charge_schedule_id',
                    sequence: $combinedRegular && in_array($atomicPeriod, [1, 2], true) ? $atomicPeriod : $chargeId,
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
            if (! $schedule || ! $setting || ! $this->retentionDeductions->isArrearCollectible($setting, $schedule)) {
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
    private function planApprovedGroup(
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
            $arrearsById = $arrears->keyBy(fn (PayrollDeductionArrear $arrear): int => (int) $arrear->id);
            foreach ($this->arrearsService->planFifoAllocations($arrears, (int) $group['arrears_cents']) as $allocation) {
                $arrear = $arrearsById->get($allocation['arrear_id']);
                if (! $arrear) {
                    throw new \LogicException('A planned protected arrears allocation has no matching source row.');
                }
                $rows[] = $this->plannedArrearRow(
                    groupType: $group['type'],
                    arrear: $arrear,
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $period,
                    amountCents: $allocation['amount_cents'],
                    payrollRunKey: $payrollRunKey,
                    protectedRunKey: $protectedRunKey,
                    coverageType: $coverageType,
                    coverageFrom: $coverageFrom,
                    coverageTo: $coverageTo,
                );
            }
        }

        foreach ($group['current_rows'] as $row) {
            $rows[] = $this->plannedCurrentRow(
                groupType: $group['type'],
                row: $row,
                employeeId: $employeeId,
                month: $month,
                year: $year,
                period: $period,
                payrollRunKey: $payrollRunKey,
                protectedRunKey: $protectedRunKey,
                coverageType: $coverageType,
                coverageFrom: $coverageFrom,
                coverageTo: $coverageTo,
            );
        }

        return $rows;
    }

    /** @param array<string, mixed> $group */
    private function planDeferredCurrentRows(
        array $group,
        int $employeeId,
        int $month,
        int $year,
        int $period,
        string $coverageType,
        string $protectedRunKey,
        string $reasonCode,
        string $payrollRunKey,
        ?string $coverageFrom,
        ?string $coverageTo
    ): array
    {
        $actions = [];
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
                ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE => new PayrollDeductionArrearSource(
                    sourceType: PayrollDeductionArrear::SOURCE_GENERAL_CHARGE,
                    accountChargeId: (int) $row->employee_account_charge_id,
                    accountChargeScheduleId: (int) $row->employee_account_charge_schedule_id,
                ),
                ProtectedDeductionCandidate::TYPE_COMPANY_LOAN => new PayrollDeductionArrearSource(
                    sourceType: PayrollDeductionArrear::SOURCE_COMPANY_LOAN,
                    accountChargeId: (int) $row->employee_account_charge_id,
                    accountChargeScheduleId: (int) $row->employee_account_charge_schedule_id,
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

            $actions[] = [
                'version' => 1,
                'kind' => 'deferred_current',
                'domain' => $group['type'],
                'employee_id' => $employeeId,
                'source_type' => $source->sourceType,
                'retention_schedule_id' => $source->retentionScheduleId,
                'account_charge_id' => $source->accountChargeId,
                'account_charge_schedule_id' => $source->accountChargeScheduleId,
                'government_loan_id' => $source->governmentLoanId,
                'government_loan_schedule_id' => $source->governmentLoanScheduleId,
                'amount_cents' => $amountCents,
                'original_year' => $year,
                'original_month' => $month,
                'original_cutoff' => $originalPeriod,
                'reason_code' => $reasonCode,
                'protected_run_key' => $protectedRunKey,
                'payroll_run_key' => $payrollRunKey,
                'coverage_type' => $coverageType,
                'coverage_from' => $coverageFrom,
                'coverage_to' => $coverageTo,
                'allow_whole_month_period_three' => $allowWholeMonthPeriod3,
            ];
        }

        return $actions;
    }

    /** @return array<string, mixed> */
    private function plannedArrearRow(
        string $groupType,
        PayrollDeductionArrear $arrear,
        int $employeeId,
        int $month,
        int $year,
        int $period,
        int $amountCents,
        string $payrollRunKey,
        string $protectedRunKey,
        string $coverageType,
        ?string $coverageFrom,
        ?string $coverageTo,
    ): array {
        $amount = MoneyCents::toDecimal($amountCents);
        $action = [
            'version' => 1,
            'kind' => 'arrear_resolution',
            'domain' => $groupType,
            'arrear_id' => (int) $arrear->id,
            'amount_cents' => $amountCents,
            'employee_id' => $employeeId,
            'month' => $month,
            'year' => $year,
            'payroll_run_key' => $payrollRunKey,
            'protected_run_key' => $protectedRunKey,
            'coverage_type' => $coverageType,
            'coverage_from' => $coverageFrom,
            'coverage_to' => $coverageTo,
        ];

        if ($groupType === ProtectedDeductionCandidate::TYPE_RETENTION) {
            $schedule = $arrear->retentionSchedule;
            $setting = $schedule?->setting;
            $action += [
                'setting_id' => (int) ($setting?->id ?? 0),
                'schedule_id' => (int) ($schedule?->id ?? 0),
                'month' => $month,
                'year' => $year,
                'period' => (int) ($schedule?->payroll_period ?? $period),
                'allow_ended_arrear' => true,
            ];

            return [
                'paytype' => EmployeeRetentionDeductionService::PAYTYPE_RETENTION,
                'payid' => $this->retentionDeductions->retentionDeductionId() ?? 0,
                'amount' => (float) $amount,
                'retention_source_type' => 'payroll_deduction',
                'retention_setting_id' => (int) ($setting?->id ?? 0),
                'retention_schedule_id' => (int) ($schedule?->id ?? 0),
                'payroll_run_key' => $payrollRunKey,
                'protected_snapshot_actions' => [$action],
            ];
        }

        if ($groupType === ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN) {
            $loan = $arrear->governmentLoan;
            $schedule = $arrear->governmentLoanSchedule;
            $action += [
                'loan_id' => (int) ($loan?->id ?? $arrear->government_loan_id),
                'schedule_id' => (int) ($schedule?->id ?? $arrear->government_loan_schedule_id),
                'month' => $month,
                'year' => $year,
                'period' => (int) ($schedule?->cutoff ?? $period),
            ];

            return [
                'paytype' => GovernmentLoanDeductionService::PAYTYPE_GOVERNMENT_LOAN,
                'payid' => 0,
                'amount' => (float) $amount,
                'government_loan_id' => (int) ($loan?->id ?? $arrear->government_loan_id),
                'government_loan_schedule_id' => (int) ($schedule?->id ?? $arrear->government_loan_schedule_id),
                'payroll_run_key' => $payrollRunKey,
                'protected_snapshot_actions' => [$action],
            ];
        }

        $charge = $arrear->accountCharge;
        $schedule = $arrear->accountChargeSchedule;
        $atomicPeriod = $coverageType === 'weekly'
            ? $period
            : ((int) $arrear->original_cutoff > 0 && (int) $arrear->original_cutoff !== 3
                ? (int) $arrear->original_cutoff
                : $period);
        $action += [
            'charge_id' => (int) ($charge?->id ?? $arrear->employee_account_charge_id),
            'schedule_id' => (int) ($schedule?->id ?? $arrear->employee_account_charge_schedule_id),
            'deduction_id' => (int) ($charge?->deduction_id ?? 0),
            'month' => $month,
            'year' => $year,
            'period' => $atomicPeriod,
            'breakdown_cents' => ['base' => 0, 'additional' => 0, 'carryover' => $amountCents],
        ];
        if ($groupType === ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE) {
            $action['request_id'] = (int) ($charge?->source_id ?? 0);
        }

        return [
            'paytype' => EmployeeAccountChargeDeductionService::PAYTYPE_ACCOUNT_CHARGE,
            'payid' => (int) ($charge?->deduction_id ?? 0),
            'amount' => (float) $amount,
            'employee_account_charge_id' => (int) ($charge?->id ?? $arrear->employee_account_charge_id),
            'employee_account_charge_schedule_id' => (int) ($schedule?->id ?? $arrear->employee_account_charge_schedule_id),
            'charge_source_type' => (string) ($charge?->source_type ?? EmployeeAccountCharge::SOURCE_CASH_ADVANCE),
            'payroll_run_key' => $payrollRunKey,
            'atomic_payroll_period' => $atomicPeriod,
            'protected_snapshot_actions' => [$action],
        ];
    }

    /** @return array<string, mixed> */
    private function plannedCurrentRow(
        string $groupType,
        object $row,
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
        $amountCents = MoneyCents::fromDecimal((string) $row->amount);
        $common = [
            'version' => 1,
            'kind' => 'current',
            'domain' => $groupType,
            'employee_id' => $employeeId,
            'amount_cents' => $amountCents,
            'month' => $month,
            'year' => $year,
            'payroll_run_key' => $payrollRunKey,
            'protected_run_key' => $protectedRunKey,
            'coverage_type' => $coverageType,
            'coverage_from' => $coverageFrom,
            'coverage_to' => $coverageTo,
        ];

        if ($groupType === ProtectedDeductionCandidate::TYPE_RETENTION) {
            $settingId = (int) $row->setting_id;
            $scheduleId = (int) $row->schedule_id;
            $action = $common + [
                'setting_id' => $settingId,
                'schedule_id' => $scheduleId,
                'period' => (int) ($row->retention_period ?? $period),
            ];

            return [
                'paytype' => EmployeeRetentionDeductionService::PAYTYPE_RETENTION,
                'payid' => (int) $row->payid,
                'amount' => (float) $row->amount,
                'retention_source_type' => (string) $row->retention_source_type,
                'retention_setting_id' => $settingId,
                'retention_schedule_id' => $scheduleId,
                'payroll_run_key' => $payrollRunKey,
                'protected_snapshot_actions' => [$action],
            ];
        }

        if ($groupType === ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN) {
            $loanId = (int) $row->government_loan_id;
            $scheduleId = (int) $row->government_loan_schedule_id;
            $atomicPeriod = (int) ($row->atomic_payroll_period ?? ($coverageType === 'weekly' ? $period + 3 : $period));
            $action = $common + [
                'loan_id' => $loanId,
                'schedule_id' => $scheduleId,
                'period' => $atomicPeriod,
            ];

            return [
                'paytype' => GovernmentLoanDeductionService::PAYTYPE_GOVERNMENT_LOAN,
                'payid' => 0,
                'amount' => (float) $row->amount,
                'government_loan_id' => $loanId,
                'government_loan_schedule_id' => $scheduleId,
                'payroll_run_key' => $payrollRunKey,
                'protected_snapshot_actions' => [$action],
            ];
        }

        $chargeId = (int) $row->employee_account_charge_id;
        $scheduleId = (int) $row->employee_account_charge_schedule_id;
        $atomicPeriod = $coverageType === 'weekly' ? $period : (int) ($row->atomic_payroll_period ?? $period);
        $action = $common + [
            'charge_id' => $chargeId,
            'schedule_id' => $scheduleId,
            'deduction_id' => (int) $row->payid,
            'period' => $atomicPeriod,
            'breakdown_cents' => [
                'base' => MoneyCents::fromDecimal((string) ($row->base_due_amount ?? 0)),
                'additional' => MoneyCents::fromDecimal((string) ($row->additional_due_amount ?? 0)),
                'carryover' => MoneyCents::fromDecimal((string) ($row->carryover_due_amount ?? 0)),
            ],
        ];
        if ($groupType === ProtectedDeductionCandidate::TYPE_GENERAL_CHARGE) {
            $action['request_id'] = (int) ($row->general_charge_request_id ?? 0);
        }

        return [
            'paytype' => EmployeeAccountChargeDeductionService::PAYTYPE_ACCOUNT_CHARGE,
            'payid' => (int) $row->payid,
            'amount' => (float) $row->amount,
            'employee_account_charge_id' => $chargeId,
            'employee_account_charge_schedule_id' => $scheduleId,
            'charge_source_type' => (string) $row->charge_source_type,
            'payroll_run_key' => $payrollRunKey,
            'atomic_payroll_period' => $atomicPeriod,
            'protected_snapshot_actions' => [$action],
        ];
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
            'charge_source_type' => (string) ($charge?->source_type ?? EmployeeAccountCharge::SOURCE_CASH_ADVANCE),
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
