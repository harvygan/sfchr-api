<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->id();
            // employee.id is signed int(11) in the legacy production schema.
            $table->integer('employee_id')->index();
            $table->string('source_type', 30);
            $table->unsignedBigInteger('employee_retention_schedule_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable();
            $table->unsignedSmallInteger('original_year');
            $table->unsignedTinyInteger('original_month');
            $table->unsignedTinyInteger('original_cutoff');
            $table->decimal('amount_deferred', 12, 2);
            $table->decimal('amount_resolved', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2);
            $table->string('reason_code', 50);
            $table->string('status', 20)->default('open')->index();
            $table->string('created_payroll_run_key', 180);
            $table->string('resolved_payroll_run_key', 180)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'pda_employee_status_idx');
            $table->index('source_type', 'pda_source_type_idx');
            $table->index('employee_retention_schedule_id', 'pda_retention_schedule_idx');
            $table->index('employee_account_charge_id', 'pda_account_charge_idx');
            $table->index('employee_account_charge_schedule_id', 'pda_account_charge_schedule_idx');
            $table->index(['source_type', 'original_year', 'original_month', 'original_cutoff'], 'pda_source_period_idx');
            $table->index('created_payroll_run_key', 'pda_created_run_idx');

            $table->foreign('employee_id', 'pda_employee_fk')
                ->references('id')->on('employee')->restrictOnDelete();
            $table->foreign('employee_retention_schedule_id', 'pda_retention_schedule_fk')
                ->references('id')->on('employee_retention_schedules')->restrictOnDelete();
            $table->foreign('employee_account_charge_id', 'pda_account_charge_fk')
                ->references('id')->on('employee_account_charges')->restrictOnDelete();
            $table->foreign('employee_account_charge_schedule_id', 'pda_account_charge_schedule_fk')
                ->references('id')->on('employee_account_charge_schedules')->restrictOnDelete();
        });

        Schema::create('payroll_deduction_arrear_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('payroll_deduction_arrear_id');
            $table->string('payroll_run_key', 180);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('applied')->index();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['payroll_deduction_arrear_id', 'payroll_run_key'], 'pdar_arrear_run_unique');
            $table->index(['payroll_run_key', 'status'], 'pdar_run_status_idx');
            $table->foreign('payroll_deduction_arrear_id', 'pdar_arrear_fk')
                ->references('id')->on('payroll_deduction_arrears')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_deduction_arrear_resolutions');
        Schema::dropIfExists('payroll_deduction_arrears');
    }
};
