<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Pages\DashboardController;

// =====================
// SETUP CONTROLLERS
// =====================
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\Setup\DepartmentController;
use App\Http\Controllers\Pages\Setup\PositionController;
use App\Http\Controllers\Pages\Setup\AttendanceController;
use App\Http\Controllers\Pages\Setup\DeductionController;
use App\Http\Controllers\Pages\Setup\BenefitController;
use App\Http\Controllers\Pages\Setup\SalaryGradeController;
use App\Http\Controllers\Pages\Setup\EmployeeController;
use App\Http\Controllers\Pages\Setup\UsernameController;
use App\Http\Controllers\Pages\Setup\UserLevelController;

// =====================
// TRANSACTION CONTROLLERS
// =====================
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfBenefits;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfDeductions;
use App\Http\Controllers\Pages\Transactions\Schedules\DtrMonthlyScheduleController;

use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrLateRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrOvertimeController;

use App\Http\Controllers\Pages\Transactions\DtrFilling\DtrAdjustmentController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeClaimController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeRequestController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\TravelOrderController;

use App\Http\Controllers\Pages\Transactions\Payroll\PayrollSalaryController;
use App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController;
use App\Http\Controllers\Pages\Transactions\Payroll\OtherBenefitsController;

use App\Http\Controllers\Pages\Transactions\LoanController;
use App\Http\Controllers\Pages\Transactions\HolidayController;

use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PagIbigContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\SssNewContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PhilhealthContributionNewController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\WithHoldingTaxController;

use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentBenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\BenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\DtrScheduleController;
use App\Http\Controllers\Pages\Transactions\Employee\LeaveCreditController;
use App\Http\Controllers\Pages\Transactions\Employee\ObligatoryDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\ResignController;
use App\Http\Controllers\Pages\Transactions\Employee\SalaryController;

// =====================
// REPORT CONTROLLERS
// =====================
use App\Http\Controllers\Pages\Report\PayrollController;
use App\Http\Controllers\Pages\Report\PayslipController;
use App\Http\Controllers\Pages\Report\ContributionReportController;
use App\Http\Controllers\Pages\Report\SummaryController;

use App\Http\Controllers\Pages\Report\DtrPostDeductionSalaryController;
use App\Http\Controllers\Pages\Report\DtrPostDtrLateSummaryController;
use App\Http\Controllers\Pages\Report\DtrPostOvertimeSalary;
use App\Http\Controllers\Pages\Report\DtrPostLeaveCreditController;

use App\Http\Controllers\Pages\Report\DtrFillingLeaveController;
use App\Http\Controllers\Pages\Report\DtrFillingOvertimeClaimController;
use App\Http\Controllers\Pages\Report\DtrFillingTravelOrderController;
use App\Http\Controllers\Pages\Report\DtrFillingOfficialBusiness;
use App\Http\Controllers\Pages\Report\DtrFillingOvertimeRequestController;

use App\Http\Controllers\Pages\Report\EmployeeBirthdayofTheMonthController;
use App\Http\Controllers\Pages\Report\EmployeeInformationController;


// =====================
// ROOT
// =====================
Route::get('/', function () {
    if (Auth::check()) {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }
    return redirect()->route('login');
})->name('root');

// =====================
// AUTH
// =====================
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'viewLogin'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('login.submit');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard')
        ->middleware('permission:view dashboard'); // create this permission

    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
});


// =========================================================
// REPORTS
// =========================================================
Route::prefix('report')
    ->name('report.')
    ->middleware(['auth'])
    ->group(function () {

        // Payslip
        Route::get('payslip', [PayslipController::class, 'index'])->name('payslip')->middleware('permission:view payslip');
        Route::get('payslip/list', [PayslipController::class, 'list'])->name('payslip.list')->middleware('permission:view payslip');
        Route::get('payslip/download', [PayslipController::class, 'download'])->name('payslip.download')->middleware('permission:download payslip');

        // Payroll
        Route::get('payroll', [PayrollController::class, 'index'])->name('payroll')->middleware('permission:view payroll');
        Route::get('payroll/list', [PayrollController::class, 'list'])->name('payroll.list')->middleware('permission:view payroll');
        Route::get('payroll/download', [PayrollController::class, 'download'])->name('payroll.download')->middleware('permission:download payroll');

        // Contributions
        Route::get('contribution/contribution', [ContributionReportController::class, 'index'])->name('contribution.contribution')->middleware('permission:view contribution');
        Route::get('contribution/list', [ContributionReportController::class, 'list'])->name('contribution.list')->middleware('permission:view contribution');
        Route::get('contribution/download', [ContributionReportController::class, 'download'])->name('contribution.download')->middleware('permission:download contribution');

        // Contribution Summary
        Route::get('contribution/summary', [SummaryController::class, 'index'])->name('contribution.summary.index')->middleware('permission:view contribution');
        Route::get('contribution/summary-data', [ContributionReportController::class, 'summary'])->name('contribution.summary_data')->middleware('permission:view contribution');
        Route::get('contribution/summary-download', [SummaryController::class, 'summaryDownload'])->name('contribution.summary.download')->middleware('permission:download contribution');

        // DTR Post: Deduction Salary
        Route::prefix('dtr-post-deduction-salary')->name('dtr-post-deduction-salary.')->group(function () {
            Route::get('list', [DtrPostDeductionSalaryController::class, 'list'])
                ->name('list')->middleware('permission:view dtr reports');
            Route::get('download', [DtrPostDeductionSalaryController::class, 'download'])
                ->name('download')->middleware('permission:download dtr reports');
        });

        // DTR Post: DTR Late Summary
        Route::prefix('dtr-post-dtr-late-summary')->name('dtr-post-dtr-late-summary.')->group(function () {
            Route::get('list', [DtrPostDtrLateSummaryController::class, 'list'])
                ->name('list')->middleware('permission:view dtr reports');
            Route::get('download', [DtrPostDtrLateSummaryController::class, 'download'])
                ->name('download')->middleware('permission:download dtr reports');
        });

        // DTR Post: Leave Credit
        Route::prefix('dtr-post-leave-credit')->name('dtr-post-leave-credit.')->group(function () {
            Route::get('list', [DtrPostLeaveCreditController::class, 'list'])
                ->name('list')->middleware('permission:view dtr reports');
            Route::get('download', [DtrPostLeaveCreditController::class, 'download'])
                ->name('download')->middleware('permission:download dtr reports');
        });

        // DTR Post: Overtime Salary
        Route::prefix('dtr-post-overtime-salary')->name('dtr-post-overtime-salary.')->group(function () {
            Route::get('list', [DtrPostOvertimeSalary::class, 'list'])
                ->name('list')->middleware('permission:view dtr reports');
            Route::get('download', [DtrPostOvertimeSalary::class, 'download'])
                ->name('download')->middleware('permission:download dtr reports');
        });

        // DTR Filling: lists
        Route::prefix('dtr-filling')->name('dtr-filling.')->middleware('permission:view dtr reports')->group(function () {
            Route::get('official-business/list', [DtrFillingOfficialBusiness::class, 'list'])->name('official-business.list');
            Route::get('overtime-request/list', [DtrFillingOvertimeRequestController::class, 'list'])->name('overtime-request.list');
            Route::get('leave/list', [DtrFillingLeaveController::class, 'list'])->name('leave.list');
            Route::get('overtime-claim/list', [DtrFillingOvertimeClaimController::class, 'list'])->name('overtime-claim.list');
            Route::get('travel-order/list', [DtrFillingTravelOrderController::class, 'list'])->name('travel-order.list');
        });

        // Employee reports
        Route::prefix('employee')->name('employee.')->middleware('permission:view employee reports')->group(function () {
            Route::get('information', [EmployeeInformationController::class, 'index'])->name('information');
            Route::get('information/list', [EmployeeInformationController::class, 'list'])->name('information.list');
            Route::get('information/download', [EmployeeInformationController::class, 'download'])->name('information.download')->middleware('permission:download employee reports');

            Route::get('birthday-of-the-month', [EmployeeBirthdayofTheMonthController::class, 'index'])->name('birthday');
            Route::get('birthday-of-the-month/list', [EmployeeBirthdayofTheMonthController::class, 'list'])->name('birthday.list');
            Route::get('birthday-of-the-month/download', [EmployeeBirthdayofTheMonthController::class, 'download'])->name('birthday.download')->middleware('permission:download employee reports');
        });

        // Keep your legacy view-only routes if needed (but ideally delete these)
        Route::get('DTRFilling/OfficialBusiness', [DtrFillingOfficialBusiness::class, 'index'])
            ->name('DTRFilling.OfficialBusiness')->middleware('permission:view dtr reports');
        Route::get('DTRFilling/leave', [DtrFillingLeaveController::class, 'index'])
            ->name('DTRFilling.leave')->middleware('permission:view dtr reports');
    });


// =========================================================
// TRANSACTIONS
// =========================================================
Route::prefix('transaction')
    ->name('transaction.')
    ->middleware(['auth'])
    ->group(function () {
{{  }}{{ ->middleware('permission:create users|assign roles') }}
        // -------------------
        // SCHEDULES
        // -------------------
        Route::prefix('schedule')->name('schedule.')->group(function () {

            // Schedule of Benefits
            Route::get('schedule_of_benefits', [ScheduleOfBenefits::class, 'index'])
                ->name('schedule_of_benefits.index')
                ->middleware('permission:view schedules');

            Route::get('schedule_of_benefits/load', [ScheduleOfBenefits::class, 'load'])
                ->name('schedule_of_benefits.load')->middleware('permission:view schedules');
            Route::get('schedule_of_benefits/options', [ScheduleOfBenefits::class, 'options'])
                ->name('schedule_of_benefits.options')->middleware('permission:view schedules');
            Route::post('schedule_of_benefits/add', [ScheduleOfBenefits::class, 'add'])
                ->name('schedule_of_benefits.add')->middleware('permission:edit schedules');
            Route::post('schedule_of_benefits/rate', [ScheduleOfBenefits::class, 'saveRate'])
                ->name('schedule_of_benefits.save-rate')->middleware('permission:edit schedules');
            Route::delete('schedule_of_benefits/delete/{id}', [ScheduleOfBenefits::class, 'destroyItem'])
                ->name('schedule_of_benefits.delete')->middleware('permission:edit schedules');

            // Schedule of Deductions
            Route::get('schedule_of_deductions', [ScheduleOfDeductions::class, 'index'])
                ->name('schedule_of_deductions.index')->middleware('permission:view schedules');
            Route::get('schedule_of_deductions/load', [ScheduleOfDeductions::class, 'load'])
                ->name('schedule_of_deductions.load')->middleware('permission:view schedules');
            Route::get('schedule_of_deductions/options', [ScheduleOfDeductions::class, 'options'])
                ->name('schedule_of_deductions.options')->middleware('permission:view schedules');
            Route::post('schedule_of_deductions/add', [ScheduleOfDeductions::class, 'add'])
                ->name('schedule_of_deductions.add')->middleware('permission:edit schedules');
            Route::post('schedule_of_deductions/rate', [ScheduleOfDeductions::class, 'saveRate'])
                ->name('schedule_of_deductions.save-rate')->middleware('permission:edit schedules');
            Route::delete('schedule_of_deductions/delete/{id}', [ScheduleOfDeductions::class, 'deleteRow'])
                ->name('schedule_of_deductions.delete')->middleware('permission:edit schedules');

            // DTR Monthly Schedule
            Route::get('dtr_monthly_schedule', [DtrMonthlyScheduleController::class, 'index'])
                ->name('dtr_monthly_schedule.index')->middleware('permission:view schedules');
            Route::get('dtr_monthly_schedule/load', [DtrMonthlyScheduleController::class, 'load'])
                ->name('dtr_monthly_schedule.load')->middleware('permission:view schedules');
            Route::get('dtr_monthly_schedule/employee-options', [DtrMonthlyScheduleController::class, 'employeeOptions'])
                ->name('dtr_monthly_schedule.employee-options')->middleware('permission:view schedules');
            Route::post('dtr_monthly_schedule/add-employee', [DtrMonthlyScheduleController::class, 'addEmployee'])
                ->name('dtr_monthly_schedule.add-employee')->middleware('permission:edit schedules');
            Route::get('dtr_monthly_schedule/schedule/load', [DtrMonthlyScheduleController::class, 'loadSchedule'])
                ->name('dtr_monthly_schedule.schedule.load')->middleware('permission:view schedules');
            Route::post('dtr_monthly_schedule/schedule/save', [DtrMonthlyScheduleController::class, 'saveSchedule'])
                ->name('dtr_monthly_schedule.schedule.save')->middleware('permission:edit schedules');
            Route::delete('dtr_monthly_schedule/delete/{empId}', [DtrMonthlyScheduleController::class, 'deleteEmployee'])
                ->name('dtr_monthly_schedule.delete-period')->middleware('permission:edit schedules');
        });

        // -------------------
        // DAILY TIME RECORD
        // -------------------
        Route::prefix('daily_time_record')->name('daily_time_record.')->group(function () {

            Route::get('dtr_record', [DtrRecordController::class, 'index'])
                ->name('dtr_record.index')->middleware('permission:view dtr');
            Route::get('dtr_record/load', [DtrRecordController::class, 'load'])
                ->name('dtr_record.load')->middleware('permission:view dtr');

            Route::get('dtr_record/monthly', [DtrRecordController::class, 'monthlyList'])
                ->name('monthly.list')->middleware('permission:view dtr');

            Route::post('dtr_record/import', [DtrRecordController::class, 'import'])
                ->name('dtr_record.import')->middleware('permission:edit dtr');
            Route::delete('dtr_record/delete', [DtrRecordController::class, 'deleteBatch'])
                ->name('dtr_record.delete')->middleware('permission:edit dtr');

            Route::get('late_record', [DtrLateRecordController::class, 'index'])
                ->name('late_record.index')->middleware('permission:view dtr');
            Route::get('late_record/load', [DtrLateRecordController::class, 'load'])
                ->name('late_record.load')->middleware('permission:view dtr');

            Route::get('overtime_record', [DtrOvertimeController::class, 'index'])
                ->name('overtime_record.index')->middleware('permission:view dtr');
            Route::get('overtime_record/load', [DtrOvertimeController::class, 'load'])
                ->name('overtime_record.load')->middleware('permission:view dtr');
        });

        // -------------------
        // DTR FILLING
        // -------------------
        Route::prefix('dtr_filling')->name('dtr_filling.')->middleware('permission:view dtr')->group(function () {
            Route::get('dtr_adjustment', [DtrAdjustmentController::class, 'index'])->name('dtr_adjustment.index');
            Route::get('dtr_adjustment/load', [DtrAdjustmentController::class, 'load'])->name('dtr_adjustment.load');
            Route::post('dtr_adjustment/store', [DtrAdjustmentController::class, 'store'])
                ->name('dtr_adjustment.store')->middleware('permission:edit dtr');
            Route::delete('dtr_adjustment/delete', [DtrAdjustmentController::class, 'deleteBatch'])
                ->name('dtr_adjustment.delete')->middleware('permission:edit dtr');

            Route::get('leave', [LeaveController::class, 'index'])->name('leave.index');
            Route::get('leave/load', [LeaveController::class, 'loadPending'])->name('leave.load');
            Route::get('leave/approved', [LeaveController::class, 'loadApproved'])->name('leave.approved');
            Route::get('leave/disapproved', [LeaveController::class, 'loadDisapproved'])->name('leave.disapproved');
            Route::post('leave/approve', [LeaveController::class, 'approve'])->name('leave.approve')->middleware('permission:edit dtr');
            Route::post('leave/disapprove', [LeaveController::class, 'disapprove'])->name('leave.disapprove')->middleware('permission:edit dtr');

            Route::get('ob_time', [ObTimeController::class, 'index'])->name('ob_time.index');
            Route::get('ob_time/load', [ObTimeController::class, 'load'])->name('ob_time.load');
            Route::post('ob_time/store', [ObTimeController::class, 'store'])->name('ob_time.store')->middleware('permission:edit dtr');
            Route::delete('ob_time/delete', [ObTimeController::class, 'deleteBatch'])->name('ob_time.delete')->middleware('permission:edit dtr');

            Route::get('overtime_claim', [OvertimeClaimController::class, 'index'])->name('overtime_claim.index');
            Route::get('overtime_claim/load', [OvertimeClaimController::class, 'load'])->name('overtime_claim.load');
            Route::get('overtime_claim/approved', [OvertimeClaimController::class, 'approved'])->name('overtime_claim.approved');
            Route::get('overtime_claim/disapproved', [OvertimeClaimController::class, 'disapproved'])->name('overtime_claim.disapproved');

            Route::get('overtime_request', [OvertimeRequestController::class, 'index'])->name('overtime_request.index');
            Route::get('overtime_request/load', [OvertimeRequestController::class, 'load'])->name('overtime_request.load');
            Route::get('overtime_request/approved', [OvertimeRequestController::class, 'approved'])->name('overtime_request.approved');

            Route::get('travel_order', [TravelOrderController::class, 'index'])->name('travel_order.index');
            Route::get('travel_order/load', [TravelOrderController::class, 'load'])->name('travel_order.load');
            Route::post('travel_order/store', [TravelOrderController::class, 'store'])->name('travel_order.store')->middleware('permission:edit dtr');
            Route::delete('travel_order/delete', [TravelOrderController::class, 'deleteBatch'])->name('travel_order.delete')->middleware('permission:edit dtr');
        });

        // -------------------
        // PAYROLL
        // -------------------
        Route::prefix('payroll')->name('payroll.')->middleware('permission:view payroll')->group(function () {
            Route::get('salary', [PayrollSalaryController::class, 'index'])->name('salary.index');
            Route::get('salary/load', [PayrollSalaryController::class, 'load'])->name('salary.load');
            Route::post('salary/store', [PayrollSalaryController::class, 'store'])->name('salary.store')->middleware('permission:edit payroll');
            Route::delete('salary/delete', [PayrollSalaryController::class, 'deleteBatch'])->name('salary.delete')->middleware('permission:edit payroll');
            Route::get('salary/download/{type}', [PayrollSalaryController::class, 'download'])->name('salary.download')->middleware('permission:download payroll');
            Route::get('salary/print', [PayrollSalaryController::class, 'print'])->name('salary.print')->middleware('permission:download payroll');

            Route::get('payroll_sheet', [PayrollSheetController::class, 'index'])->name('payroll_sheet.index');
            Route::get('payroll_sheet/load', [PayrollSheetController::class, 'load'])->name('payroll_sheet.load');
            Route::post('payroll_sheet/release', [PayrollSheetController::class, 'release'])->name('payroll_sheet.release')->middleware('permission:edit payroll');
            Route::get('payroll_sheet/download/{type}', [PayrollSheetController::class, 'download'])->name('payroll_sheet.download')->middleware('permission:download payroll');
            Route::get('payroll_sheet/print', [PayrollSheetController::class, 'print'])->name('payroll_sheet.print')->middleware('permission:download payroll');

            Route::get('other_benefits', [OtherBenefitsController::class, 'index'])->name('other_benefits.index');
            Route::get('other_benefits/load', [OtherBenefitsController::class, 'load'])->name('other_benefits.load');
            Route::post('other_benefits/store', [OtherBenefitsController::class, 'store'])->name('other_benefits.store')->middleware('permission:edit payroll');
            Route::get('other_benefits/download/{type}', [OtherBenefitsController::class, 'download'])->name('other_benefits.download')->middleware('permission:download payroll');
            Route::get('other_benefits/print', [OtherBenefitsController::class, 'print'])->name('other_benefits.print')->middleware('permission:download payroll');
        });

        // -------------------
        // LOAN & HOLIDAY
        // -------------------
        Route::prefix('loan')->name('loan.')->middleware('permission:view loans')->group(function () {
            Route::get('/', [LoanController::class, 'index'])->name('index');
            Route::get('load', [LoanController::class, 'load'])->name('load');
            Route::get('deductions', [LoanController::class, 'deductions'])->name('deductions');
            Route::get('employees', [LoanController::class, 'employees'])->name('employees');
            Route::post('store', [LoanController::class, 'store'])->name('store')->middleware('permission:edit loans');
        });

        Route::prefix('holiday')->name('holiday.')->middleware('permission:view holidays')->group(function () {
            Route::get('/', [HolidayController::class, 'index'])->name('index');
            Route::get('load', [HolidayController::class, 'load'])->name('load');
            Route::post('store', [HolidayController::class, 'store'])->name('store')->middleware('permission:edit holidays');
            Route::post('update', [HolidayController::class, 'update'])->name('update')->middleware('permission:edit holidays');
            Route::delete('delete', [HolidayController::class, 'delete'])->name('delete')->middleware('permission:edit holidays');
        });

        // -------------------
        // MEMBER OBLIGATORY DEDUCTION (resource routes)
        // -------------------
        Route::prefix('member_obligatory_deduction')->name('member_obligatory_deduction.')->middleware('permission:view contributions')->group(function () {
            Route::resource('pagibig_contribution', PagIbigContributionController::class);
            Route::resource('sss_new_contribution', SssNewContributionController::class);
            Route::resource('philhealth_contribution_new', PhilhealthContributionNewController::class);
            Route::resource('withholding_tax', WithHoldingTaxController::class);
        });

        // -------------------
        // EMPLOYEE TRANSACTIONS (resource routes)
        // -------------------
        Route::prefix('employee')->name('employee.')->middleware('permission:view employee transactions')->group(function () {
            Route::get('adjustment_benefits', [AdjustmentBenefitsController::class, 'index'])->name('adjustment_benefits.index');
            Route::get('adjustment_benefits/list', [AdjustmentBenefitsController::class, 'list'])->name('adjustment_benefits.list');

            Route::resource('benefits', BenefitsController::class);
            Route::resource('leave_credit', LeaveCreditController::class);
            Route::resource('resign', ResignController::class);
            Route::resource('adjustment_deduction', AdjustmentDeductionController::class);
            Route::resource('dtr_schedule', DtrScheduleController::class);
            Route::resource('obligatory_deduction', ObligatoryDeductionController::class);
            Route::resource('salary', SalaryController::class);
        });
    });


// =========================================================
// SETUP
// =========================================================
Route::prefix('setup')
    ->name('setup.')
    ->middleware(['auth'])
    ->group(function () {

        // ---- Roles/User Level ----
        Route::prefix('userLevel')->name('userlevel.')->group(function () {
            Route::get('/', [UserLevelController::class, 'index'])->name('index')->middleware('permission:view roles');
            Route::get('load-level', [UserLevelController::class, 'loadLevel'])->name('load-level')->middleware('permission:view roles');
            Route::post('create-level', [UserLevelController::class, 'createLevel'])->name('create-level')->middleware('permission:create roles');
            Route::put('update-level', [UserLevelController::class, 'updateLevel'])->name('update-level')->middleware('permission:edit roles');
            Route::post('delete-level', [UserLevelController::class, 'deleteLevel'])->name('delete-level')->middleware('permission:delete roles');

            Route::get('privileges/{role_id}', [UserLevelController::class, 'getPrivileges'])->name('privileges')->middleware('permission:assign permissions');
            Route::post('privileges/save', [UserLevelController::class, 'savePrivileges'])->name('privileges-save')->middleware('permission:assign permissions');
        });

        // ---- Users/Username ----
        Route::prefix('username')->name('username.')->group(function () {
            Route::get('/', [UsernameController::class, 'index'])->name('index')->middleware('permission:view users');
            Route::get('load-user', [UsernameController::class, 'loadUser'])->name('load-user')->middleware('permission:view users');

            Route::post('create-user', [UsernameController::class, 'createUser'])->name('create-user')->middleware('permission:create users|assign roles');
            Route::put('update-user', [UsernameController::class, 'updateUser'])->name('update-user')->middleware('permission:edit users|assign roles');
            Route::post('delete-user', [UsernameController::class, 'deleteUser'])->name('delete-user')->middleware('permission:delete users');
        });

        // ---- Benefits ----
        Route::prefix('benefits')->name('benefits.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [BenefitController::class, 'index'])->name('index');
            Route::get('load-benefit', [BenefitController::class, 'loadBenefit'])->name('load-benefit');
            Route::post('update-contribution', [BenefitController::class, 'updateContribution'])->name('update-contribution')->middleware('permission:edit setup');
            Route::post('create-benefit', [BenefitController::class, 'createBenefit'])->name('create-benefit')->middleware('permission:edit setup');
            Route::put('update-benefit', [BenefitController::class, 'updateBenefit'])->name('update-benefit')->middleware('permission:edit setup');
            Route::post('delete-benefit', [BenefitController::class, 'deleteBenefit'])->name('delete-benefit')->middleware('permission:edit setup');
        });

        // ---- Salary Grade ----
        Route::prefix('salarygrade')->name('salarygrade.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [SalaryGradeController::class, 'index'])->name('index');
            Route::get('load-salarygrade', [SalaryGradeController::class, 'loadSalaryGrade'])->name('load');
            Route::post('create-salarygrade', [SalaryGradeController::class, 'createSalaryGrade'])->name('create')->middleware('permission:edit setup');
            Route::put('update-salarygrade', [SalaryGradeController::class, 'updateSalaryGrade'])->name('update')->middleware('permission:edit setup');
            Route::post('delete-salarygrade', [SalaryGradeController::class, 'deleteSalaryGrade'])->name('delete')->middleware('permission:edit setup');
            Route::get('salarygrade-benefits/{id}', [SalaryGradeController::class, 'salaryGradeBenefits'])->name('benefits');
            Route::post('update-salarygrade-benefits', [SalaryGradeController::class, 'updateSalaryGradeBenefits'])->name('benefits.update')->middleware('permission:edit setup');
        });

        // ---- Deduction ----
        Route::prefix('deduction')->name('deduction.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [DeductionController::class, 'index'])->name('index');
            Route::get('load-deduction', [DeductionController::class, 'loadDeduction'])->name('load');

            Route::post('create-deduction', [DeductionController::class, 'createDeduction'])->name('create')->middleware('permission:edit setup');
            Route::put('update-deduction', [DeductionController::class, 'updateDeduction'])->name('update')->middleware('permission:edit setup');
            Route::post('delete-deduction', [DeductionController::class, 'deleteDeduction'])->name('delete')->middleware('permission:edit setup');

            // keep your extra endpoints grouped (still behind setup perms)
            Route::post('update-contribution-deduction', [DeductionController::class, 'updateContributionDeduction'])->name('update-contribution')->middleware('permission:edit setup');
            Route::post('create-load-deduction', [DeductionController::class, 'loadMonthlyShcedule'])->name('monthly.load')->middleware('permission:edit setup');
            Route::post('create-deduction-table', [DeductionController::class, 'createDeductionTable'])->name('table.create')->middleware('permission:edit setup');
            Route::post('update-deduction-table', [DeductionController::class, 'updateDeductionTable'])->name('table.update')->middleware('permission:edit setup');
            Route::post('delete-deduction-table', [DeductionController::class, 'deleteDeductionTable'])->name('table.delete')->middleware('permission:edit setup');

            Route::post('post-load-deduction-array', [DeductionController::class, 'getDeductionArrays'])->name('arrays')->middleware('permission:edit setup');
            Route::post('post-load-deduction-array-bracket', [DeductionController::class, 'postLoadDeductionArray'])->name('arrays.bracket')->middleware('permission:edit setup');

            Route::post('post-create-exemption-status', [DeductionController::class, 'addExemptionStatusTable'])->name('exemption.create')->middleware('permission:edit setup');
            Route::put('update-exemption-status', [DeductionController::class, 'putCreateExemptionStatus'])->name('exemption.update')->middleware('permission:edit setup');

            Route::post('create-bracket', [DeductionController::class, 'createBracketFunction'])->name('bracket.create')->middleware('permission:edit setup');
            Route::post('update-bracket', [DeductionController::class, 'updateBracket'])->name('bracket.update')->middleware('permission:edit setup');

            Route::post('update-salary', [DeductionController::class, 'updateSalary'])->name('salary.update')->middleware('permission:edit setup');
        });

        // ---- Employee ----
        Route::prefix('employee')->name('employee.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [EmployeeController::class, 'index'])->name('index');
            Route::get('load-employee-remark', [EmployeeController::class, 'loadEmployeeRemark'])->name('load-employee-remark');
            Route::get('load-employee', [EmployeeController::class, 'loadEmployee'])->name('load-employee');

            Route::get('profile/{id}', [EmployeeController::class, 'profile'])->name('profile');
            Route::get('edit/{id}', [EmployeeController::class, 'edit'])->name('edit');
            Route::delete('delete/{id}', [EmployeeController::class, 'destroy'])->name('delete')->middleware('permission:edit setup');

            Route::post('store', [EmployeeController::class, 'store'])->name('store')->middleware('permission:edit setup');
            Route::post('toggle-active/{id}', [EmployeeController::class, 'toggleActive'])->name('toggle-active')->middleware('permission:edit setup');

            Route::get('load-position', [EmployeeController::class, 'loadPosition'])->name('load-position');
            Route::get('load-department', [DepartmentController::class, 'loadDepartment'])->name('department-options');
            Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('branch-options');
        });

        // ---- Positions ----
        Route::prefix('positions')->name('positions.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [PositionController::class, 'index'])->name('index');
            Route::get('load-position', [PositionController::class, 'loadPosition'])->name('load');
            Route::post('create-position', [PositionController::class, 'createPosition'])->name('create')->middleware('permission:edit setup');
            Route::put('update-position', [PositionController::class, 'updatePosition'])->name('update')->middleware('permission:edit setup');
            Route::post('delete-position', [PositionController::class, 'deletePosition'])->name('delete')->middleware('permission:edit setup');
        });

        // ---- Attendance ----
        Route::prefix('attendance')->name('attendance.')->middleware('permission:view attendance')->group(function () {
            Route::get('/', [AttendanceController::class, 'index'])->name('index');
            Route::get('load-tardiness', [AttendanceController::class, 'loadTardiness'])->name('load-tardiness');

            Route::post('create-attendance-tardiness', [AttendanceController::class, 'createAttendance'])->name('create')->middleware('permission:edit attendance');
            Route::put('update-attendance-tardiness', [AttendanceController::class, 'updateAttendance'])->name('update')->middleware('permission:edit attendance');
            Route::post('delete-attendance-tardiness', [AttendanceController::class, 'deleteAttendance'])->name('delete')->middleware('permission:edit attendance');
        });

        // ---- Department ----
        Route::prefix('department')->name('department.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [DepartmentController::class, 'index'])->name('index');
            Route::get('load-department', [DepartmentController::class, 'loadDepartment'])->name('load');
            Route::post('create-department', [DepartmentController::class, 'createDepartment'])->name('create')->middleware('permission:edit setup');
            Route::put('update-department', [DepartmentController::class, 'updateDepartment'])->name('update')->middleware('permission:edit setup');
            Route::post('delete-department', [DepartmentController::class, 'deleteDepartment'])->name('delete')->middleware('permission:edit setup');
        });

        // ---- Branch ----
        Route::prefix('branch')->name('branch.')->middleware('permission:view setup')->group(function () {
            Route::get('/', [BranchController::class, 'index'])->name('index');
            Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('load');
            Route::post('create-branch', [BranchController::class, 'createBranch'])->name('create')->middleware('permission:edit setup');
            Route::put('update-branch', [BranchController::class, 'updateBranch'])->name('update')->middleware('permission:edit setup');
            Route::post('delete-branch', [BranchController::class, 'deleteBranch'])->name('delete')->middleware('permission:edit setup');
        });
    });