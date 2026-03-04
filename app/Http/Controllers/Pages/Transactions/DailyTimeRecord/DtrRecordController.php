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

    // employee
    // schedspecial
    // schedspecialdet
    //evaluator leave
    // evaluator time

    // missing: (probation / regular) value from employee or something

}
