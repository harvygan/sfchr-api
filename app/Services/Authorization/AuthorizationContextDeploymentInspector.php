<?php

namespace App\Services\Authorization;

use App\Models\UserManagement\UserModel;
use App\Support\Authorization\LegacyRoleContextManifest;
use App\Support\Authorization\DepartmentApproverPermissionBundle;
use Database\Seeders\PermissionContextSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AuthorizationContextDeploymentInspector
{
    private const USER_MODEL = UserModel::class;

    public function __construct(
        private readonly AuthorizationContextReadinessService $infrastructure
    ) {}

    /** @return array{ready: bool, failures: array<int, string>} */
    public function inspectEnforcementReadiness(bool $refresh = false): array
    {
        $infrastructure = $this->infrastructure->inspect($refresh);
        if (! $infrastructure['ready']) {
            return $infrastructure;
        }

        try {
            $failures = array_merge($this->transitionSchemaFailures(), $this->globalDataFailures());
        } catch (Throwable $exception) {
            report($exception);
            $failures = ['authorization context enforcement readiness could not be inspected'];
        }

        return ['ready' => $failures === [], 'failures' => $failures];
    }

    /** @return array{ready: bool, failures: array<int, string>} */
    public function inspectCutoverReadiness(bool $refresh = false): array
    {
        $enforcement = $this->inspectEnforcementReadiness($refresh);
        if (! $enforcement['ready']) {
            return $enforcement;
        }

        try {
            $failures = $this->finalSchemaFailures();
        } catch (Throwable $exception) {
            report($exception);
            $failures = ['authorization context cutover readiness could not be inspected'];
        }

        return ['ready' => $failures === [], 'failures' => $failures];
    }

    /** @return array<int, string> */
    private function transitionSchemaFailures(): array
    {
        $failures = [];

        foreach ([
            ['muser', 'muser_account_ctx_idx'],
            ['muser', 'muser_employee_ctx_idx'],
            ['roles', 'roles_guard_emp_ctx_idx'],
            ['permissions', 'perms_guard_ctx_idx'],
        ] as [$table, $index]) {
            if (! $this->hasIndex($table, $index)) {
                $failures[] = "$table index $index is unavailable";
            }
        }

        return $failures;
    }

    /** @return array<int, string> */
    private function globalDataFailures(): array
    {
        $checks = [
            'unresolved account contexts exist' => fn () => DB::table('muser')->whereNull('account_context')->exists(),
            'unknown account context values exist' => fn () => DB::table('muser')->whereNotIn('account_context', ['employee', 'backoffice'])->exists(),
            'unknown role context values exist' => fn () => DB::table('roles')->whereNotNull('is_employee_role')->whereNotIn('is_employee_role', [0, 1])->exists(),
            'unresolved permission contexts exist' => fn () => DB::table('permissions')->whereNull('permission_context')->exists(),
            'unknown permission context values exist' => fn () => DB::table('permissions')->whereNotIn('permission_context', ['admin', 'employee', 'shared'])->exists(),
            'configured default Employee role is invalid' => fn () => ! DB::table('roles')->where([
                'name' => (string) config('authorization.default_employee_role', 'employee'),
                'guard_name' => 'web',
                'is_employee_role' => true,
            ])->exists(),
            'accounts without exactly one role exist' => fn () => $this->invalidRoleCountsExist(),
            'invalid account linkage or role compatibility exists' => fn () => $this->invalidAccountsExist(),
            'role permission context mismatches exist' => fn () => $this->rolePermissionMismatchExists(),
            'direct permission context mismatches exist' => fn () => $this->directPermissionMismatchExists(),
            'permission manifest mismatches exist' => fn () => $this->permissionManifestMismatchExists(),
            'duplicate Employee accounts exist' => fn () => DB::table('muser')->where('account_context', 'employee')->groupBy('employee_id')->havingRaw('COUNT(*) > 1')->exists(),
        ];

        $failures = array_merge(
            $this->unresolvedRoleFailures(),
            $this->authoritativeRoleConflictFailures()
        );
        foreach ($checks as $message => $check) {
            if ($check()) {
                $failures[] = $message;
            }
        }

        return $failures;
    }

    /** @return array<int, string> */
    private function unresolvedRoleFailures(): array
    {
        return DB::table('roles')
            ->whereNull('is_employee_role')
            ->orderBy('guard_name')
            ->orderBy('name')
            ->get(['name', 'guard_name'])
            ->map(fn (object $role): string => sprintf(
                'unresolved role context: %s[%s] has NULL role context',
                $role->name,
                $role->guard_name
            ))
            ->all();
    }

    /** @return array<int, string> */
    private function authoritativeRoleConflictFailures(): array
    {
        $failures = [];

        foreach (LegacyRoleContextManifest::entries() as $entry) {
            $role = DB::table('roles')
                ->where('name', $entry['name'])
                ->where('guard_name', $entry['guard_name'])
                ->whereNotNull('is_employee_role')
                ->first(['is_employee_role']);

            if ($role === null || (bool) $role->is_employee_role === $entry['is_employee_role']) {
                continue;
            }

            $actual = (bool) $role->is_employee_role ? 'Employee' : 'Back Office';
            $expected = $entry['is_employee_role'] ? 'Employee' : 'Back Office';
            $failures[] = sprintf(
                'authoritative role conflict: %s[%s] is classified %s; expected %s',
                $entry['name'],
                $entry['guard_name'],
                $actual,
                $expected
            );
        }

        return $failures;
    }

    /** @return array<int, string> */
    private function finalSchemaFailures(): array
    {
        $failures = [];

        if (! $this->hasIndex('muser', 'muser_one_employee_account_uq')) {
            $failures[] = 'muser index muser_one_employee_account_uq is unavailable';
        }

        if (! Schema::hasColumn('muser', 'employee_account_employee_id')) {
            $failures[] = 'generated Employee account key is unavailable';
        }

        foreach ([
            ['muser', 'account_context'],
            ['roles', 'is_employee_role'],
            ['permissions', 'permission_context'],
        ] as [$table, $column]) {
            $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);
            if (($definition['nullable'] ?? true) === true) {
                $failures[] = "$table.$column is still nullable";
            }
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach ([
                ['muser', 'muser_account_context_chk'],
                ['muser', 'muser_employee_link_chk'],
                ['permissions', 'permissions_context_chk'],
            ] as [$table, $constraint]) {
                if (! $this->hasConstraint($table, $constraint)) {
                    $failures[] = "$table constraint $constraint is unavailable";
                }
            }
        }

        return $failures;
    }

    private function invalidRoleCountsExist(): bool
    {
        return DB::query()->fromSub(
            DB::table('muser as u')
                ->leftJoin('model_has_roles as mr', function ($join): void {
                    $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', self::USER_MODEL);
                })
                ->groupBy('u.id')
                ->selectRaw('u.id, COUNT(mr.role_id) role_count'),
            'role_counts'
        )->where('role_count', '<>', 1)->exists();
    }

    private function invalidAccountsExist(): bool
    {
        return DB::table('muser as u')
            ->join('model_has_roles as mr', function ($join): void {
                $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', self::USER_MODEL);
            })
            ->leftJoin('roles as r', 'r.id', '=', 'mr.role_id')
            ->leftJoin('employee as e', 'e.id', '=', 'u.employee_id')
            ->where(function ($query): void {
                $query->whereNull('r.id')
                    ->orWhereNull('r.guard_name')
                    ->orWhere('r.guard_name', '<>', 'web')
                    ->orWhere(fn ($q) => $q->where('u.account_context', 'employee')->where('r.is_employee_role', false))
                    ->orWhere(fn ($q) => $q->where('u.account_context', 'backoffice')->where('r.is_employee_role', true))
                    ->orWhere(fn ($q) => $q->where('u.account_context', 'employee')->whereNull('u.employee_id'))
                    ->orWhere(fn ($q) => $q->whereNotNull('u.employee_id')->whereNull('e.id'));
            })->exists();
    }

    private function rolePermissionMismatchExists(): bool
    {
        return DB::table('roles as r')->join('role_has_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->leftJoin('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where(fn ($q) => $q
                ->whereNull('p.id')
                ->orWhereNull('p.guard_name')
                ->orWhere('p.guard_name', '<>', 'web')
                ->orWhere(fn ($x) => $x->where('r.is_employee_role', true)->where('p.permission_context', 'admin'))
                ->orWhere(fn ($x) => $x->where('r.is_employee_role', false)
                    ->where('p.permission_context', 'employee')
                    ->whereNotIn('p.name', DepartmentApproverPermissionBundle::names())))
            ->exists();
    }

    private function directPermissionMismatchExists(): bool
    {
        return DB::table('muser as u')->join('model_has_permissions as mp', function ($join): void {
            $join->on('mp.model_id', '=', 'u.id')->where('mp.model_type', '=', self::USER_MODEL);
        })->leftJoin('permissions as p', 'p.id', '=', 'mp.permission_id')
            ->where(fn ($q) => $q
                ->whereNull('p.id')
                ->orWhereNull('p.guard_name')
                ->orWhere('p.guard_name', '<>', 'web')
                ->orWhere(fn ($x) => $x->where('u.account_context', 'employee')->where('p.permission_context', 'admin'))
                ->orWhere(fn ($x) => $x->where('u.account_context', 'backoffice')
                    ->where('p.permission_context', 'employee')
                    ->where(function ($permission): void {
                        $permission->whereNull('u.employee_id')
                            ->orWhereNotIn('p.name', DepartmentApproverPermissionBundle::names());
                    })))
            ->exists();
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

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(
            fn (array $index): bool => ($index['name'] ?? null) === $name
        );
    }

    private function hasConstraint(string $table, string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->exists();
    }
}
