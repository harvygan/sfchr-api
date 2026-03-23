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

use App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction;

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

//FOR EMPLOYEE LIST MODAL
use App\Http\Controllers\Pages\Report\employee\ReportEmployeeController;

use App\Http\Controllers\Pages\Report\employee\EmployeeBirthdayofTheMonthController;
use App\Http\Controllers\Pages\Report\employee\EmployeeInformationController;
use App\Http\Controllers\Pages\Report\employee\DeductionLeaveController;

use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditIndividual;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonitoring;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonthly;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditSummary;

use App\Http\Controllers\Pages\Report\loan\ReportBranchController;
use App\Http\Controllers\Pages\Report\loan\IndividualController;
use App\Http\Controllers\Pages\Report\loan\MonthlyPeriodController;
use App\Http\Controllers\Pages\Report\loan\ReportSummaryController;

//EMPLOYEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEE
use App\Http\Controllers\Employee_Pages\EmployeeLeaveController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController;
use App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimController;
use App\Http\Controllers\Employee_Pages\EmployeeTravelOrderApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeLeaveApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessApprovalController;
use App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController;

use App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimApprovalController;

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




Route::prefix('employee_page')
    ->name('employee_page.')
    ->middleware('role:employee')
    ->group(function () {

        Route::prefix('filling')
            ->name('filling.')
            ->group(function () {

                Route::prefix('leave')
                    ->name('leave.')
                    ->group(function () {
                        Route::get('/', [EmployeeLeaveController::class, 'index'])
                            ->name('index')
                            ->middleware('permission:view employee leave');

                        Route::get('/list', [EmployeeLeaveController::class, 'list'])
                            ->name('list')
                            ->middleware('permission:view employee leave');

                        Route::get('/balance', [EmployeeLeaveController::class, 'balance'])
                            ->name('balance')
                            ->middleware('permission:view employee leave');

                        Route::get('/employees', [EmployeeLeaveController::class, 'employees'])
                            ->name('employees')
                            ->middleware('permission:create employee leave|edit employee leave');

                        Route::post('/store', [EmployeeLeaveController::class, 'store'])
                            ->name('store')
                            ->middleware('permission:create employee leave');

                        Route::get('/{leave}/dtr-form', [EmployeeLeaveController::class, 'dtrForm'])
                            ->name('dtr-form')
                            ->middleware('permission:set leave dtr');

                        Route::post('/{leave}/dtr-save', [EmployeeLeaveController::class, 'saveDtr'])
                            ->name('dtr-save')
                            ->middleware('permission:set leave dtr');

                        Route::get('/{leave}', [EmployeeLeaveController::class, 'show'])
                            ->name('show')
                            ->middleware('permission:edit employee leave');

                        Route::put('/{leave}', [EmployeeLeaveController::class, 'update'])
                            ->name('update')
                            ->middleware('permission:edit employee leave');

                        Route::delete('/{leave}', [EmployeeLeaveController::class, 'destroy'])
                            ->name('destroy')
                            ->middleware('permission:delete employee leave');
                    });

                Route::prefix('travel_order')
                    ->name('travel_order.')
                    ->middleware('permission:employee filling travel order')
                    ->group(function () {
                        Route::get('/', [EmployeeTravelOrderController::class, 'index'])->name('index');
                        Route::get('/list', [EmployeeTravelOrderController::class, 'list'])->name('list');
                        Route::get('/employees', [EmployeeTravelOrderController::class, 'employees'])->name('employees');

                        Route::get('/show/{id}', [EmployeeTravelOrderController::class, 'show'])
                            ->whereNumber('id')
                            ->name('show');

                        Route::post('/store', [EmployeeTravelOrderController::class, 'store'])->name('store');

                        Route::delete('/delete/{id}', [EmployeeTravelOrderController::class, 'destroy'])
                            ->whereNumber('id')
                            ->name('destroy');

                        Route::get('/{id}/itineraries', [EmployeeTravelOrderController::class, 'itineraries'])
                            ->whereNumber('id')
                            ->name('itineraries');

                        Route::post('/{id}/itineraries', [EmployeeTravelOrderController::class, 'storeItinerary'])
                            ->whereNumber('id')
                            ->name('itineraries.store');

                        Route::delete('/{id}/itineraries/{itineraryId}', [EmployeeTravelOrderController::class, 'destroyItinerary'])
                            ->whereNumber('id')
                            ->whereNumber('itineraryId')
                            ->name('itineraries.destroy');

                        Route::get('/{id}/print', [EmployeeTravelOrderController::class, 'print'])
                            ->whereNumber('id')
                            ->name('print');
                    });


                Route::prefix('official_business')
                    ->name('official_business.')
                    ->middleware(['auth'])
                    ->group(function () {
                        Route::get('index', [EmployeeOfficialBusinessController::class, 'index'])
                            ->name('index')
                            ->middleware('permission:view employee official business');

                        Route::get('list', [EmployeeOfficialBusinessController::class, 'list'])
                            ->name('list')
                            ->middleware('permission:view employee official business');

                        Route::get('show/{id}', [EmployeeOfficialBusinessController::class, 'show'])
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:view employee official business');

                        Route::post('store', [EmployeeOfficialBusinessController::class, 'store'])
                            ->name('store')
                            ->middleware('permission:employee filling official business');

                        Route::delete('delete/{id}', [EmployeeOfficialBusinessController::class, 'delete'])
                            ->whereNumber('id')
                            ->name('delete')
                            ->middleware('permission:employee filling official business');
                    });

                Route::prefix('overtime_request')
                    ->name('overtime_request.')
                    ->group(function () {
                        Route::get('index', [EmployeeOvertimeRequestController::class, 'index'])
                            ->name('index')
                            ->middleware('permission:view employee overtime request');

                        Route::get('list', [EmployeeOvertimeRequestController::class, 'list'])
                            ->name('list')
                            ->middleware('permission:view employee overtime request');

                        Route::get('show/{id}', [EmployeeOvertimeRequestController::class, 'show'])
                            ->whereNumber('id')
                            ->name('show')
                            ->middleware('permission:view employee overtime request');

                        Route::get('employees', [EmployeeOvertimeRequestController::class, 'employees'])
                            ->name('employees')
                            ->middleware('permission:view employee overtime request');

                        Route::post('store', [EmployeeOvertimeRequestController::class, 'store'])
                            ->name('store')
                            ->middleware('permission:employee filling overtime request');

                        Route::delete('delete/{id}', [EmployeeOvertimeRequestController::class, 'destroy'])
                            ->whereNumber('id')
                            ->name('delete')
                            ->middleware('permission:employee filling overtime request');
                        });

                Route::prefix('overtime_claim')
                    ->name('overtime_claim.')
                    ->group(function () {
                        Route::get('/', [EmployeeOvertimeClaimController::class, 'index'])
                            ->middleware('permission:view employee overtime claim')
                            ->name('index');

                        Route::get('/list', [EmployeeOvertimeClaimController::class, 'list'])
                            ->middleware('permission:view employee overtime claim')
                            ->name('list');

                        Route::get('/{id}/modal', [EmployeeOvertimeClaimController::class, 'showClaimModal'])
                            ->whereNumber('id')
                            ->middleware('permission:view employee overtime claim')
                            ->name('modal');

                        Route::post('/{id}/claim', [EmployeeOvertimeClaimController::class, 'claimOvertime'])
                            ->whereNumber('id')
                            ->middleware('permission:claim employee overtime claim')
                            ->name('claim');

                        Route::delete('/{id}', [EmployeeOvertimeClaimController::class, 'destroy'])
                            ->whereNumber('id')
                            ->middleware('permission:delete employee overtime claim')
                            ->name('destroy');
                    });

        });

                    Route::prefix('approval/travel_order')
                        ->name('approval.travel_order.')
                        ->middleware('permission:employee approval travel order')
                        ->group(function () {
                            Route::get('/', [EmployeeTravelOrderApprovalController::class, 'index'])->name('index');
                            Route::get('/list', [EmployeeTravelOrderApprovalController::class, 'list'])->name('list');

                            Route::get('/show/{id}', [EmployeeTravelOrderApprovalController::class, 'show'])
                                ->whereNumber('id')
                                ->name('show');

                            Route::post('/approve/{id}', [EmployeeTravelOrderApprovalController::class, 'approve'])
                                ->whereNumber('id')
                                ->name('approve');

                            Route::post('/disapprove/{id}', [EmployeeTravelOrderApprovalController::class, 'disapprove'])
                                ->whereNumber('id')
                                ->name('disapprove');
                        });
        Route::prefix('approval')
            ->name('approval.')
            ->group(function () {

                Route::prefix('leave')
                    ->name('leave.')
                    ->middleware('permission:employee approval leave')
                    ->group(function () {

                        Route::get('/', [EmployeeLeaveApprovalController::class, 'index'])
                            ->name('index');
                        Route::get('/list', [EmployeeLeaveApprovalController::class, 'list'])
                            ->name('list');
                        Route::get('/{leave}', [EmployeeLeaveApprovalController::class, 'show'])
                            ->name('show');
                        Route::post('/{leave}/approve', [EmployeeLeaveApprovalController::class, 'approve'])
                            ->name('approve');
                        Route::post('/{leave}/disapprove', [EmployeeLeaveApprovalController::class, 'disapprove'])
                            ->name('disapprove');
                    });
            });

                    Route::prefix('approval/official_business')
                        ->name('approval.official_business.')
                        ->middleware(['auth', 'permission:employee approval official business'])
                        ->group(function () {

                            Route::get('/', [EmployeeOfficialBusinessApprovalController::class, 'index'])
                                ->name('index');
                            Route::get('/list', [EmployeeOfficialBusinessApprovalController::class, 'list'])
                                ->name('list');

                            Route::get('/show/{id}', [EmployeeOfficialBusinessApprovalController::class, 'show'])
                                ->whereNumber('id')
                                ->name('show');

                            Route::post('/note/{id}', [EmployeeOfficialBusinessApprovalController::class, 'note'])
                                ->whereNumber('id')
                                ->name('note');

                            Route::post('/disapprove/{id}', [EmployeeOfficialBusinessApprovalController::class, 'disapprove'])
                                ->whereNumber('id')
                                ->name('disapprove');
                        });

                        Route::prefix('approval/overtime_request')
                            ->name('approval.overtime_request.')
                            ->group(function () {
                                Route::get('index', [EmployeeOvertimeRequestApprovalController::class, 'index'])
                                    ->name('index')
                                    ->middleware('permission:employee approval overtime request');

                                Route::get('list', [EmployeeOvertimeRequestApprovalController::class, 'list'])
                                    ->name('list')
                                    ->middleware('permission:employee approval overtime request');

                                Route::get('show/{id}', [EmployeeOvertimeRequestApprovalController::class, 'show'])
                                    ->whereNumber('id')
                                    ->name('show')
                                    ->middleware('permission:employee approval overtime request');

                                Route::post('approve/{id}', [EmployeeOvertimeRequestApprovalController::class, 'approve'])
                                    ->whereNumber('id')
                                    ->name('approve')
                                    ->middleware('permission:employee approval overtime request');

                                Route::post('disapprove/{id}', [EmployeeOvertimeRequestApprovalController::class, 'disapprove'])
                                    ->whereNumber('id')
                                    ->name('disapprove')
                                    ->middleware('permission:employee approval overtime request');
                            });

                        Route::prefix('approval/overtime_claim')
                            ->name('approval.overtime_claim.')
                            ->group(function () {
                                Route::get('index', [EmployeeOvertimeClaimApprovalController::class, 'index'])
                                    ->name('index')
                                    ->middleware('permission:employee approval overtime claim');

                                Route::get('list', [EmployeeOvertimeClaimApprovalController::class, 'list'])
                                    ->name('list')
                                    ->middleware('permission:employee approval overtime claim');

                                Route::get('show/{id}', [EmployeeOvertimeClaimApprovalController::class, 'show'])
                                    ->whereNumber('id')
                                    ->name('show')
                                    ->middleware('permission:employee approval overtime claim');

                                Route::post('approve/{id}', [EmployeeOvertimeClaimApprovalController::class, 'approve'])
                                    ->whereNumber('id')
                                    ->name('approve')
                                    ->middleware('permission:employee approval overtime claim');

                                Route::post('disapprove/{id}', [EmployeeOvertimeClaimApprovalController::class, 'disapprove'])
                                    ->whereNumber('id')
                                    ->name('disapprove')
                                    ->middleware('permission:employee approval overtime claim');
                            });

    });

Route::prefix('report')
    ->name('report.')
    ->group(function () {
        Route::get('employee/list', [ReportEmployeeController::class, 'list'])
            ->name('employee.list');

        Route::prefix('payroll')
            ->name('payroll.')
            ->group(function () {
                Route::get('/', [PayrollController::class, 'index'])
                    ->middleware('permission:report payroll view')
                    ->name('index');

                Route::get('periods', [PayrollController::class, 'periods'])
                    ->middleware('permission:report payroll view')
                    ->name('periods');

                Route::get('list', [PayrollController::class, 'list'])
                    ->middleware('permission:report payroll view')
                    ->name('list');

                Route::get('download', [PayrollController::class, 'download'])
                    ->middleware('permission:report download payroll view')
                    ->name('download');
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

                Route::get('print/{employeeId}', [PayslipController::class, 'print'])
                    ->middleware('permission:report payslip view')
                    ->name('print');

                Route::get('print-all', [PayslipController::class, 'printAll'])
                    ->middleware('permission:report payslip view')
                    ->name('printAll');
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
        });

        // ========= OFFICIAL BUSINESS =========
        Route::prefix('OfficialBusiness')
            ->name('OfficialBusiness.')
            ->middleware(['auth', 'permission:report official business'])
            ->group(function () {

                Route::get('/', [DtrFillingOfficialBusiness::class, 'index'])->name('index');

                Route::get('/list', [DtrFillingOfficialBusiness::class, 'list'])->name('list');
        });

        // ========= OVERTIME CLAIM =========
        Route::prefix('OverTimeClaim')
            ->name('OverTimeClaim.')
            ->middleware(['auth', 'permission:report overtime claim'])
            ->group(function () {
                Route::get('/', [DtrFillingOvertimeClaimController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingOvertimeClaimController::class, 'list'])->name('list');
        });

        // ========= OVERTIME REQUEST =========
        Route::prefix('OverTimeRequest')
            ->name('OverTimeRequest.')
            ->middleware(['auth', 'permission:report overtime request'])
            ->group(function () {
                Route::get('/', [DtrFillingOvertimeRequestController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingOvertimeRequestController::class, 'list'])->name('list');
        });

        // ========= TRAVEL ORDER =========
        Route::prefix('TravelOrder')
            ->name('TravelOrder.')
            ->middleware(['auth', 'permission:report travel order'])
            ->group(function () {
                Route::get('/', [DtrFillingTravelOrderController::class, 'index'])->name('index');
                Route::get('/list', [DtrFillingTravelOrderController::class, 'list'])->name('list');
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

                Route::get('download', [LeaveCreditMonitoring::class, 'download'])
                    ->middleware('permission:report download leave credit monitoring')
                    ->name('download');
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

             // ======= DTR RECORD =======
                Route::get('dtr_record', [DtrRecordController::class, 'index'])
                    ->name('dtr_record.index');

                Route::get('dtr_record/branches', [DtrRecordController::class, 'branches'])
                    ->name('dtr_record.branches');

                Route::get('dtr_record/departments', [DtrRecordController::class, 'departments'])
                    ->name('dtr_record.departments');

                Route::get('dtr_record/deductions', [DtrRecordController::class, 'deductions'])
                    ->name('dtr_record.deductions');

                Route::get('dtr_record/benefits', [DtrRecordController::class, 'benefits'])
                    ->name('dtr_record.benefits');


                Route::get('dtr_record/load', [DtrRecordController::class, 'load'])
                    ->name('dtr_record.load');
                Route::post('dtr_record/import', [DtrRecordController::class, 'import'])
                    ->name('dtr_record.import');

                Route::delete('dtr_record/delete', [DtrRecordController::class, 'deleteBatch'])
                    ->name('dtr_record.delete');
                Route::delete('dtr_record/delete-one', [DtrRecordController::class, 'deleteOne'])
                    ->name('dtr_record.delete_one');


                Route::get('dtr_record/monthly-list', [DtrRecordController::class, 'monthlyList'])
                    ->name('dtr_record.monthly.list');
                Route::get('dtr_record/dtr-all', [DtrRecordController::class, 'dtrAll'])
                    ->name('dtr_record.dtr_all');


                Route::get('dtr_record/adjustment-grid', [DtrRecordController::class, 'adjustmentGrid'])
                    ->name('dtr_record.adjustment_grid');

                Route::post('dtr_record/verify-adjust-password', [DtrRecordController::class, 'verifyAdjustPassword'])
                    ->name('dtr_record.verify_adjust_password');

                Route::post('dtr_record/update-adjustment', [DtrRecordController::class, 'updateAdjustment'])
                    ->name('dtr_record.update_adjustment');


                Route::get('dtr_record/print-one', [DtrRecordController::class, 'printOne'])
                    ->name('dtr_record.print_one');

                Route::get('dtr_record/print-all', [DtrRecordController::class, 'printAll'])
                    ->name('dtr_record.print_all');


                Route::post('dtr_record/evaluate', [DtrRecordController::class, 'evaluateAll'])
                    ->name('dtr_record.evaluate');

                Route::post('dtr_record/evaluate-monthly-all', [DtrRecordController::class, 'evaluateMonthlyAll'])
                    ->name('dtr_record.evaluate.monthly.all');

                Route::post('dtr_record/evaluate-one', [DtrRecordController::class, 'evaluateOne'])
                    ->name('dtr_record.evaluate.one');

                Route::post('dtr_record/evaluate-ot-one', [DtrRecordController::class, 'evaluateOtOne'])
                    ->name('dtr_record.evaluate.ot.one');

                Route::get('dtr_record/late-breakdown', [DtrRecordController::class, 'lateBreakdown'])
                    ->name('dtr_record.late_breakdown');

                Route::get('dtr_record/ot-breakdown', [DtrRecordController::class, 'otBreakdown'])
                    ->name('dtr_record.ot_breakdown');


                Route::get('dtr_record/late-post-form', [DtrRecordController::class, 'latePostForm'])
                    ->name('dtr_record.late_post_form');

                Route::post('dtr_record/late-post-salary', [DtrRecordController::class, 'latePostSalary'])
                    ->name('dtr_record.late_post_salary');

                Route::post('dtr_record/late-post-leave', [DtrRecordController::class, 'latePostLeave'])
                    ->name('dtr_record.late_post_leave');

                Route::get('dtr_record/late-post-history', [DtrRecordController::class, 'latePostHistory'])
                    ->name('dtr_record.late_post_history');

                Route::delete('dtr_record/late-post-history-delete', [DtrRecordController::class, 'deleteLatePostHistory'])
                    ->name('dtr_record.late_post_history_delete');


                Route::get('dtr_record/ot-post-form', [DtrRecordController::class, 'otPostForm'])
                    ->name('dtr_record.ot_post_form');

                Route::post('dtr_record/ot-post-save', [DtrRecordController::class, 'otPostSave'])
                    ->name('dtr_record.ot_post_save');

                Route::get('dtr_record/ot-post-history', [DtrRecordController::class, 'otPostHistory'])
                    ->name('dtr_record.ot_post_history');

                Route::delete('dtr_record/ot-post-history-delete', [DtrRecordController::class, 'deleteOtPostHistory'])
                    ->name('dtr_record.ot_post_history_delete');


                // ===== LATE RECORD =====
                Route::get('late_record', [DtrLateRecordController::class, 'index'])
                    ->name('late_record.index');

                Route::get('late_record/load', [DtrLateRecordController::class, 'load'])
                    ->name('late_record.load');

                Route::get('late_record/deductions', [DtrLateRecordController::class, 'deductions'])
                    ->name('late_record.deductions');

                Route::get('late_record/post-form', [DtrLateRecordController::class, 'latePostForm'])
                    ->name('late_record.post_form');

                Route::post('late_record/post-salary', [DtrLateRecordController::class, 'latePostSalary'])
                    ->name('late_record.post_salary');

                Route::post('late_record/post-leave', [DtrLateRecordController::class, 'latePostLeave'])
                    ->name('late_record.post_leave');

                Route::get('late_record/posted-list', [DtrLateRecordController::class, 'latePostedList'])
                    ->name('late_record.posted_list');

                Route::delete('late_record/posted-delete', [DtrLateRecordController::class, 'deletePosted'])
                    ->name('late_record.posted_delete');



                 // ===== DTR OVERTIME =====
                Route::get('overtime_record', [DtrOvertimeController::class, 'index'])
                    ->name('overtime_record.index');

                Route::get('overtime_record/load', [DtrOvertimeController::class, 'load'])
                    ->name('overtime_record.load');

                Route::get('overtime_record/benefits', [DtrOvertimeController::class, 'benefitTypes'])
                    ->name('overtime_record.benefits');

                Route::get('overtime_record/post-form', [DtrOvertimeController::class, 'postForm'])
                    ->name('overtime_record.post_form');

                Route::post('overtime_record/post-save', [DtrOvertimeController::class, 'postSave'])
                    ->name('overtime_record.post_save');
                });


      Route::prefix('dtr_filling')
        ->name('dtr_filling.')
        ->group(function () {


            // ======= DTR ADJUSTMENT =======
                Route::get('dtr_adjustment', [DtrAdjustmentController::class, 'index'])
                ->name('dtr_adjustment.index');

                Route::get('dtr_adjustment/list', [DtrAdjustmentController::class, 'load'])
                    ->name('dtr_adjustment.list');

                Route::post('dtr_adjustment/store', [DtrAdjustmentController::class, 'store'])
                    ->name('dtr_adjustment.store');

                Route::get('dtr_adjustment/show/{id}', [DtrAdjustmentController::class, 'show'])
                    ->name('dtr_adjustment.show');

                Route::delete('dtr_adjustment/delete', [DtrAdjustmentController::class, 'deleteBatch'])
                    ->name('dtr_adjustment.delete');

                  // ===== DTR LEAVE =====
                Route::prefix('leave')
                    ->name('leave.')
                    ->middleware('permission:transaction leave')
                    ->group(function () {
                        Route::get('/', [LeaveController::class, 'index'])->name('index');
                        Route::get('/load', [LeaveController::class, 'loadPending'])->name('load');
                        Route::get('/approved', [LeaveController::class, 'loadApproved'])->name('approved');
                        Route::get('/disapproved', [LeaveController::class, 'loadDisapproved'])->name('disapproved');
                        Route::get('/{leave}', [LeaveController::class, 'show'])->name('show');
                        Route::post('/approve', [LeaveController::class, 'approve'])->name('approve');
                        Route::post('/disapprove', [LeaveController::class, 'disapprove'])->name('disapprove');
                    });

                // ===== OB TIME =====
                Route::get('ob_time', [ObTimeController::class, 'index'])
                    ->name('ob_time.index')
                    ->middleware('permission:transaction official business');

                Route::get('ob_time/load', [ObTimeController::class, 'load'])
                    ->name('ob_time.load')
                    ->middleware('permission:transaction official business');

                Route::get('ob_time/show/{id}', [ObTimeController::class, 'show'])
                    ->whereNumber('id')
                    ->name('ob_time.show')
                    ->middleware('permission:transaction official business');

                Route::post('ob_time/store', [ObTimeController::class, 'store'])
                    ->name('ob_time.store')
                    ->middleware('permission:transaction official business');

                Route::delete('ob_time/delete', [ObTimeController::class, 'deleteBatch'])
                    ->name('ob_time.delete')
                    ->middleware('permission:transaction official business');

                   // ===== OVERTIME CLAIM =====
                Route::get('overtime_claim', [OvertimeClaimController::class, 'index'])->name('overtime_claim.index');
                Route::get('overtime_claim/load', [OvertimeClaimController::class, 'load'])->name('overtime_claim.load');
                Route::get('overtime_claim/approved', [OvertimeClaimController::class, 'approved'])->name('overtime_claim.approved');
                Route::get('overtime_claim/disapproved', [OvertimeClaimController::class, 'disapproved'])->name('overtime_claim.disapproved');

                  // ===== OVERTIME REQUEST =====
                Route::prefix('overtime_request')
                    ->name('overtime_request.')
                    ->group(function () {
                        Route::get('/', [OvertimeRequestController::class, 'index'])
                            ->name('index')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/load', [OvertimeRequestController::class, 'load'])
                            ->name('load')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/approved', [OvertimeRequestController::class, 'approved'])
                            ->name('approved')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/{id}/modal', [OvertimeRequestController::class, 'showProcessModal'])
                            ->whereNumber('id')
                            ->name('modal')
                            ->middleware('permission:view overtime request transaction');

                        Route::get('/benefits/options', [OvertimeRequestController::class, 'benefitOptions'])
                            ->name('benefits')
                            ->middleware('permission:view overtime request transaction');

                        Route::post('/{id}/process', [OvertimeRequestController::class, 'process'])
                            ->whereNumber('id')
                            ->name('process')
                            ->middleware('permission:process overtime request transaction');
                    });

                // ===== TRAVEL ORDER =====
                        Route::get('travel_order', [TravelOrderController::class, 'index'])->name('travel_order.index');
                        Route::get('travel_order/load', [TravelOrderController::class, 'load'])->name('travel_order.load');
                        Route::get('travel_order/employees', [TravelOrderController::class, 'employees'])->name('travel_order.employees');
                        Route::get('travel_order/show/{id}', [TravelOrderController::class, 'show'])->whereNumber('id')->name('travel_order.show');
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
                Route::get('salary/breakdown', [PayrollSalaryController::class, 'breakdown'])->name('salary.breakdown');
                Route::get('salary/detail', [PayrollSalaryController::class, 'detail'])->name('salary.detail');


                // ===== PAYROLL SHEET =====
                Route::get('payroll_sheet', [PayrollSheetController::class, 'index'])->name('payroll_sheet.index');
                Route::get('payroll_sheet/load', [PayrollSheetController::class, 'load'])->name('payroll_sheet.load');
                Route::post('payroll_sheet/toggle-hold', [PayrollSheetController::class, 'toggleHold'])->name('payroll_sheet.toggle_hold');
                Route::post('payroll_sheet/release', [PayrollSheetController::class, 'release'])->name('payroll_sheet.release');
                Route::get('payroll_sheet/download/{type}', [PayrollSheetController::class, 'download'])->name('payroll_sheet.download');
                Route::get('payroll_sheet/print', [PayrollSheetController::class, 'print'])->name('payroll_sheet.print');



                // ===== OTHER BENEFITS =====
                Route::get('other_benefits', [OtherBenefitsController::class, 'index'])->name('other_benefits.index');
                Route::get('other_benefits/branches', [OtherBenefitsController::class, 'branches'])->name('other_benefits.branches');
                Route::get('other_benefits/departments', [OtherBenefitsController::class, 'departments'])->name('other_benefits.departments');
                Route::get('other_benefits/load', [OtherBenefitsController::class, 'load'])->name('other_benefits.load');
                Route::post('other_benefits/store', [OtherBenefitsController::class, 'store'])->name('other_benefits.store');
                Route::get('other_benefits/download/{type}', [OtherBenefitsController::class, 'download'])->name('other_benefits.download');
                Route::get('other_benefits/print', [OtherBenefitsController::class, 'print'])->name('other_benefits.print');


            });


    Route::prefix('loan')
        ->name('loan.')
        ->group(function () {
              // ======= LOAN =======
            Route::get('/', [LoanController::class, 'index'])->name('index')->middleware('permission:transother loan');
            Route::get('/load', [LoanController::class, 'load'])->name('load')->middleware('permission:transother loan');
            Route::get('/get', [LoanController::class, 'get'])->name('get')->middleware('permission:transother loan upd');
            Route::get('/deductions', [LoanController::class, 'deductions'])->name('deductions')->middleware('permission:transother loan');
            Route::get('/employees', [LoanController::class, 'employees'])->name('employees')->middleware('permission:transother loan');
            Route::post('/store', [LoanController::class, 'store'])->name('store')->middleware('permission:transother loan add');
            Route::post('/update', [LoanController::class, 'update'])->name('update')->middleware('permission:transother loan upd');
            Route::post('/delete', [LoanController::class, 'delete'])->name('delete')->middleware('permission:transother loan del');
            Route::get('/schedule/load', [LoanController::class, 'loandeducsched'])->name('schedule.load')->middleware('permission:transother loan upd');
            Route::post('/schedule/save', [LoanController::class, 'loandeducschedSave'])->name('schedule.save')->middleware('permission:transother loan upd');
            Route::post('/schedule/delete', [LoanController::class, 'loandeducschedDel'])->name('schedule.delete')->middleware('permission:transother loan upd');
            Route::post('/schedule/delete-row', [LoanController::class, 'loandeducschedDelRow'])->name('schedule.delete-row')->middleware('permission:transother loan upd');
            });



    Route::prefix('holiday')
        ->name('holiday.')
        ->group(function () {
            // ======= HOLIDAY =======
            Route::get('/', [HolidayController::class, 'index'])->name('index')->middleware('permission:transother holiday');
            Route::get('/load', [HolidayController::class, 'load'])->name('load')->middleware('permission:transother holiday');
            Route::get('/branch-list', [HolidayController::class, 'branches'])->name('branch-list')->middleware('permission:transother holiday');
            Route::post('/add', [HolidayController::class, 'add'])->name('add')->middleware('permission:transother holiday add');
            Route::post('/update', [HolidayController::class, 'save'])->name('update')->middleware('permission:transother holiday upd');
            Route::delete('/delete', [HolidayController::class, 'destroy'])->name('delete')->middleware('permission:transother holiday del');
            });

// ======= MemberObligatoryDeduction =======
Route::get('member_obligatory_deduction', [MemberObligatoryDeduction::class, 'index'])
->name('member_obligatory_deduction')
    ->middleware('permission:transother oblideduc');

Route::get('member_obligatory_deduction/deductions', [MemberObligatoryDeduction::class, 'deductions'])
    ->name('member_obligatory_deduction.deductions')
    ->middleware('permission:transother oblideduc');

Route::get('member_obligatory_deduction/load', [MemberObligatoryDeduction::class, 'load'])
    ->name('member_obligatory_deduction.load')
    ->middleware('permission:transother oblideduc');

Route::get('member_obligatory_deduction/employees', [MemberObligatoryDeduction::class, 'employees'])
    ->name('member_obligatory_deduction.employees')
    ->middleware('permission:transother oblideduc');

Route::post('member_obligatory_deduction/save', [MemberObligatoryDeduction::class, 'save'])
    ->name('member_obligatory_deduction.save')
    ->middleware('permission:transother oblideduc upd');

Route::delete('member_obligatory_deduction/delete', [MemberObligatoryDeduction::class, 'destroy'])
    ->name('member_obligatory_deduction.delete')
    ->middleware('permission:transother oblideduc upd');


    Route::prefix('employee')
        ->name('employee.')
        ->group(function(){

         // ======= ADJUSTMENT BENEFITS =======
        Route::get('adjustment_benefits', [AdjustmentBenefitsController::class, 'index'])->name('adjustmentbenefits.index')->middleware('permission:view adjustment benefit');
        Route::get('adjustment_benefits/list', [AdjustmentBenefitsController::class, 'list'])->name('adjustment_benefits.list')->middleware('permission:view adjustment benefit');
        Route::get('adjustment_benefits/employee-list', [AdjustmentBenefitsController::class, 'employeeList'])->name('adjustment_benefits.employee-list')->middleware('permission:view adjustment benefit');
        Route::get('adjustment_benefits/{id}', [AdjustmentBenefitsController::class, 'show'])->name('adjustment_benefits.show')->middleware('permission:view adjustment benefit');
        Route::post('adjustment_benefits/store', [AdjustmentBenefitsController::class, 'store'])->name('adjustment_benefits.store')->middleware('permission:create adjustment benefit');
        Route::put('adjustment_benefits/update/{id}', [AdjustmentBenefitsController::class, 'update'])->name('adjustment_benefits.update')->middleware('permission:update adjustment benefit');
        Route::delete('adjustment_benefits/delete/{id}', [AdjustmentBenefitsController::class, 'destroy'])->name('adjustment_benefits.destroy')->middleware('permission:delete adjustment benefit');


        // ======= ADJUSTMENT DEDUCTIONS =======
        Route::get('adjustment_deductions', [AdjustmentDeductionController::class, 'index'])->name('adjustment_deductions.index')->middleware('permission:view adjustment deduction');
        Route::get('adjustment_deductions/list', [AdjustmentDeductionController::class, 'list'])->name('adjustment_deductions.list')->middleware('permission:view adjustment deduction');
        Route::get('adjustment_deductions/employee-list', [AdjustmentDeductionController::class, 'employeeList'])->name('adjustment_deductions.employee-list')->middleware('permission:view adjustment deduction');
        Route::get('adjustment_deductions/{id}', [AdjustmentDeductionController::class, 'show'])->name('adjustment_deductions.show')->middleware('permission:view adjustment deduction');
        Route::post('adjustment_deductions/store', [AdjustmentDeductionController::class, 'store'])->name('adjustment_deductions.store')->middleware('permission:create adjustment deduction');
        Route::put('adjustment_deductions/update/{id}', [AdjustmentDeductionController::class, 'update'])->name('adjustment_deductions.update')->middleware('permission:update adjustment deduction');
        Route::delete('adjustment_deductions/delete/{id}', [AdjustmentDeductionController::class, 'destroy'])->name('adjustment_deductions.destroy')->middleware('permission:delete adjustment deduction');

        // ======= BENEFITS =======
        Route::get('benefits', [BenefitsController::class, 'index'])->name('benefits.index')->middleware('permission:view employee benefits');
        Route::get('benefits/branches', [BenefitsController::class, 'branches'])->name('benefits.branches')->middleware('permission:view employee benefits');
        Route::get('benefits/departments', [BenefitsController::class, 'departments'])->name('benefits.departments')->middleware('permission:view employee benefits');
        Route::get('benefits/list', [BenefitsController::class, 'list'])->name('benefits.list')->middleware('permission:view employee benefits');
        Route::post('benefits/save-cell', [BenefitsController::class, 'saveCell'])->name('benefits.save-cell')->middleware('permission:update employee benefits');

        // ======= DTR SCHEDULE =======
        Route::get('dtr-schedule', [DtrScheduleController::class, 'index'])->name('dtr-schedule.index')->middleware('permission:view dtr schedule');
        Route::get('dtr-schedule/list', [DtrScheduleController::class, 'list'])->name('dtr-schedule.list')->middleware('permission:view dtr schedule');
        Route::get('dtr-schedule/get-schedule', [DtrScheduleController::class, 'getSchedule'])->name('dtr-schedule.get-schedule')->middleware('permission:view dtr schedule');
        Route::post('dtr-schedule/update-schedule', [DtrScheduleController::class, 'updateSchedule'])->name('dtr-schedule.update-schedule')->middleware('permission:update dtr schedule');
        Route::post('dtr-schedule/save-schedule', [DtrScheduleController::class, 'saveSchedule'])->name('dtr-schedule.save-schedule')->middleware('permission:update dtr schedule');


        // ======= LEAVE CREDIT =======
        Route::get('leave_credit', [LeaveCreditController::class, 'index'])->name('leave_credit.index');
        Route::get('leave_credit/branches', [LeaveCreditController::class, 'branches'])->name('leave_credit.branches');
        Route::get('leave_credit/departments', [LeaveCreditController::class, 'departments'])->name('leave_credit.departments');
        Route::get('leave_credit/list', [LeaveCreditController::class, 'list'])->name('leave_credit.list');
        Route::post('leave_credit/save', [LeaveCreditController::class, 'save'])->name('leave_credit.save');

         // ======= RESIGN =======
        Route::get('resign/employees/list', [ResignController::class, 'employees'])->name('resign.employees');
        Route::get('resign/remarks/list', [ResignController::class, 'remarks'])->name('resign.remarks');
        Route::resource('resign', ResignController::class);

        // ======= OBLIGATORY DEDUCTION =======
        Route::get('obligatory_deduction', [ObligatoryDeductionController::class, 'index'])->name('obligatory_deduction.index');
        Route::get('obligatory_deduction/branches', [ObligatoryDeductionController::class, 'branches'])->name('obligatory_deduction.branches');
        Route::get('obligatory_deduction/departments', [ObligatoryDeductionController::class, 'departments'])->name('obligatory_deduction.departments');
        Route::get('obligatory_deduction/list', [ObligatoryDeductionController::class, 'list'])->name('obligatory_deduction.list');
        Route::post('obligatory_deduction/update', [ObligatoryDeductionController::class, 'update'])->name('obligatory_deduction.update');
        Route::get('obligatory_deduction/additional/list', [ObligatoryDeductionController::class, 'additionalList'])->name('obligatory_deduction.additional.list');
        Route::post('obligatory_deduction/additional/save', [ObligatoryDeductionController::class, 'additionalSave'])->name('obligatory_deduction.additional.save');

        // ======= SALARY =======
        Route::get('salary', [SalaryController::class, 'index'])->name('salary.index');
        Route::get('salary/branches', [SalaryController::class, 'branches'])->name('salary.branches');
        Route::get('salary/departments', [SalaryController::class, 'departments'])->name('salary.departments');
        Route::get('salary/list', [SalaryController::class, 'list'])->name('salary.list');
        Route::post('salary/save', [SalaryController::class, 'save'])->name('salary.save');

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


Route::prefix('setup')
->name('setup.')
->group(function () {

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
        ->middleware('permission:create employee');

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
