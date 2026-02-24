<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;

class DtrMonthlyScheduleController extends Controller
{
    public function index(){
        return view('pages.transaction.schedule.dtr_monthly_schedule');
    }

    public function load(Request $request){

        $sql = ("
            SELECT 
                es.id,
                e.fname,
                e.mname,
                e.lname,
            FROM emsched AS es
            JOIN employee AS e ON e.id = es.emid
            JOIN schedspecial AS sp ON sp.emid = es.emid
            ORDER BY e.fname ASC;
        ");


    }

    public function options(Request $request){

    }

    public function add(Request $request){

    }

    public function saveRate(Request $request){

    }

    public function deleteRow(Request $request){

    }

}

    // Route::resource('schedule_of_deductions', ScheduleOfDeductions::class);
    // Route::get('schedule_of_deductions/load', [ScheduleOfDeductions::class, 'load'])->name('schedule_of_deductions.load');
    // Route::get('schedule_of_deductions/options', [ScheduleOfDeductions::class, 'options'])->name('schedule_of_deductions.options');
    // Route::post('schedule_of_deductions/add', [ScheduleOfDeductions::class, 'add'])->name('schedule_of_deductions.add');
    // Route::post('schedule_of_deductions/rate', [ScheduleOfDeductions::class, 'saveRate'])->name('schedule_of_deductions.save-rate');
    // Route::delete('schedule_of_deductions/delete/{id}', [ScheduleOfDeductions::class, 'deleteRow'])->name('schedule_of_deductions.delete');
