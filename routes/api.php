<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;
use App\Http\Mobile\Controllers\MobileApiController;
use App\Http\Mobile\Controllers\MobileFaceBiometricController;
use App\Http\Mobile\Controllers\MobileDeviceBiometricController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeePayslipApiController;
use App\Http\Mobile\Middleware\EmployeePayslipResponseBoundary;
use App\Http\Mobile\Middleware\EmployeeFilingApiResponseBoundary;
use App\Http\Mobile\Middleware\EnsureMobileJson;
use App\Http\Mobile\Middleware\AuthenticateMobileToken;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeLeaveApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeFilingApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeServicesApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeApprovalsApiController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeeNotificationsApiController;
use App\Http\Mobile\Controllers\EmployeePortal\MobileAppUpdateApiController;
use App\Http\Middleware\AuthenticateMobileUpdatePublisher;
use App\Http\Middleware\ValidateMobileAppDownloadSignature;


Route::get('/branches', [BranchController::class, 'getBranches'])
    ->middleware([EnsureMobileJson::class, 'mobile.auth:backoffice'])
    ->name('api.branches.index');

/* Employee Payslips use the same employee permission and account restriction
 * checks as the source web page; there is no separate mobile feature flag. */
Route::prefix('me/payslips')
    ->middleware([
        EnsureMobileJson::class,
        EmployeePayslipResponseBoundary::class,
        'mobile.auth:self',
    ])
    ->controller(EmployeePayslipApiController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('api.me.payslips.index');
        Route::get('/{id}', 'show')->name('api.me.payslips.show');
        Route::get('/{id}/download', 'download')->where('id', '[a-f0-9]{64}')->name('api.me.payslips.download');
    });

/* Employee Other Services adapters. Every endpoint is bound to the bearer
 * token's employee; mutations remain behind the separate fail-closed service
 * write switch. */
Route::prefix('me')
    ->middleware([EnsureMobileJson::class, 'mobile.auth:self'])
    ->controller(EmployeeServicesApiController::class)
    ->group(function (): void {
        Route::get('/pages', 'pages')->name('api.me.pages.index');
        Route::get('/dashboard', 'dashboard')->name('api.me.dashboard');
        Route::post('/profile/photo', 'updateProfilePhoto')->name('api.me.profile.photo.update');
        Route::get('/announcements', 'announcements')->name('api.me.announcements.index');
        Route::get('/announcements/{id}', 'announcement')->whereNumber('id')->name('api.me.announcements.show');
        Route::get('/announcements/{announcement}/attachments/{attachment}', 'announcementAttachment')
            ->whereNumber(['announcement', 'attachment'])->name('api.me.announcements.attachment');

        Route::get('/memos', 'memos')->name('api.me.memos.index');
        Route::post('/memos/{id}/acknowledge', 'acknowledgeMemo')->whereNumber('id')->name('api.me.memos.acknowledge');
        Route::post('/memos/{id}/respond', 'respondToMemo')->whereNumber('id')->name('api.me.memos.respond');
        Route::get('/memos/{memo}/attachments/{attachment}', 'memoAttachment')->whereNumber(['memo', 'attachment'])->name('api.me.memos.attachment');
        Route::get('/memos/{memo}/response-attachments/{attachment}', 'memoResponseAttachment')->whereNumber(['memo', 'attachment'])->name('api.me.memos.response_attachment');
        Route::get('/memos/{id}', 'memo')->whereNumber('id')->name('api.me.memos.show');

        Route::get('/issued-items', 'issuedItems')->name('api.me.issued_items.index');
        Route::get('/issued-items/options', 'issuedItemOptions')->name('api.me.issued_items.options');

        Route::get('/payables', 'payables')->name('api.me.payables.index');
        Route::get('/mydtr/download', 'mydtrDownload')->name('api.me.mydtr.download');
        Route::get('/government-loans', 'governmentLoans')->name('api.me.government_loans.index');
        Route::get('/government-loans/{id}', 'governmentLoan')->whereNumber('id')->name('api.me.government_loans.show');
        Route::get('/payables/company-loans/{id}', 'companyLoan')->whereNumber('id')->name('api.me.payables.company_loan');
        Route::get('/payables/government-loans/{id}', 'payableGovernmentLoan')->whereNumber('id')->name('api.me.payables.government_loan');
        Route::get('/payables/{id}/additional-deduction-cutoffs', 'additionalDeductionCutoffs')->whereNumber('id')->name('api.me.payables.additional_deduction_cutoffs');
        Route::post('/payables/{id}/additional-deduction', 'requestAdditionalDeduction')->whereNumber('id')->name('api.me.payables.additional_deduction');
        Route::get('/payables/company-loans/{id}/additional-deduction-periods', 'companyLoanAdditionalDeductionPeriods')->whereNumber('id')->name('api.me.payables.company_loan_additional_deduction_periods');
        Route::post('/payables/company-loans/{id}/additional-deduction', 'requestCompanyLoanAdditionalDeduction')->whereNumber('id')->name('api.me.payables.company_loan_additional_deduction');
        Route::get('/payables/{id}', 'payable')->whereNumber('id')->name('api.me.payables.show');

        Route::get('/retention/{action}', 'retention')->whereIn('action', ['summary', 'transactions', 'withdrawals', 'breakdown', 'authorizations'])->name('api.me.retention.index');
        Route::get('/retention/authorizations/{id}', 'retentionAuthorization')->whereNumber('id')->name('api.me.retention.authorization');
        Route::get('/retention/authorization-requests/{id}', 'retentionRequestAuthorization')->whereNumber('id')->name('api.me.retention.authorization_request');
        Route::post('/retention/authorizations/{id}/stop', 'stopRetention')->whereNumber('id')->name('api.me.retention.stop');

        Route::get('/authorization-to-deduct', 'chargeAuthorizations')->name('api.me.charge_authorizations.index');
        Route::get('/authorization-to-deduct/{id}/attachment', 'chargeAuthorizationAttachment')->whereNumber('id')->name('api.me.charge_authorizations.attachment');
        Route::get('/authorization-to-deduct/retention/{id}', 'retentionApprovalAuthorization')->whereNumber('id')->name('api.me.charge_authorizations.retention_show');
        Route::post('/authorization-to-deduct/retention/{id}/authorize', 'acknowledgeRetentionAuthorization')->whereNumber('id')->name('api.me.charge_authorizations.retention_authorize');
        Route::post('/authorization-to-deduct/retention/{id}/decline', 'declineRetentionAuthorization')->whereNumber('id')->name('api.me.charge_authorizations.retention_decline');
        Route::post('/authorization-to-deduct/{id}/authorize', 'authorizeCharge')->whereNumber('id')->name('api.me.charge_authorizations.authorize');
        Route::post('/authorization-to-deduct/{id}/decline', 'declineCharge')->whereNumber('id')->name('api.me.charge_authorizations.decline');
        Route::get('/authorization-to-deduct/{id}', 'chargeAuthorization')->whereNumber('id')->name('api.me.charge_authorizations.show');
    });

Route::prefix('me/notifications')
    ->middleware([EnsureMobileJson::class, 'mobile.auth:self'])
    ->controller(EmployeeNotificationsApiController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('api.me.notifications.index');
        Route::post('/read', 'read')->name('api.me.notifications.read');
    });

/* Approval queues and decisions are filtered by the authenticated approver's
 * explicit permissions and reuse the source web workflow checks. */
Route::prefix('me/approvals')
    ->middleware([EnsureMobileJson::class, 'mobile.auth:self'])
    ->controller(EmployeeApprovalsApiController::class)
    ->group(function (): void {
        Route::get('/pages', 'pages')->name('api.me.approvals.pages');
        Route::get('/monetization', [EmployeeApprovalsApiController::class, 'monetizationQueue'])->name('api.me.approvals.monetization.queue');
        Route::get('/monetization/{id}', [EmployeeApprovalsApiController::class, 'monetizationShow'])->whereNumber('id')->name('api.me.approvals.monetization.show');
        Route::post('/monetization/{id}/act', [EmployeeApprovalsApiController::class, 'monetizationAct'])->whereNumber('id')->name('api.me.approvals.monetization.act');
        Route::get('/adopted-leave/queue', 'adoptedLeaveQueue')->name('api.me.approvals.adopted_leave.queue');
        Route::get('/adopted-leave/{id}', 'adoptedLeaveShow')->whereNumber('id')->name('api.me.approvals.adopted_leave.show');
        Route::post('/adopted-leave/{id}/act', 'adoptedLeaveAct')->whereNumber('id')->name('api.me.approvals.adopted_leave.act');
        Route::get('/adopted-leave/{id}/print', 'adoptedLeavePrint')->whereNumber('id')->name('api.me.approvals.adopted_leave.print');
        Route::get('/travel-pass/{id}/download', [EmployeeApprovalsApiController::class, 'travelPassDownload'])->whereNumber('id')->name('api.me.approvals.travel_pass.download');
        Route::get('/retention-requests/stop-requests', 'retentionStopIndex')->name('api.me.approvals.retention_stops.index');
        Route::get('/retention-requests/stop-requests/{id}', 'retentionStopShow')->whereNumber('id')->name('api.me.approvals.retention_stops.show');
        Route::post('/retention-requests/stop-requests/{id}/{action}', 'retentionStopAct')->whereNumber('id')->whereIn('action', ['approve', 'reject'])->name('api.me.approvals.retention_stops.action');
        Route::get('/{module}', 'index')->whereIn('module', ['leave', 'locator-slip', 'travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'retention-requests', 'account-charge', 'retention-withdrawals', 'cash-advance', 'benefit-advance', 'company-loan', 'government-loans', 'service-charge'])->name('api.me.approvals.index');
        Route::get('/government-loans/{loanId}/attachments/{attachmentId}', [EmployeeApprovalsApiController::class, 'governmentLoanAttachment'])->whereNumber(['loanId', 'attachmentId'])->name('api.me.approvals.government_loan.attachment');
        Route::get('/{module}/{id}/attachment', 'attachment')->whereIn('module', ['account-charge', 'cash-advance', 'company-loan'])->whereNumber('id')->name('api.me.approvals.attachment');
        Route::get('/{module}/{id}', 'show')->whereIn('module', ['leave', 'locator-slip', 'travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'retention-requests', 'account-charge', 'retention-withdrawals', 'cash-advance', 'benefit-advance', 'company-loan', 'government-loans', 'service-charge'])->whereNumber('id')->name('api.me.approvals.show');
        Route::post('/{module}/{id}/{action}', 'act')->whereIn('module', ['leave', 'locator-slip', 'travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'retention-requests', 'account-charge', 'retention-withdrawals', 'cash-advance', 'benefit-advance', 'company-loan', 'government-loans', 'service-charge'])->whereNumber('id')->whereIn('action', ['approve', 'reject'])->name('api.me.approvals.action');
    });

/*
 * Direct Leave API. These endpoints use the same persisted mobile employee
 * token and Leave services as the SFCHR employee filing controller.
 */
Route::prefix('me/leave')
    ->middleware([EmployeeFilingApiResponseBoundary::class, EnsureMobileJson::class, 'mobile.auth:self'])
    ->group(function (): void {
        Route::get('/filing-mode', [EmployeeFilingApiController::class, 'leaveFilingMode'])->name('api.me.leave.filing_mode');
        Route::get('/', [EmployeeLeaveApiController::class, 'index'])->name('api.me.leave.index');
        Route::get('/form-reference', [EmployeeFilingApiController::class, 'reference'])->defaults('service', 'leave')->name('api.me.leave.reference');
        Route::get('/credits', [EmployeeFilingApiController::class, 'leaveCredits'])->name('api.me.leave.credits');
        Route::post('/preview', [EmployeeFilingApiController::class, 'leavePreview'])->name('api.me.leave.preview');
        Route::get('/approver', [EmployeeFilingApiController::class, 'leaveApprover'])->name('api.me.leave.approver');
        Route::post('/', fn (\Illuminate\Http\Request $request, EmployeeFilingApiController $controller) => $controller->submit($request, 'leave'))->name('api.me.leave.store');
        Route::get('/adopted/catalog', [EmployeeFilingApiController::class, 'adoptedLeaveCatalog'])->name('api.me.leave.adopted.catalog');
        Route::post('/adopted/preview', [EmployeeFilingApiController::class, 'adoptedLeavePreview'])->name('api.me.leave.adopted.preview');
        Route::post('/adopted/submit', [EmployeeFilingApiController::class, 'adoptedLeaveSubmit'])->name('api.me.leave.adopted.submit');
        Route::get('/adopted/history', [EmployeeFilingApiController::class, 'adoptedLeaveHistory'])->name('api.me.leave.adopted.history');
        Route::post('/adopted/{submission}/cancel', [EmployeeFilingApiController::class, 'adoptedLeaveCancel'])->whereNumber('submission')->name('api.me.leave.adopted.cancel');
        Route::post('/adopted/{submission}/revalidate', [EmployeeFilingApiController::class, 'adoptedLeaveRevalidate'])->whereNumber('submission')->name('api.me.leave.adopted.revalidate');
        Route::get('/adopted/{submission}/documents/{document}', [EmployeeFilingApiController::class, 'adoptedLeaveDocument'])->whereNumber(['submission', 'document'])->name('api.me.leave.adopted.document');
        Route::get('/adopted/{submission}/download', [EmployeeFilingApiController::class, 'adoptedLeaveFormDownload'])->whereNumber('submission')->name('api.me.leave.adopted.download');
        Route::get('/statuses', [EmployeeLeaveApiController::class, 'statuses'])->name('api.me.leave.statuses');
        Route::get('/{id}/status', [EmployeeLeaveApiController::class, 'statusDetail'])->whereNumber('id')->name('api.me.leave.status');
        Route::get('/{id}', [EmployeeLeaveApiController::class, 'show'])->whereNumber('id')->name('api.me.leave.show');
    });

/* Shared API adapters for the employee filing modules already used by SFCHR. */
Route::prefix('mobile/me/filings')
    ->middleware([EmployeeFilingApiResponseBoundary::class, EnsureMobileJson::class, 'mobile.auth:self'])
    ->controller(EmployeeFilingApiController::class)
    ->group(function (): void {
        Route::get('/', 'catalog')->name('api.mobile.filings.catalog');
        Route::post('/monetization/preview', [EmployeeFilingApiController::class, 'monetizationPreview'])->name('api.mobile.filings.monetization.preview');
        Route::post('/monetization', [EmployeeFilingApiController::class, 'monetizationSubmit'])->name('api.mobile.filings.monetization.store');
        Route::post('/monetization/{id}/cancel', [EmployeeFilingApiController::class, 'monetizationCancel'])->whereNumber('id')->name('api.mobile.filings.monetization.cancel');
        Route::get('/monetization/{id}/print', [EmployeeFilingApiController::class, 'monetizationPrint'])->whereNumber('id')->name('api.mobile.filings.monetization.print');
        Route::get('/monetization/{id}/download', [EmployeeFilingApiController::class, 'monetizationPrint'])->whereNumber('id')->name('api.mobile.filings.monetization.download');
        Route::get('/{service}/reference', 'reference')->whereIn('service', ['travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'cash-advance', 'company-loan', 'benefit-advance', 'government-loan', 'retention-filing', 'retention-withdrawal', 'service-charge', 'monetization', 'locator-slip'])->name('api.mobile.filings.reference');
        Route::get('/{service}/history', 'history')->whereIn('service', ['travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'cash-advance', 'company-loan', 'benefit-advance', 'government-loan', 'retention-filing', 'retention-withdrawal', 'service-charge', 'monetization', 'locator-slip'])->name('api.mobile.filings.history');
        Route::post('/overtime-claim/{id}/claim', fn (\Illuminate\Http\Request $request, EmployeeFilingApiController $controller, int $id) => $controller->submit($request, 'overtime-claim', $id))->whereNumber('id')->name('api.mobile.filings.overtime_claim');
        Route::post('/benefit-advance/{id}/claim', 'claimBenefitAdvance')->whereNumber('id')->name('api.mobile.filings.benefit_advance.claim');
        Route::get('/benefit-advance/{id}/print', 'printBenefitAdvance')->whereNumber('id')->name('api.mobile.filings.benefit_advance.print');
        Route::post('/{service}/{id}/cancel', 'cancel')->whereIn('service', ['travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'locator-slip'])->whereNumber('id')->name('api.mobile.filings.cancel');
        Route::get('/{service}/{id}/download', 'download')->whereIn('service', ['leave', 'travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'cash-advance', 'company-loan', 'government-loan', 'retention-filing', 'retention-withdrawal', 'service-charge', 'locator-slip'])->whereNumber('id')->name('api.mobile.filings.download');
        Route::post('/{service}/preview', 'preview')->whereIn('service', ['retention-filing'])->name('api.mobile.filings.preview');
        Route::post('/service-charge/{id}/cancel', 'cancelServiceCharge')->whereNumber('id')->name('api.mobile.filings.service_charge.cancel');
        Route::post('/{service}', 'submit')->whereIn('service', ['travel-order', 'official-business', 'overtime-request', 'cash-advance', 'company-loan', 'benefit-advance', 'government-loan', 'retention-filing', 'retention-withdrawal', 'service-charge', 'locator-slip'])->name('api.mobile.filings.store');
        Route::get('/monetization/{id}', [EmployeeFilingApiController::class, 'monetizationShow'])->whereNumber('id')->name('api.mobile.filings.monetization.show');
        Route::get('/{service}/{id}', 'show')->whereIn('service', ['leave', 'travel-pass', 'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'cash-advance', 'company-loan', 'benefit-advance', 'government-loan', 'retention-filing', 'retention-withdrawal', 'service-charge', 'locator-slip'])->whereNumber('id')->name('api.mobile.filings.show');
    });

/* Public liveness and authentication endpoints. */
Route::prefix('')->middleware(EnsureMobileJson::class)->controller(MobileApiController::class)->group(function () {
    Route::get('health', 'health');
    Route::get('time/now', 'time');
    Route::post('login', 'login');
});

/* Public, pre-login app update metadata; APK links are short-lived signed URLs. */
Route::prefix('mobile-app-updates')->middleware(EnsureMobileJson::class)
    ->controller(MobileAppUpdateApiController::class)->group(function (): void {
        Route::get('/latest', 'latest')->middleware('throttle:120,1')->name('api.mobile-app-updates.latest');
        Route::get('/{release}/download', 'download')->whereNumber('release')
            ->middleware([ValidateMobileAppDownloadSignature::class, 'throttle:60,1'])->name('api.mobile-app-updates.download');
    });

/* Private callback used only by the main web app after an administrator action. */
Route::post('/internal/mobile-app-updates/{release}/notify', [MobileAppUpdateApiController::class, 'notifyPublished'])
    ->whereNumber('release')
    ->middleware([EnsureMobileJson::class, AuthenticateMobileUpdatePublisher::class, 'throttle:10,1'])
    ->name('api.internal.mobile-app-updates.notify');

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
    Route::post('attendance/eligibility', 'attendanceEligibility');
    if (config('face_biometrics.enabled')) {
        Route::post('attendance/face/status', [MobileFaceBiometricController::class, 'status']);
        Route::post('attendance/face/enrollment/challenge', [MobileFaceBiometricController::class, 'enrollmentChallenge']);
        Route::post('attendance/face/enrollment', [MobileFaceBiometricController::class, 'enroll']);
        Route::post('attendance/face/verification/challenge', [MobileFaceBiometricController::class, 'attendanceChallenge']);
        Route::post('attendance/face/verification', [MobileFaceBiometricController::class, 'verifyAttendance']);
    }
    Route::post('attendance/device-biometrics/status', [MobileDeviceBiometricController::class, 'status']);
    Route::post('attendance/device-biometrics/registration/challenge', [MobileDeviceBiometricController::class, 'registrationChallenge']);
    Route::post('attendance/device-biometrics/registration', [MobileDeviceBiometricController::class, 'register']);
    Route::post('attendance/device-biometrics/challenge', [MobileDeviceBiometricController::class, 'attendanceChallenge']);
    Route::post('attendance/record', 'attendanceRecord')->middleware('activity.page.view');
    Route::post('attendance/history-my', fn (\Illuminate\Http\Request $r, MobileApiController $c) => $c->history($r, true));
    Route::post('attendance/month-status', 'monthStatus');
    Route::post('events/my', 'events');
    Route::post('events/details', 'eventDetails');
    Route::post('events/device-biometrics/challenge', 'eventBiometricChallenge');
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
