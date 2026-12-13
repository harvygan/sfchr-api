<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leave_attendance_reconciliations')) {
            return;
        }

        Schema::create('leave_attendance_reconciliations', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('leavefile_id');
            $table->unsignedInteger('employee_id');
            $table->date('attendance_date');
            $table->string('segment', 16);
            $table->string('reconciliation_type', 32);
            $table->string('status', 24)->default('pending');
            $table->char('refund_key', 64);
            $table->char('evidence_key', 64);
            $table->decimal('voided_units', 10, 3)->default(0);
            $table->decimal('refunded_vl', 10, 3)->default(0);
            $table->decimal('refunded_sl', 10, 3)->default(0);
            $table->decimal('refunded_sil', 10, 3)->default(0);
            $table->unsignedBigInteger('reconciliation_run_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->boolean('projection_applied')->default(false);
            $table->json('metadata')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->unique('refund_key', 'lar_refund_key_uq');
            $table->unique('evidence_key', 'lar_evidence_key_uq');
            $table->unique(
                ['leavefile_id', 'attendance_date', 'segment', 'reconciliation_type'],
                'lar_leave_date_segment_type_uq',
            );
            $table->index(['employee_id', 'attendance_date', 'segment'], 'lar_employee_date_segment_idx');
            $table->index(['leavefile_id', 'status', 'projection_applied'], 'lar_leave_status_projection_idx');
            $table->index(['reconciliation_run_id', 'status'], 'lar_run_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_attendance_reconciliations');
    }
};
