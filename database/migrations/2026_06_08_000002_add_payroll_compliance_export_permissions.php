<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        [
            'name' => 'report payroll compliance view',
            'fname' => 'Payroll Compliance Export',
            'sub_name' => 'Payroll Compliance Export',
            'group' => 'report',
            'sub_group' => 'Page',
        ],
        [
            'name' => 'report payroll compliance export',
            'fname' => 'Export Payroll Compliance',
            'sub_name' => 'Payroll Compliance Export',
            'group' => 'report',
            'sub_group' => 'Permission',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, [
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }

        $this->assignToAdminRoles();
        $this->clearPermissionCache();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->where('guard_name', 'web')
            ->delete();

        $this->clearPermissionCache();
    }

    private function assignToAdminRoles(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->where('guard_name', 'web')
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        $roleIds = DB::table('roles')
            ->where('guard_name', 'web')
            ->where(function ($query) {
                $query->where('name', 'like', '%admin%')
                    ->orWhere('name', 'like', '%super%')
                    ->orWhere('name', 'like', '%payroll%')
                    ->orWhere('name', 'like', '%hr%');
            })
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    private function clearPermissionCache(): void
    {
        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }
};
