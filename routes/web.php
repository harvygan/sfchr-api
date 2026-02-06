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

Route::get('/branches', [BranchController::class, 'index'])
    ->name('branches');



Route::controller(LoginController::class)
->prefix('login')
->name('auth.')
->group(function(){
    Route::get('/','login')->name('auth.login');
});

Route::prefix('transactions')
->name('transactions.')
->group(function () {

    Route::prefix('schedules')
    ->name('schedules.')
    ->group(function () {

        Route::resource('dtr-monthly-schedule', DtrMonthlyScheduleController::class);
        Route::resource('schedule-of-benefits', ScheduleOfBenefits::class);
        Route::resource('schedule-of-deductions', ScheduleOfBenefits::class);

    });

});
