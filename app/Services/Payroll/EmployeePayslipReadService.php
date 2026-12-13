<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Support\Payroll\ExcessLoadPayrollScope;
use App\Support\Payroll\MonetizationPayrollDisplay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Read-only employee payslip projection shared by the web and mobile clients.
 *
 * Amount grouping and totals intentionally preserve the existing employee web
 * payslip behavior. This service is not a payroll calculator or writer.
 */
final class EmployeePayslipReadService
{
    public function periods(int $employeeId, int $month, int $year): array
    {
        $this->assertReleaseSchema();

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year);
        ExcessLoadPayrollScope::excludeFrom($query, 'pr');

        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            $query->selectRaw("pr.payprd as id, COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff') as coverage_type");
        } else {
            $query->selectRaw("pr.payprd as id, 'cutoff' as coverage_type");
        }

        return $query
            ->distinct()
            ->orderBy('pr.payprd')
            ->get()
            ->map(function (object $period): array {
                $coverageType = $this->normalizeCoverageType($period->coverage_type ?? null);
                $periodId = (int) $period->id;

                return [
                    'id' => $periodId,
                    'coverage_type' => $coverageType,
                    'value' => $periodId . '|' . $coverageType,
                    'title' => $this->periodTitle($periodId, $coverageType),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array<int, array{key: string, label: string}> */
    public function runs(int $employeeId, int $month, int $year, int $period, string $coverageType): array
    {
        return array_map(
            static fn (array $run): array => ['key' => $run['key'], 'label' => $run['label']],
            $this->releasedRuns($employeeId, $month, $year, $period, $coverageType),
        );
    }

    /**
     * Return the same payload currently consumed by the employee web payslip.
     *
     * @return array{found: bool, reason?: string, data?: array<string, mixed>}
     */
    public function detailForRun(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        string $coverageType,
        string $runHash,
    ): array {
        $selectedRun = collect($this->releasedRuns($employeeId, $month, $year, $period, $coverageType))
            ->first(fn (array $run): bool => hash_equals($run['key'], $runHash));

        if (! $selectedRun) {
            return ['found' => false, 'reason' => 'run'];
        }

        $this->assertDetailSchema();

        $employee = DB::table('employee as e')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->where('e.id', $employeeId)
            ->select([
                'e.id',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                'p.title as position_title',
                'b.name as branch_name',
                'd.name as department_name',
            ])
            ->first();

        if (! $employee) {
            return ['found' => false, 'reason' => 'employee'];
        }

        $releasedQuery = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1);
        ExcessLoadPayrollScope::excludeFrom($releasedQuery, 'pr');
        $this->applyPayrollRunScope($releasedQuery, $selectedRun, 'pr');

        if (! $releasedQuery->exists()) {
            return ['found' => false, 'reason' => 'release'];
        }

        $rowsQuery = DB::table('payrelease as pr')
            ->leftJoin('benefit as ben', 'ben.id', '=', 'pr.payid')
            ->leftJoin('deduction as ded', 'ded.id', '=', 'pr.payid')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1);
        ExcessLoadPayrollScope::excludeFrom($rowsQuery, 'pr');
        $this->applyUtilitiesPayslipScope($rowsQuery, $selectedRun, 'pr');

        $governmentLoanSelect = Schema::hasColumn('payrelease', 'government_loan_id')
            ? 'MAX(pr.government_loan_id) as government_loan_id'
            : 'NULL as government_loan_id';
        $hasMonetizationSource = Schema::hasColumn('payrelease', 'leave_credit_monetization_id')
            && Schema::hasTable('leave_credit_monetizations');
        $hasMonetizationAllocation = $hasMonetizationSource
            && Schema::hasColumn('payrelease', 'monetization_allocation_id')
            && Schema::hasTable('leave_monetization_payroll_allocations');
        if ($hasMonetizationSource) {
            $rowsQuery->leftJoin('leave_credit_monetizations as lcm', 'lcm.id', '=', 'pr.leave_credit_monetization_id');
        }
        if ($hasMonetizationAllocation) {
            $rowsQuery->leftJoin('leave_monetization_payroll_allocations as lmpa', 'lmpa.id', '=', 'pr.monetization_allocation_id');
        }

        $rows = $rowsQuery
            ->selectRaw("
                pr.paytype,
                pr.payid,
                SUM(pr.eeamt) as employee_amount,
                SUM(pr.eramt) as employer_amount,
                MAX(ben.name) as benefit_name,
                MAX(ded.name) as deduction_name,
                {$governmentLoanSelect},
                " . ($hasMonetizationSource ? 'MAX(lcm.bucket)' : 'NULL') . " as monetization_bucket,
                " . ($hasMonetizationAllocation ? 'MAX(lmpa.component)' : 'NULL') . " as monetization_component
            ")
            ->groupBy('pr.paytype', 'pr.payid')
            ->when($hasMonetizationSource, fn ($query) => $query->groupBy('lcm.bucket'))
            ->when($hasMonetizationAllocation, fn ($query) => $query->groupBy('lmpa.component'))
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get();

        // Preserve the existing employee web projection's grouping and math.
        $basicSalary = 0.0;
        $earnings = [];
        $deductions = [];

        foreach ($rows as $row) {
            $amount = (float) $row->employee_amount;

            if ((int) $row->paytype === 1) {
                $basicSalary += $amount;
                continue;
            }

            if (in_array((int) $row->paytype, [2, 3], true)) {
                $isMonetization = ! empty($row->monetization_bucket);
                $label = $isMonetization
                    ? MonetizationPayrollDisplay::bucketLabel($row->monetization_bucket)
                    : ($row->benefit_name ?: 'Benefit');
                $allocationLabel = $isMonetization
                    ? MonetizationPayrollDisplay::allocationLabel($row->monetization_component)
                    : null;
                if ($allocationLabel !== null) $label .= ' — ' . $allocationLabel;
                $earnings[] = [
                    'label' => $label,
                    'category' => $isMonetization
                        ? 'Leave monetization'
                        : ((int) $row->paytype === 2 ? 'Overtime / additional pay' : 'Benefit'),
                    'amount' => $amount,
                    'paytype' => (int) $row->paytype,
                    'payid' => (int) $row->payid,
                ];
                continue;
            }

            if (in_array((int) $row->paytype, [4, 5, 6, 7], true)) {
                $payType = (int) $row->paytype;
                $isGovernmentLoan = (int) ($row->government_loan_id ?? 0) > 0;
                $category = match (true) {
                    $isGovernmentLoan => 'Government loan',
                    $payType === 6 => 'Retention',
                    $payType === 7 => 'Withholding tax',
                    default => 'Payroll deduction',
                };

                $deductions[] = [
                    'label' => $isGovernmentLoan
                        ? 'Government Loan'
                        : ($payType === 7
                            ? ($row->deduction_name ?: 'Withholding Tax')
                            : ($row->deduction_name ?: 'Deduction')),
                    'category' => $category,
                    'amount' => $amount,
                    'employer_amount' => (float) $row->employer_amount,
                    'paytype' => $payType,
                    'payid' => (int) $row->payid,
                ];
            }
        }

        $totalEarnings = $basicSalary + collect($earnings)->sum('amount');
        $totalDeductions = collect($deductions)->sum('amount');
        $totalEmployerContributions = collect($deductions)->sum('employer_amount');
        $netPay = $totalEarnings - $totalDeductions;

        $earningLines = array_merge([[
            'label' => 'Basic Salary',
            'category' => 'Base pay',
            'amount' => round($basicSalary, 2),
            'paytype' => 1,
            'payid' => null,
        ]], $earnings);
        $utilityBreakdown = $this->buildUtilitiesAlignedBreakdown($earningLines, $deductions);
        [$coverageFrom, $coverageTo] = $this->resolvedPayslipCoverageDates(
            $month,
            $year,
            $period,
            $coverageType,
            $selectedRun,
        );

        $monthLabel = Carbon::createFromDate($year, $month, 1)->format('F');

        return [
            'found' => true,
            'data' => [
                'employee' => [
                    'id' => $employee->id,
                    'code' => $employee->ecode,
                    'name' => trim("{$employee->fname} {$employee->mname} {$employee->lname}"),
                    'position' => $employee->position_title,
                    'branch' => $employee->branch_name,
                    'department' => $employee->department_name,
                ],
                'period' => [
                    'month' => $month,
                    'month_label' => $monthLabel,
                    'year' => $year,
                    'period' => $period,
                    'title' => $this->periodTitle($period, $coverageType),
                    'coverage_type' => $coverageType,
                    'coverage_from' => $coverageFrom,
                    'coverage_to' => $coverageTo,
                    'run_label' => $selectedRun['label'],
                ],
                'summary' => [
                    'basic_salary' => round($basicSalary, 2),
                    'other_earnings' => round(collect($earnings)->sum('amount'), 2),
                    'gross_pay' => round($totalEarnings, 2),
                    'total_deductions' => round($totalDeductions, 2),
                    'employer_contributions' => round($totalEmployerContributions, 2),
                    'net_pay' => round($netPay, 2),
                ],
                'earnings' => $earningLines,
                'deductions' => $deductions,
                'utility_breakdown' => $utilityBreakdown,
            ],
        ];
    }

    /**
     * Resolve an opaque-to-client detail ID with ownership and release in the
     * same SQL predicate before any row data is fetched.
     *
     * @return array{found: bool, reason?: string, data?: array<string, mixed>}
     */
    public function detailForId(int $employeeId, string $id): array
    {
        $this->assertReleaseSchema();
        if (preg_match('/\A[a-f0-9]{64}\z/D', $id) !== 1) {
            return ['found' => false, 'reason' => 'not_found'];
        }

        $hasRunKey = Schema::hasColumn('payrelease', 'payroll_run_key');
        $hasCoverageType = Schema::hasColumn('payrelease', 'payroll_coverage_type');
        $hasCoverageFrom = Schema::hasColumn('payrelease', 'payroll_coverage_from');
        $hasCoverageTo = Schema::hasColumn('payrelease', 'payroll_coverage_to');
        $hasOnHold = Schema::hasColumn('payrelease', 'onhold');

        $selects = [
            'pr.lmnth as month',
            'pr.lyr as year',
            'pr.payprd as period',
            $hasRunKey ? 'pr.payroll_run_key as run_key' : DB::raw('NULL as run_key'),
            $hasCoverageType
                ? DB::raw("COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff') as coverage_type")
                : DB::raw("'cutoff' as coverage_type"),
            $hasCoverageFrom ? 'pr.payroll_coverage_from as coverage_from' : DB::raw('NULL as coverage_from'),
            $hasCoverageTo ? 'pr.payroll_coverage_to as coverage_to' : DB::raw('NULL as coverage_to'),
            $hasOnHold ? 'pr.onhold as onhold' : DB::raw('0 as onhold'),
        ];

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1);
        ExcessLoadPayrollScope::excludeFrom($query, 'pr');
        $rows = $query->select($selects)->distinct()->get();

        foreach ($rows as $row) {
            $month = (int) $row->month;
            $year = (int) $row->year;
            $period = (int) $row->period;
            $coverageType = $this->normalizeCoverageType($row->coverage_type ?? null);
            $runKey = $row->run_key !== null ? (string) $row->run_key : null;
            $coverageFrom = $this->normalizeDate($row->coverage_from ?? null);
            $coverageTo = $this->normalizeDate($row->coverage_to ?? null);
            $onHold = (int) ($row->onhold ?? 0);

            $historyId = $this->historyIdentifier(
                $employeeId,
                $month,
                $year,
                $period,
                $runKey,
                $coverageType,
                $coverageFrom,
                $coverageTo,
                $onHold,
            );
            if (! hash_equals($historyId, $id)) {
                continue;
            }

            $runHash = hash('sha256', json_encode([
                $runKey,
                $coverageType,
                $coverageFrom,
                $coverageTo,
                $onHold,
            ], JSON_THROW_ON_ERROR));

            return $this->detailForRun($employeeId, $month, $year, $period, $coverageType, $runHash);
        }

        return ['found' => false, 'reason' => 'not_found'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function history(int $employeeId, int $page, int $perPage): array
    {
        $this->assertReleaseSchema();

        $selects = [
            'pr.lmnth as month',
            'pr.lyr as year',
            'pr.payprd as period',
            Schema::hasColumn('payrelease', 'payroll_run_key')
                ? 'pr.payroll_run_key as run_key'
                : DB::raw('NULL as run_key'),
            Schema::hasColumn('payrelease', 'payroll_coverage_type')
                ? 'pr.payroll_coverage_type as coverage_type'
                : DB::raw("'cutoff' as coverage_type"),
            Schema::hasColumn('payrelease', 'payroll_coverage_from')
                ? 'pr.payroll_coverage_from as coverage_from'
                : DB::raw('NULL as coverage_from'),
            Schema::hasColumn('payrelease', 'payroll_coverage_to')
                ? 'pr.payroll_coverage_to as coverage_to'
                : DB::raw('NULL as coverage_to'),
            Schema::hasColumn('payrelease', 'onhold')
                ? 'pr.onhold as onhold'
                : DB::raw('0 as onhold'),
        ];
        $hasCoverageFrom = Schema::hasColumn('payrelease', 'payroll_coverage_from');
        $hasCoverageTo = Schema::hasColumn('payrelease', 'payroll_coverage_to');
        $hasRunKey = Schema::hasColumn('payrelease', 'payroll_run_key');
        $hasCoverageType = Schema::hasColumn('payrelease', 'payroll_coverage_type');

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->select($selects)
            ->distinct();
        ExcessLoadPayrollScope::excludeFrom($query, 'pr');

        $query
            ->orderByDesc('pr.lyr')
            ->orderByDesc('pr.lmnth')
            ->orderByDesc('pr.payprd');

        if ($hasCoverageFrom) {
            $query->orderByDesc('pr.payroll_coverage_from');
        }
        if ($hasCoverageTo) {
            $query->orderByDesc('pr.payroll_coverage_to');
        }
        if ($hasRunKey) {
            $query->orderByDesc('pr.payroll_run_key');
        }
        if ($hasCoverageType) {
            $query->orderByDesc('pr.payroll_coverage_type');
        }

        // Only metadata is read here. Deduplicate in PHP after normalizing
        // legacy NULL/empty coverage types, which MariaDB cannot group by as
        // the same COALESCE expression used in the projection.
        $items = $query->get()
            ->map(function (object $row) use ($employeeId): array {
                $coverageType = $this->normalizeCoverageType($row->coverage_type ?? null);
                $month = (int) $row->month;
                $year = (int) $row->year;
                $period = (int) $row->period;
                $runKey = isset($row->run_key) && $row->run_key !== null ? (string) $row->run_key : null;
                $coverageFrom = $this->normalizeDate($row->coverage_from ?? null);
                $coverageTo = $this->normalizeDate($row->coverage_to ?? null);
                $onHold = (int) ($row->onhold ?? 0);

                $label = $this->coverageLabel($coverageType);
                if ($coverageFrom !== null && $coverageTo !== null) {
                    $label .= ' - ' . Carbon::parse($coverageFrom)->format('M j, Y')
                        . ' to ' . Carbon::parse($coverageTo)->format('M j, Y');
                }
                $label .= $runKey !== null && $runKey !== ''
                    ? ' - Run ' . substr(hash('sha256', $runKey), 0, 6)
                    : ' - Legacy run';
                if ($onHold === 1) {
                    $label .= ' (On Hold)';
                }

                return [
                    'id' => $this->historyIdentifier(
                        $employeeId,
                        $month,
                        $year,
                        $period,
                        $runKey,
                        $coverageType,
                        $coverageFrom,
                        $coverageTo,
                        $onHold,
                    ),
                    'month' => $month,
                    'month_label' => Carbon::createFromDate($year, $month, 1)->format('F'),
                    'year' => $year,
                    'period' => $period,
                    'title' => $this->periodTitle($period, $coverageType),
                    'coverage_type' => $coverageType,
                    'coverage_from' => $coverageFrom,
                    'coverage_to' => $coverageTo,
                    'run_label' => $label,
                ];
            })
            ->unique('id')
            ->values();

        $total = $items->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $items = $items->forPage($page, $perPage)->values()->all();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function releasedRuns(int $employeeId, int $month, int $year, int $period, string $coverageType): array
    {
        $this->assertReleaseSchema();

        $hasRunKey = Schema::hasColumn('payrelease', 'payroll_run_key');
        $hasCoverageType = Schema::hasColumn('payrelease', 'payroll_coverage_type');
        $hasCoverageFrom = Schema::hasColumn('payrelease', 'payroll_coverage_from');
        $hasCoverageTo = Schema::hasColumn('payrelease', 'payroll_coverage_to');
        $hasOnHold = Schema::hasColumn('payrelease', 'onhold');

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1);
        ExcessLoadPayrollScope::excludeFrom($query, 'pr');

        if ($hasCoverageType) {
            if ($coverageType === 'cutoff') {
                $query->where(function ($scope): void {
                    $scope->whereNull('pr.payroll_coverage_type')
                        ->orWhere('pr.payroll_coverage_type', '')
                        ->orWhere('pr.payroll_coverage_type', 'cutoff');
                });
            } else {
                $query->where('pr.payroll_coverage_type', $coverageType);
            }
        }

        $columns = [
            $hasRunKey ? 'pr.payroll_run_key as run_key' : DB::raw('NULL as run_key'),
            $hasCoverageType
                ? DB::raw("COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff') as coverage_type")
                : DB::raw("'cutoff' as coverage_type"),
            $hasCoverageFrom ? 'pr.payroll_coverage_from as coverage_from' : DB::raw('NULL as coverage_from'),
            $hasCoverageTo ? 'pr.payroll_coverage_to as coverage_to' : DB::raw('NULL as coverage_to'),
            $hasOnHold ? 'pr.onhold as onhold' : DB::raw('0 as onhold'),
        ];

        return $query
            ->select($columns)
            ->distinct()
            ->get()
            ->map(function (object $row) use ($coverageType): array {
                $runKey = $row->run_key !== null ? (string) $row->run_key : null;
                $actualCoverageType = $this->normalizeCoverageType($row->coverage_type ?? $coverageType);
                $coverageFrom = $this->normalizeDate($row->coverage_from ?? null);
                $coverageTo = $this->normalizeDate($row->coverage_to ?? null);
                $onHold = (int) ($row->onhold ?? 0);
                $key = hash('sha256', json_encode([
                    $runKey,
                    $actualCoverageType,
                    $coverageFrom,
                    $coverageTo,
                    $onHold,
                ], JSON_THROW_ON_ERROR));

                $label = $this->coverageLabel($actualCoverageType);
                if ($coverageFrom !== null && $coverageTo !== null) {
                    $label .= ' - ' . Carbon::parse($coverageFrom)->format('M j, Y')
                        . ' to ' . Carbon::parse($coverageTo)->format('M j, Y');
                }
                $label .= $runKey !== null && $runKey !== ''
                    ? ' - Run ' . substr(hash('sha256', $runKey), 0, 6)
                    : ' - Legacy run';
                if ($onHold === 1) {
                    $label .= ' (On Hold)';
                }

                return [
                    'key' => $key,
                    'label' => $label,
                    'run_key' => $runKey,
                    'coverage_type' => $actualCoverageType,
                    'coverage_from' => $coverageFrom,
                    'coverage_to' => $coverageTo,
                    'onhold' => $onHold,
                ];
            })
            ->unique('key')
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $run */
    private function applyPayrollRunScope(Builder $query, array $run, string $alias): void
    {
        if (Schema::hasColumn('payrelease', 'payroll_run_key')) {
            $run['run_key'] === null
                ? $query->whereNull("{$alias}.payroll_run_key")
                : $query->where("{$alias}.payroll_run_key", $run['run_key']);
        }

        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            if ($run['coverage_type'] === 'cutoff') {
                $query->where(function ($scope) use ($alias): void {
                    $scope->whereNull("{$alias}.payroll_coverage_type")
                        ->orWhere("{$alias}.payroll_coverage_type", '')
                        ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                });
            } else {
                $query->where("{$alias}.payroll_coverage_type", $run['coverage_type']);
            }
        }

        foreach ([
            'payroll_coverage_from' => $run['coverage_from'],
            'payroll_coverage_to' => $run['coverage_to'],
        ] as $column => $value) {
            if (! Schema::hasColumn('payrelease', $column)) {
                continue;
            }

            $value === null
                ? $query->whereNull("{$alias}.{$column}")
                : $query->where("{$alias}.{$column}", $value);
        }

        if (Schema::hasColumn('payrelease', 'onhold')) {
            $query->where("{$alias}.onhold", (int) ($run['onhold'] ?? 0));
        }
    }

    /** Keep the aggregate scope identical to Utilities → Payslip on the web. */
    private function applyUtilitiesPayslipScope(Builder $query, array $run, string $alias): void
    {
        if (Schema::hasColumn('payrelease', 'onhold')) {
            $query->where("{$alias}.onhold", (int) ($run['onhold'] ?? 0));
        }

        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            if ($run['coverage_type'] === 'cutoff') {
                $query->where(function (Builder $scope) use ($alias): void {
                    $scope->whereNull("{$alias}.payroll_coverage_type")
                        ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                });
            } else {
                $query->where("{$alias}.payroll_coverage_type", $run['coverage_type']);
            }
        }

        if ($run['coverage_type'] !== 'cutoff') {
            foreach ([
                'payroll_coverage_from' => $run['coverage_from'],
                'payroll_coverage_to' => $run['coverage_to'],
            ] as $column => $value) {
                if (! Schema::hasColumn('payrelease', $column)) {
                    continue;
                }

                $value === null
                    ? $query->whereNull("{$alias}.{$column}")
                    : $query->where("{$alias}.{$column}", $value);
            }
        }
    }

    private function periodTitle(int $period, string $coverageType): string
    {
        if ($coverageType === 'weekly') {
            return match ($period) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Payroll Week ' . $period,
            };
        }

        if (Schema::hasTable('payperiordrec')) {
            $title = DB::table('payperiordrec')->where('id', $period)->value('title');
            if (is_string($title) && trim($title) !== '') {
                return $title;
            }
        }

        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => 'Payroll Period ' . $period,
        };
    }

    private function normalizeCoverageType(mixed $coverageType): string
    {
        return in_array($coverageType, ['cutoff', 'weekly', 'custom'], true)
            ? $coverageType
            : 'cutoff';
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Coverage',
            default => 'Regular Cut-Off',
        };
    }

    /** @param array<string, mixed> $run @return array{?string, ?string} */
    private function resolvedPayslipCoverageDates(
        int $month,
        int $year,
        int $period,
        string $coverageType,
        array $run,
    ): array {
        if ($coverageType !== 'cutoff') {
            return [$run['coverage_from'], $run['coverage_to']];
        }

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return match ($period) {
            1 => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month)],
            2 => [sprintf('%04d-%02d-16', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth)],
            default => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth)],
        };
    }

    private function normalizeDate(mixed $date): ?string
    {
        if ($date === null || trim((string) $date) === '') {
            return null;
        }

        return Carbon::parse($date)->toDateString();
    }

    /**
     * Match the employee web payslip's utility print categories. The mobile
     * presenter has its own strict allowlist and does not expose this internal
     * print projection.
     *
     * @param array<int, array<string, mixed>> $earnings
     * @param array<int, array<string, mixed>> $deductions
     * @return array{earnings: array<int, array<string, mixed>>, deductions: array<int, array<string, mixed>>}
     */
    private function buildUtilitiesAlignedBreakdown(array $earnings, array $deductions): array
    {
        $earningBuckets = [
            'Regular Days' => 0.0,
            'Overtime/Undertime' => 0.0,
            'Night Shift Differential' => 0.0,
            'Holidays' => 0.0,
            'Allowances' => 0.0,
            'Adjustments' => 0.0,
            'Service Charge' => 0.0,
        ];

        foreach ($earnings as $earning) {
            $label = strtolower((string) ($earning['label'] ?? ''));
            $bucket = match (true) {
                str_contains($label, 'basic salary') => 'Regular Days',
                str_contains($label, 'service charge') => 'Service Charge',
                str_contains($label, 'adjustment') => 'Adjustments',
                str_contains($label, 'holiday') || str_contains($label, 'snw') => 'Holidays',
                str_contains($label, 'night') => 'Night Shift Differential',
                str_contains($label, 'overtime') || str_contains($label, ' ot') => 'Overtime/Undertime',
                str_contains($label, 'meal') || str_contains($label, 'allowance') => 'Allowances',
                default => 'Allowances',
            };
            $earningBuckets[$bucket] = round($earningBuckets[$bucket] + (float) ($earning['amount'] ?? 0), 2);
        }

        $deductionBuckets = [
            'SSS, Philhealth, Pagibig Contributions' => ['amount' => 0.0, 'employer_amount' => 0.0],
            'Government Loans' => ['amount' => 0.0, 'employer_amount' => 0.0],
            'Cash Advance' => ['amount' => 0.0, 'employer_amount' => 0.0],
            'Retention' => ['amount' => 0.0, 'employer_amount' => 0.0],
            'Payables' => ['amount' => 0.0, 'employer_amount' => 0.0],
            'Other Charges' => ['amount' => 0.0, 'employer_amount' => 0.0],
        ];

        foreach ($deductions as $deduction) {
            $label = strtolower((string) ($deduction['label'] ?? ''));
            $bucket = match (true) {
                str_contains($label, 'loan') => 'Government Loans',
                str_contains($label, 'cash advance') => 'Cash Advance',
                str_contains($label, 'retention') => 'Retention',
                str_contains($label, 'payable') || str_contains($label, 'vale')
                    || str_contains($label, 'jewelry') || str_contains($label, 'charge') => 'Payables',
                str_contains($label, 'sss') || str_contains($label, 'philhealth')
                    || str_contains($label, 'pagibig') || str_contains($label, 'pag-ibig')
                    || str_contains($label, 'withholding') || str_contains($label, 'tax')
                    => 'SSS, Philhealth, Pagibig Contributions',
                default => 'Other Charges',
            };
            $deductionBuckets[$bucket]['amount'] = round(
                $deductionBuckets[$bucket]['amount'] + (float) ($deduction['amount'] ?? 0),
                2,
            );
            $deductionBuckets[$bucket]['employer_amount'] = round(
                $deductionBuckets[$bucket]['employer_amount'] + (float) ($deduction['employer_amount'] ?? 0),
                2,
            );
        }

        return [
            'earnings' => collect($earningBuckets)
                ->map(static fn (float $amount, string $label): array => [
                    'label' => $label,
                    'category' => 'Gross Pay',
                    'amount' => $amount,
                ])
                ->filter(static fn (array $line): bool => abs($line['amount']) >= 0.00001)
                ->values()
                ->all(),
            'deductions' => collect($deductionBuckets)
                ->map(static fn (array $amounts, string $label): array => [
                    'label' => $label,
                    'category' => 'Deductions',
                    'amount' => $amounts['amount'],
                    'employer_amount' => $amounts['employer_amount'],
                ])
                ->filter(static fn (array $line): bool => abs($line['amount']) >= 0.00001
                    || abs($line['employer_amount']) >= 0.00001)
                ->values()
                ->all(),
        ];
    }

    private function assertReleaseSchema(): void
    {
        if (! Schema::hasTable('payrelease')) {
            throw new HttpException(503, 'Payslip storage is unavailable.');
        }

        foreach (['emid', 'payrel', 'lmnth', 'lyr', 'payprd'] as $column) {
            if (! Schema::hasColumn('payrelease', $column)) {
                throw new HttpException(503, 'Payslip storage is unavailable.');
            }
        }
    }

    private function assertDetailSchema(): void
    {
        $this->assertReleaseSchema();

        if (! Schema::hasTable('benefit') || ! Schema::hasTable('deduction') || ! Schema::hasTable('employee')) {
            throw new HttpException(503, 'Payslip storage is unavailable.');
        }

        foreach (['paytype', 'payid', 'eeamt', 'eramt'] as $column) {
            if (! Schema::hasColumn('payrelease', $column)) {
                throw new HttpException(503, 'Payslip storage is unavailable.');
            }
        }
    }

    private function historyIdentifier(
        int $employeeId,
        int $month,
        int $year,
        int $period,
        ?string $runKey,
        string $coverageType,
        ?string $coverageFrom,
        ?string $coverageTo,
        int $onHold,
    ): string {
        return hash('sha256', json_encode([
            $employeeId,
            $year,
            $month,
            $period,
            $runKey,
            $coverageType,
            $coverageFrom,
            $coverageTo,
            $onHold,
        ], JSON_THROW_ON_ERROR));
    }
}
