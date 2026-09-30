<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_charge_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique('ecc_code_unique');
            $table->string('label', 160);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order'], 'ecc_active_order_idx');
        });

        $now = now();
        DB::table('employee_charge_categories')->insertOrIgnore([
            ['code' => 'property_damage', 'label' => 'Property Damage', 'is_active' => 1, 'sort_order' => 10, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'lost_unreturned_company_property', 'label' => 'Lost / Unreturned Company Property', 'is_active' => 1, 'sort_order' => 20, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'employee_accountability', 'label' => 'Employee Accountability', 'is_active' => 1, 'sort_order' => 30, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'other', 'label' => 'Other', 'is_active' => 1, 'sort_order' => 40, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('employee_charge_authorization_requests', function (Blueprint $table): void {
            $table->unsignedSmallInteger('number_of_installments')->nullable()->after('installment_amount');
            $table->string('payroll_coverage_type', 20)->nullable()->after('frequency');
            $table->unsignedTinyInteger('start_week')->nullable()->after('start_month');
            $table->unsignedInteger('department_approver_employee_id')->nullable()->after('workflow_stage')->index('ecar_department_approver_idx');
            $table->unsignedBigInteger('department_approver_assignment_id')->nullable()->after('department_approver_employee_id');
            $table->string('department_approver_source', 60)->nullable()->after('department_approver_assignment_id');
            $table->json('department_approver_snapshot')->nullable()->after('department_approver_source');
            $table->string('department_approval_status', 30)->nullable()->after('department_approver_snapshot')->index('ecar_department_status_idx');
            $table->unsignedInteger('department_approved_by_employee_id')->nullable()->after('department_approval_status');
            $table->unsignedInteger('department_action_user_id')->nullable()->after('department_approved_by_employee_id');
            $table->dateTime('department_decided_at')->nullable()->after('department_action_user_id');
            $table->text('department_approval_remarks')->nullable()->after('department_decided_at');
            $table->string('department_action_ip', 45)->nullable()->after('department_approval_remarks');
            $table->text('department_action_user_agent')->nullable()->after('department_action_ip');
        });

        // Weekly requests have a separate start_week field and must not encode
        // that week as a regular cutoff. Existing V1 values remain unchanged.
        DB::statement('ALTER TABLE employee_charge_authorization_requests MODIFY start_cutoff TINYINT UNSIGNED NULL');

        $this->ensurePermission(
            'transaction general charge setup manage',
            'Account Charge Setup',
            'Account Charge',
            'transaction',
            'Permission'
        );
        $this->ensurePermission('employee general charge approvals approve', 'Approve Account Charge', 'Account Charge Approvals', 'approval', 'Permission', 'employee');
        $this->ensurePermission('employee general charge approvals view', 'View Account Charge Approvals', 'Account Charge Approvals', 'approval', 'Page', 'employee');
        $this->ensurePermission('employee general charge approvals reject', 'Disapprove Account Charge', 'Account Charge Approvals', 'approval', 'Permission', 'employee');
        $this->renamePermissionMetadata('transaction general charge atd file', 'Account Charge Management', 'Account Charge');
        $this->renamePermissionMetadata('transaction general charge atd cancel', 'Cancel Pending Account Charge', 'Account Charge');
        $this->renamePermissionMetadata('report general charge atd view', 'Unused Legacy Account Charge Report Permission', 'Account Charges');
        $this->renamePermissionMetadata('report general charge atd print', 'Unused Legacy Account Charge Print Permission', 'Account Charges');
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_charge_authorization_requests')
            && DB::table('employee_charge_authorization_requests')->exists()) {
            throw new RuntimeException('Cannot roll back Account Charge V2 while General Charge request records exist.');
        }

        Schema::dropIfExists('employee_charge_categories');

        Schema::table('employee_charge_authorization_requests', function (Blueprint $table): void {
            $table->dropIndex('ecar_department_approver_idx');
            $table->dropIndex('ecar_department_status_idx');
            $table->dropColumn([
                'number_of_installments', 'payroll_coverage_type', 'start_week',
                'department_approver_employee_id', 'department_approver_assignment_id',
                'department_approver_source', 'department_approver_snapshot',
                'department_approval_status', 'department_approved_by_employee_id',
                'department_action_user_id', 'department_decided_at', 'department_approval_remarks',
                'department_action_ip', 'department_action_user_agent',
            ]);
        });

        DB::statement('ALTER TABLE employee_charge_authorization_requests MODIFY start_cutoff TINYINT UNSIGNED NOT NULL');
        // Permission rows are shared configuration and intentionally retained.
    }

    private function ensurePermission(string $name, string $label, string $subName, string $group, string $subGroup, string $context = 'admin'): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $row = [
            'name' => $name,
            'guard_name' => 'web',
            'fname' => $label,
            'sub_name' => $subName,
            'group' => $group,
            'sub_group' => $subGroup,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('permissions', 'permission_context')) {
            $row['permission_context'] = $context;
        }

        DB::table('permissions')->insertOrIgnore($row);
    }

    private function renamePermissionMetadata(string $name, string $label, string $subName): void
    {
        if (! Schema::hasTable('permissions')) return;
        DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->update([
            'fname' => $label, 'sub_name' => $subName, 'updated_at' => now(),
        ]);
    }
};
