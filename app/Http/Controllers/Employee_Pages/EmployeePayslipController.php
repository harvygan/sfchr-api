<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EmployeePayslipController extends Controller
{
    private const MODULE_KEY = 'employee_payslip';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
    }

    public function index(): View
    {
        $employeeId = $this->resolveEmployeeId();
        $employee = $this->resolveEmployeeRecord($employeeId);

        $years = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('payrel', 1)
            ->select('lyr')
            ->distinct()
            ->orderByDesc('lyr')
            ->pluck('lyr');

        $defaultYear = (int) ($years->first() ?? now()->year);
        $defaultMonth = str_pad((string) now()->month, 2, '0', STR_PAD_LEFT);

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee payslip page: employee=%s.',
                $this->formatEmployeeReference($employee)
            ),
            $employeeId
        );

        return view('pages.employee_page.employee_pay_slip.index', [
            'years' => $years,
            'defaultYear' => $defaultYear,
            'defaultMonth' => $defaultMonth,
        ]);
    }

    public function periods(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
        ]);

        $periodQuery = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->where('pr.lmnth', (int) $validated['month'])
            ->where('pr.lyr', (int) $validated['year']);

        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            $periodQuery->selectRaw("pr.payprd as id, COALESCE(NULLIF(pr.payroll_coverage_type, ''), 'cutoff') as coverage_type");
        } else {
            $periodQuery->selectRaw("pr.payprd as id, 'cutoff' as coverage_type");
        }

        $periods = $periodQuery
            ->distinct()
            ->orderBy('pr.payprd')
            ->get()
            ->map(function ($period): array {
                $coverageType = $this->normalizeCoverageType($period->coverage_type ?? null);
                $periodId = (int) $period->id;

                return [
                    'id' => $periodId,
                    'coverage_type' => $coverageType,
                    'value' => $periodId . '|' . $coverageType,
                    'title' => $this->periodTitle($periodId, $coverageType),
                ];
            })
            ->values();

        return response()->json([
            'periods' => $periods,
        ]);
    }

    public function runs(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
            'period' => ['required', 'integer'],
            'coverage_type' => ['required', 'string', 'in:cutoff,weekly,custom'],
        ]);

        $runs = $this->releasedRuns(
            $employeeId,
            (int) $validated['month'],
            (int) $validated['year'],
            (int) $validated['period'],
            $validated['coverage_type']
        );

        return response()->json([
            'runs' => array_map(static fn (array $run): array => [
                'key' => $run['key'],
                'label' => $run['label'],
            ], $runs),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
            'period' => ['required', 'integer'],
            'coverage_type' => ['required', 'string', 'in:cutoff,weekly,custom'],
            'run' => ['required', 'string', 'size:64'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $period = (int) $validated['period'];
        $coverageType = $validated['coverage_type'];
        $selectedRun = collect($this->releasedRuns($employeeId, $month, $year, $period, $coverageType))
            ->first(fn (array $run): bool => hash_equals($run['key'], $validated['run']));

        if (! $selectedRun) {
            return response()->json([
                'message' => 'The selected released payroll run is no longer available. Refresh the period choices and try again.',
            ], 404);
        }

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
            return response()->json([
                'message' => 'Employee record not found.',
            ], 404);
        }

        $releasedQuery = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1);
        $this->applyPayrollRunScope($releasedQuery, $selectedRun, 'pr');
        $released = $releasedQuery->exists();

        if (! $released) {
            return response()->json([
                'message' => 'Payslip is not available for the selected period.',
            ], 404);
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

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee payslip details: employee=%s, month=%s, year=%s, period_id=%d, period_title=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($monthLabel),
                $this->formatAuditValue($year),
                $period,
                $this->formatAuditValue($this->periodTitle($period, $coverageType))
            ),
            $employeeId
        );

        return response()->json([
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
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function releasedRuns(int $employeeId, int $month, int $year, int $period, string $coverageType): array
    {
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
            ->map(function ($row) use ($coverageType): array {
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
    private function applyPayrollRunScope($query, array $run, string $alias): void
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

    private function resolveEmployeeId(): int
    {
        $user = Auth::user();

        if (! $user) {
            throw new AccessDeniedHttpException('Unauthenticated.');
        }

        if (! empty($user->employee_id)) {
            return (int) $user->employee_id;
        }

        if (method_exists($user, 'employee')) {
            $employee = $user->employee;

            if (! $employee && method_exists($user->employee(), 'first')) {
                $employee = $user->employee()->first();
            }

            if ($employee && ! empty($employee->id)) {
                return (int) $employee->id;
            }
        }

        throw new AccessDeniedHttpException('No employee account is linked to this user.');
    }

    private function resolveEmployeeRecord(int $employeeId): ?object
    {
        return DB::table('employee')
            ->where('id', $employeeId)
            ->select([
                'id',
                'ecode',
                'fname',
                'mname',
                'lname',
            ])
            ->first();
    }

    private function formatEmployeeReference(?object $employee): string
    {
        if (! $employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        $name = trim(
            trim((string) ($employee->fname ?? '')) . ' ' .
            trim((string) ($employee->mname ?? '')) . ' ' .
            trim((string) ($employee->lname ?? ''))
        );

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) ($employee->id ?? 0),
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($name !== '' ? $name : null)
        );
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep logging non-blocking for payslip access
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
