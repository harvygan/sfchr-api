<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportSummaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:report loan summary')->only([
            'index',
            'list',
        ]);

        $this->middleware('permission:report download loan summary')->only([
            'download',
        ]);
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name', 'asc')
            ->get();

        $departments = DB::table('comoffice')
            ->select('id', 'name')
            ->orderBy('name', 'asc')
            ->get();

        $loans = DB::table('deduction as d')
            ->join('emloan as l', 'l.deduction', '=', 'd.id')
            ->select('d.id', 'd.name')
            ->groupBy('d.id', 'd.name')
            ->orderBy('d.name', 'asc')
            ->get();

        $this->logHistory('View Loan Summary Page', 'View');

        return view('pages.report.loan.summary', compact('branches', 'departments', 'loans'));
    }

    public function list(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $rows = $this->buildRows(
            $filters['branch_id'],
            $filters['department_id'],
            $filters['loan_id']
        );

        $this->logHistory('Load Loan Summary Report', 'View');

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function download(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $rows = $this->buildRows(
            $filters['branch_id'],
            $filters['department_id'],
            $filters['loan_id']
        );

        $branchName = 'All Branch';
        if (!empty($filters['branch_id'])) {
            $branchName = DB::table('combranch')
                ->where('id', $filters['branch_id'])
                ->value('name') ?? 'All Branch';
        }

        $departmentName = 'All Department';
        if (!empty($filters['department_id'])) {
            $departmentName = DB::table('comoffice')
                ->where('id', $filters['department_id'])
                ->value('name') ?? 'All Department';
        }

        $loanName = 'All Loan';
        if (!empty($filters['loan_id'])) {
            $loanName = DB::table('deduction')
                ->where('id', $filters['loan_id'])
                ->value('name') ?? 'All Loan';
        }

        $filename = 'loan_summary_' . now()->format('Ymd_His') . '.csv';

        $this->logHistory('Download Loan Summary Report', 'Download');

        return response()->streamDownload(function () use ($rows, $branchName, $departmentName, $loanName) {

            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Loan Summary Report']);
            fputcsv($out, ['Branch', $branchName]);
            fputcsv($out, ['Department', $departmentName]);
            fputcsv($out, ['Loan', $loanName]);
            fputcsv($out, []);

            fputcsv($out, [
                'No.',
                'Name',
                'Loan Amount',
                'Amount Paid',
                'Balance',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['employee_name'],
                    $this->formatAmount($row['loan_amount']),
                    $this->formatAmount($row['amount_paid']),
                    $this->formatAmount($row['balance']),
                ]);
            }

            fclose($out);

        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'loan_id'       => ['nullable', 'integer', 'exists:deduction,id'],
        ]);

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'loan_id'       => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
        ];
    }

    private function buildRows(?int $branchId, ?int $departmentId, ?int $loanId): array
    {
        /*
         * EXACT OLD PS LOGIC
         *
         * emloan
         * join employee
         * join payrelease
         * group by emloan.id
         * balance = loanamt - SUM(eeamt)
         * show only balance > 0
         */

        $query = DB::table('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->join('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                     ->on('pr.lnid', '=', 'l.id');
            })
            ->when(!empty($branchId), function ($q) use ($branchId) {
                $q->where('e.branch', $branchId);
            })
            ->when(!empty($departmentId), function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->when(!empty($loanId), function ($q) use ($loanId) {
                $q->where('l.deduction', $loanId);
            })
            ->groupBy(
                'l.id',
                'l.employee',
                'l.loanamt',
                'e.lname',
                'e.fname',
                'e.mname'
            )
            ->havingRaw('(COALESCE(l.loanamt,0) - COALESCE(SUM(pr.eeamt),0)) > 0')
            ->orderBy('e.lname','asc')
            ->orderBy('e.fname','asc')
            ->get([
                'l.id as loan_id',
                'l.employee as employee_id',
                'e.lname',
                'e.fname',
                'e.mname',
                'l.loanamt as loan_amount',
                DB::raw('COALESCE(SUM(pr.eeamt),0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt,0) - COALESCE(SUM(pr.eeamt),0)) as balance'),
            ]);

        return $query->values()->map(function ($row, $index) {

            return [
                'no'            => $index + 1,
                'loan_id'       => (int) $row->loan_id,
                'employee_id'   => (int) $row->employee_id,
                'employee_name' => $this->employeeName($row),
                'loan_amount'   => (float) ($row->loan_amount ?? 0),
                'amount_paid'   => (float) ($row->amount_paid ?? 0),
                'balance'       => (float) ($row->balance ?? 0),
            ];

        })->all();
    }

    private function employeeName(object $row): string
    {
        $lname = trim((string) ($row->lname ?? ''));
        $fname = trim((string) ($row->fname ?? ''));
        $mname = trim((string) ($row->mname ?? ''));

        return trim($lname . ', ' . $fname . ($mname !== '' ? ' ' . $mname : ''), ' ,');
    }

    private function formatAmount($value): string
    {
        $number = (float) ($value ?? 0);

        if ($number == 0.0) {
            return '0';
        }

        return number_format($number, 3, '.', '');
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
        }
    }
}