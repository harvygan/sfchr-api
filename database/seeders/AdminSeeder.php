<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\Concerns\ResolvesContextualRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AdminSeeder extends Seeder
{
    use ResolvesContextualRoles;

    public function run()
    {
        if (! Schema::hasColumn('roles', 'is_employee_role') || ! Schema::hasColumn('permissions', 'permission_context')) {
            throw new RuntimeException('Stage 1 authorization context schema is required before seeding roles and permissions.');
        }
        // 1️⃣ Create all permissions from old upriv table
        $permissions = [
            'branch', 'department', 'salary_grade', 'deduction', 'benefits', 'attendance',
            'new_employee', 'user_level', 'username', 'position',
            'schedule_of_deduction', 'schedule_of_benefits', 'member_obligatory',
            'employee_salary', 'employee_benefits', 'employee_obligatory_deduction',
            'employee_dtr_sched', 'employee_leave_credit', 'holiday', 'overtime',
            'leave', 'travel_order', 'ob_time', 'dtr_record', 'loan', 'payroll_sheet',
            'payslip', 'contribution', 'payroll', 'dtr_adjustment', 'loan_record',
            'leave_credit', 'employee_information', 'dtr_monthly_schedule',
            'leave_record', 'official_business', 'adjustment_deduction',
            'adjustment_benefit', 'dtr_post', 'resigned', 'dtr_late_summary',
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(
                ['name' => $perm, 'guard_name' => 'web'],
                ['permission_context' => Permission::CONTEXT_ADMIN]
            );
        }

        // 2️⃣ Create Admin Role
        $adminRole = $this->resolveAuthoritativeRole('admin', false);

        // 3️⃣ Assign all permissions to Admin Role
        $adminRole->syncPermissions(
            Permission::whereIn('permission_context', [Permission::CONTEXT_ADMIN, Permission::CONTEXT_SHARED])
                ->whereNotIn('name', PermissionContextSeeder::LEAVE_CREDIT_POLICY_PERMISSIONS)
                ->get()
        );
    }
}
