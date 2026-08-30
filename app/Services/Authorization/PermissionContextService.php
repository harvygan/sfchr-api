<?php

namespace App\Services\Authorization;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Authorization\DepartmentApproverPermissionBundle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PermissionContextService
{
    public function allowedQuery(Role $role): Builder
    {
        return Permission::query()
            ->where('guard_name', $role->guard_name)
            ->where(function (Builder $query) use ($role): void {
                $query->whereIn('permission_context', $role->allowedPermissionContexts());

                if ($role->guard_name === 'web' && $role->isBackOfficeContext()) {
                    $query->orWhere(function (Builder $approverPermissions): void {
                        $approverPermissions->where('permission_context', Permission::CONTEXT_EMPLOYEE)
                            ->whereIn('name', DepartmentApproverPermissionBundle::names());
                    });
                }
            });
    }

    public function incompatible(Role $role, iterable $permissions): Collection
    {
        return collect($permissions)
            ->filter(fn ($permission) => $permission instanceof Permission)
            ->filter(fn (Permission $permission) => ! $permission->hasResolvedContext()
                || (! $permission->isCompatibleWithRole($role)
                    && ! $this->isDedicatedApproverPermissionForBackOfficeRole($role, $permission)))
            ->values();
    }

    public function expectedContextLabel(Role $role): string
    {
        return $role->isEmployeeContext()
            ? 'employee or shared'
            : 'admin, shared, or Department Approver employee permissions';
    }

    private function isDedicatedApproverPermissionForBackOfficeRole(Role $role, Permission $permission): bool
    {
        return $role->guard_name === 'web'
            && $role->isBackOfficeContext()
            && $permission->permission_context === Permission::CONTEXT_EMPLOYEE
            && DepartmentApproverPermissionBundle::contains($permission->name);
    }
}
