<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'report payroll ub replenishment settings manage' => 'Manage UB Replenishment Settings',
        'report payroll letter settings manage' => 'Manage Payroll Letter Settings',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PERMISSIONS as $name => $displayName) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name, 'guard_name' => 'web'],
                [
                    'fname' => $displayName,
                    'sub_name' => 'Payroll',
                    'group' => 'report',
                    'sub_group' => 'Permission',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $permissionIds = DB::table('permissions')
                ->where('guard_name', 'web')
                ->whereIn('name', array_keys(self::PERMISSIONS))
                ->pluck('id');

            $roleIds = DB::table('roles')
                ->where('guard_name', 'web')
                ->where(function ($query): void {
                    $query->where('name', 'like', '%admin%')
                        ->orWhere('name', 'like', '%super%')
                        ->orWhere('name', 'like', '%payroll%')
                        ->orWhere('name', 'like', '%hr%');
                })
                ->pluck('id');

            foreach ($permissionIds as $permissionId) {
                foreach ($roleIds as $roleId) {
                    DB::table('role_has_permissions')->updateOrInsert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // This migration repairs existing access and must not remove feature permissions.
    }
};
