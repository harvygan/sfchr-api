<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportBranchController extends Controller
{
    public function index()
    {
        return view('pages.report.loan.branch');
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

        $rows = $this->buildBranchRows(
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

        $rows = $this->buildBranchRows(
            $filters['loan_id'],
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
        );

        $loanName = 'All';
        if (!empty($filters['loan_id'])) {
            $loanName = DB::table('deduction')
                ->where('id', $filters['loan_id'])
                ->value('name') ?? 'All';
        }

        $filename = 'loan_branch_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $filters, $loanName) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Loan Branch Report']);
            fputcsv($out, ['Loan', $loanName]);
            fputcsv($out, ['Month', $this->monthName((int) $filters['month'])]);
            fputcsv($out, ['Year', $filters['year']]);
            fputcsv($out, ['Cutoff', $this->cutoffLabel($filters['cutoff'])]);
            fputcsv($out, []);

            fputcsv($out, ['No.', 'Branch', 'Amount']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['branch_name'],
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
            'loan_id' => ['nullable', 'integer'],
            'month'   => ['required', 'integer', 'between:1,12'],
            'year'    => ['required', 'integer', 'between:2000,2100'],
            'cutoff'  => ['required', 'in:15,30,both'],
        ]);

        return [
            'loan_id' => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
            'month'   => (int) $validated['month'],
            'year'    => (int) $validated['year'],
            'cutoff'  => (string) $validated['cutoff'],
        ];
    }

    private function buildBranchRows(?int $loanId, int $month, int $year, string $cutoff): array
    {
        $query = DB::table('combranch as b')
            ->leftJoin('employee as e', 'e.branch', '=', 'b.id')
            ->leftJoin('emloan as l', 'l.employee', '=', 'e.id')
            ->leftJoin('payrelease as pr', function ($join) use ($month, $year, $cutoff) {
                $join->on('pr.emid', '=', 'e.id')
                    ->on('pr.lnid', '=', 'l.id')
                    ->where('pr.lmnth', '=', $month)
                    ->where('pr.lyr', '=', $year)
                    ->where('pr.paytype', '=', 5);

                if ($cutoff === '15') {
                    $join->where('pr.payprd', '=', 1);
                } elseif ($cutoff === '30') {
                    $join->where('pr.payprd', '=', 2);
                } elseif ($cutoff === 'both') {
                    $join->whereIn('pr.payprd', [1, 2]);
                }
            })
            ->when($loanId, function ($q) use ($loanId) {
                $q->where('l.deduction', '=', $loanId);
            })
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name', 'asc')
            ->get([
                'b.id',
                'b.name as branch_name',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as amount'),
            ]);

        $rows = [];
        $grandTotal = 0;

        foreach ($query as $index => $row) {
            $amount = round((float) ($row->amount ?? 0), 2);
            $grandTotal += $amount;

            $rows[] = [
                'no' => $index + 1,
                'branch_id' => (int) $row->id,
                'branch_name' => $row->branch_name ?? '',
                'amount' => $amount,
            ];
        }

        $rows[] = [
            'no' => '',
            'branch_id' => null,
            'branch_name' => 'T O T A L',
            'amount' => round($grandTotal, 2),
        ];

        return $rows;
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