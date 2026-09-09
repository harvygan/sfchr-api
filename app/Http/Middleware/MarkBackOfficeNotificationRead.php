<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\UserManagement\UserModel;
use App\Services\BackOfficeNotificationService;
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
        'transaction/government-loans' => BackOfficeNotificationService::CATEGORY_GOVERNMENT_LOAN,
        'transaction/retention-requests' => BackOfficeNotificationService::CATEGORY_RETENTION_REQUESTS,
        'transaction/retention-withdrawals' => BackOfficeNotificationService::CATEGORY_RETENTION_WITHDRAWALS,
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

        return $next($request);
    }
}
