<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOURCE_CHECK = 'pda_exactly_one_source_chk';

    public function up(): void
    {
        Schema::create('employee_charge_authorization_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_no', 50)->unique('ecar_reference_unique');
            $table->unsignedInteger('employee_id')->index('ecar_employee_idx');
            $table->string('category', 60);
            $table->text('description');
            $table->text('filing_remarks')->nullable();
            $table->date('incident_date')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->string('deduction_method', 30);
            $table->decimal('installment_amount', 12, 2)->nullable();
            $table->string('frequency', 40);
            $table->unsignedSmallInteger('start_year');
            $table->unsignedTinyInteger('start_month');
            $table->unsignedTinyInteger('start_cutoff');
            $table->string('status', 40)->index('ecar_status_idx');
            $table->string('workflow_stage', 40)->index('ecar_stage_idx');
            $table->unsignedInteger('filed_by_user_id')->nullable()->index('ecar_filer_idx');
            $table->dateTime('filed_at');
            $table->string('employee_decision', 20)->nullable();
            $table->dateTime('employee_decided_at')->nullable();
            $table->unsignedInteger('employee_decision_user_id')->nullable()->index('ecar_decision_user_idx');
            $table->text('employee_remarks')->nullable();
            $table->string('employee_decision_ip', 45)->nullable();
            $table->text('employee_decision_user_agent')->nullable();
            $table->string('authorization_statement_version', 40)->nullable();
            $table->text('authorization_statement')->nullable();
            $table->json('frozen_terms')->nullable();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable()->unique('ecar_charge_unique');
            $table->unsignedInteger('cancelled_by_user_id')->nullable()->index('ecar_cancel_user_idx');
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'ecar_employee_status_idx');
            $table->index(['filed_at', 'status'], 'ecar_filed_status_idx');
            $table->foreign('employee_account_charge_id', 'ecar_charge_fk')
                ->references('id')->on('employee_account_charges')->restrictOnDelete();
        });

        Schema::create('employee_charge_authorization_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id')->index('ecah_request_idx');
            $table->unsignedInteger('employee_id')->index('ecah_employee_idx');
            $table->string('event', 60)->index('ecah_event_idx');
            $table->string('old_status', 40)->nullable();
            $table->string('new_status', 40)->nullable();
            $table->string('old_stage', 40)->nullable();
            $table->string('new_stage', 40)->nullable();
            $table->text('remarks')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('actor_user_id')->nullable()->index('ecah_actor_idx');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index('ecah_created_idx');
            $table->foreign('request_id', 'ecah_request_fk')
                ->references('id')->on('employee_charge_authorization_requests')->restrictOnDelete();
        });

        if (Schema::hasTable('payroll_deduction_arrears')) {
            DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT '.self::SOURCE_CHECK);
            DB::statement("ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT ".self::SOURCE_CHECK." CHECK ("
                ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'general_charge' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND employee_account_charge_schedule_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL))");
        }

        $this->ensurePermission('transaction general charge atd file', 'Authorization to Deduct Filing', 'Authorization to Deduct Filing', 'transaction', 'Page');
        $this->ensurePermission('transaction general charge atd cancel', 'Cancel Pending Authorization to Deduct', 'Authorization to Deduct Filing', 'transaction', 'Permission');
        $this->ensurePermission('report general charge atd view', 'Authorization to Deduct Report', 'Authorization to Deduct Report', 'reports', 'Page');
        $this->ensurePermission('report general charge atd print', 'Print General Charge Authorization to Deduct', 'Authorization to Deduct Report', 'reports', 'Permission');

        if (Schema::hasTable('deduction')
            && ! DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->exists()) {
            DB::table('deduction')->insert([
                'code' => 'GENERAL_EMPLOYEE_CHARGE',
                'name' => 'General Employee Charge',
                'obliga' => '0',
                'deductype' => '0',
                'contritype' => '2',
                'groupto' => '0',
                'taxable' => '0',
                'ssscon' => 0,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_charge_authorization_requests')
            && DB::table('employee_charge_authorization_requests')->exists()) {
            throw new \RuntimeException('Cannot roll back General Charge authorization while request records exist.');
        }
        if (Schema::hasTable('payroll_deduction_arrears')
            && DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->exists()) {
            throw new \RuntimeException('Cannot roll back General Charge authorization while General Charge arrears exist.');
        }

        if (Schema::hasTable('payroll_deduction_arrears')) {
            DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT '.self::SOURCE_CHECK);
            DB::statement("ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT ".self::SOURCE_CHECK." CHECK ("
                ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
                ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL))");
        }

        Schema::dropIfExists('employee_charge_authorization_histories');
        Schema::dropIfExists('employee_charge_authorization_requests');

        // Permission and deduction rows are shared configuration data. Keep them
        // on rollback so pre-existing or subsequently assigned configuration is
        // never removed by a schema rollback.
    }

    private function ensurePermission(string $name, string $label, string $subName, string $group, string $subGroup): void
    {
        if (! Schema::hasTable('permissions')) return;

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
            $row['permission_context'] = 'admin';
        }

        DB::table('permissions')->insertOrIgnore($row);
    }
};
