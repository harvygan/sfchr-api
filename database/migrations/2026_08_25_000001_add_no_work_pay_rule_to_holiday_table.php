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
                if (! Schema::hasColumn('holiday', 'no_work_pay_mode')) {
                    $table->string('no_work_pay_mode', 30)
                        ->default('no_pay')
                        ->after('is_paid');
                }

                if (! Schema::hasColumn('holiday', 'no_work_pay_percentage')) {
                    $table->decimal('no_work_pay_percentage', 7, 2)
                        ->nullable()
                        ->after('no_work_pay_mode');
                }
            });

            // Preserve the meaning of the old is_paid flag for existing rows.
            DB::table('holiday')
                ->where('is_paid', 1)
                ->where(function ($query) {
                    $query->whereNull('no_work_pay_mode')
                        ->orWhere('no_work_pay_mode', 'no_pay');
                })
                ->update(['no_work_pay_mode' => 'regular_rate']);
        });
    }

    public function down(): void
    {
        $this->withLegacyDateCompatibility(function () {
            Schema::table('holiday', function (Blueprint $table) {
                foreach (['no_work_pay_mode', 'no_work_pay_percentage'] as $column) {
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
