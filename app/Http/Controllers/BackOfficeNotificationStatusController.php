<?php

namespace App\Http\Controllers;

use App\Models\UserManagement\UserModel;
use App\Services\BackOfficeNotificationService;
use App\Services\Employee\ApprovalNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BackOfficeNotificationStatusController extends Controller
{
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
