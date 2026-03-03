<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ComBranch;
use App\Models\DepartmentModel; // table = comoffice

class DtrPostDtrLateSummaryController extends Controller
{
    public function index()
    {
        // ✅ correct tables based on your models
        $branches = ComBranch::orderBy('name')->get();          // combranch
        $departments = DepartmentModel::orderBy('name')->get(); // comoffice (NOT departments)

        return view('pages.report.DTRPost.DTRLateSummary', compact('branches', 'departments'));
    }

    private function normalizeMonth(?string $m): ?string
    {
        if ($m === null || $m === '') return null;
        $mi = (int)$m;
        if ($mi <= 0) return null;
        return str_pad((string)$mi, 2, '0', STR_PAD_LEFT);
    }

    private function normalizeYear(?string $y): ?string
    {
        if ($y === null || $y === '') return null;
        $yi = (int)$y;
        if ($yi <= 0) return null;
        return (string)$yi;
    }

    /**
     * ✅ LATE SUMMARY source table:
     * laterecordpost (emid, recmon, recyr, rtype, nolate, nod, ...)
     *
     * We return totals + AM/PM days counts.
     * (Your DB does not store per-day grid values, so the grid will be blank per day like the old system,
     * but totals + day counts will show.)
     */
    private function getLateSummary(Request $request): array
    {
        $month  = $this->normalizeMonth($request->month) ?? now()->format('m');
        $year   = $this->normalizeYear($request->year) ?? now()->format('Y');
        $branch = $request->branch_id ?: null;
        $dept   = $request->department_id ?: null;

        // ✅ employees table based on your dump: `employee` has fields `branch` and `dept`
        $employees = DB::table('employee as e')
            ->when($branch, fn($q) => $q->where('e.branch', $branch))
            ->when($dept, fn($q) => $q->where('e.dept', $dept))
            ->select('e.id', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->get();

        if ($employees->isEmpty()) return [];

        $empIds = $employees->pluck('id')->all();

        // ✅ aggregate from laterecordpost for that month/year
        $lateAgg = DB::table('laterecordpost')
            ->whereIn('emid', $empIds)
            ->where('recmon', $month)
            ->where('recyr', $year)
            ->selectRaw("
                emid,
                SUM(COALESCE(nolate,0)) as total_minutes,
                SUM(CASE WHEN rtype = 1 THEN COALESCE(nod,0) ELSE 0 END) as days_am,
                SUM(CASE WHEN rtype = 2 THEN COALESCE(nod,0) ELSE 0 END) as days_pm
            ")
            ->groupBy('emid')
            ->get()
            ->keyBy('emid');

        $data = [];
        foreach ($employees as $e) {
            $a = $lateAgg->get($e->id);

            $name = trim(($e->lname ?? '') . ', ' . ($e->fname ?? '') . (empty($e->mname) ? '' : ' ' . $e->mname));

            $data[] = [
                'employee_id'   => $e->id,
                'employee_name' => $name ?: 'N/A',
                'total'         => (int)($a->total_minutes ?? 0),
                'days_am'       => (int)($a->days_am ?? 0),
                'days_pm'       => (int)($a->days_pm ?? 0),

                // optional: keep this so your JS doesn't error if it expects it
                'days'          => new \stdClass(), // no per-day stored in this table
            ];
        }

        return $data;
    }

    public function list(Request $request)
    {
        try {
            return response()->json([
                'status' => true,
                'data'   => $this->getLateSummary($request),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function download(Request $request)
    {
        $rows = $this->getLateSummary($request);
        $filename = 'dtr_late_summary.csv';

        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');

            fputcsv($h, ['Employee', 'Total Late Minutes', 'AM Days', 'PM Days']);

            foreach ($rows as $r) {
                fputcsv($h, [
                    $r['employee_name'] ?? 'N/A',
                    $r['total'] ?? 0,
                    $r['days_am'] ?? 0,
                    $r['days_pm'] ?? 0,
                ]);
            }

            fclose($h);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}