<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> */
    private const TABLES = [
        'leave_credit_policies' => 'lcp',
        'leave_credit_year_snapshots' => 'lcys',
    ];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            LeaveCreditSchema::requireTables([$table]);

            foreach (['vl', 'sl', 'sil'] as $bucket) {
                $column = 'dtr_leave_credit_conversion_eligible_'.$bucket;
                LeaveCreditSchema::ensureColumn($table, $column, fn (Blueprint $blueprint): mixed => $blueprint->boolean($column)->nullable(), [
                    'data_type' => 'tinyint', 'nullable' => true,
                ]);
                LeaveCreditSchema::ensureCheck($table, $column.'_chk', $column." IS NULL OR ".$column.' IN (0, 1)');
            }

            $configCheck = self::TABLES[$table].'_dtr_conversion_config_chk';
            LeaveCreditSchema::dropCheckIfExists($table, $configCheck);
            LeaveCreditSchema::ensureCheck(
                $table,
                $configCheck,
                'dtr_leave_credit_conversion_enabled = 0 OR dtr_leave_credit_conversion_bucket IS NOT NULL OR '
                .'dtr_leave_credit_conversion_eligible_vl = 1 OR '
                .'dtr_leave_credit_conversion_eligible_sl = 1 OR '
                .'dtr_leave_credit_conversion_eligible_sil = 1'
            );
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $used = DB::table($table)->where(function ($query): void {
                $query->whereNotNull('dtr_leave_credit_conversion_eligible_vl')
                    ->orWhereNotNull('dtr_leave_credit_conversion_eligible_sl')
                    ->orWhereNotNull('dtr_leave_credit_conversion_eligible_sil');
            })->exists();
            if ($used) {
                throw new RuntimeException("Cannot roll back DTR eligible-bucket fields while {$table} contains frozen eligibility data.");
            }

            $configCheck = self::TABLES[$table].'_dtr_conversion_config_chk';
            LeaveCreditSchema::dropCheckIfExists($table, $configCheck);
            LeaveCreditSchema::ensureCheck($table, $configCheck, 'dtr_leave_credit_conversion_enabled = 0 OR dtr_leave_credit_conversion_bucket IS NOT NULL');

            foreach (['sil', 'sl', 'vl'] as $bucket) {
                $column = 'dtr_leave_credit_conversion_eligible_'.$bucket;
                LeaveCreditSchema::dropCheckIfExists($table, $column.'_chk');
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $blueprint): mixed => $blueprint->dropColumn($column));
                }
            }
        }
    }
};
