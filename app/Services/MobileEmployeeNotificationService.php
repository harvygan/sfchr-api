<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MobileEmployeeNotificationService
{
    public function __construct(private readonly FirebaseNotificationService $firebase) {}

    /** Persist one inbox item per release and employee, then attempt push delivery. */
    public function sendReleaseUpdate(int $employeeId, int $releaseId, string $title, string $body, array $target): array
    {
        if ($employeeId < 1 || $releaseId < 1 || ! Schema::hasTable('mobile_notifications')) {
            return ['in_app' => false, 'sent_count' => 0, 'device_count' => 0, 'push_error' => false];
        }

        $notificationId = DB::table('mobile_notifications')
            ->where('employee_id', $employeeId)
            ->where('type', 'app_update')
            ->whereJsonContains('target->release_id', (string) $releaseId)
            ->value('id');
        if ($notificationId === null) {
            $notificationId = DB::table('mobile_notifications')->insertGetId([
                'employee_id' => $employeeId,
                'type' => 'app_update',
                'title' => substr($title, 0, 180),
                'body' => $body,
                'target' => json_encode($target, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        try {
            $push = $this->firebase->sendToEmployee($employeeId, (int) $notificationId, 'app_update', $title, $body, $target);

            return [
                'in_app' => true,
                'sent_count' => (int) ($push['sent_count'] ?? 0),
                'device_count' => (int) ($push['device_count'] ?? 0),
                'push_error' => false,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return ['in_app' => true, 'sent_count' => 0, 'device_count' => 0, 'push_error' => true];
        }
    }

    /** @param array<string, scalar|null> $target */
    public function send(int $employeeId, string $type, string $title, string $body, array $target, bool $sendPush = true): ?int
    {
        if ($employeeId < 1 || ! Schema::hasTable('mobile_notifications')) {
            return null;
        }

        $id = (int) DB::table('mobile_notifications')->insertGetId([
            'employee_id' => $employeeId,
            'type' => substr($type, 0, 40),
            'title' => substr($title, 0, 180),
            'body' => $body,
            'target' => json_encode($target, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($sendPush) {
            try {
                $this->firebase->sendToEmployee($employeeId, $id, $type, $title, $body, $target);
            } catch (\Throwable $exception) {
                // Persist the in-app inbox item even if FCM is temporarily unavailable.
                report($exception);
            }
        }

        return $id;
    }
}
