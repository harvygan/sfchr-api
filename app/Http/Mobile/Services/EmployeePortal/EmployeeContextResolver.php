<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services\EmployeePortal;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

final class EmployeeContextResolver
{
    /**
     * Resolve the user, employee, and token established by AuthenticateMobileToken.
     *
     * @return array{0: UserModel, 1: EmployeeModel, 2: int}
     */
    private function context(Request $request): array
    {
        $user = $request->attributes->get('mobile_user');
        $employee = $request->attributes->get('mobile_employee');
        $tokenId = $request->attributes->get('mobile_token_id');

        if (! $user instanceof UserModel
            || ! $employee instanceof EmployeeModel
            || ! is_int($tokenId)
            || $tokenId < 1) {
            throw new AuthenticationException('Employee authentication is required.');
        }

        $userEmployeeId = $this->positiveInteger($user->getAttribute('employee_id'));
        $employeeId = $this->positiveInteger($employee->getKey());

        if ($userEmployeeId === null || $employeeId === null || $userEmployeeId !== $employeeId) {
            throw new AuthenticationException('Employee authentication is required.');
        }

        return [$user, $employee, $tokenId];
    }

    public function requireUser(Request $request): UserModel
    {
        return $this->context($request)[0];
    }

    public function requireEmployee(Request $request): EmployeeModel
    {
        return $this->context($request)[1];
    }

    public function tokenId(Request $request): int
    {
        return $this->context($request)[2];
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (! is_string($value) || $value === '' || ! ctype_digit($value)) {
            return null;
        }

        $normalized = ltrim($value, '0');

        if ($normalized === '') {
            return null;
        }

        $integer = filter_var($normalized, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $integer === false ? null : $integer;
    }
}