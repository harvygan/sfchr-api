<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\UserManagement\UserModel;
use App\Services\BackOfficeNotificationService;
use App\Services\Employee\ApprovalNotificationService;
use App\Services\Employee\FilingNotificationService;
use App\Services\Employee\OtherNotificationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MarkBackOfficeNotificationRead
{
    private const PAGE_CATEGORIES = [
        'transaction/dtr_filling/leave' => BackOfficeNotificationService::CATEGORY_LEAVE,
        'transaction/dtr_filling/ob_time' => BackOfficeNotificationService::CATEGORY_OFFICIAL_BUSINESS,
        'transaction/dtr_filling/overtime_claim' => BackOfficeNotificationService::CATEGORY_OVERTIME_CLAIM,
        'transaction/dtr_filling/overtime_request' => BackOfficeNotificationService::CATEGORY_OVERTIME_REQUEST,
        'transaction/dtr_filling/travel_order' => BackOfficeNotificationService::CATEGORY_TRAVEL_ORDER,
        'transaction/dtr_filling/travel_pass' => BackOfficeNotificationService::CATEGORY_TRAVEL_PASS,
        'transaction/dtr_filling/service_charge' => BackOfficeNotificationService::CATEGORY_SERVICE_CHARGE,
        'transaction/cash-advance' => BackOfficeNotificationService::CATEGORY_CASH_ADVANCE,
        'transaction/loan' => BackOfficeNotificationService::CATEGORY_COMPANY_LOANS,
        'transaction/company-loans' => BackOfficeNotificationService::CATEGORY_COMPANY_LOANS,
        'transaction/government-loans' => BackOfficeNotificationService::CATEGORY_GOVERNMENT_LOAN,
        'transaction/retention-requests' => BackOfficeNotificationService::CATEGORY_RETENTION_REQUESTS,
        'transaction/retention-withdrawals' => BackOfficeNotificationService::CATEGORY_RETENTION_WITHDRAWALS,
        'transaction/account-charge' => BackOfficeNotificationService::CATEGORY_GENERAL_CHARGE_ATD,
    ];

    private const EMPLOYEE_APPROVAL_CATEGORIES = [
        'employee_page/retention-approvals' => 'atd_authorization',
        'employee_page/retention-approvals/list' => 'atd_authorization',
        'employee_page/approval/travel_pass' => 'travel_pass',
        'employee_page/approval/travel_pass/list' => 'travel_pass',
        'employee_page/approval/retention_requests' => 'employee_retention_requests',
        'employee_page/approval/retention_requests/list' => 'employee_retention_requests',
        'employee_page/approval/account_charge_requests' => 'general_charge_requests',
        'employee_page/approval/account_charge_requests/list' => 'general_charge_requests',
        'employee_page/approval/cash_advance_requests' => 'cash_advance_requests',
        'employee_page/approval/cash_advance_requests/list' => 'cash_advance_requests',
        'employee_page/approval/company_loans' => 'company_loan_requests',
        'employee_page/approval/company_loans/list' => 'company_loan_requests',
        'employee_page/approval/government_loans' => 'government_loan_requests',
        'employee_page/approval/government_loans/list' => 'government_loan_requests',
        'employee_page/approval/retention_withdrawals' => 'retention_withdrawal_requests',
        'employee_page/approval/retention_withdrawals/list' => 'retention_withdrawal_requests',
        'employee_page/approval/service_charge' => 'service_charge',
        'employee_page/approval/service_charge/list' => 'service_charge',
        'employee_page/approval/leave' => 'leave',
        'employee_page/approval/leave/list' => 'leave',
        'employee_page/approval/official_business' => 'official_business',
        'employee_page/approval/official_business/list' => 'official_business',
        'employee_page/approval/overtime_claim/index' => 'overtime_claim',
        'employee_page/approval/overtime_claim/list' => 'overtime_claim',
        'employee_page/approval/overtime_request/index' => 'overtime_request',
        'employee_page/approval/overtime_request/list' => 'overtime_request',
    ];

    private const EMPLOYEE_OTHER_PAGES = [
        'employee_page/memos',
        'employee_page/memos/list',
    ];

    private const EMPLOYEE_ANNOUNCEMENT_PAGES = [
        'employee_page/announcements',
        'employee_page/announcements/list',
    ];

    private const EMPLOYEE_FILING_ROOTS = [
        'employee_page/filling/leave' => FilingNotificationService::CATEGORY_LEAVE,
        'employee_page/filling/travel_pass' => FilingNotificationService::CATEGORY_TRAVEL_PASS,
        'employee_page/filling/travel_order' => FilingNotificationService::CATEGORY_TRAVEL_ORDER,
        'employee_page/filling/official_business' => FilingNotificationService::CATEGORY_OFFICIAL_BUSINESS,
        'employee_page/filling/overtime_request' => FilingNotificationService::CATEGORY_OVERTIME_REQUEST,
        'employee_page/filling/overtime_claim' => FilingNotificationService::CATEGORY_OVERTIME_CLAIM,
        'employee_page/filling/cash_advance' => FilingNotificationService::CATEGORY_CASH_ADVANCE,
        'employee_page/filling/company-loans' => FilingNotificationService::CATEGORY_COMPANY_LOAN,
        'employee_page/filling/retention' => FilingNotificationService::CATEGORY_RETENTION,
        'employee_page/filling/government-loans' => FilingNotificationService::CATEGORY_GOVERNMENT_LOAN,
        'employee_page/filling/retention_withdrawal' => FilingNotificationService::CATEGORY_RETENTION_WITHDRAWAL,
        'employee_page/filling/service_charge' => FilingNotificationService::CATEGORY_SERVICE_CHARGE,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $path = trim($request->path(), '/');
        $category = self::PAGE_CATEGORIES[$path] ?? null;

        if ($request->isMethod('GET')
            && $category
            && $user instanceof UserModel
            && $user->hasValidBackOfficeContext()) {
            app(BackOfficeNotificationService::class)->markRead($user, $category);
        }

        $employeeCategory = self::EMPLOYEE_APPROVAL_CATEGORIES[$path] ?? null;

        if ($employeeCategory === null && str_starts_with($path, 'employee_page/retention-approvals/')) {
            $employeeCategory = 'atd_authorization';
        }

        if ($request->isMethod('GET')
            && $employeeCategory
            && $user instanceof UserModel
            && $user->hasValidEmployeeContext()) {
            app(ApprovalNotificationService::class)->markApprovalCategoryRead($user, $employeeCategory);
        }

        if ($request->isMethod('GET')
            && in_array($path, self::EMPLOYEE_OTHER_PAGES, true)
            && $user instanceof UserModel
            && $user->hasValidEmployeeContext()) {
            app(OtherNotificationService::class)->markMemosRead($user);
        }

        if ($request->isMethod('GET')
            && in_array($path, self::EMPLOYEE_ANNOUNCEMENT_PAGES, true)
            && $user instanceof UserModel
            && $user->hasValidEmployeeContext()) {
            app(OtherNotificationService::class)->markAnnouncementsRead($user);
        }

        $employeeFilingCategory = $this->employeeFilingCategoryForPath($path);

        if ($request->isMethod('GET')
            && $employeeFilingCategory
            && $user instanceof UserModel
            && $user->hasValidEmployeeContext()) {
            app(FilingNotificationService::class)->markCategoryRead($user, $employeeFilingCategory);
        }

        $response = $next($request);

        if (! $request->isMethod('GET')
            && $employeeFilingCategory
            && $response->isSuccessful()
            && $user instanceof UserModel
            && $user->hasValidEmployeeContext()) {
            // Baseline the employee's own submission after it succeeds so a
            // newly filed pending item does not notify its filer immediately.
            app(FilingNotificationService::class)->markCategoryRead($user, $employeeFilingCategory);
        }

        return $response;
    }

    private function employeeFilingCategoryForPath(string $path): ?string
    {
        foreach (self::EMPLOYEE_FILING_ROOTS as $root => $category) {
            if ($path === $root || str_starts_with($path, $root . '/')) {
                return $category;
            }
        }

        return null;
    }
}
