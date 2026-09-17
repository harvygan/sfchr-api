<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\FirebaseNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FcmTest extends Command
{
    protected $signature = 'fcm:test
        {--device-id= : Test the latest token registered to this device ID}
        {--emid= : Test the latest token registered to this employee ID}
        {--token= : Test this exact token without printing it}';

    protected $description = 'Send a development-only FCM diagnostic message to one registered device';

    public function handle(FirebaseNotificationService $notifications): int
    {
        if (app()->environment('production')) {
            $this->error('fcm:test is disabled in production.');
            return self::FAILURE;
        }

        $token = trim((string) $this->option('token'));
        $device = null;

        if ($token === '') {
            $query = DB::table('empdev')
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '')
                ->orderByDesc('fcm_token_updated_at')
                ->orderByDesc('id');

            if ($this->option('device-id') !== null) {
                $query->where('device_id', trim((string) $this->option('device-id')));
            } elseif ($this->option('emid') !== null) {
                $emid = filter_var($this->option('emid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($emid === false) {
                    $this->error('--emid must be a positive integer.');
                    return self::INVALID;
                }
                $query->where('emid', $emid);
            }

            $device = $query->first(['id', 'emid', 'fcm_token']);
            $token = trim((string) ($device->fcm_token ?? ''));
        }

        if ($token === '') {
            $this->error('No FCM token found. Register the physical device first or pass --token=.');
            return self::FAILURE;
        }

        $this->info('[FCM] Sending diagnostic message to one token.');
        if ($device !== null) {
            $this->line('[FCM] Device record: ' . $device->id . '; token present: YES');
        }

        try {
            $result = $notifications->sendTestToToken($token);
            $this->line('[FCM] Firebase HTTP status: ' . $result['http_status']);
            $this->line('[FCM] Firebase response: ' . json_encode($result['response'], JSON_UNESCAPED_SLASHES));

            if (! $result['accepted']) {
                return self::FAILURE;
            }

            $this->info('[FCM] Firebase accepted the message.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('[FCM] Diagnostic send failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
