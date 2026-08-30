<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthorizationContextNotReadyException;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Authorization\AccountContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmployeeContext
{
    private const INVALID_ACCOUNT_MESSAGE = 'This account is not configured for this application area. Please contact an administrator.';

    private const NOT_READY_MESSAGE = 'The application is temporarily unavailable while access configuration is being completed. Please try again later.';

    public function __construct(
        private readonly AccountContextService $accountContext,
        private readonly DepartmentApproverResolver $departmentApprovers
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        try {
            if (! $user instanceof UserModel || (! $this->accountContext->isEmployee($user) && ! $this->allowsDedicatedApprover($request, $user))) {
                return $this->errorResponse($request, 403, self::INVALID_ACCOUNT_MESSAGE, 'errors.authorization-context');
            }
        } catch (AuthorizationContextNotReadyException $exception) {
            report($exception);
            return $this->errorResponse($request, 503, self::NOT_READY_MESSAGE, 'errors.authorization-unavailable');
        }

        return $next($request);
    }

    private function allowsDedicatedApprover(Request $request, UserModel $user): bool
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        $allowedPrefixes = [
            'employee_page.approval.leave.',
            'employee_page.approval.official_business.',
            'employee_page.approval.travel_pass.',
            'employee_page.approval.travel_order.',
            'employee_page.approval.overtime_request.',
            'employee_page.approval.overtime_claim.',
            'employee_page.approval.retention_requests.',
            'employee_page.approval.retention_withdrawals.',
            'employee_page.approval.cash_advance_requests.',
            'employee_page.approval.government_loans.',
        ];

        return collect($allowedPrefixes)->contains(fn (string $prefix) => str_starts_with($routeName, $prefix))
            && $this->departmentApprovers->isUsableDepartmentApproverAccount($user);
    }

    private function errorResponse(Request $request, int $status, string $message, string $view): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : response()->view($view, ['message' => $message], $status);
    }
}
