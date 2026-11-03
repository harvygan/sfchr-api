<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

final class DirectStopRetentionPermissionSeeder extends Seeder
{
    public const PERMISSION = 'transaction retention direct stop';
    public const GUARD = 'web';
    public const ADMIN_ROLE = 'admin';

    public function run(): void
    {
        $this->assertPrerequisites();

        DB::transaction(function (): void {
            $adminRole = DB::table('roles')
                ->where('name', self::ADMIN_ROLE)
                ->where('guard_name', self::GUARD)
                ->lockForUpdate()
                ->first(['id', 'guard_name', 'is_employee_role']);

            if (! $adminRole) {
                throw new RuntimeException(
                    "The exact Back Office role 'admin' with the web guard was not found. No Direct Stop permission was registered or assigned."
                );
            }

            if ((int) $adminRole->is_employee_role !== 0) {
                throw new RuntimeException(
                    "The exact role 'admin' is not classified as a Back Office role. No Direct Stop permission was registered or assigned."
                );
            }

            $now = now();
            $permission = DB::table('permissions')
                ->where('name', self::PERMISSION)
                ->where('guard_name', self::GUARD)
                ->lockForUpdate()
                ->first(['id']);

            $permissionData = [
                'name' => self::PERMISSION,
                'fname' => 'Direct Stop Employee Retention',
                'sub_name' => 'Retention Requests',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'guard_name' => self::GUARD,
                'permission_context' => Permission::CONTEXT_ADMIN,
                'updated_at' => $now,
            ];

            if ($permission) {
                DB::table('permissions')
                    ->where('id', $permission->id)
                    ->update($permissionData);
                $permissionId = (int) $permission->id;
            } else {
                $permissionId = (int) DB::table('permissions')->insertGetId(
                    $permissionData + ['created_at' => $now]
                );
            }

            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $permissionId,
                'role_id' => (int) $adminRole->id,
            ]);
        });

        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info(
            "Registered '" . self::PERMISSION . "' and ensured it is assigned only to the exact 'admin' role."
        );
    }

    private function assertPrerequisites(): void
    {
        foreach (['roles', 'permissions', 'role_has_permissions', 'employee_retention_stop_requests'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Required authorization or Retention table '{$table}' is missing.");
            }
        }

        foreach (['is_employee_role'] as $column) {
            if (! Schema::hasColumn('roles', $column)) {
                throw new RuntimeException("Required roles.{$column} column is missing.");
            }
        }

        foreach (['fname', 'sub_name', 'group', 'sub_group', 'permission_context'] as $column) {
            if (! Schema::hasColumn('permissions', $column)) {
                throw new RuntimeException("Required permissions.{$column} column is missing.");
            }
        }

        foreach (['origin', 'direct_actor_user_id'] as $column) {
            if (! Schema::hasColumn('employee_retention_stop_requests', $column)) {
                throw new RuntimeException(
                    "Direct Stop Retention cannot be activated until employee_retention_stop_requests.{$column} exists. Apply the traceability migration first."
                );
            }
        }
    }
}
