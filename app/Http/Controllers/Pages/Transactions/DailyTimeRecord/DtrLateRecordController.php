<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DtrLateRecordController extends Controller
{
    public function index()
    {
        return view('pages.transaction.daily_time_record.late_record');
    }

    public function load(Request $request)
    {
        // Filters from blade
        $branch     = $request->branch;
        $department = $request->department;
        $month      = $request->month;
        $year       = $request->year;
        $cutoff     = $request->cutoff;

        // 🔹 Replace this with real DB query later
        $dummy = [
            [
                'emp_id' => '0904',
                'name' => 'Agsalog, Hannicka Tomas',
                'no_late' => 0,
                'post_late' => 0,
                'acc_late' => 0,
            ],
            [
                'emp_id' => '213',
                'name' => 'Chilagan, Jaycee G',
                'no_late' => 2,
                'post_late' => 1,
                'acc_late' => 3,
            ],
        ];

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $dummy
            ]
        ]);
    }
}
