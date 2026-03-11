<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonthlyPeriodController extends Controller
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

        return view('pages.report.loan.MonthlyPeriod', compact('branches', 'departments'));
    }

    public function loans()
    {
        $rows = DB::table('deduction as d')
            ->join('emloan as l', 'l.deduction', '=', 'd.id')
            ->select('d.id', 'd.name')
            ->groupBy('d.id', 'd.name')
            ->orderBy('d.name', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'id' => (int) $row->id,
                    'name' => $row->name ?? '',
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $rows = $this->buildRows(
            $filters['branch_id'],
            $filters['department_id'],
            $filters['loan_id'],
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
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
            $filters['loan_id'],
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
        );

        $branchName = 'All Branch';
        if (!empty($filters['branch_id'])) {
            $branchName = DB::table('combranch')->where('id', $filters['branch_id'])->value('name') ?? 'All Branch';
        }

        $departmentName = 'All Department';
        if (!empty($filters['department_id'])) {
            $departmentName = DB::table('comoffice')->where('id', $filters['department_id'])->value('name') ?? 'All Department';
        }

        $loanName = 'All';
        if (!empty($filters['loan_id'])) {
            $loanName = DB::table('deduction')->where('id', $filters['loan_id'])->value('name') ?? 'All';
        }

        $filename = 'loan_monthly_period_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $filters, $branchName, $departmentName, $loanName) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Loan Monthly Period Report']);
            fputcsv($out, ['Branch', $branchName]);
            fputcsv($out, ['Department', $departmentName]);
            fputcsv($out, ['Loan', $loanName]);
            fputcsv($out, ['Month', $this->monthName((int) $filters['month'])]);
            fputcsv($out, ['Year', $filters['year']]);
            fputcsv($out, ['Cutoff', $this->cutoffLabel($filters['cutoff'])]);
            fputcsv($out, []);

            fputcsv($out, [
                'No.',
                'Name',
                'Account #',
                'Beginning Month',
                'Remaining Month',
                'Amount',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['employee_name'],
                    $row['account_no'],
                    $row['begin_month'],
                    $row['remaining_month'],
                    number_format((float) $row['amount'], 2, '.', ''),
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
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
            'cutoff'        => ['required', 'in:15,30,both'],
        ]);

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'loan_id'       => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
            'month'         => (int) $validated['month'],
            'year'          => (int) $validated['year'],
            'cutoff'        => (string) $validated['cutoff'],
        ];
    }

    private function buildRows(
        ?int $branchId,
        ?int $departmentId,
        ?int $loanId,
        int $month,
        int $year,
        string $cutoff
    ): array {
        $periodFilterSql = match ($cutoff) {
            '15' => '= 1',
            '30' => '= 2',
            'both' => 'IN (1,2)',
            default => '= 1',
        };

        $selectedAmountSub = DB::table('payrelease as pr')
            ->selectRaw('pr.lnid, SUM(COALESCE(pr.eeamt,0)) as selected_amount')
            ->where('pr.paytype', 5)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year);

        if ($cutoff === '15') {
            $selectedAmountSub->where('pr.payprd', 1);
        } elseif ($cutoff === '30') {
            $selectedAmountSub->where('pr.payprd', 2);
        } else {
            $selectedAmountSub->whereIn('pr.payprd', [1, 2]);
        }

        $selectedAmountSub->groupBy('pr.lnid');

        $rows = DB::table('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->leftJoin('deduction as d', 'd.id', '=', 'l.deduction')
            ->leftJoinSub($selectedAmountSub, 'sel', function ($join) {
                $join->on('sel.lnid', '=', 'l.id');
            })
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('e.branch', $branchId);
            })
            ->when($departmentId, function ($query) use ($departmentId) {
                $query->where('e.office', $departmentId);
            })
            ->when($loanId, function ($query) use ($loanId) {
                $query->where('l.deduction', $loanId);
            })
            ->where(function ($query) {
                $query->whereNotNull('sel.selected_amount')
                      ->orWhere(function ($sub) {
                          $sub->whereNotNull('l.loanamt')
                              ->where('l.loanamt', '<>', 0);
                      });
            })
            ->orderBy('e.lname', 'asc')
            ->orderBy('e.fname', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'l.id as loan_id',
                'e.id as employee_id',
                'e.fname',
                'e.mname',
                'e.lname',
                'l.accntno as account_no',
                'l.smnth as begin_month',
                'l.emnth as remaining_month',
                DB::raw('COALESCE(sel.selected_amount, 0) as amount'),
            ]);

        return $rows->values()->map(function ($row, $index) {
            return [
                'no' => $index + 1,
                'loan_id' => (int) $row->loan_id,
                'employee_id' => (int) $row->employee_id,
                'employee_name' => $this->employeeName($row),
                'account_no' => $row->account_no ?? '',
                'begin_month' => $row->begin_month ?? '',
                'remaining_month' => $row->remaining_month ?? '',
                'amount' => round((float) ($row->amount ?? 0), 2),
            ];
        })->all();
    }

    private function employeeName(object $row): string
    {
        $lname = trim((string) ($row->lname ?? ''));
        $fname = trim((string) ($row->fname ?? ''));
        $mname = trim((string) ($row->mname ?? ''));

        $full = trim($lname . ', ' . $fname . ($mname !== '' ? ' ' . $mname : ''));
        return trim($full, ' ,');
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

    private function cutoffLabel(string $cutoff): string
    {
        return match ($cutoff) {
            '15' => '15th of the month',
            '30' => '30th of the month',
            'both' => '15th & 30th of the month',
            default => '',
        };
    }
}