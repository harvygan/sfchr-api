<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Mobile\Controllers\MobileApiController;
use App\Http\Mobile\Middleware\EnsureMobileJson;
use App\Http\Mobile\Middleware\AuthenticateMobileToken;


Route::get('/branches', [BranchController::class, 'getBranches'])
    ->middleware([EnsureMobileJson::class, 'mobile.auth:backoffice'])
    ->name('api.branches.index');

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
