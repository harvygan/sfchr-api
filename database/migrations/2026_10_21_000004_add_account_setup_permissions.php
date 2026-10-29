<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ADMINISTRATIVE_ROLES = ['admin', 'administrator', 'super-admin'];

    private const PERMISSIONS = [
        ['name' => 'view account', 'fname' => 'View Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Page'],
        ['name' => 'create account', 'fname' => 'Create Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
        ['name' => 'update account', 'fname' => 'Update Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
        ['name' => 'manage account status', 'fname' => 'Manage Account Status', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PERMISSIONS as $permission) {
            $payload = ['guard_name' => 'web', 'updated_at' => now()];
            foreach (['fname', 'sub_name', 'group', 'sub_group'] as $column) {
                if (Schema::hasColumn('permissions', $column)) {
                    $payload[$column] = $permission[$column];
                }
            }
            if (Schema::hasColumn('permissions', 'permission_context')) {
                $payload['permission_context'] = 'admin';
            }

            if (! DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', 'web')
                ->exists()) {
                $payload['created_at'] = now();
            }

            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $payload
            );
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $permissionIds = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_column(self::PERMISSIONS, 'name'))->pluck('id');
            $roleQuery = DB::table('roles')
                ->where('guard_name', 'web')
                ->whereIn('name', self::ADMINISTRATIVE_ROLES);

            if (Schema::hasColumn('roles', 'is_employee_role')) {
                $roleQuery->where('is_employee_role', false);
            }

            $roleIds = $roleQuery->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }

        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permission rows and configured role assignments forward-compatible.
    }
};
