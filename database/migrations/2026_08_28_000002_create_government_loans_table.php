<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('government_loans', function (Blueprint $table) {
            $table->id();
            $table->integer('employee_id')->index();
            $table->foreignId('government_loan_agency_id')->constrained('government_loan_agencies');
            $table->foreignId('government_loan_type_id')->constrained('government_loan_types');
            $table->string('application_reference', 100)->nullable();
            $table->date('application_date');
            $table->decimal('requested_principal', 14, 2);
            $table->text('employee_remarks')->nullable();
            $table->timestamp('filed_at');
            $table->string('status', 40)->default('pending_department_approval')->index();
            $table->string('agency_status', 20)->default('pending')->index();
            $table->timestamp('department_approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->integer('department_approver_employee_id')->nullable()->index();
            $table->string('department_approver_source', 40)->nullable();
            $table->string('employee_name_snapshot')->nullable();
            $table->string('department_snapshot')->nullable();
            $table->unsignedInteger('employer_certified_by_user_id')->nullable()->index();
            $table->timestamp('employer_certified_at')->nullable();
            $table->string('certification_reference', 100)->nullable();
            $table->text('certification_remarks')->nullable();
            $table->timestamp('agency_approved_at')->nullable();
            $table->string('official_loan_reference', 100)->nullable();
            $table->decimal('approved_principal', 14, 2)->nullable();
            $table->decimal('interest_rate_percent', 9, 4)->nullable();
            $table->decimal('interest_amount', 14, 2)->nullable();
            $table->decimal('fees', 14, 2)->default(0);
            $table->decimal('penalties', 14, 2)->default(0);
            $table->decimal('prior_balance', 14, 2)->default(0);
            $table->decimal('official_total_payable', 14, 2)->nullable();
            $table->decimal('official_monthly_amortization', 14, 2)->nullable();
            $table->string('frequency', 40)->nullable();
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedTinyInteger('start_month')->nullable();
            $table->unsignedTinyInteger('start_cutoff')->nullable();
            $table->unsignedSmallInteger('planned_end_year')->nullable();
            $table->unsignedTinyInteger('planned_end_month')->nullable();
            $table->unsignedTinyInteger('planned_end_cutoff')->nullable();
            $table->unsignedInteger('original_month_count')->nullable();
            $table->unsignedInteger('original_cutoff_count')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status'], 'gl_employee_status_idx');
            $table->index(['department_approver_employee_id', 'status'], 'gl_approver_status_idx');
            $table->unique(['government_loan_agency_id', 'official_loan_reference'], 'gl_agency_official_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('government_loans');
    }
};
