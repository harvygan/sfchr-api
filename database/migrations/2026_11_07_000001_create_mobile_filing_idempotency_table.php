<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_filing_idempotency')) return;

        Schema::create('mobile_filing_idempotency', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('service', 48);
            $table->string('idempotency_key', 128);
            $table->char('payload_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->longText('response_payload')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'service', 'idempotency_key'], 'mobile_filing_idempotency_owner_key_unique');
            $table->index(['service', 'created_at'], 'mobile_filing_idempotency_service_created_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mobile_filing_idempotency')
            && \Illuminate\Support\Facades\DB::table('mobile_filing_idempotency')->exists()) {
            throw new RuntimeException('Cannot remove mobile filing idempotency history while filing records exist.');
        }
        Schema::dropIfExists('mobile_filing_idempotency');
    }
};
