<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('service_charge_filings')) {
            return;
        }

        // Older employee filings copied the employee's supervisor into
        // approved_by while they were still pending. That value was never an
        // approval and must not continue to restrict or mislabel the filing.
        DB::table('service_charge_filings')
            ->whereIn('status', ['pending', 'disapproved', 'cancelled'])
            ->whereNull('approved_at')
            ->whereNotNull('approved_by')
            ->update([
                'approved_by' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The removed values were not real approval records and cannot be
        // reconstructed safely.
    }
};
