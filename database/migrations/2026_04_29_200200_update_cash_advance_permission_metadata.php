<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'view employee cash advance', 'fname' => 'Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'filling', 'sub_group' => 'Page'],
        ['name' => 'payables', 'fname' => 'Payables', 'sub_name' => 'Payables', 'group' => 'payables', 'sub_group' => 'Header'],
        ['name' => 'view employee payables', 'fname' => 'Payables', 'sub_name' => 'Payables', 'group' => 'payables', 'sub_group' => 'Page'],
        ['name' => 'transaction cash advance', 'fname' => 'Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction cash advance approve', 'fname' => 'Approve Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction cash advance reject', 'fname' => 'Reject Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction employee account charges view', 'fname' => 'View Employee Account Charges', 'sub_name' => 'Employee Account Charges', 'group' => 'transaction', 'sub_group' => 'Page'],
    ];

    private array $renamedPermissions = [
        'employee filling cash advance' => 'view employee cash advance',
        'employee payables view' => 'view employee payables',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, ['updated_at' => now(), 'created_at' => now()])
            );
        }

        foreach ($this->renamedPermissions as $oldName => $newName) {
            $oldId = $this->permissionId($oldName);
            $newId = $this->permissionId($newName);

            if (! $oldId || ! $newId) {
                continue;
            }

            $this->copyPivotRows('role_has_permissions', 'role_id', $oldId, $newId);
            $this->copyModelPermissionRows($oldId, $newId);
        }

        $this->assignToRole('employee', [
            'view employee cash advance',
            'payables',
            'view employee payables',
        ]);

        foreach (['admin', 'administrator'] as $roleName) {
            $this->assignToRole($roleName, [
                'transaction cash advance',
                'transaction cash advance approve',
                'transaction cash advance reject',
                'transaction employee account charges view',
            ]);
        }

        DB::table('permissions')
            ->whereIn('name', array_merge(array_keys($this->renamedPermissions), [
                'cash advance',
                'transaction employee account charges',
            ]))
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

        DB::table('permissions')
            ->whereIn('name', [
                'cash advance',
                'view employee cash advance',
                'payables',
                'view employee payables',
            ])
            ->where('guard_name', 'web')
            ->delete();
    }

    private function permissionId(string $name): ?int
    {
        $id = DB::table('permissions')
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->value('id');

        return $id ? (int) $id : null;
    }

    private function copyPivotRows(string $table, string $roleColumn, int $oldPermissionId, int $newPermissionId): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $roleIds = DB::table($table)
            ->where('permission_id', $oldPermissionId)
            ->pluck($roleColumn);

        foreach ($roleIds as $roleId) {
            DB::table($table)->updateOrInsert([
                'permission_id' => $newPermissionId,
                $roleColumn => $roleId,
            ]);
        }
    }

    private function copyModelPermissionRows(int $oldPermissionId, int $newPermissionId): void
    {
        if (! Schema::hasTable('model_has_permissions')) {
            return;
        }

        $rows = DB::table('model_has_permissions')
            ->where('permission_id', $oldPermissionId)
            ->get();

        foreach ($rows as $row) {
            DB::table('model_has_permissions')->updateOrInsert([
                'permission_id' => $newPermissionId,
                'model_type' => $row->model_type,
                'model_id' => $row->model_id,
            ]);
        }
    }

    private function assignToRole(string $roleName, array $permissionNames): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $roleId = DB::table('roles')
            ->where('name', $roleName)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $roleId) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', $permissionNames)
            ->where('guard_name', 'web')
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }
};
