<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mobile_filing_idempotency')
            || Schema::hasColumn('mobile_filing_idempotency', 'record_id')) {
            return;
        }

        Schema::table('mobile_filing_idempotency', function (Blueprint $table): void {
            $table->unsignedBigInteger('record_id')->nullable()->after('payload_hash');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('mobile_filing_idempotency')
            || ! Schema::hasColumn('mobile_filing_idempotency', 'record_id')) {
            return;
        }

        Schema::table('mobile_filing_idempotency', function (Blueprint $table): void {
            $table->dropColumn('record_id');
        });
    }
};
