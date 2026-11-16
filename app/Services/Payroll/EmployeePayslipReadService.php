<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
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
        $this->applyPayrollRunScope($rowsQuery, $selectedRun, 'pr');

        $governmentLoanSelect = Schema::hasColumn('payrelease', 'government_loan_id')
            ? 'MAX(pr.government_loan_id) as government_loan_id'
            : 'NULL as government_loan_id';

        $rows = $rowsQuery
            ->selectRaw("
                pr.paytype,
                pr.payid,
                SUM(pr.eeamt) as employee_amount,
                SUM(pr.eramt) as employer_amount,
                MAX(ben.name) as benefit_name,
                MAX(ded.name) as deduction_name,
                {$governmentLoanSelect}
            ")
            ->groupBy('pr.paytype', 'pr.payid')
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
                $earnings[] = [
                    'label' => $row->benefit_name ?: 'Benefit',
                    'category' => (int) $row->paytype === 2 ? 'Overtime / additional pay' : 'Benefit',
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
                    'label' => $isGovernmentLoan ? 'Government Loan' : ($row->deduction_name ?: 'Deduction'),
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
                    'coverage_from' => $selectedRun['coverage_from'],
                    'coverage_to' => $selectedRun['coverage_to'],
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
            ],
        ];
    }

    /**
     * Resolve an opaque-to-client detail ID with ownership and release in the
     * same SQL predicate before any row data is fetched.
     *
     * @return array{found: bool, reason?: string, data?: array<string, mixed>}
     */
    public function detailForId(int $employeeId, int $id): array
    {
        $this->assertReleaseSchema();
        if (! Schema::hasColumn('payrelease', 'id')) {
            throw new HttpException(503, 'Payslip storage is unavailable.');
        }

        $hasRunKey = Schema::hasColumn('payrelease', 'payroll_run_key');
        $hasCoverageType = Schema::hasColumn('payrelease', 'payroll_coverage_type');
        $hasCoverageFrom = Schema::hasColumn('payrelease', 'payroll_coverage_from');
        $hasCoverageTo = Schema::hasColumn('payrelease', 'payroll_coverage_to');

        $selects = ['pr.lmnth', 'pr.lyr', 'pr.payprd'];
        if ($hasRunKey) {
            $selects[] = 'pr.payroll_run_key as run_key';
        }
        if ($hasCoverageType) {
            $selects[] = 'pr.payroll_coverage_type as coverage_type';
        }
        if ($hasCoverageFrom) {
            $selects[] = 'pr.payroll_coverage_from as coverage_from';
        }
        if ($hasCoverageTo) {
            $selects[] = 'pr.payroll_coverage_to as coverage_to';
        }

        $row = DB::table('payrelease as pr')
            ->where('pr.id', $id)
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->select($selects)
            ->first();

        if (! $row) {
            return ['found' => false, 'reason' => 'not_found'];
        }

        $month = (int) $row->lmnth;
        $year = (int) $row->lyr;
        $period = (int) $row->payprd;
        $coverageType = $this->normalizeCoverageType($row->coverage_type ?? null);
        $runKey = isset($row->run_key) && $row->run_key !== null ? (string) $row->run_key : null;
        $coverageFrom = $this->normalizeDate($row->coverage_from ?? null);
        $coverageTo = $this->normalizeDate($row->coverage_to ?? null);

        $selectedRun = collect($this->releasedRuns($employeeId, $month, $year, $period, $coverageType))
            ->first(static fn (array $run): bool =>
                $run['run_key'] === $runKey
                && $run['coverage_type'] === $coverageType
                && $run['coverage_from'] === $coverageFrom
                && $run['coverage_to'] === $coverageTo
            );

        if (! $selectedRun) {
            return ['found' => false, 'reason' => 'not_found'];
        }

        return $this->detailForRun(
            $employeeId,
            $month,
            $year,
            $period,
            $coverageType,
            $selectedRun['key'],
        );
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function history(int $employeeId, int $page, int $perPage): array
    {
        $this->assertReleaseSchema();

        if (! Schema::hasColumn('payrelease', 'id')) {
            throw new HttpException(503, 'Payslip storage is unavailable.');
        }

        $selects = [
            'MIN(pr.id) as id',
            'pr.lmnth as month',
            'pr.lyr as year',
            'pr.payprd as period',
        ];
        $groups = ['pr.lmnth', 'pr.lyr', 'pr.payprd'];

        if (Schema::hasColumn('payrelease', 'payroll_run_key')) {
            $selects[] = 'pr.payroll_run_key as run_key';
            $groups[] = 'pr.payroll_run_key';
        }

        $hasCoverageType = Schema::hasColumn('payrelease', 'payroll_coverage_type');
        if ($hasCoverageType) {
            $selects[] = "COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff') as coverage_type";
        } else {
            $selects[] = "'cutoff' as coverage_type";
        }

        if (Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $selects[] = 'pr.payroll_coverage_from as coverage_from';
            $groups[] = 'pr.payroll_coverage_from';
        } else {
            $selects[] = 'NULL as coverage_from';
        }

        if (Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $selects[] = 'pr.payroll_coverage_to as coverage_to';
            $groups[] = 'pr.payroll_coverage_to';
        } else {
            $selects[] = 'NULL as coverage_to';
        }

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->selectRaw(implode(', ', $selects))
            ->groupBy($groups);

        if ($hasCoverageType) {
            $query->groupByRaw("COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff')");
        }

        /** @var LengthAwarePaginator $paginator */
        $paginator = $query
            ->orderByDesc('pr.lyr')
            ->orderByDesc('pr.lmnth')
            ->orderByDesc('pr.payprd')
            ->orderByRaw('MIN(pr.id) DESC')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()
            ->map(function (object $row): array {
                $coverageType = $this->normalizeCoverageType($row->coverage_type ?? null);
                $month = (int) $row->month;
                $year = (int) $row->year;
                $period = (int) $row->period;
                $runKey = isset($row->run_key) && $row->run_key !== null ? (string) $row->run_key : null;
                $coverageFrom = $this->normalizeDate($row->coverage_from ?? null);
                $coverageTo = $this->normalizeDate($row->coverage_to ?? null);

                $label = $this->coverageLabel($coverageType);
                if ($coverageFrom !== null && $coverageTo !== null) {
                    $label .= ' - ' . Carbon::parse($coverageFrom)->format('M j, Y')
                        . ' to ' . Carbon::parse($coverageTo)->format('M j, Y');
                }
                $label .= $runKey !== null && $runKey !== ''
                    ? ' - Run ' . substr(hash('sha256', $runKey), 0, 6)
                    : ' - Legacy run';

                return [
                    'id' => (int) $row->id,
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
            ->values()
            ->all();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => max(1, $paginator->lastPage()),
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

        $query = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1);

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
                $key = hash('sha256', json_encode([
                    $runKey,
                    $actualCoverageType,
                    $coverageFrom,
                    $coverageTo,
                ], JSON_THROW_ON_ERROR));

                $label = $this->coverageLabel($actualCoverageType);
                if ($coverageFrom !== null && $coverageTo !== null) {
                    $label .= ' - ' . Carbon::parse($coverageFrom)->format('M j, Y')
                        . ' to ' . Carbon::parse($coverageTo)->format('M j, Y');
                }
                $label .= $runKey !== null && $runKey !== ''
                    ? ' - Run ' . substr(hash('sha256', $runKey), 0, 6)
                    : ' - Legacy run';

                return [
                    'key' => $key,
                    'label' => $label,
                    'run_key' => $runKey,
                    'coverage_type' => $actualCoverageType,
                    'coverage_from' => $coverageFrom,
                    'coverage_to' => $coverageTo,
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

    private function normalizeDate(mixed $date): ?string
    {
        if ($date === null || trim((string) $date) === '') {
            return null;
        }

        return Carbon::parse($date)->toDateString();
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
}
