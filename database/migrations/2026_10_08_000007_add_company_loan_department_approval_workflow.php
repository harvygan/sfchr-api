<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'employee company loan approvals view', 'fname' => 'Company Loan Requests', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Page', 'permission_context' => 'employee'],
        ['name' => 'employee company loan approvals approve', 'fname' => 'Approve Company Loan Request', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
        ['name' => 'employee company loan approvals reject', 'fname' => 'Reject Company Loan Request', 'sub_name' => 'Company Loan Requests', 'group' => 'approval', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('company_loan_requests')) {
            Schema::table('company_loan_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('company_loan_requests', 'department_approver_employee_id')) {
                    $table->unsignedInteger('department_approver_employee_id')->nullable()->index();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approver_assignment_id')) {
                    $table->unsignedBigInteger('department_approver_assignment_id')->nullable();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approver_source')) {
                    $table->string('department_approver_source', 50)->nullable();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approval_status')) {
                    $table->string('department_approval_status', 20)->nullable()->index();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approved_by_employee_id')) {
                    $table->unsignedInteger('department_approved_by_employee_id')->nullable();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approved_at')) {
                    $table->dateTime('department_approved_at')->nullable();
                }
                if (! Schema::hasColumn('company_loan_requests', 'department_approval_remarks')) {
                    $table->text('department_approval_remarks')->nullable();
                }
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $permission['name'], 'guard_name' => 'web'],
                    $permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]
                );
            }
            $this->grantToExistingDepartmentApproverRoles();
            Cache::forget('spatie.permission.cache');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('company_loan_requests')) {
            Schema::table('company_loan_requests', function (Blueprint $table): void {
                if (Schema::hasColumn('company_loan_requests', 'department_approver_employee_id')) {
                    $table->dropIndex(['department_approver_employee_id']);
                }
                if (Schema::hasColumn('company_loan_requests', 'department_approval_status')) {
                    $table->dropIndex(['department_approval_status']);
                }
                $columns = [
                    'department_approver_employee_id',
                    'department_approver_assignment_id',
                    'department_approver_source',
                    'department_approval_status',
                    'department_approved_by_employee_id',
                    'department_approved_at',
                    'department_approval_remarks',
                ];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('company_loan_requests', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        // Keep the approval permissions and role grants as shared authorization data.
        Cache::forget('spatie.permission.cache');
    }

    private function grantToExistingDepartmentApproverRoles(): void
    {
        if (! Schema::hasTable('roles')
            || ! Schema::hasTable('role_has_permissions')
            || ! Schema::hasColumn('roles', 'is_employee_role')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', [
                'operations manager cash advance approvals view',
                'operations manager cash advance approvals approve',
                ...array_column(self::PERMISSIONS, 'name'),
            ])
            ->pluck('id', 'name');
        $required = [
            'operations manager cash advance approvals view',
            'operations manager cash advance approvals approve',
            ...array_column(self::PERMISSIONS, 'name'),
        ];

        if ($permissionIds->count() !== count($required)) {
            return;
        }

        $roleIds = DB::table('roles as r')
            ->where('r.guard_name', 'web')
            ->where('r.is_employee_role', true)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('role_has_permissions as rp')
                ->whereColumn('rp.role_id', 'r.id')
                ->where('rp.permission_id', $permissionIds['operations manager cash advance approvals view']))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('role_has_permissions as rp')
                ->whereColumn('rp.role_id', 'r.id')
                ->where('rp.permission_id', $permissionIds['operations manager cash advance approvals approve']))
            ->pluck('r.id');

        foreach ($roleIds as $roleId) {
            foreach (array_column(self::PERMISSIONS, 'name') as $name) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionIds[$name],
                    'role_id' => $roleId,
                ]);
            }
        }
    }
};
