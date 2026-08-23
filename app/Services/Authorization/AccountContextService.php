<?php

namespace App\Services\Authorization;

use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Exceptions\AuthorizationContextNotReadyException;
use RuntimeException;

class AccountContextService
{
    public const EMPLOYEE = UserModel::CONTEXT_EMPLOYEE;
    public const BACK_OFFICE = UserModel::CONTEXT_BACK_OFFICE;

    public function __construct(
        private readonly AuthorizationContextReadinessService $readiness
    ) {
    }

    public function contextFor(UserModel $account): string
    {
        $this->readiness->ensureReady();

        if (! $account->hasResolvedAccountContext()) {
            throw new RuntimeException('Account context is unresolved.');
        }

        return (string) $account->account_context;
    }

    public function validate(UserModel $account): string
    {
        $context = $this->contextFor($account);
        $role = $this->singleRole($account);

        $role->assertContextResolved();

        if ($role->guard_name !== 'web') {
            throw new RuntimeException('Account role uses an invalid authentication guard.');
        }

        if ($context === self::EMPLOYEE && ! $role->isEmployeeContext()) {
            throw new RuntimeException('Employee Pages account has a Back Office role.');
        }

        if ($context === self::BACK_OFFICE && ! $role->isBackOfficeContext()) {
            throw new RuntimeException('Back Office account has an Employee Pages role.');
        }

        $this->validateEmployeeLink($account, $context);

        return $context;
    }

    public function singleRole(UserModel $account): Role
    {
        $roles = $account->roles()->get();

        if ($roles->count() !== 1) {
            throw new RuntimeException(sprintf(
                'Account must have exactly one role; found %d.',
                $roles->count()
            ));
        }

        $role = $roles->first();
        if (! $role instanceof Role) {
            throw new RuntimeException('Account role is not using the configured application Role model.');
        }

        return $role;
    }

    public function assertRoleMatchesAccount(UserModel $account, Role $role): string
    {
        $context = $this->contextFor($account);

        if ($role->guard_name !== 'web') {
            throw new RuntimeException('The selected role must use the web guard.');
        }

        $role->assertContextResolved();

        $matches = $context === self::EMPLOYEE
            ? $role->isEmployeeContext()
            : $role->isBackOfficeContext();

        if (! $matches) {
            throw new RuntimeException('The selected role is not valid for this account context.');
        }

        return $context;
    }

    public function isEmployee(UserModel $account): bool
    {
        try {
            return $this->validate($account) === self::EMPLOYEE;
        } catch (AuthorizationContextNotReadyException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return false;
        }
    }

    public function isBackOffice(UserModel $account): bool
    {
        try {
            return $this->validate($account) === self::BACK_OFFICE;
        } catch (AuthorizationContextNotReadyException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return false;
        }
    }

    private function validateEmployeeLink(UserModel $account, string $context): void
    {
        if ($context === self::EMPLOYEE && $account->employee_id === null) {
            throw new RuntimeException('Employee Pages account has no employee linkage.');
        }

        if ($account->employee_id !== null && ! $account->employee()->exists()) {
            throw new RuntimeException('Account references a missing employee record.');
        }
    }
}
