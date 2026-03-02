<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmployeeModel;
use Illuminate\Support\Facades\DB;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrPostDtrLateSummaryController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view('pages.report.DTRPost.DTRLateSummary', compact('branches', 'departments'));
    }

    /**
     * Fetch late data with null-safe handling
     */
    private function getLateData(Request $request)
    {
        $month  = $request->month;   // 1–12
        $year   = $request->year;
        $branch = $request->branch_id;
        $dept   = $request->department_id;

        // Employees
        $employees = EmployeeModel::query()
            ->when($branch, fn($q) => $q->where('branch', $branch))
            ->when($dept, fn($q) => $q->where('dept', $dept))
            ->get(['id','lname','fname']);

        if ($employees->isEmpty()) {
            return [];
        }

        $empIds = $employees->pluck('id');

        // Late records
        $lates = DB::table('laterecordpost')
            ->whereIn('emid', $empIds)
            ->when($month, fn($q) => $q->where('recmon', $month))
            ->when($year, fn($q) => $q->where('recyr', $year))
            ->get();

        $grouped = $lates->groupBy('emid');

        $data = [];

        foreach ($employees as $emp) {

            $total  = 0;
            $daysAm = 0;
            $daysPm = 0;

            $rows = $grouped->get($emp->id, collect());

            foreach ($rows as $r) {
                $rtype  = $r->rtype ?? 0;
                $nolate = $r->nolate ?? 0;

                if ($rtype == 1) $daysAm++;
                if ($rtype == 2) $daysPm++;

                $total += $nolate;
            }

            $data[] = [
                'employee_name' => trim("{$emp->lname}, {$emp->fname}") ?: 'N/A',
                'total'         => $total ?? 0,
                'days_am'       => $daysAm ?? 0,
                'days_pm'       => $daysPm ?? 0,
            ];
        }

        return $data;
    }

    /* =========================================
       AJAX LIST
    ========================================= */
    public function list(Request $request)
    {
        $data = $this->getLateData($request);

        return response()->json(['data' => $data]);
    }

    /* =========================================
       DOWNLOAD CSV
    ========================================= */
    public function download(Request $request)
    {
        $data = $this->getLateData($request);
        $filename = 'late_summary.csv';

        return response()->stream(function() use ($data) {

            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'Employee',
                'Total Late Minutes',
                'AM Days',
                'PM Days'
            ]);

            foreach ($data as $row) {
                fputcsv($file, [
                    $row['employee_name'] ?? 'N/A',
                    $row['total'] ?? 0,
                    $row['days_am'] ?? 0,
                    $row['days_pm'] ?? 0
                ]);
            }

            fclose($file);

        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ]);
    }
}
