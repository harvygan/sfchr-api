<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Mobile\Controllers\MobileApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeePayslipApiController;
use App\Http\Mobile\Middleware\EmployeePayslipFeatureGate;
use App\Http\Mobile\Middleware\EmployeePayslipResponseBoundary;
use App\Http\Mobile\Middleware\EmployeeFilingApiResponseBoundary;
use App\Http\Mobile\Middleware\EnsureMobileJson;
use App\Http\Mobile\Middleware\AuthenticateMobileToken;
use App\Http\Mobile\Middleware\RequireEmployeeMobileFilingWrites;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeLeaveApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeFilingApiController;


Route::get('/branches', [BranchController::class, 'getBranches'])
    ->middleware([EnsureMobileJson::class, 'mobile.auth:backoffice'])
    ->name('api.branches.index');

/*
 * Employee Payslip routes are registered behind a default-off feature gate.
 * The controller performs the single B2 permission/memo-policy evaluation.
 */
Route::prefix('me/payslips')
    ->middleware([
        EnsureMobileJson::class,
        EmployeePayslipResponseBoundary::class,
        EmployeePayslipFeatureGate::class,
        'mobile.auth:self',
    ])
    ->controller(EmployeePayslipApiController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('api.me.payslips.index');
        Route::get('/{id}', 'show')->name('api.me.payslips.show');
    });

/*
 * Direct HRMIS Leave API. These endpoints use the same persisted mobile
 * employee token and HRMIS Leave services as the website filing controller.
 */
Route::prefix('me/leave')
    ->middleware([EmployeeFilingApiResponseBoundary::class, EnsureMobileJson::class, 'mobile.auth:self'])
    ->group(function (): void {
        Route::get('/', [EmployeeLeaveApiController::class, 'index'])->name('api.me.leave.index');
        Route::get('/form-reference', [EmployeeFilingApiController::class, 'reference'])->defaults('service', 'leave')->name('api.me.leave.reference');
        Route::get('/credits', [EmployeeFilingApiController::class, 'leaveCredits'])->name('api.me.leave.credits');
        Route::post('/preview', [EmployeeFilingApiController::class, 'leavePreview'])->name('api.me.leave.preview');
        Route::get('/approver', [EmployeeFilingApiController::class, 'leaveApprover'])->name('api.me.leave.approver');
        Route::post('/', fn (\Illuminate\Http\Request $request, EmployeeFilingApiController $controller) => $controller->submit($request, 'leave'))->middleware(RequireEmployeeMobileFilingWrites::class)->name('api.me.leave.store');
        Route::get('/statuses', [EmployeeLeaveApiController::class, 'statuses'])->name('api.me.leave.statuses');
        Route::get('/{id}/status', [EmployeeLeaveApiController::class, 'statusDetail'])->whereNumber('id')->name('api.me.leave.status');
        Route::get('/{id}', [EmployeeLeaveApiController::class, 'show'])->whereNumber('id')->name('api.me.leave.show');
    });

/* Shared API adapters for the employee filing modules already used by HRMIS web. */
Route::prefix('mobile/me/filings')
    ->middleware([EmployeeFilingApiResponseBoundary::class, EnsureMobileJson::class, 'mobile.auth:self'])
    ->controller(EmployeeFilingApiController::class)
    ->group(function (): void {
        Route::get('/', 'catalog')->name('api.mobile.filings.catalog');
        Route::get('/{service}/reference', 'reference')->whereIn('service', ['travel-pass', 'official-business', 'overtime-request', 'cash-advance', 'company-loan', 'government-loan', 'retention-filing', 'retention-withdrawal'])->name('api.mobile.filings.reference');
        Route::get('/{service}/history', 'history')->whereIn('service', ['travel-pass', 'official-business', 'overtime-request', 'cash-advance', 'company-loan', 'government-loan', 'retention-filing', 'retention-withdrawal'])->name('api.mobile.filings.history');
        Route::post('/{service}/preview', 'preview')->whereIn('service', ['retention-filing'])->name('api.mobile.filings.preview');
        Route::post('/{service}', 'submit')->whereIn('service', ['travel-pass', 'official-business', 'overtime-request', 'cash-advance', 'company-loan', 'government-loan', 'retention-filing', 'retention-withdrawal'])->middleware(RequireEmployeeMobileFilingWrites::class)->name('api.mobile.filings.store');
        Route::get('/{service}/{id}', 'show')->whereIn('service', ['travel-pass', 'official-business', 'overtime-request', 'cash-advance', 'company-loan', 'government-loan', 'retention-filing', 'retention-withdrawal'])->whereNumber('id')->name('api.mobile.filings.show');
    });

/* Public liveness and authentication endpoints. */
Route::prefix('')->middleware(EnsureMobileJson::class)->controller(MobileApiController::class)->group(function () {
    Route::get('health', 'health');
    Route::get('time/now', 'time');
    Route::post('login', 'login');
});

/* Every private endpoint requires a persisted bearer token. */
Route::prefix('')->middleware([EnsureMobileJson::class, 'mobile.auth'])->controller(MobileApiController::class)->group(function () {
    Route::post('logout', 'logout')->middleware('activity.page.view');
    Route::post('employee/profile', 'profile');
    Route::post('location/my', 'location');
    Route::post('location/register', 'registerLocation');
    Route::post('register-device', 'registerDevice')->middleware('activity.page.view');
    Route::post('check-device', 'checkDevice');
    Route::post('unregister-device', 'unregisterDevice')->middleware('activity.page.view');
    Route::post('device-biometrics', 'deviceBiometrics')->middleware('activity.page.view');
    Route::post('device-fcm-token', 'fcm')->middleware('activity.page.view');
    Route::post('device-fcm-token/remove', 'removeFcmToken')->middleware('activity.page.view');
    Route::post('attendance/today', 'attendanceToday');
    Route::post('attendance/latest', 'attendanceLatest');
    Route::post('attendance/record', 'attendanceRecord')->middleware('activity.page.view');
    Route::post('attendance/history-my', fn (\Illuminate\Http\Request $r, MobileApiController $c) => $c->history($r, true));
    Route::post('attendance/month-status', 'monthStatus');
    Route::post('events/my', 'events');
    Route::post('events/details', 'eventDetails');
    Route::post('events/record', 'eventRecord')->middleware('activity.page.view');
    Route::get('notifications/my', 'notifications');
    Route::post('notifications/read', 'notificationRead')->middleware('activity.page.view');
});

/* These endpoints intentionally expose organization-wide status only to a
 * back-office token with the existing DTR permission. */
Route::prefix('')->middleware([EnsureMobileJson::class, 'mobile.auth:backoffice'])->controller(MobileApiController::class)->group(function () {
    Route::post('attendance/history-all', fn (\Illuminate\Http\Request $r, MobileApiController $c) => $c->history($r, false));
    Route::post('employees/status-today', 'statusToday');
    Route::post('overview/counts-today', 'countsToday');
});
