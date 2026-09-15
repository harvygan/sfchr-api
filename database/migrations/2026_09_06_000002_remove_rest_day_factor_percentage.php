<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->withLegacyDateCompatibility(function (): void {
            // Keep one source of truth. The existing rest_day_percentage column
            // now stores the total first-eight-hours rest-day work rate:
            // 130% for regular holidays and 150% for SNW holidays.
            if (Schema::hasTable('holiday')
                && Schema::hasColumn('holiday', 'rest_day_factor_percentage')) {
                if (Schema::hasColumn('holiday', 'holiday_type')) {
                    DB::table('holiday')
                        ->where('holiday_type', 'regular')
                        ->whereNotNull('rest_day_factor_percentage')
                        ->update(['rest_day_percentage' => DB::raw('rest_day_factor_percentage')]);

                    DB::table('holiday')
                        ->where('holiday_type', 'special_non_working')
                        ->where('rest_day_percentage', 26.00)
                        ->update(['rest_day_percentage' => 150.00]);
                }

                Schema::table('holiday', function (Blueprint $table): void {
                    $table->dropColumn('rest_day_factor_percentage');
                });
            }

            if (Schema::hasTable('holiday_pay_classifications')
                && Schema::hasColumn('holiday_pay_classifications', 'default_rest_day_factor_percentage')) {
                DB::table('holiday_pay_classifications')
                    ->where('code', 'regular')
                    ->whereNotNull('default_rest_day_factor_percentage')
                    ->update(['default_rest_day_percentage' => DB::raw('default_rest_day_factor_percentage')]);

                DB::table('holiday_pay_classifications')
                    ->where('code', 'special_non_working')
                    ->where('default_rest_day_percentage', 26.00)
                    ->update(['default_rest_day_percentage' => 150.00]);

                Schema::table('holiday_pay_classifications', function (Blueprint $table): void {
                    $table->dropColumn('default_rest_day_factor_percentage');
                });
            }
        });
    }

    public function down(): void
    {
        // This cleanup migration intentionally has no destructive rollback.
        // The original values are represented by rest_day_percentage now.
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
