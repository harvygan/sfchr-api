<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_adjustments';

    public function up(): void
    {
        LeaveCreditSchema::requireTables(['leave_credit_year_snapshots', 'muser']);
        LeaveCreditSchema::ensureTable(self::TABLE);

        $this->column('id', fn (Blueprint $table): mixed => $table->id(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
            'primary' => true, 'auto_increment' => true,
        ]);
        $this->column('snapshot_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('snapshot_id'), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
        ]);
        $this->column('effective_date', fn (Blueprint $table): mixed => $table->date('effective_date'), [
            'data_type' => 'date', 'nullable' => false,
        ]);
        $this->column('vl_amount', fn (Blueprint $table): mixed => $table->decimal('vl_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('sl_amount', fn (Blueprint $table): mixed => $table->decimal('sl_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('reason', fn (Blueprint $table): mixed => $table->text('reason'), [
            'data_type' => 'text', 'nullable' => false,
        ]);
        $this->column('created_by', fn (Blueprint $table): mixed => $table->integer('created_by')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
        ]);
        $this->column('reverses_adjustment_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('reverses_adjustment_id')->nullable(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => true,
        ]);
        $this->column('created_at', fn (Blueprint $table): mixed => $table->timestamp('created_at')->useCurrent(), [
            'data_type' => 'timestamp', 'nullable' => false, 'default' => 'current_timestamp()',
        ]);

        LeaveCreditSchema::ensureIndex(self::TABLE, 'lca_snapshot_date_idx', ['snapshot_id', 'effective_date', 'id']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lca_reverses_unique', ['reverses_adjustment_id'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lca_created_by_idx', ['created_by']);
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lca_snapshot_fk', 'snapshot_id', 'leave_credit_year_snapshots', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lca_created_by_fk', 'created_by', 'muser', 'id', 'SET NULL');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lca_reverses_fk', 'reverses_adjustment_id', self::TABLE, 'id', 'RESTRICT');
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lca_nonzero_amount_chk', 'vl_amount <> 0 OR sl_amount <> 0');
    }

    public function down(): void
    {
        LeaveCreditSchema::assertUnused(self::TABLE, 'Cannot roll back leave_credit_adjustments while adjustment data exists.');
        LeaveCreditSchema::dropCheckIfExists(self::TABLE, 'lca_nonzero_amount_chk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lca_reverses_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lca_created_by_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lca_snapshot_fk');
        Schema::dropIfExists(self::TABLE);
    }

    /** @param callable $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }
};
