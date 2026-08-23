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
    private const USER_MODEL = UserModel::class;

    public function up(): void
    {
        $this->assertReadyForEnforcement();

        Schema::table('muser', function (Blueprint $table): void {
            $table->string('account_context', 16)->nullable(false)->change();
            $table->integer('employee_account_employee_id')
                ->nullable()
                ->storedAs("CASE WHEN account_context = 'employee' THEN employee_id ELSE NULL END");
            $table->unique('employee_account_employee_id', 'muser_one_employee_account_uq');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_employee_role')->nullable(false)->change();
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('permission_context', 16)->nullable(false)->change();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE muser ADD CONSTRAINT muser_account_context_chk CHECK (account_context IN ('employee','backoffice'))");
            DB::statement("ALTER TABLE muser ADD CONSTRAINT muser_employee_link_chk CHECK (account_context <> 'employee' OR employee_id IS NOT NULL)");
            DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK (permission_context IN ('admin','employee','shared'))");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE permissions DROP CONSTRAINT permissions_context_chk');
            DB::statement('ALTER TABLE muser DROP CONSTRAINT muser_employee_link_chk');
            DB::statement('ALTER TABLE muser DROP CONSTRAINT muser_account_context_chk');
        }

        Schema::table('muser', function (Blueprint $table): void {
            $table->dropUnique('muser_one_employee_account_uq');
            $table->dropColumn('employee_account_employee_id');
            $table->string('account_context', 16)->nullable()->change();
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_employee_role')->nullable()->change();
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('permission_context', 16)->nullable()->change();
        });
    }

    private function assertReadyForEnforcement(): void
    {
        $failures = [];

        foreach ([['muser', 'account_context'], ['roles', 'is_employee_role'], ['permissions', 'permission_context']] as [$table, $column]) {
            if (! Schema::hasColumn($table, $column)) {
                $failures[] = "$table.$column is missing";
            }
        }

        if ($failures !== []) {
            throw new RuntimeException('Authorization context enforcement aborted: '.implode('; ', $failures));
        }

        if (DB::table('muser')->whereNull('account_context')->exists()) {
            $failures[] = 'unresolved account contexts exist';
        }
        if (DB::table('roles')->whereNull('is_employee_role')->exists()) {
            $failures[] = 'unresolved role contexts exist';
        }
        if (DB::table('roles')->whereNotNull('is_employee_role')->whereNotIn('is_employee_role', [0, 1])->exists()) {
            $failures[] = 'unknown role context values exist';
        }
        if ($this->authoritativeRoleConflictExists()) {
            $failures[] = 'authoritative role classification conflicts exist';
        }
        if (DB::table('permissions')->whereNull('permission_context')->exists()) {
            $failures[] = 'unresolved permission contexts exist';
        }
        if (DB::table('muser')->whereNotIn('account_context', ['employee', 'backoffice'])->exists()) {
            $failures[] = 'unknown account context values exist';
        }
        if (DB::table('permissions')->whereNotIn('permission_context', ['admin', 'employee', 'shared'])->exists()) {
            $failures[] = 'unknown permission context values exist';
        }

        $invalidRoleCounts = DB::query()->fromSub(
            DB::table('muser as u')
                ->leftJoin('model_has_roles as mr', function ($join): void {
                    $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', self::USER_MODEL);
                })
                ->groupBy('u.id')
                ->selectRaw('u.id, COUNT(mr.role_id) role_count'),
            'role_counts'
        )->where('role_count', '<>', 1)->exists();
        if ($invalidRoleCounts) {
            $failures[] = 'accounts without exactly one role exist';
        }

        $invalidAccounts = DB::table('muser as u')
            ->join('model_has_roles as mr', function ($join): void {
                $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', self::USER_MODEL);
            })
            ->leftJoin('roles as r', 'r.id', '=', 'mr.role_id')
            ->leftJoin('employee as e', 'e.id', '=', 'u.employee_id')
            ->where(function ($query): void {
                $query->whereNull('r.id')
                    ->orWhereNull('r.guard_name')
                    ->orWhere('r.guard_name', '<>', 'web')
                    ->orWhere(function ($q): void {
                        $q->where('u.account_context', 'employee')->where('r.is_employee_role', false);
                    })
                    ->orWhere(function ($q): void {
                        $q->where('u.account_context', 'backoffice')->where('r.is_employee_role', true);
                    })
                    ->orWhere(function ($q): void {
                        $q->where('u.account_context', 'employee')->whereNull('u.employee_id');
                    })
                    ->orWhere(function ($q): void {
                        $q->whereNotNull('u.employee_id')->whereNull('e.id');
                    });
            })->exists();
        if ($invalidAccounts) {
            $failures[] = 'account linkage, guard, or role compatibility errors exist';
        }

        $rolePermissionMismatch = DB::table('roles as r')
            ->join('role_has_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->leftJoin('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where(function ($query): void {
                $query->whereNull('p.id')
                    ->orWhereNull('p.guard_name')
                    ->orWhere('p.guard_name', '<>', 'web')
                    ->orWhere(function ($q): void {
                    $q->where('r.is_employee_role', true)->where('p.permission_context', 'admin');
                })->orWhere(function ($q): void {
                    $q->where('r.is_employee_role', false)->where('p.permission_context', 'employee');
                });
            })->exists();
        if ($rolePermissionMismatch) {
            $failures[] = 'role permission context mismatches exist';
        }

        $directPermissionMismatch = DB::table('muser as u')
            ->join('model_has_permissions as mp', function ($join): void {
                $join->on('mp.model_id', '=', 'u.id')->where('mp.model_type', '=', self::USER_MODEL);
            })
            ->leftJoin('permissions as p', 'p.id', '=', 'mp.permission_id')
            ->where(function ($query): void {
                $query->whereNull('p.id')
                    ->orWhereNull('p.guard_name')
                    ->orWhere('p.guard_name', '<>', 'web')
                    ->orWhere(function ($q): void {
                    $q->where('u.account_context', 'employee')->where('p.permission_context', 'admin');
                })->orWhere(function ($q): void {
                    $q->where('u.account_context', 'backoffice')->where('p.permission_context', 'employee');
                });
            })->exists();
        if ($directPermissionMismatch) {
            $failures[] = 'direct permission context mismatches exist';
        }

        if ($this->permissionManifestMismatchExists()) {
            $failures[] = 'permission manifest mismatches exist';
        }

        $duplicateEmployeeAccounts = DB::table('muser')
            ->where('account_context', 'employee')
            ->groupBy('employee_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($duplicateEmployeeAccounts) {
            $failures[] = 'duplicate Employee account candidates exist';
        }

        $defaultRole = (string) config('authorization.default_employee_role', 'employee');
        if (! DB::table('roles')->where(['name' => $defaultRole, 'guard_name' => 'web', 'is_employee_role' => true])->exists()) {
            $failures[] = 'configured default Employee role is invalid';
        }

        if ($failures !== []) {
            throw new RuntimeException('Authorization context enforcement aborted: '.implode('; ', $failures));
        }
    }

    private function authoritativeRoleConflictExists(): bool
    {
        foreach (LegacyRoleContextManifest::entries() as $entry) {
            if (DB::table('roles')
                ->where('name', $entry['name'])
                ->where('guard_name', $entry['guard_name'])
                ->whereNotNull('is_employee_role')
                ->where('is_employee_role', '<>', $entry['is_employee_role'])
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    private function permissionManifestMismatchExists(): bool
    {
        $manifest = PermissionContextSeeder::contextMap();

        return DB::table('permissions')->get(['name', 'guard_name', 'permission_context'])
            ->contains(fn (object $permission): bool =>
                $permission->guard_name !== 'web'
                || ! array_key_exists($permission->name, $manifest)
                || $manifest[$permission->name] !== $permission->permission_context
            );
    }
};
