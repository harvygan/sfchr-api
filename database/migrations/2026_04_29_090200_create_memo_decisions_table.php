<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memo_decisions')) {
            return;
        }

        Schema::create('memo_decisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('memo_id')->unique();
            $table->integer('employee_id')->index();
            $table->unsignedBigInteger('memo_response_id')->nullable()->index();
            $table->integer('decided_by')->nullable()->index();
            $table->enum('decision_type', ['approved', 'under_review', 'suspended', 'rejected']);
            $table->text('remarks')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employee')->cascadeOnDelete();
            $table->foreign('memo_response_id')->references('id')->on('memo_responses')->nullOnDelete();
            $table->foreign('decided_by')->references('id')->on('muser')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memo_decisions');
    }
};
