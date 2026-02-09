<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\DashboardController;
use App\Http\Controllers\LoginController;

use App\Http\Controllers\Pages\Transactions\Schedules\DtrMonthlyScheduleController;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfBenefits;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfDeductions;

Route::get('/', function () {
    return view('pages.dashboard');
});



Route::get('/dashboard', [DashboardController::class, 'index'])
    ->name('dashboard');



// routes/web.php

Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('load-branch');
    


Route::controller(LoginController::class)
->prefix('login')
->name('auth.')
->group(function(){
    Route::get('/','login')->name('auth.login');
});

Route::prefix('transaction')
->name('transactions.')
->group(function () {

    Route::prefix('schedule')
    ->name('schedules.')
    ->group(function () {

        // url: transaction/schedule/???
        Route::resource('dtr_monthly_schedule', DtrMonthlyScheduleController::class);
        Route::resource('schedule_of_benefits', ScheduleOfBenefits::class);
        Route::resource('schedule_of_deductions', ScheduleOfDeductions::class);

    });

});
