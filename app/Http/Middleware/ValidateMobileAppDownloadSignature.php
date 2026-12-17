<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ValidateSignature;

/** Use host-independent signatures only for local HTTP/LAN development. */
final class ValidateMobileAppDownloadSignature extends ValidateSignature
{
    public function handle($request, Closure $next, ...$args)
    {
        if (app()->environment('local', 'development')) {
            return parent::handle($request, $next, 'relative', ...$args);
        }

        return parent::handle($request, $next, ...$args);
    }
}
