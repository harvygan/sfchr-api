<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_retention_requests', function (Blueprint $table): void {
            $table->string('deduction_method', 30)->default('fixed_amount')->after('deduction_type');
            $table->decimal('deduction_percentage', 7, 4)->nullable()->after('deduction_amount');
            $table->unsignedSmallInteger('end_year')->nullable()->after('start_pay_period');
            $table->unsignedTinyInteger('end_month')->nullable()->after('end_year');
            $table->unsignedTinyInteger('end_pay_period')->nullable()->after('end_month');
            $table->unsignedInteger('scheduled_installment_count')->default(0)->after('end_pay_period');
            $table->index(['end_year', 'end_month', 'end_pay_period'], 'err_end_period_idx');
        });

        Schema::table('employee_retention_settings', function (Blueprint $table): void {
            $table->string('deduction_method', 30)->default('fixed_amount')->after('deduction_type');
            $table->decimal('deduction_percentage', 7, 4)->nullable()->after('deduction_amount');
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedTinyInteger('start_month')->nullable();
            $table->unsignedTinyInteger('start_pay_period')->nullable();
            $table->unsignedSmallInteger('end_year')->nullable();
            $table->unsignedTinyInteger('end_month')->nullable();
            $table->unsignedTinyInteger('end_pay_period')->nullable();
            $table->index(['start_year', 'start_month', 'start_pay_period'], 'ers_start_period_idx');
            $table->index(['end_year', 'end_month', 'end_pay_period'], 'ers_end_period_idx');
        });

        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_setting_id');
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->unsignedInteger('installment_sequence');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('deduction_method', 30);
            $table->decimal('scheduled_amount', 12, 2)->nullable();
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('pending');
            $table->string('payroll_run_key', 180)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_retention_setting_id', 'payroll_year', 'payroll_month', 'payroll_period'], 'ersched_setting_period_unique');
            $table->index(['payroll_year', 'payroll_month', 'payroll_period', 'status'], 'ersched_payroll_due_idx');
            $table->index(['employee_retention_request_id', 'installment_sequence'], 'ersched_request_sequence_idx');
        });

        Schema::table('employee_retention_transactions', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_retention_schedule_id')->nullable()->after('retention_setting_id');
            $table->index('employee_retention_schedule_id', 'ert_schedule_idx');
            $table->index(['employee_retention_schedule_id', 'payroll_run_key', 'transaction_type'], 'ert_schedule_run_type_idx');
        });

        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            $table->unsignedSmallInteger('snapshot_start_year')->nullable();
            $table->unsignedTinyInteger('snapshot_start_month')->nullable();
            $table->unsignedTinyInteger('snapshot_start_pay_period')->nullable();
            $table->unsignedSmallInteger('snapshot_end_year')->nullable();
            $table->unsignedTinyInteger('snapshot_end_month')->nullable();
            $table->unsignedTinyInteger('snapshot_end_pay_period')->nullable();
        });

        Schema::table('employee_account_charge_schedules', function (Blueprint $table): void {
            $table->unique(['employee_account_charge_id', 'payroll_year', 'payroll_month', 'payroll_period'], 'eac_schedule_canonical_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('employee_account_charge_schedules', function (Blueprint $table): void {
            $table->dropUnique('eac_schedule_canonical_period_unique');
        });
        Schema::table('employee_retention_transactions', function (Blueprint $table): void {
            $table->dropIndex('ert_schedule_run_type_idx');
            $table->dropIndex('ert_schedule_idx');
            $table->dropColumn('employee_retention_schedule_id');
        });
        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'snapshot_start_year', 'snapshot_start_month', 'snapshot_start_pay_period',
                'snapshot_end_year', 'snapshot_end_month', 'snapshot_end_pay_period',
            ]);
        });
        Schema::dropIfExists('employee_retention_schedules');
        Schema::table('employee_retention_settings', function (Blueprint $table): void {
            $table->dropIndex('ers_start_period_idx');
            $table->dropIndex('ers_end_period_idx');
            $table->dropColumn(['deduction_method', 'deduction_percentage', 'start_year', 'start_month', 'start_pay_period', 'end_year', 'end_month', 'end_pay_period']);
        });
        Schema::table('employee_retention_requests', function (Blueprint $table): void {
            $table->dropIndex('err_end_period_idx');
            $table->dropColumn(['deduction_method', 'deduction_percentage', 'end_year', 'end_month', 'end_pay_period', 'scheduled_installment_count']);
        });
    }
};
