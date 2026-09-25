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

    /** @var array<string, string> */
    private const CHECKS = [
        'lcys_sil_credit_amount_chk' => 'sil_credit_amount >= 0',
        'lcys_sil_annual_grant_chk' => 'calculated_annual_grant_sil IS NULL OR calculated_annual_grant_sil >= 0',
        'lcys_sil_carryover_limit_chk' => 'sil_carryover_limit IS NULL OR sil_carryover_limit >= 0',
        'lcys_sil_carryover_chk' => 'sil_carryover_enabled IS NULL OR sil_carryover_enabled = 1 OR sil_carryover_limit IS NULL',
        'lcys_sil_opening_chk' => 'opening_sil >= 0',
    ];

    public function up(): void
    {
        LeaveCreditSchema::requireTables([self::TABLE]);

        $this->column('domain_version', fn (Blueprint $table): mixed => $table->unsignedSmallInteger('domain_version')->default(1), [
            'data_type' => 'smallint', 'unsigned' => true, 'nullable' => false, 'default' => '1',
        ]);
        $this->column('sil_credit_amount', fn (Blueprint $table): mixed => $table->decimal('sil_credit_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('calculated_annual_grant_sil', fn (Blueprint $table): mixed => $table->decimal('calculated_annual_grant_sil', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('sil_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('sil_carryover_enabled')->nullable(), [
            'data_type' => 'tinyint', 'nullable' => true,
        ]);
        $this->column('sil_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('sil_carryover_limit', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('opening_sil', fn (Blueprint $table): mixed => $table->decimal('opening_sil', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('carryover_sil', fn (Blueprint $table): mixed => $table->decimal('carryover_sil', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('manual_opening_adjustment_sil', fn (Blueprint $table): mixed => $table->decimal('manual_opening_adjustment_sil', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);

        foreach (self::CHECKS as $name => $expression) {
            LeaveCreditSchema::ensureCheck(self::TABLE, $name, $expression);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if ($this->hasMeaningfulSilSnapshotData()) {
            throw new RuntimeException('Cannot roll back SIL snapshot fields while SIL-aware snapshot data exists.');
        }

        foreach (array_keys(self::CHECKS) as $name) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
        }

        $columns = array_values(array_filter(
            [
                'domain_version', 'sil_credit_amount', 'calculated_annual_grant_sil',
                'sil_carryover_enabled', 'sil_carryover_limit', 'opening_sil',
                'carryover_sil', 'manual_opening_adjustment_sil',
            ],
            static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column),
        ));
        if ($columns !== []) {
            Schema::table(self::TABLE, static fn (Blueprint $table): mixed => $table->dropColumn($columns));
        }
    }

    /** @param callable(Blueprint): mixed $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }

    private function hasMeaningfulSilSnapshotData(): bool
    {
        $columns = [
            'domain_version', 'sil_credit_amount', 'calculated_annual_grant_sil',
            'sil_carryover_enabled', 'sil_carryover_limit', 'opening_sil',
            'carryover_sil', 'manual_opening_adjustment_sil',
        ];
        if (! Schema::hasColumns(self::TABLE, $columns)) {
            return false;
        }

        return DB::table(self::TABLE)->where(static function ($query): void {
            $query->where('domain_version', '>=', 2)
                ->orWhere('sil_credit_amount', '<>', 0)
                ->orWhere('calculated_annual_grant_sil', '<>', 0)
                ->orWhere('sil_carryover_enabled', '<>', 0)
                ->orWhereNotNull('sil_carryover_limit')
                ->orWhere('opening_sil', '<>', 0)
                ->orWhere('carryover_sil', '<>', 0)
                ->orWhere('manual_opening_adjustment_sil', '<>', 0);
        })->exists();
    }
};
