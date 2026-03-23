<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ComBranch;
use App\Models\System\LogHistory;

class PayrollController extends Controller
{
    
    public function __construct()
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

    public function index()
    {
        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DB::table('comoffice')
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->logHistory('View Payroll Report Page', 'View');

        return view('pages.report.payroll', compact('branches', 'departments'));
    }

    public function periods(Request $request)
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
            ->map(function ($row) {
                return [
                    'id'    => (int) $row->id,
                    'title' => $row->title ?? '',
                ];
            })
            ->values();

        $this->logHistory(
            "Load Payroll Periods: Month={$month}, Year={$year}",
            'View'
        );

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function list(Request $request)
    {
        $payload = $this->buildPayload($request);

        $this->logHistory(
            'Load Payroll List: ' . json_encode([
                'branch_id'     => $request->branch_id,
                'department_id' => $request->department_id,
                'month'         => $request->month,
                'year'          => $request->year,
                'period_id'     => $request->period_id,
                'on_hold'       => $request->on_hold,
            ]),
            'View'
        );

        return response()->json([
            'success' => true,
            'data'    => $payload,
        ]);
    }

    public function download(Request $request)
    {
        $payload = $this->buildPayload($request);

        $month    = (int) ($request->month ?? date('n'));
        $year     = (int) ($request->year ?? date('Y'));
        $periodId = (int) ($request->period_id ?? 0);

        $periodTitle = DB::table('payperiordrec')
            ->where('id', $periodId)
            ->value('title') ?? 'Payroll';

        $filename = sprintf('payroll_%d_%02d_%d.csv', $year, $month, $periodId);

        $this->logHistory(
            "Download Payroll Report: Month={$month}, Year={$year}, Period={$periodId}, Title={$periodTitle}",
            'Download'
        );

        return response()->streamDownload(function () use ($payload, $periodTitle, $month, $year) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Payroll Report']);
            fputcsv($out, ['Month', $this->monthName($month)]);
            fputcsv($out, ['Year', $year]);
            fputcsv($out, ['Period', $periodTitle]);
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
                    number_format((float) $expense['amount'], 2, '.', '')
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildPayload(Request $request): array
{
    $validated = $request->validate([
        'branch_id'     => ['nullable', 'integer'],
        'department_id' => ['nullable', 'integer'],
        'month'         => ['required', 'integer', 'between:1,12'],
        'year'          => ['required', 'integer', 'between:2000,2100'],
        'period_id'     => ['required', 'integer'],
        'on_hold'       => ['nullable', 'integer', 'in:0,1'],
    ]);

    $branchId     = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
    $departmentId = !empty($validated['department_id']) ? (int) $validated['department_id'] : null;
    $month        = (int) $validated['month'];
    $year         = (int) $validated['year'];
    $periodId     = (int) $validated['period_id'];
    $onHold       = (int) ($validated['on_hold'] ?? 0);

    $baseRows = DB::table('payrelease as pr')
        ->join('employee as e', 'e.id', '=', 'pr.emid')
        ->where('pr.lmnth', $month)
        ->where('pr.lyr', $year)
        ->where('pr.payprd', $periodId)
        ->where('e.emrem', 1)
        ->when($onHold === 0, fn ($q) => $q->where('pr.onhold', 0))
        ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
        ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
        ->groupBy(
            'pr.emid',
            'e.ecode',
            'e.bankacc',
            'e.lname',
            'e.fname',
            'e.mname',
            'pr.paytype',
            'pr.payid'
        )
        ->orderBy('e.lname')
        ->orderBy('e.fname')
        ->orderBy('e.mname')
        ->get([
            'pr.emid',
            'pr.paytype',
            'pr.payid',
            'e.ecode',
            'e.bankacc',
            'e.lname',
            'e.fname',
            'e.mname',
            DB::raw('SUM(COALESCE(pr.eeamt,0)) as amount'),
        ]);

    $columns = $this->buildColumns($month, $year, $periodId, $branchId, $departmentId, $onHold);

    if ($baseRows->isEmpty()) {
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

    $employeeMap = [];
    $totals = $this->emptyTotals($columns);

    foreach ($baseRows as $row) {
        $employeeId = (int) $row->emid;
        $payType    = (int) $row->paytype;
        $payId      = (int) $row->payid;
        $amount     = round((float) $row->amount, 2);

        if (!isset($employeeMap[$employeeId])) {
            $employeeMap[$employeeId] = [
                'employee_id'     => $employeeId,
                'employee_code'   => $row->ecode ?? '',
                'acct_no'         => $row->bankacc ?? '',
                'employee_name'   => $this->formatEmployeeName(
                    $row->lname ?? '',
                    $row->fname ?? '',
                    $row->mname ?? ''
                ),
                'cells'           => [],
                'salary_total'    => 0.0,
                'benefit_total'   => 0.0,
                'deduction_total' => 0.0,
            ];
        }

        $key = $payType === 1 ? 'salary' : 'p' . $payType . '_' . $payId;

        $employeeMap[$employeeId]['cells'][$key] =
            ($employeeMap[$employeeId]['cells'][$key] ?? 0) + $amount;

        if (isset($totals[$key])) {
            $totals[$key] += $amount;
        }

        if ($payType === 1) {
            $employeeMap[$employeeId]['salary_total'] += $amount;
        } elseif (in_array($payType, [2, 3], true)) {
            $employeeMap[$employeeId]['benefit_total'] += $amount;
        } elseif (in_array($payType, [4, 5, 6, 7], true)) {
            $employeeMap[$employeeId]['deduction_total'] += $amount;
        }
    }

    $rows = [];
    $index = 1;

    foreach ($employeeMap as $item) {
        $totalDeduction = round((float) $item['deduction_total'], 2);
        $total = round(
            ((float) $item['salary_total'] + (float) $item['benefit_total']) - (float) $item['deduction_total'],
            2
        );

        $totals['total_deduction'] += $totalDeduction;
        $totals['total'] += $total;

        $rows[] = [
            'no'              => $index++,
            'employee_id'     => $item['employee_id'],
            'employee_code'   => $item['employee_code'],
            'acct_no'         => $item['acct_no'],
            'employee_name'   => $item['employee_name'],
            'cells'           => array_map(fn ($v) => round((float) $v, 2), $item['cells']),
            'total_deduction' => $totalDeduction,
            'total'           => $total,
        ];
    }

    foreach ($totals as $key => $value) {
        $totals[$key] = round((float) $value, 2);
    }

    $expenseSalary = round((float) ($totals['salary'] ?? 0), 2);

    $expenseBenefits = collect($columns)
        ->filter(fn ($col) => ($col['kind'] ?? null) === 'benefit')
        ->sum(fn ($col) => (float) ($totals[$col['key']] ?? 0));

    $expenseBenefits = round((float) $expenseBenefits, 2);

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

    private function buildColumns(int $month, int $year, int $periodId, ?int $branchId, ?int $departmentId, int $onHold): array
    {
        $rawColumns = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('e.emrem', 1)
            ->when($onHold === 0, fn ($q) => $q->where('pr.onhold', 0))
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->groupBy('pr.paytype', 'pr.payid')
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get([
                'pr.paytype',
                'pr.payid',
            ]);

        $benefitNames = DB::table('benefit')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $deductionNames = DB::table('deduction')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $columns = [];
        $seen = [];

        foreach ($rawColumns as $col) {
            $payType = (int) $col->paytype;
            $payId   = (int) $col->payid;

            if ($payType === 1) {
                if (!isset($seen['salary'])) {
                    $columns[] = [
                        'key'     => 'salary',
                        'name'    => 'Salary',
                        'kind'    => 'salary',
                        'paytype' => 1,
                        'payid'   => 0,
                    ];
                    $seen['salary'] = true;
                }
                continue;
            }

            if (in_array($payType, [2, 3], true)) {
                $key = 'p' . $payType . '_' . $payId;

                if (!isset($seen[$key])) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $benefitNames[$payId] ?? ('Benefit #' . $payId),
                        'kind'    => 'benefit',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                    $seen[$key] = true;
                }

                continue;
            }

            if (in_array($payType, [4, 5, 6, 7], true)) {
                $key = 'p' . $payType . '_' . $payId;

                if (!isset($seen[$key])) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $deductionNames[$payId] ?? ('Deduction #' . $payId),
                        'kind'    => 'deduction',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                    $seen[$key] = true;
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

    private function emptyTotals(array $columns): array
    {
        $totals = [];

        foreach ($columns as $col) {
            $totals[$col['key']] = 0;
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

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
            // Do not break payroll page if logging fails
        }
    }
}