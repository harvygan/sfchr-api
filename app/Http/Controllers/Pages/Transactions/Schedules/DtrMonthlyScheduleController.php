<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DtrMonthlyScheduleController extends Controller
{
    public function index(){
        return view('pages.transaction.schedule.dtr_monthly_schedule');
    }
}
