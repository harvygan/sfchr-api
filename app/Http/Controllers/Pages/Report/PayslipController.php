<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class PayslipController extends Controller
{
    private const MODULE_KEY = 'payslip_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:report payslip view')->only([
            'index',
            'periods',
            'list',
            'print',
            'printAll',
        ]);

        $this->middleware('permission:report download payslip view')->only([
            'download',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        $this->writeActivityLog(
            activity: 'Viewed payslip report page for filtering, printing, and downloading employee payslips.'
        );

        return view('pages.report.payslip', compact('branches', 'departments'));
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
            ->map(function ($row) {
                return [
                    'id' => (int) $row->id,
                    'title' => $row->title ?? '',
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request): JsonResponse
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

        $employeeIds = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('s.ohs', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->pluck('e.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($employeeIds)) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('pr.onhold', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->groupBy(
                'pr.emid',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname'
            )
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'pr.emid as id',
                'e.bankacc as acct_no',
                'e.lname',
                'e.fname',
                'e.mname',
                DB::raw('SUM(CASE WHEN pr.paytype = 1 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as salary'),
                DB::raw('SUM(CASE WHEN pr.paytype = 2 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as overtime'),
                DB::raw('SUM(CASE WHEN pr.paytype = 3 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as benefits'),
                DB::raw('SUM(CASE WHEN pr.paytype IN (4,5,6,7) THEN COALESCE(pr.eeamt,0) ELSE 0 END) as deduction'),
            ]);

        $data = $rows->map(function ($row) {
            $salary    = round((float) ($row->salary ?? 0), 2);
            $overtime  = round((float) ($row->overtime ?? 0), 2);
            $benefits  = round((float) ($row->benefits ?? 0), 2);
            $deduction = round((float) ($row->deduction ?? 0), 2);
            $total     = round(($salary + $overtime + $benefits) - $deduction, 2);

            return [
                'id'            => (int) $row->id,
                'acct_no'       => $row->acct_no ?? '',
                'employee_name' => $this->formatEmployeeName($row->lname ?? '', $row->fname ?? '', $row->mname ?? ''),
                'salary'        => $salary,
                'overtime'      => $overtime,
                'benefits'      => $benefits,
                'deduction'     => $deduction,
                'total'         => $total,
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function download(Request $request)
    {
        $response = $this->list($request)->getData(true);
        $data = $response['data'] ?? [];

        $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        $departmentId = $request->filled('department_id') ? (int) $request->department_id : null;
        $month = (int) ($request->month ?? date('n'));
        $year = (int) ($request->year ?? date('Y'));
        $periodId = (int) ($request->period_id ?? 0);
        $onHold = (int) ($request->on_hold ?? 0);
        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payslip report CSV: '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle)
            . ', rows=' . count($data) . '.'
        );

        $filename = sprintf('payslip_%d_%02d_%d.csv', $year, $month, $periodId);

        return response()->streamDownload(function () use ($data, $month, $year, $periodTitle) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Payslip Report']);
            fputcsv($file, ['Month', $this->monthName($month)]);
            fputcsv($file, ['Year', $year]);
            fputcsv($file, ['Period', $periodTitle]);
            fputcsv($file, []);

            fputcsv($file, ['Acct #', 'Employee', 'Salary', 'Overtime', 'Benefits', 'Deduction', 'Total']);

            foreach ($data as $row) {
                fputcsv($file, [
                    $row['acct_no'] ?? '',
                    $row['employee_name'] ?? 'N/A',
                    number_format((float) ($row['salary'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['overtime'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['benefits'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['deduction'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['total'] ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function print(int $employeeId, Request $request): View
    {
        $payload = $this->buildPrintPayload($employeeId, $request);

        abort_if(!$payload, 404);

        $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        $departmentId = $request->filled('department_id') ? (int) $request->department_id : null;
        $month = (int) ($request->month ?? date('n'));
        $year = (int) ($request->year ?? date('Y'));
        $periodId = (int) ($request->period_id ?? 0);
        $onHold = (int) ($request->on_hold ?? 0);
        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed payslip: employee=' . $this->formatEmployeeReference(
                $employeeId,
                (string) ($payload['slip']['employee_name'] ?? 'Unknown')
            ) . ', '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle)
            . '.',
            employeeId: $employeeId
        );

        return view('pages.report.payslip_print', $payload);
    }

    public function printAll(Request $request): View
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

        $employeeIds = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->join('payrelease as pr', 'pr.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('s.ohs', $onHold)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('pr.onhold', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->groupBy('e.id')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->pluck('e.id');

        $slips = [];
        foreach ($employeeIds as $employeeId) {
            $payload = $this->buildPrintPayload((int) $employeeId, $request);
            if ($payload) {
                $slips[] = $payload['slip'];
            }
        }

        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed payslips in batch: '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle)
            . ', generated_slips=' . count($slips) . '.'
        );

        return view('pages.report.payslip_print', [
            'slips' => $slips,
            'title' => 'Payslip - All',
        ]);
    }

    private function buildPrintPayload(int $employeeId, Request $request): ?array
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

        $employee = DB::table('employee as e')
            ->where('e.id', $employeeId)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->first([
                'e.id',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',
            ]);

        if (!$employee) {
            return null;
        }

        $releaseRows = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('pr.onhold', $onHold)
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get([
                'pr.paytype',
                'pr.payid',
                'pr.eeamt',
            ]);

        if ($releaseRows->isEmpty()) {
            return null;
        }

        $benefitNames = DB::table('benefit')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $deductionNames = DB::table('deduction')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $earnings = [];
        $deductions = [];
        $earningsTotal = 0.0;
        $deductionsTotal = 0.0;

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId   = (int) $row->payid;
            $amount  = round((float) ($row->eeamt ?? 0), 2);

            if (abs($amount) < 0.00001) {
                continue;
            }

            if ($payType === 1) {
                $this->pushLine($earnings, 'Basic Salary', $amount);
                $earningsTotal += $amount;
                continue;
            }

            if ($payType === 2) {
                $label = $benefitNames[$payId] ?? 'Overtime-WD';
                $this->pushLine($earnings, $label, $amount);
                $earningsTotal += $amount;
                continue;
            }

            if ($payType === 3) {
                $label = $benefitNames[$payId] ?? ('Benefit #' . $payId);
                $this->pushLine($earnings, $label, $amount);
                $earningsTotal += $amount;
                continue;
            }

            if (in_array($payType, [4,5,6,7], true)) {
                $label = $deductionNames[$payId] ?? ('Deduction #' . $payId);
                $this->pushLine($deductions, $label, $amount);
                $deductionsTotal += $amount;
            }
        }

        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';
        $periodDisplay = $this->legacyPeriodTitle($periodTitle, $month, $year);

        $slip = [
            'employee_id' => (int) $employee->id,
            'acct_no' => $employee->bankacc ?? '',
            'employee_name' => $this->formatEmployeeNameCenter($employee->fname ?? '', $employee->mname ?? '', $employee->lname ?? ''),
            'position_name' => '',
            'period_display' => $periodDisplay,
            'earnings' => $earnings,
            'earnings_total' => round($earningsTotal, 2),
            'deductions' => $deductions,
            'deductions_total' => round($deductionsTotal, 2),
            'net_amount' => round($earningsTotal - $deductionsTotal, 2),
        ];

        return [
            'title' => 'Payslip',
            'slips' => [$slip],
            'slip' => $slip,
        ];
    }

    private function pushLine(array &$bucket, string $label, float $amount): void
    {
        foreach ($bucket as &$line) {
            if ($line['label'] === $label) {
                $line['amount'] = round($line['amount'] + $amount, 2);
                return;
            }
        }

        $bucket[] = [
            'label' => $label,
            'amount' => round($amount, 2),
        ];
    }

    private function legacyPeriodTitle(string $periodTitle, int $month, int $year): string
    {
        $monthName = strtoupper($this->monthName($month));
        $normalized = strtolower(trim($periodTitle));

        if (str_contains($normalized, '1st') || str_contains($normalized, 'first')) {
            return "Pay Slip - 1st Quincena {$monthName} {$year}";
        }

        if (str_contains($normalized, '2nd') || str_contains($normalized, 'second') || str_contains($normalized, '15th')) {
            return "Pay Slip - 2nd Quincena {$monthName} {$year}";
        }

        return "Pay Slip - {$periodTitle} {$monthName} {$year}";
    }

    private function formatEmployeeName(string $lname, string $fname, string $mname): string
    {
        $lname = trim($lname);
        $fname = trim($fname);
        $mname = trim($mname);
        $mi = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($lname . ', ' . $fname . $mi, ' ,');
    }

    private function formatEmployeeNameCenter(string $fname, string $mname, string $lname): string
    {
        $fname = trim($fname);
        $mname = trim($mname);
        $lname = trim($lname);
        $mi = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($fname . $mi . ' ' . $lname);
    }

    private function buildReportFilterSummary(
        ?int $branchId,
        ?int $departmentId,
        int $month,
        int $year,
        int $periodId,
        int $onHold,
        ?string $periodTitle = null
    ): string {
        return 'month=' . $this->monthName($month)
            . ', year=' . $year
            . ', period=id=' . $periodId . ', title=' . ($periodTitle !== null && trim($periodTitle) !== '' ? trim($periodTitle) : 'Unknown')
            . ', ' . $this->formatBranchReference($branchId)
            . ', ' . $this->formatDepartmentReference($departmentId)
            . ', on_hold=' . ($onHold === 1 ? 'Yes' : 'No');
    }

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'branch=All';
        }

        $branchName = ComBranch::query()
            ->where('id', $branchId)
            ->value('name');

        return 'branch=id=' . $branchId . ', name=' . (filled($branchName) ? trim((string) $branchName) : 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'department=All';
        }

        $departmentName = DepartmentModel::query()
            ->where('id', $departmentId)
            ->value('name');

        return 'department=id=' . $departmentId . ', name=' . (filled($departmentName) ? trim((string) $departmentName) : 'Unknown');
    }

    private function formatEmployeeReference(int $employeeId, string $employeeName): string
    {
        return 'id=' . $employeeId . ', name=' . (trim($employeeName) !== '' ? trim($employeeName) : 'Unknown');
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep audit logging non-blocking for existing report behavior.
        }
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
}
