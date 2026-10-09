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
        ['name' => 'view employee company loans', 'fname' => 'Company Loans', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Page', 'permission_context' => 'employee'],
        ['name' => 'employee company loan filing', 'fname' => 'File Company Loan', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
        ['name' => 'transaction company loans', 'fname' => 'Company Loans', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Page', 'permission_context' => 'admin'],
        ['name' => 'transaction company loan approve', 'fname' => 'Approve Company Loan', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        ['name' => 'transaction company loan reject', 'fname' => 'Reject Company Loan', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('company_loan_requests')) {
            Schema::create('company_loan_requests', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->decimal('requested_amount', 12, 2);
                $table->unsignedSmallInteger('requested_term_months');
                $table->text('purpose');
                $table->boolean('authorized_for_deduction')->default(false);
                $table->dateTime('authorized_at')->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->decimal('approved_amount', 12, 2)->nullable();
                $table->unsignedSmallInteger('approved_term_months')->nullable();
                $table->unsignedInteger('deduction_id')->nullable()->index();
                $table->decimal('monthly_amortization', 12, 2)->nullable();
                $table->string('coverage_type', 20)->nullable();
                $table->json('selected_periods')->nullable();
                $table->string('start_month', 7)->nullable();
                $table->unsignedBigInteger('emloan_id')->nullable()->unique();
                $table->unsignedInteger('approved_by_user_id')->nullable()->index();
                $table->dateTime('approved_at')->nullable();
                $table->unsignedInteger('rejected_by_user_id')->nullable()->index();
                $table->dateTime('rejected_at')->nullable();
                $table->text('rejected_reason')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'status'], 'company_loan_employee_status_idx');
                $table->index(['status', 'created_at'], 'company_loan_status_created_idx');
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $permission['name'], 'guard_name' => 'web'],
                    $permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]
                );
            }
            $this->assignDefaultRolePermissions();
            Cache::forget('spatie.permission.cache');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_loan_requests');

        if (Schema::hasTable('permissions')) {
            if (Schema::hasTable('role_has_permissions')) {
                $permissionIds = DB::table('permissions')
                    ->where('guard_name', 'web')
                    ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
                    ->pluck('id');
                DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            }
            if (Schema::hasTable('model_has_permissions')) {
                $permissionIds = DB::table('permissions')
                    ->where('guard_name', 'web')
                    ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
                    ->pluck('id');
                DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            }
            DB::table('permissions')
                ->where('guard_name', 'web')
                ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
                ->delete();
            Cache::forget('spatie.permission.cache');
        }
    }

    private function assignDefaultRolePermissions(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $employeeRoleNames = [(string) config('authorization.default_employee_role', 'employee')];
        $employeeRoleQuery = DB::table('roles')->whereIn('name', $employeeRoleNames);
        if (Schema::hasColumn('roles', 'is_employee_role')) {
            $employeeRoleQuery->where('is_employee_role', true);
        }
        $employeeRoleIds = $employeeRoleQuery->pluck('id');
        $employeePermissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', ['view employee company loans', 'employee company loan filing'])
            ->pluck('id');

        foreach ($employeeRoleIds as $roleId) {
            foreach ($employeePermissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        $backOfficeRoleQuery = DB::table('roles')
            ->whereIn('name', ['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll']);
        if (Schema::hasColumn('roles', 'is_employee_role')) {
            $backOfficeRoleQuery->where('is_employee_role', false);
        }
        $backOfficeRoleIds = $backOfficeRoleQuery->pluck('id');
        $backOfficePermissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', ['transaction company loans', 'transaction company loan approve', 'transaction company loan reject'])
            ->pluck('id');

        foreach ($backOfficeRoleIds as $roleId) {
            foreach ($backOfficePermissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }
};
