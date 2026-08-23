<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\Concerns\ResolvesContextualRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PermissionSeeder extends Seeder
{
    use ResolvesContextualRoles;

    public function run()
    {
        if (! Schema::hasColumn('roles', 'is_employee_role') || ! Schema::hasColumn('permissions', 'permission_context')) {
            throw new RuntimeException('Stage 1 authorization context schema is required before seeding roles and permissions.');
        }
        // --------------------
        // 1. CREATE PERMISSIONS
        // --------------------
        $permissions = [

            'view dashboard',

            'view setup.branch',
            'view setup.department',
            'view setup.positions',
            'view setup.attendance',
            'view setup.deduction',
            'view setup.benefits',
            'view setup.salarygrade',
            'view setup.employee',
            'view setup.username',
            'view setup.userlevel',

            'view transaction.employee',
            'view transaction.schedule',
            'view transaction.dtr',
            'view transaction.member_deduction',

            'view report.payroll',
            'view report.payslip',
            'view report.contribution',
            'view report.employee_information',
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['permission_context' => Permission::CONTEXT_ADMIN]
            );
        }

        // --------------------
        // 2. CREATE ROLES
        // --------------------
        $adminRole = $this->resolveAuthoritativeRole('admin', false);
        $this->resolveAuthoritativeRole('administrator', false);

        $disputedBackOfficePermissionTargets = collect([
            'hr_time_keeper',
            'it_assistant',
            'accounting_department',
            'user',
            'hr_recruitment',
            'hr_head',
            'audit_department',
        ])->mapWithKeys(fn (string $name): array => [
            $name => $this->findExplicitRoleForPermissions($name, false),
        ]);

        // --------------------
        // 3. ASSIGN PERMISSIONS TO ROLES
        // --------------------

        // Example mapping based on your ulevpriv table
        $this->syncExistingCompatiblePermissions($adminRole, [
            'branch', 'department', 'salary_grade', 'deduction', 'benefits', 'attendance',
            'new_employee', 'user_level', 'username',
            'adjustment_benefits', 'adjustment_deduction', 'employee_benefits', 'dtr_schedule',
            'leave_credit', 'obligatory_deduction', 'resign', 'salary', 'payroll_sheet',
            'report_payroll', 'report_payslip', 'report_contribution',
            'report_contribution_summary',
        ]);

        $this->syncExistingCompatiblePermissions($disputedBackOfficePermissionTargets->get('hr_time_keeper'), [
            'attendance', 'dtr_schedule', 'dtr_adjustment', 'leave', 'ob_time', 'travel_order',
            'report_dtr_deduction', 'report_dtr_leavecredit', 'report_dtr_overtime',
            'report_dtr_latesummary', 'report_dtr_leave', 'report_dtr_ob', 'report_dtr_ot_claim',
            'report_dtr_ot_request', 'report_dtr_travel', 'report_leave_individual',
            'report_leave_monitoring', 'report_leave_monthly', 'report_leave_summary',
        ]);

        $this->syncExistingCompatiblePermissions($disputedBackOfficePermissionTargets->get('it_assistant'), [
            'branch', 'department', 'salary_grade', 'deduction', 'benefits', 'attendance',
            'new_employee', 'user_level', 'username',
            'adjustment_deduction', 'adjustment_benefits', 'employee_benefits',
            'dtr_schedule', 'leave_credit', 'obligatory_deduction', 'salary', 'payroll_sheet',
            'report_payroll', 'report_payslip', 'report_contribution',
            'report_contribution_summary',
        ]);

        $this->syncExistingCompatiblePermissions($disputedBackOfficePermissionTargets->get('accounting_department'), [
            'employee_benefits', 'salary', 'payroll_sheet', 'leave_credit', 'obligatory_deduction',
            'report_payroll', 'report_payslip', 'report_contribution', 'report_contribution_summary',
        ]);

        $this->syncExistingCompatiblePermissions($disputedBackOfficePermissionTargets->get('user'), [
            'leave', 'travel_order', 'ob_time', 'dtr_adjustment',
            'overtime_claim', 'overtime_request', 'report_dtr_leave', 'report_dtr_ob',
        ]);

        // Add remaining roles as needed following your old ulevpriv table

        $this->command->info('Roles and Permissions seeded successfully.');
    }

    private function syncExistingCompatiblePermissions(?Role $role, array $names): void
    {
        if ($role === null) {
            return;
        }

        $permissions = Permission::query()
            ->where('guard_name', $role->guard_name)
            ->whereIn('name', $names)
            ->whereIn('permission_context', $role->allowedPermissionContexts())
            ->get();

        $missingOrIncompatible = collect($names)->diff($permissions->pluck('name'))->values();
        if ($missingOrIncompatible->isNotEmpty()) {
            $this->command?->warn(sprintf(
                'Role %s permission synchronization skipped missing or incompatible keys: %s',
                $role->name,
                $missingOrIncompatible->implode(', ')
            ));
        }

        $role->syncPermissions($permissions);
    }
}
