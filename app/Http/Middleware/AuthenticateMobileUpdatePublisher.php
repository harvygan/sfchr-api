<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMobileUpdatePublisher
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = trim((string) config('mobile_updates.internal_token'));
        $provided = trim((string) $request->bearerToken());
        if (strlen($expected) < 32 || $provided === '' || ! hash_equals($expected, $provided)) {
            return new JsonResponse(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
