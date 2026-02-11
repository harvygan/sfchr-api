<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Pages\Setup\DepartmentController;
use App\Http\Controllers\Pages\Setup\AttendanceController;

use App\Http\Controllers\Pages\Transactions\Schedules\DtrMonthlyScheduleController;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfBenefits;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfDeductions;

use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PagIbigContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PhilhealthContributionNewController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\SssNewContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\WithHoldingTaxController;

use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentBenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\BenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\DtrScheduleController;
use App\Http\Controllers\Pages\Transactions\Employee\LeaveCreditController;
use App\Http\Controllers\Pages\Transactions\Employee\ObligatoryDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\ResignController;
use App\Http\Controllers\Pages\Transactions\Employee\SalaryController;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'viewLogin'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('api-post-login');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('logout', [LoginController::class, 'logout'])->name('api-get-logout');

});



// Route::get('/', function () {
//     return view('pages.dashboard');
// });


//  ruta ni jaycee sa reports

//others
Route::get('/report/payslip', function () {
    return view('pages.report.payslip');
})->name('report.payslip');

Route::get('/report/payroll', function () {
    return view('pages.report.payroll');
})->name('report.payroll');

//contribution
route::get('/report/contribution/contribution', function () {
    return view('pages.report.contribution.contribution');
})->name('report.contribution.contribution');

route::get('/report/contribution/summary', function () {
    return view('pages.report.contribution.summary');
})->name('report.contribution.summary');

//dtr post
route::get('/report/DTRPost/DeductionSalary', function () {
    return view('pages.report.DTRPost.DeductionSalary');
})->name('report.DTRPost.DeductionSalary');

route::get('/report/DTRPost/LeaveCredit', function () {
    return view('pages.report.DTRPost.LeaveCredit');
})->name('report.DTRPost.LeaveCredit');

route::get('/report/DTRPost/OvertimeSalary', function () {
    return view('pages.report.DTRPost.OvertimeSalary');
})->name('report.DTRPost.OvertimeSalary');

route::get('/report/DTRPost/DTRLateSummary', function () {
    return view('pages.report.DTRPost.DTRLateSummary');
})->name('report.DTRPost.DTRLateSummary');

//dtr filling
route::get('/report/DTRFilling/leave', function () {
    return view('pages.report.DTRFilling.leave');
})->name('report.DTRFilling.leave');

route::get('/report/DTRFilling/OfficialBusiness', function () {
    return view('pages.report.DTRFilling.OfficialBusiness');
})->name('report.DTRFilling.OfficialBusiness');

route::get('/report/DTRFilling/TravelOrder', function () {
    return view('pages.report.DTRFilling.TravelOrder');
})->name('report.DTRFilling.TravelOrder');

route::get('/report/DTRFilling/OverTimeRequest', function () {
    return view('pages.report.DTRFilling.OverTimeRequest');
})->name('report.DTRFilling.OverTimeRequest');

route::get('/report/DTRFilling/OverTimeClaim', function () {
    return view('pages.report.DTRFilling.OverTimeClaim');
})->name('report.DTRFilling.OverTimeClaim');

//employee
route::get('/report/employee/information', function () {
    return view('pages.report.employee.information');
})->name('report.employee.information');

route::get('/report/employee/BirthdayOfTheMonth', function () {
    return view('pages.report.employee.BirthdayOfTheMonth');
})->name('report.employee.BirthdayOfTheMonth');

route::get('/report/employee/DeductionLeave', function () {
    return view('pages.report.employee.DeductionLeave');
})->name('report.employee.DeductionLeave');

//leavecredit
route::get('/report/LeaveCredit/monitoring', function () {
    return view('pages.report.LeaveCredit.monitoring');
})->name('report.LeaveCredit.monitoring');

route::get('/report/LeaveCredit/individual', function () {
    return view('pages.report.LeaveCredit.individual');
})->name('report.LeaveCredit.individual');

route::get('/report/LeaveCredit/monthly', function () {
    return view('pages.report.LeaveCredit.monthly');
})->name('report.LeaveCredit.monthly');

route::get('/report/LeaveCredit/summary', function () {
    return view('pages.report.LeaveCredit.summary');
})->name('report.LeaveCredit.summary');

//loan
route::get('/report/loan/branch', function () {
    return view('pages.report.loan.branch');
})->name('report.loan.branch');

route::get('/report/loan/individual', function () {
    return view('pages.report.loan.individual');
})->name('report.loan.individual');

route::get('/report/loan/MonthlyPeriod', function () {
    return view('pages.report.loan.monthlyPeriod');
})->name('report.loan.monthlyPeriod');

route::get('/report/loan/summary', function () {
    return view('pages.report.loan.summary');
})->name('report.loan.summary');

// ruta ng pogi
// Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('organization.load-branch');
// Route::get('/setup/department/index', function () {
//     return view('pages.setup.department.index');
// })->name('department.index');

// Route::get('/setup/salaryGrade/index', function () {
//     return view('pages.setup.salaryGrade.index');
// })->name('salaryGrade.index');

// Route::get('/setup/deduction/index', function () {
//     return view('pages.setup.deduction.index');
// })->name('deduction.index');

// Route::get('/setup/benefits/index', function () {
//     return view('pages.setup.benefits.index');
// })->name('benefits.index');

// Route::get('/setup/branch/index', function () {
//     return view('pages.setup.branch.index');
// })->name('branch.index');

// Route::get('/setup/attendance/index', function () {
//     return view('pages.setup.attendance.index');
// })->name('attendance.index');

// Route::get('/setup/positions/index', function () {
//     return view('pages.setup.positions.index');
// })->name('positions.index');
// // 
// Route::get('/setup/employee/index', function () {
//     return view('pages.setup.employee.index');
// })->name('employee.index');


// Route::get('/dashboard', [DashboardController::class, 'index'])
//     ->name('dashboard');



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

        // url: transaction/schedule/???e
        Route::resource('dtr_monthly_schedule', DtrMonthlyScheduleController::class);
        Route::resource('schedule_of_benefits', ScheduleOfBenefits::class);
        Route::resource('schedule_of_deductions', ScheduleOfDeductions::class);

    });

    Route::prefix('member_obligatory_deduction')
    ->name('member_obligatory_deduction.')
    ->group(function(){

        // url: transactions/member_obligatory_deduction/???
        Route::resource('pagibig_contribution', PagIbigContributionController::class);
        Route::resource('sss_new_contribution', SssNewContributionController::class);
        Route::resource('philhealth_contribution_new', PhilhealthContributionNewController::class);
        Route::resource('withholding_tax', WithHoldingTaxController::class);

    });

    Route::prefix('employee')
    ->name('employee.')
    ->group(function(){
        
        // url: transaction/employe
        Route::resource('adjustment_benefits', AdjustmentBenefitsController::class);
        Route::resource('benefits', BenefitsController::class);
        Route::resource('leave_credit', LeaveCreditController::class);
        Route::resource('resign', ResignController::class);
        Route::resource('adjustment_deduction', AdjustmentDeductionController::class);
        Route::resource('dtr_schedule', DtrScheduleController::class);
        Route::resource('obligatory_deduction', ObligatoryDeductionController::class);
        Route::resource('salary', SalaryController::class);

    });

});

Route::prefix('setup/attendance')->group(function () {
    Route::get('/', [DepartmentController::class, 'index'])->name('setup.attendance.index');
        Route::get('load-tardiness', [AttendanceController::class, 'loadTardiness'])->name('attendance.load-tardiness');

        Route::post('create-attendance-tardiness', [AttendanceController::class, 'createAttendance'])->name('attendance.create-attendance-tardiness');

        Route::put('update-attendance-tardiness', [AttendanceController::class, 'updateAttendance'])->name('attendance.update-attendance-tardiness');
});

Route::prefix('setup/department')->group(function () {
    Route::get('/', [DepartmentController::class, 'index'])->name('setup.department.index');
    Route::get('load-department', [DepartmentController::class, 'loadDepartment'])->name('setup.department.load-department');
    Route::post('create-department', [DepartmentController::class, 'createDepartment'])->name('setup.department.create-department');
    Route::put('update-department', [DepartmentController::class, 'updateDepartment'])->name('setup.department.update-department');
});


Route::prefix('setup/branch')->group(function () {
    Route::get('/', [BranchController::class, 'index'])->name('setup.branch.index'); // Branch page
    Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('setup.branch.load-branch');
    Route::post('create-branch', [BranchController::class, 'createBranch'])->name('setup.branch.create-branch');
    Route::put('update-branch', [BranchController::class, 'updateBranch'])->name('setup.branch.update-branch');
});



Route::get('/', function () {
    if (Auth::check()) {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }
    return redirect()->route('login');
});



//     Route::get('/', function () {
//     return redirect()->route('login');
// });


// Route::get('/', function () {
//     return Auth::check()
//         ? redirect()->route('dashboard')
//         : redirect()->route('login');
// });
