<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Server-side fail-closed switch for employee mobile filing mutations only. */
final class RequireEmployeeMobileFilingWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('employee_mobile_filing.writes_enabled') !== true) {
            return new JsonResponse(
                ['ok' => false, 'message' => 'Mobile filing submissions are temporarily unavailable.'],
                503,
                [
                    'Cache-Control' => 'private, no-store, max-age=0',
                    'Pragma' => 'no-cache',
                    'Vary' => 'Authorization',
                    'X-Content-Type-Options' => 'nosniff',
                ],
            );
        }

        return $next($request);
    }
}
