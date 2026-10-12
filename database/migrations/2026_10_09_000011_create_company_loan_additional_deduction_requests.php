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
        ['name' => 'employee company loan additional deduction request', 'fname' => 'Request Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'filling', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
        ['name' => 'transaction company loan additional deduction approve', 'fname' => 'Approve Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        ['name' => 'transaction company loan additional deduction reject', 'fname' => 'Reject Additional Company Loan Deduction', 'sub_name' => 'Company Loans', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('emloansched') && ! Schema::hasColumn('emloansched', 'base_amortization')) {
            Schema::table('emloansched', fn (Blueprint $table) => $table->decimal('base_amortization', 12, 2)->nullable()->after('amortization'));
        }
        if (Schema::hasTable('emloansched') && Schema::hasColumn('emloansched', 'base_amortization')) {
            DB::table('emloansched')->whereNull('base_amortization')->update(['base_amortization' => DB::raw('amortization')]);
        }

        if (! Schema::hasTable('company_loan_additional_deduction_requests')) {
            Schema::create('company_loan_additional_deduction_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_loan_request_id');
                $table->unsignedBigInteger('emloan_id')->index();
                $table->unsignedInteger('employee_id')->index();
                $table->decimal('requested_amount', 12, 2);
                $table->string('requested_effective_period', 12);
                $table->boolean('authorization_confirmed')->default(false);
                $table->text('employee_reason');
                $table->string('status', 20)->default('pending')->index();
                $table->decimal('approved_amount', 12, 2)->nullable();
                $table->string('approved_effective_period', 12)->nullable();
                $table->text('rejection_reason')->nullable();
                $table->text('reviewer_remarks')->nullable();
                $table->unsignedInteger('reviewed_by_user_id')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['company_loan_request_id', 'status'], 'cl_additional_loan_status_idx');
                $table->foreign('company_loan_request_id', 'cl_additional_company_loan_fk')->references('id')->on('company_loan_requests')->cascadeOnDelete();
            });
        } elseif (Schema::hasTable('company_loan_requests') && ! DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', 'company_loan_additional_deduction_requests')
            ->where('COLUMN_NAME', 'company_loan_request_id')->whereNotNull('REFERENCED_TABLE_NAME')->exists()) {
            Schema::table('company_loan_additional_deduction_requests', function (Blueprint $table): void {
                $table->foreign('company_loan_request_id', 'cl_additional_company_loan_fk')->references('id')->on('company_loan_requests')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $permission) {
                DB::table('permissions')->updateOrInsert(['name' => $permission['name'], 'guard_name' => 'web'], $permission + ['guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->assign(['employee'], ['employee company loan additional deduction request'], true);
            $this->assign(['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll'], ['transaction company loan additional deduction approve', 'transaction company loan additional deduction reject'], false);
            Cache::forget('spatie.permission.cache');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_loan_additional_deduction_requests');
        if (Schema::hasTable('emloansched') && Schema::hasColumn('emloansched', 'base_amortization')) {
            Schema::table('emloansched', fn (Blueprint $table) => $table->dropColumn('base_amortization'));
        }
        if (! Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_column(self::PERMISSIONS, 'name'))->pluck('id');
        foreach (['role_has_permissions', 'model_has_permissions'] as $table) if (Schema::hasTable($table)) DB::table($table)->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function assign(array $roles, array $permissions, bool $employeeRoles): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_has_permissions')) return;
        $roleQuery = DB::table('roles')->whereIn('name', $roles);
        if (Schema::hasColumn('roles', 'is_employee_role')) $roleQuery->where('is_employee_role', $employeeRoles);
        $roleIds = $roleQuery->pluck('id');
        $permissionIds = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $permissions)->pluck('id');
        foreach ($roleIds as $roleId) foreach ($permissionIds as $permissionId) DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
    }
};
