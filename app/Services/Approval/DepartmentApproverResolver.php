<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentApproverAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\Permission;
use App\Models\UserManagement\UserModel;
use App\Support\Authorization\DepartmentApproverPermissionBundle;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class DepartmentApproverResolver
{
    public const MENU_PERMISSION = 'approval';
    public const MODE_PRIMARY_SELECTED = 'PRIMARY_APPROVER_SELECTED';
    public const MODE_BACKUP_SELECTED = 'BACKUP_APPROVER_SELECTED';
    public const MODE_NO_ASSIGNMENT = 'NO_ELIGIBLE_APPROVER';
    public const MODE_NO_ELIGIBLE = 'NO_ELIGIBLE_APPROVER';
    public const SOURCE_ASSIGNMENT = 'branch_department_assignment';

    public const PERMISSIONS = DepartmentApproverPermissionBundle::WORKFLOWS;

    public function departmentSetupCandidates(): Collection
    {
        return EmployeeModel::query()->with(['position', 'userAccounts.roles.permissions', 'userAccounts.permissions'])->where('emrem', 1)
            ->orderBy('lname')->orderBy('fname')->get()
            ->filter(fn (EmployeeModel $employee) => $this->hasApprovalGroupPermission($employee))->values();
    }

    public function resolve(EmployeeModel $filingEmployee, string $filingType, CarbonInterface|string $from, CarbonInterface|string|null $to = null, array $excludedEmployeeIds = []): DepartmentApproverResolution
    {
        // Some legacy filing controllers pass a deliberately narrow employee
        // projection. Reload the authoritative Branch/Department identity.
        $filingEmployee = EmployeeModel::query()->findOrFail((int) $filingEmployee->id);
        $routingDate = $from instanceof CarbonInterface
            ? Carbon::instance($from)->setTimezone(config('app.timezone', 'Asia/Manila'))->startOfDay()
            : Carbon::parse((string) $from, config('app.timezone', 'Asia/Manila'))->startOfDay();
        $branchId = (int) ($filingEmployee->branch ?? 0);
        $departmentId = (int) ($filingEmployee->dept ?? 0);
        if ($branchId <= 0 || $departmentId <= 0) {
            return new DepartmentApproverResolution(self::MODE_NO_ASSIGNMENT, 'EMPLOYEE_SCOPE_NOT_CONFIGURED', $departmentId ?: null, null, null, $branchId ?: null);
        }

        $assignments = DepartmentApproverAssignment::query()->with('approver.position')
            ->where('branch_id', $branchId)->where('department_id', $departmentId)
            ->effectiveAt($routingDate->toDateString())->orderBy('priority')->orderBy('id')->get();
        if (! $assignments->contains(fn (DepartmentApproverAssignment $assignment) => $assignment->priority === 1)) {
            return new DepartmentApproverResolution(self::MODE_NO_ASSIGNMENT, 'NO_PRIMARY_APPROVER_CONFIGURED', $departmentId, null, null, $branchId);
        }

        $skipped = [];
        foreach ($assignments as $assignment) {
            $approver = $assignment->approver;
            // A configured backup may also be the filer. In that case, keep
            // the primary self-filing safeguard, then allow the explicitly
            // configured backup assignment to receive the request.
            $reason = $this->ineligibilityReason(
                $approver,
                $filingEmployee,
                $filingType,
                $routingDate,
                $excludedEmployeeIds,
                (int) $assignment->priority > 1
            );
            if ($reason !== null) {
                $skipped[] = ['assignment_id' => (int) $assignment->id, 'employee_id' => (int) ($approver?->id ?? $assignment->approver_employee_id), 'priority' => (int) $assignment->priority, 'reason' => $reason];
                continue;
            }
            return new DepartmentApproverResolution(
                $assignment->priority === 1 ? self::MODE_PRIMARY_SELECTED : self::MODE_BACKUP_SELECTED,
                $assignment->priority === 1 ? 'PRIMARY_AVAILABLE' : 'BACKUP_SELECTED_AFTER_SKIPS',
                $departmentId, $approver, self::SOURCE_ASSIGNMENT, $branchId, $assignment, $skipped
            );
        }
        return new DepartmentApproverResolution(self::MODE_NO_ELIGIBLE, 'NO_ELIGIBLE_APPROVER', $departmentId, null, null, $branchId, null, $skipped);
    }

    public function resolveOrFail(EmployeeModel $employee, string $filingType, array $excludedEmployeeIds = []): DepartmentApproverResolution
    {
        $resolution = $this->resolve($employee, $filingType, now(), now(), $excludedEmployeeIds);
        if ($resolution->approver) return $resolution;
        $message = $resolution->reason === 'NO_PRIMARY_APPROVER_CONFIGURED' || $resolution->reason === 'EMPLOYEE_SCOPE_NOT_CONFIGURED'
            ? 'No Primary Department Approver is configured for this employee\'s Branch and Department. Contact an administrator.'
            : 'No eligible configured Department Approver is currently available. Contact an administrator.';
        throw ValidationException::withMessages(['department_approver_employee_id' => $message]);
    }

    public function isConfiguredApproverForEmployee(
        EmployeeModel $approver,
        int $filingEmployeeId,
        string $filingType,
        CarbonInterface|string|null $routingDate = null,
    ): bool {
        $filingEmployee = EmployeeModel::query()->find($filingEmployeeId);
        if (! $filingEmployee || ! isset(self::PERMISSIONS[$filingType])) {
            return false;
        }

        $date = $routingDate instanceof CarbonInterface
            ? Carbon::instance($routingDate)->setTimezone(config('app.timezone', 'Asia/Manila'))->toDateString()
            : Carbon::parse((string) ($routingDate ?: now()), config('app.timezone', 'Asia/Manila'))->toDateString();

        return DepartmentApproverAssignment::query()
            ->effectiveAt($date)
            ->where('branch_id', (int) $filingEmployee->branch)
            ->where('department_id', (int) $filingEmployee->dept)
            ->where('approver_employee_id', (int) $approver->id)
            ->exists();
    }

    public function hasUsableEmployeeApprover(?EmployeeModel $employee, ?string $_filingType = null): bool
    {
        if (! $employee || (int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;
        foreach ($this->employeeAccounts($employee) as $account) {
            if (! $this->accountHasApprovalGroupPermission($account)) {
                continue;
            }

            if ($_filingType === null) return true;

            $workflowPermissions = self::PERMISSIONS[$_filingType] ?? [];
            if (collect($workflowPermissions)->every(fn (string $permission) => $this->accountHasPermission($account, $permission))) {
                return true;
            }
        }
        return false;
    }

    public function isUsableDepartmentApproverAccount(?UserModel $account): bool
    {
        if (! $account
            || ! $account->isEmployeeAccount()
            || ! $account->hasResolvedAccountContext()
            || ! is_numeric($account->employee_id)) {
            return false;
        }

        $employee = $account->relationLoaded('employee') ? $account->employee : $account->employee()->first();
        if (! $employee || (int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;

        return $this->accountHasApprovalGroupPermission($account)
            && $this->accountHasCompleteWorkflowPermissions($account);
    }

    public function hasAllWorkflowPermissions(EmployeeModel $employee): bool { return $this->missingWorkflowPermissions($employee) === []; }

    public function hasApprovalMenuPermission(EmployeeModel $employee): bool
    {
        // Preserve the legacy menu check used by DTR classification. Setup eligibility uses the group rule below.
        if ((int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;

        return $this->employeeAccounts($employee)
            ->contains(fn (UserModel $account) => $this->hasUsableApplicationRole($account)
                && $this->accountHasPermission($account, self::MENU_PERMISSION));
    }

    public function hasApprovalGroupPermission(EmployeeModel $employee): bool
    {
        if ((int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;

        return $this->employeeAccounts($employee)
            ->contains(fn (UserModel $account) => $this->accountHasApprovalGroupPermission($account));
    }

    public function accountHasApprovalGroupPermission(UserModel $account): bool
    {
        if (! $account->isEmployeeAccount() || ! $account->hasResolvedAccountContext()
            || ! is_numeric($account->employee_id) || ! $this->hasUsableApplicationRole($account)) return false;

        $account->loadMissing(['permissions', 'roles.permissions']);
        return $account->permissions->concat($account->roles->flatMap(fn ($role) => $role->permissions))
            ->contains(fn ($permission) => $permission instanceof Permission
                && $permission->guard_name === 'web'
                && $permission->group === 'approval'
                && in_array($permission->permission_context, [Permission::CONTEXT_EMPLOYEE, Permission::CONTEXT_SHARED], true));
    }

    public function isApprover(EmployeeModel $employee): bool
    {
        return $this->hasApprovalMenuPermission($employee) || $this->hasApproverRole($employee);
    }

    private function hasApproverRole(EmployeeModel $employee): bool
    {
        if ((int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;

        foreach ($this->employeeAccounts($employee) as $account) {
            $roles = $account->relationLoaded('roles') ? $account->roles : $account->roles()->get();
            if ($roles->count() !== 1) {
                continue;
            }

            $role = $roles->first();
            if ($role?->guard_name === 'web'
                && $role->hasResolvedContext()
                && $role->isEmployeeContext()
                && strcasecmp(trim((string) $role->name), 'approver') === 0) {
                return true;
            }
        }

        return false;
    }

    public function missingWorkflowPermissions(EmployeeModel $employee): array
    {
        if ((int) $employee->emrem !== 1 || $employee->inactive_date !== null) return array_keys(self::PERMISSIONS);

        $missingByAccount = $this->employeeAccounts($employee)
            ->filter(fn (UserModel $account) => $this->hasUsableApplicationRole($account))
            ->map(fn (UserModel $account) => array_values(array_filter(
                array_keys(self::PERMISSIONS),
                fn (string $type) => ! collect(self::PERMISSIONS[$type])->every(
                    fn (string $permission) => $this->accountHasPermission($account, $permission)
                )
            )));

        if ($missingByAccount->isEmpty()) return array_keys(self::PERMISSIONS);

        return $missingByAccount->sortBy(fn (array $missing) => count($missing))->first();
    }

    public function isOnApprovedLeave(EmployeeModel $employee, CarbonInterface $from, CarbonInterface $to): bool
    {
        return LeaveFile::query()->where('emid', (int) $employee->id)
            ->whereDate('dincfdate', '<=', $to->toDateString())->whereDate('dinctdate', '>=', $from->toDateString())
            ->where('apprec', 1)->where('hrrev', 1)
            ->whereHas('hrApprovalRecord', fn ($query) => $query->where('rem', 1))->exists();
    }

    private function ineligibilityReason(?EmployeeModel $approver, EmployeeModel $filer, string $type, CarbonInterface $date, array $excluded, bool $allowSelfFiling): ?string
    {
        if (! $approver) return 'EMPLOYEE_MISSING';
        if ((int) $approver->id === (int) $filer->id && ! $allowSelfFiling) return 'SELF_FILING';
        if (in_array((int) $approver->id, array_map('intval', $excluded), true)) return 'EXCLUDED_CURRENT_OWNER';
        if ((int) $approver->emrem !== 1 || $approver->inactive_date !== null) return 'EMPLOYEE_INACTIVE';
        if (! $this->hasUsableEmployeeApprover($approver, $type)) return 'ACCOUNT_OR_PERMISSION_UNAVAILABLE';
        if ($this->isOnApprovedLeave($approver, $date, $date)) return 'APPROVED_LEAVE_ON_ROUTING_DATE';
        return null;
    }

    private function employeeAccounts(EmployeeModel $employee): Collection
    {
        if ($employee->relationLoaded('userAccounts')) {
            return $employee->userAccounts->filter(
                fn (UserModel $account) => (int) $account->employee_id === (int) $employee->id
                    && $account->isEmployeeAccount()
                    && $account->hasResolvedAccountContext()
            )->values();
        }
        return UserModel::query()->where('employee_id', (int) $employee->id)->get()
            ->filter(fn (UserModel $account) => $account->isEmployeeAccount()
                && $account->hasResolvedAccountContext())->values();
    }

    private function accountHasPermission(UserModel $account, string $permission): bool
    {
        $account->loadMissing(['permissions', 'roles.permissions']);
        $permissions = $account->permissions->concat($account->roles->flatMap(fn ($role) => $role->permissions));

        return $permissions->contains(fn ($candidate) => $candidate instanceof Permission
            && $candidate->guard_name === 'web'
            && $candidate->name === $permission
            && $candidate->permission_context === Permission::CONTEXT_EMPLOYEE);
    }

    private function accountHasCompleteWorkflowPermissions(UserModel $account): bool
    {
        if (! $this->hasUsableApplicationRole($account)) return false;

        // Newly introduced workflows must not disable existing approvers for
        // older work they already handle. The resolver still checks each new
        // workflow's permissions before routing a filing to that approver.
        $existingWorkflowPermissions = collect(DepartmentApproverPermissionBundle::WORKFLOWS)
            ->except(['general_charge', 'benefit_advance']);

        return $existingWorkflowPermissions->flatten()->every(
            fn (string $permission) => $this->accountHasPermission($account, $permission)
        );
    }

    private function hasUsableApplicationRole(UserModel $account): bool
    {
        $roles = $account->relationLoaded('roles') ? $account->roles : $account->roles()->get();

        $role = $roles->first();

        return $roles->count() === 1
            && $role?->guard_name === 'web'
            && $role->hasResolvedContext()
            && $role->isEmployeeContext();
    }
}
