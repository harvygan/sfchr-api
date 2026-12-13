<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leave_paid_placement_revisions')) {
            return;
        }

        Schema::create('leave_paid_placement_revisions', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('leavefile_id');
            $table->unsignedInteger('revision');
            $table->date('work_date');
            $table->string('requested_paid_half', 16);
            $table->string('final_paid_half', 16)->nullable();
            $table->decimal('requested_paid_days', 6, 3);
            $table->decimal('requested_unpaid_days', 6, 3);
            $table->decimal('final_paid_days', 6, 3)->nullable();
            $table->decimal('final_unpaid_days', 6, 3)->nullable();
            $table->unsignedInteger('requested_funding_version');
            $table->unsignedInteger('final_funding_version')->nullable();
            $table->string('schedule_source', 16);
            $table->string('first_segment_key', 8);
            $table->time('first_segment_start');
            $table->time('first_segment_end');
            $table->string('second_segment_key', 8);
            $table->time('second_segment_start');
            $table->time('second_segment_end');
            $table->char('schedule_fingerprint', 64);
            $table->string('status', 16)->default('requested');
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedInteger('requested_by_employee_id')->nullable();
            $table->unsignedBigInteger('approved_by_user_id')->nullable();
            $table->unsignedInteger('approved_by_employee_id')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['leavefile_id', 'revision'], 'lpp_leave_revision_uq');
            $table->index(['leavefile_id', 'status', 'work_date'], 'lpp_leave_status_date_idx');
            $table->index(['work_date', 'status'], 'lpp_date_status_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_paid_placement_revisions')) {
            if (\Illuminate\Support\Facades\DB::table('leave_paid_placement_revisions')->exists()) {
                throw new RuntimeException('Cannot roll back paid Leave placement history while revisions exist.');
            }
            Schema::dropIfExists('leave_paid_placement_revisions');
        }
    }
};
