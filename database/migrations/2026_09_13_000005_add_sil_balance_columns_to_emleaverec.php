<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'emleaverec';

    public function up(): void
    {
        LeaveCreditSchema::requireTables([self::TABLE]);

        $this->column('silleave', fn (Blueprint $table): mixed => $table->decimal('silleave', 11, 3)->nullable()->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->column('remsilleave', fn (Blueprint $table): mixed => $table->decimal('remsilleave', 11, 3)->nullable()->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if ($this->hasMeaningfulSilBalance()) {
            throw new RuntimeException('Cannot roll back SIL compatibility balances while nonzero SIL values exist.');
        }

        $columns = array_values(array_filter(
            ['silleave', 'remsilleave'],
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

    private function hasMeaningfulSilBalance(): bool
    {
        if (! Schema::hasColumns(self::TABLE, ['silleave', 'remsilleave'])) {
            return false;
        }

        return DB::table(self::TABLE)->where(static function ($query): void {
            $query->where('silleave', '<>', 0)
                ->orWhere('remsilleave', '<>', 0);
        })->exists();
    }
};
