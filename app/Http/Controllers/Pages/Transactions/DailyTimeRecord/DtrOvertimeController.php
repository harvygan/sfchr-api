<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;

class DtrOvertimeController extends Controller
{

    public function index()
    {

        $branches = DB::select("
            SELECT * FROM combranch
            ORDER BY NAME
        ");

        $departments = DB::select("
            SELECT * FROM comoffice
            ORDER BY NAME
        ");

        return view('pages.transaction.daily_time_record.overtime_record',compact([
            'branches',
            'departments'
        ]));
    }

    public function load(Request $request)
    {
        $branch     = $request->branch ?? null;
        $department = $request->department ?? null;
        $month      = $request->month;
        $year       = $request->year;
        $cutoff     = $request->cutoff ?? 15; // default cutoff = 15

        // Determine date range based on cutoff
        if ($cutoff == 15) {
            $startDate = "$year-$month-01";
            $endDate   = "$year-$month-15";
        } else { // 30th cutoff
            $startDate = "$year-$month-16";
            $endDate   = date("Y-m-t", strtotime("$year-$month-01"));
        }

        $data = DB::table('employee AS em')
            ->leftJoin('evaltime AS et', function($join) use ($startDate, $endDate) {
                $join->on('et.emdtrid', '=', 'em.dtrid')
                    ->whereBetween('et.ddate', [$startDate, $endDate]);
            })
            ->join('comoffice AS co', 'co.id', '=', 'em.dept')
            ->join('combranch AS cb', 'cb.id', '=', 'em.branch')
            ->select(
                'em.ecode as emp_id',
                DB::raw("CONCAT(em.lname, '. ', em.fname, ' ', em.mname) AS name"),
                DB::raw("
                    CONCAT(
                        GREATEST(0, FLOOR(COALESCE(SUM(et.otime),0) / 480)), 'd ',
                        FLOOR(MOD(COALESCE(SUM(et.otime),0), 480) / 60), 'h ',
                        MOD(COALESCE(SUM(et.otime),0), 60), 'm'
                    ) AS ot_count
                ")
            );

        if (!empty($branch)) {
            $data->where('cb.id', $branch);
        }

        if (!empty($department)) {
            $data->where('co.id', $department);
        }

        $data = $data->groupBy('em.ecode', 'em.lname', 'em.fname', 'em.mname')
                    ->orderBy('em.ecode')
                    ->get();

        return response()->json([
            'status' => true,
            'list'   => $data
        ]);
    }
}
