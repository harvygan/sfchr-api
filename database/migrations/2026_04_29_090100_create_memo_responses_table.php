<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memo_responses')) {
            return;
        }

        Schema::create('memo_responses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('memo_id')->unique();
            $table->integer('employee_id')->index();
            $table->longText('response_text');
            $table->enum('status', ['pending', 'responded'])->default('responded');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employee')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memo_responses');
    }
};
