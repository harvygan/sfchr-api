<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class PublicMobileAppDownloadController extends Controller
{
    public function show(Request $request)
    {
        $baseUrl = $this->publicApiBaseUrl();
        abort_unless($baseUrl !== null && $this->requestMatchesPublicBase($request, $baseUrl), 404);

        $release = $this->latestPublishedRelease();
        abort_unless($release !== null, 404);

        return response()->view('public.mobile-app-download', [
            'release' => $release,
            'logoUrl' => $baseUrl.'/images/company-logo/sfclogo.png',
            'downloadRoute' => route('public.mobile-app-download.start'),
        ])->header('Cache-Control', 'no-store, no-cache, max-age=0');
    }

    public function start(Request $request): RedirectResponse
    {
        $baseUrl = $this->publicApiBaseUrl();
        abort_unless($baseUrl !== null && $this->requestMatchesPublicBase($request, $baseUrl), 404);

        $release = $this->latestPublishedRelease();
        abort_unless($release !== null, 404);

        $minutes = max(1, min(15, (int) config('mobile_updates.download_link_minutes', 10)));
        $routeParameters = ['release' => (int) $release->id];

        if (app()->environment('local', 'development')) {
            $signedPath = URL::temporarySignedRoute(
                'api.mobile-app-updates.download',
                now()->addMinutes($minutes),
                $routeParameters,
                false,
            );
            $downloadUrl = $baseUrl.$signedPath;
        } else {
            $urlGenerator = URL::getFacadeRoot();
            $originalOrigin = $request->getSchemeAndHttpHost().$request->getBaseUrl();
            $urlGenerator->useOrigin($baseUrl);
            try {
                $downloadUrl = URL::temporarySignedRoute(
                    'api.mobile-app-updates.download',
                    now()->addMinutes($minutes),
                    $routeParameters,
                );
            } finally {
                $urlGenerator->useOrigin($originalOrigin);
            }
        }

        return redirect()->away($downloadUrl)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function latestPublishedRelease(): ?object
    {
        if (! Schema::hasTable('mobile_app_releases')) {
            return null;
        }

        return DB::table('mobile_app_releases')
            ->where('status', 'published')
            ->where('application_id', config('mobile_updates.application_id'))
            ->orderByDesc('build_number')
            ->first();
    }

    private function publicApiBaseUrl(): ?string
    {
        $url = trim((string) config('mobile_updates.public_api_url'));
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || trim((string) ($parts['path'] ?? ''), '/') !== '') {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(rtrim(trim((string) $parts['host'], '[]'), '.'));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($host === '' || $host === 'localhost' || $host === '0.0.0.0' || str_ends_with($host, '.localhost')) {
            return null;
        }

        if (app()->environment('local', 'development')) {
            if ($scheme !== 'http' || $port !== 8001 || ! $this->isDevelopmentLanHost($host)) {
                return null;
            }
        } elseif ($scheme !== 'https' || filter_var($host, FILTER_VALIDATE_IP) || ! str_contains($host, '.')) {
            return null;
        }

        return rtrim($url, '/');
    }

    private function requestMatchesPublicBase(Request $request, string $baseUrl): bool
    {
        $parts = parse_url($baseUrl);
        if (! is_array($parts)) return false;

        $expectedScheme = strtolower((string) ($parts['scheme'] ?? ''));
        $expectedHost = strtolower(rtrim(trim((string) ($parts['host'] ?? ''), '[]'), '.'));
        $expectedPort = $parts['port'] ?? ($expectedScheme === 'https' ? 443 : 80);

        return strtolower($request->getScheme()) === $expectedScheme &&
            strtolower(rtrim(trim($request->getHost(), '[]'), '.')) === $expectedHost &&
            $request->getPort() === (int) $expectedPort;
    }

    private function isDevelopmentLanHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$first, $second] = array_map('intval', explode('.', $host));

            return $first === 10 ||
                ($first === 172 && $second >= 16 && $second <= 31) ||
                ($first === 192 && $second === 168);
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($host);
            if ($packed === false) return false;

            $first = ord($packed[0]);
            $second = ord($packed[1]);

            return ($first & 0xfe) === 0xfc || ($first === 0xfe && ($second & 0xc0) === 0x80);
        }

        if (strlen($host) > 253) return false;

        $labels = explode('.', $host);
        $allowedLanName = count($labels) === 1 ||
            str_ends_with($host, '.local') ||
            str_ends_with($host, '.lan') ||
            str_ends_with($host, '.internal') ||
            str_ends_with($host, '.test') ||
            str_ends_with($host, '.home.arpa');
        if (! $allowedLanName) return false;

        foreach ($labels as $label) {
            if (strlen($label) > 63 || ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) return false;
        }

        return true;
    }
}
