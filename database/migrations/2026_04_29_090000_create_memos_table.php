<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memos')) {
            return;
        }

        Schema::create('memos', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_key')->nullable()->index();
            $table->integer('employee_id')->index();
            $table->integer('assigned_by')->nullable()->index();
            $table->string('title', 180);
            $table->text('description');
            $table->enum('severity', ['info', 'warning', 'violation'])->default('info');
            $table->string('attachment_path')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employee')->cascadeOnDelete();
            $table->foreign('assigned_by')->references('id')->on('muser')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memos');
    }
};
