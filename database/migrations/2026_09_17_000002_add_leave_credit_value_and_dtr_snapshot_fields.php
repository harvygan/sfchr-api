<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_year_snapshots';

    public function up(): void
    {
        LeaveCreditSchema::requireTables([self::TABLE]);

        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $column = 'remaining_value_eligible_'.$bucket;
            LeaveCreditSchema::ensureColumn(self::TABLE, $column, fn (Blueprint $table): mixed => $table->boolean($column)->default(true), [
                'data_type' => 'tinyint', 'nullable' => false, 'default' => '1',
            ]);
        }

        LeaveCreditSchema::ensureColumn(self::TABLE, 'dtr_leave_credit_conversion_enabled', fn (Blueprint $table): mixed => $table->boolean('dtr_leave_credit_conversion_enabled')->default(false), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
        ]);
        LeaveCreditSchema::ensureColumn(self::TABLE, 'dtr_leave_credit_conversion_bucket', fn (Blueprint $table): mixed => $table->string('dtr_leave_credit_conversion_bucket', 3)->nullable(), [
            'data_type' => 'varchar', 'length' => 3, 'nullable' => true,
        ]);
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lcys_dtr_conversion_bucket_chk', "dtr_leave_credit_conversion_bucket IS NULL OR CAST(dtr_leave_credit_conversion_bucket AS CHAR CHARACTER SET binary) IN ('vl', 'sl', 'sil')");
        LeaveCreditSchema::ensureCheck(
            self::TABLE,
            'lcys_dtr_conversion_config_chk',
            'dtr_leave_credit_conversion_enabled = 0 OR dtr_leave_credit_conversion_bucket IS NOT NULL',
            [
                'dtr_leave_credit_conversion_enabled = 0 OR dtr_leave_credit_conversion_bucket IS NOT NULL OR '
                .'dtr_leave_credit_conversion_eligible_vl = 1 OR '
                .'dtr_leave_credit_conversion_eligible_sl = 1 OR '
                .'dtr_leave_credit_conversion_eligible_sil = 1',
            ],
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        LeaveCreditSchema::assertUnused(
            self::TABLE,
            'Cannot roll back leave-credit value and DTR snapshot fields while snapshot data exists.'
        );

        LeaveCreditSchema::dropCheckIfExists(self::TABLE, 'lcys_dtr_conversion_config_chk');
        LeaveCreditSchema::dropCheckIfExists(self::TABLE, 'lcys_dtr_conversion_bucket_chk');

        foreach (['dtr_leave_credit_conversion_bucket', 'dtr_leave_credit_conversion_enabled', 'remaining_value_eligible_sil', 'remaining_value_eligible_sl', 'remaining_value_eligible_vl'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table): mixed => $table->dropColumn($column));
            }
        }
    }
};
