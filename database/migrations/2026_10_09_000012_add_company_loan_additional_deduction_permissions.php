<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'employee company loan additional deduction request', 'fname' => 'Request Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
        ['name' => 'transaction company loan additional deduction approve', 'fname' => 'Approve Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        ['name' => 'transaction company loan additional deduction reject', 'fname' => 'Reject Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) return;

        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()],
            );
        }

        $this->assignNamedRoles(['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll', 'accounting_department'], [
            'transaction company loan additional deduction approve',
            'transaction company loan additional deduction reject',
        ], false);
        $this->assignEmployeeRoles();
        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_column(self::PERMISSIONS, 'name'))->pluck('id');
        foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
            if (Schema::hasTable($table)) DB::table($table)->whereIn('permission_id', $ids)->delete();
        }
        DB::table('permissions')->whereIn('id', $ids)->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function assignNamedRoles(array $names, array $permissions, bool $employeeContext): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) return;
        $roles = DB::table('roles')->where('guard_name', 'web')->whereIn('name', $names);
        if (Schema::hasColumn('roles', 'is_employee_role')) $roles->where('is_employee_role', $employeeContext);
        $this->assign($roles->pluck('id'), $permissions);
    }

    private function assignEmployeeRoles(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) return;
        if (! Schema::hasColumn('roles', 'is_employee_role')) return;
        $employeePermissionIds = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', ['view employee cash advance', 'view employee company loans'])->pluck('id');
        if ($employeePermissionIds->isEmpty()) return;
        $employeeRoleIds = DB::table('roles')->where('guard_name', 'web')->where('is_employee_role', true)->pluck('id');
        $roleIds = DB::table('role_has_permissions')->whereIn('permission_id', $employeePermissionIds)->whereIn('role_id', $employeeRoleIds)->distinct()->pluck('role_id');
        $this->assign($roleIds, ['employee company loan additional deduction request']);
    }

    private function assign($roleIds, array $permissionNames): void
    {
        if ($roleIds->isEmpty()) return;
        $permissionIds = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $permissionNames)->pluck('id');
        foreach ($roleIds as $roleId) foreach ($permissionIds as $permissionId) {
            DB::table('role_has_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }
};
