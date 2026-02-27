<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\Setup\PositionController;
use App\Http\Controllers\Pages\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Auth;


//setup
use App\Http\Controllers\Pages\Setup\DepartmentController;
use App\Http\Controllers\Pages\Setup\AttendanceController;
use App\Http\Controllers\Pages\Setup\DeductionController;
use App\Http\Controllers\Pages\Setup\EmployeeController;
use App\Http\Controllers\Pages\Setup\BenefitController;
use App\Http\Controllers\Pages\Setup\SalaryGradeController;
use App\Http\Controllers\Pages\Setup\UsernameController;
use App\Http\Controllers\Pages\Setup\UserLevelController;


// transactions
use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentBenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\AdjustmentDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\BenefitsController;
use App\Http\Controllers\Pages\Transactions\Employee\DtrScheduleController;
use App\Http\Controllers\Pages\Transactions\Employee\LeaveCreditController;
use App\Http\Controllers\Pages\Transactions\Employee\ObligatoryDeductionController;
use App\Http\Controllers\Pages\Transactions\Employee\ResignController;
use App\Http\Controllers\Pages\Transactions\Employee\SalaryController;

use App\Http\Controllers\Pages\Transactions\Schedules\DtrMonthlyScheduleController;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfBenefits;
use App\Http\Controllers\Pages\Transactions\Schedules\ScheduleOfDeductions;

use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PagIbigContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\PhilhealthContributionNewController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\SssNewContributionController;
use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction\WithHoldingTaxController;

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


// report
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

// test model
use App\Http\Controllers\TestModelController;
Route::get('model', [TestModelController::class, 'index']);

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'viewLogin'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('api-post-login');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('logout', [LoginController::class, 'logout'])->name('api-get-logout');
});




// Route::get('/dashboard', [DashboardController::class, 'index'])
//     ->name('dashboard');

Route::prefix('report')
->name('report.')
->group(function () {

    // =====================================================
    // PAYROLL
    // =====================================================
    Route::prefix('payroll')
    ->name('payroll.')
    ->group(function () {

        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::get('list', [PayrollController::class, 'list'])->name('list');
        Route::get('download', [PayrollController::class, 'download'])->name('download');
    });


    // =====================================================
    // PAYSLIP
    // =====================================================
    Route::prefix('payslip')
    ->name('payslip.')
    ->group(function () {

        Route::get('/', [PayslipController::class, 'index'])->name('index');
        Route::get('list', [PayslipController::class, 'list'])->name('list');
        Route::get('download', [PayslipController::class, 'download'])->name('download');
    });


    // =====================================================
    // CONTRIBUTION
    // =====================================================
    Route::prefix('contribution')
    ->name('contribution.')
    ->group(function () {

        // ========= CONTRIBUTION =========
        Route::get('contribution', [ContributionReportController::class, 'index'])->name('contribution');
        Route::get('list', [ContributionReportController::class, 'list'])->name('list');
        Route::get('download', [ContributionReportController::class, 'download'])->name('download');
        Route::get('summary-data', [ContributionReportController::class, 'summary'])->name('summary_data');

        // ========= SUMMARY =========
        Route::get('summary', [SummaryController::class, 'index'])->name('summary.index');
        Route::get('summary-download', [SummaryController::class, 'summaryDownload'])->name('summary.download');
    });


    // =====================================================
    // DTR POST
    // =====================================================
    Route::prefix('DTRPost')
    ->name('DTRPost.')
    ->group(function () {

        // ========= DEDUCTION SALARY =========
        Route::get('DeductionSalary', fn() => view('pages.report.DTRPost.DeductionSalary'))->name('DeductionSalary');
        Route::get('DeductionSalary/list', [DtrPostDeductionSalaryController::class, 'list'])->name('DeductionSalary.list');
        Route::get('DeductionSalary/download', [DtrPostDeductionSalaryController::class, 'download'])->name('DeductionSalary.download');

        // ========= DTR LATE SUMMARY =========
        Route::get('DTRLateSummary', [DtrPostDtrLateSummaryController::class, 'index'])->name('DTRLateSummary');
        Route::get('DTRLateSummary/list', [DtrPostDtrLateSummaryController::class, 'list'])->name('DTRLateSummary.list');
        Route::get('DTRLateSummary/download', [DtrPostDtrLateSummaryController::class, 'download'])->name('DTRLateSummary.download');

        // ========= LEAVE CREDIT =========
        Route::get('LeaveCredit', fn() => view('pages.report.DTRPost.LeaveCredit'))->name('LeaveCredit');
        Route::get('LeaveCredit/list', [DtrPostLeaveCreditController::class, 'list'])->name('LeaveCredit.list');
        Route::get('LeaveCredit/download', [DtrPostLeaveCreditController::class, 'download'])->name('LeaveCredit.download');

        // ========= OVERTIME SALARY =========
        Route::get('OvertimeSalary', fn() => view('pages.report.DTRPost.OvertimeSalary'))->name('OvertimeSalary');
        Route::get('OvertimeSalary/list', [DtrPostOvertimeSalary::class, 'list'])->name('OvertimeSalary.list');
        Route::get('OvertimeSalary/download', [DtrPostOvertimeSalary::class, 'download'])->name('OvertimeSalary.download');
    });


    // =====================================================
    // DTR FILLING
    // =====================================================
    Route::prefix('DTRFilling')
    ->name('DTRFilling.')
    ->group(function () {

        // ========= LEAVE =========
        Route::get('leave', [DtrFillingLeaveController::class, 'index'])->name('leave');
        Route::get('leave/list', [DtrPostLeaveCreditController::class, 'list'])->name('leave.list');

        // ========= OFFICIAL BUSINESS =========
        Route::get('OfficialBusiness', [DtrFillingOfficialBusiness::class, 'index'])->name('OfficialBusiness');
        Route::get('OfficialBusiness/list', [DtrFillingOfficialBusiness::class, 'list'])->name('OfficialBusiness.list');

        // ========= OVERTIME CLAIM =========
        Route::get('OverTimeClaim', fn() => view('pages.report.DTRFilling.OverTimeClaim'))->name('OverTimeClaim');
        Route::get('OverTimeClaim/list', [DtrFillingOvertimeClaimController::class, 'list'])->name('OverTimeClaim.list');

        // ========= OVERTIME REQUEST =========
        Route::get('OverTimeRequest', fn() => view('pages.report.DTRFilling.OverTimeRequest'))->name('OverTimeRequest');
        Route::get('OverTimeRequest/list', [DtrFillingOvertimeRequestController::class, 'list'])->name('OverTimeRequest.list');

        // ========= TRAVEL ORDER =========
        Route::get('TravelOrder', fn() => view('pages.report.DTRFilling.TravelOrder'))->name('TravelOrder');
        Route::get('TravelOrder/list', [DtrFillingTravelOrderController::class, 'list'])->name('TravelOrder.list');
    });


    // =====================================================
    // EMPLOYEE
    // =====================================================
    Route::prefix('employee')
    ->name('employee.')
    ->group(function () {

        // ========= INFORMATION =========
        Route::get('information', [EmployeeInformationController::class, 'index'])->name('information');
        Route::get('information/list', [EmployeeInformationController::class, 'list'])->name('information.list');
        Route::get('information/download', [EmployeeInformationController::class, 'download'])->name('information.download');

        // ========= BIRTHDAY =========
        Route::get('BirthdayOfTheMonth', [EmployeeBirthdayofTheMonthController::class, 'index'])->name('BirthdayOfTheMonth');
        Route::get('BirthdayOfTheMonth/list', [EmployeeBirthdayofTheMonthController::class, 'list'])->name('BirthdayOfTheMonth.list');
        Route::get('BirthdayOfTheMonth/download', [EmployeeBirthdayofTheMonthController::class, 'download'])->name('BirthdayOfTheMonth.download');

        // ========= DEDUCTION LEAVE =========
        Route::get('DeductionLeave', fn() => view('pages.report.employee.DeductionLeave'))->name('DeductionLeave');
    });


    // =====================================================
    // LEAVE CREDIT
    // =====================================================
    Route::prefix('LeaveCredit')
    ->name('LeaveCredit.')
    ->group(function () {

        Route::get('monitoring', fn() => view('pages.report.LeaveCredit.monitoring'))->name('monitoring');
        Route::get('individual', fn() => view('pages.report.LeaveCredit.individual'))->name('individual');
        Route::get('monthly', fn() => view('pages.report.LeaveCredit.monthly'))->name('monthly');
        Route::get('summary', fn() => view('pages.report.LeaveCredit.summary'))->name('summary');
    });


    // =====================================================
    // LOAN
    // =====================================================
    Route::prefix('loan')
    ->name('loan.')
    ->group(function () {

        Route::get('branch', fn() => view('pages.report.loan.branch'))->name('branch');
        Route::get('individual', fn() => view('pages.report.loan.individual'))->name('individual');
        Route::get('MonthlyPeriod', fn() => view('pages.report.loan.MonthlyPeriod'))->name('monthlyPeriod');
        Route::get('summary', fn() => view('pages.report.loan.summary'))->name('summary');
    });

});




Route::prefix('transaction')
    ->name('transaction.')
    ->group(function () {

        Route::prefix('schedule')
            ->name('schedule.')
            ->group(function () {

          // ===== Schedule of Benefits (custom endpoints FIRST) =====
          // Page route
                Route::resource('schedule_of_benefits', ScheduleOfBenefits::class)->only(['index'])
                ->middleware('permission:transched bensched');
                Route::get('schedule_of_benefits/load', [ScheduleOfBenefits::class, 'load'])->name('schedule_of_benefits.load')
                ->middleware('permission:transched bensched');
                Route::get('schedule_of_benefits/options', [ScheduleOfBenefits::class, 'options'])->name('schedule_of_benefits.options')
                ->middleware('permission:transched bensched upd');
                Route::post('schedule_of_benefits/add', [ScheduleOfBenefits::class, 'add'])->name('schedule_of_benefits.add')
                ->middleware('permission:transched bensched add');
                Route::post('schedule_of_benefits/rate', [ScheduleOfBenefits::class, 'saveRate'])->name('schedule_of_benefits.save-rate')
                ->middleware('permission:transched bensched upd');
                Route::delete('schedule_of_benefits/delete/{id}', [ScheduleOfBenefits::class, 'destroyItem'])->name('schedule_of_benefits.delete')
                ->middleware('permission:transched bensched del');

                // ===== Schedule of Deductions =====
                Route::get('jhdcuosdhfkjndkjdjf', [ScheduleOfDeductions::class, 'add'])
                ->middleware('permission:transched deducsched add');
                Route::get('schedule_of_deductions', [ScheduleOfDeductions::class, 'index'])
                ->middleware('permission:transched deducsched');
                Route::get('schedule_of_deductions/load', [ScheduleOfDeductions::class, 'load'])->name('schedule_of_deductions.load')
                ->middleware('permission:transched deducsched');
                Route::get('schedule_of_deductions/options', [ScheduleOfDeductions::class, 'options'])->name('schedule_of_deductions.options')
                ->middleware('permission:transched deducsched upd');
                Route::post('schedule_of_deductions/add', [ScheduleOfDeductions::class, 'add'])->name('schedule_of_deductions.add')
                ->middleware('permission:transched deducsched add');
                Route::post('schedule_of_deductions/rate', [ScheduleOfDeductions::class, 'saveRate'])->name('schedule_of_deductions.save-rate')
                ->middleware('permission:transched deducsched upd');
                Route::delete('schedule_of_deductions/delete/{id}', [ScheduleOfDeductions::class, 'deleteRow'])->name('schedule_of_deductions.delete')
                ->middleware('permission:transched deducsched del');

                // ===== Schedule of Monthly =====
                Route::get('kjdfdshfkdjf', [DtrMonthlyScheduleController::class, 'load']);
                Route::resource('dtr_monthly_schedule', DtrMonthlyScheduleController::class);
                Route::get('dtr_monthly_schedule/load', [DtrMonthlyScheduleController::class, 'load'])->name('dtr_monthly_schedule.load');
                Route::get('dtr_monthly_schedule/employee-options', [DtrMonthlyScheduleController::class, 'employeeOptions'])->name('dtr_monthly_schedule.employee-options');
                Route::post('dtr_monthly_schedule/add-employee', [DtrMonthlyScheduleController::class, 'addEmployee'])->name('dtr_monthly_schedule.add-employee');
                Route::get('dtr_monthly_schedule/schedule/load', [DtrMonthlyScheduleController::class, 'loadSchedule'])->name('dtr_monthly_schedule.schedule.load');
                Route::post('dtr_monthly_schedule/schedule/save', [DtrMonthlyScheduleController::class, 'saveSchedule'])->name('dtr_monthly_schedule.schedule.save');
                Route::delete('dtr_monthly_schedule/delete/{empId}', [DtrMonthlyScheduleController::class, 'deleteEmployee'])->name('dtr_monthly_schedule.delete-period');
            });

        Route::prefix('daily_time_record')
            ->name('daily_time_record.')
            ->group(function () {

                // ===== DTR RECORD =====
                Route::get('dtr_record', [DtrRecordController::class, 'index'])->name('index');
                Route::get('dtr_record/load', [DtrRecordController::class, 'load'])->name('load');
                Route::post('dtr_record/import', [DtrRecordController::class, 'import'])
                ->name('dtr_record.import');
                Route::delete('dtr_record/delete', [DtrRecordController::class, 'deleteBatch'])->name('delete');
                Route::get('dtr_record/monthly-list', [DtrRecordController::class, 'monthlyList'])->name('monthly.list');
                Route::post('dtr_record/evaluate', [DtrRecordController::class, 'evaluateAll'])->name('evaluate');
                Route::post('dtr_record/evaluate-monthly-all', [DtrRecordController::class, 'evaluateMonthlyAll'])->name('evaluate.monthly.all');
                Route::post('dtr_record/evaluate-one', [DtrRecordController::class, 'evaluateOne'])->name('evaluate.one');

                // ===== LATE RECORD =====
                Route::get('late_record', [DtrLateRecordController::class, 'index'])->name('late_record.index');
                Route::get('late_record/load', [DtrLateRecordController::class, 'load'])->name('late_record.load');

                // ===== DTR OVERTIME =====
                Route::get('overtime_record', [DtrOvertimeController::class, 'index'])->name('overtime_record.index');
                Route::get('overtime_record/load', [DtrOvertimeController::class, 'load'])->name('overtime_record.load');
                
                // ===== OVERTIME CLAIM =====
                Route::get('overtime_claim', [OvertimeClaimController::class, 'index'])->name('overtime_claim.index');
                Route::get('overtime_claim/load', [OvertimeClaimController::class, 'load'])->name('overtime_claim.load');
                Route::get('overtime_claim/approved', [OvertimeClaimController::class, 'approved'])->name('overtime_claim.approved');
                Route::get('overtime_claim/disapproved', [OvertimeClaimController::class, 'disapproved'])->name('overtime_claim.disapproved');
        
            });
            
                
      Route::prefix('dtr_filling')
        ->name('dtr_filling.')
        ->group(function () {
                
                    // ===== DTR ADJUSTMENT =====
                Route::get('dtr_adjustment', [DtrAdjustmentController::class, 'index'])->name('dtr_adjustment.index');
                Route::get('dtr_adjustment/load', [DtrAdjustmentController::class, 'load'])->name('dtr_adjustment.load');
                Route::post('dtr_adjustment/store', [DtrAdjustmentController::class, 'store'])->name('dtr_adjustment.store');
                Route::delete('dtr_adjustment/delete', [DtrAdjustmentController::class, 'deleteBatch'])->name('dtr_adjustment.delete');
                
                  // ===== DTR LEAVE =====
                Route::get('leave', [LeaveController::class, 'index'])->name('leave.index');
                Route::get('leave/load', [LeaveController::class, 'loadPending'])->name('leave.load');
                Route::get('leave/approved', [LeaveController::class, 'loadApproved'])->name('leave.approved');
                Route::get('leave/disapproved', [LeaveController::class, 'loadDisapproved'])->name('leave.disapproved');
                Route::post('leave/approve', [LeaveController::class, 'approve'])->name('leave.approve');
                Route::post('leave/disapprove', [LeaveController::class, 'disapprove'])->name('leave.disapprove');
                
                // ===== OB TIME =====
                Route::get('ob_time', [ObTimeController::class, 'index'])->name('ob_time.index');
                Route::get('ob_time/load', [ObTimeController::class, 'load'])->name('ob_time.load');
                Route::post('ob_time/store', [ObTimeController::class, 'store'])->name('ob_time.store');
                Route::delete('ob_time/delete', [ObTimeController::class, 'deleteBatch'])->name('ob_time.delete');
                
                   // ===== OVERTIME CLAIM =====
                Route::get('overtime_claim', [OvertimeClaimController::class, 'index'])->name('overtime_claim.index');
                Route::get('overtime_claim/load', [OvertimeClaimController::class, 'load'])->name('overtime_claim.load');
                Route::get('overtime_claim/approved', [OvertimeClaimController::class, 'approved'])->name('overtime_claim.approved');
                Route::get('overtime_claim/disapproved', [OvertimeClaimController::class, 'disapproved'])->name('overtime_claim.disapproved');
                
                  // ===== OVERTIME REQUEST =====
                Route::get('overtime_request', [OvertimeRequestController::class, 'index'])->name('overtime_request.index');
                Route::get('overtime_request/load', [OvertimeRequestController::class, 'load'])->name('overtime_request.load');
                Route::get('overtime_request/approved', [OvertimeRequestController::class, 'approved'])->name('overtime_request.approved');
                
                // ===== TRAVEL ORDER =====
                Route::get('travel_order', [TravelOrderController::class, 'index'])->name('travel_order.index');
                Route::get('travel_order/load', [TravelOrderController::class, 'load'])->name('travel_order.load');
                Route::post('travel_order/store', [TravelOrderController::class, 'store'])->name('travel_order.store');
                Route::delete('travel_order/delete', [TravelOrderController::class, 'deleteBatch'])->name('travel_order.delete');
            });
            
        Route::prefix('payroll')
        ->name('payroll.')
        ->group(function () {
                
                // ===== PAYROLL SALARY =====
                Route::get('salary', [PayrollSalaryController::class, 'index'])->name('salary.index');
                Route::get('salary/load', [PayrollSalaryController::class, 'load'])->name('salary.load');
                Route::post('salary/store', [PayrollSalaryController::class, 'store'])->name('salary.store');
                Route::delete('salary/delete', [PayrollSalaryController::class, 'deleteBatch'])->name('salary.delete');
                Route::get('salary/download/{type}', [PayrollSalaryController::class, 'download'])->name('salary.download');
                Route::get('salary/print', [PayrollSalaryController::class, 'print'])->name('salary.print');
                
                
                // ===== PAYROLL SHEET =====
                Route::get('payroll_sheet', [PayrollSheetController::class, 'index'])->name('payroll_sheet.index');
                Route::get('payroll_sheet/load', [PayrollSheetController::class, 'load'])->name('payroll_sheet.load');
                Route::post('payroll_sheet/release', [PayrollSheetController::class, 'release'])->name('payroll_sheet.release');
                Route::get('payroll_sheet/download/{type}', [PayrollSheetController::class, 'download'])->name('payroll_sheet.download');
                Route::get('payroll_sheet/print', [PayrollSheetController::class, 'print'])->name('payroll_sheet.print');
                
                

                // ===== OTHER BENEFITS =====
                Route::get('other_benefits', [OtherBenefitsController::class, 'index'])->name('other_benefits.index');
                Route::get('other_benefits/load', [OtherBenefitsController::class, 'load'])->name('other_benefits.load');
                Route::post('other_benefits/store', [OtherBenefitsController::class, 'store'])->name('other_benefits.store');
                Route::get('other_benefits/download/{type}', [OtherBenefitsController::class, 'download'])->name('other_benefits.download');
                Route::get('other_benefits/print', [OtherBenefitsController::class, 'print'])->name('other_benefits.print');
                
            
            });
      
               
        Route::prefix('loan')
        ->name('loan.')
        ->group(function () {
                 // ===== LOAN =====
                Route::get('/', [LoanController::class, 'index'])->name('index');
                Route::get('/load', [LoanController::class, 'load'])->name('load');
                Route::get('/deductions', [LoanController::class, 'deductions'])->name('deductions');
                Route::get('/employees', [LoanController::class, 'employees'])->name('employees');
                Route::post('/store', [LoanController::class, 'store'])->name('store');
        
            });
                
               
                
        Route::prefix('holiday')
        ->name('holiday.')
        ->group(function () {
                // ===== HOLIDAY =====
                Route::get('/', [HolidayController::class, 'index'])->name('index');
                Route::get('/load', [HolidayController::class, 'load'])->name('load');
                Route::post('/store', [HolidayController::class, 'store'])->name('store');
                Route::post('/update', [HolidayController::class, 'update'])->name('update');
                Route::delete('/delete', [HolidayController::class, 'delete'])->name('delete');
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
        Route::get('adjustment_benefits', [AdjustmentBenefitsController::class, 'index']);
        Route::get('adjustment_benefits/list', [AdjustmentBenefitsController::class, 'list'])->name('adjustment_benefits.list');

        Route::resource('benefits', BenefitsController::class);

        Route::resource('leave_credit', LeaveCreditController::class);

        Route::resource('resign', ResignController::class);

        Route::resource('adjustment_deduction', AdjustmentDeductionController::class);

        Route::resource('dtr_schedule', DtrScheduleController::class);

        Route::resource('obligatory_deduction', ObligatoryDeductionController::class);

        Route::resource('salary', SalaryController::class);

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


Route::prefix('setup/benefits')->group(function () {

Route::get('/', [BenefitController::class, 'index'])->name('setup.benefits.index')->middleware('permission:view benefit');

    Route::get('load-benefit', [BenefitController::class, 'loadBenefit'])->name('setup.compensation.load-benefit');

    Route::post('update-contribution', [BenefitController::class, 'updateContribution'])->name('setup.compensation.update-contribution')->middleware('permission:check-uncheck contribution');

    Route::post('create-benefit', [BenefitController::class, 'createBenefit'])->name('setup.compensation.create-benefit')->middleware('permission:create benefit');

    Route::put('update-benefit', [BenefitController::class, 'updateBenefit'])->name('setup.compensation.update-benefit')->middleware('permission:update benefit');

    Route::post('delete-benefit', [BenefitController::class, 'deleteBenefit'])->name('setup.compensation.delete-benefit')->middleware('permission:delete benefit');

});

Route::prefix('setup/userLevel')->group(function () {

    Route::get('/', [UserLevelController::class, 'index'])
        ->name('setup.userlevel.index')->middleware('permission:view roles');

    Route::get('load-level', [UserLevelController::class, 'loadLevel'])
        ->name('setup.userlevel.load-level')->middleware('permission:view roles');

    Route::post('create-level', [UserLevelController::class, 'createLevel'])
        ->name('setup.userlevel.create-level')->middleware('permission:create roles');

    Route::put('update-level', [UserLevelController::class, 'updateLevel'])
        ->name('setup.userlevel.update-level')->middleware('permission:edit roles');

    Route::post('delete-level', [UserLevelController::class, 'deleteLevel'])
        ->name('setup.userlevel.delete-level')->middleware('permission:delete roles');


    // Privileges
    Route::get('privileges/{levid}', [UserLevelController::class, 'getPrivileges'])
        ->name('setup.userlevel.privileges')->middleware('permission:assign permissions');

    Route::post('privileges/save', [UserLevelController::class, 'savePrivileges'])
        ->name('setup.userlevel.privileges-save')->middleware('permission:assign permissions');
});





Route::prefix('setup/username')->group(function () {
    Route::get('/', [UsernameController::class, 'index'])->name('setup.username.index')->middleware('permission:view users');

    Route::get('load-user', [UsernameController::class, 'loadUser'])->name('setup.username.load-user')->middleware('permission:view users');

    Route::post('create-user', [UsernameController::class, 'createUser'])->name('setup.username.create-user')->middleware('permission:create users|assign roles');

    Route::put('update-user', [UsernameController::class, 'updateUser'])->name('setup.username.update-user')->middleware('permission:edit users|assign roles');

    Route::post('delete-user', [UsernameController::class, 'deleteUser'])->name('setup.username.delete-user')->middleware('permission:delete users');
});


Route::prefix('setup/salarygrade')->group(function () {

    Route::get('/', [SalaryGradeController::class, 'index'])->name('setup.salarygrade.index');
    Route::get('load-salarygrade', [SalaryGradeController::class, 'loadSalaryGrade'])->name('setup.compensation.load-salarygrade');
    Route::post('create-salarygrade', [SalaryGradeController::class, 'createSalaryGrade'])->name('setup.compensation.create-salarygrade');
    Route::put('update-salarygrade', [SalaryGradeController::class, 'updateSalaryGrade'])->name('setup.compensation.update-salarygrade');
    Route::post('delete-salarygrade', [SalaryGradeController::class, 'deleteSalaryGrade'])->name('setup.compensation.delete-salarygrade');
    Route::get('salarygrade-benefits/{id}', [SalaryGradeController::class, 'salaryGradeBenefits'])->name('setup.compensation.salarygrade-benefits');
    Route::post('update-salarygrade-benefits', [SalaryGradeController::class, 'updateSalaryGradeBenefits'])->name('setup.compensation.update-salarygrade-benefits');
});



Route::prefix('setup/deduction')->group(function () {
    Route::get('/', [DeductionController::class, 'index'])->name('setup.deduction.index');
    Route::get('load-deduction', [DeductionController::class, 'loadDeduction'])->name('setup.deduction.load-deduction');

    Route::post('create-deduction', [DeductionController::class, 'createDeduction'])->name('setup.deduction.create-deduction');
    Route::put('update-deduction', [DeductionController::class, 'updateDeduction'])->name('setup.deduction.update-deduction');

    // ✅ NEW (for delete button in main table)
    Route::post('delete-deduction', [DeductionController::class, 'deleteDeduction'])->name('setup.deduction.delete-deduction');

    // checkboxes
    Route::post('update-contribution-deduction', [DeductionController::class, 'updateContributionDeduction'])
        ->name('setup.compensation.update-contribution-deduction');

    // monthly contribution table
    Route::post('create-load-deduction', [DeductionController::class, 'loadMonthlyShcedule'])
        ->name('setup.compensation.create-load-deduction');

    Route::post('create-deduction-table', [DeductionController::class, 'createDeductionTable'])
        ->name('setup.compensation.create-deduction-table');

    Route::post('update-deduction-table', [DeductionController::class, 'updateDeductionTable'])
        ->name('setup.deduction.update-deduction-table');

    Route::post('delete-deduction-table', [DeductionController::class, 'deleteDeductionTable'])
        ->name('setup.deduction.delete-deduction-table');

    // tax tables
    Route::post('post-load-deduction-array', [DeductionController::class, 'getDeductionArrays'])
        ->name('setup.compensation.post-load-deduction-array');

    Route::post('post-load-deduction-array-bracket', [DeductionController::class, 'postLoadDeductionArray'])
        ->name('setup.compensation.post-load-deduction-array-bracket');

    Route::post('post-create-exemption-status', [DeductionController::class, 'addExemptionStatusTable'])
        ->name('setup.compensation.post-create-exemption-status');

    Route::put('update-exemption-status', [DeductionController::class, 'putCreateExemptionStatus'])
        ->name('setup.compensation.update-exemption-status');

    Route::post('create-bracket', [DeductionController::class, 'createBracketFunction'])
        ->name('setup.compensation.create-bracket');

    Route::post('update-bracket', [DeductionController::class, 'updateBracket'])
        ->name('setup.compensation.update-bracket');

    Route::post('update-salary', [DeductionController::class, 'updateSalary'])
        ->name('setup.compensation.update-salary');
});




Route::prefix('setup/employee')->group(function () {

    Route::get('/', [EmployeeController::class, 'index'])->name('setup.employee.index');
    Route::get('load-employee-remark', [EmployeeController::class, 'loadEmployeeRemark'])->name('setup.employee.load-employee-remark');
    Route::get('load-employee', [EmployeeController::class, 'loadEmployee'])->name('setup.employee.load-employee');

    Route::get('profile/{id}', [EmployeeController::class, 'profile'])->name('setup.employee.profile');
    Route::get('edit/{id}', [EmployeeController::class, 'edit'])->name('setup.employee.edit');
    Route::delete('delete/{id}', [EmployeeController::class, 'destroy'])->name('setup.employee.delete');

    Route::post('store', [EmployeeController::class, 'store'])->name('setup.employee.store');


    Route::get('load-department', [DepartmentController::class, 'loadDepartment'])->name('setup.department.load');
    Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('setup.branch.load');

    Route::post('toggle-active/{id}', [EmployeeController::class, 'toggleActive'])->name('setup.employee.toggle-active');

    Route::get('load-position', [EmployeeController::class, 'loadPosition']) ->name('setup.employee.load-position');
});






Route::prefix('setup/positions')->group(function () {
    Route::get('/', [PositionController::class, 'index'])->name('setup.positions.index');
    Route::get('load-position', [PositionController::class, 'loadPosition'])->name('setup.positions.load-position');
    Route::post('create-position', [PositionController::class, 'createPosition'])->name('setup.positions.create-position');
    Route::put('update-position', [PositionController::class, 'updatePosition'])->name('setup.positions.update-position');
    Route::post('delete-position', [PositionController::class, 'deletePosition'])->name('setup.positions.delete-position');


});



Route::prefix('setup/attendance')->group(function () {
    Route::get('/', [AttendanceController::class, 'index'])->name('setup.attendance.index');
        Route::get('load-tardiness', [AttendanceController::class, 'loadTardiness'])->name('setup.attendance.load-tardiness')->middleware('permission:view attendance');

        Route::post('create-attendance-tardiness', [AttendanceController::class, 'createAttendance'])->name('setup.attendance.create-attendance-tardiness')->middleware('permission:create attendance');

        Route::put('update-attendance-tardiness', [AttendanceController::class, 'updateAttendance'])->name('setup.attendance.update-attendance-tardiness')->middleware('permission:update attendance');


        Route::get('load-deduction', [DeductionController::class, 'loadDeduction'])->name('setup.compensation.load-deduction');
        Route::post('create-deduction', [DeductionController::class, 'createDeduction'])->name('compensation.create-deduction');
        Route::put('update-deduction', [DeductionController::class, 'updateDeduction'])->name('compensation.update-deduction');
        Route::post('update-contribution-deduction', [DeductionController::class, 'updateContributionDeduction'])->name('compensation.update-contribution-deduction');
        Route::post('delete-attendance-tardiness', [AttendanceController::class, 'deleteAttendance'])->name('setup.attendance.delete-attendance-tardiness');


});


Route::prefix('setup/department')->group(function () {
    Route::get('/', [DepartmentController::class, 'index'])->name('setup.department.index');
    Route::get('load-department', [DepartmentController::class, 'loadDepartment'])->name('setup.department.load-department');
    Route::post('create-department', [DepartmentController::class, 'createDepartment'])->name('setup.department.create-department');
    Route::put('update-department', [DepartmentController::class, 'updateDepartment'])->name('setup.department.update-department');
    Route::post('delete-department', [DepartmentController::class, 'deleteDepartment'])
    ->name('setup.department.delete-department');

});


Route::prefix('setup/branch')->group(function () {
    Route::get('/', [BranchController::class, 'index'])->name('setup.branch.index'); // Branch page
    Route::get('load-branch', [BranchController::class, 'loadBranch'])->name('setup.branch.load-branch');
    Route::post('create-branch', [BranchController::class, 'createBranch'])->name('setup.branch.create-branch');
    Route::put('update-branch', [BranchController::class, 'updateBranch'])->name('setup.branch.update-branch');
    Route::post('delete-branch', [BranchController::class, 'deleteBranch']) ->name('setup.branch.delete-branch');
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
