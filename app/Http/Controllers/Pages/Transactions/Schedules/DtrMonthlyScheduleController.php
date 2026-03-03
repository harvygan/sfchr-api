<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use App\Models\SchedSpecial;

use function Illuminate\Support\years;

class DtrMonthlyScheduleController extends Controller
{
    public function index(){
        abort_unless(auth()->user()?->can('transched dtrmonthsched'), 403);
        return view('pages.transaction.schedule.dtr_monthly_schedule');
    }

    public function load(Request $request){
        abort_unless(auth()->user()?->can('transched dtrmonthsched'), 403);

        $month = $request->input('month');
        $year  = $request->input('year');
        
        $data = DB::select("
            SELECT 
                ss.id as id,
                TRIM(CONCAT(e.lname, '. ', e.fname, ' ', COALESCE(e.mname, ''))) AS name
            FROM schedspecial AS ss
            INNER JOIN employee AS e 
                ON e.dtrid = ss.emid
            WHERE ss.lmnth = ?
            AND ss.lyr = ?
            ORDER BY e.lname, e.fname, e.mname;
        ", [$month, $year] );

        $mapped = collect($data)->map(function($item){
            return [
                'id' => $item->id ?? 'NO ID',
                'name' => $item->name ?? 'N/A'
            ];
        });


        return response()->json([
            'status' => true,
            'data'   => $mapped,
        ]);
    }

    public function employeeOptions(Request $request){
        abort_unless(auth()->user()?->can('transched dtrmonthsched add'), 403);

        $data = DB::select("
            SELECT 
                e.id AS id,
                e.ecode AS code,
                CONCAT(e.lname, '. ', e.fname, ' ', COALESCE(e.mname, '')) AS name,
                COALESCE(e.designation, '') AS position,
                COALESCE(cb.name, '') AS department,
                COALESCE(co.name, '') AS branch_detail
            FROM employee AS e
            LEFT JOIN comoffice AS co ON e.branch = co.id
            LEFT JOIN combranch AS cb ON e.dept = cb.id
            ORDER BY e.lname, e.fname, e.mname ASC
        ");

        $mapped = collect($data)->map(function($item){
            return [
                'id'            => $item->id,
                'code'          => $item->code ?? '',
                'name'          => $item->name ?? '',
                'position'      => $item->position ?? '',
                'department'    => $item->department ?? '',
                'branch_detail' => $item->branch_detail ?? '',
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => ['employees' => $mapped],
        ]);

    }

    public function addEmployee(Request $request)
    {
        abort_unless(auth()->user()?->can('transched dtrmonthsched add'), 403);
        $empId = $request->emp_id; 
        $month = $request->month;
        $year  = $request->year;

        // 1️⃣ Look up the employee by primary ID
        $employee = DB::table('employee')->where('id', $empId)->first();

        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.'
            ], 404);
        }

        if (!$employee->dtrid) {
            return response()->json([
                'status' => false,
                'message' => 'Employee is missing DTR ID.'
            ], 400);
        }

        $existing = DB::table('schedspecial')
            ->where('emid', $employee->dtrid)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->first();

        if ($existing) {
            return response()->json([
                'status' => false,
                'message' => 'Employee already has a schedule for this month.'
            ], 400);
        }

        $schedspecialId = DB::table('schedspecial')->insertGetId([
            'emid'  => $employee->dtrid, // critical for your SELECT query
            'lmnth' => $month,
            'lyr'   => $year
        ]);

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $data = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $data[] = [
                'schedspec'   => $schedspecialId,
                'specdate'    => sprintf('%04d-%02d-%02d', $year, $month, $day),
                'amintime'    => null,
                'amouttime'   => null,
                'pmintime'    => null,
                'pmouttime'   => null,
                'aminottime'  => null,
                'amoutottime' => null,
                'pminottime'  => null,
                'pmoutottime' => null
            ];
        }

        DB::table('schedspecialdet')->insert($data);

        return response()->json([
            'status' => true,
            'message' => 'Schedule added successfully.',
            'schedspecial_id' => $schedspecialId,
            'rows_inserted' => $daysInMonth
        ]);
        
    }

    public function loadSchedule(Request $request)
    {
        abort_unless(auth()->user()?->can('transched dtrmonthsched'), 403);
        $empId = $request->emp_id;   
        $month = $request->month;
        $year  = $request->year;

        // $employee = DB::table('employee')->where('id', $empId)->first();

        $sched = DB::select("
            SELECT * FROM schedspecial
            WHERE id = ?
            LIMIT 1
        ", [$empId]);

        if(!$sched) {
            return response()->json([
                'status' => false,
                'message' => 'Schedule not found.'
            ], 404);
        }

        $scheddet = DB::select("
            SELECT * FROM schedspecialdet
            WHERE schedspec = ?
        ", [$empId]);

        
        $mapped = collect($scheddet)->mapWithKeys(function($d) {
            return [
                $d->specdate => [
                    'amintime'    => $d->amintime,
                    'amouttime'   => $d->amouttime,
                    'pmintime'    => $d->pmintime,
                    'pmouttime'   => $d->pmouttime,
                    'aminottime'  => $d->aminottime,
                    'amoutottime' => $d->amoutottime,
                    'pminottime'  => $d->pminottime,
                    'pmoutottime' => $d->pmoutottime,
                ]
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'sched_id' => $empId,
                'schedule' => $mapped
            ]
        ]);
    }

    public function saveSchedule(Request $request){
        abort_unless(auth()->user()?->can('transched dtrmonthsched upd'), 403);

        $schedid = $request->emp_id;
        $month = $request->month;
        $year  = $request->year;

        $rows = json_decode($request->rows, true);

        foreach($rows as $row){
            DB::table('schedspecialdet')
            ->where([
                'schedspec' => $schedid,
                'specdate'  => $row['date'],
            ])
            ->update([
                'amintime'  => $row['am_in']  !== '' ? $row['am_in']  : null,
                'amouttime' => $row['am_out'] !== '' ? $row['am_out'] : null,
                'pmintime'  => $row['pm_in']  !== '' ? $row['pm_in']  : null,
                'pmouttime' => $row['pm_out'] !== '' ? $row['pm_out'] : null,
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => "Schedule updated successfully"
        ]);

    }

    public function deleteEmployee(Request $request, $empId){
        abort_unless(auth()->user()?->can('transched dtrmonthsched del'), 403);
            
        DB::beginTransaction();

        try {
            $scheddet = DB::table("schedspecialdet")
                ->where('schedspec', $empId)
                ->delete();

            $sched = DB::table('schedspecial')
                ->where('id', $empId)
                ->delete();

            // Check if anything was deleted
            if($scheddet === 0 && $sched === 0){
                DB::rollBack();
                return response()->json([
                    'status' => false,
                    'message' => "No schedule found to delete."
                ], 404);
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => "Schedule deleted successfully"
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => "Failed to delete schedule. Please try again."
            ], 500);
        }


    }

}
