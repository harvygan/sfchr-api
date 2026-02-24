<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ScheduleOfDeductions extends Controller
{
    public function index(){
        return view('pages.transaction.schedule.schedule_of_deductions');
    }
}
