<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('academic_enrollment_credit_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('credit_year');
            $table->unsignedBigInteger('branch_id');
            $table->string('bucket', 8);
            $table->decimal('days_per_date', 8, 3);
            $table->string('attendance_basis', 32);
            $table->unsignedSmallInteger('minimum_minutes')->nullable();
            $table->unsignedSmallInteger('full_day_minutes')->default(480);
            $table->json('exception_rules');
            $table->json('replace_regular_buckets');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->unique(['credit_year', 'branch_id'], 'aecr_year_branch_uq');
        });
        Schema::create('academic_enrollment_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('academic_enrollment_credit_rules')->restrictOnDelete();
            $table->date('event_date');
            $table->string('label', 120);
            $table->timestamps();
            $table->unique(['rule_id', 'event_date'], 'aed_rule_date_uq');
        });
        Schema::create('academic_enrollment_awards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('date_id')->constrained('academic_enrollment_dates')->restrictOnDelete();
            $table->date('event_date');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('bucket', 8);
            $table->decimal('days', 8, 3);
            $table->json('attendance_snapshot');
            $table->unsignedBigInteger('posted_by');
            $table->timestamp('posted_at');
            $table->timestamps();
            $table->unique(['employee_id', 'event_date'], 'aea_employee_date_uq');
            $table->index(['employee_id', 'bucket'], 'aea_employee_bucket_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('academic_enrollment_awards') && DB::table('academic_enrollment_awards')->exists()) {
            throw new RuntimeException('Cannot remove Academic enrollment credits after awards have been posted.');
        }
        Schema::dropIfExists('academic_enrollment_awards');
        Schema::dropIfExists('academic_enrollment_dates');
        Schema::dropIfExists('academic_enrollment_credit_rules');
    }
};
