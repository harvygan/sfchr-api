<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DtrOvertimeController extends Controller
{
    public function index()
    {
        return view('pages.transaction.daily_time_record.overtime_record');
    }

    // DataTables / list loader
    public function load(Request $r)
    {
        // return your real data here later
        return response()->json([
            'status' => true,
            'data' => [
                'list' => [] // rows
            ]
        ]);
    }
}
