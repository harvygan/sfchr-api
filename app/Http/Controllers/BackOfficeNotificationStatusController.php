<?php

namespace App\Http\Controllers;

use App\Models\UserManagement\UserModel;
use App\Services\BackOfficeNotificationService;
use App\Services\Employee\ApprovalNotificationService;
use App\Services\Employee\FilingNotificationService;
use App\Services\Employee\OtherNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BackOfficeNotificationStatusController extends Controller
{
    public function backOfficeStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidBackOfficeContext(), 403);

        $state = app(BackOfficeNotificationService::class)->state($user);

        return response()->json([
            'status' => true,
            'data' => [
                'context' => 'backoffice',
                'categories' => $state['categories'] ?? [],
                'tabs' => [
                    'transactions' => (bool) ($state['transactions_has_unread'] ?? false),
                    'utilities' => (bool) ($state['utilities_has_unread'] ?? false),
                ],
            ],
        ]);
    }

    public function markCashAdvanceAdditionalRead(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidBackOfficeContext(), 403);

        app(BackOfficeNotificationService::class)->markRead(
            $user,
            BackOfficeNotificationService::CATEGORY_CASH_ADVANCE_ADDITIONAL
        );

        return response()->json(['status' => true]);
    }

    public function markCompanyLoanAdditionalRead(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidBackOfficeContext(), 403);

        app(BackOfficeNotificationService::class)->markRead(
            $user,
            BackOfficeNotificationService::CATEGORY_COMPANY_LOAN_ADDITIONAL
        );

        return response()->json(['status' => true]);
    }

    public function employeeStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidEmployeeContext(), 403);

        $counts = app(ApprovalNotificationService::class)->pendingApprovalCounts($user);
        $filingState = app(FilingNotificationService::class)->state($user);
        $otherState = app(OtherNotificationService::class)->state($user);
        $categories = [];

        foreach ($counts as $category => $count) {
            if (in_array($category, ['total', 'atd_authorization'], true)) {
                continue;
            }

            $categories[$category] = [
                'unread_count' => (int) $count,
                'has_unread' => (int) $count > 0,
            ];
        }

        foreach ($otherState['categories'] ?? [] as $category => $state) {
            $categories[$category] = $state;
        }

        foreach ($filingState['categories'] ?? [] as $category => $state) {
            $categories[$category] = $state;
        }

        return response()->json([
            'status' => true,
            'data' => [
                'context' => 'employee',
                'categories' => $categories,
                'tabs' => [
                    'approval' => ((int) ($counts['total'] ?? 0)) > 0,
                    'employee-others' => (bool) ($otherState['tabs']['employee-others'] ?? false),
                    'filling' => (bool) ($filingState['tabs']['filling'] ?? false),
                ],
            ],
        ]);
    }

    public function overtimeRequest(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidBackOfficeContext(), 403);

        $category = app(BackOfficeNotificationService::class)
            ->state($user)['categories'][BackOfficeNotificationService::CATEGORY_OVERTIME_REQUEST] ?? [];

        return response()->json([
            'status' => true,
            'data' => [
                'has_unread' => (bool) ($category['has_unread'] ?? false),
                'unread_count' => (int) ($category['unread_count'] ?? 0),
            ],
        ]);
    }

    public function employeeOvertimeRequest(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel && $user->hasValidEmployeeContext(), 403);

        $counts = app(ApprovalNotificationService::class)->pendingApprovalCounts($user);
        $count = (int) ($counts['overtime_request'] ?? 0);

        return response()->json([
            'status' => true,
            'data' => [
                'has_unread' => $count > 0,
                'unread_count' => $count,
                'tab_has_unread' => ((int) ($counts['total'] ?? 0)) > 0,
            ],
        ]);
    }
}
