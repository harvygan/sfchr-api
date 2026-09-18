<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_adjustments';
    private const OLD_CHECK = 'lca_nonzero_amount_chk';
    private const SIL_CHECK = 'lca_nonzero_amount_sil_chk';
    private const ORIGINAL_EXPRESSION = 'vl_amount <> 0 OR sl_amount <> 0';
    private const SIL_EXPRESSION = 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0';

    public function up(): void
    {
        LeaveCreditSchema::requireTables([self::TABLE]);

        $this->column('sil_amount', fn (Blueprint $table): mixed => $table->decimal('sil_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);

        $oldExists = LeaveCreditSchema::hasCheck(self::TABLE, self::OLD_CHECK);
        $silExists = LeaveCreditSchema::hasCheck(self::TABLE, self::SIL_CHECK);

        if (! $oldExists && ! $silExists) {
            throw new RuntimeException(
                'Cannot reconcile SIL adjustment constraint: neither the original nor SIL-aware CHECK exists.'
            );
        }

        if ($oldExists) {
            LeaveCreditSchema::assertCheck(self::TABLE, self::OLD_CHECK, self::ORIGINAL_EXPRESSION);
        }

        if ($silExists) {
            LeaveCreditSchema::assertCheck(self::TABLE, self::SIL_CHECK, self::SIL_EXPRESSION);
        } else {
            LeaveCreditSchema::ensureCheck(self::TABLE, self::SIL_CHECK, self::SIL_EXPRESSION);
            LeaveCreditSchema::assertCheck(self::TABLE, self::SIL_CHECK, self::SIL_EXPRESSION);
        }

        if (LeaveCreditSchema::hasCheck(self::TABLE, self::OLD_CHECK)) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, self::OLD_CHECK);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'sil_amount')) {
            return;
        }

        if (DB::table(self::TABLE)->where('sil_amount', '<>', 0)->exists()) {
            throw new RuntimeException('Cannot roll back SIL adjustment amount while nonzero SIL adjustments exist.');
        }

        $oldExists = LeaveCreditSchema::hasCheck(self::TABLE, self::OLD_CHECK);
        $silExists = LeaveCreditSchema::hasCheck(self::TABLE, self::SIL_CHECK);

        if (! $oldExists && ! $silExists) {
            throw new RuntimeException(
                'Cannot restore original adjustment constraint: neither the original nor SIL-aware CHECK exists.'
            );
        }

        if ($oldExists) {
            LeaveCreditSchema::assertCheck(self::TABLE, self::OLD_CHECK, self::ORIGINAL_EXPRESSION);
        }

        if ($silExists) {
            LeaveCreditSchema::assertCheck(self::TABLE, self::SIL_CHECK, self::SIL_EXPRESSION);
        }

        if (! $oldExists) {
            LeaveCreditSchema::ensureCheck(self::TABLE, self::OLD_CHECK, self::ORIGINAL_EXPRESSION);
            LeaveCreditSchema::assertCheck(self::TABLE, self::OLD_CHECK, self::ORIGINAL_EXPRESSION);
        }

        if (LeaveCreditSchema::hasCheck(self::TABLE, self::SIL_CHECK)) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, self::SIL_CHECK);
        }

        if (LeaveCreditSchema::hasCheck(self::TABLE, self::SIL_CHECK)) {
            throw new RuntimeException('Cannot remove SIL adjustment constraint after drop verification failed.');
        }

        LeaveCreditSchema::assertCheck(self::TABLE, self::OLD_CHECK, self::ORIGINAL_EXPRESSION);
        Schema::table(self::TABLE, static fn (Blueprint $table): mixed => $table->dropColumn('sil_amount'));
    }

    /** @param callable(Blueprint): mixed $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }
};
