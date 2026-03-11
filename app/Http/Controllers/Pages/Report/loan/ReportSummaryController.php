<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportSummaryController extends Controller
{
    public function index()
    {
        $branches = DB::table('combranch')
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
            $branchName = DB::table('combranch')->where('id', $filters['branch_id'])->value('name') ?? 'All Branch';
        }

        $departmentName = 'All Department';
        if (!empty($filters['department_id'])) {
            $departmentName = DB::table('comoffice')->where('id', $filters['department_id'])->value('name') ?? 'All Department';
        }

        $loanName = 'All Loan';
        if (!empty($filters['loan_id'])) {
            $loanName = DB::table('deduction')->where('id', $filters['loan_id'])->value('name') ?? 'All Loan';
        }

        $filename = 'loan_summary_' . now()->format('Ymd_His') . '.csv';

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
                    number_format((float) $row['loan_amount'], 2, '.', ''),
                    number_format((float) $row['amount_paid'], 2, '.', ''),
                    number_format((float) $row['balance'], 2, '.', ''),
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
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'loan_id'       => ['nullable', 'integer'],
        ]);

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'loan_id'       => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
        ];
    }

    private function buildRows(?int $branchId, ?int $departmentId, ?int $loanId): array
    {
        /**
         * First level = exact legacy-style loan record summary
         * This mirrors old PS:
         * emloan + employee + payrelease
         * grouped by emloan.id
         */
        $loanLevel = DB::table('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->join('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                    ->on('pr.lnid', '=', 'l.id');
            })
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('e.branch', $branchId);
            })
            ->when($departmentId, function ($query) use ($departmentId) {
                $query->where('e.dept', $departmentId);
            })
            ->when($loanId, function ($query) use ($loanId) {
                $query->where('l.deduction', $loanId);
            })
            ->groupBy(
                'l.id',
                'l.employee',
                'e.lname',
                'e.fname',
                'e.mname',
                'e.branch',
                'e.dept',
                'l.loanamt'
            )
            ->havingRaw('(COALESCE(l.loanamt,0) - COALESCE(SUM(pr.eeamt),0)) > 0')
            ->get([
                'l.id as loan_id',
                'l.employee as employee_id',
                'e.lname',
                'e.fname',
                'e.mname',
                'e.branch',
                'e.dept',
                'l.loanamt as loan_amount',
                DB::raw('COALESCE(SUM(pr.eeamt),0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt,0) - COALESCE(SUM(pr.eeamt),0)) as balance'),
            ]);

        /**
         * If a specific loan is selected, keep old-PS style rows
         * one row per loan record.
         *
         * If no loan is selected, aggregate remaining open loans
         * per employee so the UI "All Loan" still makes sense.
         */
        if (!empty($loanId)) {
            return $loanLevel
                ->sortBy([
                    ['lname', 'asc'],
                    ['fname', 'asc'],
                    ['mname', 'asc'],
                    ['loan_id', 'asc'],
                ])
                ->values()
                ->map(function ($row, $index) {
                    return [
                        'no' => $index + 1,
                        'employee_id' => (int) $row->employee_id,
                        'loan_id' => (int) $row->loan_id,
                        'employee_name' => $this->employeeName($row),
                        'loan_amount' => round((float) ($row->loan_amount ?? 0), 2),
                        'amount_paid' => round((float) ($row->amount_paid ?? 0), 2),
                        'balance' => round((float) ($row->balance ?? 0), 2),
                    ];
                })
                ->all();
        }

        $grouped = [];

        foreach ($loanLevel as $row) {
            $key = (string) $row->employee_id;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'employee_id' => (int) $row->employee_id,
                    'lname' => $row->lname ?? '',
                    'fname' => $row->fname ?? '',
                    'mname' => $row->mname ?? '',
                    'loan_amount' => 0,
                    'amount_paid' => 0,
                    'balance' => 0,
                ];
            }

            $grouped[$key]['loan_amount'] += (float) ($row->loan_amount ?? 0);
            $grouped[$key]['amount_paid'] += (float) ($row->amount_paid ?? 0);
            $grouped[$key]['balance'] += (float) ($row->balance ?? 0);
        }

        $rows = array_values($grouped);

        usort($rows, function ($a, $b) {
            return [$a['lname'], $a['fname'], $a['mname']]
                <=> [$b['lname'], $b['fname'], $b['mname']];
        });

        return array_map(function ($row, $index) {
            return [
                'no' => $index + 1,
                'employee_id' => $row['employee_id'],
                'employee_name' => $this->employeeName((object) $row),
                'loan_amount' => round((float) $row['loan_amount'], 2),
                'amount_paid' => round((float) $row['amount_paid'], 2),
                'balance' => round((float) $row['balance'], 2),
            ];
        }, $rows, array_keys($rows));
    }

    private function employeeName(object $row): string
    {
        $lname = trim((string) ($row->lname ?? ''));
        $fname = trim((string) ($row->fname ?? ''));
        $mname = trim((string) ($row->mname ?? ''));

        return trim($lname . ', ' . $fname . ($mname !== '' ? ' ' . $mname : ''), ' ,');
    }
}