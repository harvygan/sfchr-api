<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmLoanModel;
use App\Models\LegacyPayReleaseModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IndividualController extends Controller
{
    public function index()
    {
        return view('pages.report.loan.individual');
    }

    public function history(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
        ]);

        $employeeId = (int) $request->employee_id;

        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->leftJoin('deduction as d', 'd.id', '=', 'l.deduction')
            ->leftJoin('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                     ->on('pr.lnid', '=', 'l.id');
            })
            ->where('l.employee', $employeeId)
            ->groupBy(
                'l.id',
                'l.ldate',
                'd.name',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.loanamt'
            )
            ->orderBy('l.ldate', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'l.id as loan_id',
                'l.ldate as date',
                'd.name as loan_name',
                'l.nomnth as no_of_month',
                'l.smnth as start',
                'l.emnth as pay_end',
                'l.loanamt as loan_amount',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt, 0) - COALESCE(SUM(pr.eeamt), 0)) as balance'),
            ])
            ->values()
            ->map(function ($row, $index) {
                return [
                    'no'          => $index + 1,
                    'loan_id'     => (int) $row->loan_id,
                    'date'        => $row->date,
                    'loan_name'   => $row->loan_name ?? '',
                    'no_of_month' => (int) ($row->no_of_month ?? 0),
                    'start'       => $row->start ?? '',
                    'pay_end'     => $row->pay_end ?? '',
                    'loan_amount' => round((float) ($row->loan_amount ?? 0), 2),
                    'amount_paid' => round((float) ($row->amount_paid ?? 0), 2),
                    'balance'     => round((float) ($row->balance ?? 0), 2),
                ];
            });

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function paymentHistory(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_id'     => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $employeeId = (int) $request->employee_id;
        $loanId = (int) $request->loan_id;

        $employee = EmployeeModel::query()
            ->select('id', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);

        $loan = EmLoanModel::query()
            ->with('deductionDetail:id,name')
            ->where('id', $loanId)
            ->where('employee', $employeeId)
            ->firstOrFail();

        $paymentRows = LegacyPayReleaseModel::query()
            ->where('emid', $employeeId)
            ->where('lnid', $loanId)
            ->groupBy('lyr', 'lmnth')
            ->orderBy('lyr', 'asc')
            ->orderBy('lmnth', 'asc')
            ->get([
                'lyr',
                'lmnth',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ]);

        $yearMap = [];

        foreach ($paymentRows as $row) {
            $year  = (int) $row->lyr;
            $month = (int) $row->lmnth;
            $amt   = round((float) ($row->amount ?? 0), 2);

            if (!isset($yearMap[$year])) {
                $yearMap[$year] = [
                    'year'  => $year,
                    'jan'   => 0,
                    'feb'   => 0,
                    'mar'   => 0,
                    'apr'   => 0,
                    'may'   => 0,
                    'jun'   => 0,
                    'jul'   => 0,
                    'aug'   => 0,
                    'sep'   => 0,
                    'oct'   => 0,
                    'nov'   => 0,
                    'dec'   => 0,
                    'total' => 0,
                ];
            }

            $monthKey = match ($month) {
                1 => 'jan',
                2 => 'feb',
                3 => 'mar',
                4 => 'apr',
                5 => 'may',
                6 => 'jun',
                7 => 'jul',
                8 => 'aug',
                9 => 'sep',
                10 => 'oct',
                11 => 'nov',
                12 => 'dec',
                default => null,
            };

            if ($monthKey !== null) {
                $yearMap[$year][$monthKey] += $amt;
                $yearMap[$year]['total'] += $amt;
            }
        }

        $rows = array_values(array_map(function ($row) {
            foreach (['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec','total'] as $field) {
                $row[$field] = round((float) $row[$field], 2);
            }
            return $row;
        }, $yearMap));

        return response()->json([
            'employee_name' => $this->employeeName($employee),
            'loan_name'     => $loan->deductionDetail->name ?? 'Loan',
            'data'          => $rows,
        ]);
    }

    public function download(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
        ]);

        $employeeId = (int) $request->employee_id;

        $employee = EmployeeModel::query()
            ->select('id', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);

        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->leftJoin('deduction as d', 'd.id', '=', 'l.deduction')
            ->leftJoin('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                     ->on('pr.lnid', '=', 'l.id');
            })
            ->where('l.employee', $employeeId)
            ->groupBy(
                'l.id',
                'l.ldate',
                'd.name',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.loanamt'
            )
            ->orderBy('l.ldate', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'l.ldate as date',
                'd.name as loan_name',
                'l.nomnth as no_of_month',
                'l.smnth as start',
                'l.emnth as pay_end',
                'l.loanamt as loan_amount',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt, 0) - COALESCE(SUM(pr.eeamt), 0)) as balance'),
            ]);

        $filename = 'loan_individual_' . $employeeId . '_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $employee) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Employee', $this->employeeName($employee)]);
            fputcsv($out, []);

            fputcsv($out, [
                'No.',
                'Date',
                'Loan',
                '# of Month',
                'Start',
                'Pay End',
                'Loan Amount',
                'Amount Paid',
                'Balance',
            ]);

            foreach ($rows as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row->date,
                    $row->loan_name,
                    $row->no_of_month,
                    $row->start,
                    $row->pay_end,
                    number_format((float) $row->loan_amount, 2, '.', ''),
                    number_format((float) $row->amount_paid, 2, '.', ''),
                    number_format((float) $row->balance, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function employeeName(EmployeeModel $employee): string
    {
        $parts = [
            trim((string) ($employee->lname ?? '')),
            trim((string) ($employee->fname ?? '')),
            trim((string) ($employee->mname ?? '')),
        ];

        $last = $parts[0];
        $firstMiddle = trim($parts[1] . ' ' . $parts[2]);

        return trim($last . ', ' . $firstMiddle, ' ,');
    }
}