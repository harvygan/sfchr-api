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
        LeaveCreditSchema::requireTables(['emleaverec', 'employee', 'muser', 'leave_credit_policies']);
        LeaveCreditSchema::ensureTable(self::TABLE);

        $this->column('id', fn (Blueprint $table): mixed => $table->id(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
            'primary' => true, 'auto_increment' => true,
        ]);
        $this->column('emleaverec_id', fn (Blueprint $table): mixed => $table->integer('emleaverec_id'), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => false,
        ]);
        $this->column('employee_id', fn (Blueprint $table): mixed => $table->integer('employee_id'), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => false,
        ]);
        $this->column('employee_dtr_id_snapshot', fn (Blueprint $table): mixed => $table->integer('employee_dtr_id_snapshot')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
        ]);
        $this->column('employee_code_snapshot', fn (Blueprint $table): mixed => $table->string('employee_code_snapshot', 20)->nullable(), [
            'data_type' => 'varchar', 'length' => 20, 'nullable' => true,
        ]);
        $this->column('credit_year', fn (Blueprint $table): mixed => $table->unsignedSmallInteger('credit_year'), [
            'data_type' => 'smallint', 'unsigned' => true, 'nullable' => false,
        ]);
        $this->column('policy_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('policy_id')->nullable(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => true,
        ]);
        $this->column('policy_name_snapshot', fn (Blueprint $table): mixed => $table->string('policy_name_snapshot', 100), [
            'data_type' => 'varchar', 'length' => 100, 'nullable' => false,
        ]);
        $this->column('source', fn (Blueprint $table): mixed => $table->string('source', 24), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => false,
        ]);
        $this->column('accrual_method', fn (Blueprint $table): mixed => $table->string('accrual_method', 24), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => false,
        ]);
        $this->column('vl_credit_amount', fn (Blueprint $table): mixed => $table->decimal('vl_credit_amount', 11, 3), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false,
        ]);
        $this->column('sl_credit_amount', fn (Blueprint $table): mixed => $table->decimal('sl_credit_amount', 11, 3), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false,
        ]);
        $this->column('effectivity_basis', fn (Blueprint $table): mixed => $table->string('effectivity_basis', 24), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => false,
        ]);
        $this->column('resolved_effectivity_month', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('resolved_effectivity_month'), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => false,
        ]);
        $this->column('annual_proration_method', fn (Blueprint $table): mixed => $table->string('annual_proration_method', 24)->nullable(), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => true,
        ]);
        $this->column('calculated_annual_grant_vl', fn (Blueprint $table): mixed => $table->decimal('calculated_annual_grant_vl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('calculated_annual_grant_sl', fn (Blueprint $table): mixed => $table->decimal('calculated_annual_grant_sl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('vl_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('vl_carryover_enabled')->nullable(), [
            'data_type' => 'tinyint', 'nullable' => true,
        ]);
        $this->column('vl_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('vl_carryover_limit', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('sl_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('sl_carryover_enabled')->nullable(), [
            'data_type' => 'tinyint', 'nullable' => true,
        ]);
        $this->column('sl_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('sl_carryover_limit', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('opening_vl', fn (Blueprint $table): mixed => $table->decimal('opening_vl', 11, 3), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false,
        ]);
        $this->column('opening_sl', fn (Blueprint $table): mixed => $table->decimal('opening_sl', 11, 3), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false,
        ]);
        $this->column('carryover_vl', fn (Blueprint $table): mixed => $table->decimal('carryover_vl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('carryover_sl', fn (Blueprint $table): mixed => $table->decimal('carryover_sl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('manual_opening_adjustment_vl', fn (Blueprint $table): mixed => $table->decimal('manual_opening_adjustment_vl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('manual_opening_adjustment_sl', fn (Blueprint $table): mixed => $table->decimal('manual_opening_adjustment_sl', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('manual_opening_reason', fn (Blueprint $table): mixed => $table->text('manual_opening_reason')->nullable(), [
            'data_type' => 'text', 'nullable' => true,
        ]);
        $this->column('initialized_by', fn (Blueprint $table): mixed => $table->integer('initialized_by')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
        ]);
        $this->column('initialized_at', fn (Blueprint $table): mixed => $table->dateTime('initialized_at')->nullable(), [
            'data_type' => 'datetime', 'nullable' => true,
        ]);
        $this->column('created_at', fn (Blueprint $table): mixed => $table->timestamp('created_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);
        $this->column('updated_at', fn (Blueprint $table): mixed => $table->timestamp('updated_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);

        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcys_emleaverec_unique', ['emleaverec_id'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcys_employee_year_unique', ['employee_id', 'credit_year'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcys_policy_idx', ['policy_id']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcys_initialized_by_idx', ['initialized_by']);
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcys_emleaverec_fk', 'emleaverec_id', 'emleaverec', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcys_employee_fk', 'employee_id', 'employee', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcys_policy_fk', 'policy_id', 'leave_credit_policies', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcys_initialized_by_fk', 'initialized_by', 'muser', 'id', 'SET NULL');

        foreach ($this->checks() as $name => $expression) {
            LeaveCreditSchema::ensureCheck(self::TABLE, $name, $expression);
        }
    }

    public function down(): void
    {
        LeaveCreditSchema::assertUnused('leave_credit_adjustments', 'Cannot roll back leave_credit_year_snapshots while adjustments exist.');
        LeaveCreditSchema::assertUnused(self::TABLE, 'Cannot roll back leave_credit_year_snapshots while snapshots exist.');

        foreach (array_keys($this->checks()) as $name) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
        }
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcys_initialized_by_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcys_policy_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcys_employee_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcys_emleaverec_fk');
        Schema::dropIfExists(self::TABLE);
    }

    /** @param callable $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        return [
            'lcys_source_chk' => "source IN ('legacy','policy')",
            'lcys_accrual_method_chk' => "accrual_method IN ('monthly','annual_upfront')",
            'lcys_effectivity_basis_chk' => "effectivity_basis IN ('calendar_year','hire_month','configured_month')",
            'lcys_effectivity_month_chk' => 'resolved_effectivity_month BETWEEN 1 AND 12',
            'lcys_credit_year_chk' => 'credit_year BETWEEN 2000 AND 2100',
            'lcys_opening_chk' => 'opening_vl >= 0 AND opening_sl >= 0',
            'lcys_monthly_grants_chk' => "(accrual_method = 'monthly' AND calculated_annual_grant_vl IS NULL AND calculated_annual_grant_sl IS NULL) OR (accrual_method = 'annual_upfront' AND calculated_annual_grant_vl >= 0 AND calculated_annual_grant_sl >= 0)",
        ];
    }
};
