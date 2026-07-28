<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memo_decision_messages')) {
            return;
        }

        Schema::create('memo_decision_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('memo_decision_id')->nullable()->index();
            $table->unsignedBigInteger('memo_id')->index();
            $table->integer('employee_id')->index();
            $table->integer('decided_by')->nullable()->index();
            $table->string('decision_type', 30)->index();
            $table->text('remarks')->nullable();
            $table->date('suspension_start_date')->nullable();
            $table->date('suspension_end_date')->nullable();
            $table->timestamp('decided_at')->nullable()->index();
            $table->timestamps();

            $table->foreign('memo_decision_id')->references('id')->on('memo_decisions')->nullOnDelete();
            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employee')->cascadeOnDelete();
        });

        DB::statement('
            INSERT INTO memo_decision_messages (
                memo_decision_id,
                memo_id,
                employee_id,
                decided_by,
                decision_type,
                remarks,
                suspension_start_date,
                suspension_end_date,
                decided_at,
                created_at,
                updated_at
            )
            SELECT
                id,
                memo_id,
                employee_id,
                decided_by,
                decision_type,
                remarks,
                suspension_start_date,
                suspension_end_date,
                decided_at,
                COALESCE(created_at, NOW()),
                COALESCE(updated_at, NOW())
            FROM memo_decisions
            WHERE remarks IS NOT NULL
               OR decision_type IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('memo_decision_messages');
    }
};
