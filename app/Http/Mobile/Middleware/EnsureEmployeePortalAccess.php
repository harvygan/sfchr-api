<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class EnsureEmployeePortalAccess
{
    public function __construct(
        private readonly EmployeePortalAccessPolicy $accessPolicy,
        private readonly EmployeePortalJsonResponder $jsonResponder,
    ) {}

    public function handle(
        Request $request,
        Closure $next,
        ?string $permission = null,
        string $mode = 'standard',
    ): Response {
        try {
            $this->accessPolicy->assertEmployeeAccess($request, $permission ?? '', $mode);
        } catch (AuthenticationException) {
            return $this->jsonResponder->error('', 401);
        } catch (AuthorizationException) {
            return $this->jsonResponder->error('', 403);
        } catch (HttpExceptionInterface $exception) {
            return $this->jsonResponder->error('', $exception->getStatusCode());
        } catch (\Throwable) {
            return $this->jsonResponder->error('', 500);
        }

        return $next($request);
    }
}