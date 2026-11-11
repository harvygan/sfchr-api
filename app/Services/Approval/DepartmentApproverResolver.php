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
use Illuminate\Database\Eloquent\Builder;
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
            ->filter(fn (EmployeeModel $employee) => $this->hasApprovalMenuPermission($employee))->values();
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

    /** Include the saved owner and currently configured, eligible approvers in a workflow query. */
    public function constrainForApprover(Builder $query, EmployeeModel $approver, string $ownerColumn, string $filingType, bool $includeSelfFilings = true): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $visible) use ($approver, $ownerColumn, $table, $filingType, $includeSelfFilings): void {
            $visible->where($table.'.'.$ownerColumn, (int) $approver->id);

            if (! $this->hasUsableEmployeeApprover($approver, $filingType)) {
                return;
            }

            $visible->orWhere(fn (Builder $configured) => $this->constrainForConfiguredApprover($configured, $approver, $filingType, $includeSelfFilings));
        });
    }

    /** Restrict workflow rows to an approver's active Branch + Department assignments. */
    public function constrainForConfiguredApprover(Builder $query, EmployeeModel $approver, string $filingType, bool $includeSelfFilings = true): Builder
    {
        if (! $this->hasUsableEmployeeApprover($approver, $filingType)) {
            return $query->whereRaw('1 = 0');
        }

        $table = $query->getModel()->getTable();
        $activeDate = Carbon::now(config('app.timezone', 'Asia/Manila'))->toDateString();

        return $query->whereNotNull($table.'.department_approver_source')
            ->whereHas('employee', function (Builder $employeeQuery) use ($approver, $activeDate, $includeSelfFilings): void {
                $employeeTable = $employeeQuery->getModel()->getTable();

                if (! $includeSelfFilings) {
                    $employeeQuery->where($employeeTable.'.id', '<>', (int) $approver->id);
                }

                $employeeQuery->whereExists(function ($assignmentQuery) use ($approver, $employeeTable, $activeDate): void {
                    $assignmentQuery->selectRaw('1')
                        ->from('department_approver_assignments as daa')
                        ->where('daa.approver_employee_id', (int) $approver->id)
                        ->whereColumn('daa.branch_id', $employeeTable.'.branch')
                        ->whereColumn('daa.department_id', $employeeTable.'.dept')
                        ->whereNull('daa.deactivated_at')
                        ->whereDate('daa.effective_from', '<=', $activeDate)
                        ->where(function ($effective) use ($activeDate): void {
                            $effective->whereNull('daa.effective_to')
                                ->orWhereDate('daa.effective_to', '>=', $activeDate);
                        });
                });
            });
    }

    public function isConfiguredApproverForEmployee(EmployeeModel $approver, int $filingEmployeeId, string $filingType, bool $allowSelfFiling = true): bool
    {
        if ((! $allowSelfFiling && (int) $approver->id === $filingEmployeeId) || ! $this->hasUsableEmployeeApprover($approver, $filingType)) {
            return false;
        }

        $filingEmployee = EmployeeModel::query()->find($filingEmployeeId);
        if (! $filingEmployee || (int) ($filingEmployee->branch ?? 0) <= 0 || (int) ($filingEmployee->dept ?? 0) <= 0) {
            return false;
        }

        return DepartmentApproverAssignment::query()
            ->effectiveAt(Carbon::now(config('app.timezone', 'Asia/Manila'))->toDateString())
            ->where('branch_id', (int) $filingEmployee->branch)
            ->where('department_id', (int) $filingEmployee->dept)
            ->where('approver_employee_id', (int) $approver->id)
            ->exists();
    }

    public function hasUsableEmployeeApprover(?EmployeeModel $employee, ?string $_filingType = null): bool
    {
        if (! $employee || (int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;
        foreach ($this->employeeAccounts($employee) as $account) {
            if (! $this->hasUsableApplicationRole($account) || ! $this->accountHasPermission($account, self::MENU_PERMISSION)) {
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

        return $this->accountHasCompleteWorkflowPermissions($account);
    }

    public function hasAllWorkflowPermissions(EmployeeModel $employee): bool { return $this->missingWorkflowPermissions($employee) === []; }

    public function hasApprovalMenuPermission(EmployeeModel $employee): bool
    {
        if ((int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;

        return $this->employeeAccounts($employee)
            ->contains(fn (UserModel $account) => $this->hasUsableApplicationRole($account)
                && $this->accountHasPermission($account, self::MENU_PERMISSION));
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

        // Newly introduced workflows must not disable an existing approver's
        // unrelated assignments until that workflow is explicitly granted.
        $existingWorkflowPermissions = collect(DepartmentApproverPermissionBundle::WORKFLOWS)
            ->except('general_charge');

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
