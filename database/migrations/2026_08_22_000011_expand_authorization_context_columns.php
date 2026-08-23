<?php

use App\Models\UserManagement\UserModel;
use App\Support\Authorization\LegacyRoleContextManifest;
use Database\Seeders\PermissionContextSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muser', function (Blueprint $table): void {
            $table->string('account_context', 16)->nullable()->after('employee_id');
            $table->index('account_context', 'muser_account_ctx_idx');
            $table->index(['employee_id', 'account_context'], 'muser_employee_ctx_idx');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_employee_role')->nullable()->after('guard_name');
            $table->index(['guard_name', 'is_employee_role'], 'roles_guard_emp_ctx_idx');
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('permission_context', 16)->nullable()->after('guard_name');
            $table->index(['guard_name', 'permission_context'], 'perms_guard_ctx_idx');
        });

        foreach (LegacyRoleContextManifest::entries() as $entry) {
            DB::table('roles')
                ->where('name', $entry['name'])
                ->where('guard_name', $entry['guard_name'])
                ->whereNull('is_employee_role')
                ->update(['is_employee_role' => $entry['is_employee_role']]);
        }

        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', PermissionContextSeeder::ADMIN_PERMISSIONS)
            ->update(['permission_context' => 'admin']);

        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', PermissionContextSeeder::EMPLOYEE_PERMISSIONS)
            ->update(['permission_context' => 'employee']);

        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', PermissionContextSeeder::SHARED_PERMISSIONS)
            ->update(['permission_context' => 'shared']);

        $this->backfillDeterministicAccounts();
    }

    public function down(): void
    {
        Schema::table('muser', function (Blueprint $table): void {
            $table->dropIndex('muser_employee_ctx_idx');
            $table->dropIndex('muser_account_ctx_idx');
            $table->dropColumn('account_context');
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropIndex('perms_guard_ctx_idx');
            $table->dropColumn('permission_context');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropIndex('roles_guard_emp_ctx_idx');
            $table->dropColumn('is_employee_role');
        });
    }

    private function backfillDeterministicAccounts(): void
    {
        $model = UserModel::class;

        $candidates = DB::table('muser as u')
            ->join('model_has_roles as mr', function ($join) use ($model): void {
                $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', $model);
            })
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->leftJoin('employee as e', 'e.id', '=', 'u.employee_id')
            ->where('r.guard_name', 'web')
            ->whereIn('r.is_employee_role', [0, 1])
            ->groupBy('u.id', 'u.employee_id', 'e.id')
            ->havingRaw('COUNT(mr.role_id) = 1')
            ->select(['u.id', 'u.employee_id', 'e.id as valid_employee_id'])
            ->selectRaw('MAX(r.is_employee_role) as is_employee_role')
            ->get();

        foreach ($candidates as $candidate) {
            $isEmployee = (bool) $candidate->is_employee_role;
            $hasValidLink = $candidate->employee_id !== null && $candidate->valid_employee_id !== null;

            if ($isEmployee && ! $hasValidLink) {
                continue;
            }

            if (! $isEmployee && $candidate->employee_id !== null && ! $hasValidLink) {
                continue;
            }

            $directPermissions = DB::table('model_has_permissions as mp')
                ->join('permissions as p', 'p.id', '=', 'mp.permission_id')
                ->where('mp.model_type', $model)
                ->where('mp.model_id', $candidate->id)
                ->get(['p.guard_name', 'p.permission_context']);

            $hasIncompatibleDirectPermission = $directPermissions->contains(function ($permission) use ($isEmployee): bool {
                if ($permission->guard_name !== 'web' || $permission->permission_context === null) {
                    return true;
                }

                return $isEmployee
                    ? $permission->permission_context === 'admin'
                    : $permission->permission_context === 'employee';
            });

            if ($hasIncompatibleDirectPermission) {
                continue;
            }

            DB::table('muser')->where('id', $candidate->id)->update([
                'account_context' => $isEmployee ? 'employee' : 'backoffice',
            ]);
        }
    }
};
