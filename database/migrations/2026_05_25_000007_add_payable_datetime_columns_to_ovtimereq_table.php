<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->withLegacyDateCompatibility(function () {
            Schema::table('ovtimereq', function (Blueprint $table) {
            if (! Schema::hasColumn('ovtimereq', 'ot_start_at')) {
                $table->dateTime('ot_start_at')->nullable()->after('pmout');
            }
            if (! Schema::hasColumn('ovtimereq', 'ot_end_at')) {
                $table->dateTime('ot_end_at')->nullable()->after('ot_start_at');
            }
            if (! Schema::hasColumn('ovtimereq', 'approved_payable_start_at')) {
                $table->dateTime('approved_payable_start_at')->nullable()->after('ot_end_at');
            }
            if (! Schema::hasColumn('ovtimereq', 'approved_payable_end_at')) {
                $table->dateTime('approved_payable_end_at')->nullable()->after('approved_payable_start_at');
            }
            if (! Schema::hasColumn('ovtimereq', 'manual_adjustment_reason')) {
                $table->text('manual_adjustment_reason')->nullable()->after('approved_payable_end_at');
            }
            if (! Schema::hasColumn('ovtimereq', 'manually_adjusted_by')) {
                $table->unsignedBigInteger('manually_adjusted_by')->nullable()->after('manual_adjustment_reason');
            }
            if (! Schema::hasColumn('ovtimereq', 'manually_adjusted_at')) {
                $table->timestamp('manually_adjusted_at')->nullable()->after('manually_adjusted_by');
            }
            });
        });
    }

    public function down(): void
    {
        $this->withLegacyDateCompatibility(function () {
            Schema::table('ovtimereq', function (Blueprint $table) {
            foreach ([
                'ot_start_at',
                'ot_end_at',
                'approved_payable_start_at',
                'approved_payable_end_at',
                'manual_adjustment_reason',
                'manually_adjusted_by',
                'manually_adjusted_at',
            ] as $column) {
                if (Schema::hasColumn('ovtimereq', $column)) {
                    $table->dropColumn($column);
                }
            }
            });
        });
    }

    private function withLegacyDateCompatibility(callable $callback): void
    {
        $sqlMode = (string) (DB::selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode ?? '');
        $compatibleMode = collect(explode(',', $sqlMode))
            ->reject(fn (string $mode) => in_array($mode, ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE'], true))
            ->implode(',');

        DB::statement("SET SESSION sql_mode = '{$compatibleMode}'");

        try {
            $callback();
        } finally {
            DB::statement("SET SESSION sql_mode = '{$sqlMode}'");
        }
    }
};
