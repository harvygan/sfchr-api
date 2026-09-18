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
            $column = 'monetization_payroll_cutoff';
            LeaveCreditSchema::ensureColumn($table, $column, fn (Blueprint $blueprint): mixed => $blueprint->unsignedTinyInteger($column)->nullable(), [
                'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true,
            ]);
            LeaveCreditSchema::ensureCheck($table, self::TABLES[$table].'_monetization_payroll_cutoff_chk', $column.' IS NULL OR '.$column.' IN (1, 2)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_credit_monetizations') && DB::table('leave_credit_monetizations')->exists()) {
            throw new RuntimeException('Cannot remove monetization payroll-cutoff identity while ledger events exist.');
        }

        foreach (array_keys(self::TABLES) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (DB::table($table)->whereNotNull('monetization_payroll_cutoff')->exists()) {
                throw new RuntimeException("Cannot roll back monetization payroll-cutoff identity while {$table} contains configured values.");
            }

            LeaveCreditSchema::dropCheckIfExists($table, self::TABLES[$table].'_monetization_payroll_cutoff_chk');
            if (Schema::hasColumn($table, 'monetization_payroll_cutoff')) {
                Schema::table($table, fn (Blueprint $blueprint): mixed => $blueprint->dropColumn('monetization_payroll_cutoff'));
            }
        }
    }
};
