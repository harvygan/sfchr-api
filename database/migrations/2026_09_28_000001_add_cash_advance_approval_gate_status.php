<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cash_advance_filing_settings')
            || Schema::hasColumn('cash_advance_filing_settings', 'approval_gate_status')) {
            return;
        }

        Schema::table('cash_advance_filing_settings', function (Blueprint $table): void {
            $table->string('approval_gate_status', 20)->default('open')->after('filing_status');
        });

        // Preserve the existing Open/Closed queue-gate setting. The original
        // filing_status column is now used to block employee submissions.
        DB::table('cash_advance_filing_settings')
            ->whereIn('filing_status', ['open', 'closed'])
            ->update(['approval_gate_status' => DB::raw('filing_status')]);
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_advance_filing_settings')
            && Schema::hasColumn('cash_advance_filing_settings', 'approval_gate_status')) {
            Schema::table('cash_advance_filing_settings', function (Blueprint $table): void {
                $table->dropColumn('approval_gate_status');
            });
        }
    }
};
