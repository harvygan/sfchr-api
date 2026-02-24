<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    public function run()
    {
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
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission]);
        }

        // --------------------
        // 2. CREATE ROLES
        // --------------------
        $roles = [
            'admin',
            'hr_time_keeper',
            'it_assistant',
            'accounting_department',
            'user',
            'administrator',
            'hr_recruitment',
            'hr_head',
            'audit_department',
        ];

        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        // --------------------
        // 3. ASSIGN PERMISSIONS TO ROLES
        // --------------------

        // Example mapping based on your ulevpriv table
        Role::findByName('admin')->syncPermissions([
            'branch','department','salary_grade','deduction','benefits','attendance',
            'new_employee','user_level','username',
            'adjustment_benefits','adjustment_deduction','employee_benefits','dtr_schedule',
            'leave_credit','obligatory_deduction','resign','salary','payroll_sheet',
            'report_payroll','report_payslip','report_contribution',
            'report_contribution_summary',
        ]);

        Role::findByName('hr_time_keeper')->syncPermissions([
            'attendance','dtr_schedule','dtr_adjustment','leave','ob_time','travel_order',
            'report_dtr_deduction','report_dtr_leavecredit','report_dtr_overtime',
            'report_dtr_latesummary','report_dtr_leave','report_dtr_ob','report_dtr_ot_claim',
            'report_dtr_ot_request','report_dtr_travel','report_leave_individual',
            'report_leave_monitoring','report_leave_monthly','report_leave_summary',
        ]);

        Role::findByName('it_assistant')->syncPermissions([
            'branch','department','salary_grade','deduction','benefits','attendance',
            'new_employee','user_level','username',
            'adjustment_deduction','adjustment_benefits','employee_benefits',
            'dtr_schedule','leave_credit','obligatory_deduction','salary','payroll_sheet',
            'report_payroll','report_payslip','report_contribution',
            'report_contribution_summary',
        ]);

        Role::findByName('accounting_department')->syncPermissions([
            'employee_benefits','salary','payroll_sheet','leave_credit','obligatory_deduction',
            'report_payroll','report_payslip','report_contribution','report_contribution_summary',
        ]);

        Role::findByName('user')->syncPermissions([
            'leave','travel_order','ob_time','dtr_adjustment',
            'overtime_claim','overtime_request','report_dtr_leave','report_dtr_ob',
        ]);

        // Add remaining roles as needed following your old ulevpriv table

        $this->command->info('Roles and Permissions seeded successfully.');
    }
}
