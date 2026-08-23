<?php

namespace App\Services\Employee;

use App\Exceptions\AuthorizationContextNotReadyException;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\System\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EmployeeAccountLifecycleService
{
    private const MODULE_KEY = 'employee';

    public function __construct(
        private readonly AccountContextService $accountContext,
        private readonly RoleAssignmentService $roleAssignment,
        private readonly ActivityLogger $activityLogger
    ) {}

    public function findEmployeeAccount(EmployeeModel $employee, bool $lockForUpdate = false): ?UserModel
    {
        $account = $this->findResolvedEmployeeAccount($employee, $lockForUpdate);

        if ($account) {
            $this->accountContext->validate($account);
        }

        return $account;
    }

    public function resolveForProvisioning(EmployeeModel $employee): EmployeeAccountResolution
    {
        try {
            return DB::transaction(function () use ($employee): EmployeeAccountResolution {
                $lockedEmployee = EmployeeModel::query()
                    ->whereKey($employee->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $lockedEmployee) {
                    throw ValidationException::withMessages([
                        'account' => 'The target employee is unavailable for Employee Pages provisioning.',
                    ]);
                }

                $resolved = $this->findResolvedEmployeeAccount($lockedEmployee, lockForUpdate: true);
                if ($resolved) {
                    $this->validateResolvedEmployeeAccount($resolved);

                    return new EmployeeAccountResolution($resolved, EmployeeAccountResolution::EXISTING);
                }

                $candidate = $this->findUnresolvedEmployeeCandidate($lockedEmployee);
                if ($candidate) {
                    $this->assertSafeEmployeeAdoptionCandidate($lockedEmployee, $candidate);
                    $adopted = $this->adoptUnresolvedEmployeeCandidate($lockedEmployee, $candidate);

                    return new EmployeeAccountResolution($adopted, EmployeeAccountResolution::ADOPTED);
                }

                $this->assertNoUnknownLinkedAccount($lockedEmployee);

                return new EmployeeAccountResolution(
                    $this->createEmployeeAccount($lockedEmployee),
                    EmployeeAccountResolution::CREATED
                );
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->concurrentProvisioningException();
        } catch (QueryException $exception) {
            if ($this->isConcurrencyFailure($exception)) {
                throw $this->concurrentProvisioningException();
            }

            throw $exception;
        }
    }

    public function assertEmployeeDeletionAllowed(EmployeeModel $employee): void
    {
        $blocking = UserModel::query()
            ->where('employee_id', $employee->id)
            ->where(function ($query): void {
                $query->whereNull('account_context')
                    ->orWhere('account_context', '<>', UserModel::CONTEXT_EMPLOYEE);
            })
            ->lockForUpdate()
            ->exists();

        if ($blocking) {
            throw new RuntimeException('Employee deletion is blocked while a Back Office or unresolved user account remains linked. Review the linked account before deleting this employee.');
        }
    }

    public function deleteEmployeeAccount(EmployeeModel $employee): int
    {
        $this->assertEmployeeDeletionAllowed($employee);

        return UserModel::query()
            ->where('employee_id', $employee->id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
            ->delete();
    }

    private function findResolvedEmployeeAccount(EmployeeModel $employee, bool $lockForUpdate): ?UserModel
    {
        $query = UserModel::query()
            ->where('employee_id', $employee->id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
            ->orderBy('id')
            ->limit(2);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $accounts = $query->get();
        if ($accounts->count() > 1) {
            throw ValidationException::withMessages([
                'account' => 'Multiple Employee Pages accounts are linked to this employee. Administrative review is required.',
            ]);
        }

        return $accounts->first();
    }

    private function findUnresolvedEmployeeCandidate(EmployeeModel $employee): ?UserModel
    {
        $accounts = UserModel::query()
            ->where('employee_id', $employee->id)
            ->whereNull('account_context')
            ->orderBy('id')
            ->limit(2)
            ->lockForUpdate()
            ->get();

        if ($accounts->count() > 1) {
            throw ValidationException::withMessages([
                'account' => 'Multiple unresolved accounts are linked to this employee. Administrative review is required.',
            ]);
        }

        return $accounts->first();
    }

    private function assertSafeEmployeeAdoptionCandidate(
        EmployeeModel $employee,
        UserModel $candidate
    ): void {
        if (
            $candidate->account_context !== null
            || (int) $candidate->employee_id !== (int) $employee->id
            || ! $candidate->employee()->whereKey($employee->id)->exists()
        ) {
            throw $this->unsafeAdoptionException();
        }

        $role = $this->lockAccountRole($candidate);
        if ($role->guard_name !== 'web' || ! $role->hasResolvedContext() || ! $role->isEmployeeContext()) {
            throw $this->unsafeAdoptionException();
        }

        $allowedContexts = [Permission::CONTEXT_EMPLOYEE, Permission::CONTEXT_SHARED];

        $rolePermissions = $role->permissions()->lockForUpdate()->get();
        if ($rolePermissions->contains(fn ($permission): bool => ! ($permission instanceof Permission)
            || $permission->guard_name !== 'web'
            || ! $permission->hasResolvedContext()
            || ! in_array($permission->permission_context, $allowedContexts, true)
        )) {
            throw $this->unsafeAdoptionException();
        }

        $directPermissions = $candidate->permissions()->lockForUpdate()->get();
        if ($directPermissions->contains(fn ($permission): bool => ! ($permission instanceof Permission)
            || $permission->guard_name !== 'web'
            || ! $permission->hasResolvedContext()
            || ! in_array($permission->permission_context, $allowedContexts, true)
        )) {
            throw $this->unsafeAdoptionException();
        }
    }

    private function adoptUnresolvedEmployeeCandidate(
        EmployeeModel $employee,
        UserModel $candidate
    ): UserModel {
        $updated = UserModel::query()
            ->whereKey($candidate->getKey())
            ->where('employee_id', $employee->id)
            ->whereNull('account_context')
            ->update(['account_context' => UserModel::CONTEXT_EMPLOYEE]);

        if ($updated !== 1) {
            throw $this->concurrentProvisioningException();
        }

        $candidate = UserModel::query()->lockForUpdate()->findOrFail($candidate->getKey());
        $this->validateResolvedEmployeeAccount($candidate);

        $accountId = (int) $candidate->id;
        $employeeId = (int) $employee->id;
        $actorUserId = auth()->id();

        DB::afterCommit(function () use ($accountId, $employeeId, $actorUserId): void {
            try {
                $this->activityLogger->write(
                    moduleKey: self::MODULE_KEY,
                    actionKey: 'account_context_adopt',
                    activity: sprintf(
                        'Resolved Employee Pages account context through Employee Information lifecycle: account_id=%d, employee_id=%d, previous_context=null, new_context=employee.',
                        $accountId,
                        $employeeId
                    ),
                    employeeId: $employeeId,
                    actorUserId: $actorUserId ? (int) $actorUserId : null
                );
            } catch (\Throwable) {
                // Adoption must remain committed if non-critical audit logging fails.
            }
        });

        return $candidate;
    }

    private function createEmployeeAccount(EmployeeModel $employee): UserModel
    {
        if ($this->findResolvedEmployeeAccount($employee, lockForUpdate: true)) {
            throw $this->concurrentProvisioningException();
        }

        if ($this->findUnresolvedEmployeeCandidate($employee)) {
            throw $this->concurrentProvisioningException();
        }

        $this->assertNoUnknownLinkedAccount($employee);

        $defaultRoleName = (string) config('authorization.default_employee_role', 'employee');
        $defaultRole = Role::query()
            ->where('name', $defaultRoleName)
            ->where('guard_name', 'web')
            ->employeeContext()
            ->lockForUpdate()
            ->first();

        if (! $defaultRole) {
            throw ValidationException::withMessages([
                'role' => 'The configured default Employee role is missing or is not classified for Employee Pages.',
            ]);
        }

        $account = UserModel::create([
            'employee_id' => $employee->id,
            'account_context' => UserModel::CONTEXT_EMPLOYEE,
            'role_type' => 5,
            'levid' => 5,
        ]);

        $account = $this->roleAssignment->assign($account, $defaultRole);
        $this->accountContext->validate($account);

        return $account;
    }

    private function lockAccountRole(UserModel $account): Role
    {
        $roles = $account->roles()->lockForUpdate()->get();
        if ($roles->count() !== 1 || ! ($roles->first() instanceof Role)) {
            throw $this->unsafeAdoptionException();
        }

        return $roles->first();
    }

    private function validateResolvedEmployeeAccount(UserModel $account): void
    {
        try {
            $this->accountContext->validate($account);
        } catch (AuthorizationContextNotReadyException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'account' => 'The linked Employee Pages account has an invalid authorization configuration. Administrative review is required.',
            ]);
        }
    }

    private function assertNoUnknownLinkedAccount(EmployeeModel $employee): void
    {
        $unknownExists = UserModel::query()
            ->where('employee_id', $employee->id)
            ->whereNotNull('account_context')
            ->whereNotIn('account_context', [
                UserModel::CONTEXT_EMPLOYEE,
                UserModel::CONTEXT_BACK_OFFICE,
            ])
            ->lockForUpdate()
            ->exists();

        if ($unknownExists) {
            throw ValidationException::withMessages([
                'account' => 'A linked account has an unresolved configuration. Administrative review is required before Employee Pages provisioning can continue.',
            ]);
        }
    }

    private function unsafeAdoptionException(): ValidationException
    {
        return ValidationException::withMessages([
            'account' => 'The unresolved linked account is not eligible for automatic Employee Pages adoption. Administrative review is required.',
        ]);
    }

    private function concurrentProvisioningException(): ValidationException
    {
        return ValidationException::withMessages([
            'account' => 'Employee Pages account provisioning changed concurrently. Please retry or contact an administrator.',
        ]);
    }

    private function isConcurrencyFailure(QueryException $exception): bool
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($driverCode, [1205, 1213], true)
            || in_array($sqlState, ['40001', '41000'], true);
    }
}
