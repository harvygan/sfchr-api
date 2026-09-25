<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dtr_minute_allocations')) {
            return;
        }

        $this->dropCutoffConstraint();
        DB::statement(
            "ALTER TABLE `dtr_minute_allocations` ADD CONSTRAINT `dlma_period_cutoff_chk` " .
            "CHECK (`credit_cutoff` IS NULL OR `credit_cutoff` IN ('1', '2', '3', '4', '5', '6', '7', '8'))"
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('dtr_minute_allocations')) {
            return;
        }

        $weeklyAllocationHistory = DB::table('dtr_minute_allocations')
            ->whereIn('credit_cutoff', ['4', '5', '6', '7', '8'])
            ->exists();
        $weeklyConversionHistory = Schema::hasTable('dtr_leave_credit_conversions')
            && DB::table('dtr_leave_credit_conversions')
                ->whereIn('credit_cutoff', ['4', '5', '6', '7', '8'])
                ->exists();

        if ($weeklyAllocationHistory || $weeklyConversionHistory) {
            throw new RuntimeException(
                'Cannot remove weekly DTR Leave Credit periods while weekly posting history exists.'
            );
        }

        $this->dropCutoffConstraint();
        DB::statement(
            "ALTER TABLE `dtr_minute_allocations` ADD CONSTRAINT `dlma_period_cutoff_chk` " .
            "CHECK (`credit_cutoff` IS NULL OR `credit_cutoff` IN ('1', '2', '3'))"
        );
    }

    private function dropCutoffConstraint(): void
    {
        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_minute_allocations')
            ->where('CONSTRAINT_NAME', 'dlma_period_cutoff_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->exists();

        if ($exists) {
            DB::statement('ALTER TABLE `dtr_minute_allocations` DROP CONSTRAINT `dlma_period_cutoff_chk`');
        }
    }
};
