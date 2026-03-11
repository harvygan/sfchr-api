<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\DeductionModel;

class ContributionReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $branches = ComBranch::orderBy('name', 'asc')->get();
        $departments = DepartmentModel::orderBy('name', 'asc')->get();

        // ✅ "Contribution" dropdown source (master list)
        $contributions = DeductionModel::orderBy('name', 'asc')->get();

        return view('pages.report.contribution.contribution', compact('branches', 'departments', 'contributions'));
    }

    /**
     * /report/contribution/list
     * Return per employee totals: employer_share, employee_share, total
     */
    public function list(Request $request)
    {
        $v = $request->validate([
            'branch_id' => ['nullable','integer'],
            'department_id' => ['nullable','integer'],
            'contribution_id' => ['nullable','integer'], // deduction id
            'month' => ['required','string'],
            'year' => ['required','integer'],
            'cutoff' => ['required','integer'], // 1 / 15 / 30 (or your paytype)
        ]);

        $branchId = $v['branch_id'] ?? null;
        $deptId   = $v['department_id'] ?? null;
        $contriId = $v['contribution_id'] ?? null;

        $month = str_pad((string)((int)$v['month']), 2, '0', STR_PAD_LEFT);
        $year  = (int)$v['year'];
        $cutoff= (int)$v['cutoff'];

        $rows = DB::table('employee as e')
            ->leftJoin('emdeduc as ed', function($join) use ($contriId, $year, $month, $cutoff) {
                $join->on('ed.emid', '=', 'e.id');

                // ✅ contribution filter (supports either regdeduc OR deducid holding master deduction id)
                if ($contriId) {
                    $join->where(function($w) use ($contriId){
                        $w->orWhere('ed.regdeduc', $contriId)
                          ->orWhere('ed.deducid', $contriId);
                    });
                }

                // ✅ period filter (uses real columns if they exist, else dperiod fallback)
                $this->applyPeriodJoinFilter($join, $year, $month, $cutoff);
            })
            ->when($branchId, fn($q) => $q->where('e.branch', $branchId))
            ->when($deptId,   fn($q) => $q->where('e.dept', $deptId))
            ->groupBy('e.id', 'e.ecode', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->selectRaw("
                e.ecode as id_number,
                TRIM(CONCAT(e.lname, ', ', e.fname, ' ', COALESCE(e.mname,''))) as employee_name,
                COALESCE(SUM(ed.eramt),0) as employer_share,
                COALESCE(SUM(ed.eeamt),0) as employee_share,
                COALESCE(SUM(COALESCE(ed.eramt,0) + COALESCE(ed.eeamt,0)),0) as total
            ")
            ->get();

        return response()->json(['data' => $rows]);
    }

    /**
     * /report/contribution/download
     * CSV download
     */
    public function download(Request $request)
    {
        $v = $request->validate([
            'branch_id' => ['nullable','integer'],
            'department_id' => ['nullable','integer'],
            'contribution_id' => ['nullable','integer'],
            'month' => ['required','string'],
            'year' => ['required','integer'],
            'cutoff' => ['required','integer'],
        ]);

        $branchId = $v['branch_id'] ?? null;
        $deptId   = $v['department_id'] ?? null;
        $contriId = $v['contribution_id'] ?? null;

        $month = str_pad((string)((int)$v['month']), 2, '0', STR_PAD_LEFT);
        $year  = (int)$v['year'];
        $cutoff= (int)$v['cutoff'];

        $rows = DB::table('employee as e')
            ->leftJoin('emdeduc as ed', function($join) use ($contriId, $year, $month, $cutoff) {
                $join->on('ed.emid', '=', 'e.id');

                if ($contriId) {
                    $join->where(function($w) use ($contriId){
                        $w->orWhere('ed.regdeduc', $contriId)
                          ->orWhere('ed.deducid', $contriId);
                    });
                }

                $this->applyPeriodJoinFilter($join, $year, $month, $cutoff);
            })
            ->when($branchId, fn($q) => $q->where('e.branch', $branchId))
            ->when($deptId,   fn($q) => $q->where('e.dept', $deptId))
            ->groupBy('e.id', 'e.ecode', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->selectRaw("
                e.ecode as id_number,
                TRIM(CONCAT(e.lname, ', ', e.fname, ' ', COALESCE(e.mname,''))) as employee_name,
                COALESCE(SUM(ed.eramt),0) as employer_share,
                COALESCE(SUM(ed.eeamt),0) as employee_share,
                COALESCE(SUM(COALESCE(ed.eramt,0) + COALESCE(ed.eeamt,0)),0) as total
            ")
            ->get();

        $filename = "contribution_{$year}_{$month}_cutoff{$cutoff}.csv";

        return Response::streamDownload(function() use ($rows) {
            $out = fopen('php://output','w');

            fputcsv($out, ['No.','ID Number','Name','Employer','Employee','Total']);

            $i=1; $sumEr=0; $sumEe=0; $sumTot=0;

            foreach($rows as $r){
                $er  = (float)($r->employer_share ?? 0);
                $ee  = (float)($r->employee_share ?? 0);
                $tot = (float)($r->total ?? 0);

                $sumEr += $er;
                $sumEe += $ee;
                $sumTot += $tot;

                fputcsv($out, [
                    $i++,
                    $r->id_number ?? '',
                    $r->employee_name ?? '',
                    number_format($er, 2, '.', ''),
                    number_format($ee, 2, '.', ''),
                    number_format($tot, 2, '.', ''),
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['', '', 'TOTAL',
                number_format($sumEr, 2, '.', ''),
                number_format($sumEe, 2, '.', ''),
                number_format($sumTot, 2, '.', ''),
            ]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    // ------------------------------------------------------------------
    // Period filter helper used inside join()
    // ------------------------------------------------------------------
    private function applyPeriodJoinFilter($join, int $year, string $month, int $cutoff): void
    {
        // Prefer structured columns if they exist
        $hasYr  = Schema::hasColumn('emdeduc','yr') || Schema::hasColumn('emdeduc','year');
        $hasMon = Schema::hasColumn('emdeduc','mon') || Schema::hasColumn('emdeduc','month');
        $hasCut = Schema::hasColumn('emdeduc','cutoff') || Schema::hasColumn('emdeduc','paytype');

        if ($hasYr || $hasMon || $hasCut) {
            if (Schema::hasColumn('emdeduc','yr')) $join->where('ed.yr', $year);
            elseif (Schema::hasColumn('emdeduc','year')) $join->where('ed.year', $year);

            if (Schema::hasColumn('emdeduc','mon')) $join->where('ed.mon', (int)$month);
            elseif (Schema::hasColumn('emdeduc','month')) $join->where('ed.month', (int)$month);

            if (Schema::hasColumn('emdeduc','cutoff')) $join->where('ed.cutoff', $cutoff);
            elseif (Schema::hasColumn('emdeduc','paytype')) $join->where('ed.paytype', $cutoff);

            return;
        }

        // Fallback to dperiod string patterns
        if (Schema::hasColumn('emdeduc','dperiod')) {
            $p1 = "{$year}-{$month}-{$cutoff}";
            $p2 = "{$year}{$month}{$cutoff}";
            $p3 = "{$year}-{$month}";
            $p4 = "{$year}{$month}";
            $p5 = "{$month}/{$year}";

            $join->where(function($w) use ($p1,$p2,$p3,$p4,$p5){
                $w->orWhere('ed.dperiod', $p1)
                  ->orWhere('ed.dperiod', $p2)
                  ->orWhere('ed.dperiod', $p3)
                  ->orWhere('ed.dperiod', $p4)
                  ->orWhere('ed.dperiod', $p5)
                  ->orWhere('ed.dperiod', 'LIKE', "%{$p1}%")
                  ->orWhere('ed.dperiod', 'LIKE', "%{$p2}%");
            });
        }
    }
}