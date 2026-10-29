<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Models\System\LogHistory;
use Illuminate\Support\Facades\Cache;

class ActivityLogger
{
    public const REQUEST_LOGGED_ATTRIBUTE = '_activity_log_written';

    private const FILTER_KEY_CACHE = 'report_activity_logs_filter_keys_v2';

    public function write(
        string $moduleKey,
        string $actionKey,
        string $activity,
        ?int $employeeId = null,
        ?int $actorUserId = null
    ): void {
        $loggedAt = now();
        $normalizedActionKey = strtolower(trim($actionKey));

        LogHistory::create([
            'activity' => trim($activity),
            'logged_at' => $loggedAt,
            'module_key' => trim($moduleKey),
            'action_key' => $normalizedActionKey,
            'actor_user_id' => $actorUserId ?? auth()->id(),
            'employee_id' => $employeeId,
        ]);

        if (app()->bound('request')) {
            app('request')->attributes->set(self::REQUEST_LOGGED_ATTRIBUTE, true);
        }

        Cache::forget(self::FILTER_KEY_CACHE);
    }
}
