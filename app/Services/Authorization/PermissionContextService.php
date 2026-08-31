<?php

namespace App\Services\Authorization;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PermissionContextService
{
    public function allowedQuery(Role $role): Builder
    {
        return Permission::query()
            ->where('guard_name', $role->guard_name)
            ->whereIn('permission_context', $role->allowedPermissionContexts());
    }

    public function incompatible(Role $role, iterable $permissions): Collection
    {
        return collect($permissions)
            ->filter(fn ($permission) => $permission instanceof Permission)
            ->filter(fn (Permission $permission) => ! $permission->hasResolvedContext()
                || ! $permission->isCompatibleWithRole($role))
            ->values();
    }

    public function expectedContextLabel(Role $role): string
    {
        return $role->isEmployeeContext()
            ? 'employee or shared'
            : 'admin or shared';
    }
}
