<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_issued_items')) {
            return;
        }

        Schema::create('employee_issued_items', function (Blueprint $table) {
            $table->id();
            $table->integer('employee_id');
            $table->unsignedBigInteger('company_item_id');
            $table->unsignedInteger('quantity')->default(1);
            $table->date('date_issued');
            $table->integer('issued_by');
            $table->string('item_condition', 30)->nullable();
            $table->text('remarks')->nullable();
            $table->string('status', 30)->default('issued');
            $table->date('date_returned')->nullable();
            $table->integer('returned_by')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employee')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('company_item_id')->references('id')->on('company_items')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('issued_by')->references('id')->on('muser')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('returned_by')->references('id')->on('muser')->cascadeOnUpdate()->nullOnDelete();
            $table->index(['status', 'date_issued']);
            $table->index(['employee_id', 'status']);
            $table->index(['company_item_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_issued_items');
    }
};
