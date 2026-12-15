<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_device_biometrics', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('employee_id');
            $table->string('device_id', 191);
            $table->unsignedBigInteger('mobile_token_id')->nullable();
            $table->longText('public_key');
            $table->char('public_key_sha256', 64);
            $table->string('algorithm', 32)->default('EC_P256_SHA256');
            $table->timestamp('activated_at');
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'device_id'], 'mobile_device_biometrics_employee_device_uq');
            $table->index('mobile_token_id', 'mobile_device_biometrics_token_idx');
        });

        Schema::create('mobile_device_biometric_challenges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('mobile_token_id');
            $table->string('device_id', 191);
            $table->string('purpose', 16);
            $table->string('action', 8)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->decimal('latitude', 12, 8)->nullable();
            $table->decimal('longitude', 12, 8)->nullable();
            $table->decimal('accuracy', 12, 3)->nullable();
            $table->longText('challenge');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['employee_id', 'device_id', 'purpose'], 'mobile_device_bio_challenge_scope_idx');
            $table->index('expires_at', 'mobile_device_bio_challenge_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_device_biometric_challenges');
        Schema::dropIfExists('mobile_device_biometrics');
    }
};
