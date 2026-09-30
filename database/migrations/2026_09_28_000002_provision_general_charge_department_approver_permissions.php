<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RETENTION_APPROVER_PERMISSIONS = [
        'operations manager retention approvals view',
        'operations manager retention approvals approve',
    ];

    private const GENERAL_CHARGE_APPROVER_PERMISSIONS = [
        'employee general charge approvals view',
        'employee general charge approvals approve',
        'employee general charge approvals reject',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('role_has_permissions')
            || ! Schema::hasColumn('roles', 'is_employee_role')) {
            return;
        }

        $retentionPermissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', self::RETENTION_APPROVER_PERMISSIONS)
            ->pluck('id', 'name');
        $generalPermissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', self::GENERAL_CHARGE_APPROVER_PERMISSIONS)
            ->pluck('id', 'name');

        if ($retentionPermissionIds->count() !== count(self::RETENTION_APPROVER_PERMISSIONS)
            || $generalPermissionIds->count() !== count(self::GENERAL_CHARGE_APPROVER_PERMISSIONS)) {
            return;
        }

        $canonicalDepartmentApproverRoleIds = DB::table('roles as roles')
            ->where('roles.guard_name', 'web')
            ->where('roles.is_employee_role', true)
            ->whereExists(function ($query) use ($retentionPermissionIds): void {
                $query->selectRaw('1')
                    ->from('role_has_permissions as retention_role_permissions')
                    ->whereColumn('retention_role_permissions.role_id', 'roles.id')
                    ->where('retention_role_permissions.permission_id', $retentionPermissionIds['operations manager retention approvals view']);
            })
            ->whereExists(function ($query) use ($retentionPermissionIds): void {
                $query->selectRaw('1')
                    ->from('role_has_permissions as retention_role_permissions')
                    ->whereColumn('retention_role_permissions.role_id', 'roles.id')
                    ->where('retention_role_permissions.permission_id', $retentionPermissionIds['operations manager retention approvals approve']);
            })
            ->pluck('roles.id');

        foreach ($canonicalDepartmentApproverRoleIds as $roleId) {
            foreach ($generalPermissionIds as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Permission rows and grants may predate this migration (for example,
        // through an administrator's role-privilege screen). They are shared
        // authorization data, so rollback intentionally does not remove them.
    }
};
