<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\DeductionModel;

class SummaryController extends Controller
{
    // Display the summary page
    public function index()
    {
        $contributions = DeductionModel::orderBy('name')->get();

        return view('pages.report.contribution.summary', compact('contributions'));
    }

    // AJAX summary data
    public function summary(Request $request)
    {
        $contribution = $request->contribution;
        $month        = $request->month ? (int)$request->month : null;
        $year         = $request->year ? (int)$request->year : null;
        $cutoff       = $request->cutoff ? (int)$request->cutoff : null;

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'ed.deducid', '=', 'd.id')
            ->join('employee as e', 'ed.emid', '=', 'e.id')
            ->join('combranch as b', 'e.branch', '=', 'b.id')
            ->select(
                'b.id as branch_id',
                'b.name as branch_name',
                DB::raw('SUM(COALESCE(ed.eeamt,0) + COALESCE(ed.eramt,0)) as total')
            )
            ->when($contribution, fn($q) => $q->where('d.name', $contribution))
            ->when($month, fn($q) => $q->where('ed.dperiod', $month))
            ->when($year, fn($q) => $q->where('ed.yr', $year))
            ->when($cutoff, fn($q) => $q->where('ed.cutoff', $cutoff))
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name');

        $data = $query->get()->map(function ($row) {
            return [
                'branch_id'   => $row->branch_id ?? '',
                'branch_name' => $row->branch_name ?? 'N/A',
                'total'       => $row->total ?? 0,
            ];
        });

        return response()->json(['data' => $data]);
    }

    // Download CSV version
    public function summaryDownload(Request $request)
    {
        $contribution = $request->contribution;
        $month        = $request->month ? (int)$request->month : null;
        $year         = $request->year ? (int)$request->year : null;
        $cutoff       = $request->cutoff ? (int)$request->cutoff : null;

        $rows = DB::table('deductions as d')
            ->join('employee as e', 'd.emid', '=', 'e.id')
            ->join('combranch as b', 'e.branch', '=', 'b.id')
            ->select(
                'b.name as branch_name',
                DB::raw('SUM(COALESCE(d.employee_share,0)) as employee_share'),
                DB::raw('SUM(COALESCE(d.employer_share,0)) as employer_share'),
                DB::raw('SUM(COALESCE(d.employee_share,0) + COALESCE(d.employer_share,0)) as total')
            )
            ->when($contribution, fn($q) => $q->where('d.name', $contribution))
            ->when($month, fn($q) => $q->where('d.month', $month))
            ->when($year, fn($q) => $q->where('d.year', $year))
            ->when($cutoff, fn($q) => $q->where('d.cutoff', $cutoff))
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name')
            ->get();

        $filename = 'contribution_summary.csv';
        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');

            // Header row
            fputcsv($file, ['Branch', 'Employee', 'Employer', 'Total']);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r->branch_name ?? 'N/A',
                    $r->employee_share ?? 0,
                    $r->employer_share ?? 0,
                    $r->total ?? 0
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
