<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    private const MODULE_KEY = 'payroll_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:report payroll view')->only([
            'index',
            'periods',
            'list',
        ]);

        $this->middleware('permission:report download payroll view')->only([
            'download',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DB::table('comoffice')
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed payroll report page for payroll summary review and CSV export.'
        );

        return view('pages.report.payroll', compact('branches', 'departments'));
    }

    public function periods(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
        ]);

        $month = (int) $validated['month'];
        $year  = (int) $validated['year'];

        $rows = DB::table('payrelease as pr')
            ->join('payperiordrec as pp', 'pp.id', '=', 'pr.payprd')
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->groupBy('pr.payprd', 'pp.title')
            ->orderBy('pr.payprd', 'asc')
            ->get([
                'pr.payprd as id',
                'pp.title',
            ])
            ->map(static function ($row) {
                return [
                    'id'    => (int) $row->id,
                    'title' => $row->title ?? '',
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $payload = $this->buildPayload($request);

        return response()->json([
            'success' => true,
            'data'    => $payload,
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($request);

        $month    = $filters['month'];
        $year     = $filters['year'];
        $periodId = $filters['period_id'];

        $periodTitle = DB::table('payperiordrec')
            ->where('id', $periodId)
            ->value('title') ?? 'Payroll';

        $filename = sprintf('payroll_%d_%02d_%d.csv', $year, $month, $periodId);

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payroll report CSV: month=' . $this->monthName($month)
            . ' ' . $year
            . ', period=id=' . $periodId . ', title=' . $periodTitle
            . ', branch=' . $this->formatBranchReference($filters['branch_id'])
            . ', department=' . $this->formatDepartmentReference($filters['department_id'])
            . ', on_hold=' . $this->formatOnHoldLabel($filters['on_hold'])
            . ', coverage=' . $this->coverageLabel($filters['payroll_coverage_type'])
            . (($filters['payroll_coverage_type'] !== 'cutoff') ? ', from=' . ($filters['base_date_from'] ?? 'N/A') . ', to=' . ($filters['base_date_to'] ?? 'N/A') : '')
            . '.'
        );

        return response()->streamDownload(function () use ($payload, $periodTitle, $month, $year, $filters) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Payroll Report']);
            fputcsv($out, ['Month', $this->monthName($month)]);
            fputcsv($out, ['Year', $year]);
            fputcsv($out, ['Period', $periodTitle]);
            fputcsv($out, ['Coverage Type', $this->coverageLabel($filters['payroll_coverage_type'])]);
            if ($filters['payroll_coverage_type'] !== 'cutoff') {
                fputcsv($out, ['Coverage From', $filters['base_date_from'] ?? '']);
                fputcsv($out, ['Coverage To', $filters['base_date_to'] ?? '']);
            }
            fputcsv($out, []);

            $header = ['No.', 'ID', 'Acct #', 'Name'];
            foreach ($payload['columns'] as $col) {
                $header[] = $col['name'];
            }
            fputcsv($out, $header);

            foreach ($payload['rows'] as $row) {
                $line = [
                    $row['no'],
                    $row['employee_code'],
                    $row['acct_no'],
                    $row['employee_name'],
                ];

                foreach ($payload['columns'] as $col) {
                    if ($col['key'] === 'total_deduction') {
                        $line[] = number_format((float) ($row['total_deduction'] ?? 0), 2, '.', '');
                    } elseif ($col['key'] === 'total') {
                        $line[] = number_format((float) ($row['total'] ?? 0), 2, '.', '');
                    } else {
                        $line[] = number_format((float) ($row['cells'][$col['key']] ?? 0), 2, '.', '');
                    }
                }

                fputcsv($out, $line);
            }

            $totalLine = ['', '', '', 'Total'];
            foreach ($payload['columns'] as $col) {
                $totalLine[] = number_format((float) ($payload['totals'][$col['key']] ?? 0), 2, '.', '');
            }
            fputcsv($out, $totalLine);

            fputcsv($out, []);
            foreach ($payload['expenses'] as $expense) {
                fputcsv($out, [
                    $expense['label'],
                    number_format((float) $expense['amount'], 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildPayload(Request $request): array
    {
        $filters = $this->validatedFilters($request);

        $employees = $this->employeeBatch($filters);
        $columns   = $this->buildColumns(
            $filters
        );

        if ($employees->isEmpty()) {
            return [
                'columns'  => $columns,
                'rows'     => [],
                'totals'   => $this->emptyTotals($columns),
                'expenses' => [
                    ['label' => 'EXPENSE - SALARIES & WAGES', 'amount' => 0],
                    ['label' => 'EXPENSE - STAFF BENEFIT (OTHERS)', 'amount' => 0],
                ],
            ];
        }

        $amountMap = $this->amountMap($filters, $employees->pluck('employee_id')->all());
        $rows      = [];
        $totals    = $this->emptyTotals($columns);
        $index     = 1;

        foreach ($employees as $employee) {
            $employeeId     = (int) $employee['employee_id'];
            $employeeCells  = [];
            $salaryTotal    = 0.0;
            $benefitTotal   = 0.0;
            $deductionTotal = 0.0;

            foreach ($columns as $column) {
                $key = $column['key'];

                if (in_array($key, ['total_deduction', 'total'], true)) {
                    continue;
                }

                $amount = 0.0;

                if ($key === 'salary') {
                    $amount = (float) ($amountMap[$employeeId][1][0] ?? 0);
                    $salaryTotal += $amount;
                } else {
                    $payType = (int) ($column['paytype'] ?? 0);
                    $payId   = (int) ($column['payid'] ?? 0);
                    $amount  = (float) ($amountMap[$employeeId][$payType][$payId] ?? 0);

                    if (in_array($payType, [2, 3], true)) {
                        $benefitTotal += $amount;
                    } elseif (in_array($payType, [4, 5, 6, 7], true)) {
                        $deductionTotal += $amount;
                    }
                }

                $amount = round($amount, 2);
                $employeeCells[$key] = $amount;
                $totals[$key] += $amount;
            }

            $totalDeduction = round($deductionTotal, 2);
            $total          = round(($salaryTotal + $benefitTotal) - $deductionTotal, 2);

            $totals['total_deduction'] += $totalDeduction;
            $totals['total'] += $total;

            $rows[] = [
                'no'              => $index++,
                'employee_id'     => $employeeId,
                'employee_code'   => $employee['employee_code'],
                'acct_no'         => $employee['acct_no'],
                'employee_name'   => $employee['employee_name'],
                'cells'           => $employeeCells,
                'total_deduction' => $totalDeduction,
                'total'           => $total,
            ];
        }

        foreach ($totals as $key => $value) {
            $totals[$key] = round((float) $value, 2);
        }

        $expenseSalary = round((float) ($totals['salary'] ?? 0), 2);
        $expenseBenefits = round((float) collect($columns)
            ->filter(static fn (array $column) => ($column['kind'] ?? null) === 'benefit')
            ->sum(static fn (array $column) => (float) ($totals[$column['key']] ?? 0)), 2);

        return [
            'columns'  => $columns,
            'rows'     => $rows,
            'totals'   => $totals,
            'expenses' => [
                ['label' => 'EXPENSE - SALARIES & WAGES', 'amount' => $expenseSalary],
                ['label' => 'EXPENSE - STAFF BENEFIT (OTHERS)', 'amount' => $expenseBenefits],
            ],
        ];
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
            'period_id'     => ['required', 'integer'],
            'on_hold'       => ['nullable', 'integer', 'in:0,1'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'base_date_from' => ['nullable', 'date'],
            'base_date_to' => ['nullable', 'date', 'after_or_equal:base_date_from'],
        ]);

        $coverageType = $validated['payroll_coverage_type'] ?? 'cutoff';

        if (in_array($coverageType, ['weekly', 'custom'], true)) {
            $request->validate([
                'base_date_from' => ['required', 'date'],
                'base_date_to' => ['required', 'date', 'after_or_equal:base_date_from'],
            ]);
        }

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'month'         => (int) $validated['month'],
            'year'          => (int) $validated['year'],
            'period_id'     => (int) $validated['period_id'],
            'on_hold'       => (int) ($validated['on_hold'] ?? 0),
            'payroll_coverage_type' => $coverageType,
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
        ];
    }

    private function employeeBatch(array $filters): Collection
    {
        return DB::table('employee as e')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('es.ohs', $filters['on_hold'])
            ->when($filters['branch_id'], static function ($query, $branchId) {
                $query->where('e.branch', $branchId);
            })
            ->when($filters['department_id'], static function ($query, $departmentId) {
                $query->where('e.dept', $departmentId);
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'e.id as employee_id',
                'e.ecode as employee_code',
                'e.bankacc as acct_no',
                'e.lname',
                'e.fname',
                'e.mname',
            ])
            ->map(function ($row) {
                return [
                    'employee_id'   => (int) $row->employee_id,
                    'employee_code' => $row->employee_code ?? '',
                    'acct_no'       => $row->acct_no ?? '',
                    'employee_name' => $this->formatEmployeeName(
                        $row->lname ?? '',
                        $row->fname ?? '',
                        $row->mname ?? ''
                    ),
                ];
            })
            ->values();
    }

    private function amountMap(array $filters, array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $rowsQuery = DB::table('payrelease as pr')
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold']);

        $this->applyCoverageScope($rowsQuery, $filters, 'pr');

        $rows = $rowsQuery
            ->groupBy('pr.emid', 'pr.paytype', 'pr.payid')
            ->get([
                'pr.emid',
                'pr.paytype',
                'pr.payid',
                DB::raw('SUM(COALESCE(pr.eeamt,0)) as amount'),
            ]);

        $map = [];

        foreach ($rows as $row) {
            $employeeId = (int) $row->emid;
            $payType    = (int) $row->paytype;
            $payId      = $payType === 1 ? 0 : (int) $row->payid;
            $amount     = round((float) $row->amount, 2);

            if (!isset($map[$employeeId])) {
                $map[$employeeId] = [];
            }

            if (!isset($map[$employeeId][$payType])) {
                $map[$employeeId][$payType] = [];
            }

            $map[$employeeId][$payType][$payId] = ($map[$employeeId][$payType][$payId] ?? 0) + $amount;
        }

        return $map;
    }

    private function buildColumns(array $filters): array
    {
        $payTypesQuery = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold'])
            ->when($filters['branch_id'], static function ($query, $value) {
                $query->where('e.branch', $value);
            })
            ->when($filters['department_id'], static function ($query, $value) {
                $query->where('e.dept', $value);
            });

        $this->applyCoverageScope($payTypesQuery, $filters, 'pr');

        $payTypes = $payTypesQuery
            ->groupBy('pr.paytype')
            ->orderBy('pr.paytype')
            ->pluck('pr.paytype')
            ->map(static fn ($value) => (int) $value)
            ->values();

        $benefitNames = DB::table('benefit')
            ->pluck('name', 'id')
            ->mapWithKeys(static fn ($name, $id) => [(int) $id => $name])
            ->all();

        $deductionNames = DB::table('deduction')
            ->pluck('name', 'id')
            ->mapWithKeys(static fn ($name, $id) => [(int) $id => $name])
            ->all();

        $columns = [];

        foreach ($payTypes as $payType) {
            if ($payType === 1) {
                $columns[] = [
                    'key'     => 'salary',
                    'name'    => 'Salary',
                    'kind'    => 'salary',
                    'paytype' => 1,
                    'payid'   => 0,
                ];
                continue;
            }

            $payIdsQuery = DB::table('payrelease as pr')
                ->join('employee as e', 'e.id', '=', 'pr.emid')
                ->where('pr.lmnth', $filters['month'])
                ->where('pr.lyr', $filters['year'])
                ->where('pr.payprd', $filters['period_id'])
                ->where('pr.paytype', $payType)
                ->when($filters['branch_id'], static function ($query, $value) {
                    $query->where('e.branch', $value);
                })
                ->when($filters['department_id'], static function ($query, $value) {
                    $query->where('e.dept', $value);
                });

            $this->applyCoverageScope($payIdsQuery, $filters, 'pr');

            $payIds = $payIdsQuery
                ->groupBy('pr.payid')
                ->orderBy('pr.payid')
                ->pluck('pr.payid')
                ->map(static fn ($value) => (int) $value)
                ->values();

            foreach ($payIds as $payId) {
                $key = 'p' . $payType . '_' . $payId;

                if (in_array($payType, [2, 3], true)) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $benefitNames[$payId] ?? ('Benefit #' . $payId),
                        'kind'    => 'benefit',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                    continue;
                }

                if (in_array($payType, [4, 5, 6, 7], true)) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $deductionNames[$payId] ?? ('Deduction #' . $payId),
                        'kind'    => 'deduction',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                }
            }
        }

        $columns[] = [
            'key'     => 'total_deduction',
            'name'    => 'Total Deduction',
            'kind'    => 'computed',
            'paytype' => 0,
            'payid'   => 0,
        ];

        $columns[] = [
            'key'     => 'total',
            'name'    => 'Total',
            'kind'    => 'computed',
            'paytype' => 0,
            'payid'   => 0,
        ];

        return $columns;
    }

    private function applyCoverageScope($query, array $filters, string $alias = 'payrelease'): void
    {
        if (!Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        $coverageType = $filters['payroll_coverage_type'] ?? 'cutoff';

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($alias) {
                $scope->whereNull("{$alias}.payroll_coverage_type")
                    ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
            });

            return;
        }

        $query->where("{$alias}.payroll_coverage_type", $coverageType);

        if (!empty($filters['base_date_from']) && Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $query->where("{$alias}.payroll_coverage_from", $filters['base_date_from']);
        }

        if (!empty($filters['base_date_to']) && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where("{$alias}.payroll_coverage_to", $filters['base_date_to']);
        }
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cutoff',
        };
    }

    private function emptyTotals(array $columns): array
    {
        $totals = [];

        foreach ($columns as $column) {
            $totals[$column['key']] = 0;
        }

        return $totals;
    }

    private function formatEmployeeName(string $lname, string $fname, string $mname): string
    {
        $lname = strtoupper(trim($lname));
        $fname = ucfirst(strtolower(trim($fname)));
        $mname = trim($mname);
        $middleInitial = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($lname . ', ' . $fname . $middleInitial);
    }

    private function monthName(int $month): string
    {
        return match ($month) {
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
            default => '',
        };
    }

    private function formatBranchReference(?int $branchId): string
    {
        if (! $branchId) {
            return 'All branches';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        return 'id=' . $branchId . ', name=' . ($branch?->name ?? 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if (! $departmentId) {
            return 'All departments';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        return 'id=' . $departmentId . ', name=' . ($department?->name ?? 'Unknown');
    }

    private function formatOnHoldLabel(int $onHold): string
    {
        return $onHold === 1 ? 'Yes' : 'No';
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Do not break payroll page if logging fails.
        }
    }
}
