<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class EnhancementPermissionSeeder extends Seeder
{
    private string $guard = 'web';

    public function run(): void
    {
        if (! Schema::hasColumn('roles', 'is_employee_role') || ! Schema::hasColumn('permissions', 'permission_context')) {
            throw new \RuntimeException('Stage 1 authorization context schema is required before seeding roles and permissions.');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            $this->seedPermissions();
            $this->copyLegacyCompanyLoanPageAccess();
            $this->assignCompanyLoanApproverPermissions();
            $this->assignRolePermissions();
            $this->copyExistingAssignments();
            $this->seedDefaultRecords();
        });

        Cache::forget('spatie.permission.cache');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();

        foreach ($this->permissions() as $permission) {
            $payload = [
                'guard_name' => $this->guard,
                'updated_at' => $now,
            ];

            foreach (['fname', 'sub_name', 'group', 'sub_group'] as $column) {
                if (Schema::hasColumn('permissions', $column) && array_key_exists($column, $permission)) {
                    $payload[$column] = $permission[$column];
                }
            }

            $payload['permission_context'] = in_array($permission['name'], PermissionContextSeeder::SHARED_PERMISSIONS, true)
                ? Permission::CONTEXT_SHARED
                : (in_array($permission['name'], PermissionContextSeeder::EMPLOYEE_PERMISSIONS, true)
                    ? Permission::CONTEXT_EMPLOYEE
                    : Permission::CONTEXT_ADMIN);

            if (! DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', $this->guard)
                ->exists()) {
                $payload['created_at'] = $now;
            }

            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => $this->guard],
                $payload
            );
        }
    }

    private function copyLegacyCompanyLoanPageAccess(): void
    {
        if (! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $legacyPermissionId = DB::table('permissions')
            ->where('name', 'transother loan')
            ->where('guard_name', $this->guard)
            ->value('id');
        $companyLoansPermissionId = DB::table('permissions')
            ->where('name', 'transaction company loans')
            ->where('guard_name', $this->guard)
            ->value('id');

        if (! $legacyPermissionId || ! $companyLoansPermissionId) {
            return;
        }

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $legacyPermissionId)
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $companyLoansPermissionId,
                'role_id' => $roleId,
            ]);
        }
    }

    private function assignCompanyLoanApproverPermissions(): void
    {
        if (! Schema::hasTable('role_has_permissions') || ! Schema::hasColumn('roles', 'is_employee_role')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', $this->guard)
            ->whereIn('name', [
                'operations manager cash advance approvals view',
                'operations manager cash advance approvals approve',
                'employee company loan approvals view',
                'employee company loan approvals approve',
                'employee company loan approvals reject',
            ])
            ->pluck('id', 'name');

        $requiredNames = [
            'operations manager cash advance approvals view',
            'operations manager cash advance approvals approve',
            'employee company loan approvals view',
            'employee company loan approvals approve',
            'employee company loan approvals reject',
        ];
        if ($permissionIds->count() !== count($requiredNames)) {
            return;
        }

        $roleIds = DB::table('roles as r')
            ->where('r.guard_name', $this->guard)
            ->where('r.is_employee_role', true)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('role_has_permissions as rp')
                ->whereColumn('rp.role_id', 'r.id')
                ->where('rp.permission_id', $permissionIds['operations manager cash advance approvals view']))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('role_has_permissions as rp')
                ->whereColumn('rp.role_id', 'r.id')
                ->where('rp.permission_id', $permissionIds['operations manager cash advance approvals approve']))
            ->pluck('r.id');

        foreach ($roleIds as $roleId) {
            foreach (['employee company loan approvals view', 'employee company loan approvals approve', 'employee company loan approvals reject'] as $name) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionIds[$name],
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    private function assignRolePermissions(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions') || ! Schema::hasTable('permissions')) {
            return;
        }

        $adminNames = [
            'view account',
            'create account',
            'update account',
            'manage account status',
            'report payroll compliance view',
            'report payroll compliance export',
            'report payroll ub replenishment settings manage',
            'report payslip print settings manage',
            'transaction retention requests view',
            'transaction retention requests create',
            'transaction retention requests cancel',
            'transaction general charge atd file',
            'transaction general charge atd cancel',
            'transaction retention withdrawals',
            'transaction retention withdrawals approve',
            'transaction retention withdrawals reject',
            'transaction retention withdrawals release',
            'retention withdrawal print',
            'retention withdrawal print settings manage',
            'report retention view',
            'report retention print',
            'report retention print settings manage',
            'transaction service charge filing view',
            'transaction service charge filing create',
            'transaction service charge filing approve',
            'transaction service charge filing disapprove',
            'employee service charge approval view',
            'employee service charge approval approve',
            'employee service charge approval disapprove',
            'transaction travel pass view',
            'transaction travel pass print',
            'travel pass print settings manage',
            'report travel pass view',
            'report travel pass print',
            'cash advance print',
            'cash advance print settings manage',
            'report cash advance view',
            'company loans print',
            'company loans print settings manage',
            'report company loans view',
            'employee leave print',
            'admin leave print',
            'employee leave print settings manage',
            'employee official business print',
            'employee official business print settings manage',
            'transaction overtime request print',
            'transaction overtime claim print',
            'report overtime request print',
            'report overtime claim print',
            'overtime print settings manage',
            'view per employee deduction',
            'update per employee deduction',
            'transdtr monitoring view',
            'transdtr monitoring decide',
            'transaction company loans',
            'transaction company loan approve',
            'transaction company loan reject',
            'transaction company loan additional deduction approve',
            'transaction company loan additional deduction reject',
        ];

        $employeeNames = [
            'view employee retention',
            'employee retention filing',
            'employee retention filing print',
            'employee retention withdrawal filing',
            'employee retention withdrawal print',
            'employee service charge filing view',
            'employee service charge filing create',
            'employee travel pass filing',
            'employee travel pass print',
            'employee overtime request print',
            'employee overtime claim print',
            'employee cash advance filing',
            'employee cash advance print',
            'view employee company loans',
            'employee company loan filing',
            'employee company loan additional deduction request',
            'employee leave print',
            'employee official business print',
        ];

        $managerNames = [
            'employee retention approvals view',
            'employee retention approvals approve',
            'employee retention approvals reject',
            'operations manager retention approvals view',
            'operations manager retention approvals approve',
            'operations manager retention approvals reject',
            'operations manager retention withdrawal approvals view',
            'operations manager retention withdrawal approvals approve',
            'operations manager retention withdrawal approvals reject',
            'operations manager cash advance approvals view',
            'operations manager cash advance approvals approve',
            'operations manager cash advance approvals reject',
            'employee travel pass approvals view',
            'employee travel pass approvals approve',
            'employee travel pass approvals reject',
            'employee service charge approval view',
            'employee service charge approval approve',
            'employee service charge approval disapprove',
        ];

        $this->assignPermissionsToNamedRoles(
            ['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll', 'accounting_department'],
            $adminNames,
            false
        );

        $this->assignPermissionsToNamedRoles(
            [(string) config('authorization.default_employee_role', 'employee')],
            $employeeNames,
            true
        );

        $this->assignCompanyLoanPermissionsToCashAdvanceRoles();

        // Manager approvals run inside Employee Pages. They are intentionally not
        // assigned by role-name pattern; Employee-context manager roles receive
        // them explicitly through Role Privileges.
    }

    private function assignPermissionsToNamedRoles(array $roleNames, array $permissionNames, bool $employeeContext): void
    {
        $allowedContexts = $employeeContext
            ? [Permission::CONTEXT_EMPLOYEE, Permission::CONTEXT_SHARED]
            : [Permission::CONTEXT_ADMIN, Permission::CONTEXT_SHARED];

        $permissionIds = DB::table('permissions')
            ->where('guard_name', $this->guard)
            ->whereIn('name', $permissionNames)
            ->whereIn('permission_context', $allowedContexts)
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        $roles = DB::table('roles')
            ->where('guard_name', $this->guard)
            ->whereIn('name', $roleNames)
            ->where('is_employee_role', $employeeContext);

        foreach ($roles->pluck('id') as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    private function assignCompanyLoanPermissionsToCashAdvanceRoles(): void
    {
        $cashAdvanceViewId = DB::table('permissions')
            ->where('guard_name', $this->guard)
            ->where('name', 'view employee cash advance')
            ->value('id');

        if (! $cashAdvanceViewId) {
            return;
        }

        $employeeRoleIds = DB::table('roles')
            ->where('guard_name', $this->guard)
            ->where('is_employee_role', true)
            ->pluck('id');

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $cashAdvanceViewId)
            ->whereIn('role_id', $employeeRoleIds)
            ->pluck('role_id');

        $permissionIds = DB::table('permissions')
            ->where('guard_name', $this->guard)
            ->whereIn('name', ['view employee company loans', 'employee company loan filing', 'employee company loan additional deduction request'])
            ->where('permission_context', Permission::CONTEXT_EMPLOYEE)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    private function copyExistingAssignments(): void
    {
        $copies = [
            'view employee retention' => [
                'employee retention filing',
                'employee retention filing print',
                'employee retention withdrawal filing',
                'employee retention withdrawal print',
            ],
            'transaction retention withdrawals' => [
                'retention withdrawal print',
            ],
            'view employee cash advance' => [
                'employee cash advance filing',
                'employee cash advance print',
            ],
            'transaction cash advance' => [
                'cash advance print',
            ],
            'view obligatory deduction' => [
                'view per employee deduction',
            ],
            'update obligatory deduction' => [
                'update per employee deduction',
            ],
            'transdtr dtrrecord' => [
                'transdtr monitoring view',
            ],
            'transdtr dtrrecord evaluate' => [
                'transdtr monitoring decide',
            ],
        ];

        foreach ($copies as $sourceName => $targetNames) {
            $this->copyPermissionAssignments($sourceName, $targetNames);
        }
    }

    private function copyPermissionAssignments(string $sourceName, array $targetNames): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $sourceId = DB::table('permissions')
            ->where('name', $sourceName)
            ->where('guard_name', $this->guard)
            ->value('id');

        if (! $sourceId) {
            return;
        }

        foreach ($targetNames as $targetName) {
            $targetId = DB::table('permissions')
                ->where('name', $targetName)
                ->where('guard_name', $this->guard)
                ->value('id');

            if (! $targetId) {
                continue;
            }

            $targetContext = DB::table('permissions')->where('id', $targetId)->value('permission_context');

            if (Schema::hasTable('role_has_permissions')) {
                foreach (DB::table('role_has_permissions')->where('permission_id', $sourceId)->pluck('role_id') as $roleId) {
                    $role = DB::table('roles')->where('id', $roleId)->first(['is_employee_role']);
                    if ($role === null || $role->is_employee_role === null || $targetContext === null) {
                        continue;
                    }

                    $compatible = $targetContext === Permission::CONTEXT_SHARED
                        || ($targetContext === Permission::CONTEXT_EMPLOYEE && (bool) $role->is_employee_role)
                        || ($targetContext === Permission::CONTEXT_ADMIN && ! (bool) $role->is_employee_role);

                    if (! $compatible) {
                        continue;
                    }

                    DB::table('role_has_permissions')->updateOrInsert([
                        'permission_id' => $targetId,
                        'role_id' => $roleId,
                    ]);
                }
            }

            // Direct model permissions are not propagated. Account access is
            // intentionally managed through one context-compatible role.
        }
    }

    private function seedDefaultRecords(): void
    {
        $this->seedMemoSeverityLevels();
        $this->seedAttendanceSettings();
        $this->seedRetentionDeduction();
        $this->seedServiceChargeBenefit();
        $this->seedTravelAllowanceBenefit();
    }

    private function seedMemoSeverityLevels(): void
    {
        if (! Schema::hasTable('memo_severity_levels')) {
            return;
        }

        foreach ([
            ['name' => 'Info', 'code' => 'info', 'color' => 'info', 'sort_order' => 10],
            ['name' => 'Warning', 'code' => 'warning', 'color' => 'warning', 'sort_order' => 20],
            ['name' => 'Violation', 'code' => 'violation', 'color' => 'danger', 'sort_order' => 30],
        ] as $level) {
            DB::table('memo_severity_levels')->updateOrInsert(
                ['name' => $level['name']],
                array_merge($level, [
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }
    }

    private function seedAttendanceSettings(): void
    {
        if (! Schema::hasTable('attendance_settings')) {
            return;
        }

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_late_grace_minutes'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_late_grace_minutes')
                    ->value('setting_value') ?? '0',
                'description' => 'Global grace period in minutes before AM/PM time-in is counted as late.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_undertime_grace_minutes'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_undertime_grace_minutes')
                    ->value('setting_value') ?? '0',
                'description' => 'Global grace period in minutes before AM/PM time-out is counted as undertime.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_late_grace_per_punch'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_late_grace_per_punch')
                    ->value('setting_value') ?? '1',
                'description' => 'Apply late grace separately to each AM/PM time-in when enabled; otherwise share it across the payroll period.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_approver_late_grace_minutes'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_approver_late_grace_minutes')
                    ->value('setting_value') ?? '30',
                'description' => 'Daily late-grace allowance for employees with the Approval permission, shared across AM/PM time-ins.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_approver_late_grace_per_day'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_approver_late_grace_per_day')
                    ->value('setting_value') ?? '1',
                'description' => 'Give the approver late-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_approver_undertime_grace_minutes'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_approver_undertime_grace_minutes')
                    ->value('setting_value') ?? '3',
                'description' => 'Undertime-grace allowance for employees with the Approval permission; scope is controlled by dtr_approver_undertime_grace_per_day.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_approver_undertime_grace_per_day'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_approver_undertime_grace_per_day')
                    ->value('setting_value') ?? '1',
                'description' => 'Give the approver undertime-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('attendance_settings')->updateOrInsert(
            ['setting_key' => 'dtr_undertime_grace_per_punch'],
            [
                'setting_value' => DB::table('attendance_settings')
                    ->where('setting_key', 'dtr_undertime_grace_per_punch')
                    ->value('setting_value') ?? '1',
                'description' => 'Apply undertime grace separately to each AM/PM time-out when enabled; otherwise share it across the payroll period.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    private function seedRetentionDeduction(): void
    {
        if (! Schema::hasTable('deduction')) {
            return;
        }

        $exists = DB::table('deduction')
            ->where('name', 'Retention / Employee Savings')
            ->when(Schema::hasColumn('deduction', 'code'), fn ($query) => $query->orWhere('code', 'RETENTION_SAVINGS'))
            ->exists();

        if ($exists) {
            return;
        }

        $payload = [
            'name' => 'Retention / Employee Savings',
            'obliga' => '0',
            'deductype' => '0',
            'contritype' => '2',
            'groupto' => '0',
            'taxable' => '0',
            'ssscon' => 0,
        ];

        if (Schema::hasColumn('deduction', 'code')) {
            $payload['code'] = 'RETENTION_SAVINGS';
        }

        DB::table('deduction')->insert($payload);
    }

    private function seedServiceChargeBenefit(): void
    {
        $this->seedBenefit(
            'SERVICE_CHARGE',
            'Service Charge'
        );
    }

    private function seedTravelAllowanceBenefit(): void
    {
        $this->seedBenefit(
            'TRAVEL_ALLOWANCE',
            'Travel Order / Field Work Allowance'
        );
    }

    private function seedBenefit(string $code, string $name): void
    {
        if (! Schema::hasTable('benefit')) {
            return;
        }

        $exists = DB::table('benefit')
            ->where('name', $name)
            ->when(Schema::hasColumn('benefit', 'code'), fn ($query) => $query->orWhere('code', $code))
            ->exists();

        if ($exists) {
            return;
        }

        $payload = [
            'name' => $name,
            'contri' => '0',
            'tax' => '0',
            'typebeni' => 1,
            'ratebeni' => 0,
            'ssscon' => 0,
        ];

        if (Schema::hasColumn('benefit', 'code')) {
            $payload['code'] = $code;
        }

        if (Schema::hasColumn('benefit', 'computation_type')) {
            $payload['computation_type'] = 'fixed';
        }

        DB::table('benefit')->insert($payload);
    }

    private function permissions(): array
    {
        return [
            ['name' => 'view account', 'fname' => 'View Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Page'],
            ['name' => 'create account', 'fname' => 'Create Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
            ['name' => 'update account', 'fname' => 'Update Account', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
            ['name' => 'manage account status', 'fname' => 'Manage Account Status', 'sub_name' => 'Account', 'group' => 'setup', 'sub_group' => 'Permission'],
            ['name' => 'view leave credit policies', 'fname' => 'View Leave Credit Policies', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'manage leave credit policies', 'fname' => 'Manage Leave Credit Policies', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'assign leave credit policy', 'fname' => 'Assign Leave Credit Policy', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'initialize leave credits', 'fname' => 'Initialize Leave Credits', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'adjust leave credits', 'fname' => 'Adjust Leave Credits', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'report payroll compliance view', 'fname' => 'Payroll Compliance Export', 'sub_name' => 'Payroll Compliance Export', 'group' => 'report', 'sub_group' => 'Page'],
            ['name' => 'report payroll compliance export', 'fname' => 'Export Payroll Compliance', 'sub_name' => 'Payroll Compliance Export', 'group' => 'report', 'sub_group' => 'Permission'],
            ['name' => 'report payroll compliance settings manage', 'fname' => 'Manage Payroll Compliance Settings', 'sub_name' => 'Payroll Compliance Export', 'group' => 'report', 'sub_group' => 'Permission'],
            ['name' => 'report payroll ub replenishment settings manage', 'fname' => 'Manage UB Replenishment Settings', 'sub_name' => 'Payroll', 'group' => 'report', 'sub_group' => 'Permission'],
            ['name' => 'report payslip print settings manage', 'fname' => 'Manage Payslip Print Settings', 'sub_name' => 'Payslip', 'group' => 'reports', 'sub_group' => 'Permission'],

            ['name' => 'view employee retention', 'fname' => 'Retention / Savings', 'sub_name' => 'Retention / Savings', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'view employee company loans', 'fname' => 'Company Loans', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Page'],
            ['name' => 'employee company loan filing', 'fname' => 'File Company Loan', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Permission'],
            ['name' => 'employee company loan additional deduction request', 'fname' => 'Request Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Permission'],
            ['name' => 'employee company loan approvals view', 'fname' => 'Company Loan Requests', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'employee company loan approvals approve', 'fname' => 'Approve Company Loan Request', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'employee company loan approvals reject', 'fname' => 'Reject Company Loan Request', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'transaction company loans', 'fname' => 'Company Loans', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction company loan approve', 'fname' => 'Approve Company Loan', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction company loan reject', 'fname' => 'Reject Company Loan', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction company loan additional deduction approve', 'fname' => 'Approve Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction company loan additional deduction reject', 'fname' => 'Reject Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transother loan', 'fname' => 'Access Payroll Loan Data', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transother loan add', 'fname' => 'Add Payroll Loan Record', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transother loan upd', 'fname' => 'Update Payroll Loan Record', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transother loan del', 'fname' => 'Delete Payroll Loan Record', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction retention requests view', 'fname' => 'Retention Requests', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction retention requests create', 'fname' => 'Create Retention Request', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction retention requests cancel', 'fname' => 'Cancel Retention Request', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction general charge atd file', 'fname' => 'Account Charge Management', 'sub_name' => 'Account Charge', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction general charge atd cancel', 'fname' => 'Cancel Pending Account Charge', 'sub_name' => 'Account Charge', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction general charge setup manage', 'fname' => 'Account Charge Setup', 'sub_name' => 'Account Charge', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction retention withdrawals', 'fname' => 'Retention Withdrawals', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction retention withdrawals approve', 'fname' => 'Approve Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction retention withdrawals reject', 'fname' => 'Reject Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction retention withdrawals release', 'fname' => 'Release Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'employee retention approvals view', 'fname' => 'Retention Approval', 'sub_name' => 'Retention Approval', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'employee retention approvals approve', 'fname' => 'Approve Retention Authorization', 'sub_name' => 'Retention Approval', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'employee retention approvals reject', 'fname' => 'Reject Retention Authorization', 'sub_name' => 'Retention Approval', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'employee retention filing', 'fname' => 'Retention Filing', 'sub_name' => 'Retention Filing', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'employee retention filing print', 'fname' => 'Print Employee Retention Request', 'sub_name' => 'Retention Filing', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention approvals view', 'fname' => 'Employee Retention Requests', 'sub_name' => 'Employee Retention Requests', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'operations manager retention approvals approve', 'fname' => 'Approve Employee Retention Request', 'sub_name' => 'Employee Retention Requests', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention approvals reject', 'fname' => 'Reject Employee Retention Request', 'sub_name' => 'Employee Retention Requests', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'employee retention withdrawal filing', 'fname' => 'File Retention Withdrawal', 'sub_name' => 'Retention Withdrawal', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'employee retention withdrawal print', 'fname' => 'Print Own Retention Withdrawal', 'sub_name' => 'Retention Withdrawal', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention withdrawal approvals view', 'fname' => 'Retention Withdrawal Requests', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'operations manager retention withdrawal approvals approve', 'fname' => 'Approve Retention Withdrawal Request', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention withdrawal approvals reject', 'fname' => 'Reject Retention Withdrawal Request', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'retention withdrawal print', 'fname' => 'Print Retention Withdrawal Form', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'retention withdrawal print settings manage', 'fname' => 'Manage Retention Withdrawal Print Settings', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'report retention view', 'fname' => 'Retention Savings', 'sub_name' => 'Retention Savings', 'group' => 'reports', 'sub_group' => 'Page'],
            ['name' => 'report general charge atd view', 'fname' => 'Unused Legacy Account Charge Report Permission', 'sub_name' => 'Account Charges', 'group' => 'reports', 'sub_group' => 'Page'],
            ['name' => 'report general charge atd print', 'fname' => 'Unused Legacy Account Charge Print Permission', 'sub_name' => 'Account Charges', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'employee general charge approvals view', 'fname' => 'Account Charge Approvals', 'sub_name' => 'Account Charge Approvals', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'employee general charge approvals approve', 'fname' => 'Approve Account Charge', 'sub_name' => 'Account Charge Approvals', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'employee general charge approvals reject', 'fname' => 'Disapprove Account Charge', 'sub_name' => 'Account Charge Approvals', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'report retention print', 'fname' => 'Print Retention ATD', 'sub_name' => 'Retention Savings', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'report retention print settings manage', 'fname' => 'Manage Retention Print Settings', 'sub_name' => 'Retention Savings', 'group' => 'reports', 'sub_group' => 'Permission'],

            ['name' => 'transaction service charge filing view', 'fname' => 'Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction service charge filing create', 'fname' => 'Create Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction service charge filing approve', 'fname' => 'Approve Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transaction service charge filing disapprove', 'fname' => 'Disapprove Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'employee service charge filing view', 'fname' => 'Employee Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'employee', 'sub_group' => 'Page'],
            ['name' => 'employee service charge filing create', 'fname' => 'Create Employee Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'employee', 'sub_group' => 'Permission'],
            ['name' => 'employee service charge approval view', 'fname' => 'Service Charge Approval', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Page'],
            ['name' => 'employee service charge approval approve', 'fname' => 'Approve Service Charge Filing', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Permission'],
            ['name' => 'employee service charge approval disapprove', 'fname' => 'Disapprove Service Charge Filing', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Permission'],

            ['name' => 'employee travel pass filing', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'filling', 'sub_group' => 'Page'],
            ['name' => 'employee travel pass print', 'fname' => 'Print Own Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'employee travel pass approvals view', 'fname' => 'Travel Pass Approvals', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'employee travel pass approvals approve', 'fname' => 'Approve Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'employee travel pass approvals reject', 'fname' => 'Reject Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'transaction travel pass view', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transaction travel pass print', 'fname' => 'Print Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'travel pass print settings manage', 'fname' => 'Manage Travel Pass Print Settings', 'sub_name' => 'Travel Pass', 'group' => 'travel-pass', 'sub_group' => 'Permission'],
            ['name' => 'report travel pass view', 'fname' => 'Travel Pass', 'sub_name' => 'Travel Pass', 'group' => 'reports', 'sub_group' => 'Page'],
            ['name' => 'report travel pass print', 'fname' => 'Print Travel Pass Report', 'sub_name' => 'Travel Pass', 'group' => 'reports', 'sub_group' => 'Permission'],

            ['name' => 'employee cash advance print', 'fname' => 'Print Own Vale Request', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'employee cash advance filing', 'fname' => 'File Vale Request', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'operations manager cash advance approvals view', 'fname' => 'View Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'operations manager cash advance approvals approve', 'fname' => 'Approve Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'operations manager cash advance approvals reject', 'fname' => 'Reject Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'cash advance print', 'fname' => 'Print Vale Request Form', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'cash advance print settings manage', 'fname' => 'Manage Vale Print Settings', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'report cash advance view', 'fname' => 'Vale Request Report', 'sub_name' => 'Vale Requests', 'group' => 'reports', 'sub_group' => 'Page'],
            ['name' => 'company loans print', 'fname' => 'Print Company Loan Request Form', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'company loans print settings manage', 'fname' => 'Manage Company Loan Print Settings', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'report company loans view', 'fname' => 'Company Loan Request Report', 'sub_name' => 'Company Loans', 'group' => 'reports', 'sub_group' => 'Page'],

            ['name' => 'employee official business print', 'fname' => 'Print Field Work Form', 'sub_name' => 'Official Business', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'employee official business print settings manage', 'fname' => 'Manage Field Work Print Settings', 'sub_name' => 'Official Business', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'employee leave print', 'fname' => 'Print Leave Request Form', 'sub_name' => 'Leave', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'admin leave print', 'fname' => 'Print Employee Leave Request Form', 'sub_name' => 'Leave', 'group' => 'leave', 'sub_group' => 'Permission'],
            ['name' => 'employee leave print settings manage', 'fname' => 'Manage Leave Print Settings', 'sub_name' => 'Leave', 'group' => 'leave', 'sub_group' => 'Permission'],

            ['name' => 'employee overtime request print', 'fname' => 'Print Own Overtime Request', 'sub_name' => 'Overtime Request', 'group' => 'overtime-request', 'sub_group' => 'Permission'],
            ['name' => 'employee overtime claim print', 'fname' => 'Print Own Overtime Claim', 'sub_name' => 'Overtime Claim', 'group' => 'overtime-claim', 'sub_group' => 'Permission'],
            ['name' => 'transaction overtime request print', 'fname' => 'Print Overtime Request', 'sub_name' => 'Overtime Request', 'group' => 'overtime-request', 'sub_group' => 'Permission'],
            ['name' => 'transaction overtime claim print', 'fname' => 'Print Overtime Claim', 'sub_name' => 'Overtime Claim', 'group' => 'overtime-claim', 'sub_group' => 'Permission'],
            ['name' => 'report overtime request print', 'fname' => 'Print Overtime Request Report', 'sub_name' => 'Overtime Request', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'report overtime claim print', 'fname' => 'Print Overtime Claim Report', 'sub_name' => 'Overtime Claim', 'group' => 'reports', 'sub_group' => 'Permission'],
            ['name' => 'overtime print settings manage', 'fname' => 'Manage Overtime Print Settings', 'sub_name' => 'Overtime', 'group' => 'overtime', 'sub_group' => 'Permission'],

            ['name' => 'view per employee deduction', 'fname' => 'Per Employee Deduction', 'sub_name' => 'Per Employee Deduction', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'update per employee deduction', 'fname' => 'Update Per Employee Deduction', 'sub_name' => 'Per Employee Deduction', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'transdtr monitoring view', 'fname' => 'DTR Monitoring', 'sub_name' => 'DTR Monitoring', 'group' => 'transaction', 'sub_group' => 'Page'],
            ['name' => 'transdtr monitoring decide', 'fname' => 'Approve/Disapprove DTR Monitoring', 'sub_name' => 'DTR Monitoring', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ];
    }
}
