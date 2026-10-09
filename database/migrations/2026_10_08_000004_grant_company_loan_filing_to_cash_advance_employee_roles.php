<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EMPLOYEE_PERMISSION_NAMES = [
        'view employee company loans',
        'employee company loan filing',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles')
            || ! Schema::hasTable('role_has_permissions')
            || ! Schema::hasTable('permissions')) {
            return;
        }

        $employeeRoles = DB::table('roles');
        if (Schema::hasColumn('roles', 'is_employee_role')) {
            $employeeRoles->where('is_employee_role', true);
        } else {
            $employeeRoles->where('name', (string) config('authorization.default_employee_role', 'employee'));
        }
        $employeeRoleIds = $employeeRoles->pluck('id');
        $cashAdvanceViewId = DB::table('permissions')
            ->where('guard_name', 'web')
            ->where('name', 'view employee cash advance')
            ->value('id');

        if ($cashAdvanceViewId && $employeeRoleIds->isNotEmpty()) {
            $employeeRoleIds = DB::table('role_has_permissions')
                ->where('permission_id', $cashAdvanceViewId)
                ->whereIn('role_id', $employeeRoleIds)
                ->pluck('role_id');
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', self::EMPLOYEE_PERMISSION_NAMES)
            ->pluck('id');

        foreach ($employeeRoleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles')
            || ! Schema::hasTable('role_has_permissions')
            || ! Schema::hasTable('permissions')) {
            return;
        }

        $employeeRoles = DB::table('roles');
        if (Schema::hasColumn('roles', 'is_employee_role')) {
            $employeeRoles->where('is_employee_role', true);
        } else {
            $employeeRoles->where('name', (string) config('authorization.default_employee_role', 'employee'));
        }
        $employeeRoles->where('name', '!=', (string) config('authorization.default_employee_role', 'employee'));

        $employeeRoleIds = $employeeRoles->pluck('id');
        $cashAdvanceViewId = DB::table('permissions')
            ->where('guard_name', 'web')
            ->where('name', 'view employee cash advance')
            ->value('id');

        if ($cashAdvanceViewId && $employeeRoleIds->isNotEmpty()) {
            $employeeRoleIds = DB::table('role_has_permissions')
                ->where('permission_id', $cashAdvanceViewId)
                ->whereIn('role_id', $employeeRoleIds)
                ->pluck('role_id');
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', self::EMPLOYEE_PERMISSION_NAMES)
            ->pluck('id');

        DB::table('role_has_permissions')
            ->whereIn('role_id', $employeeRoleIds)
            ->whereIn('permission_id', $permissionIds)
            ->delete();

        Cache::forget('spatie.permission.cache');
    }
};
