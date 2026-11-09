<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'transaction retention direct stop';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')
            || ! Schema::hasTable('roles')
            || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $permission = [
            'name' => self::PERMISSION,
            'fname' => 'Direct Stop Employee Retention',
            'sub_name' => 'Retention Requests',
            'group' => 'transaction',
            'sub_group' => 'Permission',
            'guard_name' => 'web',
            'permission_context' => 'admin',
        ];

        $payload = ['guard_name' => 'web', 'updated_at' => now()];
        foreach (['fname', 'sub_name', 'group', 'sub_group', 'permission_context'] as $column) {
            if (Schema::hasColumn('permissions', $column)) {
                $payload[$column] = $permission[$column];
            }
        }

        if (! DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->exists()) {
            $payload['created_at'] = now();
        }

        DB::table('permissions')->updateOrInsert(
            ['name' => self::PERMISSION, 'guard_name' => 'web'],
            $payload
        );

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        $adminRoles = DB::table('roles')
            ->where('name', 'admin')
            ->where('guard_name', 'web');

        if (Schema::hasColumn('roles', 'is_employee_role')) {
            $adminRoles->where('is_employee_role', false);
        }

        foreach ($adminRoles->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }

        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission and role grant forward-compatible with retention audit history.
    }
};
