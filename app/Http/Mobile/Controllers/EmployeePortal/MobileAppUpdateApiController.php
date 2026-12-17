<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Controllers\Controller;
use App\Services\MobileEmployeeNotificationService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MobileAppUpdateApiController extends Controller
{
    public function latest(Request $request): JsonResponse
    {
        $input = $request->validate([
            'application_id' => ['required', 'string', 'max:180'],
            'build_number' => ['required', 'integer', 'min:0'],
        ]);
        $applicationId = (string) config('mobile_updates.application_id');
        if (! hash_equals($applicationId, (string) $input['application_id'])) {
            return response()->json(['message' => 'This application is not supported.'], 404);
        }

        if (! Schema::hasTable('mobile_app_releases')) {
            return $this->uncachedJson(['data' => ['update_available' => false, 'release' => null]]);
        }

        $release = DB::table('mobile_app_releases')
            ->where('status', 'published')
            ->where('application_id', $applicationId)
            ->orderByDesc('build_number')
            ->first();
        if (! $release) {
            return $this->uncachedJson(['data' => ['update_available' => false, 'release' => null]]);
        }

        $installedBuild = (int) $input['build_number'];
        $latestBuild = (int) $release->build_number;
        $downloadMinutes = max(1, min(30, (int) config('mobile_updates.download_link_minutes', 10)));
        $expiresAt = now()->addMinutes($downloadMinutes);
        $routeParameters = ['release' => (int) $release->id];
        if (app()->environment('local', 'development')) {
            if ($request->getScheme() !== 'http' || $request->getPort() !== 8001 || ! $this->isDevelopmentLanHost($request->getHost())) {
                return $this->uncachedJson(['message' => 'Open the SFCHR API through its local network address.'], 400);
            }

            $signedPath = URL::temporarySignedRoute(
                'api.mobile-app-updates.download',
                $expiresAt,
                $routeParameters,
                false,
            );
            $downloadUrl = $request->getSchemeAndHttpHost().$signedPath;
        } else {
            $downloadUrl = URL::temporarySignedRoute(
                'api.mobile-app-updates.download',
                $expiresAt,
                $routeParameters,
            );
        }

        return $this->uncachedJson(['data' => [
            'update_available' => $latestBuild > $installedBuild,
            'installed_build_number' => $installedBuild,
            'release' => [
                'id' => (int) $release->id,
                'application_id' => $release->application_id,
                'version_name' => $release->version_name,
                'build_number' => $latestBuild,
                'minimum_supported_build_number' => (int) $release->minimum_supported_build_number,
                'required' => $latestBuild > $installedBuild && (
                    (bool) $release->is_mandatory ||
                    $installedBuild < (int) $release->minimum_supported_build_number
                ),
                'is_mandatory' => (bool) $release->is_mandatory,
                'title' => $release->release_title,
                'notes' => $release->release_notes,
                'apk_size' => (int) $release->apk_size,
                'sha256' => strtolower((string) $release->apk_sha256),
                'signing_certificate_sha256' => strtolower((string) $release->signing_certificate_sha256),
                'published_at' => $release->published_at,
                'download_url' => $downloadUrl,
            ],
        ]]);
    }

    public function download(int $release): BinaryFileResponse|JsonResponse
    {
        $record = DB::table('mobile_app_releases')
            ->where('id', $release)
            ->where('status', 'published')
            ->where('application_id', config('mobile_updates.application_id'))
            ->first();
        if (! $record) {
            return response()->json(['message' => 'This update is no longer available.'], 404);
        }

        $relativePath = (string) $record->apk_path;
        if ($relativePath === '' || basename($relativePath) !== $relativePath || ! str_ends_with(strtolower($relativePath), '.apk')) {
            return response()->json(['message' => 'The update file is unavailable.'], 404);
        }
        $disk = Storage::disk(config('mobile_updates.storage_disk'));
        if (! $disk->exists($relativePath)) {
            return response()->json(['message' => 'The update file is unavailable.'], 404);
        }

        $absolutePath = $disk->path($relativePath);
        $safeVersion = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $record->version_name) ?: 'release';

        return response()->download($absolutePath, 'SFCHR-'.$safeVersion.'-'.$record->build_number.'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Accept-Ranges' => 'bytes',
            'ETag' => '"'.strtolower((string) $record->apk_sha256).'"',
            'X-Content-SHA256' => strtolower((string) $record->apk_sha256),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function notifyPublished(int $release, MobileEmployeeNotificationService $notifications): JsonResponse
    {
        if (! Schema::hasTable('mobile_app_releases') || ! Schema::hasTable('mobile_notifications') || ! Schema::hasTable('employee') || ! Schema::hasTable('empdev')) {
            return response()->json(['message' => 'Mobile update notification storage is not available.'], 503);
        }

        try {
            return Cache::lock('mobile-app-update-notify:'.$release, 120)->block(1, function () use ($release, $notifications): JsonResponse {
                $item = DB::table('mobile_app_releases')
                    ->where('id', $release)
                    ->where('status', 'published')
                    ->first();
                if (! $item) return response()->json(['message' => 'Published release not found.'], 404);
                if ($item->notification_sent_at !== null) {
                    return response()->json(['message' => 'Notification already sent.', 'data' => $item->notification_result ?? []], 409);
                }

                $employeeIds = DB::table('employee')
                    ->whereNull('inactive_date')
                    ->whereExists(function ($query): void {
                        $query->selectRaw('1')->from('empdev')
                            ->whereColumn('empdev.emid', 'employee.id')
                            ->whereNotNull('empdev.fcm_token')
                            ->where('empdev.fcm_token', '<>', '');
                    })
                    ->distinct()
                    ->pluck('id');

                $body = 'SFCHR v'.$item->version_name.' is available. '.$item->release_title.'. Tap to view the update.';
                $target = [
                    'type' => 'app_update',
                    'screen' => 'profile',
                    'section' => 'software_update',
                    'release_id' => (string) $item->id,
                ];
                $inAppCount = 0;
                $sent = 0;
                $deviceCount = 0;
                $pushErrors = 0;
                foreach ($employeeIds as $employeeId) {
                    $result = $notifications->sendReleaseUpdate(
                        (int) $employeeId,
                        (int) $item->id,
                        'New SFCHR Update Available',
                        $body,
                        $target,
                    );
                    $inAppCount += (int) $result['in_app'];
                    $sent += (int) $result['sent_count'];
                    $deviceCount += (int) $result['device_count'];
                    $pushErrors += (int) $result['push_error'];
                }

                $result = [
                    'recipient_count' => $employeeIds->count(),
                    'in_app_count' => $inAppCount,
                    'device_count' => $deviceCount,
                    'sent_count' => $sent,
                    'failed_count' => max(0, $deviceCount - $sent) + $pushErrors,
                    'push_error_count' => $pushErrors,
                    'published_build' => (int) $item->build_number,
                    'notified_at' => now()->toIso8601String(),
                ];
                DB::table('mobile_app_releases')->where('id', $release)->update([
                    'notification_sent_at' => $deviceCount > 0 && $sent === $deviceCount && $pushErrors === 0 ? now() : null,
                    'notification_result' => json_encode($result, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

                return response()->json(['data' => $result]);
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'A notification is already being processed.'], 409);
        }
    }

    private function isDevelopmentLanHost(string $host): bool
    {
        $host = strtolower(rtrim(trim($host, '[]'), '.'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$first, $second] = array_map('intval', explode('.', $host));

            return $first === 10 ||
                ($first === 172 && $second >= 16 && $second <= 31) ||
                ($first === 192 && $second === 168);
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($host);
            if ($packed === false) {
                return false;
            }

            $first = ord($packed[0]);
            $second = ord($packed[1]);

            return ($first & 0xfe) === 0xfc || ($first === 0xfe && ($second & 0xc0) === 0x80);
        }

        if (strlen($host) > 253) {
            return false;
        }

        $labels = explode('.', $host);
        $allowedLanName = count($labels) === 1 ||
            str_ends_with($host, '.local') ||
            str_ends_with($host, '.lan') ||
            str_ends_with($host, '.internal') ||
            str_ends_with($host, '.test') ||
            str_ends_with($host, '.home.arpa');
        if (! $allowedLanName) {
            return false;
        }

        foreach ($labels as $label) {
            if (strlen($label) > 63 || ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) {
                return false;
            }
        }

        return true;
    }

    private function uncachedJson(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store, no-cache, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache');
    }
}
