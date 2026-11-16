<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services\EmployeePortal;

use App\Services\Memo\MemoRestrictionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EmployeePortalAccessPolicy
{
    private const MAX_PERMISSION_LENGTH = 191;

    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly MemoRestrictionService $memoRestrictionService,
    ) {}

    public function assertEmployeeAccess(
        Request $request,
        string $permission,
        string $mode = 'standard',
    ): void {
        $user = $this->contextResolver->requireUser($request);
        $employee = $this->contextResolver->requireEmployee($request);
        $this->contextResolver->tokenId($request);

        if ($mode !== 'standard' || ! $this->isValidPermission($permission)) {
            throw new AuthorizationException('Employee access is not authorized.');
        }

        if ($user->can($permission) !== true) {
            throw new AuthorizationException('Employee access is not authorized.');
        }

        try {
            $restricted = $this->memoRestrictionService->employeeIsSuspended($employee);

            if (! $restricted) {
                $restricted = $this->memoRestrictionService->employeeNeedsAttention($employee);
            }
        } catch (\Throwable) {
            throw new HttpException(503, 'Employee access policy is temporarily unavailable.');
        }

        if ($restricted) {
            throw new AuthorizationException('Employee access is not authorized.');
        }
    }

    private function isValidPermission(string $permission): bool
    {
        if ($permission === ''
            || $permission !== trim($permission)
            || strlen($permission) > self::MAX_PERMISSION_LENGTH) {
            return false;
        }

        return preg_match('/\A[A-Za-z0-9_.-]+(?: [A-Za-z0-9_.-]+)*\z/D', $permission) === 1;
    }
}