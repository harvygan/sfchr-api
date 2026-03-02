<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;

use App\Models\DeductionModel;

class SummaryController extends Controller
{
    public function index()
    {
        $contributions = DeductionModel::orderBy('name')->get();
        return view('pages.report.contribution.summary', compact('contributions'));
    }

    // AJAX summary data (per branch)
    public function summary(Request $request)
    {
        $f = $this->validateFilters($request);

        $rows = $this->baseQuery($f)
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name')
            ->get()
            ->map(fn($r) => [
                'branch_id' => $r->branch_id,
                'branch_name' => $r->branch_name,
                'employee_share' => (float)($r->employee_share ?? 0),
                'employer_share' => (float)($r->employer_share ?? 0),
                'total' => (float)($r->total ?? 0),
            ]);

        return response()->json(['data' => $rows]);
    }

    // Download CSV
    public function summaryDownload(Request $request)
    {
        $f = $this->validateFilters($request);

        $rows = $this->baseQuery($f)
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name')
            ->get();

        $filename = 'contribution_summary.csv';

        return Response::streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Branch', 'Employee', 'Employer', 'Total']);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r->branch_name ?? 'N/A',
                    number_format((float)($r->employee_share ?? 0), 2, '.', ''),
                    number_format((float)($r->employer_share ?? 0), 2, '.', ''),
                    number_format((float)($r->total ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            "Content-Type" => "text/csv; charset=UTF-8",
        ]);
    }

    // -------------------------
    // Core query builder
    // -------------------------
    private function baseQuery(array $f)
    {
        // ✅ JOIN deduction using whichever FK is used (regdeduc OR deducid)
        // This matches your old system behavior and avoids “wrong join column” bugs.
        $joinDeductionExpr = "d.id = COALESCE(ed.regdeduc, ed.deducid)";

        $q = DB::table('emdeduc as ed')
            ->join('employee as e', 'e.id', '=', 'ed.emid')
            ->join('combranch as b', 'b.id', '=', 'e.branch')
            ->join('deduction as d', function ($join) use ($joinDeductionExpr) {
                $join->on(DB::raw($joinDeductionExpr), DB::raw(''), DB::raw(''));
            });

        // NOTE: Laravel's join() doesn't love raw "on" comparisons directly,
        // so we use whereRaw instead (same effect).
        // We'll swap the last join to a safe pattern:
        $q = DB::table('emdeduc as ed')
            ->join('employee as e', 'e.id', '=', 'ed.emid')
            ->join('combranch as b', 'b.id', '=', 'e.branch')
            ->join('deduction as d', DB::raw('1'), '=', DB::raw('1'))
            ->whereRaw("d.id = COALESCE(ed.regdeduc, ed.deducid)");

        // ✅ select totals
        $q->select(
            'b.id as branch_id',
            'b.name as branch_name',
            DB::raw('SUM(COALESCE(ed.eeamt,0)) as employee_share'),
            DB::raw('SUM(COALESCE(ed.eramt,0)) as employer_share'),
            DB::raw('SUM(COALESCE(ed.eeamt,0) + COALESCE(ed.eramt,0)) as total')
        );

        // ✅ contribution filter (your select value is NAME)
        if (!empty($f['contribution'])) {
            $q->where('d.name', $f['contribution']);
        }

        // ✅ period filter (smart: uses whichever columns exist)
        $q = $this->applyPeriodFilter($q, $f);

        return $q;
    }

    private function validateFilters(Request $request): array
    {
        $v = $request->validate([
            'contribution' => ['nullable', 'string'],
            'month' => ['nullable', 'string'],
            'year' => ['nullable', 'integer'],
            'cutoff' => ['nullable', 'integer'],
        ]);

        $month = $v['month'] ? str_pad((string)((int)$v['month']), 2, '0', STR_PAD_LEFT) : null;

        return [
            'contribution' => $v['contribution'] ?? null,
            'month' => $month,
            'year' => $v['year'] ?? null,
            'cutoff' => $v['cutoff'] ?? null,
        ];
    }

    /**
     * Period filtering that matches YOUR DB:
     * - If emdeduc has yr/year + month/mon + cutoff columns, use them (most accurate)
     * - Else fallback to dperiod string matching
     */
    private function applyPeriodFilter($q, array $f)
    {
        $hasYr = Schema::hasColumn('emdeduc', 'yr') || Schema::hasColumn('emdeduc', 'year');
        $hasMon = Schema::hasColumn('emdeduc', 'mon') || Schema::hasColumn('emdeduc', 'month');
        $hasCut = Schema::hasColumn('emdeduc', 'cutoff') || Schema::hasColumn('emdeduc', 'paytype');
        $hasDperiod = Schema::hasColumn('emdeduc', 'dperiod');

        // Prefer structured columns if they exist
        if ($hasYr || $hasMon || $hasCut) {
            if (!empty($f['year'])) {
                $col = Schema::hasColumn('emdeduc', 'yr') ? 'yr' : (Schema::hasColumn('emdeduc', 'year') ? 'year' : null);
                if ($col) $q->where("ed.$col", (int)$f['year']);
            }
            if (!empty($f['month'])) {
                $col = Schema::hasColumn('emdeduc', 'mon') ? 'mon' : (Schema::hasColumn('emdeduc', 'month') ? 'month' : null);
                if ($col) $q->where("ed.$col", (int)$f['month']); // store usually int
            }
            if (!empty($f['cutoff'])) {
                $col = Schema::hasColumn('emdeduc', 'cutoff') ? 'cutoff' : (Schema::hasColumn('emdeduc', 'paytype') ? 'paytype' : null);
                if ($col) $q->where("ed.$col", (int)$f['cutoff']);
            }

            return $q;
        }

        // Fallback to dperiod string formats
        if ($hasDperiod && ($f['year'] || $f['month'] || $f['cutoff'])) {
            $year = $f['year'];
            $month = $f['month'];
            $cutoff = $f['cutoff'];

            $candidates = [];

            if ($year && $month && $cutoff) {
                $candidates[] = "{$year}-{$month}-{$cutoff}";
                $candidates[] = "{$year}{$month}{$cutoff}";
            }
            if ($year && $month) {
                $candidates[] = "{$year}-{$month}";
                $candidates[] = "{$year}{$month}";
                $candidates[] = "{$month}/{$year}";
            }
            if ($year && !$month) {
                $candidates[] = (string)$year;
            }

            $q->where(function ($w) use ($candidates) {
                foreach ($candidates as $p) {
                    $w->orWhere('ed.dperiod', $p)
                      ->orWhere('ed.dperiod', 'LIKE', "%{$p}%");
                }
            });
        }

        return $q;
    }
}