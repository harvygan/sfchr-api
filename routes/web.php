<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\Pages\Setup\AttendanceController;
use App\Http\Controllers\Pages\Transactions\Schedules\DtrMonthlyScheduleController;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfBenefits;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfDeductions;

Route::get('/', function () {
    return view('pages.dashboard');
});


Route::get('/report/payslip', function () {
    return view('pages.report.payslip');
})->name('report.payslip');


Route::get('/setup/attendance/index', function () {
    return view('pages.setup.attendance.index');
})->name('attendance.index');

Route::get('/setup/employee/index', function () {
    return view('pages.setup.employee.index');
})->name('employee.index');

// Route::get('/attendance', [AttendanceController::class, 'index'])
//     ->name('attendance');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->name('dashboard');




Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('load-branch');
    


// Route::controller(LoginController::class)
// ->prefix('login')
// ->name('auth.')
// ->group(function(){
//     Route::get('/','login')->name('auth.login');
// });

Route::prefix('transaction')
->name('transaction.')
->group(function () {

    Route::prefix('schedule')
    ->name('schedule.')
    ->group(function () {

        // url: transaction/schedule/???
        Route::resource('dtr_monthly_schedule', DtrMonthlyScheduleController::class);
        Route::resource('schedule_of_benefits', ScheduleOfBenefits::class);
        Route::resource('schedule_of_deductions', ScheduleOfDeductions::class);

    });

});

// Auth::routes();

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
