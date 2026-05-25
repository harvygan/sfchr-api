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
            Schema::table('holiday', function (Blueprint $table) {
            if (! Schema::hasColumn('holiday', 'holiday_type')) {
                $table->string('holiday_type', 40)->nullable()->after('title');
            }
            if (! Schema::hasColumn('holiday', 'pay_mode')) {
                $table->string('pay_mode', 30)->nullable()->after('holiday_type');
            }
            if (! Schema::hasColumn('holiday', 'pay_percentage')) {
                $table->decimal('pay_percentage', 7, 2)->nullable()->after('pay_mode');
            }
            if (! Schema::hasColumn('holiday', 'ot_percentage')) {
                $table->decimal('ot_percentage', 7, 2)->nullable()->after('pay_percentage');
            }
            if (! Schema::hasColumn('holiday', 'rest_day_percentage')) {
                $table->decimal('rest_day_percentage', 7, 2)->nullable()->after('ot_percentage');
            }
            if (! Schema::hasColumn('holiday', 'is_paid')) {
                $table->boolean('is_paid')->default(true)->after('rest_day_percentage');
            }
            });
        });
    }

    public function down(): void
    {
        $this->withLegacyDateCompatibility(function () {
            Schema::table('holiday', function (Blueprint $table) {
            foreach (['holiday_type', 'pay_mode', 'pay_percentage', 'ot_percentage', 'rest_day_percentage', 'is_paid'] as $column) {
                if (Schema::hasColumn('holiday', $column)) {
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
