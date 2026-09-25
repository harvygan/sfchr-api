<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('event_assignments')) return;

        Schema::create('event_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('employee_code', 100)->nullable();
            $table->string('employee_name')->nullable();
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->decimal('time_in_latitude', 10, 7)->nullable();
            $table->decimal('time_in_longitude', 10, 7)->nullable();
            $table->decimal('time_out_latitude', 10, 7)->nullable();
            $table->decimal('time_out_longitude', 10, 7)->nullable();
            $table->unsignedInteger('distance_at_time_in')->nullable();
            $table->unsignedInteger('distance_at_time_out')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    public function down(): void { Schema::dropIfExists('event_assignments'); }
};
