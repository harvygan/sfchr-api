<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_credit_monetizations';

    public function up(): void
    {
        LeaveCreditSchema::ensureTable(self::TABLE);
        LeaveCreditSchema::assertColumn(self::TABLE, 'id', [
            'data_type' => 'bigint',
            'unsigned' => true,
            'nullable' => false,
            'primary' => true,
            'auto_increment' => true,
        ]);

        $columns = [
            'employee_id' => [fn (Blueprint $table) => $table->integer('employee_id'), ['data_type' => 'int', 'nullable' => false]],
            'snapshot_id' => [fn (Blueprint $table) => $table->unsignedBigInteger('snapshot_id'), ['data_type' => 'bigint', 'unsigned' => true, 'nullable' => false]],
            'policy_id' => [fn (Blueprint $table) => $table->unsignedBigInteger('policy_id'), ['data_type' => 'bigint', 'unsigned' => true, 'nullable' => false]],
            'credit_year' => [fn (Blueprint $table) => $table->unsignedSmallInteger('credit_year'), ['data_type' => 'smallint', 'unsigned' => true, 'nullable' => false]],
            'cutoff_date' => [fn (Blueprint $table) => $table->date('cutoff_date'), ['data_type' => 'date', 'nullable' => false]],
            'bucket' => [fn (Blueprint $table) => $table->string('bucket', 3), ['data_type' => 'varchar', 'length' => 3, 'nullable' => false]],
            'available_units' => [fn (Blueprint $table) => $table->decimal('available_units', 11, 3)->default(0), ['data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000']],
            'monetized_units' => [fn (Blueprint $table) => $table->decimal('monetized_units', 11, 3)->default(0), ['data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000']],
            'daily_salary' => [fn (Blueprint $table) => $table->decimal('daily_salary', 12, 2)->default(0), ['data_type' => 'decimal', 'precision' => 12, 'scale' => 2, 'nullable' => false, 'default' => '0.00']],
            'monetized_value' => [fn (Blueprint $table) => $table->decimal('monetized_value', 14, 2)->default(0), ['data_type' => 'decimal', 'precision' => 14, 'scale' => 2, 'nullable' => false, 'default' => '0.00']],
            'classification' => [fn (Blueprint $table) => $table->unsignedTinyInteger('classification')->nullable(), ['data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true]],
            'is_taxable' => [fn (Blueprint $table) => $table->boolean('is_taxable')->default(false), ['data_type' => 'tinyint', 'nullable' => false, 'default' => '0']],
            'is_contribution_bearing' => [fn (Blueprint $table) => $table->boolean('is_contribution_bearing')->default(false), ['data_type' => 'tinyint', 'nullable' => false, 'default' => '0']],
            'payroll_month' => [fn (Blueprint $table) => $table->unsignedTinyInteger('payroll_month')->nullable(), ['data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true]],
            'payroll_year' => [fn (Blueprint $table) => $table->unsignedSmallInteger('payroll_year')->nullable(), ['data_type' => 'smallint', 'unsigned' => true, 'nullable' => true]],
            'payroll_cutoff' => [fn (Blueprint $table) => $table->unsignedTinyInteger('payroll_cutoff')->nullable(), ['data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true]],
            'payroll_run_key' => [fn (Blueprint $table) => $table->string('payroll_run_key', 180)->nullable(), ['data_type' => 'varchar', 'length' => 180, 'nullable' => true]],
            'status' => [fn (Blueprint $table) => $table->string('status', 16)->default('active'), ['data_type' => 'varchar', 'length' => 16, 'nullable' => false, 'default' => 'active']],
            'source' => [fn (Blueprint $table) => $table->string('source', 24)->default('cutoff'), ['data_type' => 'varchar', 'length' => 24, 'nullable' => false, 'default' => 'cutoff']],
            'reversal_of_id' => [fn (Blueprint $table) => $table->unsignedBigInteger('reversal_of_id')->nullable(), ['data_type' => 'bigint', 'unsigned' => true, 'nullable' => true]],
            'actor_id' => [fn (Blueprint $table) => $table->integer('actor_id')->nullable(), ['data_type' => 'int', 'nullable' => true]],
            'event_key' => [fn (Blueprint $table) => $table->char('event_key', 64), ['data_type' => 'char', 'length' => 64, 'nullable' => false]],
            'fingerprint' => [fn (Blueprint $table) => $table->char('fingerprint', 64), ['data_type' => 'char', 'length' => 64, 'nullable' => false]],
            'created_at' => [fn (Blueprint $table) => $table->timestamp('created_at')->nullable(), ['data_type' => 'timestamp', 'nullable' => true]],
            'updated_at' => [fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(), ['data_type' => 'timestamp', 'nullable' => true]],
        ];
        foreach ($columns as $name => [$definition, $expected]) {
            LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
        }

        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcm_event_key_uq', ['event_key'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcm_fingerprint_uq', ['fingerprint'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcm_employee_year_idx', ['employee_id', 'credit_year', 'cutoff_date']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcm_snapshot_idx', ['snapshot_id']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcm_reversal_idx', ['reversal_of_id']);
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lcm_bucket_chk', "CAST(bucket AS CHAR CHARACTER SET binary) IN ('vl','sl','sil')");
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lcm_classification_chk', 'classification IS NULL OR classification BETWEEN 1 AND 4');
        LeaveCreditSchema::ensureCheck(self::TABLE, 'lcm_status_chk', "status IN ('active','reversal','void')");
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcm_employee_fk', 'employee_id', 'employee', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcm_snapshot_fk', 'snapshot_id', 'leave_credit_year_snapshots', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcm_policy_fk', 'policy_id', 'leave_credit_policies', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcm_reversal_fk', 'reversal_of_id', self::TABLE, 'id', 'RESTRICT');
    }

    public function down(): void
    {
        LeaveCreditSchema::assertUnused(self::TABLE, 'Cannot roll back the leave-credit monetization ledger while ledger data exists.');
        foreach (['lcm_reversal_fk', 'lcm_policy_fk', 'lcm_snapshot_fk', 'lcm_employee_fk'] as $name) {
            LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, $name);
        }
        foreach ($this->checks() as $name => $expression) {
            if (LeaveCreditSchema::hasCheck(self::TABLE, $name)) {
                LeaveCreditSchema::assertCheck(self::TABLE, $name, $expression);
                LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
            }
        }
        Schema::dropIfExists(self::TABLE);
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        return [
            'lcm_bucket_chk' => "CAST(bucket AS CHAR CHARACTER SET binary) IN ('vl','sl','sil')",
            'lcm_classification_chk' => 'classification IS NULL OR classification BETWEEN 1 AND 4',
            'lcm_status_chk' => "status IN ('active','reversal','void')",
        ];
    }
};
