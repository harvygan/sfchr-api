<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'report payslip print settings manage';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')->updateOrInsert(
            ['name' => self::PERMISSION, 'guard_name' => 'web'],
            [
                'fname' => 'Manage Payslip Print Settings',
                'sub_name' => 'Payslip',
                'group' => 'reports',
                'sub_group' => 'Permission',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $permissionId = DB::table('permissions')
                ->where('name', self::PERMISSION)
                ->where('guard_name', 'web')
                ->value('id');

            $roleIds = DB::table('roles')
                ->where('guard_name', 'web')
                ->where(function ($query): void {
                    $query->where('name', 'like', '%admin%')
                        ->orWhere('name', 'like', '%super%')
                        ->orWhere('name', 'like', '%payroll%')
                        ->orWhere('name', 'like', '%hr%');
                })
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Access migrations are forward-only to avoid removing configured permissions.
    }
};
