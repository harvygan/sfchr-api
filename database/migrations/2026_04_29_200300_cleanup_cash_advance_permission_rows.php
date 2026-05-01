<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')->updateOrInsert(
            ['name' => 'view employee cash advance', 'guard_name' => 'web'],
            [
                'fname' => 'Cash Advance',
                'sub_name' => 'Cash Advance',
                'group' => 'filling',
                'sub_group' => 'Page',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('permissions')->updateOrInsert(
            ['name' => 'transaction employee account charges view', 'guard_name' => 'web'],
            [
                'fname' => 'View Employee Account Charges',
                'sub_name' => 'Employee Account Charges',
                'group' => 'transaction',
                'sub_group' => 'Page',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->copyRoleAssignments(
            oldPermissionName: 'transaction employee account charges',
            newPermissionName: 'transaction employee account charges view'
        );

        DB::table('permissions')
            ->whereIn('name', [
                'cash advance',
                'transaction employee account charges',
            ])
            ->where('guard_name', 'web')
            ->delete();

        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')->updateOrInsert(
            ['name' => 'transaction employee account charges', 'guard_name' => 'web'],
            [
                'fname' => 'Employee Account Charges',
                'sub_name' => 'Employee Account Charges',
                'group' => 'transaction',
                'sub_group' => 'Page',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    private function copyRoleAssignments(string $oldPermissionName, string $newPermissionName): void
    {
        if (! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $oldPermissionId = DB::table('permissions')
            ->where('name', $oldPermissionName)
            ->where('guard_name', 'web')
            ->value('id');

        $newPermissionId = DB::table('permissions')
            ->where('name', $newPermissionName)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $oldPermissionId || ! $newPermissionId) {
            return;
        }

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $oldPermissionId)
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $newPermissionId,
                'role_id' => $roleId,
            ]);
        }
    }
};
