<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    public function run()
    {
        // 1️⃣ Create all permissions from old upriv table
        $permissions = [
            'branch','department','salary_grade','deduction','benefits','attendance',
            'new_employee','user_level','username','position',
            'schedule_of_deduction','schedule_of_benefits','member_obligatory',
            'employee_salary','employee_benefits','employee_obligatory_deduction',
            'employee_dtr_sched','employee_leave_credit','holiday','overtime',
            'leave','travel_order','ob_time','dtr_record','loan','payroll_sheet',
            'payslip','contribution','payroll','dtr_adjustment','loan_record',
            'leave_credit','employee_information','dtr_monthly_schedule',
            'leave_record','official_business','adjustment_deduction',
            'adjustment_benefit','dtr_post','resigned','dtr_late_summary'
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        // 2️⃣ Create Admin Role
        $adminRole = Role::firstOrCreate(['name' => 'admin']);

        // 3️⃣ Assign all permissions to Admin Role
        $adminRole->syncPermissions(Permission::all());
    }
}
