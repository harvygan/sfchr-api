<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DtrRecordController extends Controller
{
    public function index()
    {
        return view('pages.transaction.daily_time_record.dtr_record');
    }

    public function load() { return response()->json(['status'=>true,'data'=>['list'=>[]]]); }
    public function import(Request $r) { return response()->json(['status'=>true]); }
    public function deleteBatch(Request $r) { return response()->json(['status'=>true]); }

    public function monthlyList(Request $r) { return response()->json(['status'=>true,'data'=>['list'=>[]]]); }

    public function evaluateAll(Request $r) { return response()->json(['status'=>true]); }
    public function evaluateMonthlyAll(Request $r) { return response()->json(['status'=>true]); }
    public function evaluateOne(Request $r) { return response()->json(['status'=>true]); }
}
