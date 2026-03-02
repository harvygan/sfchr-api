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
        return view('pages.transaction.schedule.dtr_monthly_schedule');
    }

    public function load(Request $request){

        $month = $request->input('month');
        $year  = $request->input('year');
        
        $data = DB::select("
            SELECT 
                ss.id as id,
                CONCAT(e.lname, '. ', e.fname, ' ', e.mname) AS name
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
    $emid  = $request->emp_id;
    $month = $request->month;
    $year  = $request->year;

    try {
        DB::beginTransaction();

        // Step 1: Insert into schedspecial
        DB::statement("INSERT INTO schedspecial (emid, lmnth, lyr) VALUES (?, ?, ?)", [$emid, $month, $year]);
        $schedId = DB::getPdo()->lastInsertId();

        // Step 2: Prepare 30-day schedule details
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $details = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $details[] = [
                'schedspec'   => $schedId,
                'specdate'    => sprintf('%04d-%02d-%02d', $year, $month, $day),
                'amintime'    => null,
                'amouttime'   => null,
                'pmintime'    => null,
                'pmouttime'   => null,
                'aminottime'  => null,
                'amoutottime' => null,
                'pminottime'  => null,
                'pmoutottime' => null,
            ];
        }

        // Step 3: Bulk insert details
        DB::table('schedspecialdet')->insert($details);

        DB::commit();

        return response()->json([
            'status' => true,
            'message' => 'Employee schedule added successfully',
            'schedspecial_id' => $schedId
        ]);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'status'  => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

    public function loadSchedule(Request $request){

    }

    public function saveSchedule(Request $request){

    }

    public function deleteEmployee(Request $request){

    }

}

    // Route::get('kjdfdshfkdjf', [DtrMonthlyScheduleController::class, 'load']);
    // Route::resource('dtr_monthly_schedule', DtrMonthlyScheduleController::class);
    // Route::get('dtr_monthly_schedule/load', [DtrMonthlyScheduleController::class, 'load'])->name('dtr_monthly_schedule.load');
    // Route::get('dtr_monthly_schedule/employee-options', [DtrMonthlyScheduleController::class, 'employeeOptions'])->name('dtr_monthly_schedule.employee-options');
    // Route::post('dtr_monthly_schedule/add-employee', [DtrMonthlyScheduleController::class, 'addEmployee'])->name('dtr_monthly_schedule.add-employee');
    // Route::get('dtr_monthly_schedule/schedule/load', [DtrMonthlyScheduleController::class, 'loadSchedule'])->name('dtr_monthly_schedule.schedule.load');
    // Route::post('dtr_monthly_schedule/schedule/save', [DtrMonthlyScheduleController::class, 'saveSchedule'])->name('dtr_monthly_schedule.schedule.save');
    // Route::delete('dtr_monthly_schedule/delete/{empId}', [DtrMonthlyScheduleController::class, 'deleteEmployee'])->name('dtr_monthly_schedule.delete-period');
                