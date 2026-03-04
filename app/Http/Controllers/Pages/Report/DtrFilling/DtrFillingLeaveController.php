<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrFillingLeaveController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();

        // Department table = comoffice
        $departments = DepartmentModel::orderBy('name')->get();

        return view('pages.report.DTRFilling.leave', compact('branches', 'departments'));
    }

    public function list(Request $request)
    {
        $dateFrom = $request->date_from;
        $dateTo   = $request->date_to;
        $branchId = $request->branch;
        $deptId   = $request->department;

        $empId    = $request->employee_id;
        $empName  = $request->employee;

        $q = DB::table('leavefile as l')
            ->join('employee as e', 'e.id', '=', 'l.emid')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->select([
                'l.id',
                'l.filingdate', // ✅ correct column
                'l.purpose',
                'l.dinctdate',
                'l.dincfdate',
                'l.leavenoday',
                DB::raw("
                    TRIM(CONCAT(
                        COALESCE(e.lname,''), ', ',
                        COALESCE(e.fname,''), ' ',
                        COALESCE(e.mname,'')
                    )) as employee_name
                "),
                DB::raw("COALESCE(d.name,'') as department_name"),
                DB::raw("COALESCE(b.name,'') as branch_name"),
                DB::raw("
                    CASE
                        WHEN l.leavenoday IS NOT NULL AND l.leavenoday <> 0
                            THEN l.leavenoday
                        WHEN l.dinctdate IS NOT NULL AND l.dincfdate IS NOT NULL
                            THEN DATEDIFF(l.dincfdate, l.dinctdate) + 1
                        ELSE 0
                    END as no_of_days
                "),
            ]);

        if (!empty($dateFrom)) {
            $q->whereDate('l.filingdate', '>=', $dateFrom);
        }

        if (!empty($dateTo)) {
            $q->whereDate('l.filingdate', '<=', $dateTo);
        }

        if (!empty($branchId)) {
            $q->where('e.branch', $branchId);
        }

        if (!empty($deptId)) {
            $q->where('e.dept', $deptId);
        }

        if (!empty($empId)) {
            $q->where('e.id', $empId);
        } elseif (!empty($empName)) {
            $q->where(function ($w) use ($empName) {
                $w->where('e.lname', 'like', "%{$empName}%")
                  ->orWhere('e.fname', 'like', "%{$empName}%")
                  ->orWhere('e.mname', 'like', "%{$empName}%");
            });
        }

        $rows = $q->orderByDesc('l.filingdate')
            ->limit(2000)
            ->get()
            ->map(function ($r) {
                return [
                    'employee_name' => $r->employee_name ?? '',
                    'filing_date'   => $r->filingdate ?? null,
                    'purpose'       => $r->purpose ?? '',
                    'date_from'     => $r->dinctdate ?? null,
                    'date_to'       => $r->dincfdate ?? null,
                    'no_of_days'    => $r->no_of_days ?? 0,
                ];
            });

        return response()->json([
            'data' => $rows
        ]);
    }
}