<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_api_tokens')) {
            return;
        }

        Schema::create('mobile_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('device_id', 191)->nullable();
            // DATETIME avoids MariaDB's legacy "first TIMESTAMP" automatic
            // DEFAULT/ON UPDATE behavior. Token activity must never shorten
            // or rewrite the persisted expiry instant.
            $table->dateTime('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'revoked_at']);
            $table->index(['user_id', 'revoked_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mobile_api_tokens') && DB::table('mobile_api_tokens')->exists()) {
            throw new RuntimeException('Cannot roll back mobile API tokens while token history exists.');
        }
        Schema::dropIfExists('mobile_api_tokens');
    }
};
