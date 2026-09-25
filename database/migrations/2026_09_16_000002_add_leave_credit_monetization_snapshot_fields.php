<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_year_snapshots';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            throw new RuntimeException('Leave-credit snapshot table is required before monetization fields can be added.');
        }

        $this->column('monetization_enabled', fn (Blueprint $table): mixed => $table->boolean('monetization_enabled')->default(false), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
        ]);
        $this->column('monetization_cutoff_month', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('monetization_cutoff_month')->nullable(), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true,
        ]);
        $this->column('monetization_cutoff_day', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('monetization_cutoff_day')->nullable(), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true,
        ]);
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $this->column('monetization_eligible_'.$bucket, fn (Blueprint $table) => $table->boolean('monetization_eligible_'.$bucket)->default(false), [
                'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
            ]);
        }
        $this->column('monetization_classification', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('monetization_classification')->nullable(), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true,
        ]);

        foreach ($this->checks() as $name => $expression) {
            LeaveCreditSchema::ensureCheck(self::TABLE, $name, $expression);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_credit_monetizations') && DB::table('leave_credit_monetizations')->exists()) {
            throw new RuntimeException('Cannot remove monetization snapshot fields while monetization ledger data exists.');
        }
        if ($this->hasMeaningfulConfiguration(self::TABLE)) {
            throw new RuntimeException('Cannot remove monetization snapshot fields while frozen monetization data exists.');
        }

        foreach ($this->checks() as $name => $expression) {
            if (LeaveCreditSchema::hasCheck(self::TABLE, $name)) {
                LeaveCreditSchema::assertCheck(self::TABLE, $name, $expression);
                LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
            }
        }
        foreach (['monetization_classification', 'monetization_eligible_sil', 'monetization_eligible_sl', 'monetization_eligible_vl', 'monetization_cutoff_day', 'monetization_cutoff_month', 'monetization_enabled'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }

    private function hasMeaningfulConfiguration(string $table): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        $columns = [
            'monetization_enabled', 'monetization_cutoff_month', 'monetization_cutoff_day',
            'monetization_eligible_vl', 'monetization_eligible_sl',
            'monetization_eligible_sil', 'monetization_classification',
        ];
        $present = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($table, $column)));
        if ($present === []) {
            return false;
        }

        return DB::table($table)->where(function ($query) use ($present): void {
            foreach ($present as $index => $column) {
                $method = $index === 0 ? 'where' : 'orWhere';
                if ($column === 'monetization_enabled' || str_starts_with($column, 'monetization_eligible_')) {
                    $query->{$method}($column, true);
                } else {
                    $query->{$method.'NotNull'}($column);
                }
            }
        })->exists();
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        return [
            'lcys_monetization_date_chk' => 'monetization_enabled = 0 OR (monetization_cutoff_month BETWEEN 1 AND 12 AND monetization_cutoff_day BETWEEN 1 AND 31)',
            'lcys_monetization_eligible_chk' => 'monetization_enabled = 0 OR (monetization_eligible_vl = 1 OR monetization_eligible_sl = 1 OR monetization_eligible_sil = 1)',
            'lcys_monetization_class_chk' => 'monetization_enabled = 0 OR monetization_classification BETWEEN 1 AND 4',
        ];
    }
};
