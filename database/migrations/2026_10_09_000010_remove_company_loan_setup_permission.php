<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'transaction company loan setup manage';

    public function up(): void
    {
        $this->removePermission();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['name' => self::PERMISSION, 'guard_name' => 'web'],
            [
                'fname' => 'Manage Company Loan Setup',
                'sub_name' => 'Company Loans',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'permission_context' => 'admin',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId && Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $roles = DB::table('roles')->whereIn('name', ['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll']);
            if (Schema::hasColumn('roles', 'is_employee_role')) {
                $roles->where('is_employee_role', false);
            }

            foreach ($roles->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        Cache::forget('spatie.permission.cache');
    }

    private function removePermission(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->where('name', self::PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($permissionId) {
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            }

            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')->where('permission_id', $permissionId)->delete();
            }

            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Cache::forget('spatie.permission.cache');
    }
};
