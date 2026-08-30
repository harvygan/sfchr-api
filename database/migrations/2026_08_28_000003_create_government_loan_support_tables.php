<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('government_loan_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('government_loan_id')->constrained('government_loans')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedTinyInteger('cutoff');
            $table->decimal('scheduled_amount', 14, 2);
            $table->unsignedInteger('monthly_sequence');
            $table->unsignedInteger('cutoff_sequence');
            $table->string('status', 20)->default('scheduled');
            $table->timestamps();
            $table->unique(['government_loan_id', 'year', 'month', 'cutoff'], 'gls_loan_period_unique');
        });

        Schema::create('government_loan_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('government_loan_id')->constrained('government_loans')->restrictOnDelete();
            $table->foreignId('government_loan_schedule_id')->nullable()->constrained('government_loan_schedules')->nullOnDelete();
            $table->integer('employee_id')->index();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedTinyInteger('cutoff');
            $table->decimal('amount', 14, 2);
            $table->string('transaction_type', 30);
            $table->string('payroll_run_key', 180)->nullable();
            $table->string('coverage_type', 30)->nullable();
            $table->date('coverage_from')->nullable();
            $table->date('coverage_to')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('government_loan_transactions')->nullOnDelete();
            $table->decimal('balance_after', 14, 2)->nullable();
            $table->text('remarks')->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();
        });

        Schema::create('government_loan_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('government_loan_id')->constrained('government_loans')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum_sha256', 64);
            $table->unsignedInteger('uploaded_by_user_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('government_loan_attachments');
        Schema::dropIfExists('government_loan_transactions');
        Schema::dropIfExists('government_loan_schedules');
    }
};
