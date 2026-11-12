<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthorizationContextNotReadyException;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBackOfficeContext
{
    private const INVALID_ACCOUNT_MESSAGE = 'This account is not configured for this application area. Please contact an administrator.';

    private const NOT_READY_MESSAGE = 'The application is temporarily unavailable while access configuration is being completed. Please try again later.';

    public function __construct(
        private readonly AccountContextService $accountContext
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        try {
            if (! $user instanceof UserModel) {
                return $this->errorResponse($request, 403, self::INVALID_ACCOUNT_MESSAGE, 'errors.authorization-context');
            }

            $context = $this->accountContext->validate($user);
            if ($context !== AccountContextService::BACK_OFFICE) {
                return $this->wrongAreaResponse($request, 'employee_page.dashboard');
            }
        } catch (AuthorizationContextNotReadyException $exception) {
            report($exception);
            return $this->errorResponse($request, 503, self::NOT_READY_MESSAGE, 'errors.authorization-unavailable');
        } catch (\Throwable) {
            return $this->errorResponse($request, 403, self::INVALID_ACCOUNT_MESSAGE, 'errors.authorization-context');
        }

        return $next($request);
    }

    private function wrongAreaResponse(Request $request, string $routeName): Response
    {
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect()->route($routeName);
        }

        return $this->errorResponse($request, 403, self::INVALID_ACCOUNT_MESSAGE, 'errors.authorization-context');
    }

    private function errorResponse(Request $request, int $status, string $message, string $view): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : response()->view($view, ['message' => $message], $status);
    }
}
