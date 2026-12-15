<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class FirebaseNotificationService
{
    private const TOKEN_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';
    private const FCM_URI = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';
    private const ACCESS_TOKEN_CACHE_KEY = 'firebase:fcm:access-token';

    public function sendEventCreated(Event $event): array
    {
        return $this->sendEventNotification($event, 'event_created', 'New Event');
    }

    public function sendEventUpdated(Event $event): array
    {
        return $this->sendEventNotification($event, 'event_updated', 'Event Updated');
    }

    /** Send a typed employee or approver update to every registered device. */
    public function sendToEmployee(
        int $employeeId,
        int $notificationId,
        string $type,
        string $title,
        string $body,
        array $target,
    ): array {
        if ($employeeId < 1 || ! Schema::hasTable('empdev')) {
            return ['sent_count' => 0, 'device_count' => 0];
        }

        $tokens = DB::table('empdev')
            ->where('emid', $employeeId)
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '<>', '')
            ->pluck('fcm_token')
            ->map(static fn ($token): string => trim((string) $token))
            ->filter()
            ->unique()
            ->values();
        if ($tokens->isEmpty()) return ['sent_count' => 0, 'device_count' => 0];

        $data = [
            'type' => substr($type, 0, 40),
            'screen' => (string) ($target['screen'] ?? 'notifications'),
            'notification_id' => (string) $notificationId,
        ];
        foreach (['module', 'service', 'source_type', 'entity_id', 'request_id', 'event_id', 'section', 'release_id'] as $key) {
            if (isset($target[$key]) && is_scalar($target[$key])) {
                $data[$key] = (string) $target[$key];
            }
        }

        $accessToken = $this->accessToken();
        $sent = 0;
        foreach ($tokens as $token) {
            $message = [
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $data,
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => [
                        'channel_id' => 'sfchr_updates',
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                        'sound' => 'default',
                    ],
                ],
                'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
            ];

            $response = $this->sendFcmMessage($accessToken, $token, $message);
            if ($response->status() === 401) {
                Cache::forget(self::ACCESS_TOKEN_CACHE_KEY);
                $accessToken = $this->accessToken();
                $response = $this->sendFcmMessage($accessToken, $token, $message);
            }

            if ($response->successful()) {
                $sent++;
                continue;
            }

            if ($this->isPermanentTokenFailure($response->status(), $response->json())) {
                DB::table('empdev')->where('fcm_token', $token)->update([
                    'fcm_token' => null,
                    'fcm_token_updated_at' => now(),
                    'fcm_updated_at' => now(),
                ]);
                continue;
            }

            Log::warning('FCM notification delivery failed.', [
                'employee_id' => $employeeId,
                'notification_id' => $notificationId,
                'http_status' => $response->status(),
                'error' => $this->safeError($response->json()),
            ]);
        }

        return ['sent_count' => $sent, 'device_count' => $tokens->count()];
    }

    private function sendEventNotification(Event $event, string $type, string $notificationTitle): array
    {
        if (! Schema::hasTable('empdev')) {
            Log::warning('FCM event notification skipped: empdev table is missing.', ['event_id' => $event->id]);
            return ['status' => 'skipped', 'recipient_count' => 0, 'device_token_count' => 0, 'sent_count' => 0];
        }

        $event->loadMissing('assignments');
        $assignedIds = $event->assignments->pluck('employee_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values();

        if ($assignedIds->isEmpty()) {
            Log::info('FCM event notification skipped: event has no assigned employees.', [
                'event_id' => $event->id,
            ]);
            return ['status' => 'skipped', 'recipient_count' => 0, 'device_token_count' => 0, 'sent_count' => 0];
        }

        $employees = DB::table('employee')
            ->whereNull('inactive_date')
            ->whereIn('id', $assignedIds->all());
        $employeeIds = $employees->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if ($employeeIds === []) {
            Log::info('FCM event notification skipped: no eligible employees.', ['event_id' => $event->id]);
            return ['status' => 'skipped', 'recipient_count' => 0, 'device_token_count' => 0, 'sent_count' => 0];
        }

        $devices = DB::table('empdev')
            ->whereIn('emid', $employeeIds)
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '<>', '')
            ->get(['id', 'emid', 'fcm_token']);

        Log::info('[FCM] Recipient scan completed.', [
            'event_id' => $event->id,
            'recipient_count' => count($employeeIds),
            'device_token_count' => $devices->count(),
        ]);

        [$title, $body] = $this->eventCopy($event, $notificationTitle);
        $notificationIds = [];
        if (Schema::hasTable('emp_notification')) {
            foreach ($employeeIds as $employeeId) {
                $notificationIds[$employeeId] = $this->ensureInAppNotification($event, $employeeId, $title, $body);
            }
        }

        if ($devices->isEmpty()) {
            Log::info('FCM event notification skipped: no registered FCM devices.', ['event_id' => $event->id]);
            return ['status' => 'skipped', 'recipient_count' => count($employeeIds), 'device_token_count' => 0, 'sent_count' => 0];
        }

        $accessToken = $this->accessToken();
        $sentTokens = [];
        $sentCount = 0;
        $invalidCount = 0;
        foreach ($devices as $device) {
            $token = trim((string) $device->fcm_token);
            if ($token === '' || isset($sentTokens[$token])) {
                continue;
            }
            $sentTokens[$token] = true;

            $sent = $this->sendToToken(
                $accessToken,
                $token,
                $title,
                $body,
                $event,
                $type,
                $notificationIds[(int) $device->emid] ?? null,
            );
            $sentCount += (int) $sent;
            $invalidCount += (int) !$sent;
        }

        $result = [
            'status' => $sentCount > 0 && $invalidCount === 0 ? 'sent' : ($sentCount > 0 ? 'partial' : 'no_valid_tokens'),
            'recipient_count' => count($employeeIds),
            'device_token_count' => count($sentTokens),
            'sent_count' => $sentCount,
            'invalid_count' => $invalidCount,
        ];
        Log::info('[FCM] Event notification send completed.', ['event_id' => $event->id, ...$result]);

        return $result;
    }

    /** Send a development-only diagnostic message to one already registered token. */
    public function sendTestToToken(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('An FCM registration token is required.');
        }

        $message = [
            'token' => $token,
            'notification' => [
                'title' => 'Firebase Test',
                'body' => 'If you see this, FCM is working.',
            ],
            'data' => [
                'type' => 'fcm_test',
                'screen' => 'events',
            ],
            'android' => [
                'priority' => 'HIGH',
                'notification' => [
                    'channel_id' => 'events_channel',
                    'sound' => 'default',
                ],
            ],
        ];

        $accessToken = $this->accessToken();
        $response = $this->sendFcmMessage($accessToken, $token, $message);
        if ($response->status() === 401) {
            Cache::forget(self::ACCESS_TOKEN_CACHE_KEY);
            $response = $this->sendFcmMessage($this->accessToken(), $token, $message);
        }

        return [
            'http_status' => $response->status(),
            'accepted' => $response->successful(),
            'response' => $response->successful()
                ? ['name' => $response->json('name')]
                : ['error' => $this->safeError($response->json())],
        ];
    }

    private function eventCopy(Event $event, string $notificationTitle): array
    {
        $date = Carbon::parse($event->event_date->format('Y-m-d'), config('app.timezone'));
        $time = Carbon::parse($event->event_time, config('app.timezone'));
        $today = Carbon::now(config('app.timezone'))->startOfDay();
        $day = match ($today->diffInDays($date, false)) {
            0 => 'Today',
            1 => 'Tomorrow',
            default => $date->format('M j'),
        };
        $when = $day . ' at ' . $time->format('g:i A');
        $address = trim((string) ($event->address ?? ''));
        $eventName = trim((string) $event->title);
        $title = $eventName !== '' ? $notificationTitle . ': ' . $eventName : $notificationTitle;
        $body = $when;
        if ($address !== '') {
            $body .= ' • ' . $address;
        }

        return [$title, $body];
    }

    private function ensureInAppNotification(Event $event, int $employeeId, string $title, string $body): int
    {
        $existing = DB::table('emp_notification')
            ->where('emid', $employeeId)
            ->where('event_id', $event->id)
            ->where('title', $title)
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('emp_notification')->insertGetId([
            'emid' => $employeeId,
            'event_id' => $event->id,
            'title' => $title,
            'message' => $body,
            'is_read' => 0,
            'created_at' => now(),
        ]);
    }

    private function sendToToken(
        string &$accessToken,
        string $token,
        string $title,
        string $body,
        Event $event,
        string $type,
        ?int $notificationId,
    ): bool {
        $data = [
            'type' => $type,
            'event_id' => (string) $event->id,
            'screen' => 'events',
            'openTab' => '2',
        ];
        if ($notificationId !== null) {
            $data['notification_id'] = (string) $notificationId;
        }

        $payload = [
            'message' => [
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $data,
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => [
                        'channel_id' => 'events_channel',
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                        'sound' => 'default',
                    ],
                ],
            ],
        ];

        $response = $this->sendFcmMessage($accessToken, $token, $payload['message']);

        if ($response->status() === 401) {
            Cache::forget(self::ACCESS_TOKEN_CACHE_KEY);
            $accessToken = $this->accessToken();
            $response = $this->sendFcmMessage($accessToken, $token, $payload['message']);
        }

        if ($response->successful()) {
            Log::info('[FCM] Firebase accepted message.', [
                'event_id' => $event->id,
                'http_status' => $response->status(),
                'message_name' => $response->json('name'),
            ]);
            return true;
        }

        $json = $response->json();
        Log::warning('[FCM] Firebase rejected message.', [
            'event_id' => $event->id,
            'http_status' => $response->status(),
            'error' => $this->safeError($json),
        ]);
        if ($this->isPermanentTokenFailure($response->status(), $json)) {
            DB::table('empdev')->where('fcm_token', $token)->update([
                'fcm_token' => null,
                'fcm_token_updated_at' => now(),
                'fcm_updated_at' => now(),
            ]);
            Log::warning('Removed invalid FCM token.', ['event_id' => $event->id]);
            return false;
        }

        throw new RuntimeException('FCM HTTP ' . $response->status() . ': ' . $this->safeError($json));
    }

    private function sendFcmMessage(string $accessToken, string $token, array $message)
    {
        return Http::withOptions($this->httpOptions())->withToken($accessToken)->asJson()->timeout(15)->post(
            sprintf(self::FCM_URI, rawurlencode($this->projectId())),
            ['message' => $message],
        );
    }

    private function accessToken(): string
    {
        $cached = Cache::get(self::ACCESS_TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = $this->credentials();
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => self::TOKEN_SCOPE,
            'aud' => self::TOKEN_URI,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $claims;

        if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign Firebase service-account assertion.');
        }

        $response = Http::withOptions($this->httpOptions())->asForm()->timeout(15)->post(self::TOKEN_URI, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $unsigned . '.' . $this->base64Url($signature),
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Google OAuth token request failed with HTTP ' . $response->status() . '.');
        }

        $token = (string) $response->json('access_token');
        if ($token === '') {
            throw new RuntimeException('Google OAuth token response did not contain an access token.');
        }

        $ttl = max(60, min(((int) $response->json('expires_in', 3600)) - 60, 3300));
        Cache::put(self::ACCESS_TOKEN_CACHE_KEY, $token, now()->addSeconds($ttl));

        return $token;
    }

    private function credentials(): array
    {
        $configured = trim((string) config('services.firebase.credentials'));
        $path = $configured !== '' ? $configured : trim((string) env('GOOGLE_APPLICATION_CREDENTIALS'));
        if ($path === '') {
            throw new RuntimeException('FIREBASE_CREDENTIALS is not configured.');
        }
        if (! str_starts_with($path, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            $path = base_path($path);
        }
        if (! is_file($path)) {
            throw new RuntimeException('Firebase service-account file was not found.');
        }

        $json = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        foreach (['type', 'project_id', 'client_email', 'private_key'] as $key) {
            if (! is_string($json[$key] ?? null) || trim($json[$key]) === '') {
                throw new RuntimeException('Firebase service-account file is missing a required field.');
            }
        }
        if ($json['type'] !== 'service_account') {
            throw new RuntimeException('FIREBASE_CREDENTIALS must point to a service-account JSON file.');
        }

        return $json;
    }

    private function httpOptions(): array
    {
        $configured = trim((string) config('services.firebase.ca_bundle'));
        if ($configured === '') {
            return [];
        }

        $path = $configured;
        if (! str_starts_with($path, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            $path = base_path($path);
        }
        if (! is_file($path)) {
            throw new RuntimeException('Firebase CA bundle was not found.');
        }

        $proxy = trim((string) config('services.firebase.proxy'));

        return [
            'verify' => $path,
            // Ignore a dead process-level proxy unless Firebase explicitly configures one.
            'proxy' => $proxy,
        ];
    }

    private function projectId(): string
    {
        $configured = trim((string) config('services.firebase.project_id'));
        $credentialsProject = trim((string) ($this->credentials()['project_id'] ?? ''));
        if ($configured !== '' && $credentialsProject !== '' && $configured !== $credentialsProject) {
            throw new RuntimeException('FIREBASE_PROJECT_ID does not match the service-account project.');
        }

        return $configured !== '' ? $configured : $credentialsProject;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function isPermanentTokenFailure(int $status, mixed $json): bool
    {
        $error = is_array($json) ? $json['error'] ?? [] : [];
        $details = is_array($error) ? json_encode($error) : (string) $error;

        return ($status === 404 && str_contains($details, 'UNREGISTERED'))
            || str_contains($details, 'registration-token-not-registered')
            || str_contains($details, 'SENDER_ID_MISMATCH');
    }

    private function safeError(mixed $json): string
    {
        if (! is_array($json)) return 'Unknown Firebase error';
        $message = $json['error']['message'] ?? null;
        return is_string($message) && $message !== '' ? $message : 'Unknown Firebase error';
    }
}
