<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_policies';

    /** @var array<string, string> */
    private const CHECKS = [
        'lcp_sil_credit_amount_chk' => 'sil_credit_amount >= 0',
        'lcp_sil_carryover_limit_chk' => 'sil_carryover_limit IS NULL OR sil_carryover_limit >= 0',
        'lcp_sil_carryover_chk' => 'sil_carryover_enabled = 1 OR sil_carryover_limit IS NULL',
    ];

    public function up(): void
    {
        LeaveCreditSchema::requireTables([self::TABLE]);

        $this->column('sil_credit_amount', fn (Blueprint $table): mixed => $table->decimal('sil_credit_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('sil_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('sil_carryover_enabled')->default(false), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
        ]);
        $this->column('sil_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('sil_carryover_limit', 11, 3)->nullable(), [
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

        if ($this->hasMeaningfulSilConfiguration()) {
            throw new RuntimeException('Cannot roll back SIL policy fields while non-default SIL policy configuration exists.');
        }

        foreach (array_keys(self::CHECKS) as $name) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
        }

        $columns = array_values(array_filter(
            ['sil_credit_amount', 'sil_carryover_enabled', 'sil_carryover_limit'],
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

    private function hasMeaningfulSilConfiguration(): bool
    {
        if (! Schema::hasColumns(self::TABLE, ['sil_credit_amount', 'sil_carryover_enabled', 'sil_carryover_limit'])) {
            return false;
        }

        return DB::table(self::TABLE)->where(static function ($query): void {
            $query->where('sil_credit_amount', '<>', 0)
                ->orWhere('sil_carryover_enabled', '<>', 0)
                ->orWhereNotNull('sil_carryover_limit');
        })->exists();
    }
};
