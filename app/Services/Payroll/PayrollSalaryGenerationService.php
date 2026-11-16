<?php

namespace App\Services\Payroll;

use App\Models\EmployeeModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EvalTime;
use App\Models\Holiday;
use App\Models\LeaveFile;
use App\Services\Leave\LeaveCreditMonetizationService;
use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\LeaveWorkdayCalculator;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PayrollSalaryGenerationService
{
    private ?array $benefitNameMap = null;
    private ?array $deductionNameMap = null;
    private ?array $benefitMetaMap = null;
    private ?array $deductionMetaMap = null;
    /** @var array<string, bool> */
    private array $payreleaseColumnCache = [];
    /** @var array<int, EmployeeModel|null> */
    private array $scheduleEmployeeCache = [];

    public function __construct(
        private readonly PayrollAttendanceCalculator $attendanceCalculator,
        private readonly PayrollReleaseGuard $releaseGuard,
        private readonly PayrollBasicSalaryCalculator $basicSalaryCalculator,
        private readonly ContributionScheduleShareCalculator $contributionScheduleShareCalculator,
        private readonly NightDifferentialCalculator $nightDifferentialCalculator,
        private readonly PayrollProtectedDeductionOrchestrator $protectedDeductionOrchestrator,
        private readonly EmployeeScheduleResolver $scheduleResolver,
        private readonly LeaveCreditMonetizationService $leaveCreditMonetizationService,
        private readonly WithholdingTaxCalculator $withholdingTaxCalculator,
    ) {
    }

    public function employeeQuery(
        ?int $branchId,
        ?int $departmentId,
        int $onHold = 0,
        ?int $employeeId = null,
        ?array $employeeIds = null,
        ?string $accountGroup = null
    )
    {
        $employeeSelect = [
            'e.id',
            'e.dtrid',
            'e.ecode',
            'e.bankacc',
            'e.lname',
            'e.fname',
            'e.mname',
            'e.branch',
            'e.dept',
            'e.employee_type',
            'e.work_category',
            'es.salid',
            'es.emstat',
            'es.ohs',
        ];

        if (Schema::hasColumn('employee', 'holiday_pay_eligible')) {
            $employeeSelect[] = 'e.holiday_pay_eligible';
        }
        $employeeSelect[] = Schema::hasColumn('employee', 'salary_basis')
            ? 'e.salary_basis'
            : DB::raw("'Attendance-Based' as salary_basis");

        if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
            $employeeSelect[] = 'e.obligatory_deduction_exempt';
        }
        if (Schema::hasColumn('employee', 'taxexemp')) {
            $employeeSelect[] = 'e.taxexemp';
        }
        foreach (['sss_exempt', 'philhealth_exempt', 'pagibig_exempt'] as $field) {
            if (Schema::hasColumn('employee', $field)) {
                $employeeSelect[] = 'e.' . $field;
            }
        }

        $query = DB::table('employee as e')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
            ->select($employeeSelect)
            ->where('e.emrem', 1)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->when($employeeId, fn ($q) => $q->where('e.id', $employeeId))
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('e.id', $employeeIds))
            ->when($accountGroup !== null && $accountGroup !== '', fn ($q) => $q->where('e.account_group', $accountGroup))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');

        if (Schema::hasColumn('emsalary', 'ohs')) {
            if ((int) $onHold === 1) {
                $query->where('es.ohs', 1);
            } else {
                $query->where(function ($q) {
                    $q->whereNull('es.ohs')
                        ->orWhere('es.ohs', 0)
                        ->orWhere('es.ohs', '0')
                        ->orWhere('es.ohs', '');
                });
            }
        }

        return $query;
    }

    public function generationPlan(array $filters): array
    {
        $this->payreleaseColumnCache = [];
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $branchId = $filters['branch_id'] ?? null;
        $departmentId = $filters['department_id'] ?? null;
        $employeeId = $filters['employee_id'] ?? null;
        $accountGroup = $filters['account_group'] ?? null;
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $coverageType = $this->normalizeCoverageType($filters['payroll_coverage_type'] ?? 'cutoff');

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $coverageType
        );

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold, $employeeId, null, $accountGroup)->get();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
        $releasedIds = $employeeIds->isEmpty()
            ? collect()
            : $this->releasedPayrollEmployeeIds(
                $employeeIds,
                $month,
                $year,
                $cutoff,
                $coverageType,
                $dateFrom,
                $dateTo
            );
        $releasedLookup = $releasedIds->mapWithKeys(fn ($id) => [(int) $id => true]);
        $releasedEmployees = $employees
            ->filter(fn ($employee) => $releasedLookup->has((int) $employee->id))
            ->unique('id')
            ->values();
        $eligibleEmployeeIds = $employees
            ->reject(fn ($employee) => $releasedLookup->has((int) $employee->id))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $releasedPreview = $releasedEmployees->take(5)->map(fn ($employee) => [
            'id' => (int) $employee->id,
            'name' => $this->payrollEmployeeName($employee),
        ])->values();

        return [
            'employee_count' => $employeeIds->count(),
            'eligible_count' => $eligibleEmployeeIds->count(),
            'eligible_employee_ids' => $eligibleEmployeeIds->all(),
            'released_count' => $releasedIds->count(),
            'released_preview' => $releasedPreview->all(),
            'released_more_count' => max(0, $releasedIds->count() - $releasedPreview->count()),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    public function generate(array $filters): array
    {
        $this->payreleaseColumnCache = [];
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $branchId = $filters['branch_id'] ?? null;
        $departmentId = $filters['department_id'] ?? null;
        $employeeId = $filters['employee_id'] ?? null;
        $accountGroup = $filters['account_group'] ?? null;
        $employeeIdsFilter = isset($filters['employee_ids'])
            ? array_values(array_unique(array_map('intval', $filters['employee_ids'])))
            : null;
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $skipReleased = (bool) ($filters['skip_released'] ?? false);
        $coverageType = $this->normalizeCoverageType($filters['payroll_coverage_type'] ?? 'cutoff');

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $coverageType
        );

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold, $employeeId, $employeeIdsFilter, $accountGroup)->get();

        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'skipped_count' => 0,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ];
        }

        $generatedCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use (
            $employees,
            $month,
            $year,
            $cutoff,
            $onHold,
            $dateFrom,
            $dateTo,
            $coverageType,
            $skipReleased,
            &$generatedCount,
            &$skippedCount
        ) {
            $employeeIds = $employees->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

            // Serialize generation against release even when this is the
            // employee's first draft and no payrelease detail row exists yet.
            DB::table('employee')->whereIn('id', $employeeIds)->orderBy('id')->lockForUpdate()->get(['id']);

            $releasedEmployeeIds = $this->releasedPayrollEmployeeIds(
                $employeeIds,
                $month,
                $year,
                $cutoff,
                $coverageType,
                $dateFrom,
                $dateTo,
                true
            );

            if ($releasedEmployeeIds->isNotEmpty() && !$skipReleased) {
                $this->releaseGuard->assertDraft(
                    $releasedEmployeeIds->map(fn ($id) => (object) ['emid' => $id, 'payrel' => 1]),
                    'regenerate'
                );
            }

            $employeesToGenerate = $releasedEmployeeIds->isEmpty()
                ? $employees
                : $employees->reject(fn ($employee) => $releasedEmployeeIds->contains((int) $employee->id))->values();
            $skippedCount = $employees->count() - $employeesToGenerate->count();
            $employeeIds = $employeesToGenerate->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

            if ($employeesToGenerate->isEmpty()) {
                $generatedCount = 0;

                return;
            }

            // Check the release lock before other generation prerequisites so
            // a released cutoff reports the reason payroll cannot be changed.
            $this->assertProtectedSnapshotSchema();

            $legacyDraftQuery = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->where(function ($query): void {
                    $query->whereNull('payrel')->orWhere('payrel', '<>', 1);
                });
            $this->applyCoverageScope($legacyDraftQuery, $coverageType, $dateFrom, $dateTo);
            $this->excludeOtherBenefitRows($legacyDraftQuery);
            $legacyDraftRows = $legacyDraftQuery->lockForUpdate()->get();
            $this->reverseLegacyProtectedDraftEffects($legacyDraftRows);

            $this->reversePerEmployeeDeductionPayments($employeeIds, $month, $year, $cutoff, $coverageType, $dateFrom, $dateTo);
            $this->resetServiceChargeFilings($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);
            $this->resetTravelOrderAllowances($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);

            $deletePayrelease = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold);

            $this->applyCoverageScope($deletePayrelease, $coverageType, $dateFrom, $dateTo);
            $this->excludeOtherBenefitRows($deletePayrelease);
            $deletePayrelease->delete();

            if (Schema::hasTable('paycontribreak')) {
                $deleteBreakdown = DB::table('paycontribreak')
                    ->whereIn('emid', $employeeIds)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff);

                $this->applyCoverageScope($deleteBreakdown, $coverageType, $dateFrom, $dateTo, 'paycontribreak');
                $deleteBreakdown->delete();
            }

            $this->deleteTaxBaseAuditsForScope(
                $employeeIds,
                $month,
                $year,
                $cutoff,
                $onHold,
                $coverageType,
                $dateFrom,
                $dateTo
            );

            foreach ($employeesToGenerate as $employee) {
                $this->generateEmployee($employee, $month, $year, $cutoff, $onHold, $dateFrom, $dateTo, $coverageType);
            }

            $this->releaseGuard->supersedeDraftLeaveCreditImpacts($legacyDraftRows);

            $generatedCount = $employeesToGenerate->count();
        });

        return [
            'employee_count' => $generatedCount,
            'skipped_count' => $skippedCount,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    private function payrollEmployeeName(object $employee): string
    {
        $lastName = trim((string) ($employee->lname ?? ''));
        $givenNames = trim(implode(' ', array_filter([
            trim((string) ($employee->fname ?? '')),
            trim((string) ($employee->mname ?? '')),
        ], fn (string $name): bool => $name !== '')));

        if ($lastName !== '' && $givenNames !== '') {
            return strtoupper($lastName) . ', ' . $givenNames;
        }

        return $lastName !== '' ? strtoupper($lastName) : ($givenNames !== '' ? $givenNames : 'Unknown employee');
    }

    public function deleteGenerated(array $filters): int
    {
        $this->payreleaseColumnCache = [];
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $coverageType = $this->normalizeCoverageType($filters['payroll_coverage_type'] ?? 'cutoff');
        $accountGroup = $filters['account_group'] ?? null;

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $coverageType
        );

        $employeeIds = $this->employeeQuery(
            $filters['branch_id'] ?? null,
            $filters['department_id'] ?? null,
            $onHold,
            $filters['employee_id'] ?? null,
            null,
            $accountGroup
        )
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($employeeIds->isEmpty()) {
            return 0;
        }

        $count = 0;

        DB::transaction(function () use (&$count, $employeeIds, $month, $year, $cutoff, $onHold, $dateFrom, $dateTo, $coverageType) {
            DB::table('employee')
                ->whereIn('id', $employeeIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $this->assertPayrollIsDraft(
                $employeeIds,
                $month,
                $year,
                $cutoff,
                $coverageType,
                $dateFrom,
                $dateTo,
                'delete'
            );

            $legacyDraftRowsQuery = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->where(function ($query): void {
                    $query->whereNull('payrel')->orWhere('payrel', '<>', 1);
                });
            $this->applyCoverageScope($legacyDraftRowsQuery, $coverageType, $dateFrom, $dateTo);
            $this->excludeOtherBenefitRows($legacyDraftRowsQuery);
            $this->reverseLegacyProtectedDraftEffects($legacyDraftRowsQuery->lockForUpdate()->get());

            $deletePayrelease = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold);

            $this->applyCoverageScope($deletePayrelease, $coverageType, $dateFrom, $dateTo);
            $this->excludeOtherBenefitRows($deletePayrelease);
            $count = $deletePayrelease->delete();

            $this->reverseAccountChargeDeductions($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);
            $this->reverseRetentionDeductions($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);
            $this->reverseProtectedDeductionArrears($employeeIds, $month, $year, $cutoff, $coverageType, $dateFrom, $dateTo);

            $this->reversePerEmployeeDeductionPayments($employeeIds, $month, $year, $cutoff, $coverageType, $dateFrom, $dateTo);
            $this->resetServiceChargeFilings($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);
            $this->resetTravelOrderAllowances($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo);

            if (Schema::hasTable('paycontribreak')) {
                $deleteBreakdown = DB::table('paycontribreak')
                    ->whereIn('emid', $employeeIds)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff);

                $this->applyCoverageScope($deleteBreakdown, $coverageType, $dateFrom, $dateTo, 'paycontribreak');
                $deleteBreakdown->delete();
            }

            $this->deleteTaxBaseAuditsForScope(
                $employeeIds,
                $month,
                $year,
                $cutoff,
                $onHold,
                $coverageType,
                $dateFrom,
                $dateTo
            );
        });

        return $count;
    }

    /**
     * Return the attendance-based days used by the basic-salary calculation.
     * Reports use this same value so rest-day and incomplete punch rows are
     * not displayed as full regular workdays.
     */
    public function attendanceDays(int $dtrId, string $dateFrom, string $dateTo, string $halfDayMode = 'half'): float
    {
        return $this->daysPresent($dtrId, $dateFrom, $dateTo, $halfDayMode);
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $branchId = $filters['branch_id'] ?? null;
        $departmentId = $filters['department_id'] ?? null;
        $employeeId = $filters['employee_id'] ?? null;
        $accountGroup = $filters['account_group'] ?? null;
        $coverageType = $this->normalizeCoverageType($filters['payroll_coverage_type'] ?? 'cutoff');

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $coverageType
        );

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold, $employeeId, null, $accountGroup)->get();

        if ($employees->isEmpty()) {
            return [
                'columns' => [],
                'rows' => [],
                'grand_total' => 0,
                'grand_total_text' => '0.00',
            ];
        }

        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->values();

        $releaseRowsQuery = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('onhold', $onHold)
            ->whereIn('paytype', [1, 2, 3, 4, 5, 6, 7])
            ->orderBy('paytype')
            ->orderBy('payid');

        $this->applyCoverageScope($releaseRowsQuery, $coverageType, $dateFrom, $dateTo);
        $releaseColumns = ['emid', 'payid', 'paytype', 'eeamt'];
        if (Schema::hasColumn('payrelease', 'government_loan_id')) {
            $releaseColumns[] = 'government_loan_id';
        }
        if (Schema::hasColumn('payrelease', 'leave_credit_monetization_id')) {
            $releaseColumns[] = 'leave_credit_monetization_id';
        }
        $releaseRows = $releaseRowsQuery->get($releaseColumns);

        $columns = $this->buildDisplayColumns($releaseRows);

        $releaseMap = [];
        foreach ($releaseRows as $row) {
            $employeeKey = (int) $row->emid;
            $columnKey = $this->columnKey(
                (int) $row->paytype,
                (int) $row->payid,
                (int) ($row->government_loan_id ?? 0),
                (int) ($row->leave_credit_monetization_id ?? 0),
            );

            if (!isset($releaseMap[$employeeKey])) {
                $releaseMap[$employeeKey] = [];
            }

            $releaseMap[$employeeKey][$columnKey] = round(
                (float) ($releaseMap[$employeeKey][$columnKey] ?? 0) + (float) ($row->eeamt ?? 0),
                2
            );
        }

        $rows = [];
        $grandTotal = 0.0;
        $index = 1;

        foreach ($employees as $employee) {
            $employeeKey = (int) $employee->id;
            $amounts = [];
            $cells = [];
            $positive = 0.0;
            $negative = 0.0;

            foreach ($columns as $column) {
                $amount = round((float) ($releaseMap[$employeeKey][$column['key']] ?? 0), 2);
                $amounts[$column['key']] = $amount;

                $clickable = ($column['clickable'] ?? false) && $amount > 0;
                $display = $amount <= 0
                    ? 'zero'
                    : ($clickable ? 'pill' : 'text');

                $cells[$column['key']] = [
                    'amount' => $amount,
                    'text' => number_format($amount, 2),
                    'clickable' => $clickable,
                    'display' => $display,
                ];

                if ((int) ($column['sign'] ?? 1) === 1) {
                    $positive += $amount;
                } else {
                    $negative += $amount;
                }
            }

            $total = round($positive - $negative, 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $index++,
                'employee_id' => $employeeKey,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $this->employeeName($employee),
                'bank_account' => (string) ($employee->bankacc ?? ''),
                'amounts' => $amounts,
                'cells' => $cells,
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return [
            'columns' => array_values($columns),
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
            'grand_total_text' => number_format($grandTotal, 2),
        ];
    }

    public function detail(array $filters, string $columnKey): array
    {
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $coverageType = $this->normalizeCoverageType($filters['payroll_coverage_type'] ?? 'cutoff');
        $accountGroup = $filters['account_group'] ?? null;

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $coverageType
        );

        $employee = $this->employeeQuery(
            $filters['branch_id'] ?? null,
            $filters['department_id'] ?? null,
            $onHold,
            $employeeId,
            null,
            $accountGroup
        )->first();

        if (!$employee) {
            return [
                'label' => $this->columnLabelFromKey($columnKey),
                'employee_name' => '',
                'list' => [],
                'total' => 0,
                'total_text' => '0.00',
            ];
        }

        [$payType, $payId] = $this->parseColumnKey($columnKey);
        if ($payType === 7) {
            $employeeName = $this->employeeName($employee);
            if (!Schema::hasTable('payroll_tax_base_audits')) {
                return [
                    'kind' => 'tax_base',
                    'label' => 'Withholding Taxable Compensation',
                    'employee_name' => $employeeName,
                    'list' => [],
                    'total' => 0,
                    'total_text' => '0.00',
                    'empty_message' => 'Tax-base audit storage is not installed. Run the payroll tax audit migration, then regenerate this draft.',
                ];
            }

            $payrollRunKey = sprintf('%04d-%02d-%d-%s-%s-%s', $year, $month, $cutoff, $coverageType, $dateFrom, $dateTo);
            $audit = DB::table('payroll_tax_base_audits')
                ->where('emid', $employeeId)
                ->where('payroll_run_key', $payrollRunKey)
                ->where('onhold', $onHold)
                ->first(['taxable_compensation', 'withholding_tax', 'breakdown_json', 'tax_calculation_json']);

            if (!$audit) {
                return [
                    'kind' => 'tax_base',
                    'label' => 'Withholding Taxable Compensation',
                    'employee_name' => $employeeName,
                    'list' => [],
                    'total' => 0,
                    'total_text' => '0.00',
                    'empty_message' => 'This payroll draft has no saved tax-base breakdown yet. Regenerate this draft to capture its calculation inputs.',
                ];
            }

            $items = json_decode((string) ($audit->breakdown_json ?? '[]'), true);
            if (!is_array($items)) {
                $items = [];
            }
            $taxableCompensation = round((float) ($audit->taxable_compensation ?? 0), 2);
            $withholdingTax = round((float) ($audit->withholding_tax ?? 0), 2);
            $taxCalculationDetails = json_decode((string) ($audit->tax_calculation_json ?? 'null'), true);
            if (!is_array($taxCalculationDetails)) {
                $taxCalculationDetails = null;
            }
            $taxCalculationNote = ($taxCalculationDetails['method'] ?? null) === 'tax_table'
                ? 'The current payroll selects the bracket using the full taxable compensation base. BIR instructions select the bracket using taxable regular compensation and treat supplementary compensation separately; this setup does not classify every taxable benefit as regular or supplementary.'
                : null;

            return [
                'kind' => 'tax_base',
                'label' => 'Withholding Taxable Compensation',
                'employee_name' => $employeeName,
                'summary_text' => 'Withholding tax deducted this period: ₱' . number_format($withholdingTax, 2),
                'list' => $items,
                'total' => $taxableCompensation,
                'total_text' => number_format($taxableCompensation, 2),
                'tax_calculation' => $taxCalculationDetails,
                'tax_calculation_note' => $taxCalculationNote,
            ];
        }

        if ($payType !== 4) {
            return [
                'label' => $this->columnLabelFromKey($columnKey),
                'employee_name' => $this->employeeName($employee),
                'list' => [],
                'total' => 0,
                'total_text' => '0.00',
            ];
        }

        $rows = collect();
        if (Schema::hasTable('paycontribreak')) {
            $breakdownQuery = DB::table('paycontribreak')
                ->where('emid', $employeeId)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->orderBy('id');

            $this->applyCoverageScope($breakdownQuery, $coverageType, $dateFrom, $dateTo, 'paycontribreak');
            $rows = $breakdownQuery->get(['paytype', 'payid', 'amount']);
        }

        if ($rows->isEmpty()) {
            $rows = DB::table('payrelease')
                ->where('emid', $employeeId)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->where('paytype', $payType)
                ->where('payid', $payId)
                ->orderBy('lnid')
                ->get(['paytype', 'payid', 'eeamt as amount']);
        }

        $list = [];
        $total = 0.0;
        $index = 1;

        foreach ($rows as $row) {
            $amount = round((float) ($row->amount ?? 0), 2);
            $total += $amount;
            $list[] = [
                'no' => $index++,
                'title' => $this->breakdownTitle((int) ($row->paytype ?? 0), (int) ($row->payid ?? 0)),
                'amount' => $amount,
                'amount_text' => number_format($amount, 2),
            ];
        }

        return [
            'label' => 'SSS Contribution',
            'employee_name' => $this->employeeName($employee),
            'list' => $list,
            'total' => round($total, 2),
            'total_text' => number_format($total, 2),
        ];
    }

    public function resolveRange(
        int $month,
        int $year,
        int $cutoff,
        ?string $baseDateFrom = null,
        ?string $baseDateTo = null,
        string $coverageType = 'cutoff'
    ): array
    {
        if ($baseDateFrom && $baseDateTo) {
            return [$baseDateFrom, $baseDateTo];
        }

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        if ($coverageType === 'weekly' && $cutoff >= 1 && $cutoff <= 5) {
            $startDay = (($cutoff - 1) * 7) + 1;
            $endDay = min($startDay + 6, $daysInMonth);

            if ($startDay > $daysInMonth) {
                return ['', ''];
            }

            return [
                sprintf('%04d-%02d-%02d', $year, $month, $startDay),
                sprintf('%04d-%02d-%02d', $year, $month, $endDay),
            ];
        }

        return match ($cutoff) {
            1 => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month)],
            2 => [sprintf('%04d-%02d-16', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth)],
            default => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth)],
        };
    }

    private function normalizeCoverageType(?string $coverageType): string
    {
        $coverageType = strtolower(trim((string) ($coverageType ?: 'cutoff')));

        return in_array($coverageType, ['cutoff', 'weekly', 'custom'], true)
            ? $coverageType
            : 'cutoff';
    }

    /**
     * Return the schedule table period for the selected payroll run.
     *
     * Regular periods retain their legacy values 1-3. Weekly periods use
     * 4-8, corresponding to 1st-5th Week, so they cannot accidentally read
     * the Regular 15th/30th schedule rows that also use values 1-3.
     */
    private function schedulePeriodForPayroll(string $coverageType, int $cutoff): int
    {
        return $coverageType === 'weekly' && $cutoff >= 1 && $cutoff <= 5
            ? $cutoff + 3
            : $cutoff;
    }

    private function applyCoverageScope($query, string $coverageType, ?string $dateFrom, ?string $dateTo, string $table = 'payrelease'): void
    {
        if (!Schema::hasColumn($table, 'payroll_coverage_type')) {
            return;
        }

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($table, $dateFrom, $dateTo) {
                $scope->whereNull("{$table}.payroll_coverage_type")
                    ->orWhere("{$table}.payroll_coverage_type", 'cutoff');

                // Keep payroll generated before coverage types were reduced
                // to Regular/Weekly visible when its selected date basis
                // matches the current filters. This is a read/lock/delete
                // compatibility path for legacy custom rows; new Regular
                // payroll continues to use the cutoff scope above.
                if (
                    $dateFrom
                    && $dateTo
                    && Schema::hasColumn($table, 'payroll_coverage_from')
                    && Schema::hasColumn($table, 'payroll_coverage_to')
                ) {
                    $scope->orWhere(function ($legacy) use ($table, $dateFrom, $dateTo) {
                        $legacy
                            ->where("{$table}.payroll_coverage_type", 'custom')
                            ->where("{$table}.payroll_coverage_from", $dateFrom)
                            ->where("{$table}.payroll_coverage_to", $dateTo);
                    });
                }
            });

            return;
        }

        $query->where("{$table}.payroll_coverage_type", $coverageType);

        if ($dateFrom && Schema::hasColumn($table, 'payroll_coverage_from')) {
            $query->where("{$table}.payroll_coverage_from", $dateFrom);
        }

        if ($dateTo && Schema::hasColumn($table, 'payroll_coverage_to')) {
            $query->where("{$table}.payroll_coverage_to", $dateTo);
        }
    }

    private function excludeOtherBenefitRows($query, string $table = 'payrelease'): void
    {
        if (!Schema::hasColumn($table, 'payroll_run_key')) {
            return;
        }

        $query->where(function ($scope) use ($table): void {
            $scope->whereNull("{$table}.payroll_run_key")
                ->orWhere("{$table}.payroll_run_key", 'not like', 'other-benefits:%');
        });
    }

    private function assertPayrollIsDraft(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType,
        ?string $dateFrom,
        ?string $dateTo,
        string $operation
    ): void {
        if (!$this->hasPayreleaseColumn('payrel')) {
            throw new \RuntimeException('The payroll release-status column is missing; payroll changes are disabled for safety.');
        }

        $scope = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff);

        $this->applyCoverageScope($scope, $coverageType, $dateFrom, $dateTo);

        $rows = $scope
            ->lockForUpdate()
            ->get(['emid', 'payrel'])
            ->all();

        $this->releaseGuard->assertDraft($rows, $operation);
    }

    private function releasedPayrollEmployeeIds(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType,
        ?string $dateFrom,
        ?string $dateTo,
        bool $lockRows = false
    ): Collection {
        if (!$this->hasPayreleaseColumn('payrel')) {
            throw new \RuntimeException('The payroll release-status column is missing; payroll changes are disabled for safety.');
        }

        if ($employeeIds->isEmpty()) {
            return collect();
        }

        $query = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('payrel', 1);

        $this->applyCoverageScope($query, $coverageType, $dateFrom, $dateTo);

        if ($lockRows) {
            $query->lockForUpdate();
        }

        return $query
            ->get(['emid'])
            ->pluck('emid')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function assertProtectedSnapshotSchema(): void
    {
        if (! $this->hasPayreleaseColumn('employee_retention_schedule_id')
            || ! $this->hasPayreleaseColumn('protected_deduction_snapshot')) {
            throw new \RuntimeException(
                'Payroll generation is unavailable until the protected-deduction snapshot migration is applied.'
            );
        }
    }

    private function hasPayreleaseColumn(string $column): bool
    {
        if (! array_key_exists($column, $this->payreleaseColumnCache)) {
            $this->payreleaseColumnCache[$column] = Schema::hasColumn('payrelease', $column);
        }

        return $this->payreleaseColumnCache[$column];
    }

    private function reverseAccountChargeDeductions(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType,
        string $dateFrom,
        string $dateTo
    ): void {
        if ($coverageType === 'cutoff' || !Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')) {
            $this->accountChargeDeductionService()
                ->reverseForPayrollScope($employeeIds, $month, $year, $cutoff);

            return;
        }

        $releaseRowsQuery = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('onhold', $onHold)
            ->whereNotNull('employee_account_charge_schedule_id');

        $this->applyCoverageScope($releaseRowsQuery, $coverageType, $dateFrom, $dateTo);

        $scheduleIds = $releaseRowsQuery
            ->pluck('employee_account_charge_schedule_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $this->accountChargeDeductionService()
            ->reversePostedDeductionsByScheduleIds($scheduleIds);
    }

    private function reverseRetentionDeductions(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType,
        string $dateFrom,
        string $dateTo
    ): void {
        if ($coverageType === 'cutoff' || !Schema::hasColumn('payrelease', 'employee_retention_transaction_id')) {
            $payrollRunKey = sprintf('%04d-%02d-%d-%s-%s-%s', $year, $month, $cutoff, $coverageType, $dateFrom, $dateTo);
            $this->retentionDeductionService()
                ->reverseForPayrollScope($employeeIds, $month, $year, $cutoff, null, $payrollRunKey);

            return;
        }

        $releaseRowsQuery = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('onhold', $onHold)
            ->whereNotNull('employee_retention_transaction_id');

        $this->applyCoverageScope($releaseRowsQuery, $coverageType, $dateFrom, $dateTo);

        $transactionIds = $releaseRowsQuery
            ->pluck('employee_retention_transaction_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $this->retentionDeductionService()
            ->reverseTransactionsByIds($transactionIds);
    }

    private function reverseProtectedDeductionArrears(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType,
        string $dateFrom,
        string $dateTo
    ): void {
        foreach ($employeeIds as $employeeId) {
            // A canonical protected obligation is owned by employee + payroll
            // year/month/post period, not by the coverage presentation. When
            // an unreleased draft is regenerated after switching between a
            // custom range and Regular Cut-Off, reverse every draft decision
            // for that same canonical cycle before evaluating capacity again.
            $draftCoverageRuns = DB::table('payrelease')
                ->where('emid', (int) $employeeId)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('payrel', 0)
                ->get([
                    'payroll_coverage_type',
                    'payroll_coverage_from',
                    'payroll_coverage_to',
                ])
                ->map(fn (object $row): string => sprintf(
                    '%04d-%02d-%d-%s-%s-%s',
                    $year,
                    $month,
                    $cutoff,
                    $this->normalizeCoverageType((string) ($row->payroll_coverage_type ?? 'cutoff')),
                    (string) ($row->payroll_coverage_from ?? ''),
                    (string) ($row->payroll_coverage_to ?? '')
                ));

            $draftCoverageRuns->push(sprintf(
                '%04d-%02d-%d-%s-%s-%s',
                $year,
                $month,
                $cutoff,
                $coverageType,
                $dateFrom,
                $dateTo
            ));

            foreach ($draftCoverageRuns->filter()->unique() as $payrollRunKey) {
                $this->protectedDeductionOrchestrator->reverseForPayrollRun($payrollRunKey, (int) $employeeId);
            }
        }
    }

    /**
     * Compatibility boundary for payrelease rows created before protected
     * deductions became provisional. New snapshot rows have no financial
     * side effects to reverse; legacy draft rows are reversed through each
     * domain's existing audited reversal service before they are replaced.
     */
    private function reverseLegacyProtectedDraftEffects(Collection $draftRows): void
    {
        if ($draftRows->isEmpty()) {
            return;
        }

        $legacyRows = $draftRows->filter(function (object $row): bool {
            $snapshot = $row->protected_deduction_snapshot ?? null;
            return $snapshot === null || $snapshot === '';
        })->values();

        if ($legacyRows->isEmpty()) {
            return;
        }

        $transactionIds = $legacyRows->pluck('employee_retention_transaction_id')
            ->filter()->map(fn ($id): int => (int) $id)->unique()->values();
        if ($transactionIds->isNotEmpty()) {
            $this->retentionDeductionService()->reverseTransactionsByIds($transactionIds);
        }

        $legacyScopes = $legacyRows->map(function (object $row): array {
            $coverageType = $this->normalizeCoverageType((string) ($row->payroll_coverage_type ?? 'cutoff'));
            $from = $row->payroll_coverage_from ?? null;
            $to = $row->payroll_coverage_to ?? null;
            $runKey = trim((string) ($row->payroll_run_key ?? ''));
            if ($runKey === '') {
                $runKey = sprintf(
                    '%04d-%02d-%d-%s-%s-%s',
                    (int) $row->lyr,
                    (int) $row->lmnth,
                    (int) $row->payprd,
                    $coverageType,
                    $from ? Carbon::parse($from)->toDateString() : '',
                    $to ? Carbon::parse($to)->toDateString() : ''
                );
            }

            return ['employee_id' => (int) $row->emid, 'run_key' => $runKey];
        })->unique(fn (array $scope): string => $scope['employee_id'].':'.$scope['run_key']);

        foreach ($legacyScopes as $scope) {
            $this->protectedDeductionOrchestrator->reverseForPayrollRun(
                $scope['run_key'],
                $scope['employee_id']
            );
        }

        $this->accountChargeDeductionService()->reverseLegacyPayrollDraftRows($legacyRows);
    }

    private function generateEmployee(object $employee, int $month, int $year, int $cutoff, int $onHold, string $dateFrom, string $dateTo, string $coverageType = 'cutoff'): void
    {
        $salaryGrade = DB::table('salarygrade')->where('id', (int) $employee->salid)->first();
        if (!$salaryGrade) {
            return;
        }

        $employeeId = (int) $employee->id;
        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);
        $basicSalary = $this->computeBasicSalary($employee, $salaryGrade, $dateFrom, $dateTo, $cutoff, $coverageType);
        $sssId = $this->regularSssDeductionId();
        $obligatoryDeductionExempt = (int) ($employee->obligatory_deduction_exempt ?? 0) === 1;
        $contributionExemptions = $this->employeeContributionExemptions($employee);
        $previousSecondQuincena = $this->previousSecondQuincenaNet($employeeId, $month, $year);
        $payrollRunKey = sprintf('%04d-%02d-%d-%s-%s-%s', $year, $month, $cutoff, $coverageType, $dateFrom, $dateTo);
        $monetizationContributionBase = 0.0;

        $releaseRows = [];
        $breakdownRows = [];

        $this->addReleaseRow($releaseRows, 1, (int) $salaryGrade->id, $basicSalary, 0, 0);
        if ($basicSalary > 0) {
            $this->addBreakdownRow($breakdownRows, 1, (int) $salaryGrade->id, $basicSalary);
        }

        // Keep all holiday-related pay separate from the employee's ordinary
        // salary. The ordinary daily rate remains in Salary while both
        // worked-holiday premiums and no-work holiday entitlement are shown
        // as Holiday Pay.
        $holidayPayBenefitId = $this->holidayPayBenefitId();
        if ($holidayPayBenefitId) {
            $holidayPay = $this->holidayPayAmount($employee, $salaryGrade, $dateFrom, $dateTo);
            $this->addReleaseRow($releaseRows, 3, $holidayPayBenefitId, $holidayPay, 0, 0);
            if ($holidayPay > 0 && $this->benefitHasSssCon($holidayPayBenefitId)) {
                $this->addBreakdownRow($breakdownRows, 3, $holidayPayBenefitId, $holidayPay);
            }
        }

        $nightDifferentialBenefitId = $this->nightDifferentialBenefitId();
        $nightDifferentialEmployee = $nightDifferentialBenefitId
            ? EmployeeModel::query()->find($employeeId)
            : null;
        if ($nightDifferentialBenefitId && $nightDifferentialEmployee) {
            $nightDifferential = $this->nightDifferentialCalculator->amountForEmployee(
                $nightDifferentialEmployee,
                (float) ($salaryGrade->dayamt ?? 0),
                $dateFrom,
                $dateTo
            );
            $this->addReleaseRow($releaseRows, 3, $nightDifferentialBenefitId, $nightDifferential, 0, 0);
            if ($nightDifferential > 0 && $this->benefitHasSssCon($nightDifferentialBenefitId)) {
                $this->addBreakdownRow($breakdownRows, 3, $nightDifferentialBenefitId, $nightDifferential);
            }
        }

        if ($previousSecondQuincena > 0) {
            $this->addBreakdownRow($breakdownRows, 99, 1, $previousSecondQuincena);
        }

        foreach ($this->overtimeRows((int) $employee->dtrid, $month, $year, $cutoff, $dateFrom, $dateTo, $coverageType) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            // Apply the same Benefit setup tax flag used by scheduled benefits.
            // Preserve the legacy taxable treatment if an OT posting has no
            // matching benefit setup record.
            $benefitTaxSetting = $this->benefitMeta()[$payId]['tax'] ?? null;
            $payType = ($benefitTaxSetting === null || (int) $benefitTaxSetting === 1) ? 2 : 3;
            $this->addReleaseRow($releaseRows, $payType, $payId, $amount, 0, 0);
            if ($amount > 0 && $this->benefitHasSssCon($payId)) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        foreach ($this->scheduledBenefits($employeeId, (int) $employee->dtrid, $cutoff, $dateFrom, $dateTo, $coverageType) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $payType = ((int) ($row->tax ?? 0) === 1) ? 2 : 3;
            $this->addReleaseRow($releaseRows, $payType, $payId, $amount, 0, 0);
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        foreach ($this->adjustedBenefits($employeeId, $month, $year, $schedulePeriod) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $payType = ((int) ($row->tax ?? 0) === 1) ? 2 : 3;
            $this->addReleaseRow($releaseRows, $payType, $payId, $amount, 0, 0);
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        $serviceChargeBenefitId = $this->serviceChargeBenefitId();
        if ($serviceChargeBenefitId) {
            foreach ($this->serviceChargeFilings($employeeId, $month, $year, $cutoff, $coverageType) as $row) {
                $serviceChargeAmount = round((float) ($row->service_charge_amount ?? 0), 2);
                $this->addReleaseRow(
                    rows: $releaseRows,
                    payType: 3,
                    payId: $serviceChargeBenefitId,
                    eeAmount: $serviceChargeAmount,
                    erAmount: 0,
                    lnid: 0,
                    serviceChargeFilingId: (int) ($row->id ?? 0),
                    serviceChargeSourceType: 'service_charge_filing'
                );
                if ($serviceChargeAmount > 0 && $this->benefitHasSssCon($serviceChargeBenefitId)) {
                    $this->addBreakdownRow($breakdownRows, 3, $serviceChargeBenefitId, $serviceChargeAmount);
                }
            }
        }

        $travelAllowanceBenefitId = $this->travelAllowanceBenefitId();
        if ($travelAllowanceBenefitId) {
            foreach ($this->travelOrderAllowances($employeeId, (int) $employee->dtrid, $dateFrom, $dateTo) as $row) {
                $amount = $row->approved_allowance_amount !== null
                    ? round((float) $row->approved_allowance_amount, 2)
                    : round((float) ($row->allowance_amount ?? 0), 2);

                $this->addReleaseRow(
                    rows: $releaseRows,
                    payType: 3,
                    payId: $travelAllowanceBenefitId,
                    eeAmount: $amount,
                    erAmount: 0,
                    lnid: 0,
                    travelOrderId: (int) ($row->id ?? 0),
                    travelOrderSourceType: (string) ($row->source_type ?? 'travel_order_allowance')
                );
                if ($amount > 0 && $this->benefitHasSssCon($travelAllowanceBenefitId)) {
                    $this->addBreakdownRow($breakdownRows, 3, $travelAllowanceBenefitId, $amount);
                }
            }
        }

        $balanceEmployee = new EmployeeModel;
        $balanceEmployee->forceFill((array) $employee);
        $balanceEmployee->exists = true;
        $balanceEmployee->setAttribute('id', $employeeId);
        foreach ($this->leaveCreditMonetizationService->forPayroll(
            employee: $balanceEmployee,
            month: $month,
            year: $year,
            cutoff: $cutoff,
            coverageType: $coverageType,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            actorId: auth()->id() ? (int) auth()->id() : null,
            payrollRunKey: $payrollRunKey,
        ) as $event) {
            $amount = round((float) $event->monetized_value, 2);
            $payType = (bool) $event->is_taxable ? 2 : 3;
            $this->addReleaseRow(
                rows: $releaseRows,
                payType: $payType,
                payId: 0,
                eeAmount: $amount,
                erAmount: 0,
                leaveCreditMonetizationId: (int) $event->id,
            );
            if ($amount > 0 && (bool) $event->is_contribution_bearing) {
                $this->addBreakdownRow($breakdownRows, $payType, 0, $amount);
                $monetizationContributionBase += $amount;
            }
        }

        // SSS is calculated from the employee's monthly compensation and then
        // allocated by the deduction schedule. Keep the saved per-cutoff SSS
        // row as the source of truth when Obligatory Deduction has already
        // calculated it; the payroll coverage amount can be only half-month
        // or a custom date range and must not replace the monthly SSS base.
        $scheduledSssRow = null;

        foreach ($this->scheduledDeductions($employeeId, $month, $year, $cutoff, $coverageType, $obligatoryDeductionExempt, $contributionExemptions) as $row) {
            $payId = (int) ($row->payid ?? 0);
            if ($sssId && $payId === $sssId) {
                $scheduledSssRow = $row;
                continue;
            }

            $eeAmount = round((float) ($row->eeamt ?? 0), 2);
            $erAmount = round((float) ($row->eramt ?? 0), 2);
            $this->addReleaseRow($releaseRows, 4, $payId, $eeAmount, $erAmount, 0);
            if ($eeAmount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, 4, $payId, $eeAmount);
            }
        }

        foreach ($this->perEmployeeDeductions($employeeId, $month, $year, $cutoff, $dateFrom, $dateTo, $coverageType) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $payType = ((int) ($row->taxable ?? 0) === 1) ? 4 : 6;
            $this->addReleaseRow(
                rows: $releaseRows,
                payType: $payType,
                payId: $payId,
                eeAmount: $amount,
                erAmount: 0,
                lnid: 0,
                employeeDeductionId: (int) ($row->employee_deduction_id ?? 0),
                deductionSourceType: 'per_employee_deduction'
            );
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        foreach ($this->adjustedDeductions($employeeId, $month, $year, $schedulePeriod) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $payType = ((int) ($row->taxable ?? 0) === 1) ? 4 : 6;
            $this->addReleaseRow($releaseRows, $payType, $payId, $amount, 0, 0);
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        foreach ($this->loanRows($employeeId, $month, $year, $cutoff, $coverageType) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $this->addReleaseRow($releaseRows, 5, $payId, $amount, 0, (int) ($row->lnid ?? 0));
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, 5, $payId, $amount);
            }
        }

        $grossForRetention = round(collect($releaseRows)
            ->filter(fn (array $row) => in_array((int) $row['paytype'], [1, 2, 3], true))
            ->sum(fn (array $row) => (float) $row['eeamt']), 2);
        $grossForRetentionByPeriod = ($coverageType === 'cutoff' && $cutoff === 3)
            ? $this->atomicRetentionGrosses($employee, $salaryGrade, $month, $year, $grossForRetention, $releaseRows)
            : [];
        // Current Retention rows are deliberately held out of $releaseRows
        // until the shared protected-capacity decision has considered Cash
        // Advance first. Their percentage is still based on authoritative
        // gross earnings before any deduction.
        $retentionRows = $this->retentionDeductionService()->dueRowsForEmployee($employeeId, $month, $year, $cutoff, $dateTo, $coverageType, $grossForRetention, $grossForRetentionByPeriod);

        foreach ($this->lateRows($employeeId, (int) $employee->dtrid, $month, $year, $cutoff, $dateFrom, $dateTo, $coverageType) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $payType = ((int) ($row->taxable ?? 0) === 1) ? 4 : 6;
            $this->addReleaseRow($releaseRows, $payType, $payId, $amount, 0, 0);
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, $payType, $payId, $amount);
            }
        }

        $sssScheduleRates = $sssId
            ? $this->deductionScheduleRates($sssId, $cutoff, $coverageType)
            : null;

        $hasAdditionalSss = $scheduledSssRow !== null
            && (float) ($scheduledSssRow->dextra ?? 0) !== 0.0;

        if ($sssId && $sssScheduleRates !== null && (! $contributionExemptions['sss'] || $hasAdditionalSss)) {
            $hasSavedSssAmount = $scheduledSssRow !== null
                && (
                    (float) ($scheduledSssRow->eeamt ?? 0) !== 0.0
                    || (float) ($scheduledSssRow->eramt ?? 0) !== 0.0
                    || (float) ($scheduledSssRow->dextra ?? 0) !== 0.0
                );

            if ($hasSavedSssAmount) {
                $sssEe = round((float) ($scheduledSssRow->eeamt ?? 0), 2);
                $sssEe = round($sssEe - (float) ($scheduledSssRow->dextra ?? 0), 2);
                $sssEr = round((float) ($scheduledSssRow->eramt ?? 0), 2);
            } else {
                // Use the monthly salary base when the saved obligatory row
                // is empty. A cutoff or custom coverage amount is not the
                // monthly SSS compensation base.
                $sssBase = $this->sssMonthlyBase($employeeId, $salaryGrade, $sssId);
                $sssBase = round($sssBase + $monetizationContributionBase, 2);
                [$sssTableEe, $sssTableEr] = $this->sssContributionFromBase($sssId, $sssBase);
                [$sssEe, $sssEr] = $this->contributionScheduleShareCalculator->allocate(
                    $sssTableEe,
                    $sssTableEr,
                    $sssScheduleRates['employee'],
                    $sssScheduleRates['employer']
                );

                $this->upsertEmployeeDeduction($employeeId, $sssId, $schedulePeriod, $sssEe, $sssEr);
            }

            $sssPayrollEe = round($sssEe + $this->employeeDeductionAdditional($employeeId, $sssId, $schedulePeriod), 2);

            if ($sssPayrollEe > 0 || $sssEr > 0) {
                $this->addReleaseRow($releaseRows, 4, $sssId, $sssPayrollEe, $sssEr, 0);
            }
        }

        $taxBaseAudit = $this->taxableCompensationAuditFromReleaseRows($releaseRows);
        $taxableCompensation = (float) $taxBaseAudit['total'];
        $withholdingTax = 0.0;
        $taxCalculationDetails = null;
        foreach ($this->withholdingTaxRows(
            $employeeId,
            $cutoff,
            $coverageType,
            $obligatoryDeductionExempt,
            $taxableCompensation,
            (int) ($employee->taxexemp ?? 0),
        ) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $withholdingTax = round($withholdingTax + $amount, 2);
            if (is_array($row->tax_details ?? null)) {
                $taxCalculationDetails = $row->tax_details;
            }
            $this->addReleaseRow($releaseRows, 7, $payId, $amount, 0, 0);
            if ($amount > 0 && (int) ($row->ssscon ?? 0) === 1) {
                $this->addBreakdownRow($breakdownRows, 7, $payId, $amount);
            }
        }

        $grossEarnings = round(collect($releaseRows)
            ->filter(fn (array $row) => in_array((int) $row['paytype'], [1, 2, 3], true))
            ->sum(fn (array $row) => (float) $row['eeamt']), 2);
        $accountChargeRows = $this->accountChargeDeductionService()->dueRowsForEmployee(
            employeeId: $employeeId,
            month: $month,
            year: $year,
            period: $cutoff,
            coverageType: $coverageType,
            coverageFrom: $dateFrom,
            coverageTo: $dateTo,
            projectedNetBeforeCashAdvance: null,
            grossEarnings: $grossEarnings,
            payrollRunKey: $payrollRunKey
        );

        // Legacy non-protected account charges retain their existing behavior.
        // General Charges are explicitly routed through the protected planner
        // so provisional generation never posts their financial ledger.
        foreach ($accountChargeRows->filter(fn (object $row): bool => ! in_array(
            ($row->charge_source_type ?? ''),
            [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE],
            true,
        )) as $row) {
            $payId = (int) ($row->payid ?? 0);
            $amount = round((float) ($row->amount ?? 0), 2);
            $this->addReleaseRow(
                rows: $releaseRows,
                payType: EmployeeAccountChargeDeductionService::PAYTYPE_ACCOUNT_CHARGE,
                payId: $payId,
                eeAmount: $amount,
                erAmount: 0,
                lnid: 0,
                employeeAccountChargeId: (int) ($row->employee_account_charge_id ?? 0),
                employeeAccountChargeScheduleId: (int) ($row->employee_account_charge_schedule_id ?? 0),
                chargeSourceType: (string) ($row->charge_source_type ?? ''),
                payrollRunKey: $row->payroll_run_key ?? null
            );
        }

        $nonProtectedDeductions = round(collect($releaseRows)
            ->filter(fn (array $row) => in_array((int) $row['paytype'], [4, 5, 6, 7], true))
            ->sum(fn (array $row) => (float) $row['eeamt']), 2);
        $netBeforeProtectedCents = \App\Support\MoneyCents::fromDecimal((string) max(0, round($grossEarnings - $nonProtectedDeductions, 2)));

        $protectedPlan = $this->protectedDeductionOrchestrator->process(
            employeeId: $employeeId,
            month: $month,
            year: $year,
            period: $cutoff,
            netBeforeProtectedCents: $netBeforeProtectedCents,
            payrollRunKey: $payrollRunKey,
            coverageType: $coverageType,
            coverageFrom: $dateFrom,
            coverageTo: $dateTo,
            currentCashAdvanceRows: $accountChargeRows,
            currentRetentionRows: $retentionRows,
        );

        foreach ($protectedPlan['rows'] as $protectedRow) {
            $this->addReleaseRow(
                rows: $releaseRows,
                payType: (int) $protectedRow['paytype'],
                payId: (int) $protectedRow['payid'],
                eeAmount: (float) $protectedRow['amount'],
                employeeAccountChargeId: (int) ($protectedRow['employee_account_charge_id'] ?? 0),
                employeeAccountChargeScheduleId: (int) ($protectedRow['employee_account_charge_schedule_id'] ?? 0),
                chargeSourceType: (string) ($protectedRow['charge_source_type'] ?? ''),
                payrollRunKey: $protectedRow['payroll_run_key'] ?? $payrollRunKey,
                retentionSourceType: (string) ($protectedRow['retention_source_type'] ?? ''),
                retentionSettingId: (int) ($protectedRow['retention_setting_id'] ?? 0),
                retentionScheduleId: (int) ($protectedRow['retention_schedule_id'] ?? 0),
                employeeRetentionTransactionId: (int) ($protectedRow['employee_retention_transaction_id'] ?? 0),
                governmentLoanId: (int) ($protectedRow['government_loan_id'] ?? 0),
                governmentLoanScheduleId: (int) ($protectedRow['government_loan_schedule_id'] ?? 0),
                governmentLoanTransactionId: (int) ($protectedRow['government_loan_transaction_id'] ?? 0),
                protectedSnapshotActions: $protectedRow['protected_snapshot_actions'] ?? [],
            );
        }

        if ($protectedPlan['deferred'] !== []) {
            if ($releaseRows === []) {
                $releaseRows['protected_snapshot_carrier'] = [
                    'paytype' => 0,
                    'payid' => 0,
                    'eeamt' => 0.0,
                    'eramt' => 0.0,
                    'lnid' => 0,
                    'empro' => 0,
                    'employee_retention_schedule_id' => null,
                    'protected_snapshot_actions' => [],
                ];
            }
            $carrierKey = array_key_first($releaseRows);
            $releaseRows[$carrierKey]['protected_snapshot_actions'] = array_merge(
                $releaseRows[$carrierKey]['protected_snapshot_actions'] ?? [],
                $protectedPlan['deferred']
            );
        }

        foreach ($releaseRows as $row) {
            $payload = [
                'emid' => $employeeId,
                'payid' => (int) $row['payid'],
                'lmnth' => $month,
                'lyr' => $year,
                'payprd' => $cutoff,
                'paytype' => (int) $row['paytype'],
                'eeamt' => round((float) $row['eeamt'], 2),
                'eramt' => round((float) $row['eramt'], 2),
                'payrel' => 0,
                'lnid' => (int) ($row['lnid'] ?? 0),
                'empro' => (int) ($employee->emstat ?? 0),
                'onhold' => $onHold,
            ];

            if ($this->hasPayreleaseColumn('payroll_coverage_type')) {
                $payload['payroll_coverage_type'] = $coverageType;
            }

            if ($this->hasPayreleaseColumn('payroll_coverage_from')) {
                $payload['payroll_coverage_from'] = $dateFrom;
            }

            if ($this->hasPayreleaseColumn('payroll_coverage_to')) {
                $payload['payroll_coverage_to'] = $dateTo;
            }

            if ($this->hasPayreleaseColumn('employee_account_charge_id')) {
                $payload['employee_account_charge_id'] = (int) ($row['employee_account_charge_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('employee_account_charge_schedule_id')) {
                $payload['employee_account_charge_schedule_id'] = (int) ($row['employee_account_charge_schedule_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('charge_source_type')) {
                $payload['charge_source_type'] = ($row['charge_source_type'] ?? '') !== '' ? (string) $row['charge_source_type'] : null;
            }

            if ($this->hasPayreleaseColumn('payroll_run_key')) {
                $payload['payroll_run_key'] = ($row['payroll_run_key'] ?? '') !== '' ? (string) $row['payroll_run_key'] : null;
            }

            if ($this->hasPayreleaseColumn('employee_retention_transaction_id')) {
                $payload['employee_retention_transaction_id'] = (int) ($row['employee_retention_transaction_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('employee_retention_schedule_id')) {
                $payload['employee_retention_schedule_id'] = (int) ($row['retention_schedule_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('protected_deduction_snapshot')) {
                $actions = $row['protected_snapshot_actions'] ?? [];
                $payload['protected_deduction_snapshot'] = $actions === [] ? null : json_encode(
                    ['version' => 1, 'actions' => $actions],
                    JSON_THROW_ON_ERROR
                );
            }

            if ($this->hasPayreleaseColumn('retention_source_type')) {
                $payload['retention_source_type'] = ($row['retention_source_type'] ?? '') !== '' ? (string) $row['retention_source_type'] : null;
            }

            if ($this->hasPayreleaseColumn('government_loan_id')) {
                $payload['government_loan_id'] = (int) ($row['government_loan_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('government_loan_schedule_id')) {
                $payload['government_loan_schedule_id'] = (int) ($row['government_loan_schedule_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('government_loan_transaction_id')) {
                $payload['government_loan_transaction_id'] = (int) ($row['government_loan_transaction_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('service_charge_filing_id')) {
                $payload['service_charge_filing_id'] = (int) ($row['service_charge_filing_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('service_charge_source_type')) {
                $payload['service_charge_source_type'] = ($row['service_charge_source_type'] ?? '') !== '' ? (string) $row['service_charge_source_type'] : null;
            }

            if ($this->hasPayreleaseColumn('travel_order_id')) {
                $payload['travel_order_id'] = (int) ($row['travel_order_id'] ?? 0) ?: null;
            }

            if ($this->hasPayreleaseColumn('travel_order_source_type')) {
                $payload['travel_order_source_type'] = ($row['travel_order_source_type'] ?? '') !== '' ? (string) $row['travel_order_source_type'] : null;
            }

            if ($this->hasPayreleaseColumn('leave_credit_monetization_id')) {
                $payload['leave_credit_monetization_id'] = (int) ($row['leave_credit_monetization_id'] ?? 0) ?: null;
            }

            DB::table('payrelease')->insert($payload);

            if (!empty($row['travel_order_id']) && in_array(($row['travel_order_source_type'] ?? ''), ['travel_order_allowance', 'official_business_allowance', 'travel_pass_allowance'], true)) {
                $this->markTravelOrderAllowanceApplied((int) $row['travel_order_id'], (string) $row['travel_order_source_type']);
            }

            if (!empty($row['service_charge_filing_id']) && ($row['service_charge_source_type'] ?? '') === 'service_charge_filing') {
                $this->markServiceChargeApplied(
                    serviceChargeFilingId: (int) $row['service_charge_filing_id'],
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    cutoff: $cutoff,
                    coverageType: $coverageType
                );
            }

            if (!empty($row['employee_deduction_id']) && ($row['deduction_source_type'] ?? '') === 'per_employee_deduction') {
                $this->postPerEmployeeDeductionPayment(
                    employeeDeductionId: (int) $row['employee_deduction_id'],
                    employeeId: $employeeId,
                    deductionId: (int) $row['payid'],
                    month: $month,
                    year: $year,
                    cutoff: $cutoff,
                    amount: round((float) $row['eeamt'], 2),
                    coverageType: $coverageType,
                    dateFrom: $dateFrom,
                    dateTo: $dateTo
                );
            }

            if (!empty($row['employee_account_charge_id'])
                && !empty($row['employee_account_charge_schedule_id'])
                && empty($row['protected_snapshot_actions'])
                && ! in_array(($row['charge_source_type'] ?? ''), [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)) {
                $this->accountChargeDeductionService()->postDeduction(
                    employeeId: $employeeId,
                    month: $month,
                    year: $year,
                    period: $cutoff,
                    deductionId: (int) $row['payid'],
                    amount: round((float) $row['eeamt'], 2),
                    chargeId: (int) $row['employee_account_charge_id'],
                    scheduleId: (int) $row['employee_account_charge_schedule_id']
                    ,payrollRunKey: $row['payroll_run_key'] ?? null
                    ,coverageType: $coverageType
                    ,coverageFrom: $dateFrom
                    ,coverageTo: $dateTo
                );
            }
        }

        if (Schema::hasTable('paycontribreak')) {
            foreach ($breakdownRows as $row) {
                $breakdownPayload = [
                    'payid' => (int) $row['payid'],
                    'paytype' => (int) $row['paytype'],
                    'amount' => round((float) $row['amount'], 2),
                    'lmnth' => $month,
                    'lyr' => $year,
                    'emid' => $employeeId,
                    'payprd' => $cutoff,
                ];

                if (Schema::hasColumn('paycontribreak', 'payroll_coverage_type')) {
                    $breakdownPayload['payroll_coverage_type'] = $coverageType;
                }

                if (Schema::hasColumn('paycontribreak', 'payroll_coverage_from')) {
                    $breakdownPayload['payroll_coverage_from'] = $dateFrom;
                }

                if (Schema::hasColumn('paycontribreak', 'payroll_coverage_to')) {
                    $breakdownPayload['payroll_coverage_to'] = $dateTo;
                }

                DB::table('paycontribreak')->insert($breakdownPayload);
            }
        }

        $this->saveTaxBaseAudit(
            employeeId: $employeeId,
            month: $month,
            year: $year,
            cutoff: $cutoff,
            onHold: $onHold,
            coverageType: $coverageType,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            payrollRunKey: $payrollRunKey,
            taxableCompensation: $taxableCompensation,
            withholdingTax: $withholdingTax,
            items: $taxBaseAudit['items'],
            taxCalculationDetails: $taxCalculationDetails
        );
    }

    /**
     * Combined Regular payroll period 3 is a presentation scope, not a
     * Retention schedule scope. Percentage Retention therefore needs the two
     * underlying cutoff gross bases independently. The ordinary earnings
     * components are calculated with their atomic date windows; any combined
     * gross component that has no independent date source (for example a
     * monetization row already produced for the combined run) is allocated by
     * the atomic gross proportions so the two obligations never become one
     * monthly percentage.
     *
     * @param array<int, array<string, mixed>> $releaseRows
     * @return array<int, float>
     */
    private function atomicRetentionGrosses(object $employee, object $salaryGrade, int $month, int $year, float $combinedGross, array $releaseRows): array
    {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $employeeModel = EmployeeModel::query()->find((int) $employee->id);
        $grosses = [];

        foreach ([
            1 => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month)],
            2 => [sprintf('%04d-%02d-16', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth)],
        ] as $period => [$dateFrom, $dateTo]) {
            $gross = $this->computeBasicSalary($employee, $salaryGrade, $dateFrom, $dateTo, $period, 'cutoff');
            $gross += $this->holidayPayAmount($employee, $salaryGrade, $dateFrom, $dateTo);

            if ($employeeModel && ($benefitId = $this->nightDifferentialBenefitId())) {
                $gross += $this->nightDifferentialCalculator->amountForEmployee(
                    $employeeModel,
                    (float) ($salaryGrade->dayamt ?? 0),
                    $dateFrom,
                    $dateTo
                );
            }

            foreach ($this->overtimeRows((int) $employee->dtrid, $month, $year, $period, $dateFrom, $dateTo, 'cutoff') as $row) {
                $gross += (float) ($row->amount ?? 0);
            }
            foreach ($this->scheduledBenefits((int) $employee->id, (int) $employee->dtrid, $period, $dateFrom, $dateTo, 'cutoff') as $row) {
                $gross += (float) ($row->amount ?? 0);
            }
            foreach ($this->adjustedBenefits((int) $employee->id, $month, $year, $period) as $row) {
                $gross += (float) ($row->amount ?? 0);
            }
            foreach ($this->serviceChargeFilings((int) $employee->id, $month, $year, $period, 'cutoff') as $row) {
                $gross += (float) ($row->service_charge_amount ?? 0);
            }
            foreach ($this->travelOrderAllowances((int) $employee->id, (int) $employee->dtrid, $dateFrom, $dateTo) as $row) {
                $gross += $row->approved_allowance_amount !== null
                    ? (float) $row->approved_allowance_amount
                    : (float) ($row->allowance_amount ?? 0);
            }

            $grosses[$period] = round(max(0, $gross), 2);
        }

        $knownGross = round(array_sum($grosses), 2);
        $unscopedGross = round(max(0, $combinedGross - $knownGross), 2);
        if ($unscopedGross > 0) {
            $proportionBase = $knownGross > 0 ? $knownGross : 2;
            $grosses[1] = round($grosses[1] + $unscopedGross * (($grosses[1] ?: 1) / $proportionBase), 2);
            $grosses[2] = round($grosses[2] + $unscopedGross * (($grosses[2] ?: 1) / $proportionBase), 2);
        }

        return $grosses;
    }

    private function computeBasicSalary(object $employee, object $salaryGrade, string $dateFrom, string $dateTo, int $cutoff, string $coverageType = 'cutoff'): float
    {
        $salaryBasis = $employee->salary_basis ?? EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED;
        $dayRate = (float) ($salaryGrade->dayamt ?? 0);
        $usesFixedSalary = $salaryBasis === EmployeeModel::SALARY_BASIS_FIXED;
        $attendanceDays = $usesFixedSalary
            ? 0.0
            : $this->daysPresent($employee, $dateFrom, $dateTo);
        $scheduledDays = $usesFixedSalary && $coverageType !== 'cutoff'
            ? $this->scheduledPaidDays((int) $employee->id, $dateFrom, $dateTo)
            : 0.0;
        $unpaidLeaveDays = $usesFixedSalary
            ? $this->approvedUnpaidLeaveDays($employee, $dateFrom, $dateTo)
            : 0.0;
        $unpaidBusinessHalfDays = $usesFixedSalary
            ? $this->officialBusinessUnpaidHalfDays($employee, $dateFrom, $dateTo)
            : 0.0;

        $basicSalary = $this->basicSalaryCalculator->calculate(
            salaryBasis: $salaryBasis,
            monthSalary: (float) ($salaryGrade->sgamount ?? 0),
            halfSalary: (float) ($salaryGrade->sghalf ?? 0),
            dayRate: $dayRate,
            attendanceDays: $attendanceDays,
            scheduledDays: $scheduledDays,
            cutoff: $cutoff,
            coverageType: $coverageType,
            unpaidHalfDays: $unpaidBusinessHalfDays,
            unpaidLeaveDays: $unpaidLeaveDays,
        );

        return round($basicSalary, 2);
    }

    private function holidayPayAmount(object $employee, object $salaryGrade, string $dateFrom, string $dateTo): float
    {
        $salaryBasis = $employee->salary_basis ?? EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED;

        if ($salaryBasis === EmployeeModel::SALARY_BASIS_FIXED) {
            return 0.0;
        }

        return round(
            (float) ($salaryGrade->dayamt ?? 0) * (
                $this->workedHolidayPremiumDays($employee, $dateFrom, $dateTo)
                + $this->paidHolidayEquivalentDays($employee, $dateFrom, $dateTo)
            ),
            2
        );
    }

    /**
     * Pay the unworked holiday halves according to the holiday's no-work
     * rule. A holiday with only PM punches, for example, receives the
     * no-work treatment for AM only.
     */
    private function paidHolidayEquivalentDays(object $employee, string $dateFrom, string $dateTo): float
    {
        if (! Schema::hasTable('holiday')) {
            return 0.0;
        }

        if (! $this->isHolidayPayEligible($employee)) {
            return 0.0;
        }

        $holidays = Holiday::query()
            ->whereBetween('ddate', [$dateFrom, $dateTo])
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->get()
            ->groupBy(fn (Holiday $holiday) => Carbon::parse($holiday->ddate)->toDateString())
            ->map(fn ($matches) => $matches->first());

        if ($holidays->isEmpty()) {
            return 0.0;
        }

        $workedHalves = $this->holidayWorkedHalfCounts($employee, $dateFrom, $dateTo);

        $equivalentDays = 0.0;

        foreach ($holidays as $date => $holiday) {
            $worked = min(2, max(0, (int) ($workedHalves[$date]['worked_halves'] ?? 0)));
            $unworkedFraction = (2 - $worked) / 2;
            if ($unworkedFraction > 0
                && (string) ($holiday->holiday_type ?? '') === 'regular'
                && ! $this->hasRegularHolidayPrecedingDayEligibility($employee, $date)) {
                // A regular holiday's no-work pay is conditional. Do not pay
                // the unworked half unless the employee worked or had an
                // approved paid leave day before the holiday (skipping any
                // intervening non-working/rest days).
                continue;
            }

            $mode = $holiday->no_work_pay_mode
                ?: (($holiday->is_paid ?? true) ? 'regular_rate' : 'no_pay');

            $equivalentDays += match ($mode) {
                'regular_rate' => $unworkedFraction,
                'percentage' => $unworkedFraction * max(0.0, (float) ($holiday->no_work_pay_percentage ?? 0)) / 100,
                default => 0.0,
            };
        }

        return $equivalentDays;
    }

    /**
     * Count a scheduled half as worked when it contains any biometric punch.
     * Holiday evaluation clears late/undertime values, so attendance must be
     * read from DTR punches rather than inferred from EvalTime.
     *
     * @return array<string, array{holiday: Holiday, worked_halves: int}>
     */
    private function holidayWorkedHalfCounts(object $employee, string $dateFrom, string $dateTo): array
    {
        if (! Schema::hasTable('holiday') || ! Schema::hasTable('dtrrec')) {
            return [];
        }

        if (! $this->isHolidayPayEligible($employee)) {
            return [];
        }

        $holidays = Holiday::query()
            ->whereBetween('ddate', [$dateFrom, $dateTo])
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->get()
            ->mapWithKeys(function (Holiday $holiday): array {
                return [Carbon::parse($holiday->ddate)->toDateString() => $holiday];
            });

        if ($holidays->isEmpty()) {
            return [];
        }

        $dtrRows = DB::table('dtrrec')
            ->where('emid', (string) ($employee->dtrid ?? ''))
            ->whereBetween('dtrdate', [$dateFrom, $dateTo])
            ->get(['dtrdate', 'amin', 'amout', 'pmin', 'pmout'])
            ->keyBy(fn ($row): string => Carbon::parse($row->dtrdate)->toDateString());

        $result = [];
        foreach ($holidays as $date => $holiday) {
            $row = $dtrRows->get($date);
            $workedHalves = 0;

            if ($row) {
                $workedHalves += $this->hasBiometricInHalf($row->amin ?? null, $row->amout ?? null) ? 1 : 0;
                $workedHalves += $this->hasBiometricInHalf($row->pmin ?? null, $row->pmout ?? null) ? 1 : 0;
            }
            if ($this->isOvernightPunchPair($row->pmin ?? null, $row->pmout ?? null)) {
                $workedHalves = 2;
            }

            $result[$date] = [
                'holiday' => $holiday,
                'worked_halves' => $workedHalves,
            ];
        }

        return $result;
    }

    private function workedHolidayPremiumDays(object $employee, string $dateFrom, string $dateTo): float
    {
        $workedHalves = $this->holidayWorkedHalfCounts($employee, $dateFrom, $dateTo);
        $premiumDays = 0.0;

        foreach ($workedHalves as $date => $row) {
            $holiday = $row['holiday'];
            $workedFraction = min(2, max(0, (int) $row['worked_halves'])) / 2;
            $workedPayPercent = max(0.0, (float) ($holiday->pay_percentage ?? 0));

            // Rest-day rates use the existing rest_day_percentage column:
            // regular holiday: 200% x 130% = 260%;
            // special non-working: 150% total rate.
            if ($workedFraction > 0
                && $this->isRestDayForEmployee($employee, (string) $date)) {
                $restDayRate = max(0.0, (float) ($holiday->rest_day_percentage ?? 0));
                if ((string) ($holiday->holiday_type ?? '') === 'regular' && $restDayRate > 0) {
                    $workedPayPercent *= $restDayRate / 100;
                } elseif ((string) ($holiday->holiday_type ?? '') === 'special_non_working'
                    && $restDayRate > 0) {
                    $workedPayPercent = $restDayRate;
                }
            }

            $premiumPercent = max(0.0, $workedPayPercent - 100.0);
            $premiumDays += $workedFraction * ($premiumPercent / 100);
        }

        return round($premiumDays, 4);
    }

    private function isHolidayPayEligible(object $employee): bool
    {
        return (bool) ($employee->holiday_pay_eligible ?? true);
    }

    /**
     * A regular holiday's no-work pay is earned only when the employee
     * worked or had approved paid leave on the preceding eligible workday.
     * If the immediately preceding date is a holiday or rest day, continue
     * walking backward until an eligible workday is found.
     */
    private function hasRegularHolidayPrecedingDayEligibility(object $employee, string $holidayDate): bool
    {
        $cursor = Carbon::parse($holidayDate)->subDay();

        // A bounded search protects payroll generation from malformed data
        // containing an unbroken run of rest/holiday dates.
        for ($i = 0; $i < 366; $i++) {
            $date = $cursor->toDateString();

            if ($this->isEstablishmentNonWorkingDay($employee, $date)
                || $this->isRestDayForEmployee($employee, $date)) {
                $cursor->subDay();
                continue;
            }

            return $this->hasWorkedOnDate($employee, $date)
                || $this->hasApprovedPaidLeaveOnDate($employee, $date);
        }

        return false;
    }

    private function isRestDayForEmployee(object $employee, string $date): bool
    {
        $scheduleEmployee = $this->scheduleEmployee($employee);

        return $scheduleEmployee
            ? (bool) ($this->scheduleResolver->resolve($scheduleEmployee, $date)['is_rest_day'] ?? false)
            : Carbon::parse($date)->isSunday();
    }

    private function scheduleEmployee(object $employee): ?EmployeeModel
    {
        if ($employee instanceof EmployeeModel) {
            return $employee;
        }

        $employeeId = (int) ($employee->id ?? 0);
        if ($employeeId <= 0) {
            return null;
        }

        if (! array_key_exists($employeeId, $this->scheduleEmployeeCache)) {
            $this->scheduleEmployeeCache[$employeeId] = EmployeeModel::query()->find($employeeId);
        }

        return $this->scheduleEmployeeCache[$employeeId];
    }

    private function isEstablishmentNonWorkingDay(object $employee, string $date): bool
    {
        if (! Schema::hasTable('holiday')) {
            return false;
        }

        return Holiday::query()
            ->whereDate('ddate', $date)
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->exists();
    }

    private function hasWorkedOnDate(object $employee, string $date): bool
    {
        if (! Schema::hasTable('dtrrec')) {
            return false;
        }

        $row = DB::table('dtrrec')
            ->where('emid', (string) ($employee->dtrid ?? ''))
            ->whereDate('dtrdate', $date)
            ->first(['amin', 'amout', 'pmin', 'pmout']);

        return $row !== null
            && ($this->hasBiometricInHalf($row->amin ?? null, $row->amout ?? null)
                || $this->hasBiometricInHalf($row->pmin ?? null, $row->pmout ?? null));
    }

    private function hasApprovedPaidLeaveOnDate(object $employee, string $date): bool
    {
        $allocation = $this->approvedLeavePayMap($employee, $date, $date)[$date] ?? null;

        return (float) ($allocation['paid_days'] ?? 0) > 0;
    }

    private function approvedUnpaidLeaveDays(object $employee, string $dateFrom, string $dateTo): float
    {
        $allocations = $this->approvedLeavePayMap($employee, $dateFrom, $dateTo);

        return round(array_sum(array_column($allocations, 'unpaid_days')), 3);
    }

    /**
     * Resolve final approved leave funding to scheduled dates. Leave approvals
     * store paid days as a request total, so assign that total chronologically
     * across the request's eligible workdays before slicing it to payroll
     * coverage. The unallocated remainder is unpaid for salary purposes.
     *
     * @return array<string, array{duration_type:string,paid_days:float,unpaid_days:float}>
     */
    private function approvedLeavePayMap(object $employee, string $dateFrom, string $dateTo): array
    {
        if (! Schema::hasTable('leavefile')) {
            return [];
        }

        $employeeModel = $this->scheduleEmployee($employee);
        if (! $employeeModel) {
            return [];
        }

        $employeeId = (int) ($employee->id ?? $employeeModel->id ?? 0);
        $dtrId = trim((string) ($employee->dtrid ?? $employeeModel->dtrid ?? ''));
        if ($employeeId <= 0 && $dtrId === '') {
            return [];
        }

        $query = LeaveFile::query()
            ->whereDate('dincfdate', '<=', $dateTo)
            ->whereDate('dinctdate', '>=', $dateFrom)
            ->where('hrrev', 1)
            ->orderByDesc('id');
        $query->where(function ($employeeQuery) use ($employeeId, $dtrId): void {
            if ($employeeId > 0) {
                $employeeQuery->where('emid', $employeeId);
                if ($dtrId !== '') {
                    $employeeQuery->orWhere('emdtrid', $dtrId);
                }
            } else {
                $employeeQuery->where('emdtrid', $dtrId);
            }
        });

        $durationService = app(LeaveDurationService::class);
        $workdayCalculator = app(LeaveWorkdayCalculator::class);
        $allocationsByDate = [];

        foreach ($query->get() as $leave) {
            if (! $leave->dincfdate || ! $leave->dinctdate) {
                continue;
            }

            $leaveFrom = Carbon::parse($leave->dincfdate)->toDateString();
            $leaveTo = Carbon::parse($leave->dinctdate)->toDateString();
            if ($leaveTo < $leaveFrom) {
                continue;
            }

            $durationType = $durationService->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
            $workdays = $workdayCalculator->calculate($employeeModel, $leaveFrom, $leaveTo, $durationType);
            $eligibleDays = collect($workdays['days'] ?? [])
                ->filter(fn (array $day): bool => (float) ($day['eligible_days'] ?? 0) > 0)
                ->values();
            $remainingCapacity = round((float) $workdays['number_of_working_days'], 3);
            if ($remainingCapacity <= 0 || $eligibleDays->isEmpty()) {
                continue;
            }

            $paidDays = max(0.0, (float) ($leave->appday ?? 0));
            if ($leave->appday === null && Schema::hasTable('leaveconsume')) {
                $creditColumns = array_values(array_filter(
                    ['sl', 'vl', 'sil'],
                    fn (string $column): bool => Schema::hasColumn('leaveconsume', $column)
                ));
                if ($creditColumns !== []) {
                    $consumption = DB::table('leaveconsume')
                        ->where('leavefile', $leave->id)
                        ->orderByDesc('id')
                        ->first($creditColumns);
                    if ($consumption) {
                        $paidDays = array_sum(array_map(
                            fn (string $column): float => (float) ($consumption->{$column} ?? 0),
                            $creditColumns
                        ));
                    }
                }
            }

            $remainingPaid = min($remainingCapacity, $paidDays);
            foreach ($eligibleDays as $day) {
                $date = (string) $day['date'];
                $capacity = (float) $day['eligible_days'];
                $paidForDate = min($capacity, $remainingPaid);
                $remainingPaid = max(0.0, $remainingPaid - $paidForDate);
                $unpaidForDate = max(0.0, $capacity - $paidForDate);

                if ($date < $dateFrom || $date > $dateTo || isset($allocationsByDate[$date])) {
                    continue;
                }

                $allocationsByDate[$date] = [
                    'duration_type' => $durationType,
                    'paid_days' => round($paidForDate, 3),
                    'unpaid_days' => round($unpaidForDate, 3),
                ];
            }
        }

        return $allocationsByDate;
    }

    /** @return array<string, 'am'|'pm'> */
    private function approvedPartialOfficialBusinessMap(int $dtrId, string $dateFrom, string $dateTo): array
    {
        if (!Schema::hasTable('obtime') || !Schema::hasTable('obtimerec')) {
            return [];
        }

        $rows = DB::table('obtimerec as obr')
            ->join('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
            ->where('obr.emdtrid', (string) $dtrId)
            ->where('obr.typerec', 1)
            ->where(function ($query): void {
                $query->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
            })
            ->whereBetween('obr.ddate', [$dateFrom, $dateTo])
            ->orderBy('obr.ddate')
            ->orderBy('obr.id')
            ->get([
                'obr.ddate',
                'obr.tinam',
                'obr.toutam',
                'obr.tinpm',
                'obr.toutpm',
            ]);

        $map = [];
        $fullDates = [];
        foreach ($rows as $row) {
            $date = Carbon::parse($row->ddate)->toDateString();
            $hasAm = $this->isActualPunchPair($row->tinam ?? null, $row->toutam ?? null);
            $hasPm = $this->isActualPunchPair($row->tinpm ?? null, $row->toutpm ?? null);
            if (!$hasAm && !$hasPm) {
                $fullDates[$date] = true;
                continue;
            }

            if ($hasAm && $hasPm) {
                $fullDates[$date] = true;
                continue;
            }

            if (!isset($fullDates[$date])) {
                $half = $hasAm ? 'am' : 'pm';
                if (isset($map[$date]) && $map[$date] !== $half) {
                    $fullDates[$date] = true;
                    unset($map[$date]);
                } else {
                    $map[$date] = $half;
                }
            }
        }

        foreach (array_keys($fullDates) as $date) {
            unset($map[$date]);
        }

        return $map;
    }

    private function officialBusinessUnpaidHalfDays(object $employee, string $dateFrom, string $dateTo): float
    {
        if (!Schema::hasTable('obtime') || !Schema::hasTable('obtimerec') || !Schema::hasTable('dtrrec')) {
            return 0.0;
        }

        $unpaidHalfDays = 0.0;
        foreach ($this->approvedPartialOfficialBusinessMap(
            (int) ($employee->dtrid ?? 0),
            $dateFrom,
            $dateTo
        ) as $date => $obHalf) {

            $dtr = DB::table('dtrrec')
                ->where('emid', (string) ($employee->dtrid ?? ''))
                ->whereDate('dtrdate', $date)
                ->first(['amin', 'amout', 'pmin', 'pmout']);

            $hasOppositeBiometric = $obHalf === 'am'
                ? $this->hasBiometricInHalf($dtr?->pmin ?? null, $dtr?->pmout ?? null)
                : $this->hasBiometricInHalf($dtr?->amin ?? null, $dtr?->amout ?? null);

            if (!$hasOppositeBiometric) {
                $unpaidHalfDays += 0.5;
            }
        }

        return round($unpaidHalfDays, 3);
    }

    private function isActualPunchPair(mixed $in, mixed $out): bool
    {
        return $this->isActualPunch($in) && $this->isActualPunch($out);
    }

    private function hasBiometricInHalf(mixed $in, mixed $out): bool
    {
        return $this->isActualPunch($in) || $this->isActualPunch($out);
    }

    private function isOvernightPunchPair(mixed $in, mixed $out): bool
    {
        if (!$this->isActualPunchPair($in, $out)) {
            return false;
        }

        $start = strtotime((string) $in);
        $end = strtotime((string) $out);

        return $start !== false && $end !== false && $end < $start;
    }

    private function isActualPunch(mixed $value): bool
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== ''
            && ! in_array($normalized, ['0', '00:00', '00:00:00', 'OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'], true);
    }

    private function isNoonHourAfternoonPair(mixed $pmIn, mixed $pmOut): bool
    {
        if (! $this->isActualPunch($pmIn) || ! $this->isActualPunch($pmOut)) {
            return false;
        }

        $pmInTimestamp = strtotime((string) $pmIn);
        $pmOutTimestamp = strtotime((string) $pmOut);
        if ($pmInTimestamp === false || $pmOutTimestamp === false) {
            return false;
        }

        $pmInMinute = ((int) date('G', $pmInTimestamp) * 60) + (int) date('i', $pmInTimestamp);
        $pmOutMinute = ((int) date('G', $pmOutTimestamp) * 60) + (int) date('i', $pmOutTimestamp);

        return $pmInMinute >= 12 * 60 && $pmInMinute < 13 * 60
            && $pmOutMinute >= 12 * 60 && $pmOutMinute < 13 * 60;
    }

    private function attendanceHalfWasWorked(
        ?object $dtrRow,
        string $inColumn,
        string $outColumn
    ): bool {
        // Any biometric in the half earns its half-day attendance credit.
        // Late and undertime deductions are handled separately.
        return $dtrRow !== null
            && $this->hasBiometricInHalf(
                $dtrRow->{$inColumn} ?? null,
                $dtrRow->{$outColumn} ?? null
            );
    }

    private function scheduledPaidDays(int $employeeId, string $dateFrom, string $dateTo): float
    {
        $paidDays = 0.0;
        $start = new \DateTimeImmutable($dateFrom);
        $end = new \DateTimeImmutable($dateTo);

        if ($end < $start) {
            return 0.0;
        }

        $dayMap = [
            'Mon' => 1,
            'Tue' => 2,
            'Wed' => 3,
            'Thu' => 4,
            'Fri' => 5,
            'Sat' => 6,
            'Sun' => 7,
        ];

        $hasSchedule = Schema::hasTable('emsched')
            && DB::table('emsched')->where('emid', $employeeId)->exists();

        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $dateString = $date->format('Y-m-d');
            $sday = $dayMap[$date->format('D')] ?? null;

            if (!$hasSchedule) {
                if ((int) $date->format('N') <= 5) {
                    $paidDays += 1;
                }
                continue;
            }

            $schedule = \App\Models\EmSched::effectiveWeeklySchedule($employeeId, $dateString)->firstWhere('sday', $sday);

            if ($this->scheduleHasPaidTime($schedule)) {
                $paidDays += 1;
            }
        }

        return $paidDays;
    }

    private function scheduleHasPaidTime(?object $schedule): bool
    {
        if (!$schedule) {
            return false;
        }

        foreach (['sinam', 'soutam', 'sinpm', 'soutpm'] as $column) {
            $value = trim((string) ($schedule->{$column} ?? ''));
            if ($value !== '' && $value !== '0' && $value !== '00:00:00') {
                return true;
            }
        }

        return false;
    }

    private function daysPresent(object|int $employee, string $dateFrom, string $dateTo, string $halfDayMode = 'half'): float
    {
        $dtrId = is_int($employee) ? $employee : (int) ($employee->dtrid ?? 0);
        $leaveEmployee = is_int($employee)
            ? EmployeeModel::query()->where('dtrid', $dtrId)->first(['id', 'dtrid', 'branch', 'work_category'])
            : $employee;
        $leavePayByDate = $leaveEmployee
            ? $this->approvedLeavePayMap($leaveEmployee, $dateFrom, $dateTo)
            : [];
        $paidLeaveDays = round(array_sum(array_column($leavePayByDate, 'paid_days')), 3);

        if (! Schema::hasTable('evaltime')) {
            return $paidLeaveDays;
        }

        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        if (! $employeeColumn || ! $dateColumn) {
            return $paidLeaveDays;
        }

        $rows = EvalTime::query()
            ->backedByFinalDtr()
            ->where($employeeColumn, $dtrId)
            ->whereBetween($dateColumn, [$dateFrom, $dateTo])
            ->orderBy($dateColumn)
            ->get([$dateColumn, 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm']);

        $scheduleEmployee = $leaveEmployee ? $this->scheduleEmployee($leaveEmployee) : null;
        $holidayWorkedHalves = $scheduleEmployee
            ? $this->holidayWorkedHalfCounts($scheduleEmployee, $dateFrom, $dateTo)
            : [];
        $dtrRows = Schema::hasTable('dtrrec')
            ? DB::table('dtrrec')
                ->where('emid', (string) $dtrId)
                ->whereBetween('dtrdate', [$dateFrom, $dateTo])
                ->get(['dtrdate', 'amin', 'amout', 'pmin', 'pmout'])
                ->keyBy(fn ($dtrRow): string => Carbon::parse($dtrRow->dtrdate)->toDateString())
            : collect();
        $partialOfficialBusinessMap = $this->approvedPartialOfficialBusinessMap($dtrId, $dateFrom, $dateTo);

        // A partial OB or approved leave may have no EvalTime row when the
        // payroll range is generated. Add those authorized dates so their
        // paid time still reaches attendance-based salary.
        $evaluationDates = $rows->mapWithKeys(function ($evaluation) use ($dateColumn): array {
            return [Carbon::parse($evaluation->{$dateColumn})->toDateString() => true];
        });
        foreach (array_unique(array_merge(array_keys($partialOfficialBusinessMap), array_keys($leavePayByDate))) as $date) {
            if ($evaluationDates->has($date)) {
                continue;
            }

            $rows->push((object) [
                $dateColumn => $date,
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
            ]);
            $evaluationDates->put($date, true);
        }
        $rows = $rows
            ->sortBy(fn ($evaluation) => Carbon::parse($evaluation->{$dateColumn})->toDateString())
            ->values();

        // Attendance on a scheduled rest day belongs in rest-day overtime,
        // not in basic salary. Keep the legacy fallback without a schedule.
        $enforceWorkdaySchedule = $scheduleEmployee
            && Schema::hasTable('emsched')
            && DB::table('emsched')->where('emid', (int) $scheduleEmployee->id)->exists();

        $daysWorked = 0.0;
        foreach ($rows as $row) {
            $date = Carbon::parse($row->{$dateColumn})->toDateString();
            $leaveAllocation = $leavePayByDate[$date] ?? null;
            if (isset($holidayWorkedHalves[$date])) {
                $workedHalves = (int) ($holidayWorkedHalves[$date]['worked_halves'] ?? 0);
            } else {
                if ($enforceWorkdaySchedule
                    && ($this->scheduleResolver->resolve($scheduleEmployee, $date)['is_rest_day'] ?? false)) {
                    continue;
                }

                $dtrRow = $dtrRows->get($date);
                $durationType = $leaveAllocation['duration_type'] ?? LeaveDurationService::WHOLE_DAY;

                if (in_array($durationType, [LeaveDurationService::FIRST_HALF, LeaveDurationService::SECOND_HALF], true)) {
                    $workedOppositeHalf = $durationType === LeaveDurationService::FIRST_HALF
                        ? $this->attendanceHalfWasWorked($dtrRow, 'pmin', 'pmout')
                        : $this->attendanceHalfWasWorked($dtrRow, 'amin', 'amout');
                    $daysWorked += min(1.0, (float) ($leaveAllocation['paid_days'] ?? 0) + ($workedOppositeHalf ? 0.5 : 0.0));
                    continue;
                }

                if (isset($partialOfficialBusinessMap[$date])) {
                    // A partial OB authorizes one half. Any biometric in the
                    // opposite half earns its additional half-day credit.
                    $workedHalves = 1;
                    if ($partialOfficialBusinessMap[$date] === 'am') {
                        $workedHalves += $this->hasBiometricInHalf($dtrRow?->pmin ?? null, $dtrRow?->pmout ?? null) ? 1 : 0;
                    } else {
                        $workedHalves += $this->hasBiometricInHalf($dtrRow?->amin ?? null, $dtrRow?->amout ?? null) ? 1 : 0;
                    }
                } else {
                    $noonHourHalfDay = $dtrRow !== null
                        && $this->isNoonHourAfternoonPair(
                            $dtrRow->pmin ?? null,
                            $dtrRow->pmout ?? null
                        );

                    // A regular day is full only when the first AM IN and
                    // final PM OUT are both present. A pair of PM punches in
                    // the 12:00 hour is treated as a half-day pattern, not as
                    // a full-day endpoint. Other punch patterns earn one
                    // half-day at most, even if there is a biometric in each half.
                    $hasFullDayEndpoints = $dtrRow !== null
                        && $this->isActualPunch($dtrRow->amin ?? null)
                        && ! $noonHourHalfDay
                        && $this->isActualPunch($dtrRow->pmout ?? null);
                    $hasAnyBiometric = $this->hasBiometricInHalf(
                        $dtrRow?->amin ?? null,
                        $dtrRow?->amout ?? null
                    ) || (! $noonHourHalfDay && $this->hasBiometricInHalf(
                        $dtrRow?->pmin ?? null,
                        $dtrRow?->pmout ?? null
                    ));

                    $workedHalves = $hasFullDayEndpoints ? 2 : ($hasAnyBiometric ? 1 : 0);
                }
                if (
                    ! ($noonHourHalfDay ?? false)
                    && $this->isOvernightPunchPair($dtrRow?->pmin ?? null, $dtrRow?->pmout ?? null)
                ) {
                    $workedHalves = 2;
                }
            }

            $workedDay = match ($workedHalves) {
                2 => 1.0,
                1 => $halfDayMode === 'exclude' ? 0.0 : ($halfDayMode === 'whole' ? 1.0 : 0.5),
                default => 0.0,
            };
            $daysWorked += min(1.0, $workedDay + (float) ($leaveAllocation['paid_days'] ?? 0));
        }

        return round($daysWorked, 3);
    }

    private function overtimeRows(
        int $dtrId,
        int $month,
        int $year,
        int $cutoff,
        string $dateFrom,
        string $dateTo,
        string $coverageType = 'cutoff'
    ): Collection
    {
        if (!Schema::hasTable('emotadd')) {
            return collect();
        }

        $benefitCol = $this->firstExistingColumn('emotadd', ['benid', 'benefitid', 'payid']);
        $amountCol = $this->firstExistingColumn('emotadd', ['payeeamt', 'amt', 'amount']);
        $employeeCol = $this->firstExistingColumn('emotadd', ['emdtrid', 'dtrid', 'emid']);
        $monthCol = $this->firstExistingColumn('emotadd', ['paymon', 'lmnth', 'mnth']);
        $yearCol = $this->firstExistingColumn('emotadd', ['payyr', 'lyr', 'yr']);
        $periodCol = $this->firstExistingColumn('emotadd', ['paytype', 'payprd', 'period']);

        if (!$benefitCol || !$amountCol || !$employeeCol || !$monthCol || !$yearCol || !$periodCol) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        $query = DB::table('emotadd')
            ->selectRaw("{$benefitCol} as payid, SUM(COALESCE({$amountCol},0)) as amount")
            ->where($employeeCol, $dtrId)
            ->where($monthCol, str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where($yearCol, (string) $year)
            ->where($periodCol, $schedulePeriod)
            ;

        // Overtime postings are also keyed by payroll month/cutoff for
        // legacy compatibility. That key alone is not enough when a month
        // contains multiple coverage ranges: it would pull an older posting
        // into the current payroll run. Restrict postings to the selected
        // coverage range whenever the posting carries coverage dates.
        $coverageFromCol = $this->firstExistingColumn('emotadd', ['basedatefr', 'coverage_from']);
        $coverageToCol = $this->firstExistingColumn('emotadd', ['basedateto', 'coverage_to']);
        $otDateCol = $this->firstExistingColumn('emotadd', ['ot_date', 'otdate']);

        if ($coverageFromCol && $coverageToCol) {
            $query->where(function ($range) use ($coverageFromCol, $coverageToCol, $otDateCol, $dateFrom, $dateTo): void {
                $range
                    ->where(function ($overlap) use ($coverageFromCol, $coverageToCol, $dateFrom, $dateTo): void {
                        $overlap
                            ->where($coverageFromCol, '<=', $dateTo)
                            ->where($coverageToCol, '>=', $dateFrom);
                    })
                    ->orWhere(function ($legacy) use ($coverageFromCol, $coverageToCol, $otDateCol, $dateFrom, $dateTo): void {
                        $legacy->whereNull($coverageFromCol)->whereNull($coverageToCol);

                        if ($otDateCol) {
                            $legacy->whereBetween($otDateCol, [$dateFrom, $dateTo]);
                        }
                    });
            });
        } elseif ($otDateCol) {
            $query->whereBetween($otDateCol, [$dateFrom, $dateTo]);
        }

        return $query
            ->groupBy($benefitCol)
            ->get();
    }

    private function scheduledBenefits(
        int $employeeId,
        int $dtrId,
        int $cutoff,
        string $dateFrom,
        string $dateTo,
        string $coverageType = 'cutoff'
    ): Collection
    {
        if (!Schema::hasTable('benesched') || !Schema::hasTable('benefit') || !Schema::hasTable('embenefit')) {
            return collect();
        }

        $embenefitAmtCol = $this->firstExistingColumn('embenefit', ['amt', 'amount', 'eeamt']);
        $employeeBenefitId = $this->firstExistingColumn('embenefit', ['benefitid', 'beneid']);
        $scheduleBenefitId = $this->firstExistingColumn('benesched', ['beneid', 'benefitid']);
        $scheduleShare = $this->firstExistingColumn('benesched', ['benshare', 'share']);
        $employeeBenefitPeriod = Schema::hasColumn('embenefit', 'schedtype');

        if (!$embenefitAmtCol || !$employeeBenefitId || !$scheduleBenefitId || !$scheduleShare) {
            return collect();
        }

        $computationType = Schema::hasColumn('benefit', 'computation_type')
            ? "COALESCE(b.computation_type, 'fixed')"
            : "'fixed'";
        $halfDayMode = Schema::hasColumn('benefit', 'per_day_half_day_mode')
            ? "COALESCE(b.per_day_half_day_mode, 'half')"
            : "'half'";

        // Regular schedules keep their existing 1-3 values. Weekly schedules
        // use 4-8 so a weekly period cannot inherit a regular 15th/30th
        // benefit schedule just because both use a numeric period of 1 or 2.
        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);
        $schedulePeriods = $coverageType === 'weekly'
            ? [$schedulePeriod]
            : ($cutoff === 3 ? [3] : [$cutoff, 3]);

        $rows = DB::table('benesched as bs')
            ->join('benefit as b', 'b.id', '=', "bs.{$scheduleBenefitId}")
            ->join('embenefit as eb', function ($join) use ($employeeId, $employeeBenefitId, $employeeBenefitPeriod) {
                $join->on("eb.{$employeeBenefitId}", '=', 'b.id')->where('eb.emid', '=', $employeeId);

                if ($employeeBenefitPeriod) {
                    $join->whereColumn('eb.schedtype', 'bs.schedtype');
                }
            })
            ->whereIn('bs.schedtype', $schedulePeriods)
            ->orderByRaw('CASE WHEN bs.schedtype = ? THEN 0 ELSE 1 END', [$schedulePeriod])
            ->orderBy('bs.id')
            ->selectRaw("b.id as payid, COALESCE(eb.{$embenefitAmtCol},0) as base_amount, COALESCE(bs.{$scheduleShare},0) as benefit_share, {$computationType} as computation_type, {$halfDayMode} as per_day_half_day_mode, COALESCE(b.tax,0) as tax, COALESCE(b.ssscon,0) as ssscon")
            ->get();

        $rows = $rows
            ->groupBy('payid')
            ->map(fn (Collection $matches) => $matches->first())
            ->values();

        $daysPresentByMode = [];

        return $rows
            ->map(function ($row) use (&$daysPresentByMode, $dtrId, $dateFrom, $dateTo) {
                $baseAmount = (float) ($row->base_amount ?? 0);

                if ((string) ($row->computation_type ?? 'fixed') === 'per_day_present') {
                    $halfDayMode = (string) ($row->per_day_half_day_mode ?? 'half');
                    $daysPresentByMode[$halfDayMode] ??= $this->daysPresent(
                        $dtrId,
                        $dateFrom,
                        $dateTo,
                        $halfDayMode
                    );
                    $baseAmount *= $daysPresentByMode[$halfDayMode];
                }

                $row->amount = round($baseAmount * (((float) ($row->benefit_share ?? 0)) / 100), 2);

                return $row;
            })
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function adjustedBenefits(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('embenefitadjust') || !Schema::hasTable('benefit')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('embenefitadjust', ['amt', 'amount', 'eeamt']);
        $benefitIdCol = $this->firstExistingColumn('embenefitadjust', ['benefitid', 'beneid']);
        $periodCol = $this->firstExistingColumn('embenefitadjust', ['period', 'payprd']);
        $monthCol = $this->firstExistingColumn('embenefitadjust', ['mnth', 'month', 'lmnth']);
        $yearCol = $this->firstExistingColumn('embenefitadjust', ['yr', 'year', 'lyr']);
        if (!$amountCol || !$benefitIdCol || !$periodCol || !$monthCol || !$yearCol) {
            return collect();
        }

        return DB::table('embenefitadjust as eba')
            ->join('benefit as b', 'b.id', '=', "eba.{$benefitIdCol}")
            ->where('eba.emid', $employeeId)
            ->where("eba.{$periodCol}", $cutoff)
            ->where("eba.{$monthCol}", $month)
            ->where("eba.{$yearCol}", $year)
            ->selectRaw("b.id as payid, COALESCE(eba.{$amountCol},0) as amount, COALESCE(b.tax,0) as tax, COALESCE(b.ssscon,0) as ssscon")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function serviceChargeFilings(
        int $employeeId,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType = 'cutoff'
    ): Collection
    {
        if (!Schema::hasTable('service_charge_filings')) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        return DB::table('service_charge_filings')
            ->where('employee_id', $employeeId)
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->where('payroll_period', $schedulePeriod)
            ->where('status', 'approved')
            ->where(function ($query) {
                $query->whereNull('applied_to_payroll')
                    ->orWhere('applied_to_payroll', false)
                    ->orWhere('applied_to_payroll', 0);
            })
            ->orderBy('filing_date')
            ->orderBy('id')
            ->get(['id', 'service_charge_amount']);
    }

    private function resetServiceChargeFilings(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType = 'cutoff',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): void
    {
        if (
            $employeeIds->isEmpty()
            || !Schema::hasTable('service_charge_filings')
            || !Schema::hasTable('payrelease')
            || !Schema::hasColumn('payrelease', 'service_charge_filing_id')
        ) {
            return;
        }

        $serviceChargeIdsQuery = DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('onhold', $onHold)
            ->whereNotNull('service_charge_filing_id');

        $this->applyCoverageScope($serviceChargeIdsQuery, $coverageType, $dateFrom, $dateTo);

        $serviceChargeIds = $serviceChargeIdsQuery
            ->pluck('service_charge_filing_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($serviceChargeIds->isEmpty()) {
            return;
        }

        DB::table('service_charge_filings')
            ->whereIn('id', $serviceChargeIds)
            ->where('status', 'approved')
            ->update([
                'payroll_id' => null,
                'payrelease_id' => null,
                'applied_to_payroll' => false,
                'applied_at' => null,
                'updated_at' => now(),
            ]);
    }

    private function markServiceChargeApplied(
        int $serviceChargeFilingId,
        int $employeeId,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType = 'cutoff'
    ): void
    {
        if (!Schema::hasTable('service_charge_filings')) {
            return;
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        DB::table('service_charge_filings')
            ->where('id', $serviceChargeFilingId)
            ->where('employee_id', $employeeId)
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->where('payroll_period', $schedulePeriod)
            ->where('status', 'approved')
            ->update([
                'applied_to_payroll' => true,
                'applied_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function travelOrderAllowances(int $employeeId, int $dtrId, string $dateFrom, string $dateTo): Collection
    {
        $rows = collect();

        if (Schema::hasTable('obtime') && Schema::hasColumn('obtime', 'is_payrollable')) {
            $rows = $rows->merge(
                DB::table('obtime')
                    ->where('typerec', 3)
                    ->where('dtremid', $dtrId)
                    ->where('saplv', 0)
                    ->where('is_payrollable', true)
                    ->where(function ($query) {
                        $query->whereNull('allowance_applied_to_payroll')
                            ->orWhere('allowance_applied_to_payroll', false)
                            ->orWhere('allowance_applied_to_payroll', 0);
                    })
                    ->whereDate('dfdate', '<=', $dateTo)
                    ->whereDate('dtdate', '>=', $dateFrom)
                    ->where(function ($query) {
                        $query->where('approved_allowance_amount', '>', 0)
                            ->orWhere(function ($q) {
                                $q->whereNull('approved_allowance_amount')
                                    ->where('allowance_amount', '>', 0);
                            });
                    })
                    ->orderBy('dfdate')
                    ->orderBy('id')
                    ->get(['id', 'allowance_amount', 'approved_allowance_amount'])
                    ->map(function ($row) {
                        $row->source_type = 'travel_order_allowance';
                        return $row;
                    })
            );

            $rows = $rows->merge(
                DB::table('obtime')
                    ->where('typerec', 1)
                    ->where('obtype', 1)
                    ->where('dtremid', $dtrId)
                    ->where('saplv', 0)
                    ->where('is_payrollable', true)
                    ->where(function ($query) {
                        $query->whereNull('allowance_applied_to_payroll')
                            ->orWhere('allowance_applied_to_payroll', false)
                            ->orWhere('allowance_applied_to_payroll', 0);
                    })
                    ->whereDate('dfdate', '<=', $dateTo)
                    ->whereDate('dtdate', '>=', $dateFrom)
                    ->where(function ($query) {
                        $query->where('approved_allowance_amount', '>', 0)
                            ->orWhere(function ($q) {
                                $q->whereNull('approved_allowance_amount')
                                    ->where('allowance_amount', '>', 0);
                            });
                    })
                    ->orderBy('dfdate')
                    ->orderBy('id')
                    ->get(['id', 'allowance_amount', 'approved_allowance_amount'])
                    ->map(function ($row) {
                        $row->source_type = 'official_business_allowance';
                        return $row;
                    })
            );
        }

        if (Schema::hasTable('travel_passes') && Schema::hasColumn('travel_passes', 'is_payrollable')) {
            $rows = $rows->merge(
                DB::table('travel_passes')
                    ->where('employee_id', $employeeId)
                    ->where('status', 'approved')
                    ->where('is_payrollable', true)
                    ->where(function ($query) {
                        $query->whereNull('allowance_applied_to_payroll')
                            ->orWhere('allowance_applied_to_payroll', false)
                            ->orWhere('allowance_applied_to_payroll', 0);
                    })
                    ->whereBetween('travel_date', [$dateFrom, $dateTo])
                    ->where(function ($query) {
                        $query->where('approved_allowance_amount', '>', 0)
                            ->orWhere(function ($q) {
                                $q->whereNull('approved_allowance_amount')
                                    ->where('allowance_amount', '>', 0);
                            });
                    })
                    ->orderBy('travel_date')
                    ->orderBy('id')
                    ->get(['id', 'allowance_amount', 'approved_allowance_amount'])
                    ->map(function ($row) {
                        $row->source_type = 'travel_pass_allowance';
                        return $row;
                    })
            );
        }

        return $rows;
    }

    private function resetTravelOrderAllowances(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType = 'cutoff',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): void
    {
        if ($employeeIds->isEmpty()) {
            return;
        }

        if (
            !Schema::hasTable('payrelease')
            || !Schema::hasColumn('payrelease', 'travel_order_id')
            || !Schema::hasColumn('payrelease', 'travel_order_source_type')
        ) {
            return;
        }

        $releaseScope = function (string $sourceType) use ($employeeIds, $month, $year, $cutoff, $onHold, $coverageType, $dateFrom, $dateTo) {
            $query = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->where('travel_order_source_type', $sourceType);

            $this->applyCoverageScope($query, $coverageType, $dateFrom, $dateTo);

            return $query;
        };

        if (Schema::hasTable('obtime') && Schema::hasColumn('obtime', 'allowance_applied_to_payroll')) {
            $travelOrderIds = $releaseScope('travel_order_allowance')
                ->pluck('travel_order_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if (!$travelOrderIds->isEmpty()) {
                DB::table('obtime')
                    ->whereIn('id', $travelOrderIds)
                    ->update([
                        'allowance_applied_to_payroll' => false,
                        'allowance_payroll_id' => null,
                        'allowance_payrelease_id' => null,
                        'allowance_applied_at' => null,
                    ]);
            }

            $officialBusinessIds = $releaseScope('official_business_allowance')
                ->pluck('travel_order_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if (!$officialBusinessIds->isEmpty()) {
                DB::table('obtime')
                    ->whereIn('id', $officialBusinessIds)
                    ->where('typerec', 1)
                    ->update([
                        'allowance_applied_to_payroll' => false,
                        'allowance_payroll_id' => null,
                        'allowance_payrelease_id' => null,
                        'allowance_applied_at' => null,
                    ]);
            }
        }

        if (Schema::hasTable('travel_passes') && Schema::hasColumn('travel_passes', 'allowance_applied_to_payroll')) {
            $travelPassIds = $releaseScope('travel_pass_allowance')
                ->pluck('travel_order_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if (!$travelPassIds->isEmpty()) {
                DB::table('travel_passes')
                    ->whereIn('id', $travelPassIds)
                    ->update([
                        'allowance_applied_to_payroll' => false,
                        'allowance_payroll_id' => null,
                        'allowance_payrelease_id' => null,
                        'allowance_applied_at' => null,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    private function markTravelOrderAllowanceApplied(int $travelOrderId, string $sourceType = 'travel_order_allowance'): void
    {
        if ($sourceType === 'travel_pass_allowance') {
            if (!Schema::hasTable('travel_passes') || !Schema::hasColumn('travel_passes', 'allowance_applied_to_payroll')) {
                return;
            }

            DB::table('travel_passes')
                ->where('id', $travelOrderId)
                ->update([
                    'allowance_applied_to_payroll' => true,
                    'allowance_applied_at' => now(),
                    'updated_at' => now(),
                ]);

            return;
        }

        if (!Schema::hasTable('obtime') || !Schema::hasColumn('obtime', 'allowance_applied_to_payroll')) {
            return;
        }

        DB::table('obtime')
            ->where('id', $travelOrderId)
            ->where('typerec', $sourceType === 'official_business_allowance' ? 1 : 3)
            ->update([
                'allowance_applied_to_payroll' => true,
                'allowance_applied_at' => now(),
            ]);
    }

    private function scheduledDeductions(
        int $employeeId,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType = 'cutoff',
        bool $obligatoryDeductionExempt = false,
        array $contributionExemptions = []
    ): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deducsched') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $eeColumn = $this->firstExistingColumn('emdeduc', ['amt', 'eeamt', 'amount']);
        $erColumn = $this->firstExistingColumn('emdeduc', ['ermt', 'eramt', 'er_amount']);
        $extraColumn = $this->firstExistingColumn('emdeduc', ['dextra']);
        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'payprd']);
        $scheduleDeducId = $this->firstExistingColumn('deducsched', ['deducid', 'deductionid']);

        if (!$eeColumn || !$periodColumn || !$scheduleDeducId) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        $erSelect = $erColumn ? "COALESCE(ed.{$erColumn},0)" : '0';
        $extraSelect = $extraColumn ? "COALESCE(ed.{$extraColumn},0)" : '0';
        $eeAmountSelect = "(COALESCE(ed.{$eeColumn},0) + {$extraSelect}) as eeamt";

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->join('deducsched as ds', function ($join) use ($schedulePeriod, $scheduleDeducId) {
                $join->on("ds.{$scheduleDeducId}", '=', 'd.id')->where('ds.schedtype', '=', $schedulePeriod);
            })
            ->where('ed.emid', $employeeId)
            ->where("ed.{$periodColumn}", $schedulePeriod)
            ->where('d.obliga', '1');

        // Canonical Retention schedules are authoritative for the payroll
        // period they own. Keep the legacy RTN row as a fallback for periods
        // with no canonical schedule, but never add it on top of one.
        if ($this->hasActiveCanonicalRetention($employeeId, $month, $year, $cutoff)) {
            $query->where(function ($scope) {
                $scope->whereNotIn(DB::raw('UPPER(COALESCE(d.code, ""))'), ['RTN', 'RETENTION_SAVINGS'])
                    ->whereNotIn(DB::raw('UPPER(COALESCE(d.name, ""))'), ['RETENTION', 'RETENTION / EMPLOYEE SAVINGS']);
            });
        }

        if (Schema::hasTable('taxtableno')) {
            $query->leftJoin('taxtableno as tt', 'tt.deduction', '=', 'd.id')
                ->whereNull('tt.deduction');
        }

        return $query
            ->selectRaw("d.id as payid, {$eeAmountSelect}, {$extraSelect} as dextra, {$erSelect} as eramt, COALESCE(d.taxable,0) as taxable, COALESCE(d.ssscon,0) as ssscon, COALESCE(d.code,'') as code, COALESCE(d.name,'') as name")
            ->get()
            ->map(function ($row) use ($obligatoryDeductionExempt, $contributionExemptions) {
                $key = $this->deductionExemptionKey($row);
                $isExempt = $obligatoryDeductionExempt
                    || ($key !== null && ($contributionExemptions[$key] ?? false) === true);

                if ($isExempt) {
                    $row->eeamt = (float) ($row->dextra ?? 0);
                    $row->eramt = 0.0;
                }

                return $row;
            })
            ->filter(fn ($row) => (float) $row->eeamt != 0.0 || (float) $row->eramt != 0.0)
            ->values();
    }

    private function adjustedDeductions(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeducadjust') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('emdeducadjust', ['amt', 'amount', 'eeamt']);
        $deducIdCol = $this->firstExistingColumn('emdeducadjust', ['deducid', 'deductionid']);
        $periodCol = $this->firstExistingColumn('emdeducadjust', ['period', 'payprd']);
        $monthCol = $this->firstExistingColumn('emdeducadjust', ['mnth', 'month', 'lmnth']);
        $yearCol = $this->firstExistingColumn('emdeducadjust', ['yr', 'year', 'lyr']);
        if (!$amountCol || !$deducIdCol || !$periodCol || !$monthCol || !$yearCol) {
            return collect();
        }

        return DB::table('emdeducadjust as eda')
            ->join('deduction as d', 'd.id', '=', "eda.{$deducIdCol}")
            ->where('eda.emid', $employeeId)
            ->where("eda.{$periodCol}", $cutoff)
            ->where("eda.{$monthCol}", $month)
            ->where("eda.{$yearCol}", $year)
            ->selectRaw("d.id as payid, COALESCE(eda.{$amountCol},0) as amount, COALESCE(d.taxable,0) as taxable, COALESCE(d.ssscon,0) as ssscon")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function perEmployeeDeductions(int $employeeId, int $month, int $year, int $cutoff, string $dateFrom, string $dateTo, string $coverageType = 'cutoff'): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deduction')) {
            return collect();
        }

        if (!Schema::hasColumn('emdeduc', 'source_type')) {
            return collect();
        }

        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'payprd']);
        if (!$periodColumn) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);
        $schedulePeriods = $coverageType === 'weekly'
            ? [$schedulePeriod]
            : array_values(array_unique([$cutoff, 3]));

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->where('ed.emid', $employeeId)
            ->where('ed.source_type', 'per_employee')
            ->whereIn("ed.{$periodColumn}", $schedulePeriods);

        // A canonical Retention authorization is the sole source of Retention
        // for that employee. Legacy free-standing Retention rows remain usable
        // only when the employee has no active canonical authorization.
        if ($this->hasActiveCanonicalRetention($employeeId, $month, $year, $cutoff)) {
            $query->where(function ($scope) {
                $scope->whereNotIn(DB::raw('UPPER(COALESCE(d.code, ""))'), ['RTN', 'RETENTION_SAVINGS'])
                    ->whereNotIn(DB::raw('UPPER(COALESCE(d.name, ""))'), ['RETENTION', 'RETENTION / EMPLOYEE SAVINGS']);
            });
        }

        if (Schema::hasColumn('emdeduc', 'status')) {
            $query->where(function ($q) {
                $q->whereNull('ed.status')
                    ->orWhere('ed.status', '')
                    ->orWhere('ed.status', 'active');
            });
        }

        if (Schema::hasColumn('emdeduc', 'start_date')) {
            $query->where(function ($q) use ($dateTo) {
                $q->whereNull('ed.start_date')
                    ->orWhere('ed.start_date', '<=', $dateTo);
            });
        }

        if (Schema::hasColumn('emdeduc', 'end_date')) {
            $query->where(function ($q) use ($dateFrom) {
                $q->whereNull('ed.end_date')
                    ->orWhere('ed.end_date', '>=', $dateFrom);
            });
        }

        $rows = $query
            ->selectRaw("
                ed.id as employee_deduction_id,
                d.id as payid,
                COALESCE(ed.eeamt,0) as amount,
                COALESCE(ed.deduction_mode,'every_cutoff') as deduction_mode,
                ed.remaining_payments,
                COALESCE(d.taxable,0) as taxable,
                COALESCE(d.ssscon,0) as ssscon
            ")
            ->get();

        return $rows
            ->filter(function ($row) use ($month, $year, $cutoff, $coverageType, $dateFrom, $dateTo) {
                $amount = round((float) ($row->amount ?? 0), 2);
                if ($amount <= 0) {
                    return false;
                }

                $mode = (string) ($row->deduction_mode ?? 'every_cutoff');
                $deductionId = (int) ($row->employee_deduction_id ?? 0);

                if ($mode === 'one_time') {
                    return !$this->hasAnyPerEmployeeDeductionPayment($deductionId);
                }

                if ($mode === 'monthly') {
                    return !$this->hasPerEmployeeDeductionPayment($deductionId, $month, $year, null);
                }

                if (!is_null($row->remaining_payments) && (int) $row->remaining_payments <= 0) {
                    return false;
                }

                return !$this->hasPerEmployeeDeductionPayment($deductionId, $month, $year, $cutoff, $coverageType, $dateFrom, $dateTo);
            })
            ->values();
    }

    private function hasActiveCanonicalRetention(int $employeeId, int $month, int $year, int $cutoff): bool
    {
        if (!Schema::hasTable('employee_retention_settings') || !Schema::hasTable('employee_retention_schedules')) {
            return false;
        }

        // A completed, stopped, or explicitly ended canonical source must
        // also suppress the legacy free-standing Retention row. Otherwise a
        // cancelled canonical schedule could accidentally be replaced by the
        // old employee-wide deduction during regeneration. Legacy active
        // settings with a released End Retention history need the same guard.
        $nonCollectible = DB::table('employee_retention_settings as setting')
            ->where('setting.employee_id', $employeeId)
            ->whereIn('setting.status', ['completed', 'stopped', 'ended'])
            ->exists();

        if ($nonCollectible) {
            return true;
        }

        if (Schema::hasTable('employee_retention_withdrawal_requests')
            && Schema::hasColumn('employee_retention_withdrawal_requests', 'retention_setting_id')) {
            $hasHistoricalExplicitEnd = DB::table('employee_retention_withdrawal_requests as withdrawal')
                ->join('employee_retention_settings as setting', 'setting.id', '=', 'withdrawal.retention_setting_id')
                ->where('setting.employee_id', $employeeId)
                ->where('setting.status', 'active')
                ->where('withdrawal.status', 'released')
                ->where('withdrawal.withdrawal_type', 'end_retention')
                ->exists();

            if ($hasHistoricalExplicitEnd) {
                return true;
            }
        }

        $currentCanonicalSchedules = DB::table('employee_retention_settings as setting')
            ->join('employee_retention_schedules as schedule', 'schedule.employee_retention_setting_id', '=', 'setting.id')
            ->where('setting.employee_id', $employeeId)
            ->whereIn('setting.status', ['active', 'ended'])
            ->where('schedule.payroll_month', $month)
            ->where('schedule.payroll_year', $year)
            ->where('schedule.payroll_period', $cutoff)
            ->whereIn('schedule.status', ['pending', 'reversed', 'deducted'])
            ->get([
                'setting.status as setting_status',
                'setting.ended_at',
                'schedule.payroll_year',
                'schedule.payroll_month',
                'schedule.payroll_period',
                'schedule.payroll_coverage_type',
            ]);

        $scheduleCalculator = app(\App\Services\RetentionScheduleCalculator::class);
        $hasCurrentCanonicalSchedule = $currentCanonicalSchedules->contains(function ($row) use ($scheduleCalculator): bool {
            if ((string) $row->setting_status === 'active') {
                return true;
            }

            if (blank($row->ended_at)) {
                return false;
            }

            $scheduleDate = $scheduleCalculator->periodDate(
                (int) $row->payroll_year,
                (int) $row->payroll_month,
                (int) $row->payroll_period,
                (string) ($row->payroll_coverage_type ?: 'cutoff')
            );

            return $scheduleDate !== null
                && $scheduleDate < Carbon::parse($row->ended_at)->toDateString();
        });

        if ($hasCurrentCanonicalSchedule) {
            return true;
        }

        // A canonical authorization remains the source of truth after its
        // planned End while one of its deferred installments is still open.
        // Otherwise a legacy generic Retention row could be applied alongside
        // the arrear on a later payroll run.
        if (! Schema::hasTable('payroll_deduction_arrears')) {
            return false;
        }

        return DB::table('payroll_deduction_arrears as arrear')
            ->join('employee_retention_schedules as schedule', 'schedule.id', '=', 'arrear.employee_retention_schedule_id')
            ->join('employee_retention_settings as setting', 'setting.id', '=', 'schedule.employee_retention_setting_id')
            ->where('arrear.source_type', \App\Models\PayrollDeductionArrear::SOURCE_RETENTION)
            ->where('arrear.status', \App\Models\PayrollDeductionArrear::STATUS_OPEN)
            ->where('setting.employee_id', $employeeId)
            ->whereIn('setting.status', ['active', 'ended'])
            ->exists();
    }

    private function hasAnyPerEmployeeDeductionPayment(int $employeeDeductionId): bool
    {
        if (!Schema::hasTable('employee_deduction_payments')) {
            return false;
        }

        return DB::table('employee_deduction_payments')
            ->where('employee_deduction_id', $employeeDeductionId)
            ->exists();
    }

    private function hasPerEmployeeDeductionPayment(
        int $employeeDeductionId,
        int $month,
        int $year,
        ?int $cutoff,
        string $coverageType = 'cutoff',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): bool
    {
        if (!Schema::hasTable('employee_deduction_payments')) {
            return false;
        }

        $query = DB::table('employee_deduction_payments')
            ->where('employee_deduction_id', $employeeDeductionId)
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->when($cutoff, fn ($query) => $query->where('payroll_period', $cutoff));

        if ($cutoff !== null) {
            $this->applyEmployeeDeductionPaymentCoverageScope($query, $coverageType, $dateFrom, $dateTo);
        }

        return $query->exists();
    }

    private function postPerEmployeeDeductionPayment(
        int $employeeDeductionId,
        int $employeeId,
        int $deductionId,
        int $month,
        int $year,
        int $cutoff,
        float $amount,
        string $coverageType = 'cutoff',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): void {
        if (!Schema::hasTable('employee_deduction_payments')) {
            return;
        }

        $match = [
            'employee_deduction_id' => $employeeDeductionId,
            'payroll_month' => $month,
            'payroll_year' => $year,
            'payroll_period' => $cutoff,
        ];

        if (Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_type')) {
            $match['payroll_coverage_type'] = $coverageType;
        }

        if (Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_from')) {
            $match['payroll_coverage_from'] = $coverageType === 'cutoff' ? null : $dateFrom;
        }

        if (Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_to')) {
            $match['payroll_coverage_to'] = $coverageType === 'cutoff' ? null : $dateTo;
        }

        DB::table('employee_deduction_payments')->updateOrInsert(
            $match,
            [
                'employee_id' => $employeeId,
                'deduction_id' => $deductionId,
                'amount' => round($amount, 2),
                'payment_date' => now()->toDateString(),
                'remarks' => sprintf('Applied in payroll %04d-%02d period %d.', $year, $month, $cutoff),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        if (!Schema::hasColumn('emdeduc', 'remaining_payments')) {
            return;
        }

        $row = DB::table('emdeduc')->where('id', $employeeDeductionId)->lockForUpdate()->first();
        if (!$row) {
            return;
        }

        $mode = (string) ($row->deduction_mode ?? 'every_cutoff');
        $updates = [];

        if (!is_null($row->remaining_payments)) {
            $remainingPayments = max(0, (int) $row->remaining_payments - 1);
            $updates['remaining_payments'] = $remainingPayments;
            $updates['remaining_balance'] = max(0, round((float) ($row->remaining_balance ?? 0) - $amount, 2));

            if ($remainingPayments <= 0) {
                $updates['status'] = 'completed';
            }
        } elseif ($mode === 'one_time') {
            $updates['status'] = 'completed';
        }

        if ($updates) {
            DB::table('emdeduc')->where('id', $employeeDeductionId)->update($updates);
        }
    }

    private function reversePerEmployeeDeductionPayments(
        Collection|array $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType = 'cutoff',
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): void
    {
        if (!Schema::hasTable('employee_deduction_payments') || !Schema::hasTable('emdeduc')) {
            return;
        }

        $employeeIds = collect($employeeIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($employeeIds->isEmpty()) {
            return;
        }

        $paymentsQuery = DB::table('employee_deduction_payments')
            ->whereIn('employee_id', $employeeIds)
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->where('payroll_period', $cutoff);

        $this->applyEmployeeDeductionPaymentCoverageScope($paymentsQuery, $coverageType, $dateFrom, $dateTo);
        $payments = $paymentsQuery->get();

        foreach ($payments as $payment) {
            $deduction = DB::table('emdeduc')->where('id', (int) $payment->employee_deduction_id)->first();
            if ($deduction) {
                $updates = [];

                if (!is_null($deduction->remaining_payments)) {
                    $updates['remaining_payments'] = (int) $deduction->remaining_payments + 1;
                    $updates['remaining_balance'] = round((float) ($deduction->remaining_balance ?? 0) + (float) $payment->amount, 2);
                }

                if (($deduction->status ?? '') === 'completed') {
                    $updates['status'] = 'active';
                }

                if ($updates) {
                    DB::table('emdeduc')->where('id', (int) $deduction->id)->update($updates);
                }
            }
        }

        $deleteQuery = DB::table('employee_deduction_payments')
            ->whereIn('employee_id', $employeeIds)
            ->where('payroll_month', $month)
            ->where('payroll_year', $year)
            ->where('payroll_period', $cutoff);

        $this->applyEmployeeDeductionPaymentCoverageScope($deleteQuery, $coverageType, $dateFrom, $dateTo);
        $deleteQuery->delete();
    }

    private function applyEmployeeDeductionPaymentCoverageScope($query, string $coverageType, ?string $dateFrom, ?string $dateTo): void
    {
        if (!Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_type')) {
            return;
        }

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) {
                $scope->whereNull('payroll_coverage_type')
                    ->orWhere('payroll_coverage_type', 'cutoff');
            });

            return;
        }

        $query->where('payroll_coverage_type', $coverageType);

        if (Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_from')) {
            $query->where('payroll_coverage_from', $dateFrom);
        }

        if (Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_to')) {
            $query->where('payroll_coverage_to', $dateTo);
        }
    }

    private function loanRows(
        int $employeeId,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType = 'cutoff'
    ): Collection
    {
        if (!Schema::hasTable('emloan') || !Schema::hasTable('emloansched') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);
        $configuredPeriods = $coverageType === 'weekly'
            ? [$schedulePeriod]
            : array_values(array_unique([$cutoff, 3]));
        $employeePeriods = $coverageType === 'weekly'
            ? [$schedulePeriod]
            : array_values(array_unique([$cutoff, 3, 1, 2]));

        // The dated emloansched rows are the payroll schedule for a loan.
        // Do not gate them on deducsched: Company Loans does not use the
        // generic deduction schedule table to define its repayment periods.
        $loanDeductionQuery = DB::table('deduction as d')
            ->join('emloan as el', 'd.id', '=', 'el.deduction')
            ->join('emloansched as els', 'els.emloan', '=', 'el.id')
            ->where('els.lmnth', $month)
            ->where('els.lyr', $year)
            ->whereIn('els.lperiod', $configuredPeriods);
        if (Schema::hasTable('company_loan_requests') && Schema::hasTable('employee_account_charges')) {
            $loanDeductionQuery->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('company_loan_requests as clr')
                    ->join('employee_account_charges as eac', function ($join): void {
                        $join->on('eac.source_id', '=', 'clr.id')
                            ->where('eac.source_type', '=', EmployeeAccountCharge::SOURCE_COMPANY_LOAN);
                    })
                    ->whereColumn('clr.emloan_id', 'el.id');
            });
        }
        $loanDeductionIds = $loanDeductionQuery
            ->groupBy('el.deduction')
            ->pluck('el.deduction')
            ->map(fn ($id) => (int) $id)
            ->filter();

        if ($loanDeductionIds->isEmpty()) {
            return collect();
        }

        $rows = collect();

        foreach ($loanDeductionIds as $deductionId) {
            $loanItemsQuery = DB::table('emloansched as els')
                ->join('emloan as el', 'els.emloan', '=', 'el.id')
                ->leftJoin('deduction as d', 'd.id', '=', 'el.deduction')
                ->where('el.employee', $employeeId)
                ->where('el.deduction', $deductionId)
                ->where('els.lmnth', $month)
                ->where('els.lyr', $year)
                ->whereIn('els.lperiod', $employeePeriods);
            if (Schema::hasTable('company_loan_requests') && Schema::hasTable('employee_account_charges')) {
                $loanItemsQuery->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('company_loan_requests as clr')
                        ->join('employee_account_charges as eac', function ($join): void {
                            $join->on('eac.source_id', '=', 'clr.id')
                                ->where('eac.source_type', '=', EmployeeAccountCharge::SOURCE_COMPANY_LOAN);
                        })
                        ->whereColumn('clr.emloan_id', 'el.id');
                });
            }
            $loanItems = $loanItemsQuery->orderBy('el.id')->get([
                    'el.id as lnid',
                    'el.deduction as payid',
                    'els.lperiod',
                    'els.amortization',
                    DB::raw('COALESCE(d.ssscon,0) as ssscon'),
                ]);

            if ($loanItems->isEmpty()) {
                continue;
            }

            $first = $loanItems->first();
            $amount = round((float) $loanItems
                ->groupBy('lnid')
                ->sum(function ($loanRows) use ($cutoff, $coverageType, $schedulePeriod) {
                    $loanRows = collect($loanRows);

                    if ($coverageType === 'weekly') {
                        return $loanRows
                            ->filter(fn ($item) => (int) ($item->lperiod ?? 0) === $schedulePeriod)
                            ->sum(fn ($item) => (float) ($item->amortization ?? 0));
                    }

                    $hasExplicitRows = $loanRows->contains(
                        fn ($item) => in_array((int) ($item->lperiod ?? 0), [1, 2], true)
                    );

                    if ($hasExplicitRows) {
                        return (float) $loanRows
                            ->filter(fn ($item) => (int) ($item->lperiod ?? 0) === $cutoff)
                            ->sum(fn ($item) => (float) ($item->amortization ?? 0));
                    }

                    $legacyMonthlyAmount = (float) $loanRows
                        ->filter(fn ($item) => (int) ($item->lperiod ?? 0) === 3)
                        ->sum(fn ($item) => (float) ($item->amortization ?? 0));

                    if ($cutoff === 1) {
                        return round($legacyMonthlyAmount / 2, 2);
                    }

                    return round($legacyMonthlyAmount - round($legacyMonthlyAmount / 2, 2), 2);
                }), 2);

            if ($amount == 0.0) {
                continue;
            }

            $rows->push((object) [
                'payid' => (int) ($first->payid ?? $deductionId),
                'amount' => $amount,
                'lnid' => (int) ($first->lnid ?? 0),
                'ssscon' => (int) $loanItems->max(fn ($item) => (int) ($item->ssscon ?? 0)),
            ]);
        }

        return $rows->values();
    }

    private function lateRows(int $employeeId, int $dtrId, int $month, int $year, int $cutoff, $basedatefr, $basedateto, string $coverageType = 'cutoff'): Collection
    {
        if (!Schema::hasTable('emlatededuc') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $employeeIdColumn = $this->firstExistingColumn('emlatededuc', ['emid', 'employee_id']);
        $dtrIdColumn = $this->firstExistingColumn('emlatededuc', ['emdtrid', 'dtrid']);
        $monthColumn = $this->firstExistingColumn('emlatededuc', ['paymon', 'month', 'lmnth']);
        $yearColumn = $this->firstExistingColumn('emlatededuc', ['payyr', 'year', 'lyr']);
        $periodColumn = $this->firstExistingColumn('emlatededuc', ['paytype', 'payprd', 'period']);
        $postMonthColumn = $this->firstExistingColumn('emlatededuc', ['paymonpost']);
        $postYearColumn = $this->firstExistingColumn('emlatededuc', ['payyrpost']);
        $postPeriodColumn = $this->firstExistingColumn('emlatededuc', ['paytypepost']);
        $payIdColumn = $this->firstExistingColumn('emlatededuc', ['deducid', 'payid']);
        $amountColumn = $this->firstExistingColumn('emlatededuc', ['payeeamt', 'amt', 'amount']);
        if (!$employeeIdColumn || !$monthColumn || !$yearColumn || !$periodColumn || !$payIdColumn || !$amountColumn) {
            return collect();
        }

        $query = DB::table('emlatededuc as eld')
            ->join('deduction as d', 'd.id', '=', DB::raw("eld.{$payIdColumn}"))
            ->where("eld.{$employeeIdColumn}", $employeeId);

        $targetMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        if ($postMonthColumn && $postYearColumn && $postPeriodColumn) {
            // Late records are created from a DTR source period, but their
            // deduction must be included in the selected post period.
            // Keep the source-period fallback for older rows without a post
            // period saved yet.
            $query->where(function ($periodQuery) use (
                $postMonthColumn,
                $postYearColumn,
                $postPeriodColumn,
                $monthColumn,
                $yearColumn,
                $periodColumn,
                $targetMonth,
                $month,
                $year,
                $cutoff,
                $schedulePeriod,
                $basedatefr,
                $basedateto
            ) {
                $periodQuery
                    ->where(function ($postQuery) use ($postMonthColumn, $postYearColumn, $postPeriodColumn, $targetMonth, $month, $year, $schedulePeriod) {
                        $postQuery
                            ->whereIn("eld.{$postMonthColumn}", [$targetMonth, $month])
                            ->whereIn("eld.{$postYearColumn}", [(string) $year, $year])
                            ->where("eld.{$postPeriodColumn}", $schedulePeriod);
                    })
                    ->orWhere(function ($legacyQuery) use (
                        $postMonthColumn,
                        $postYearColumn,
                        $postPeriodColumn,
                        $monthColumn,
                        $yearColumn,
                        $periodColumn,
                        $targetMonth,
                        $month,
                        $year,
                        $cutoff,
                        $basedatefr,
                        $basedateto
                    ) {
                        $legacyQuery
                            ->where(function ($missingPostMonth) use ($postMonthColumn) {
                                $missingPostMonth
                                    ->whereNull("eld.{$postMonthColumn}")
                                    ->orWhere("eld.{$postMonthColumn}", '');
                            })
                            ->where(function ($missingPostYear) use ($postYearColumn) {
                                $missingPostYear
                                    ->whereNull("eld.{$postYearColumn}")
                                    ->orWhere("eld.{$postYearColumn}", '');
                            })
                            ->where(function ($missingPostPeriod) use ($postPeriodColumn) {
                                $missingPostPeriod
                                    ->whereNull("eld.{$postPeriodColumn}")
                                    ->orWhere("eld.{$postPeriodColumn}", '')
                                    ->orWhere("eld.{$postPeriodColumn}", 0);
                            })
                            ->whereIn("eld.{$monthColumn}", [$targetMonth, $month])
                            ->whereIn("eld.{$yearColumn}", [(string) $year, $year])
                            ->where("eld.{$periodColumn}", $cutoff)
                            ->where("eld.basedatefr", $basedatefr)
                            ->where("eld.basedateto", $basedateto);
                    });
            });
        } else {
            // Older installations may not have destination-period columns.
            $query
                ->whereIn("eld.{$monthColumn}", [$targetMonth, $month])
                ->whereIn("eld.{$yearColumn}", [(string) $year, $year])
                ->where("eld.{$periodColumn}", $cutoff)
                ->where("eld.basedatefr", $basedatefr)
                ->where("eld.basedateto", $basedateto);
        }

        if ($dtrIdColumn) {
            $query->where("eld.{$dtrIdColumn}", $dtrId);
        }

        return $query
            ->selectRaw("COALESCE(eld.{$payIdColumn},0) as payid, COALESCE(eld.{$amountColumn},0) as amount, COALESCE(d.taxable,0) as taxable, COALESCE(d.ssscon,0) as ssscon")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function withholdingTaxRows(
        int $employeeId,
        int $cutoff,
        string $coverageType = 'cutoff',
        bool $obligatoryDeductionExempt = false,
        float $taxableCompensation = 0.0,
        int $employeeTaxTableId = 0,
    ): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deduction') || !Schema::hasTable('deducsched')) {
            return collect();
        }

        $eeColumn = $this->firstExistingColumn('emdeduc', ['amt', 'eeamt', 'amount']);
        $extraColumn = $this->firstExistingColumn('emdeduc', ['dextra']);
        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'payprd']);
        if (!$eeColumn || !$periodColumn) {
            return collect();
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        $eeSelect = "COALESCE(ed.{$eeColumn},0)";
        $extraSelect = $extraColumn ? "COALESCE(ed.{$extraColumn},0)" : '0';
        $amountSelect = "({$eeSelect} + {$extraSelect})";

        if ($obligatoryDeductionExempt) {
            $amountSelect = "CASE WHEN COALESCE(d.obliga,0) = 1 THEN {$extraSelect} ELSE {$amountSelect} END";
        }

        $withholdingDeductionQuery = DB::table('deducsched as ds')
            ->join('deduction as d', 'ds.deducid', '=', 'd.id')
            ->where('d.deductype', '4')
            ->where('ds.schedtype', $schedulePeriod);

        $assignedTaxDeductionId = null;
        if (
            $employeeTaxTableId > 0
            && Schema::hasTable('taxtablename')
            && Schema::hasColumn('taxtablename', 'deduction')
        ) {
            $assignedTaxDeductionId = (int) DB::table('taxtablename')
                ->where('id', $employeeTaxTableId)
                ->value('deduction') ?: null;
        }

        if ($assignedTaxDeductionId !== null) {
            // A rate row can exist for ordinary deductions too. Resolve the
            // scheduled withholding deduction from this employee's assigned
            // tax table, which has an explicit deduction owner.
            $withholdingDeductionQuery->where('d.id', $assignedTaxDeductionId);
        } else {
            // Legacy records may not have employee.taxexemp populated. In that
            // case, use the explicitly named tax deduction instead of the
            // first deductype=4 item (which can be a loan).
            $withholdingDeductionQuery->where(function ($query) {
                $query->whereRaw('LOWER(COALESCE(d.name, "")) LIKE ?', ['%tax%']);
                if (Schema::hasColumn('deduction', 'code')) {
                    $query->orWhereRaw('LOWER(COALESCE(d.code, "")) LIKE ?', ['%tax%']);
                }
            });
            if (Schema::hasTable('taxtablename') && Schema::hasColumn('taxtablename', 'deduction')) {
                $withholdingDeductionQuery->whereExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('taxtablename as tax_table')
                        ->whereColumn('tax_table.deduction', 'd.id')
                        ->whereNotNull('tax_table.taxtitle')
                        ->whereRaw("TRIM(tax_table.taxtitle) <> ''");
                });
            }
        }

        $withholdingDeduction = $withholdingDeductionQuery
            ->orderBy('d.id')
            ->first([
                'd.id',
                'd.contritype',
                'ds.econtri',
            ]);

        if (!$withholdingDeduction) {
            return collect();
        }

        $periodMatchesTable = $coverageType !== 'weekly'
            && (
                ((int) ($withholdingDeduction->contritype ?? 0) === 2 && in_array($cutoff, [1, 2], true))
                || ((int) ($withholdingDeduction->contritype ?? 0) === 1 && $cutoff === 3)
            );

        $calculatedAmount = null;
        $taxCalculationDetails = null;
        if ($periodMatchesTable) {
            if ($obligatoryDeductionExempt) {
                $calculatedAmount = 0.0;
                $taxCalculationDetails = [
                    'method' => 'exempt',
                    'explanation' => 'Withholding tax was set to zero because the employee is exempt from obligatory deductions.',
                    'tax' => 0.0,
                ];
            } else {
                $taxCalculationDetails = $this->withholdingTaxCalculator->calculateDetailed(
                    employeeId: $employeeId,
                    deductionId: (int) $withholdingDeduction->id,
                    taxableCompensation: $taxableCompensation,
                    employeeSharePercent: (float) ($withholdingDeduction->econtri ?? 100),
                    employeeTaxTableId: $employeeTaxTableId > 0 ? $employeeTaxTableId : null,
                );
                $calculatedAmount = $taxCalculationDetails['tax'] ?? null;
            }

            if ($calculatedAmount !== null) {
                $taxCalculationDetails['payroll_period'] = (int) ($withholdingDeduction->contritype ?? 0) === 1
                    ? 'Monthly'
                    : 'Semi-monthly';
                return collect([ (object) [
                    'payid' => (int) $withholdingDeduction->id,
                    'amount' => $calculatedAmount,
                    'ssscon' => 0,
                    'tax_details' => $taxCalculationDetails,
                ]])->filter(fn ($row) => (float) $row->amount != 0.0)->values();
            }
        }

        $fallbackReason = $periodMatchesTable
            ? 'A usable tax table could not be resolved, so the scheduled employee tax deduction amount was used.'
            : 'This payroll coverage does not match the configured monthly or semi-monthly tax-table period, so the scheduled employee tax deduction amount was used.';

        return DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->where('ed.emid', $employeeId)
            ->where('ed.deducid', (int) $withholdingDeduction->id)
            ->where("ed.{$periodColumn}", $schedulePeriod)
            ->selectRaw("d.id as payid, {$amountSelect} as amount, COALESCE(d.ssscon,0) as ssscon")
            ->get()
            ->map(function ($row) use ($fallbackReason) {
                $row->tax_details = [
                    'method' => 'scheduled_deduction',
                    'explanation' => $fallbackReason,
                    'tax' => round((float) ($row->amount ?? 0), 2),
                ];

                return $row;
            })
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    /**
     * Build the configured taxable compensation base from the same earnings
     * and deduction rows that will be written to this payroll draft.
     * Mandatory employee contributions reduce the BIR compensation base.
     * Other deductions reduce it only when their Taxable flag is enabled.
     *
     * @param array<int, array<string, mixed>> $releaseRows
     */
    private function taxableCompensationAuditFromReleaseRows(array $releaseRows): array
    {
        $taxableCompensation = 0.0;
        $items = [];
        $benefitMeta = $this->benefitMeta();
        $deductionMeta = $this->deductionMeta();

        foreach ($releaseRows as $row) {
            $payType = (int) ($row['paytype'] ?? 0);
            $payId = (int) ($row['payid'] ?? 0);
            $amount = round((float) ($row['eeamt'] ?? 0), 2);
            if ($amount == 0.0) {
                continue;
            }

            $impact = 0.0;
            $reason = '';

            if ($payType === 1 || $payType === 2) {
                $impact = $amount;
                $reason = $payType === 1
                    ? 'Included as basic salary.'
                    : 'Included as payroll compensation (pay type 2).';
            } elseif ($payType === 3) {
                if ((int) ($benefitMeta[$payId]['tax'] ?? 0) === 1) {
                    $impact = $amount;
                    $reason = 'Included because the Benefit setup Taxable checkbox is on.';
                } else {
                    $reason = 'Excluded because the Benefit setup Taxable checkbox is off.';
                }
            } elseif (in_array($payType, [4, 6], true)) {
                $deduction = $deductionMeta[$payId] ?? null;
                if ($deduction !== null) {
                    $isTaxable = (int) ($deduction['taxable'] ?? 0) === 1;
                    $exemptionKey = $this->deductionExemptionKey((object) $deduction);
                    if ($isTaxable || $exemptionKey !== null) {
                        $impact = -$amount;
                        $reason = $isTaxable
                            ? 'Reduces the base because the Deduction setup Taxable checkbox is on.'
                            : 'Reduces the base as a mandatory employee ' . strtoupper((string) $exemptionKey) . ' contribution.';
                    } else {
                        $reason = 'Excluded because it is not marked Taxable and is not identified as a mandatory contribution.';
                    }
                } else {
                    $reason = 'Excluded because the deduction setup record could not be found.';
                }
            } elseif ($payType === 5) {
                $reason = 'Excluded: loan deductions do not reduce this tax base.';
            } elseif ($payType === 7) {
                $reason = 'Excluded: withholding tax is calculated after this base, so it is not part of its own calculation.';
            } else {
                $reason = 'Excluded because this payroll item type is not used in the withholding tax base.';
            }

            $taxableCompensation = round($taxableCompensation + $impact, 2);
            $items[] = [
                'no' => count($items) + 1,
                'title' => $this->breakdownTitle($payType, $payId),
                'source_amount' => $amount,
                'source_amount_text' => '₱' . number_format($amount, 2),
                'impact' => round($impact, 2),
                'amount_text' => ($impact > 0 ? '+' : ($impact < 0 ? '−' : '')) . '₱' . number_format(abs($impact), 2),
                'detail_text' => 'Payroll amount ₱' . number_format($amount, 2) . ' · ' . $reason,
            ];
        }

        $taxableCompensation = round($taxableCompensation, 2);
        if ($taxableCompensation < 0) {
            $floorAdjustment = round(abs($taxableCompensation), 2);
            $items[] = [
                'no' => count($items) + 1,
                'title' => 'Minimum taxable compensation adjustment',
                'source_amount' => $floorAdjustment,
                'source_amount_text' => '₱' . number_format($floorAdjustment, 2),
                'impact' => $floorAdjustment,
                'amount_text' => '+₱' . number_format($floorAdjustment, 2),
                'detail_text' => 'Adjustment · Taxable compensation cannot be less than 0.00.',
            ];
            $taxableCompensation = 0.0;
        }

        return [
            'total' => max(0.0, $taxableCompensation),
            'items' => $items,
        ];
    }

    private function saveTaxBaseAudit(
        int $employeeId,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType,
        string $dateFrom,
        string $dateTo,
        string $payrollRunKey,
        float $taxableCompensation,
        float $withholdingTax,
        array $items,
        ?array $taxCalculationDetails
    ): void {
        if (!Schema::hasTable('payroll_tax_base_audits')) {
            return;
        }

        $now = now();
        DB::table('payroll_tax_base_audits')->updateOrInsert(
            [
                'emid' => $employeeId,
                'payroll_run_key' => $payrollRunKey,
                'onhold' => $onHold,
            ],
            [
                'lmnth' => $month,
                'lyr' => $year,
                'payprd' => $cutoff,
                'payroll_coverage_type' => $coverageType,
                'payroll_coverage_from' => $dateFrom,
                'payroll_coverage_to' => $dateTo,
                'taxable_compensation' => round($taxableCompensation, 2),
                'withholding_tax' => round($withholdingTax, 2),
                'breakdown_json' => json_encode($items, JSON_THROW_ON_ERROR),
                'tax_calculation_json' => $taxCalculationDetails === null
                    ? null
                    : json_encode($taxCalculationDetails, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    private function deleteTaxBaseAuditsForScope(
        Collection $employeeIds,
        int $month,
        int $year,
        int $cutoff,
        int $onHold,
        string $coverageType,
        ?string $dateFrom,
        ?string $dateTo
    ): void {
        if (!Schema::hasTable('payroll_tax_base_audits') || $employeeIds->isEmpty()) {
            return;
        }

        $query = DB::table('payroll_tax_base_audits')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $cutoff)
            ->where('onhold', $onHold);

        $this->applyCoverageScope($query, $coverageType, $dateFrom, $dateTo, 'payroll_tax_base_audits');
        $query->delete();
    }

    private function buildDisplayColumns(Collection $releaseRows): array
    {
        $columns = [];
        $seen = [];
        $holidayPayBenefitId = $this->holidayPayBenefitId();

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId = (int) $row->payid;

            if (!in_array($payType, [1, 2, 3, 4, 5, 6, 7], true)) {
                continue;
            }

            $governmentLoanId = (int) ($row->government_loan_id ?? 0);
            $monetizationId = (int) ($row->leave_credit_monetization_id ?? 0);
            $key = $this->columnKey($payType, $payId, $governmentLoanId, $monetizationId);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            if ($payType === 1) {
                $columns[] = [
                    'key' => $key,
                    'label' => 'Salary',
                    'paytype' => 1,
                    'payid' => 0,
                    'sign' => 1,
                    'clickable' => false,
                ];
                continue;
            }

            if (in_array($payType, [2, 3], true)) {
                $columns[] = [
                    'key' => $key,
                    'label' => $monetizationId > 0
                        ? 'Leave Monetization'
                        : ($payType === 3 && $holidayPayBenefitId === $payId
                        ? 'Holiday Pay'
                        : ($this->benefitName($payId) ?: ('Benefit #' . $payId))),
                    'paytype' => $payType,
                    'payid' => $payId,
                    'sign' => 1,
                    'clickable' => false,
                ];
                continue;
            }

            if ($payType === 4) {
                $columns[] = [
                    'key' => $key,
                    'label' => $this->deductionName($payId) ?: ('Deduction #' . $payId),
                    'paytype' => 4,
                    'payid' => $payId,
                    'sign' => -1,
                    'clickable' => true,
                ];
                continue;
            }

            if (in_array($payType, [5, 6], true)) {
                $columns[] = [
                    'key' => $key,
                    'label' => $governmentLoanId > 0
                        ? 'Government Loan'
                        : ($this->deductionName($payId) ?: ('Deduction #' . $payId)),
                    'paytype' => $payType,
                    'payid' => $payId,
                    'sign' => -1,
                    'clickable' => false,
                ];
                continue;
            }

            if ($payType === 7) {
                $columns[] = [
                    'key' => $key,
                    'label' => $this->deductionName($payId) ?: 'Withholding Tax',
                    'paytype' => 7,
                    'payid' => $payId,
                    'sign' => -1,
                    'clickable' => true,
                ];
            }
        }

        usort($columns, function (array $a, array $b) use ($holidayPayBenefitId) {
            $sortOrder = function (array $column) use ($holidayPayBenefitId): int {
                if (($column['paytype'] ?? null) === 1) {
                    return 1;
                }
                if (($column['paytype'] ?? null) === 3 && ($column['payid'] ?? null) === $holidayPayBenefitId) {
                    return 2;
                }
                if (($column['paytype'] ?? null) === 2) {
                    return 3;
                }
                if (($column['paytype'] ?? null) === 3) {
                    return 4;
                }

                return ((int) ($column['paytype'] ?? 0)) + 3;
            };

            $left = $sortOrder($a);
            $right = $sortOrder($b);
            if ($left === $right) {
                return ($a['payid'] ?? 0) <=> ($b['payid'] ?? 0);
            }
            return $left <=> $right;
        });

        return $columns;
    }

    private function addReleaseRow(
        array &$rows,
        int $payType,
        int $payId,
        float $eeAmount,
        float $erAmount = 0.0,
        int $lnid = 0,
        int $employeeAccountChargeId = 0,
        int $employeeAccountChargeScheduleId = 0,
        string $chargeSourceType = '',
        ?string $payrollRunKey = null,
        string $retentionSourceType = '',
        int $retentionSettingId = 0,
        int $retentionScheduleId = 0,
        int $employeeDeductionId = 0,
        string $deductionSourceType = '',
        int $serviceChargeFilingId = 0,
        string $serviceChargeSourceType = '',
        int $travelOrderId = 0,
        string $travelOrderSourceType = '',
        int $employeeRetentionTransactionId = 0,
        int $governmentLoanId = 0,
        int $governmentLoanScheduleId = 0,
        int $governmentLoanTransactionId = 0,
        bool $protectedPosted = false,
        ?int $leaveCreditMonetizationId = null,
        array $protectedSnapshotActions = [],
    ): void
    {
        $eeAmount = round($eeAmount, 2);
        $erAmount = round($erAmount, 2);

        if ($eeAmount == 0.0 && $erAmount == 0.0) {
            return;
        }

        $key = $payType . ':' . $payId . ':' . $lnid . ':' . $employeeAccountChargeId . ':' . $employeeAccountChargeScheduleId . ':' . $employeeDeductionId . ':' . $serviceChargeFilingId . ':' . $travelOrderId . ':' . $retentionSettingId . ':' . $retentionScheduleId . ':' . $governmentLoanId . ':' . $governmentLoanScheduleId . ':' . $governmentLoanTransactionId . ':' . $travelOrderSourceType . ':' . ($payrollRunKey ?? '') . ':' . ($leaveCreditMonetizationId ?? '');
        if (!isset($rows[$key])) {
            $rows[$key] = [
                'paytype' => $payType,
                'payid' => $payId,
                'eeamt' => 0.0,
                'eramt' => 0.0,
                'lnid' => $lnid,
                'employee_account_charge_id' => $employeeAccountChargeId,
                'employee_account_charge_schedule_id' => $employeeAccountChargeScheduleId,
                'charge_source_type' => $chargeSourceType,
                'payroll_run_key' => $payrollRunKey,
                'employee_retention_transaction_id' => $employeeRetentionTransactionId,
                'retention_schedule_id' => $retentionScheduleId,
                'government_loan_id' => $governmentLoanId,
                'government_loan_schedule_id' => $governmentLoanScheduleId,
                'government_loan_transaction_id' => $governmentLoanTransactionId,
                'protected_posted' => $protectedPosted,
                'protected_snapshot_actions' => [],
                'retention_source_type' => $retentionSourceType,
                'retention_setting_id' => $retentionSettingId,
                'retention_schedule_id' => $retentionScheduleId,
                'employee_deduction_id' => $employeeDeductionId,
                'deduction_source_type' => $deductionSourceType,
                'service_charge_filing_id' => $serviceChargeFilingId,
                'service_charge_source_type' => $serviceChargeSourceType,
                'travel_order_id' => $travelOrderId,
                'travel_order_source_type' => $travelOrderSourceType,
                'leave_credit_monetization_id' => $leaveCreditMonetizationId,
            ];
        }

        $rows[$key]['eeamt'] = round($rows[$key]['eeamt'] + $eeAmount, 2);
        $rows[$key]['eramt'] = round($rows[$key]['eramt'] + $erAmount, 2);
        if ($employeeRetentionTransactionId) {
            $rows[$key]['employee_retention_transaction_id'] = $employeeRetentionTransactionId;
        }
        if ($retentionScheduleId) {
            $rows[$key]['retention_schedule_id'] = $retentionScheduleId;
        }
        if ($protectedSnapshotActions !== []) {
            $rows[$key]['protected_snapshot_actions'] = array_merge(
                $rows[$key]['protected_snapshot_actions'] ?? [],
                $protectedSnapshotActions
            );
        }
        $rows[$key]['protected_posted'] = (bool) ($rows[$key]['protected_posted'] || $protectedPosted);
    }

    private function addBreakdownRow(array &$rows, int $payType, int $payId, float $amount): void
    {
        $amount = round($amount, 2);
        if ($amount == 0.0) {
            return;
        }

        $rows[] = [
            'paytype' => $payType,
            'payid' => $payId,
            'amount' => $amount,
        ];
    }

    private function sssMonthlyBase(int $employeeId, object $salaryGrade, int $sssId): float
    {
        $monthlySalary = (float) ($salaryGrade->sgamount ?? 0);
        $halfSalary = (float) ($salaryGrade->sghalf ?? 0);
        $benefits = 0.0;

        if (Schema::hasTable('embenefit') && Schema::hasColumn('embenefit', 'amt')) {
            $benefits = (float) DB::table('embenefit')
                ->where('emid', $employeeId)
                ->sum('amt');
        }

        $deduction = DB::table('deduction')
            ->where('id', $sssId)
            ->first(['contritype', 'groupto']);

        $contributionType = (int) ($deduction->contritype ?? 0);
        $groupTo = (int) ($deduction->groupto ?? 0);

        if ($contributionType === 1) {
            return round($groupTo === 2 ? $monthlySalary : $monthlySalary + $benefits, 2);
        }

        if ($contributionType === 2) {
            if ($groupTo === 2) {
                return round($halfSalary > 0 ? $halfSalary : $monthlySalary / 2, 2);
            }

            return round(($monthlySalary + $benefits) / 2, 2);
        }

        return round($monthlySalary, 2);
    }

    private function regularSssDeductionId(): ?int
    {
        if (!Schema::hasTable('deduction')) {
            return null;
        }

        $row = DB::table('deduction')
            ->where(function ($q) {
                $q->where('name', 'SSS Contribution')
                    ->orWhere('code', 'SSS Contri')
                    ->orWhere('code', 'SSS Contribution')
                    ->orWhere('name', 'SSS Premium')
                    ->orWhere('code', 'SSS Premium');
            })
            ->orderBy('id')
            ->first(['id']);

        if ($row) {
            return (int) $row->id;
        }

        $fallback = DB::table('deduction')
            ->where(function ($q) {
                $q->where('name', 'like', '%SSS%')
                    ->orWhere('code', 'like', '%SSS%');
            })
            ->orderBy('id')
            ->first(['id']);

        return $fallback ? (int) $fallback->id : null;
    }

    private function employeeContributionExemptions(object $employee): array
    {
        $legacy = (int) ($employee->obligatory_deduction_exempt ?? 0) === 1;

        return [
            'sss' => $legacy || (int) ($employee->sss_exempt ?? 0) === 1,
            'philhealth' => $legacy || (int) ($employee->philhealth_exempt ?? 0) === 1,
            'pagibig' => $legacy || (int) ($employee->pagibig_exempt ?? 0) === 1,
        ];
    }

    private function deductionExemptionKey($deduction): ?string
    {
        $code = strtolower(trim((string) ($deduction->code ?? '')));
        $name = strtolower(trim((string) ($deduction->name ?? '')));
        $text = preg_replace('/[^a-z0-9]+/', ' ', $code . ' ' . $name) ?? '';

        if (str_contains($text, 'loan')) {
            return null;
        }

        if (str_contains($text, 'sss')) {
            return 'sss';
        }

        if (str_contains($text, 'philhealth') || str_contains($text, 'phil health') || str_contains($text, 'phic')) {
            return 'philhealth';
        }

        if (str_contains($text, 'pagibig') || str_contains($text, 'pag ibig') || str_contains($text, 'hdmf')) {
            return 'pagibig';
        }

        return null;
    }

    private function sssContributionFromBase(int $sssId, float $sssBase): array
    {
        if ($sssBase <= 0) {
            return [0.0, 0.0];
        }

        if (Schema::hasTable('deductablecontri')) {
            $row = DB::table('deductablecontri')
                ->where('deduction', $sssId)
                ->where('sgrage1', '<=', $sssBase)
                ->where(function ($q) use ($sssBase) {
                    $q->where('sgrage2', '>=', $sssBase)
                      ->orWhereNull('sgrage2')
                      ->orWhere('sgrage2', 0);
                })
                ->orderByDesc('sgrage1')
                ->first();

            if ($row) {
                return [
                    round((float) ($row->see ?? 0), 2),
                    round((float) ($row->ser ?? 0), 2),
                ];
            }
        }

        if (Schema::hasTable('ssscontribution')) {
            $fromCol = $this->firstExistingColumn('ssscontribution', ['sumcompfrom', 'compfrom']);
            $toCol = $this->firstExistingColumn('ssscontribution', ['sumcompto', 'compto']);
            $eeCol = $this->firstExistingColumn('ssscontribution', ['eeamt', 'amount']);
            $erCol = $this->firstExistingColumn('ssscontribution', ['eramt', 'ermt']);

            if ($fromCol && $toCol) {
                $row = DB::table('ssscontribution')
                    ->where($fromCol, '<=', $sssBase)
                    ->where($toCol, '>=', $sssBase)
                    ->first();

                if ($row) {
                    return [
                        round((float) ($eeCol ? ($row->$eeCol ?? 0) : 0), 2),
                        round((float) ($erCol ? ($row->$erCol ?? 0) : 0), 2),
                    ];
                }
            }
        }

        return [0.0, 0.0];
    }

    /**
     * Return the configured EE/ER percentages for this exact payroll period.
     * A missing schedule means the contribution is not due in this payroll.
     *
     * @return array{employee: int, employer: int}|null
     */
    private function deductionScheduleRates(int $deductionId, int $cutoff, string $coverageType = 'cutoff'): ?array
    {
        if (!Schema::hasTable('deducsched')) {
            return null;
        }

        $schedulePeriod = $this->schedulePeriodForPayroll($coverageType, $cutoff);

        $row = DB::table('deducsched')
            ->where('deducid', $deductionId)
            ->where('schedtype', $schedulePeriod)
            ->first(['econtri', 'emcontri']);

        if (!$row) {
            return null;
        }

        return [
            'employee' => (int) ($row->econtri ?? 0),
            'employer' => (int) ($row->emcontri ?? 0),
        ];
    }

    private function employeeDeductionAdditional(int $employeeId, int $deductionId, int $schedulePeriod): float
    {
        if (
            !Schema::hasTable('emdeduc')
            || !Schema::hasTable('deduction')
            || !Schema::hasTable('deducsched')
            || !Schema::hasColumn('emdeduc', 'dextra')
        ) {
            return 0.0;
        }

        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'payprd']);
        $scheduleDeducId = $this->firstExistingColumn('deducsched', ['deducid', 'deductionid']);
        if (!$periodColumn || !$scheduleDeducId) {
            return 0.0;
        }

        $amount = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->join('deducsched as ds', function ($join) use ($schedulePeriod, $scheduleDeducId) {
                $join->on("ds.{$scheduleDeducId}", '=', 'd.id')
                    ->where('ds.schedtype', '=', $schedulePeriod);
            })
            ->where('ed.emid', $employeeId)
            ->where('ed.deducid', $deductionId)
            ->where("ed.{$periodColumn}", $schedulePeriod)
            ->where('d.obliga', '1')
            ->value('ed.dextra');

        return round((float) ($amount ?? 0), 2);
    }

    private function upsertEmployeeDeduction(int $employeeId, int $deductionId, int $cutoff, float $eeAmount, float $erAmount): void
    {
        if (!Schema::hasTable('emdeduc')) {
            return;
        }

        $eeColumn = $this->firstExistingColumn('emdeduc', ['eeamt', 'amt', 'amount']);
        $erColumn = $this->firstExistingColumn('emdeduc', ['eramt', 'ermt']);
        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'payprd']);

        if (!$eeColumn) {
            return;
        }

        $query = DB::table('emdeduc')
            ->where('emid', $employeeId)
            ->where('deducid', $deductionId);

        if ($periodColumn) {
            $query->where($periodColumn, $cutoff);
        }

        $existing = $query->first();

        $payload = [$eeColumn => round($eeAmount, 2)];
        if ($erColumn) {
            $payload[$erColumn] = round($erAmount, 2);
        }
        if ($periodColumn) {
            $payload[$periodColumn] = $cutoff;
        }

        if ($existing) {
            DB::table('emdeduc')->where('id', $existing->id)->update($payload);
        } else {
            DB::table('emdeduc')->insert(array_merge([
                'emid' => $employeeId,
                'deducid' => $deductionId,
            ], $payload));
        }
    }

    private function previousSecondQuincenaNet(int $employeeId, int $month, int $year): float
    {
        if (!Schema::hasTable('payreleasenet')) {
            return 0.0;
        }

        $row = DB::table('payreleasenet')
            ->where('emid', $employeeId)
            ->where('lmnthapp', $month)
            ->where('lyrapp', $year)
            ->where('payprd', 2)
            ->orderByDesc('id')
            ->first(['netsal']);

        return round((float) ($row->netsal ?? 0), 2);
    }

    private function benefitHasSssCon(int $benefitId): bool
    {
        return (int) ($this->benefitMeta()[$benefitId]['ssscon'] ?? 0) === 1;
    }

    private function benefitMeta(): array
    {
        if ($this->benefitMetaMap !== null) {
            return $this->benefitMetaMap;
        }

        $this->benefitMetaMap = [];
        if (!Schema::hasTable('benefit')) {
            return $this->benefitMetaMap;
        }

        foreach (DB::table('benefit')->get(['id', 'name', 'tax', 'ssscon']) as $row) {
            $this->benefitMetaMap[(int) $row->id] = [
                'name' => (string) ($row->name ?? ''),
                'tax' => (int) ($row->tax ?? 0),
                'ssscon' => (int) ($row->ssscon ?? 0),
            ];
        }

        return $this->benefitMetaMap;
    }

    private function deductionMeta(): array
    {
        if ($this->deductionMetaMap !== null) {
            return $this->deductionMetaMap;
        }

        $this->deductionMetaMap = [];
        if (!Schema::hasTable('deduction')) {
            return $this->deductionMetaMap;
        }

        $columns = ['id', 'name', 'taxable', 'ssscon'];
        if (Schema::hasColumn('deduction', 'code')) {
            $columns[] = 'code';
        }

        foreach (DB::table('deduction')->get($columns) as $row) {
            $this->deductionMetaMap[(int) $row->id] = [
                'code' => (string) ($row->code ?? ''),
                'name' => (string) ($row->name ?? ''),
                'taxable' => (int) ($row->taxable ?? 0),
                'ssscon' => (int) ($row->ssscon ?? 0),
            ];
        }

        return $this->deductionMetaMap;
    }

    private function benefitName(int $id): string
    {
        if ($this->benefitNameMap !== null) {
            return $this->benefitNameMap[$id] ?? '';
        }

        $this->benefitNameMap = [];
        if (!Schema::hasTable('benefit')) {
            return '';
        }

        foreach (DB::table('benefit')->get(['id', 'name']) as $row) {
            $this->benefitNameMap[(int) $row->id] = (string) ($row->name ?? '');
        }

        return $this->benefitNameMap[$id] ?? '';
    }

    private function serviceChargeBenefitId(): ?int
    {
        if (!Schema::hasTable('benefit')) {
            return null;
        }

        $query = DB::table('benefit');

        if (Schema::hasColumn('benefit', 'code')) {
            $query->where(function ($q) {
                $q->where('code', 'SERVICE_CHARGE')
                    ->orWhere('name', 'Service Charge');
            });
        } else {
            $query->where('name', 'Service Charge');
        }

        $id = $query->value('id');

        return $id ? (int) $id : null;
    }

    private function travelAllowanceBenefitId(): ?int
    {
        if (!Schema::hasTable('benefit')) {
            return null;
        }

        $query = DB::table('benefit');

        if (Schema::hasColumn('benefit', 'code')) {
            $query->where(function ($q) {
                $q->where('code', 'TRAVEL_ALLOWANCE')
                    ->orWhere('code', 'PER_DIEM_ALLOWANCE')
                    ->orWhere('code', 'OB Allowance')
                    ->orWhere('name', 'Per diem allowance')
                    ->orWhere('name', 'Official Business Allowance')
                    ->orWhere('name', 'Travel Order / Field Work Allowance');
            });
        } else {
            $query->whereIn('name', [
                'Per diem allowance',
                'Official Business Allowance',
                'Travel Order / Field Work Allowance',
            ]);
        }

        $id = $query->value('id');

        return $id ? (int) $id : null;
    }

    private function holidayPayBenefitId(): ?int
    {
        if (!Schema::hasTable('benefit')) {
            return null;
        }

        $query = DB::table('benefit');

        if (Schema::hasColumn('benefit', 'code')) {
            $query->where(function ($q) {
                $q->whereIn('code', ['HOLIDAY_PAY', 'RH_WORKED', 'RH Worked'])
                    ->orWhereIn('name', ['Holiday Pay', 'Regular Holiday Worked']);
            });
        } else {
            $query->whereIn('name', ['Holiday Pay', 'Regular Holiday Worked']);
        }

        $id = $query->value('id');

        return $id ? (int) $id : null;
    }

    private function nightDifferentialBenefitId(): ?int
    {
        if (! Schema::hasTable('benefit')) {
            return null;
        }

        $id = DB::table('benefit')
            ->where(function ($query) {
                $query->where('code', 'NSD')
                    ->orWhere('name', 'Night Shift Differential');
            })
            ->value('id');

        return $id ? (int) $id : null;
    }

    private function deductionName(int $id): string
    {
        if ($this->deductionNameMap !== null) {
            return $this->deductionNameMap[$id] ?? '';
        }

        $this->deductionNameMap = [];
        if (!Schema::hasTable('deduction')) {
            return '';
        }

        foreach (DB::table('deduction')->get(['id', 'name']) as $row) {
            $this->deductionNameMap[(int) $row->id] = (string) ($row->name ?? '');
        }

        return $this->deductionNameMap[$id] ?? '';
    }

    private function breakdownTitle(int $payType, int $payId): string
    {
        if ($payType === 1) {
            return 'Basic Salary';
        }

        if ($payType === 99) {
            return '2nd quincena';
        }

        if (in_array($payType, [2, 3], true)) {
            return $this->benefitName($payId) ?: ('Benefit #' . $payId);
        }

        return $this->deductionName($payId) ?: ('Deduction #' . $payId);
    }

    private function columnKey(int $payType, int $payId, int $governmentLoanId = 0, int $leaveCreditMonetizationId = 0): string
    {
        if ($payType === 1) {
            return 'salary';
        }

        if ($governmentLoanId > 0) {
            return 'government_loan';
        }

        if ($leaveCreditMonetizationId > 0) {
            return 'leave_monetization_' . $leaveCreditMonetizationId;
        }

        return 'pt' . $payType . '_id' . $payId;
    }

    private function parseColumnKey(string $key): array
    {
        if ($key === 'salary') {
            return [1, 0];
        }

        if (preg_match('/^pt(\d+)_id(\d+)$/', $key, $m)) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [null, null];
    }

    private function columnLabelFromKey(string $key): string
    {
        if (str_starts_with($key, 'leave_monetization_')) {
            return 'Leave Monetization';
        }

        [$payType, $payId] = $this->parseColumnKey($key);
        if ($payType === 1) {
            return 'Salary';
        }
        if (in_array($payType, [2, 3], true)) {
            if ($payType === 3 && $this->holidayPayBenefitId() === (int) $payId) {
                return 'Holiday Pay';
            }

            return $this->benefitName((int) $payId) ?: 'Benefit';
        }
        return $this->deductionName((int) $payId) ?: 'Deduction';
    }

    private function employeeName(object $employee): string
    {
        $lname = trim((string) ($employee->lname ?? ''));
        $fname = trim((string) ($employee->fname ?? ''));
        $middle = trim((string) ($employee->mname ?? ''));
        $middleInitial = $middle !== '' ? ' ' . strtoupper(substr($middle, 0, 1)) . '.' : '';

        $name = trim($lname . ', ' . $fname . $middleInitial);
        $name = preg_replace('/^,\s*/', '', $name ?? '') ?: '';

        if ($name === '') {
            $name = trim((string) ($employee->ecode ?? 'Employee #' . ((int) ($employee->id ?? 0))));
        }

        return $name;
    }

    private function firstExistingColumn(string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
    }

    private function accountChargeDeductionService(): EmployeeAccountChargeDeductionService
    {
        return app(EmployeeAccountChargeDeductionService::class);
    }

    private function retentionDeductionService(): EmployeeRetentionDeductionService
    {
        return app(EmployeeRetentionDeductionService::class);
    }
}
