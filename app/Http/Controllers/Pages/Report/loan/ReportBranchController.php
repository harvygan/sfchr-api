<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\EmLoanModel;
use App\Models\LegacyPayReleaseModel;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportBranchController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:report loan branch')->only([
            'index',
            'loans',
            'list',
        ]);

        $this->middleware('permission:report download loan branch')->only([
            'download',
        ]);
    }

    public function index()
    {
        $this->logHistory('View Loan Branch Page', 'View');

        return view('pages.report.loan.branch');
    }

    public function loans()
    {
        /*
         * Legacy behavior:
         * loan filter options come from loan records that actually exist.
         */
        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->join('deduction as d', 'd.id', '=', 'l.deduction')
            ->select('d.id', 'd.name')
            ->groupBy('d.id', 'd.name')
            ->orderBy('d.name', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'id'   => (int) $row->id,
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

        $this->logHistory('Load Loan Branch Report', 'View');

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

        $this->logHistory('Download Loan Branch Report', 'Download');

        return response()->streamDownload(function () use ($rows, $filters, $loanName) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Loan Branch Report']);
            fputcsv($out, ['Loan', $loanName]);
            fputcsv($out, ['Month', $this->monthLabel($filters['month'])]);
            fputcsv($out, ['Year', $filters['year'] ?: 'All Year']);
            fputcsv($out, ['Cutoff', $this->cutoffLabel($filters['cutoff'])]);
            fputcsv($out, []);

            fputcsv($out, ['No.', 'Branch', 'Amount']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['branch_name'],
                    $this->formatAmount($row['amount']),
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
            'month'   => ['nullable', 'integer', 'between:1,12'],
            'year'    => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff'  => ['nullable', 'in:15,30,both'],
        ]);

        return [
            'loan_id' => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
            'month'   => !empty($validated['month']) ? (int) $validated['month'] : null,
            'year'    => !empty($validated['year']) ? (int) $validated['year'] : null,
            'cutoff'  => !empty($validated['cutoff']) ? (string) $validated['cutoff'] : 'both',
        ];
    }

    private function buildBranchRows(?int $loanId, ?int $month, ?int $year, string $cutoff): array
    {
        /*
         * Legacy-style source of truth:
         * payrelease holds the actual paid amount.
         *
         * Relations:
         * - combranch.id = employee.branch
         * - employee.id = emloan.employee
         * - payrelease.emid = employee.id
         * - payrelease.lnid = emloan.id
         * - payrelease.payid = emloan.deduction
         *
         * Filters:
         * - paytype = 5
         * - payprd = 1/2 depending on cutoff
         */
        $query = ComBranch::query()
            ->from('combranch as b')
            ->leftJoin('employee as e', 'e.branch', '=', 'b.id')
            ->leftJoin('emloan as l', 'l.employee', '=', 'e.id')
            ->leftJoin('payrelease as pr', function ($join) use ($month, $year, $cutoff) {
                $join->on('pr.emid', '=', 'e.id')
                    ->on('pr.lnid', '=', 'l.id')
                    ->on('pr.payid', '=', 'l.deduction')
                    ->where('pr.paytype', '=', 5);

                if (!empty($month)) {
                    $join->where('pr.lmnth', '=', $month);
                }

                if (!empty($year)) {
                    $join->where('pr.lyr', '=', $year);
                }

                if ($cutoff === '15') {
                    $join->where('pr.payprd', '=', 1);
                } elseif ($cutoff === '30') {
                    $join->where('pr.payprd', '=', 2);
                } else {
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
        $grandTotal = 0.0;

        foreach ($query as $index => $row) {
            $amount = (float) ($row->amount ?? 0);
            $grandTotal += $amount;

            $rows[] = [
                'no'          => $index + 1,
                'branch_id'   => (int) $row->id,
                'branch_name' => $row->branch_name ?? '',
                'amount'      => $amount,
            ];
        }

        $rows[] = [
            'no'          => '',
            'branch_id'   => null,
            'branch_name' => 'T O T A L',
            'amount'      => $grandTotal,
        ];

        return $rows;
    }

    private function formatAmount($value): string
    {
        $number = (float) ($value ?? 0);

        if ($number == 0.0) {
            return '0';
        }

        return number_format($number, 3, '.', '');
    }

    private function monthLabel(?int $month): string
    {
        if (empty($month)) {
            return 'All Month';
        }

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
            '15'   => '15th of the month',
            '30'   => '30th of the month',
            'both' => '15th & 30th of the month',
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
            //
        }
    }
}