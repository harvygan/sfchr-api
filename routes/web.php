<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Controllers\Pages\Setup\AccountController;
use App\Http\Controllers\Pages\Setup\PositionController;
use App\Http\Controllers\Pages\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\PublicMobileAppDownloadController;

use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\BackOfficeNotificationStatusController;

//setup
use App\Http\Controllers\Pages\Setup\DepartmentController;
use App\Http\Controllers\Pages\Setup\ApproverSetupController;
use App\Http\Controllers\Approval\DepartmentApproverPreviewController;
use App\Http\Controllers\Pages\Setup\AttendanceController;
use App\Http\Controllers\Pages\Setup\DeductionController;
use App\Http\Controllers\Pages\Setup\EmployeeController;
use App\Http\Controllers\Pages\Setup\BenefitController;
use App\Http\Controllers\Pages\Setup\CompanyIssuedItemController;
use App\Http\Controllers\Pages\Setup\MemoController;
use App\Http\Controllers\Pages\Setup\MemoOffenseCategoryController;
use App\Http\Controllers\Pages\Setup\MemoSeverityLevelController;
use App\Http\Controllers\Pages\Setup\AnnouncementController;
use App\Http\Controllers\Pages\Setup\EventController;
use App\Http\Controllers\Pages\Setup\SalaryGradeController;
use App\Http\Controllers\Pages\Setup\UsernameController;
use App\Http\Controllers\Pages\Setup\UserLevelController;
use App\Http\Controllers\Pages\Setup\LeaveCreditPolicyController;
use App\Http\Controllers\Pages\Setup\LeaveCreditPolicyOverrideController;
use App\Http\Controllers\Pages\Setup\LeaveCreditYearInitializationController;
use App\Http\Controllers\Pages\Setup\LeaveCreditAdjustmentController;
use App\Http\Controllers\Pages\Setup\RetentionPercentagePolicyController;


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

use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction;

use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrLateRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrOvertimeController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrMonitoringController;


use App\Http\Controllers\Pages\Transactions\DtrFilling\DtrAdjustmentController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeClaimController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeRequestController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\ServiceChargeFilingController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\TravelOrderController;

use App\Http\Controllers\Pages\Transactions\Payroll\PayrollSalaryController;
use App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController;
use App\Http\Controllers\Pages\Transactions\Payroll\OtherBenefitsController;

use App\Http\Controllers\Pages\Transactions\CompanyIssuedItemTransactionController;
use App\Http\Controllers\Pages\Transactions\LoanController;
use App\Http\Controllers\Pages\Transactions\CompanyLoanController;
use App\Http\Controllers\Pages\Transactions\CashAdvanceController;
use App\Http\Controllers\Pages\Transactions\RetentionRequestController;
use App\Http\Controllers\Pages\Transactions\GovernmentLoanController;
use App\Http\Controllers\Pages\Transactions\RetentionWithdrawalController;
use App\Http\Controllers\Pages\Transactions\TravelPassController;
use App\Http\Controllers\Pages\Transactions\OvertimePrintController;
use App\Http\Controllers\Pages\Transactions\HolidayController;


// report
use App\Http\Controllers\Pages\Report\PayrollController;
use App\Http\Controllers\Pages\Report\PayrollComplianceExportController;
use App\Http\Controllers\Pages\Report\PayslipController;
use App\Http\Controllers\Pages\Report\RetentionReportController;
use App\Http\Controllers\Pages\Report\ReportExportSettingsController;
use App\Http\Controllers\Pages\Report\CashAdvanceReportController;
use App\Http\Controllers\Pages\Report\CompanyLoanReportController;
use App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController;
use App\Http\Controllers\Employee_Pages\OperationsManagerRetentionWithdrawalApprovalController;

use App\Http\Controllers\Pages\Report\contribution\ContributionReportController;
use App\Http\Controllers\Pages\Report\contribution\SummaryController;

use App\Http\Controllers\Pages\Report\DtrPost\DtrPostDeductionSalaryController;
use App\Http\Controllers\Pages\Report\DtrPost\DtrPostDtrLateSummaryController;
use App\Http\Controllers\Pages\Report\DtrPost\DtrPostOvertimeSalary;
use App\Http\Controllers\Pages\Report\DtrPost\DtrPostLeaveCreditController;

use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingLeaveController;
use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingOvertimeClaimController;
use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingTravelOrderController;
use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingOfficialBusiness;
use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingOvertimeRequestController;

use App\Http\Controllers\Pages\Report\ReportActivityLogsController;

//FOR EMPLOYEE LIST MODAL
use App\Http\Controllers\Pages\Report\employee\ReportEmployeeController;

use App\Http\Controllers\Pages\Report\employee\EmployeeBirthdayofTheMonthController;
use App\Http\Controllers\Pages\Report\employee\EmployeeInformationController;
use App\Http\Controllers\Pages\Report\employee\DeductionLeaveController;

use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditIndividual;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonitoring;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonthly;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonetizationHistory;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditSummary;

use App\Http\Controllers\Pages\Report\loan\ReportBranchController;
use App\Http\Controllers\Pages\Report\loan\IndividualController;
use App\Http\Controllers\Pages\Report\loan\MonthlyPeriodController;
use App\Http\Controllers\Pages\Report\loan\ReportSummaryController;
use App\Http\Controllers\Pages\Transactions\EmployeeAccountChargeController;
use App\Http\Controllers\Pages\Transactions\GeneralChargeAuthorizationController;

//EMPLOYEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEE
use App\Http\Controllers\Employee_Pages\EmployeeLeaveController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelPassController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelPassApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelOrderApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeLeaveApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeMyDTRController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeePayslipController;
use App\Http\Controllers\Employee_Pages\EmployeeDashboardController;
use App\Http\Controllers\Employee_Pages\EmployeeIssuedItemsController;
use App\Http\Controllers\Employee_Pages\EmployeeAnnouncementController;
use App\Http\Controllers\Employee_Pages\EmployeeMemoController;
use App\Http\Controllers\Employee_Pages\EmployeeAccountRestrictionController;
use App\Http\Controllers\Employee_Pages\EmployeeCashAdvanceController;
use App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanController;
use App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeProfileController;
use App\Http\Controllers\Employee_Pages\EmployeePayablesController;
use App\Http\Controllers\Employee_Pages\EmployeeRetentionController;
use App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController;
use App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController;
use App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController;
use App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeServiceChargeApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeServiceChargeFilingController;
use App\Http\Controllers\Employee_Pages\OperationsManagerRetentionApprovalController;
use App\Http\Controllers\Employee_Pages\OperationsManagerCashAdvanceApprovalController;

// test model
use App\Http\Controllers\TestModelController;
Route::get('model', [TestModelController::class, 'index']);

Route::get('/app-download', [PublicMobileAppDownloadController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('public.mobile-app-download.show');
Route::get('/app-download/download', [PublicMobileAppDownloadController::class, 'start'])
    ->middleware('throttle:10,1')
    ->name('public.mobile-app-download.start');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'viewLogin'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('api-post-login');
});

Route::middleware(['auth', 'backoffice.notifications.read', 'activity.page.view'])->group(function () {
    Route::post('approval/department-approver-preview', DepartmentApproverPreviewController::class)
        ->name('approval.department-approver-preview');
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('backoffice.context')
        ->name('dashboard');
    Route::post('logout', [LoginController::class, 'logout'])->name('api-get-logout');


    Route::post('change-password', [ChangePasswordController::class, 'update'])
        ->name('change-password.update');

    Route::get('notification-status/overtime-request', [BackOfficeNotificationStatusController::class, 'overtimeRequest'])
        ->middleware('backoffice.context')
        ->name('backoffice.notifications.overtime-request');

    Route::get('notification-status', [BackOfficeNotificationStatusController::class, 'backOfficeStatus'])
        ->middleware('backoffice.context')
        ->name('backoffice.notifications.status');

    Route::post('notification-status/cash-advance-additional/read', [BackOfficeNotificationStatusController::class, 'markCashAdvanceAdditionalRead'])
        ->middleware('backoffice.context')
        ->name('backoffice.notifications.cash-advance-additional.read');

    Route::post('notification-status/company-loan-additional/read', [BackOfficeNotificationStatusController::class, 'markCompanyLoanAdditionalRead'])
        ->middleware('backoffice.context')
        ->name('backoffice.notifications.company-loan-additional.read');

Route::prefix('employee_page')
    ->name('employee_page.')
    ->middleware('employee.context')
    ->group(function () {

    Route::get('account-restricted', [EmployeeAccountRestrictionController::class, 'index'])->name('account-restricted');

    Route::get('notification-status', [BackOfficeNotificationStatusController::class, 'employeeStatus'])
        ->name('notifications.status');

    Route::prefix('memos')
            ->name('memos.')
            ->controller(EmployeeMemoController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/list', 'list')->name('list');
                Route::post('/respond', 'respond')->name('respond');
                Route::post('/acknowledge', 'acknowledge')->name('acknowledge');
                Route::get('/popup', 'popup')->name('popup');
                Route::get('/{memo}/attachments/{attachment}', 'attachment')
                    ->whereNumber(['memo', 'attachment'])
                    ->name('attachment');
                Route::get('/{memo}/response-attachments/{attachment}', 'responseAttachment')
                    ->whereNumber(['memo', 'attachment'])
                    ->name('response-attachment');
            });

    Route::prefix('profile')
        ->name('profile.')
        ->controller(EmployeeProfileController::class)
        ->group(function () {
            Route::post('/photo', 'updatePhoto')->name('photo.update');
        });

    Route::middleware('employee.account.access')->group(function () {

    Route::get('dashboard', [EmployeeDashboardController::class, 'index'])->name('dashboard');

    Route::prefix('announcements')
        ->name('announcements.')
        ->controller(EmployeeAnnouncementController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/list', 'list')->name('list');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{announcement}/attachments/{attachment}', 'attachment')
                ->whereNumber(['announcement', 'attachment'])
                ->name('attachment');
        });

    Route::prefix('issued-items')
            ->name('employee_issued_items.')
            ->controller(EmployeeIssuedItemsController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/list', 'list')->name('list');
                Route::get('/items', 'items')->name('items');
            });

    Route::prefix('employee-pay-slip')
            ->name('employee_pay_slip.')
            ->controller(EmployeePayslipController::class)
            ->middleware('permission:employee payslip.view')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/periods', 'periods')->name('periods');
                Route::get('/runs', 'runs')->name('runs');
                Route::get('/show', 'show')->name('show');
            });

        Route::prefix('filling')
            ->name('filling.')
            ->group(function () {

                 Route::prefix('leave')
                    ->name('leave.')
                    ->controller(EmployeeLeaveController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:view employee leave');

                        Route::get('/list', 'list')
                            ->name('list')
                            ->middleware('permission:view employee leave');

                        Route::get('/balance', 'balance')
                            ->name('balance')
                            ->middleware('permission:view employee leave');

                        Route::get('/proposal', 'proposal')
                            ->name('proposal')
                            ->middleware('permission:view employee leave');

                        Route::get('/employees', 'employees')
                            ->name('employees')
                            ->middleware('permission:create employee leave|edit employee leave');

                        Route::post('/store', 'store')
                            ->name('store')
                            ->middleware('permission:create employee leave');

                        Route::get('/{leave}/dtr-form', 'dtrForm')
                            ->name('dtr-form')
                            ->middleware('permission:set leave dtr');

                        Route::post('/{leave}/dtr-save', 'saveDtr')
                            ->name('dtr-save')
                            ->middleware('permission:set leave dtr');

                        Route::get('/{leave}/print', 'print')
                            ->name('print')
                            ->middleware('permission:employee leave print');

                        Route::get('/{leave}/details', 'details')
                            ->name('details')
                            ->middleware('permission:view employee leave');

                        Route::get('/{leave}', 'show')
                            ->name('show')
                            ->middleware('permission:edit employee leave');

                        Route::put('/{leave}', 'update')
                            ->name('update')
                            ->middleware('permission:edit employee leave');

                        Route::delete('/{leave}', 'destroy')
                            ->name('destroy')
                            ->middleware('permission:delete employee leave');
                    });

                Route::prefix('travel_pass')
                    ->name('travel_pass.')
                    ->middleware('permission:employee travel pass filing')
                    ->controller(EmployeeTravelPassController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/{id}/print', 'print')->whereNumber('id')->middleware('permission:employee travel pass print')->name('print');
                        Route::get('/{id}/download', 'download')->whereNumber('id')->middleware('permission:employee travel pass print')->name('download');
                    });

                Route::prefix('travel_order')
                    ->name('travel_order.')
                    ->middleware('permission:employee filling travel order')
                    ->controller(EmployeeTravelOrderController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');

                        Route::get('/list', 'list')->name('list');

                        Route::get('/employees', 'employees')->name('employees');

                        Route::get('/show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show');

                        Route::post('/store', 'store')->name('store');

                        Route::delete('/delete/{id}', 'destroy')
                            ->whereNumber('id')
                            ->name('destroy');

                        Route::get('/{id}/itineraries', 'itineraries')
                            ->whereNumber('id')
                            ->name('itineraries');

                        Route::post('/{id}/itineraries', 'storeItinerary')
                            ->whereNumber('id')
                            ->name('itineraries.store');

                        Route::delete('/{id}/itineraries/{itineraryId}', 'destroyItinerary')
                            ->whereNumber('id')
                            ->whereNumber('itineraryId')
                            ->name('itineraries.destroy');

                        Route::get('/{id}/print', 'print')
                            ->whereNumber('id')
                            ->name('print');
                    });


                Route::prefix('official_business')
                    ->name('official_business.')
                    ->controller(EmployeeOfficialBusinessController::class)
                    ->middleware(['auth'])
                    ->group(function () {
                        Route::get('index', 'index')
                            ->name('index')
                            ->middleware('permission:view employee official business');

                        Route::get('list', 'list')
                            ->name('list')
                            ->middleware('permission:view employee official business');

                        Route::get('employees', 'employees')
                            ->name('employees')
                            ->middleware('permission:view employee official business');

                        Route::get('show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:view employee official business');

                        Route::get('{id}/print', 'print')
                            ->whereNumber('id')
                            ->name('print')
                            ->middleware('permission:employee official business print');

                        Route::post('store', 'store')
                            ->name('store')
                            ->middleware('permission:employee filling official business');

                        Route::delete('delete/{id}', 'delete')
                            ->whereNumber('id')
                            ->name('delete')
                            ->middleware('permission:employee filling official business');
                    });

                Route::prefix('overtime_request')
                    ->name('overtime_request.')
                    ->controller(EmployeeOvertimeRequestController::class)
                    ->group(function () {
                        Route::get('index', 'index')
                            ->name('index')
                            ->middleware('permission:view employee overtime request');

                        Route::get('list', 'list')
                            ->name('list')
                            ->middleware('permission:view employee overtime request');

                        Route::get('show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:view employee overtime request');

                        Route::get('employees', 'employees')
                            ->name('employees')
                            ->middleware('permission:view employee overtime request');

                        Route::post('store', 'store')
                            ->name('store')
                            ->middleware('permission:employee filling overtime request');

                        Route::delete('delete/{id}', 'destroy')
                            ->whereNumber('id')
                            ->name('delete')
                            ->middleware('permission:employee filling overtime request');

                        Route::get('{id}/print', [OvertimePrintController::class, 'ownRequestPrint'])
                            ->whereNumber('id')
                            ->name('print')
                            ->middleware('permission:employee overtime request print');
                    });

                Route::prefix('overtime_claim')
                    ->name('overtime_claim.')
                    ->controller(EmployeeOvertimeClaimController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:view employee overtime claim')
                            ->name('index');

                        Route::get('/list', 'list')
                            ->middleware('permission:view employee overtime claim')
                            ->name('list');

                        Route::get('/{id}/modal', 'showClaimModal')
                            ->whereNumber('id')
                            ->middleware('permission:view employee overtime claim')
                            ->name('modal');

                        Route::post('/{id}/claim', 'claimOvertime')
                            ->whereNumber('id')
                            ->middleware('permission:claim employee overtime claim')
                            ->name('claim');

                        Route::delete('/{id}', 'destroy')
                            ->whereNumber('id')
                            ->middleware('permission:delete employee overtime claim')
                            ->name('destroy');

                        Route::get('/{id}/print', [OvertimePrintController::class, 'ownClaimPrint'])
                            ->whereNumber('id')
                            ->middleware('permission:employee overtime claim print')
                            ->name('print');
                    });

                Route::prefix('cash_advance')
                    ->name('cash_advance.')
                    ->middleware('permission:view employee cash advance')
                    ->controller(EmployeeCashAdvanceController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/create', 'create')->middleware('permission:employee cash advance filing')->name('create');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/employees', 'employees')->middleware('permission:employee cash advance filing')->name('employees');
                        Route::post('/store', 'store')->middleware('permission:employee cash advance filing')->name('store');
                        Route::get('/term-options', 'payableTermOptions')->middleware('permission:employee cash advance filing')->name('term_options');
                        Route::get('/{id}/letter', 'letter')->whereNumber('id')->name('letter');
                        Route::get('/{id}/additional-deduction-cutoffs', 'additionalDeductionCutoffs')->whereNumber('id')->middleware('permission:employee cash advance additional deduction request')->name('additional_deduction_cutoffs');
                        Route::post('/{id}/additional-deduction', 'requestAdditionalDeduction')->whereNumber('id')->middleware('permission:employee cash advance additional deduction request')->name('additional_deduction');
                        Route::get('/{id}/print', 'print')
                            ->whereNumber('id')
                            ->middleware('permission:employee cash advance print')
                            ->name('print');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                        Route::get('/{id}/history', 'history')->whereNumber('id')->name('history');
                    });

                Route::prefix('company-loans')
                    ->name('company_loans.')
                    ->middleware('permission:view employee company loans')
                    ->controller(EmployeeCompanyLoanController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::post('/store', 'store')
                            ->middleware('permission:employee company loan filing')
                            ->name('store');
                        Route::get('/{id}/additional-deduction-cutoffs', 'additionalDeductionCutoffs')->whereNumber('id')
                            ->middleware('permission:employee company loan additional deduction request')->name('additional_deduction_cutoffs');
                        Route::post('/{id}/additional-deduction', 'requestAdditionalDeduction')->whereNumber('id')
                            ->middleware('permission:employee company loan additional deduction request')->name('additional_deduction');
                        Route::get('/{id}/history', 'history')->whereNumber('id')->name('history');
                        Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
                        Route::get('/{id}/letter', 'letter')->whereNumber('id')->name('letter');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                    });

                Route::prefix('retention')
                    ->name('retention.')
                    ->controller(EmployeeRetentionFilingController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/employees', 'employees')->name('employees');
                        Route::post('/preview', 'preview')->name('preview');
                        Route::post('/store', 'store')->name('store');
                        Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                    });

                Route::prefix('government-loans')
                    ->name('government_loans.')
                    ->middleware('permission:employee government loan filing|employee government loan view')
                    ->controller(EmployeeGovernmentLoanController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::post('/', 'store')->middleware('permission:employee government loan filing')->name('store');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                        Route::get('/{loanId}/attachments/{attachmentId}', 'attachment')->whereNumber(['loanId', 'attachmentId'])->name('attachment');
                    });

                Route::prefix('service_charge')
                    ->name('service_charge.')
                    ->controller(EmployeeServiceChargeFilingController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::post('/store', 'store')->name('store');
                        Route::get('/{serviceCharge}', 'show')->whereNumber('serviceCharge')->name('show');
                        Route::post('/{serviceCharge}/cancel', 'cancel')->whereNumber('serviceCharge')->name('cancel');
                    });

        });

        Route::prefix('payables')
            ->name('payables.')
            ->middleware('permission:view employee payables')
            ->controller(EmployeePayablesController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/list', 'list')->name('list');
                Route::get('/loan/{id}', 'showLoan')->whereNumber('id')->name('show_loan');
                Route::get('/government-loan/{id}', 'showGovernmentLoan')->whereNumber('id')->name('show_government_loan');
                Route::get('/{id}/additional-deduction-cutoffs', 'additionalDeductionCutoffs')->whereNumber('id')->middleware('permission:employee cash advance additional deduction request')->name('additional_deduction_cutoffs');
                Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                Route::post('/{id}/additional-deduction', 'requestAdditionalDeduction')->whereNumber('id')->middleware('permission:employee cash advance additional deduction request')->name('additional_deduction');
            });

        Route::prefix('retention')
            ->name('retention.')
            ->middleware('permission:view employee retention')
            ->controller(EmployeeRetentionController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/summary', 'summary')->name('summary');
                Route::get('/transactions', 'transactions')->name('transactions');
                Route::get('/withdrawals', 'withdrawals')->name('withdrawals');
                Route::get('/breakdown', 'breakdown')->name('breakdown');
                Route::get('/authorizations', 'authorizations')->name('authorizations');
                Route::get('/authorizations/request/{id}', 'requestAuthorizationDetails')->whereNumber('id')->name('request_authorization_details');
                Route::get('/authorizations/{id}', 'authorizationDetails')->whereNumber('id')->name('authorization_details');
                Route::post('/authorizations/{id}/stop', 'requestStop')->whereNumber('id')->middleware('permission:employee retention stop filing')->name('request_stop');
            });

        Route::prefix('filling/retention_withdrawal')
            ->name('filling.retention_withdrawal.')
            ->controller(EmployeeRetentionWithdrawalFilingController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/list', 'list')->name('list');
                Route::get('/employees', 'employees')->name('employees');
                Route::get('/active-setting', 'activeSetting')->name('active_setting');
                Route::post('/', 'store')->name('store');
                Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
            });

        Route::prefix('retention-approvals')
            ->name('retention_approvals.')
            ->controller(EmployeeRetentionApprovalController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index');

                Route::get('/list', 'list')
                    ->name('list');

                Route::get('/{id}/print', 'print')
                    ->whereNumber('id')
                    ->name('print');

                Route::get('/{id}', 'show')
                    ->whereNumber('id')
                    ->name('show');

                Route::post('/{id}/approve', 'approve')
                    ->whereNumber('id')
                    ->name('approve');

                Route::post('/{id}/reject', 'reject')
                    ->whereNumber('id')
                    ->name('reject');
            });

        Route::prefix('general-charge-authorizations')
            ->name('general_charge_authorizations.')
            ->controller(EmployeeGeneralChargeAuthorizationController::class)
            ->group(function () {
                Route::get('/list', 'list')->name('list');
                Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
                Route::get('/{id}/attachment', 'attachment')->whereNumber('id')->name('attachment');
                Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                Route::post('/{id}/authorize', 'authorizeRequest')->whereNumber('id')->name('authorize');
                Route::post('/{id}/decline', 'decline')->whereNumber('id')->name('decline');
            });

        Route::prefix('approval')
            ->name('approval.')
            ->group(function () {
                Route::prefix('travel_pass')->name('travel_pass.')->controller(EmployeeTravelPassApprovalController::class)->group(function () {
                    Route::get('/', 'index')->middleware('permission:employee travel pass approvals view')->name('index');
                    Route::get('/list', 'list')->middleware('permission:employee travel pass approvals view')->name('list');
                    Route::get('/{id}', 'show')->whereNumber('id')->middleware('permission:employee travel pass approvals view')->name('show');
                    Route::post('/{id}/approve', 'approve')->whereNumber('id')->middleware('permission:employee travel pass approvals approve')->name('approve');
                    Route::post('/{id}/reject', 'reject')->whereNumber('id')->middleware('permission:employee travel pass approvals reject')->name('reject');
                });

                Route::prefix('retention_requests')
                    ->name('retention_requests.')
                    ->controller(OperationsManagerRetentionApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                        Route::post('/{id}/approve', 'approve')->whereNumber('id')->name('approve');
                        Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
                        Route::get('/stop-requests/list', 'stopList')->name('stop_requests.list');
                        Route::get('/stop-requests/{id}', 'stopShow')->whereNumber('id')->name('stop_requests.show');
                        Route::post('/stop-requests/{id}/approve', 'stopApprove')->whereNumber('id')->name('stop_requests.approve');
                        Route::post('/stop-requests/{id}/reject', 'stopReject')->whereNumber('id')->name('stop_requests.reject');
                    });

                Route::prefix('account_charge_requests')
                    ->name('account_charge_requests.')
                    ->controller(GeneralChargeAuthorizationController::class)
                    ->group(function () {
                        Route::get('/', 'departmentIndex')->middleware('permission:employee general charge approvals view')->name('index');
                        Route::get('/list', 'departmentList')->middleware('permission:employee general charge approvals view')->name('list');
                        Route::get('/{id}/attachment', 'departmentAttachment')->whereNumber('id')->middleware('permission:employee general charge approvals view')->name('attachment');
                        Route::get('/{id}', 'departmentShow')->whereNumber('id')->middleware('permission:employee general charge approvals view')->name('show');
                        Route::post('/{id}/approve', 'departmentApprove')->whereNumber('id')->middleware('permission:employee general charge approvals approve')->name('approve');
                        Route::post('/{id}/reject', 'departmentReject')->whereNumber('id')->middleware('permission:employee general charge approvals reject')->name('reject');
                    });

                Route::prefix('cash_advance_requests')
                    ->name('cash_advance_requests.')
                    ->controller(OperationsManagerCashAdvanceApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                        Route::get('/{id}/letter', 'letter')->whereNumber('id')->name('letter');
                        Route::post('/{id}/approve', 'approve')->whereNumber('id')->name('approve');
                        Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
                    });

                Route::prefix('company_loans')
                    ->name('company_loans.')
                    ->controller(EmployeeCompanyLoanApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->middleware('permission:employee company loan approvals view')->name('index');
                        Route::get('/list', 'list')->middleware('permission:employee company loan approvals view')->name('list');
                        Route::post('/{id}/approve', 'approve')->whereNumber('id')->middleware('permission:employee company loan approvals approve')->name('approve');
                        Route::post('/{id}/reject', 'reject')->whereNumber('id')->middleware('permission:employee company loan approvals reject')->name('reject');
                        Route::get('/{id}/letter', 'letter')->whereNumber('id')->middleware('permission:employee company loan approvals view')->name('letter');
                        Route::get('/{id}/history', 'histories')->whereNumber('id')->middleware('permission:employee company loan approvals view')->name('histories');
                    });

                Route::prefix('government_loans')
                    ->name('government_loans.')
                    ->controller(EmployeeGovernmentLoanApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->middleware('permission:employee government loan approvals view')->name('index');
                        Route::get('/list', 'list')->middleware('permission:employee government loan approvals view')->name('list');
                        Route::get('/{id}', 'show')->whereNumber('id')->middleware('permission:employee government loan approvals view')->name('show');
                        Route::get('/{loanId}/attachments/{attachmentId}', 'attachment')->whereNumber(['loanId', 'attachmentId'])->middleware('permission:employee government loan approvals view')->name('attachment');
                        Route::post('/{id}/approve', 'approve')->whereNumber('id')->middleware('permission:employee government loan approvals approve')->name('approve');
                        Route::post('/{id}/reject', 'reject')->whereNumber('id')->middleware('permission:employee government loan approvals reject')->name('reject');
                    });

                Route::prefix('retention_withdrawals')
                    ->name('retention_withdrawals.')
                    ->controller(OperationsManagerRetentionWithdrawalApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
                        Route::post('/{id}/approve', 'approve')->whereNumber('id')->name('approve');
                        Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
                    });

                Route::prefix('service_charge')
                    ->name('service_charge.')
                    ->controller(EmployeeServiceChargeApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');
                        Route::get('/{serviceCharge}', 'show')->whereNumber('serviceCharge')->name('show');
                        Route::post('/{serviceCharge}/approve', 'approve')->whereNumber('serviceCharge')->name('approve');
                        Route::post('/{serviceCharge}/disapprove', 'disapprove')->whereNumber('serviceCharge')->name('disapprove');
                    });

                Route::prefix('leave')
                    ->name('leave.')
                    ->controller(EmployeeLeaveApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:employee approval leave');

                        Route::get('/list', 'list')
                            ->name('list')
                            ->middleware('permission:employee approval leave');

                        Route::get('/{leave}', 'show')
                            ->name('show')
                            ->middleware('permission:employee approval leave');

                        Route::post('/{leave}/approve', 'approve')
                            ->name('approve')
                            ->middleware('permission:employee approval leave');

                        Route::post('/{leave}/disapprove', 'disapprove')
                            ->name('disapprove')
                            ->middleware('permission:employee approval leave');
                    });

                Route::prefix('official_business')
                    ->name('official_business.')
                    ->middleware('permission:employee approval official business')
                    ->controller(EmployeeOfficialBusinessApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');

                        Route::get('/show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show');

                        Route::post('/note/{id}', 'note')
                            ->whereNumber('id')
                            ->name('note');

                        Route::post('/disapprove/{id}', 'disapprove')
                            ->whereNumber('id')
                            ->name('disapprove');
                    });

                Route::prefix('overtime_claim')
                    ->name('overtime_claim.')
                    ->controller(EmployeeOvertimeClaimApprovalController::class)
                    ->group(function () {
                        Route::get('index', 'index')
                            ->name('index')
                            ->middleware('permission:employee approval overtime claim');

                        Route::get('list', 'list')
                            ->name('list')
                            ->middleware('permission:employee approval overtime claim');

                        Route::get('show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:employee approval overtime claim');

                        Route::post('approve/{id}', 'approve')
                            ->whereNumber('id')
                            ->name('approve')
                            ->middleware('permission:employee approval overtime claim');

                        Route::post('disapprove/{id}', 'disapprove')
                            ->whereNumber('id')
                            ->name('disapprove')
                            ->middleware('permission:employee approval overtime claim');
                    });

                Route::prefix('overtime_request')
                    ->name('overtime_request.')
                    ->controller(EmployeeOvertimeRequestApprovalController::class)
                    ->group(function () {
                        Route::get('index', 'index')
                            ->name('index')
                            ->middleware('permission:employee approval overtime request');

                        Route::get('notification-status', [BackOfficeNotificationStatusController::class, 'employeeOvertimeRequest'])
                            ->name('notification-status')
                            ->middleware('permission:employee approval overtime request');

                        Route::get('list', 'list')
                            ->name('list')
                            ->middleware('permission:employee approval overtime request');

                        Route::get('show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:employee approval overtime request');

                        Route::post('approve/{id}', 'approve')
                            ->whereNumber('id')
                            ->name('approve')
                            ->middleware('permission:employee approval overtime request');

                        Route::post('disapprove/{id}', 'disapprove')
                            ->whereNumber('id')
                            ->name('disapprove')
                            ->middleware('permission:employee approval overtime request');
                    });

                Route::prefix('travel_order')
                    ->name('travel_order.')
                    ->middleware('permission:employee approval travel order')
                    ->controller(EmployeeTravelOrderApprovalController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/list', 'list')->name('list');

                        Route::get('/show/{id}', 'show')
                            ->whereNumber('id')
                            ->name('show');

                        Route::post('/approve/{id}', 'approve')
                            ->whereNumber('id')
                            ->name('approve');

                        Route::post('/disapprove/{id}', 'disapprove')
                            ->whereNumber('id')
                            ->name('disapprove');
                    });
            });

        Route::prefix('my-dtr')
            ->name('employee_mydtr.')
            ->middleware('permission:employee_page.mydtr.view')
            ->group(function () {

                Route::get('/', [EmployeeMyDTRController::class, 'index'])->name('index');

                Route::get('/preview', [EmployeeMyDTRController::class, 'preview'])->name('preview');

                Route::get('/download', [EmployeeMyDTRController::class, 'download'])->name('download');

            });

    });
    });

Route::middleware(['backoffice.context', 'activity.page.view'])->group(function () {

Route::prefix('report')
    ->name('report.')
    ->group(function () {
        Route::get('employee/list', [ReportEmployeeController::class, 'list'])
            ->name('employee.list');

        Route::prefix('activitylogs')
            ->name('activitylogs.')
            ->group(function () {
                Route::get('/', [ReportActivityLogsController::class, 'index'])
                    ->middleware('permission:report activity logs view')
                    ->name('index');

                Route::get('list', [ReportActivityLogsController::class, 'list'])
                    ->middleware('permission:report activity logs view')
                    ->name('list');
            });

        Route::prefix('cash-advance')
            ->name('cash_advance.')
            ->controller(CashAdvanceReportController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/list', 'list')->name('list');
                Route::get('/print-settings', 'printSettings')->name('print_settings');
                Route::post('/print-settings', 'savePrintSettings')->name('print_settings.save');
                Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
            });

        Route::prefix('company-loans')
            ->name('company_loans.')
            ->controller(CompanyLoanReportController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index')->middleware('permission:report company loans view');
                Route::get('/list', 'list')->name('list')->middleware('permission:report company loans view');
                Route::get('/print-settings', 'printSettings')->name('print_settings')->middleware('permission:company loans print settings manage');
                Route::post('/print-settings', 'savePrintSettings')->name('print_settings.save')->middleware('permission:company loans print settings manage');
                Route::get('/{id}/print', 'print')->whereNumber('id')->name('print')->middleware('permission:company loans print');
            });

        Route::prefix('company-issued-items')
            ->name('company-issued-items.')
            ->controller(CompanyIssuedItemTransactionController::class)
            ->group(function () {
                Route::get('/monitoring', 'monitoring')->name('monitoring')->middleware('permission:report company issued items');
                Route::get('/monitoring/load', 'monitoringLoad')->name('monitoring.load')->middleware('permission:report company issued items');
            });

        Route::prefix('account-charges')
            ->name('account_charges.')
            ->controller(EmployeeAccountChargeController::class)
            ->group(function () {
                Route::get('/', 'reportIndex')
                    ->name('index')
                    ->middleware('permission:transaction employee account charges view');

                Route::get('/list', 'reportList')
                    ->name('list')
                    ->middleware('permission:transaction employee account charges view');

                Route::get('/{id}/print', 'reportPrint')
                    ->whereNumber('id')
                    ->name('print')
                    ->middleware('permission:transaction employee account charges view');

                Route::get('/{id}', 'reportShow')
                    ->whereNumber('id')
                    ->name('show')
                    ->middleware('permission:transaction employee account charges view');

            });

        Route::prefix('retention')
            ->name('retention.')
            ->controller(RetentionReportController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:report retention view');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:report retention view');

                Route::get('/print-settings', 'printSettings')
                    ->name('print_settings')
                    ->middleware('permission:report retention print settings manage');

                Route::post('/print-settings', 'savePrintSettings')
                    ->name('print_settings.save')
                    ->middleware('permission:report retention print settings manage');

                Route::get('/requests/{id}', 'show')
                    ->whereNumber('id')
                    ->name('show')
                    ->middleware('permission:report retention view');

                Route::get('/requests/{id}/breakdown', 'breakdown')
                    ->whereNumber('id')
                    ->name('breakdown')
                    ->middleware('permission:report retention view');

                Route::get('/requests/{id}/print', 'print')
                    ->whereNumber('id')
                    ->name('print')
                    ->middleware('permission:report retention print');

                Route::get('/{employeeId}/transactions', 'transactions')
                    ->whereNumber('employeeId')
                    ->name('transactions')
                    ->middleware('permission:report retention view');

                Route::get('/payroll-summary', 'payrollSummary')
                    ->name('payroll_summary')
                    ->middleware('permission:report retention view');

                Route::get('/payroll-summary/excel', 'payrollSummaryExcel')
                    ->name('payroll_summary.excel')
                    ->middleware('permission:report retention view');

                Route::get('/payroll-summary/pdf', 'payrollSummaryPdf')
                    ->name('payroll_summary.pdf')
                    ->middleware('permission:report retention view');

                Route::get('/authorization/excel', 'authorizationExcel')
                    ->name('authorization.excel')
                    ->middleware('permission:report retention view');

                Route::get('/authorization/pdf', 'authorizationPdf')
                    ->name('authorization.pdf')
                    ->middleware('permission:report retention view');

                Route::get('/payroll-summary-settings', [ReportExportSettingsController::class, 'show'])->defaults('reportKey', 'retention_summary')->middleware('permission:report retention report settings manage')->name('payroll_summary.settings');
                Route::post('/payroll-summary-settings', [ReportExportSettingsController::class, 'save'])->defaults('reportKey', 'retention_summary')->middleware('permission:report retention report settings manage')->name('payroll_summary.settings.save');
            });

        Route::prefix('payroll')
            ->name('payroll.')
            ->group(function () {
                Route::get('/', [PayrollController::class, 'index'])
                    ->middleware('permission:report payroll view')
                    ->name('index');

                Route::get('periods', [PayrollController::class, 'periods'])
                    ->middleware('permission:report payroll view')
                    ->name('periods');

                Route::get('coverage-runs', [PayrollController::class, 'coverageRuns'])
                    ->middleware('permission:report payroll view')
                    ->name('coverage-runs');

                Route::get('list', [PayrollController::class, 'list'])
                    ->middleware('permission:report payroll view')
                    ->name('list');

                Route::get('download', [PayrollController::class, 'download'])
                    ->middleware('permission:report download payroll view')
                    ->name('download');

                Route::get('download-payroll-letter', [PayrollController::class, 'downloadPayrollLetter'])
                    ->middleware('permission:report download payroll view')
                    ->name('download-payroll-letter');

                Route::get('download-payroll-letter-pdf', [PayrollController::class, 'downloadPayrollLetterPdf'])
                    ->middleware('permission:report download payroll view')
                    ->name('download-payroll-letter-pdf');

                Route::get('payroll-letter-settings', [ReportExportSettingsController::class, 'show'])->defaults('reportKey', 'payroll_letter')->middleware('permission:report payroll letter settings manage')->name('payroll-letter-settings');
                Route::post('payroll-letter-settings', [ReportExportSettingsController::class, 'save'])->defaults('reportKey', 'payroll_letter')->middleware('permission:report payroll letter settings manage')->name('payroll-letter-settings.save');

                Route::get('download-ub-replenishment', [PayrollController::class, 'downloadUbReplenishment'])
                    ->middleware('permission:report download payroll view')
                    ->name('download-ub-replenishment');

                Route::get('print-ub-replenishment', [PayrollController::class, 'printUbReplenishment'])
                    ->middleware('permission:report payroll view')
                    ->name('print-ub-replenishment');

                Route::get('ub-replenishment-settings', [PayrollController::class, 'ubReplenishmentSettings'])
                    ->middleware('permission:report payroll ub replenishment settings manage')
                    ->name('ub-replenishment-settings');

                Route::post('ub-replenishment-settings', [PayrollController::class, 'saveUbReplenishmentSettings'])
                    ->middleware('permission:report payroll ub replenishment settings manage')
                    ->name('ub-replenishment-settings.save');

                Route::prefix('compliance')
                    ->name('compliance.')
                    ->controller(PayrollComplianceExportController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:report payroll compliance view')
                            ->name('index');

                        Route::get('preview', 'preview')
                            ->middleware('permission:report payroll compliance view')
                            ->name('preview');

                        Route::get('coverage-runs', 'coverageRuns')
                            ->middleware('permission:report payroll compliance view')
                            ->name('coverage-runs');

                        Route::get('export', 'export')
                            ->middleware('permission:report payroll compliance export')
                            ->name('export');

                        Route::get('settings', 'settings')
                            ->middleware('permission:report payroll compliance settings manage')
                            ->name('settings');

                        Route::post('settings', 'saveSettings')
                            ->middleware('permission:report payroll compliance settings manage')
                            ->name('settings.save');
                    });
            });


    // =====================================================
    // PAYSLIP
    // =====================================================
        Route::prefix('payslip')
            ->name('payslip.')
            ->group(function () {
                Route::get('/', [PayslipController::class, 'index'])
                    ->middleware('permission:report payslip view')
                    ->name('index');

                Route::get('periods', [PayslipController::class, 'periods'])
                    ->middleware('permission:report payslip view')
                    ->name('periods');

                Route::get('list', [PayslipController::class, 'list'])
                    ->middleware('permission:report payslip view')
                    ->name('list');

                Route::get('download', [PayslipController::class, 'download'])
                    ->middleware('permission:report download payslip view')
                    ->name('download');

                Route::get('download-excel', [PayslipController::class, 'downloadExcel'])
                    ->middleware('permission:report download payslip view')
                    ->name('downloadExcel');

                Route::get('download-word', [PayslipController::class, 'downloadWord'])
                    ->middleware('permission:report download payslip view')
                    ->name('downloadWord');

                Route::get('print/{employeeId}', [PayslipController::class, 'print'])
                    ->middleware('permission:report payslip view')
                    ->name('print');

                Route::get('print-all', [PayslipController::class, 'printAll'])
                    ->middleware('permission:report payslip view')
                    ->name('printAll');

                Route::get('print-settings/load', [PayslipController::class, 'printSettings'])
                    ->middleware('permission:report payslip print settings manage')
                    ->name('settings');

                Route::post('print-settings/save', [PayslipController::class, 'savePrintSettings'])
                    ->middleware('permission:report payslip print settings manage')
                    ->name('settings.save');
            });


    // =====================================================
    // CONTRIBUTION
    // =====================================================
    Route::prefix('contribution')
    ->name('contribution.')
    ->middleware(['auth'])
    ->group(function () {

        // ========= CONTRIBUTION =========
        Route::get('/', [ContributionReportController::class, 'index'])
            ->middleware('permission:view contribution report')
            ->name('index');

        Route::get('/list', [ContributionReportController::class, 'list'])
            ->middleware('permission:view contribution report')
            ->name('list');

        Route::get('/download', [ContributionReportController::class, 'download'])
            ->middleware('permission:download contribution report')
            ->name('download');

        // ========= SUMMARY =========
        Route::get('/summary', [SummaryController::class, 'index'])
            ->middleware('permission:view contribution summary report')
            ->name('summary.index');

        Route::get('/summary-data', [SummaryController::class, 'summary'])
            ->middleware('permission:view contribution summary report')
            ->name('summary.data');

        Route::get('/summary-download', [SummaryController::class, 'summaryDownload'])
            ->middleware('permission:download contribution summary report')
            ->name('summary.download');
    });



    // =====================================================
    // DTR POST
    // =====================================================
Route::prefix('DTRPost')
    ->name('DTRPost.')
    ->group(function () {

        Route::prefix('DeductionSalary')
            ->name('DeductionSalary.')
            ->group(function () {
                Route::get('/', [DtrPostDeductionSalaryController::class, 'index'])
                    ->middleware(['auth', 'permission:report dtrpost deduction salary'])
                    ->name('index');

                Route::get('list', [DtrPostDeductionSalaryController::class, 'list'])
                    ->middleware(['auth', 'permission:report dtrpost deduction salary'])
                    ->name('list');

                Route::get('download', [DtrPostDeductionSalaryController::class, 'download'])
                    ->middleware(['auth', 'permission:report download dtrpost deduction salary'])
                    ->name('download');
            });

        // ========= DTR LATE SUMMARY =========
        Route::prefix('DTRLateSummary')
            ->name('DTRLateSummary.')
            ->group(function () {
                Route::get('/', [DtrPostDtrLateSummaryController::class, 'index'])
                    ->middleware('permission:report dtrpost late summary')
                    ->name('index');

                Route::get('list', [DtrPostDtrLateSummaryController::class, 'list'])
                    ->middleware('permission:report dtrpost late summary')
                    ->name('list');

                Route::get('download', [DtrPostDtrLateSummaryController::class, 'download'])
                    ->middleware('permission:report download dtrpost late summary')
                    ->name('download');
        });

        // ========= LEAVE CREDIT =========
        Route::prefix('LeaveCredit')
            ->name('LeaveCredit.')
            ->group(function () {

                Route::get('/', [DtrPostLeaveCreditController::class, 'index'])
                    ->middleware('permission:report dtrpost leave credit')
                    ->name('index');

                Route::get('list', [DtrPostLeaveCreditController::class, 'list'])
                    ->middleware('permission:report dtrpost leave credit')
                    ->name('list');

                Route::get('download', [DtrPostLeaveCreditController::class, 'download'])
                    ->middleware('permission:report download dtrpost leave credit')
                    ->name('download');
        });

       // ========= OVERTIME SALARY =========
        Route::prefix('OvertimeSalary')
            ->name('OvertimeSalary.')
            ->group(function () {

                Route::get('/', [DtrPostOvertimeSalary::class, 'index'])
                    ->middleware('permission:report dtrpost overtime salary')
                    ->name('index');

                Route::get('list', [DtrPostOvertimeSalary::class, 'list'])
                    ->middleware('permission:report dtrpost overtime salary')
                    ->name('list');

                Route::get('download', [DtrPostOvertimeSalary::class, 'download'])
                    ->middleware('permission:report download dtrpost overtime salary')
                    ->name('download');

                Route::post('update', [DtrPostOvertimeSalary::class, 'update'])
                    ->middleware('permission:report dtrpost update overtime salary')
                    ->name('update');

                Route::post('delete', [DtrPostOvertimeSalary::class, 'delete'])
                    ->middleware('permission:report dtrpost delete overtime salary')
                    ->name('delete');
        });
    });



    // =====================================================
    // DTR FILLING
    // =====================================================
    Route::prefix('DTRFilling')
        ->name('DTRFilling.')
        ->group(function () {

        // ========= DTR LEAVE =========
        Route::prefix('leave')
            ->name('leave.')
            ->middleware(['auth', 'permission:report leave'])
            ->group(function () {
                Route::get('/', [DtrFillingLeaveController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingLeaveController::class, 'list'])->name('list');

                Route::get('/print-settings', [DtrFillingLeaveController::class, 'printSettings'])
                    ->middleware('permission:employee leave print settings manage')
                    ->name('print_settings');

                Route::post('/print-settings', [DtrFillingLeaveController::class, 'savePrintSettings'])
                    ->middleware('permission:employee leave print settings manage')
                    ->name('print_settings.save');

                Route::get('/{leave}/print', [DtrFillingLeaveController::class, 'print'])
                    ->middleware('permission:admin leave print')
                    ->name('print');
        });

        // ========= OFFICIAL BUSINESS =========
        Route::prefix('OfficialBusiness')
            ->name('OfficialBusiness.')
            ->middleware(['auth', 'permission:report official business'])
            ->group(function () {

                Route::get('/', [DtrFillingOfficialBusiness::class, 'index'])->name('index');

                Route::get('/list', [DtrFillingOfficialBusiness::class, 'list'])->name('list');

                Route::get('/{id}/view', [DtrFillingOfficialBusiness::class, 'view'])
                    ->whereNumber('id')
                    ->name('view');

                Route::get('/{id}/field-work-print', [DtrFillingOfficialBusiness::class, 'print'])
                    ->whereNumber('id')
                    ->middleware('permission:employee official business print|download official business')
                    ->name('field_work_print');

                Route::get('/field-work-print-settings', [DtrFillingOfficialBusiness::class, 'printSettings'])
                    ->middleware('permission:employee official business print settings manage')
                    ->name('field_work_print_settings');

                Route::post('/field-work-print-settings', [DtrFillingOfficialBusiness::class, 'savePrintSettings'])
                    ->middleware('permission:employee official business print settings manage')
                    ->name('field_work_print_settings.save');
        });

        // ========= OVERTIME CLAIM =========
        Route::prefix('OverTimeClaim')
            ->name('OverTimeClaim.')
            ->middleware(['auth', 'permission:report overtime claim'])
            ->group(function () {
                Route::get('/', [DtrFillingOvertimeClaimController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingOvertimeClaimController::class, 'list'])->name('list');
                Route::get('/{id}/print', [OvertimePrintController::class, 'claimPrint'])->whereNumber('id')->middleware('permission:report overtime claim print')->name('print');
                Route::get('/print-settings/load', [OvertimePrintController::class, 'settings'])->middleware('permission:overtime print settings manage')->name('settings');
                Route::post('/print-settings/save', [OvertimePrintController::class, 'saveSettings'])->middleware('permission:overtime print settings manage')->name('settings.save');
        });

        // ========= OVERTIME REQUEST =========
        Route::prefix('OverTimeRequest')
            ->name('OverTimeRequest.')
            ->middleware(['auth', 'permission:report overtime request'])
            ->group(function () {
                Route::get('/', [DtrFillingOvertimeRequestController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingOvertimeRequestController::class, 'list'])->name('list');
                Route::get('/{id}/print', [OvertimePrintController::class, 'requestPrint'])->whereNumber('id')->middleware('permission:report overtime request print')->name('print');
                Route::get('/print-settings/load', [OvertimePrintController::class, 'settings'])->middleware('permission:overtime print settings manage')->name('settings');
                Route::post('/print-settings/save', [OvertimePrintController::class, 'saveSettings'])->middleware('permission:overtime print settings manage')->name('settings.save');
        });

        // ========= TRAVEL ORDER =========
        Route::prefix('TravelOrder')
            ->name('TravelOrder.')
            ->middleware(['auth', 'permission:report travel order'])
            ->group(function () {
                Route::get('/', [DtrFillingTravelOrderController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingTravelOrderController::class, 'list'])->name('list');
        });

        Route::prefix('TravelPass')->name('TravelPass.')->controller(TravelPassController::class)->middleware('permission:report travel pass view')->group(function () {
            Route::get('/', 'report')->name('index');
            Route::get('/list', 'list')->name('list');
            Route::get('/{id}/print', 'print')->whereNumber('id')->middleware('permission:report travel pass print')->name('print');
            Route::get('/print-settings/load', 'printSettings')->middleware('permission:travel pass print settings manage')->name('settings');
            Route::post('/print-settings/save', 'savePrintSettings')->middleware('permission:travel pass print settings manage')->name('settings.save');
        });
    });


    // =====================================================
    // EMPLOYEE
    // =====================================================
    Route::prefix('employee')
    ->name('employee.')
    ->group(function () {

        // ========= BIRTHDAY =========
        Route::prefix('BirthdayOfTheMonth')
            ->name('BirthdayOfTheMonth.')
            ->group(function () {

                Route::get('/', [EmployeeBirthdayofTheMonthController::class, 'index'])
                    ->middleware('permission:report employee birthday of the month')
                    ->name('index');

                Route::get('list', [EmployeeBirthdayofTheMonthController::class, 'list'])
                    ->middleware('permission:report employee birthday of the month')
                    ->name('list');

                Route::get('download', [EmployeeBirthdayofTheMonthController::class, 'download'])
                    ->middleware('permission:report download employee birthday of the month')
                    ->name('download');
        });

        // ========= DEDUCTION LEAVE =========
        Route::prefix('DeductionLeave')
            ->name('DeductionLeave.')
            ->group(function () {

                Route::get('/', [DeductionLeaveController::class, 'index'])
                    ->middleware('permission:report employee deduction leave')
                    ->name('index');

                Route::get('list', [DeductionLeaveController::class, 'list'])
                    ->middleware('permission:report employee deduction leave')
                    ->name('list');

                Route::get('download', [DeductionLeaveController::class, 'download'])
                    ->middleware('permission:report download employee deduction leave')
                    ->name('download');
        });

        // ========= INFORMATION =========
        Route::prefix('information')
            ->name('information.')
            ->group(function () {

                Route::get('/', [EmployeeInformationController::class, 'index'])
                    ->middleware('permission:report employee information')
                    ->name('index');

                Route::get('list', [EmployeeInformationController::class, 'list'])
                    ->middleware('permission:report employee information')
                    ->name('list');

                Route::get('download', [EmployeeInformationController::class, 'download'])
                    ->middleware('permission:report download employee information')
                    ->name('download');
        });

    });


    // =====================================================
    // LEAVE CREDIT
    // =====================================================
    Route::prefix('LeaveCredit')
    ->name('LeaveCredit.')
    ->group(function () {

        // ========= LEAVE CREDIT MONITORING =========
        Route::prefix('monitoring')
            ->name('monitoring.')
            ->group(function () {

                Route::get('/', [LeaveCreditMonitoring::class, 'index'])
                    ->middleware('permission:report leave credit monitoring')
                    ->name('index');

                Route::get('summary', [LeaveCreditMonitoring::class, 'summary'])
                    ->middleware('permission:report leave credit monitoring')
                    ->name('summary');

                Route::get('sick-leave', [LeaveCreditMonitoring::class, 'sickLeave'])
                    ->middleware('permission:report leave credit monitoring')
                    ->name('sick');

                Route::get('vacation-leave', [LeaveCreditMonitoring::class, 'vacationLeave'])
                    ->middleware('permission:report leave credit monitoring')
                    ->name('vacation');

                Route::get('sil-leave', [LeaveCreditMonitoring::class, 'silLeave'])
                    ->middleware('permission:report leave credit monitoring')
                    ->name('sil');

                Route::get('download', [LeaveCreditMonitoring::class, 'download'])
                    ->middleware('permission:report download leave credit monitoring')
                    ->name('download');

                Route::get('report-excel', [LeaveCreditMonitoring::class, 'reportExcel'])
                    ->middleware('permission:report download leave credit monitoring')
                    ->name('report-excel');

                Route::get('report-pdf', [LeaveCreditMonitoring::class, 'reportPdf'])
                    ->middleware('permission:report download leave credit monitoring')
                    ->name('report-pdf');

                Route::get('export-settings', [ReportExportSettingsController::class, 'show'])->defaults('reportKey', 'leave')->middleware('permission:report leave credit monitoring settings manage')->name('export-settings');
                Route::post('export-settings', [ReportExportSettingsController::class, 'save'])->defaults('reportKey', 'leave')->middleware('permission:report leave credit monitoring settings manage')->name('export-settings.save');
        });

        // ========= LEAVE CREDIT INDIVIDUAL =========
        Route::prefix('individual')
            ->name('individual.')
            ->group(function () {

                Route::get('/', [LeaveCreditIndividual::class, 'index'])
                    ->middleware('permission:report leave credit individual')
                    ->name('index');

                Route::get('summary', [LeaveCreditIndividual::class, 'summary'])
                    ->middleware('permission:report leave credit individual')
                    ->name('summary');

                Route::get('sick', [LeaveCreditIndividual::class, 'sick'])
                    ->middleware('permission:report leave credit individual')
                    ->name('sick');

                Route::get('vacation', [LeaveCreditIndividual::class, 'vacation'])
                    ->middleware('permission:report leave credit individual')
                    ->name('vacation');

                Route::get('sil', [LeaveCreditIndividual::class, 'sil'])
                    ->middleware('permission:report leave credit individual')
                    ->name('sil');

                Route::get('download', [LeaveCreditIndividual::class, 'download'])
                    ->middleware('permission:report download leave credit individual')
                    ->name('download');
        });

        // ========= LEAVE CREDIT MONTHLY =========
        Route::prefix('monthly')
            ->name('monthly.')
            ->group(function () {

                Route::get('/', [LeaveCreditMonthly::class, 'index'])
                    ->middleware('permission:report leave credit monthly')
                    ->name('index');

                Route::get('list', [LeaveCreditMonthly::class, 'list'])
                    ->middleware('permission:report leave credit monthly')
                    ->name('list');

                Route::get('download', [LeaveCreditMonthly::class, 'download'])
                    ->middleware('permission:report download leave credit monthly')
                    ->name('download');
        });

        // ========= LEAVE CREDIT MONETIZATION HISTORY =========
        Route::prefix('monetization-history')
            ->name('monetization-history.')
            ->group(function () {
                Route::get('/', [LeaveCreditMonetizationHistory::class, 'index'])
                    ->middleware('permission:report leave credit individual')
                    ->name('index');

                Route::get('list', [LeaveCreditMonetizationHistory::class, 'list'])
                    ->middleware('permission:report leave credit individual')
                    ->name('list');

                Route::post('{event}/reverse', [LeaveCreditMonetizationHistory::class, 'reverse'])
                    ->whereNumber('event')
                    ->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits'])
                    ->name('reverse');
            });

        // ========= LEAVE CREDIT SUMMARY =========
        Route::prefix('summary')
            ->name('summary.')
            ->group(function () {

                Route::get('/', [LeaveCreditSummary::class, 'index'])
                    ->middleware('permission:report leave credit summary')
                    ->name('index');

                Route::get('list', [LeaveCreditSummary::class, 'list'])
                    ->middleware('permission:report leave credit summary')
                    ->name('list');

                Route::get('download', [LeaveCreditSummary::class, 'download'])
                    ->middleware('permission:report download leave credit summary')
                    ->name('download');
        });

    });


    // =====================================================
    // LOAN
    // =====================================================
    Route::prefix('loan')
    ->name('loan.')
    ->group(function () {

        Route::prefix('branch')
            ->name('branch.')
            ->group(function () {

                Route::get('/', [ReportBranchController::class, 'index'])
                    ->middleware('permission:report loan branch')
                    ->name('index');

                Route::get('loans', [ReportBranchController::class, 'loans'])
                    ->middleware('permission:report loan branch')
                    ->name('loans');

                Route::get('list', [ReportBranchController::class, 'list'])
                    ->middleware('permission:report loan branch')
                    ->name('list');

                Route::get('download', [ReportBranchController::class, 'download'])
                    ->middleware('permission:report download loan branch')
                    ->name('download');
        });

        Route::prefix('individual')
            ->name('individual.')
            ->group(function () {

                Route::get('/', [IndividualController::class, 'index'])
                    ->middleware('permission:report loan individual')
                    ->name('index');

                Route::get('history', [IndividualController::class, 'history'])
                    ->middleware('permission:report loan individual')
                    ->name('history');

                Route::get('payment-history', [IndividualController::class, 'paymentHistory'])
                    ->middleware('permission:report loan individual')
                    ->name('paymentHistory');

                Route::get('download', [IndividualController::class, 'download'])
                    ->middleware('permission:report download loan individual')
                    ->name('download');
        });

                Route::prefix('monthlyPeriod')
                    ->name('monthlyPeriod.')
                    ->group(function () {
                        Route::get('/', [MonthlyPeriodController::class, 'index'])
                            ->middleware('permission:report loan monthly period')
                            ->name('index');

                        Route::get('/loans', [MonthlyPeriodController::class, 'loans'])
                            ->middleware('permission:report loan monthly period')
                            ->name('loans');

                        Route::get('/list', [MonthlyPeriodController::class, 'list'])
                            ->middleware('permission:report loan monthly period')
                            ->name('list');

                        Route::get('/download', [MonthlyPeriodController::class, 'download'])
                            ->middleware('permission:report download loan monthly period')
                            ->name('download');
                    });

        Route::prefix('summary')
            ->name('summary.')
            ->group(function () {

                Route::get('/', [ReportSummaryController::class, 'index'])
                    ->middleware('permission:report loan summary')
                    ->name('index');

                Route::get('list', [ReportSummaryController::class, 'list'])
                    ->middleware('permission:report loan summary')
                    ->name('list');

                Route::get('download', [ReportSummaryController::class, 'download'])
                    ->middleware('permission:report download loan summary')
                    ->name('download');
        });

    });

});




Route::prefix('transaction')
    ->name('transaction.')
    ->group(function () {

        Route::prefix('account-charge')
            ->name('account_charge.')
            ->controller(GeneralChargeAuthorizationController::class)
            ->group(function () {
                Route::get('/', 'filingPage')->middleware('permission:transaction general charge atd file|transaction general charge atd cancel|transaction general charge setup manage')->name('index');
                Route::get('/management/list', 'managementList')->middleware('permission:transaction general charge atd file|transaction general charge atd cancel')->name('management.list');
                Route::get('/management/{id}/attachment', 'managementAttachment')->whereNumber('id')->middleware('permission:transaction general charge atd file|transaction general charge atd cancel')->name('management.attachment');
                Route::get('/management/{id}', 'managementShow')->whereNumber('id')->middleware('permission:transaction general charge atd file|transaction general charge atd cancel')->name('management.show');
                Route::get('/employees', 'employees')->middleware('permission:transaction general charge atd file')->name('employees');
                Route::get('/weekly-periods', 'weeklyPeriods')->middleware('permission:transaction general charge atd file')->name('weekly-periods');
                Route::post('/preview', 'preview')->middleware('permission:transaction general charge atd file')->name('preview');
                Route::post('/', 'store')->middleware('permission:transaction general charge atd file')->name('store');
                Route::post('/{id}/cancel', 'cancel')->whereNumber('id')->middleware('permission:transaction general charge atd cancel')->name('cancel');
                Route::get('/categories/list', 'categories')->middleware('permission:transaction general charge atd file|transaction general charge setup manage')->name('categories.list');
                Route::post('/categories', 'storeCategory')->middleware('permission:transaction general charge setup manage')->name('categories.store');
                Route::put('/categories/{id}', 'updateCategory')->whereNumber('id')->middleware('permission:transaction general charge setup manage')->name('categories.update');
                Route::post('/categories/{id}/deactivate', 'deactivateCategory')->whereNumber('id')->middleware('permission:transaction general charge setup manage')->name('categories.deactivate');
            });

        Route::prefix('schedule')
            ->name('schedule.')
            ->group(function () {

                  // ===== Schedule of Benefits (custom endpoints FIRST) =====
                Route::prefix('schedule_of_benefits')
                    ->name('schedule_of_benefits.')
                    ->group(function () {
                        Route::get('/', [ScheduleOfBenefits::class, 'index'])
                            ->middleware('permission:transaction schedule of benefits view')
                            ->name('index');

                        Route::get('load', [ScheduleOfBenefits::class, 'load'])
                            ->middleware('permission:transaction schedule of benefits view')
                            ->name('load');

                        Route::get('options', [ScheduleOfBenefits::class, 'options'])
                            ->middleware('permission:transaction schedule of benefits update')
                            ->name('options');

                        Route::post('add', [ScheduleOfBenefits::class, 'add'])
                            ->middleware('permission:transaction schedule of benefits create')
                            ->name('add');

                        Route::post('rate', [ScheduleOfBenefits::class, 'saveRate'])
                            ->middleware('permission:transaction schedule of benefits update')
                            ->name('save-rate');

                        Route::delete('delete/{id}', [ScheduleOfBenefits::class, 'destroyItem'])
                            ->middleware('permission:transaction schedule of benefits delete')
                            ->name('delete');
                    });

                Route::prefix('schedule_of_deductions')
                    ->name('schedule_of_deductions.')
                    ->controller(ScheduleOfDeductions::class)
                    ->group(function () {

                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:transched deducsched');

                        Route::get('/load', 'load')
                            ->name('load')
                            ->middleware('permission:transched deducsched');

                        Route::get('/options', 'options')
                            ->name('options')
                            ->middleware('permission:transched deducsched add');

                        Route::post('/add', 'add')
                            ->name('add')
                            ->middleware('permission:transched deducsched add');

                        Route::post('/save-rate', 'saveRate')
                            ->name('save-rate')
                            ->middleware('permission:transched deducsched upd');

                        Route::delete('/delete/{id}', 'deleteRow')
                            ->name('delete')
                            ->middleware('permission:transched deducsched del');
                    });


                Route::prefix('dtr_monthly_schedule')
                    ->name('dtr_monthly_schedule.')
                    ->controller(DtrMonthlyScheduleController::class)
                    ->group(function () {

                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:transched dtrmonthsched');

                        Route::get('/load', 'load')
                            ->name('load')
                            ->middleware('permission:transched dtrmonthsched');

                        Route::get('/employee-options', 'employeeOptions')
                            ->name('employee-options')
                            ->middleware('permission:transched dtrmonthsched add');

                        Route::post('/add-employee', 'addEmployee')
                            ->name('add-employee')
                            ->middleware('permission:transched dtrmonthsched add');

                        Route::get('/schedule/load', 'loadSchedule')
                            ->name('schedule.load')
                            ->middleware('permission:transched dtrmonthsched');

                        Route::post('/schedule/save', 'saveSchedule')
                            ->name('schedule.save')
                            ->middleware('permission:transched dtrmonthsched upd');

                        Route::delete('/delete/{id}', 'deleteEmployee')
                            ->name('delete')
                            ->middleware('permission:transched dtrmonthsched del');
                    });

        });

        Route::prefix('daily_time_record')
            ->name('daily_time_record.')
            ->group(function () {

                Route::prefix('dtr_record')
                    ->name('dtr_record.')
                    ->controller(DtrRecordController::class)
                    ->group(function () {

                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/branches', 'branches')
                            ->name('branches')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/departments', 'departments')
                            ->name('departments')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/deductions', 'deductions')
                            ->name('deductions')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/benefits', 'benefits')
                            ->name('benefits')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/load', 'load')
                            ->name('load')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::post('/import', 'import')
                            ->name('import')
                            ->middleware('permission:transdtr dtrrecord import');

                        Route::delete('/delete', 'deleteBatch')
                            ->name('delete')
                            ->middleware('permission:transdtr dtrrecord delete');

                        Route::delete('/delete-one', 'deleteOne')
                            ->name('delete_one')
                            ->middleware('permission:transdtr dtrrecord delete');

                        Route::get('/monthly-list', 'monthlyList')
                            ->name('monthly.list')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/dtr-all', 'dtrAll')
                            ->name('dtr_all')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/leave-credit-source-options', 'sourceOptions')
                            ->name('leave_credit_source_options')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::get('/adjustment-grid', 'adjustmentGrid')
                            ->name('adjustment_grid')
                            ->middleware('permission:transdtr dtrrecord adjust');

                        Route::post('/verify-adjust-password', 'verifyAdjustPassword')
                            ->name('verify_adjust_password')
                            ->middleware('permission:transdtr dtrrecord adjust');

                        Route::post('/update-adjustment', 'updateAdjustment')
                            ->name('update_adjustment')
                            ->middleware('permission:transdtr dtrrecord adjust');

                        Route::get('/print-one', 'printOne')
                            ->name('print_one')
                            ->middleware('permission:transdtr dtrrecord print');

                        Route::get('/print-all', 'printAll')
                            ->name('print_all')
                            ->middleware('permission:transdtr dtrrecord print');

                        Route::post('/evaluate', 'evaluateAll')
                            ->name('evaluate')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-plan', 'evaluatePlan')
                            ->name('evaluate.plan')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-batch', 'evaluateBatch')
                            ->name('evaluate.batch')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-monthly-all', 'evaluateMonthlyAll')
                            ->name('evaluate.monthly.all')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-monthly-one', 'evaluateMonthlyOne')
                            ->name('evaluate.monthly.one')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/revert-monthly-one', 'revertMonthlyOne')
                            ->name('revert.monthly.one')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-one', 'evaluateOne')
                            ->name('evaluate.one')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::post('/evaluate-ot-one', 'evaluateOtOne')
                            ->name('evaluate.ot.one')
                            ->middleware('permission:transdtr dtrrecord evaluate');

                        Route::get('/late-breakdown', 'lateBreakdown')
                            ->name('late_breakdown')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/ot-breakdown', 'otBreakdown')
                            ->name('ot_breakdown')
                            ->middleware('permission:transdtr dtrrecord');

                        Route::get('/late-post-form', 'latePostForm')
                            ->name('late_post_form')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::post('/late-post-salary', 'latePostSalary')
                            ->name('late_post_salary')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::get('/bulk-late-post-form', 'bulkLatePostForm')
                            ->name('bulk_late_post_form')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::post('/bulk-late-post-salary', 'bulkLatePostSalary')
                            ->name('bulk_late_post_salary')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::post('/late-post-leave', 'latePostLeave')
                            ->name('late_post_leave')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::get('/late-post-history', 'latePostHistory')
                            ->name('late_post_history')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::delete('/late-post-history-delete', 'deleteLatePostHistory')
                            ->name('late_post_history_delete')
                            ->middleware('permission:transdtr dtrrecord post late');

                        Route::get('/ot-post-form', 'otPostForm')
                            ->name('ot_post_form')
                            ->middleware('permission:transdtr dtrrecord post ot');

                        Route::post('/ot-post-save', 'otPostSave')
                            ->name('ot_post_save')
                            ->middleware('permission:transdtr dtrrecord post ot');

                        Route::get('/bulk-ot-post-form', 'bulkOtPostForm')
                            ->name('bulk_ot_post_form')
                            ->middleware('permission:transdtr dtrrecord post ot');

                        Route::post('/bulk-ot-post-save', 'bulkOtPostSave')
                            ->name('bulk_ot_post_save')
                            ->middleware('permission:transdtr dtrrecord post ot');

                        Route::get('/ot-post-history', 'otPostHistory')
                            ->name('ot_post_history')
                            ->middleware('permission:transdtr dtrrecord post ot');

                        Route::delete('/ot-post-history-delete', 'deleteOtPostHistory')
                            ->name('ot_post_history_delete')
                            ->middleware('permission:transdtr dtrrecord post ot');
                    });

                Route::prefix('monitoring')
                    ->name('monitoring.')
                    ->controller(DtrMonitoringController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transdtr monitoring view')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transdtr monitoring view')
                            ->name('load');

                        Route::post('/decide', 'decide')
                            ->middleware('permission:transdtr monitoring decide')
                            ->name('decide');
                    });


                // ===== LATE RECORD =====
                Route::prefix('late_record')
                    ->name('late_record.')
                    ->controller(DtrLateRecordController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transact late record view')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transact late record view')
                            ->name('load');

                        Route::get('/deductions', 'deductions')
                            ->middleware('permission:transact late record view')
                            ->name('deductions');

                        Route::get('/post-form', 'latePostForm')
                            ->middleware('permission:transact late record post')
                            ->name('post_form');

                        Route::get('/leave-credit-source-options', 'sourceOptions')
                            ->middleware('permission:transact late record post')
                            ->name('leave_credit_source_options');

                        Route::post('/post-salary', 'latePostSalary')
                            ->middleware('permission:transact late record post')
                            ->name('post_salary');

                        Route::post('/post-leave', 'latePostLeave')
                            ->middleware('permission:transact late record post')
                            ->name('post_leave');

                        Route::get('/posted-list', 'latePostedList')
                            ->middleware('permission:transact late record view')
                            ->name('posted_list');

                        Route::delete('/posted-delete', 'deletePosted')
                            ->middleware('permission:transact late record delete')
                            ->name('posted_delete');
                    });


                 // ===== DTR OVERTIME =====
                Route::prefix('overtime_record')
                    ->name('overtime_record.')
                    ->controller(DtrOvertimeController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transact overtime record view')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transact overtime record view')
                            ->name('load');

                        Route::get('/benefits', 'benefitTypes')
                            ->middleware('permission:transact overtime record view')
                            ->name('benefits');

                        Route::get('/post-form', 'postForm')
                            ->middleware('permission:transact overtime record post')
                            ->name('post_form');

                        Route::post('/post-save', 'postSave')
                            ->middleware('permission:transact overtime record post')
                            ->name('post_save');
                    });
            });


      Route::prefix('dtr_filling')
        ->name('dtr_filling.')
        ->group(function () {
                // ======= DTR ADJUSTMENT =======
                Route::prefix('dtr_adjustment')
                    ->name('dtr_adjustment.')
                    ->controller(DtrAdjustmentController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transact dtr adjustment view')
                            ->name('index');

                        Route::get('/list', 'load')
                            ->middleware('permission:transact dtr adjustment view')
                            ->name('list');

                        Route::post('/store', 'store')
                            ->middleware('permission:transact dtr adjustment create|transact dtr adjustment edit')
                            ->name('store');

                        Route::get('/show/{id}', 'show')
                            ->middleware('permission:transact dtr adjustment edit')
                            ->name('show');

                        Route::delete('/delete', 'deleteBatch')
                            ->middleware('permission:transact dtr adjustment delete')
                            ->name('delete');
                    });

                  // ===== DTR LEAVE =====
                Route::prefix('leave')
                    ->name('leave.')
                    ->controller(LeaveController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transaction leave')
                            ->name('index');

                        Route::get('/load', 'loadPending')
                            ->middleware('permission:transaction leave')
                            ->name('load');

                        Route::get('/approved', 'loadApproved')
                            ->middleware('permission:transaction leave')
                            ->name('approved');

                        Route::get('/disapproved', 'loadDisapproved')
                            ->middleware('permission:transaction leave')
                            ->name('disapproved');

                        Route::get('/print-settings', 'printSettings')
                            ->middleware('permission:employee leave print settings manage')
                            ->name('print_settings');

                        Route::post('/print-settings', 'savePrintSettings')
                            ->middleware('permission:employee leave print settings manage')
                            ->name('print_settings.save');

                        Route::get('/{leave}/print', 'print')
                            ->middleware('permission:admin leave print')
                            ->name('print');

                        Route::get('/{leave}', 'show')
                            ->middleware('permission:transaction leave')
                            ->name('show');

                        Route::post('/approve', 'approve')
                            ->middleware('permission:approve transaction leave')
                            ->name('approve');

                        Route::post('/disapprove', 'disapprove')
                            ->middleware('permission:disapprove transaction leave')
                            ->name('disapprove');
                    });

                // ===== OB TIME =====
                Route::prefix('ob_time')
                    ->name('ob_time.')
                    ->controller(ObTimeController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transaction official business')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transaction official business')
                            ->name('load');

                        Route::get('/show/{id}', 'show')
                            ->whereNumber('id')
                            ->middleware('permission:transaction official business')
                            ->name('show');

                        Route::get('/{id}/field-work-print', 'print')
                            ->whereNumber('id')
                            ->middleware('permission:transaction official business')
                            ->name('field_work_print');

                        Route::get('/field-work-print-settings', 'printSettings')
                            ->middleware('permission:employee official business print settings manage')
                            ->name('field_work_print_settings');

                        Route::post('/field-work-print-settings', 'savePrintSettings')
                            ->middleware('permission:employee official business print settings manage')
                            ->name('field_work_print_settings.save');

                        Route::post('/store', 'store')
                            ->middleware('permission:store transaction official business')
                            ->name('store');

                        Route::delete('/delete', 'deleteBatch')
                            ->middleware('permission:deleteBatch transaction official business')
                            ->name('delete');
                    });

                   // ===== OVERTIME CLAIM =====
                Route::prefix('overtime_claim')
                    ->name('overtime_claim.')
                    ->controller(OvertimeClaimController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transaction overtime claim')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transaction overtime claim')
                            ->name('load');

                        Route::get('/approved', 'approved')
                            ->middleware('permission:approve transaction overtime claim')
                            ->name('approved');

                        Route::get('/disapproved', 'disapproved')
                            ->middleware('permission:disapprove transaction overtime claim')
                            ->name('disapproved');

                        Route::get('/{id}/print', [OvertimePrintController::class, 'claimPrint'])
                            ->whereNumber('id')
                            ->middleware('permission:transaction overtime claim print')
                            ->name('print');

                        Route::get('/print-settings/load', [OvertimePrintController::class, 'settings'])
                            ->middleware('permission:overtime print settings manage')
                            ->name('settings');

                        Route::post('/print-settings/save', [OvertimePrintController::class, 'saveSettings'])
                            ->middleware('permission:overtime print settings manage')
                            ->name('settings.save');
                    });

                  // ===== OVERTIME REQUEST =====
                Route::prefix('overtime_request')
                    ->name('overtime_request.')
                    ->controller(OvertimeRequestController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->name('index')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/load', 'load')
                            ->name('load')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/approved', 'approved')
                            ->name('approved')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/{id}/modal', 'showProcessModal')
                            ->whereNumber('id')
                            ->name('modal')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/benefits/options', 'benefitOptions')
                            ->name('benefits')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/holidays/rates', 'holidayRates')
                            ->name('holidays')
                            ->middleware('permission:view overtime request transaction');

                        Route::post('/{id}/process', 'process')
                            ->whereNumber('id')
                            ->name('process')
                            ->middleware('permission:process overtime request transaction');

                        Route::get('/{id}/print', [OvertimePrintController::class, 'requestPrint'])
                            ->whereNumber('id')
                            ->name('print')
                            ->middleware('permission:transaction overtime request print');

                        Route::get('/print-settings/load', [OvertimePrintController::class, 'settings'])
                            ->name('settings')
                            ->middleware('permission:overtime print settings manage');

                        Route::post('/print-settings/save', [OvertimePrintController::class, 'saveSettings'])
                            ->name('settings.save')
                            ->middleware('permission:overtime print settings manage');
                    });

                // ===== TRAVEL ORDER =====
                Route::prefix('travel_order')
                    ->name('travel_order.')
                    ->controller(TravelOrderController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transaction travel order')
                            ->name('index');

                        Route::get('/load', 'load')
                            ->middleware('permission:transaction travel order')
                            ->name('load');

                        Route::get('/employees', 'employees')
                            ->middleware('permission:transaction travel order')
                            ->name('employees');

                        Route::get('/show/{id}', 'show')
                            ->whereNumber('id')
                            ->middleware('permission:transaction travel order')
                            ->name('show');

                        Route::post('/store', 'store')
                            ->middleware('permission:store transaction travel order')
                            ->name('store');

                        Route::delete('/delete', 'deleteBatch')
                            ->middleware('permission:deleteBatch transaction travel order')
                            ->name('delete');
                    });

                Route::prefix('travel_pass')->name('travel_pass.')->controller(TravelPassController::class)->middleware('permission:transaction travel pass view')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/list', 'list')->name('list');
                    Route::get('/{id}/print', 'print')->whereNumber('id')->middleware('permission:transaction travel pass print')->name('print');
                    Route::get('/print-settings/load', 'printSettings')->middleware('permission:travel pass print settings manage')->name('settings');
                    Route::post('/print-settings/save', 'savePrintSettings')->middleware('permission:travel pass print settings manage')->name('settings.save');
                });

                Route::prefix('service_charge')
                    ->name('service_charge.')
                    ->controller(ServiceChargeFilingController::class)
                    ->group(function () {
                        Route::get('/', 'index')
                            ->middleware('permission:transaction service charge filing view')
                            ->name('index');
                        Route::get('/list', 'list')
                            ->middleware('permission:transaction service charge filing view')
                            ->name('list');
                        Route::get('/employees', 'employees')
                            ->middleware('permission:transaction service charge filing view')
                            ->name('employees');
                        Route::post('/store', 'store')
                            ->middleware('permission:transaction service charge filing create')
                            ->name('store');
                        Route::get('/{serviceCharge}', 'show')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing view')
                            ->name('show');
                        Route::post('/{serviceCharge}/payroll-period', 'updatePayrollPeriod')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing approve')
                            ->name('payroll-period.update');
                        Route::post('/{serviceCharge}', 'update')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing create')
                            ->name('update');
                        Route::post('/{serviceCharge}/approve', 'approve')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing approve')
                            ->name('approve');
                        Route::post('/{serviceCharge}/disapprove', 'disapprove')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing disapprove')
                            ->name('disapprove');
                        Route::post('/{serviceCharge}/cancel', 'cancel')
                            ->whereNumber('serviceCharge')
                            ->middleware('permission:transaction service charge filing create')
                            ->name('cancel');
                    });
            });

        Route::prefix('payroll')
        ->name('payroll.')
        ->group(function () {


                // ===== PAYROLL SALARY =====
        Route::controller(PayrollSalaryController::class)
            ->prefix('salary')
            ->name('salary.')
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('permission:transaction payroll salary')
                    ->name('index');

                Route::get('/load', 'load')
                    ->middleware('permission:transaction payroll salary')
                    ->name('load');

                Route::post('/plan', 'plan')
                    ->middleware('permission:transaction payroll salary generate')
                    ->name('plan');

                Route::post('/store', 'store')
                    ->middleware('permission:transaction payroll salary generate')
                    ->name('store');

                Route::delete('/delete', 'deleteBatch')
                    ->middleware('permission:transaction payroll salary delete')
                    ->name('delete');

                Route::get('/download/{type}', 'download')
                    ->middleware('permission:transaction payroll salary download')
                    ->name('download');

                Route::get('/print', 'print')
                    ->middleware('permission:transaction payroll salary download')
                    ->name('print');

                Route::get('/breakdown', 'breakdown')
                    ->middleware('permission:transaction payroll salary')
                    ->name('breakdown');

                Route::get('/detail', 'detail')
                    ->middleware('permission:transaction payroll salary')
                    ->name('detail');
            });


                // ===== PAYROLL SHEET =====
        Route::prefix('payroll_sheet')
            ->name('payroll_sheet.')
            ->controller(PayrollSheetController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('permission:view payroll sheet')
                    ->name('index');

                Route::get('/load', 'load')
                    ->middleware('permission:view payroll sheet')
                    ->name('load');

                Route::post('/toggle-hold', 'toggleHold')
                    ->middleware('permission:update payroll sheet hold')
                    ->name('toggle_hold');

                Route::post('/release', 'release')
                    ->middleware('permission:release payroll sheet')
                    ->name('release');

                Route::post('/release-all', 'releaseAll')
                    ->middleware('permission:release payroll sheet')
                    ->name('release_all');

                Route::post('/unrelease-all', 'unreleaseAll')
                    ->middleware('permission:release payroll sheet')
                    ->name('unrelease_all');

                Route::get('/download/{type}', 'download')
                    ->middleware('permission:download payroll sheet')
                    ->name('download');

                Route::get('/print', 'print')
                    ->middleware('permission:view payroll sheet')
                    ->name('print');
            });



                // ===== OTHER BENEFITS =====
        Route::prefix('other_benefits')
            ->name('other_benefits.')
            ->controller(OtherBenefitsController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('permission:view payroll other benefits')
                    ->name('index');

                Route::get('/branches', 'branches')
                    ->middleware('permission:view payroll other benefits')
                    ->name('branches');

                Route::get('/departments', 'departments')
                    ->middleware('permission:view payroll other benefits')
                    ->name('departments');

                Route::get('/load', 'load')
                    ->middleware('permission:view payroll other benefits')
                    ->name('load');

                  Route::get('/preview-amount', 'previewAmount')
                      ->middleware('permission:create payroll other benefits')
                      ->name('preview-amount');

                Route::post('/store', 'store')
                    ->middleware('permission:create payroll other benefits')
                    ->name('store');

                Route::get('/download/{type}', 'download')
                    ->middleware('permission:download payroll other benefits')
                    ->name('download');

                Route::get('/print', 'print')
                    ->middleware('permission:print payroll other benefits')
                    ->name('print');
            });


        });


    Route::prefix('loan')
    ->name('loan.')
    ->controller(LoanController::class)
    ->group(function () {
        Route::get('/', 'index')
            ->name('index')
            ->middleware('permission:transaction company loans');

        Route::get('/load', 'load')
            ->name('load')
            ->middleware('permission:transother loan');

        Route::get('/get', 'get')
            ->name('get')
            ->middleware('permission:transother loan upd');

        Route::get('/deductions', 'deductions')
            ->name('deductions')
            ->middleware('permission:transother loan');

        Route::get('/employees', 'employees')
            ->name('employees')
            ->middleware('permission:transother loan');

        Route::post('/store', 'store')
            ->name('store')
            ->middleware('permission:transother loan add');

        Route::post('/update', 'update')
            ->name('update')
            ->middleware('permission:transother loan upd');

        Route::post('/delete', 'delete')
            ->name('delete')
            ->middleware('permission:transother loan del');

        Route::prefix('schedule')
            ->name('schedule.')
            ->group(function () {
                Route::get('/load', 'loandeducsched')
                    ->name('load')
                    ->middleware('permission:transother loan upd');

                Route::post('/save', 'loandeducschedSave')
                    ->name('save')
                    ->middleware('permission:transother loan upd');

                Route::post('/delete', 'loandeducschedDel')
                    ->name('delete')
                    ->middleware('permission:transother loan upd');

                Route::post('/delete-row', 'loandeducschedDelRow')
                    ->name('delete-row')
                    ->middleware('permission:transother loan upd');
            });
    });

    Route::prefix('company-loans')
        ->name('company_loans.')
        ->controller(CompanyLoanController::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transaction company loans');

            Route::get('/list', 'list')
                ->name('list')
                ->middleware('permission:transaction company loans');

            Route::get('/deductions', 'deductions')
                ->name('deductions')
                ->middleware('permission:transaction company loans');

            Route::get('/additional-deduction-requests', 'additionalDeductionRequests')
                ->name('additional_deduction_requests')
                ->middleware('permission:transaction company loans');
            Route::get('/additional-deduction-requests/{id}/cutoffs', 'additionalDeductionCutoffs')
                ->whereNumber('id')->name('additional_deduction_cutoffs')
                ->middleware('permission:transaction company loans');
            Route::post('/additional-deduction-requests/{id}/approve', 'approveAdditionalDeduction')
                ->whereNumber('id')->name('additional_deduction_approve')
                ->middleware('permission:transaction company loan additional deduction approve');
            Route::post('/additional-deduction-requests/{id}/reject', 'rejectAdditionalDeduction')
                ->whereNumber('id')->name('additional_deduction_reject')
                ->middleware('permission:transaction company loan additional deduction reject');

            Route::get('/{id}/letter', 'letter')
                ->whereNumber('id')
                ->name('letter')
                ->middleware('permission:transaction company loans');

            Route::get('/{id}/history', 'histories')
                ->whereNumber('id')
                ->name('histories')
                ->middleware('permission:transaction company loans');

            Route::get('/{id}/projected-amortization', 'projectedAmortization')
                ->whereNumber('id')
                ->name('projected_amortization')
                ->middleware('permission:transaction company loans');

            Route::post('/{id}/preview', 'preview')
                ->whereNumber('id')
                ->name('preview')
                ->middleware('permission:transaction company loan approve');

            Route::post('/{id}/term-options', 'termOptions')
                ->whereNumber('id')
                ->name('term_options')
                ->middleware('permission:transaction company loan approve');

            Route::post('/{id}/approve', 'approve')
                ->whereNumber('id')
                ->name('approve')
                ->middleware('permission:transaction company loan approve');

            Route::post('/{id}/reject', 'reject')
                ->whereNumber('id')
                ->name('reject')
                ->middleware('permission:transaction company loan reject');
        });

    Route::prefix('government-loans')
        ->name('government_loans.')
        ->middleware('permission:transaction government loan manage')
        ->controller(GovernmentLoanController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/list', 'list')->name('list');
            Route::post('/preview', 'preview')->name('preview');
            Route::post('/estimate', 'estimate')->name('estimate');
            Route::get('/{id}/available-start-cutoffs', 'availableStartCutoffs')->whereNumber('id')->name('available_start_cutoffs');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            Route::post('/{id}/activate', 'activate')->whereNumber('id')->name('activate');
            Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
            Route::post('/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel');
            Route::get('/{loanId}/attachments/{attachmentId}', 'attachment')->whereNumber(['loanId', 'attachmentId'])->name('attachment');
            Route::post('/{id}/attachments', 'uploadAttachment')->whereNumber('id')->name('attachments.store');
        });

    Route::prefix('cash-advance')
        ->name('cash_advance.')
        ->controller(CashAdvanceController::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transaction cash advance');

            Route::get('/list', 'list')
                ->name('list')
                ->middleware('permission:transaction cash advance');

            Route::get('/employees', 'employees')
                ->name('employees')
                ->middleware('permission:transaction cash advance');

            Route::get('/deductions', 'deductions')
                ->name('deductions')
                ->middleware('permission:transaction cash advance');

            Route::get('/setup', 'setup')
                ->name('setup')
                ->middleware('permission:transaction cash advance setup manage');

            Route::post('/setup/filing-status', 'saveFilingSettings')
                ->name('setup.filing_status.save')
                ->middleware('permission:transaction cash advance setup manage');

            Route::post('/setup/approval-gate-status', 'saveApprovalGateSettings')
                ->name('setup.approval_gate_status.save')
                ->middleware('permission:transaction cash advance setup manage');

            Route::post('/setup/purposes', 'savePurpose')
                ->name('setup.purposes.save')
                ->middleware('permission:transaction cash advance setup manage');

            Route::delete('/setup/purposes/{id}', 'deletePurpose')
                ->whereNumber('id')
                ->name('setup.purposes.delete')
                ->middleware('permission:transaction cash advance setup manage');

            Route::get('/print-settings', 'printSettings')
                ->name('print_settings')
                ->middleware('permission:cash advance print settings manage');

            Route::post('/print-settings', 'savePrintSettings')
                ->name('print_settings.save')
                ->middleware('permission:cash advance print settings manage');

            Route::get('/{id}/print', 'print')
                ->whereNumber('id')
                ->name('print')
                ->middleware('permission:cash advance print');

            Route::get('/{id}', 'show')
                ->whereNumber('id')
                ->name('show')
                ->middleware('permission:transaction cash advance');

            Route::get('/{id}/letter', 'letter')
                ->whereNumber('id')
                ->name('letter')
                ->middleware('permission:transaction cash advance');

            Route::post('/{id}/approve', 'approve')
                ->whereNumber('id')
                ->name('approve')
                ->middleware('permission:transaction cash advance approve');

            Route::post('/{id}/preview', 'preview')
                ->whereNumber('id')
                ->name('preview')
                ->middleware('permission:transaction cash advance approve');

            Route::post('/{id}/term-options', 'payableTermOptions')
                ->whereNumber('id')
                ->name('term_options')
                ->middleware('permission:transaction cash advance approve');

            Route::post('/{id}/reject', 'reject')
                ->whereNumber('id')
                ->name('reject')
                ->middleware('permission:transaction cash advance reject');

            Route::get('/additional-deduction-requests', 'additionalDeductionRequests')->name('additional_deduction_requests')->middleware('permission:transaction cash advance');
            Route::get('/additional-deduction-requests/{id}/cutoffs', 'additionalDeductionCutoffs')->whereNumber('id')->name('additional_deduction_cutoffs')->middleware('permission:transaction cash advance additional deduction approve');
            Route::post('/additional-deduction-requests/{id}/approve', 'approveAdditionalDeduction')->whereNumber('id')->name('additional_deduction_approve')->middleware('permission:transaction cash advance additional deduction approve');
            Route::post('/additional-deduction-requests/{id}/reject', 'rejectAdditionalDeduction')->whereNumber('id')->name('additional_deduction_reject')->middleware('permission:transaction cash advance additional deduction reject');

            Route::get('/{id}/schedule', 'schedule')
                ->whereNumber('id')
                ->name('schedule')
                ->middleware('permission:transaction cash advance');

            Route::get('/{id}/history', 'history')
                ->whereNumber('id')
                ->name('history')
                ->middleware('permission:transaction cash advance');
        });

    Route::prefix('employee-account-charges')
        ->name('employee_account_charges.')
        ->controller(EmployeeAccountChargeController::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/list', 'list')
                ->name('list')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/loan/{id}', 'showLoan')
                ->whereNumber('id')
                ->name('show_loan')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/{id}', 'show')
                ->whereNumber('id')
                ->name('show')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/{id}/history', 'history')
                ->whereNumber('id')
                ->name('history')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/{id}/schedules', 'schedules')
                ->whereNumber('id')
                ->name('schedules')
                ->middleware('permission:transaction employee account charges view');

            Route::get('/{id}/deductions', 'deductions')
                ->whereNumber('id')
                ->name('deductions')
                ->middleware('permission:transaction employee account charges view');
        });

    Route::prefix('retention-withdrawals')
        ->name('retention_withdrawals.')
        ->controller(RetentionWithdrawalController::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transaction retention withdrawals');

            Route::get('/list', 'list')
                ->name('list')
                ->middleware('permission:transaction retention withdrawals');

            Route::get('/{id}', 'show')
                ->whereNumber('id')
                ->name('show')
                ->middleware('permission:transaction retention withdrawals');

            Route::post('/{id}/approve', 'approve')
                ->whereNumber('id')
                ->name('approve')
                ->middleware('permission:transaction retention withdrawals approve');

            Route::post('/{id}/reject', 'reject')
                ->whereNumber('id')
                ->name('reject')
                ->middleware('permission:transaction retention withdrawals reject');

            Route::post('/{id}/release', 'release')
                ->whereNumber('id')
                ->name('release')
                ->middleware('permission:transaction retention withdrawals release');

            Route::get('/{id}/print', 'print')
                ->whereNumber('id')
                ->name('print')
                ->middleware('permission:retention withdrawal print');

            Route::get('/print-settings/current', 'printSettings')
                ->name('print_settings')
                ->middleware('permission:retention withdrawal print settings manage');

            Route::post('/print-settings', 'savePrintSettings')
                ->name('print_settings.save')
                ->middleware('permission:retention withdrawal print settings manage');
        });

    Route::prefix('retention-requests')
        ->name('retention_requests.')
        ->controller(RetentionRequestController::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transaction retention requests view');

            Route::get('/list', 'list')
                ->name('list')
                ->middleware('permission:transaction retention requests view');

            Route::get('/employees', 'employees')
                ->name('employees')
                ->middleware('permission:transaction retention requests create');

            Route::post('/preview', 'preview')
                ->name('preview')
                ->middleware('permission:transaction retention requests create');

            Route::post('/', 'store')
                ->name('store')
                ->middleware('permission:transaction retention requests create');

            Route::get('/{id}/print', 'print')
                ->whereNumber('id')
                ->name('print')
                ->middleware('permission:transaction retention requests view');

            Route::get('/{id}', 'show')
                ->whereNumber('id')
                ->name('show')
                ->middleware('permission:transaction retention requests view');

            Route::post('/{id}/cancel', 'cancel')
                ->whereNumber('id')
                ->name('cancel')
                ->middleware('permission:transaction retention requests cancel');

            Route::post('/{id}/direct-stop', 'directStop')
                ->whereNumber('id')
                ->name('direct_stop')
                ->middleware(['backoffice.context', 'permission:transaction retention direct stop']);

            Route::get('/stop-requests', 'stopList')->name('stop_requests.list');
            Route::post('/stop-requests/{id}/approve', 'stopApprove')->whereNumber('id')->name('stop_requests.approve');
            Route::post('/stop-requests/{id}/reject', 'stopReject')->whereNumber('id')->name('stop_requests.reject');
        });



    Route::prefix('holiday')
    ->name('holiday.')
    ->controller(HolidayController::class)
    ->group(function () {
        Route::get('/', 'index')
            ->name('index')
            ->middleware('permission:transother holiday');

        Route::get('/load', 'load')
            ->name('load')
            ->middleware('permission:transother holiday');

        Route::get('/branch-list', 'branches')
            ->name('branch-list')
            ->middleware('permission:transother holiday');

        Route::get('/classification-list', 'classifications')
            ->name('classification-list')
            ->middleware('permission:transother holiday');

        Route::post('/add', 'add')
            ->name('add')
            ->middleware('permission:transother holiday add');

        Route::post('/copy', 'copy')
            ->name('copy')
            ->middleware('permission:transother holiday add');

        Route::post('/classification-add', 'classificationAdd')
            ->name('classification-add')
            ->middleware('permission:transother holiday add');

        Route::post('/update', 'save')
            ->name('update')
            ->middleware('permission:transother holiday upd');

        Route::post('/classification-update', 'classificationSave')
            ->name('classification-update')
            ->middleware('permission:transother holiday upd');

        Route::delete('/delete', 'destroy')
            ->name('delete')
            ->middleware('permission:transother holiday del');

        Route::delete('/classification-delete', 'classificationDestroy')
            ->name('classification-delete')
            ->middleware('permission:transother holiday del');
    });

    Route::prefix('company-issued-items')
    ->name('company-issued-items.')
    ->controller(CompanyIssuedItemTransactionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/load', 'load')->name('load');
        Route::get('/employees', 'employees')->name('employees');
        Route::get('/items', 'items')->name('items');
        Route::get('/get', 'get')->name('get');
        Route::post('/store', 'store')->name('store');
        Route::post('/update', 'update')->name('update');
        Route::post('/accountability', 'updateAccountability')->name('accountability');
        Route::post('/delete', 'destroy')->name('delete');
    });

    // ======= MemberObligatoryDeduction =======
    Route::prefix('member_obligatory_deduction')
        ->name('member_obligatory_deduction.')
        ->controller(MemberObligatoryDeduction::class)
        ->group(function () {
            Route::get('/', 'index')
                ->name('index')
                ->middleware('permission:transother oblideduc');

            Route::get('/deductions', 'deductions')
                ->name('deductions')
                ->middleware('permission:transother oblideduc');

            Route::get('/load', 'load')
                ->name('load')
                ->middleware('permission:transother oblideduc');

            Route::get('/employees', 'employees')
                ->name('employees')
                ->middleware('permission:transother oblideduc');

            Route::post('/save', 'save')
                ->name('save')
                ->middleware('permission:transother oblideduc upd');

            Route::delete('/delete', 'destroy')
                ->name('delete')
                ->middleware('permission:transother oblideduc del');
        });


Route::prefix('employee')
    ->name('employee.')
    ->group(function () {

        Route::prefix('adjustment_benefits')
            ->name('adjustment_benefits.')
            ->controller(AdjustmentBenefitsController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view adjustment benefit');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view adjustment benefit');

                Route::get('/employee-list', 'employeeList')
                    ->name('employee-list')
                    ->middleware('permission:view adjustment benefit');

                Route::get('/{id}', 'show')
                    ->name('show')
                    ->middleware('permission:view adjustment benefit');

                Route::post('/store', 'store')
                    ->name('store')
                    ->middleware('permission:create adjustment benefit');

                Route::put('/update/{id}', 'update')
                    ->name('update')
                    ->middleware('permission:update adjustment benefit');

                Route::delete('/delete/{id}', 'destroy')
                    ->name('destroy')
                    ->middleware('permission:delete adjustment benefit');
            });


        // ======= ADJUSTMENT DEDUCTIONS =======
        Route::prefix('adjustment_deductions')
            ->name('adjustment_deductions.')
            ->controller(AdjustmentDeductionController::class)
            ->group(function () {

                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view adjustment deduction');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view adjustment deduction');

                Route::get('/employee-list', 'employeeList')
                    ->name('employee-list')
                    ->middleware('permission:view adjustment deduction');

                Route::get('/{id}', 'show')
                    ->name('show')
                    ->middleware('permission:view adjustment deduction');

                Route::post('/store', 'store')
                    ->name('store')
                    ->middleware('permission:create adjustment deduction');

                Route::put('/update/{id}', 'update')
                    ->name('update')
                    ->middleware('permission:update adjustment deduction');

                Route::delete('/delete/{id}', 'destroy')
                    ->name('destroy')
                    ->middleware('permission:delete adjustment deduction');
            });

        // ======= BENEFITS =======
        Route::prefix('benefits')
            ->name('benefits.')
            ->controller(BenefitsController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view employee benefits');

                Route::get('/branches', 'branches')
                    ->name('branches')
                    ->middleware('permission:view employee benefits');

                Route::get('/departments', 'departments')
                    ->name('departments')
                    ->middleware('permission:view employee benefits');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view employee benefits');

                Route::post('/save-cell', 'saveCell')
                    ->name('save-cell')
                    ->middleware('permission:update employee benefits');
            });

        // ======= DTR SCHEDULE =======
        Route::prefix('dtr-schedule')
            ->name('dtr-schedule.')
            ->controller(DtrScheduleController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view dtr schedule');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view dtr schedule');

                Route::get('/get-schedule', 'getSchedule')
                    ->name('get-schedule')
                    ->middleware('permission:view dtr schedule');

                Route::get('/history', 'history')
                    ->name('history')
                    ->middleware('permission:view dtr schedule');

                Route::post('/history', 'updateHistory')
                    ->name('history.update')
                    ->middleware('permission:update dtr schedule');

                Route::get('/schedule-options', 'scheduleOptions')
                    ->name('schedule-options')
                    ->middleware('permission:view dtr schedule');

                Route::get('/settings', 'settings')
                    ->name('settings')
                    ->middleware('permission:view dtr schedule');

                Route::post('/update-schedule', 'updateSchedule')
                    ->name('update-schedule')
                    ->middleware('permission:update dtr schedule');

                Route::post('/save-schedule', 'saveSchedule')
                    ->name('save-schedule')
                    ->middleware('permission:update dtr schedule');

                Route::post('/assign-all', 'assignAll')
                    ->name('assign-all')
                    ->middleware('permission:update dtr schedule');

                Route::post('/settings', 'saveSettings')
                    ->name('settings.save')
                    ->middleware('permission:update dtr schedule');
            });


        // ======= LEAVE CREDIT =======
        Route::prefix('leave_credit')
            ->name('leave_credit.')
            ->controller(LeaveCreditController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view leave credit');

                Route::get('/branches', 'branches')
                    ->name('branches')
                    ->middleware('permission:view leave credit');

                Route::get('/departments', 'departments')
                    ->name('departments')
                    ->middleware('permission:view leave credit');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view leave credit');

                Route::post('/save', 'save')
                    ->name('save')
                    ->middleware('permission:update leave credit');
            });

         // ======= RESIGN =======
        Route::prefix('resign')
            ->name('resign.')
            ->controller(ResignController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('permission:view employee resign')
                    ->name('index');

                Route::post('/', 'store')
                    ->middleware('permission:create employee resign')
                    ->name('store');

                Route::get('employees/list', 'employees')
                    ->middleware('permission:view employee resign')
                    ->name('employees');

                Route::get('remarks/list', 'remarks')
                    ->middleware('permission:view employee resign')
                    ->name('remarks');

                Route::get('{resign}/accountabilities', 'accountabilities')
                    ->middleware('permission:view employee resign')
                    ->name('accountabilities');

                Route::get('{resign}', 'show')
                    ->middleware('permission:view employee resign')
                    ->name('show');

                Route::put('{resign}', 'update')
                    ->middleware('permission:edit employee resign')
                    ->name('update');

                Route::post('{resign}/approve', 'approve')
                    ->middleware('permission:edit employee resign')
                    ->name('approve');

                Route::post('{resign}/disapprove', 'disapprove')
                    ->middleware('permission:edit employee resign')
                    ->name('disapprove');

                Route::post('{resign}/cancel', 'cancel')
                    ->middleware('permission:edit employee resign')
                    ->name('cancel');

                Route::delete('{resign}', 'destroy')
                    ->middleware('permission:edit employee resign')
                    ->name('destroy');
            });

        // ======= OBLIGATORY DEDUCTION =======
        Route::prefix('obligatory_deduction')
            ->name('obligatory_deduction.')
            ->controller(ObligatoryDeductionController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->name('index')
                    ->middleware('permission:view obligatory deduction');

                Route::get('/branches', 'branches')
                    ->name('branches')
                    ->middleware('permission:view obligatory deduction');

                Route::get('/departments', 'departments')
                    ->name('departments')
                    ->middleware('permission:view obligatory deduction');

                Route::get('/list', 'list')
                    ->name('list')
                    ->middleware('permission:view obligatory deduction');

                Route::post('/update', 'update')
                    ->name('update')
                    ->middleware('permission:update obligatory deduction');

                Route::post('/exemption', 'exemptionSave')
                    ->name('exemption.save')
                    ->middleware('permission:update obligatory deduction');

                Route::get('/additional/list', 'additionalList')
                    ->name('additional.list')
                    ->middleware('permission:view obligatory deduction');

                Route::post('/additional/save', 'additionalSave')
                    ->name('additional.save')
                    ->middleware('permission:update obligatory deduction');

                Route::get('/personal/options', 'personalOptions')
                    ->name('personal.options')
                    ->middleware('permission:view obligatory deduction');

                Route::get('/personal/list', 'personalList')
                    ->name('personal.list')
                    ->middleware('permission:view obligatory deduction');

                Route::post('/personal/save', 'personalSave')
                    ->name('personal.save')
                    ->middleware('permission:update obligatory deduction');

                Route::post('/personal/{deduction}/deactivate', 'personalDeactivate')
                    ->name('personal.deactivate')
                    ->middleware('permission:update obligatory deduction');
            });

        // ======= PER EMPLOYEE DEDUCTION =======
        Route::prefix('per_employee_deduction')
            ->name('per_employee_deduction.')
            ->controller(ObligatoryDeductionController::class)
            ->group(function () {
                Route::get('/', 'indexPersonal')
                    ->name('index')
                    ->middleware('permission:view per employee deduction');

                Route::get('/options', 'personalOptions')
                    ->name('options')
                    ->middleware('permission:view per employee deduction');

                Route::get('/list', 'personalList')
                    ->name('list')
                    ->middleware('permission:view per employee deduction');

                Route::post('/save', 'personalSave')
                    ->name('save')
                    ->middleware('permission:update per employee deduction');

                Route::post('/{deduction}/deactivate', 'personalDeactivate')
                    ->name('deactivate')
                    ->middleware('permission:update per employee deduction');
            });

        // ======= SALARY =======
        Route::prefix('salary')
            ->name('salary.')
            ->controller(SalaryController::class)
            ->group(function () {
                Route::get('/', 'index')
                    ->middleware('permission:view employee salary')
                    ->name('index');

                Route::get('/branches', 'branches')
                    ->middleware('permission:view employee salary')
                    ->name('branches');

                Route::get('/departments', 'departments')
                    ->middleware('permission:view employee salary')
                    ->name('departments');

                Route::get('/list', 'list')
                    ->middleware('permission:view employee salary')
                    ->name('list');

                Route::post('/save', 'save')
                    ->middleware('permission:edit employee salary')
                    ->name('save');
            });

    });

});


Route::prefix('setup')
->name('setup.')
->group(function () {

    // Account classifications
    Route::get('account', [AccountController::class, 'index'])
        ->name('account.index')
        ->middleware('permission:view account');
    Route::get('load-account', [AccountController::class, 'load'])
        ->name('account.load')
        ->middleware('permission:view account');
    Route::post('create-account', [AccountController::class, 'store'])
        ->name('account.create')
        ->middleware('permission:create account');
    Route::put('update-account', [AccountController::class, 'update'])
        ->name('account.update')
        ->middleware('permission:update account');
    Route::post('account-status', [AccountController::class, 'toggleStatus'])
        ->name('account.status')
        ->middleware('permission:manage account status');

    Route::prefix('retention-percentage-policies')->name('retention-percentage-policies.')->group(function () {
        Route::post('/fallback', [RetentionPercentagePolicyController::class, 'saveFallback'])->name('fallback')->middleware(['auth', 'backoffice.context', 'permission:transaction retention percentage policies manage']);
        Route::post('/override', [RetentionPercentagePolicyController::class, 'saveOverride'])->name('override')->middleware(['auth', 'backoffice.context', 'permission:transaction retention percentage policies manage']);
        Route::delete('/overrides/{id}', [RetentionPercentagePolicyController::class, 'destroyOverride'])->whereNumber('id')->name('override.delete')->middleware(['auth', 'backoffice.context', 'permission:transaction retention percentage policies manage']);
    });

    Route::prefix('leave-credit-policies')->name('leave-credit-policies.')->group(function () {
        Route::get('/', [LeaveCreditPolicyController::class, 'index'])->name('index')->middleware(['auth', 'backoffice.context', 'permission:view leave credit policies']);
        Route::post('/', [LeaveCreditPolicyController::class, 'store'])->name('store')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::post('/default/clear', [LeaveCreditPolicyController::class, 'clearDefault'])->name('clear-default')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::put('/{policy}', [LeaveCreditPolicyController::class, 'update'])->whereNumber('policy')->name('update')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::delete('/{policy}', [LeaveCreditPolicyController::class, 'destroy'])->whereNumber('policy')->name('destroy')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::post('/{policy}/revision-preview', [LeaveCreditPolicyController::class, 'previewRevision'])->whereNumber('policy')->name('revision-preview')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::post('/{policy}/operational-settings/preview', [LeaveCreditPolicyController::class, 'previewOperationalSettings'])->whereNumber('policy')->name('operational-settings.preview')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::post('/{policy}/operational-settings/apply', [LeaveCreditPolicyController::class, 'applyOperationalSettings'])->whereNumber('policy')->name('operational-settings.apply')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
        Route::post('/{policy}/default', [LeaveCreditPolicyController::class, 'setDefault'])->whereNumber('policy')->name('set-default')->middleware(['auth', 'backoffice.context', 'permission:manage leave credit policies']);
    });

    Route::prefix('leave-credit-policy-overrides')->name('leave-credit-policy-overrides.')->group(function () {
        Route::get('/', [LeaveCreditPolicyOverrideController::class, 'index'])->name('index')->middleware(['auth', 'backoffice.context', 'permission:assign leave credit policy']);
        Route::post('/', [LeaveCreditPolicyOverrideController::class, 'store'])->name('store')->middleware(['auth', 'backoffice.context', 'permission:assign leave credit policy']);
        Route::put('/{assignment}', [LeaveCreditPolicyOverrideController::class, 'update'])->whereNumber('assignment')->name('update')->middleware(['auth', 'backoffice.context', 'permission:assign leave credit policy']);
        Route::post('/{assignment}/clear', [LeaveCreditPolicyOverrideController::class, 'clear'])->whereNumber('assignment')->name('clear')->middleware(['auth', 'backoffice.context', 'permission:assign leave credit policy']);
    });

    Route::prefix('leave-credit-year-initialization')->name('leave-credit-year-initialization.')->group(function () {
        Route::get('/', [LeaveCreditYearInitializationController::class, 'index'])->name('index')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
                Route::get('/{employee}/preview', [LeaveCreditYearInitializationController::class, 'preview'])->whereNumber('employee')->name('preview')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
                Route::post('/{employee}/preview', [LeaveCreditYearInitializationController::class, 'preview'])->whereNumber('employee')->name('preview-input')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
        Route::post('/{employee}', [LeaveCreditYearInitializationController::class, 'initialize'])->whereNumber('employee')->name('initialize')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
        Route::post('/{employee}/reset', [LeaveCreditYearInitializationController::class, 'reset'])->whereNumber('employee')->name('reset')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
        Route::post('/{employee}/reinitialize', [LeaveCreditYearInitializationController::class, 'reinitialize'])->whereNumber('employee')->name('reinitialize')->middleware(['auth', 'backoffice.context', 'permission:initialize leave credits']);
    });

    Route::prefix('leave-credit-adjustments')->name('leave-credit-adjustments.')->group(function () {
        Route::get('/', [LeaveCreditAdjustmentController::class, 'index'])->name('index')->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits']);
        Route::post('/preview', [LeaveCreditAdjustmentController::class, 'preview'])->name('preview')->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits']);
        Route::post('/', [LeaveCreditAdjustmentController::class, 'store'])->name('store')->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits']);
        Route::post('/{adjustment}/reversal-preview', [LeaveCreditAdjustmentController::class, 'reversalPreview'])->whereNumber('adjustment')->name('reversal-preview')->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits']);
        Route::post('/{adjustment}/reverse', [LeaveCreditAdjustmentController::class, 'reverse'])->whereNumber('adjustment')->name('reverse')->middleware(['auth', 'backoffice.context', 'permission:adjust leave credits']);
    });

    //Benefits
    Route::get('benefits', [BenefitController::class, 'index'])
        ->name('benefits.index')
        ->middleware('permission:view benefit');

    Route::get('load-benefit', [BenefitController::class, 'loadBenefit'])
        ->name('compensation.load-benefit')
        ->middleware('permission:view benefit');

    Route::post('update-contribution', [BenefitController::class, 'updateContribution'])
        ->name('compensation.update-contribution')
        ->middleware('permission:check-uncheck contribution');

    Route::post('create-benefit', [BenefitController::class, 'createBenefit'])
        ->name('compensation.create-benefit')
        ->middleware('permission:create benefit');

    Route::put('update-benefit', [BenefitController::class, 'updateBenefit'])
        ->name('compensation.update-benefit')
        ->middleware('permission:update benefit');

    Route::post('delete-benefit', [BenefitController::class, 'deleteBenefit'])
        ->name('compensation.delete-benefit')
        ->middleware('permission:delete benefit');




    //UserLevel
    Route::get('userLevel', [UserLevelController::class, 'index'])
        ->name('userlevel.index')
        ->middleware('permission:view roles');

    Route::get('load-level', [UserLevelController::class, 'loadLevel'])
        ->name('userlevel.load-level')
        ->middleware('permission:view roles');

    Route::post('create-level', [UserLevelController::class, 'createLevel'])
        ->name('userlevel.create-level')
        ->middleware('permission:create roles');

    Route::put('update-level', [UserLevelController::class, 'updateLevel'])
        ->name('userlevel.update-level')
        ->middleware('permission:edit roles');

    Route::post('delete-level', [UserLevelController::class, 'deleteLevel'])
        ->name('userlevel.delete-level')
        ->middleware('permission:delete roles');




    // Privileges
    Route::get('privileges/{levid}', [UserLevelController::class, 'getPrivileges'])
        ->name('userlevel.privileges')
        ->middleware('permission:assign permissions');

    Route::post('privileges/save', [UserLevelController::class, 'savePrivileges'])
        ->name('userlevel.privileges-save')
        ->middleware('permission:assign permissions');




    // Username
    Route::get('username', [UsernameController::class, 'index'])
        ->name('username.index')
        ->middleware('permission:view users');

    Route::get('load-user', [UsernameController::class, 'loadUser'])
    ->name('username.load-user')
    ->middleware('permission:view users');

    Route::post('create-user', [UsernameController::class, 'createUser'])
        ->name('username.create-user')
        ->middleware('permission:create users|assign roles');

    Route::put('update-user', [UsernameController::class, 'updateUser'])
        ->name('username.update-user')
        ->middleware('permission:edit users|assign roles');

    Route::post('delete-user', [UsernameController::class, 'deleteUser'])
        ->name('username.delete-user')
        ->middleware('permission:delete users');




    // Salary Grade
    Route::get('salarygrade', [SalaryGradeController::class, 'index'])
        ->name('salarygrade.index')
        ->middleware('permission:view salarygrade');

    Route::get('load-salarygrade', [SalaryGradeController::class, 'loadSalaryGrade'])
        ->name('compensation.load-salarygrade')
        ->middleware('permission:view salarygrade');

    Route::post('create-salarygrade', [SalaryGradeController::class, 'createSalaryGrade'])
        ->name('compensation.create-salarygrade')
        ->middleware('permission:create salarygrade');

    Route::put('update-salarygrade', [SalaryGradeController::class, 'updateSalaryGrade'])
        ->name('compensation.update-salarygrade')
        ->middleware('permission:update salarygrade');

    Route::post('delete-salarygrade', [SalaryGradeController::class, 'deleteSalaryGrade'])
        ->name('compensation.delete-salarygrade')
        ->middleware('permission:delete salarygrade');

    Route::get('salarygrade-benefits/{id}', [SalaryGradeController::class, 'salaryGradeBenefits'])
        ->name('salarygrade-benefits')
        ->middleware('permission:view salarygradebenefits');

    Route::post('update-salarygrade-benefits', [SalaryGradeController::class, 'updateSalaryGradeBenefits'])
        ->name('update-salarygrade-benefits')
        ->middleware('permission:update salarygradebenefits');




    //Deduction
    Route::get('deduction', [DeductionController::class, 'index'])
        ->name('deduction.index')
        ->middleware('permission:view deduction');

    Route::get('load-deduction', [DeductionController::class, 'loadDeduction'])
        ->name('deduction.load-deduction')
        ->middleware('permission:view deduction|view attendance');

    Route::post('create-deduction', [DeductionController::class, 'createDeduction'])
        ->name('deduction.create-deduction')
        ->middleware('permission:create deduction');

    Route::put('update-deduction', [DeductionController::class, 'updateDeduction'])
        ->name('deduction.update-deduction')
        ->middleware('permission:update deduction');

    // ✅ NEW (for delete button in main table)
    Route::post('delete-deduction', [DeductionController::class, 'deleteDeduction'])
        ->name('deduction.delete-deduction')
        ->middleware('permission:delete deduction');

    // checkboxes
    Route::post('update-contribution-deduction', [DeductionController::class, 'updateContributionDeduction'])
        ->name('compensation.update-contribution-deduction')
        ->middleware('permission:update contribution deduction');

    Route::post('create-load-deduction', [DeductionController::class, 'loadMonthlyShcedule'])
        ->name('compensation.create-load-deduction')
        ->middleware('permission:view deduction');

    Route::post('create-deduction-table', [DeductionController::class, 'createDeductionTable'])
        ->name('compensation.create-deduction-table')
        ->middleware('permission:create deduction table');

    Route::post('update-deduction-table', [DeductionController::class, 'updateDeductionTable'])
        ->name('deduction.update-deduction-table')
        ->middleware('permission:update deduction table');

    Route::post('delete-deduction-table', [DeductionController::class, 'deleteDeductionTable'])
        ->name('deduction.delete-deduction-table')
        ->middleware('permission:delete deduction table');

    Route::post('post-load-deduction-array', [DeductionController::class, 'getDeductionArrays'])
        ->name('compensation.post-load-deduction-array')
        ->middleware('permission:view deduction array');

    Route::post('post-load-deduction-array-bracket', [DeductionController::class, 'postLoadDeductionArrayBracket'])
        ->name('compensation.post-load-deduction-array-bracket')
        ->middleware('permission:view deduction array');

    Route::post('post-create-exemption-status', [DeductionController::class, 'addExemptionStatusTable'])
        ->name('compensation.post-create-exemption-status')
        ->middleware('permission:add exemption');

    Route::put('update-exemption-status', [DeductionController::class, 'putCreateExemptionStatus'])
        ->name('compensation.update-exemption-status')
        ->middleware('permission:add exemption');

    Route::post('create-bracket', [DeductionController::class, 'createBracketFunction'])
        ->name('compensation.create-bracket')
        ->middleware('permission:create bracket');

    Route::post('update-bracket', [DeductionController::class, 'updateBracket'])
        ->name('compensation.update-bracket')
        ->middleware('permission:update bracket');

    Route::post('update-salary', [DeductionController::class, 'updateSalary'])
        ->name('compensation.update-salary')
        ->middleware('permission:update salary');



    // =========================
    // SSS TABLE
    // =========================
    Route::post('load-sss-deduction-table', [DeductionController::class, 'loadSSSTable'])
        ->name('deduction.load-sss-deduction-table')
        ->middleware('permission:view sss table');

    Route::post('create-sss-deduction-table', [DeductionController::class, 'createSSSTable'])
        ->name('deduction.create-sss-deduction-table')
        ->middleware('permission:create sss table');

    Route::post('update-sss-deduction-table', [DeductionController::class, 'updateSSSTable'])
        ->name('deduction.update-sss-deduction-table')
        ->middleware('permission:update sss table');

    Route::post('delete-sss-deduction-table', [DeductionController::class, 'deleteSSSTable'])
        ->name('deduction.delete-sss-deduction-table')
        ->middleware('permission:delete sss table');




    // Position
    Route::get('positions', [PositionController::class, 'index'])
        ->name('positions.index')
        ->middleware('permission:view position');

    // Route::get('load-position', [PositionController::class, 'loadPosition'])
    //     ->name('positions.load-position')
    //     ->middleware('permission:view position');

    Route::post('create-position', [PositionController::class, 'createPosition'])
        ->name('positions.create-position')
        ->middleware('permission:create position');

    Route::put('update-position', [PositionController::class, 'updatePosition'])
        ->name('positions.update-position')
        ->middleware('permission:update position');

    Route::post('delete-position', [PositionController::class, 'deletePosition'])
        ->name('positions.delete-position')
        ->middleware('permission:delete position');




    // Attendance and Tardiness
    Route::get('attendance', [AttendanceController::class, 'index'])
        ->name('attendance.index')
        ->middleware('permission:view attendance');

    Route::get('load-tardiness', [AttendanceController::class, 'loadTardiness'])
        ->name('attendance.load-tardiness')
        ->middleware('permission:view attendance');

    Route::post('create-attendance-tardiness', [AttendanceController::class, 'createAttendance'])
        ->name('attendance.create-attendance-tardiness')
        ->middleware('permission:create attendance');

    Route::put('update-attendance-tardiness', [AttendanceController::class, 'updateAttendance'])
        ->name('attendance.update-attendance-tardiness')
        ->middleware('permission:update attendance');

    Route::post('delete-attendance-tardiness', [AttendanceController::class, 'deleteAttendance'])
        ->name('attendance.delete-attendance-tardiness')
        ->middleware('permission:delete attendance');

    // Route::get('load-deduction', [DeductionController::class, 'loadDeduction'])
    //     ->name('attendance.load-deduction')
    //     ->middleware('permission:view attendance');




    // Department
    Route::get('department', [DepartmentController::class, 'index'])
        ->name('department.index')
        ->middleware('permission:view department');

    Route::get('load-department', [DepartmentController::class, 'loadDepartment'])
        ->name('department.load-department')
        ->middleware('permission:view department');

    Route::post('create-department', [DepartmentController::class, 'createDepartment'])
        ->name('department.create-department')
        ->middleware('permission:create department');

    Route::put('update-department', [DepartmentController::class, 'updateDepartment'])
        ->name('department.update-department')
        ->middleware('permission:update department');

    Route::post('delete-department', [DepartmentController::class, 'deleteDepartment'])
        ->name('department.delete-department')
        ->middleware('permission:delete department');

    Route::get('approver-setup', [ApproverSetupController::class, 'index'])
        ->name('approver-setup.index')->middleware('permission:view approver setup');
    Route::get('approver-setup/data', [ApproverSetupController::class, 'data'])
        ->name('approver-setup.data')->middleware('permission:view approver setup');
    Route::post('approver-setup/assignments', [ApproverSetupController::class, 'store'])
        ->name('approver-setup.store')->middleware('permission:manage approver setup');
    Route::put('approver-setup/assignments/{assignment}', [ApproverSetupController::class, 'update'])
        ->name('approver-setup.update')->middleware('permission:manage approver setup');
    Route::post('approver-setup/assignments/{assignment}/end', [ApproverSetupController::class, 'end'])
        ->name('approver-setup.end')->middleware('permission:manage approver setup');
    Route::post('approver-setup/assignments/{assignment}/deactivate', [ApproverSetupController::class, 'deactivate'])
        ->name('approver-setup.deactivate')->middleware('permission:manage approver setup');
    Route::post('approver-setup/reassign', [ApproverSetupController::class, 'reassign'])
        ->name('approver-setup.reassign')->middleware('permission:manage approver setup');




    // Branch
    Route::get('branch', [BranchController::class, 'index'])
        ->name('branch.index')
        ->middleware('permission:view branch');

    Route::get('load-branch', [BranchController::class, 'loadBranch'])
        ->name('branch.load-branch')
        ->middleware('permission:view branch');

    Route::post('create-branch', [BranchController::class, 'createBranch'])
        ->name('branch.create-branch')
        ->middleware('permission:create branch');

    Route::put('update-branch', [BranchController::class, 'updateBranch'])
        ->name('branch.update-branch')
        ->middleware('permission:update branch');

    Route::post('delete-branch', [BranchController::class, 'deleteBranch'])
        ->name('branch.delete-branch')
        ->middleware('permission:delete branch');




    // Company Issued Items
    Route::get('company-issued-items', [CompanyIssuedItemController::class, 'index'])
        ->name('company-items.index');

    Route::get('load-company-issued-items', [CompanyIssuedItemController::class, 'load'])
        ->name('company-items.load');

    Route::post('create-company-issued-item', [CompanyIssuedItemController::class, 'store'])
        ->name('company-items.store');

    Route::put('update-company-issued-item', [CompanyIssuedItemController::class, 'update'])
        ->name('company-items.update');

    Route::post('delete-company-issued-item', [CompanyIssuedItemController::class, 'destroy'])
        ->name('company-items.delete');

    Route::get('memos', [MemoController::class, 'index'])
        ->name('memos.index');

    Route::get('load-memos', [MemoController::class, 'load'])
        ->name('memos.load');

    Route::get('memo-employees', [MemoController::class, 'employees'])
        ->name('memos.employees');

    Route::post('create-memo', [MemoController::class, 'store'])
        ->name('memos.store');

    Route::post('memo-decision', [MemoController::class, 'decide'])
        ->name('memos.decide');

    Route::post('delete-memo', [MemoController::class, 'destroy'])
        ->name('memos.delete');

    Route::get('memos/{memo}/attachments/{attachment}', [MemoController::class, 'attachment'])
        ->whereNumber(['memo', 'attachment'])
        ->name('memos.attachment');

    Route::get('memos/{memo}/response-attachments/{attachment}', [MemoController::class, 'responseAttachment'])
        ->whereNumber(['memo', 'attachment'])
        ->name('memos.response-attachment');

    Route::get('memo-categories', [MemoOffenseCategoryController::class, 'load'])
        ->name('memo-categories.load');

    Route::post('memo-categories', [MemoOffenseCategoryController::class, 'store'])
        ->name('memo-categories.store');

    Route::put('memo-categories', [MemoOffenseCategoryController::class, 'update'])
        ->name('memo-categories.update');

    Route::delete('memo-categories', [MemoOffenseCategoryController::class, 'destroy'])
        ->name('memo-categories.delete');

    Route::get('memo-severity-levels', [MemoSeverityLevelController::class, 'load'])
        ->name('memo-severity-levels.load');

    Route::post('memo-severity-levels', [MemoSeverityLevelController::class, 'store'])
        ->name('memo-severity-levels.store');

    Route::put('memo-severity-levels', [MemoSeverityLevelController::class, 'update'])
        ->name('memo-severity-levels.update');

    Route::delete('memo-severity-levels', [MemoSeverityLevelController::class, 'destroy'])
        ->name('memo-severity-levels.delete');

    Route::get('announcements', [AnnouncementController::class, 'index'])
        ->name('announcements.index');

    // Events
    Route::get('events', [EventController::class, 'index'])
        ->name('events.index')
        ->middleware('permission:view events');
    Route::get('load-events', [EventController::class, 'load'])
        ->name('events.load')
        ->middleware('permission:view events');
    Route::post('create-event', [EventController::class, 'store'])
        ->name('events.store')
        ->middleware('permission:create events');
    Route::put('update-event', [EventController::class, 'update'])
        ->name('events.update')
        ->middleware('permission:update events');
    Route::post('delete-event', [EventController::class, 'destroy'])
        ->name('events.destroy')
        ->middleware('permission:delete events');

    Route::get('load-announcements', [AnnouncementController::class, 'load'])
        ->name('announcements.load');

    Route::get('announcement-employees', [AnnouncementController::class, 'employees'])
        ->name('announcements.employees');

    Route::post('create-announcement', [AnnouncementController::class, 'store'])
        ->name('announcements.store');

    Route::post('update-announcement', [AnnouncementController::class, 'update'])
        ->name('announcements.update');

    Route::post('delete-announcement', [AnnouncementController::class, 'destroy'])
        ->name('announcements.delete');

    Route::get('announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'attachment'])
        ->whereNumber(['announcement', 'attachment'])
        ->name('announcements.attachment');




    // Employee
    Route::get('employee', [EmployeeController::class, 'index'])
        ->name('employee.index')
        ->middleware('permission:view employee');

    Route::get('load-employee-remark', [EmployeeController::class, 'loadEmployeeRemark'])
        ->name('employee.load-employee-remark')
        ->middleware('permission:view employee');

    Route::get('load-employee', [EmployeeController::class, 'loadEmployee'])
        ->name('employee.load-employee')
        ->middleware('permission:view employee');

    // Route::get('profile/{id}', [EmployeeController::class, 'profile'])
    //     ->name('employee.profile')
    //     ->middleware('permission:view employee');

    Route::get('edit/{id}', [EmployeeController::class, 'edit'])
        ->name('employee.edit')
        ->middleware('permission:update employee');

    Route::delete('delete/{id}', [EmployeeController::class, 'destroy'])
        ->name('employee.delete')
        ->middleware('permission:delete employee');

    Route::post('store', [EmployeeController::class, 'store'])
        ->name('employee.store')
        ->middleware('permission:create employee|update employee');

    Route::post('toggle-active/{id}', [EmployeeController::class, 'toggleActive'])
        ->name('employee.toggle-active')
        ->middleware('permission:toggle employee active');

    Route::get('load-position', [EmployeeController::class, 'loadPosition'])
        ->name('employee.load-position')
        ->middleware('permission:view employee');

    Route::get('load-tax-exemption', [EmployeeController::class, 'loadTaxExemption'])
        ->name('employee.load-tax-exemption')
        ->middleware('permission:view employee');

    Route::get('loademstatus', [EmployeeController::class, 'loademstatus'])
        ->name('employee.loademstatus')
        ->middleware('permission:view employee');

    Route::get('load-sex', [EmployeeController::class, 'loadSex'])
        ->name('employee.load-sex')
        ->middleware('permission:view employee');

    Route::get('employee/account-data/{id}', [EmployeeController::class, 'accountData'])
    ->name('employee.account-data');

    Route::post('employee/save-account', [EmployeeController::class, 'saveAccount'])
    ->name('employee.save-account');

    Route::post('employee/{id}/201-file/attachments', [EmployeeController::class, 'save201Attachments'])
        ->name('employee.201.attachments.save')
        ->middleware('permission:update employee');

    Route::get('employee/{id}/201-file/attachments', [EmployeeController::class, 'list201Attachments'])
        ->name('employee.201.attachments.list')
        ->middleware('permission:view employee');

    Route::get('employee/{id}/201-file/attachments/{documentId}/open', [EmployeeController::class, 'open201Attachment'])
        ->name('employee.201.attachments.open')
        ->middleware('permission:view employee');

    Route::get('employee/{id}/201-file/preview', [EmployeeController::class, 'preview201File'])
        ->name('employee.201.preview')
        ->middleware('permission:view employee');

    Route::get('employee/{id}/201-file/pdf', [EmployeeController::class, 'download201FilePdf'])
        ->name('employee.201.pdf')
        ->middleware('permission:view employee');
});

});

});


Route::get('/', function () {
    if (Auth::check()) {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }
    return redirect()->route('login');
});
