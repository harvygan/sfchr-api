<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_attendance_requests')) {
            return;
        }

        Schema::create('mobile_attendance_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('idempotency_key', 128);
            $table->unsignedBigInteger('dtr_record_id')->nullable();
            $table->date('attendance_date');
            $table->string('field', 16);
            $table->char('payload_hash', 64);
            $table->unsignedSmallInteger('response_status')->default(200);
            $table->longText('response_json')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'idempotency_key'], 'mobile_attendance_employee_key_unique');
            $table->index(['employee_id', 'attendance_date']);
            $table->index(['dtr_record_id', 'field']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mobile_attendance_requests') && DB::table('mobile_attendance_requests')->exists()) {
            throw new RuntimeException('Cannot roll back mobile attendance idempotency history while records exist.');
        }
        Schema::dropIfExists('mobile_attendance_requests');
    }
};
