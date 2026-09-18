<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_policy_settings';

    public function up(): void
    {
        LeaveCreditSchema::requireTables(['muser', 'leave_credit_policies']);
        LeaveCreditSchema::ensureTable(
            self::TABLE,
            fn (Blueprint $table): mixed => $table->unsignedTinyInteger('id')->primary()
        );

        $this->column('id', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('id')->primary(), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => false, 'primary' => true,
        ]);
        $this->column('default_policy_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('default_policy_id')->nullable(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => true,
        ]);
        $this->column('updated_by', fn (Blueprint $table): mixed => $table->integer('updated_by')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
        ]);
        $this->column('created_at', fn (Blueprint $table): mixed => $table->timestamp('created_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);
        $this->column('updated_at', fn (Blueprint $table): mixed => $table->timestamp('updated_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);

        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcps_default_policy_idx', ['default_policy_id']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcps_updated_by_idx', ['updated_by']);
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcps_default_policy_fk', 'default_policy_id', 'leave_credit_policies', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcps_updated_by_fk', 'updated_by', 'muser', 'id', 'SET NULL');
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lcps_singleton_chk', 'id = 1');
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'default_policy_id')
            && DB::table(self::TABLE)->where(function ($query): void {
                $query->whereNotNull('default_policy_id')->orWhere('id', '<>', 1);
            })->exists()) {
            throw new RuntimeException('Cannot roll back leave_credit_policy_settings while a policy setting is configured.');
        }

        LeaveCreditSchema::dropCheckIfExists(self::TABLE, 'lcps_singleton_chk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcps_updated_by_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcps_default_policy_fk');
        Schema::dropIfExists(self::TABLE);
    }

    /** @param callable $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }
};
