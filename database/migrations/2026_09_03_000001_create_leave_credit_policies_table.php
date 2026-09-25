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

    public function up(): void
    {
        LeaveCreditSchema::requireTables(['muser']);
        LeaveCreditSchema::ensureTable(self::TABLE);

        $this->column('id', fn (Blueprint $table): mixed => $table->id(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
            'primary' => true, 'auto_increment' => true,
        ]);
        $this->column('name', fn (Blueprint $table): mixed => $table->string('name', 100), [
            'data_type' => 'varchar', 'length' => 100, 'nullable' => false,
        ]);
        $this->column('description', fn (Blueprint $table): mixed => $table->text('description')->nullable(), [
            'data_type' => 'text', 'nullable' => true,
        ]);
        $this->column('accrual_method', fn (Blueprint $table): mixed => $table->string('accrual_method', 24), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => false,
        ]);
        $this->column('vl_credit_amount', fn (Blueprint $table): mixed => $table->decimal('vl_credit_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('sl_credit_amount', fn (Blueprint $table): mixed => $table->decimal('sl_credit_amount', 11, 3)->default(0), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => false, 'default' => '0.000',
        ]);
        $this->column('effectivity_basis', fn (Blueprint $table): mixed => $table->string('effectivity_basis', 24), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => false,
        ]);
        $this->column('effectivity_month', fn (Blueprint $table): mixed => $table->unsignedTinyInteger('effectivity_month')->nullable(), [
            'data_type' => 'tinyint', 'unsigned' => true, 'nullable' => true,
        ]);
        $this->column('annual_proration_method', fn (Blueprint $table): mixed => $table->string('annual_proration_method', 24)->nullable(), [
            'data_type' => 'varchar', 'length' => 24, 'nullable' => true,
        ]);
        $this->column('vl_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('vl_carryover_enabled')->default(false), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
        ]);
        $this->column('vl_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('vl_carryover_limit', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('sl_carryover_enabled', fn (Blueprint $table): mixed => $table->boolean('sl_carryover_enabled')->default(false), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '0',
        ]);
        $this->column('sl_carryover_limit', fn (Blueprint $table): mixed => $table->decimal('sl_carryover_limit', 11, 3)->nullable(), [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true,
        ]);
        $this->column('is_active', fn (Blueprint $table): mixed => $table->boolean('is_active')->default(true), [
            'data_type' => 'tinyint', 'nullable' => false, 'default' => '1',
        ]);
        $this->column('created_by', fn (Blueprint $table): mixed => $table->integer('created_by')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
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

        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcp_name_unique', ['name'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcp_created_by_idx', ['created_by']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'lcp_updated_by_idx', ['updated_by']);
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcp_created_by_fk', 'created_by', 'muser', 'id', 'SET NULL');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'lcp_updated_by_fk', 'updated_by', 'muser', 'id', 'SET NULL');

        foreach ($this->checks() as $name => $expression) {
            LeaveCreditSchema::ensureCheck(self::TABLE, $name, $expression);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_credit_policy_settings')
            && DB::table('leave_credit_policy_settings')->whereNotNull('default_policy_id')->exists()) {
            throw new RuntimeException('Cannot roll back leave_credit_policies while a default policy is configured.');
        }
        LeaveCreditSchema::assertUnused('employee_leave_credit_policy_assignments', 'Cannot roll back leave_credit_policies while assignments exist.');
        LeaveCreditSchema::assertUnused('leave_credit_year_snapshots', 'Cannot roll back leave_credit_policies while snapshots exist.');
        LeaveCreditSchema::assertUnused('leave_credit_adjustments', 'Cannot roll back leave_credit_policies while adjustments exist.');
        LeaveCreditSchema::assertUnused(self::TABLE, 'Cannot roll back leave_credit_policies while policy data exists.');

        foreach (array_keys($this->checks()) as $name) {
            LeaveCreditSchema::dropCheckIfExists(self::TABLE, $name);
        }
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcp_updated_by_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'lcp_created_by_fk');
        Schema::dropIfExists(self::TABLE);
    }

    /** @param callable(Blueprint): mixed $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }

    /** @return array<string, string> */
    private function checks(): array
    {
        return [
            'lcp_accrual_method_chk' => "accrual_method IN ('monthly','annual_upfront')",
            'lcp_effectivity_basis_chk' => "effectivity_basis IN ('calendar_year','hire_month','configured_month')",
            'lcp_effectivity_month_chk' => 'effectivity_month IS NULL OR effectivity_month BETWEEN 1 AND 12',
            'lcp_configured_month_chk' => "effectivity_basis <> 'configured_month' OR effectivity_month IS NOT NULL",
            'lcp_non_configured_month_chk' => "effectivity_basis = 'configured_month' OR effectivity_month IS NULL",
            'lcp_annual_proration_chk' => "(accrual_method = 'monthly' AND annual_proration_method IS NULL) OR (accrual_method = 'annual_upfront' AND annual_proration_method IN ('full_grant','remaining_months'))",
            'lcp_credit_amounts_chk' => 'vl_credit_amount >= 0 AND sl_credit_amount >= 0',
            'lcp_carryover_limits_chk' => '(vl_carryover_limit IS NULL OR vl_carryover_limit >= 0) AND (sl_carryover_limit IS NULL OR sl_carryover_limit >= 0)',
            'lcp_vl_carryover_chk' => 'vl_carryover_enabled = 1 OR vl_carryover_limit IS NULL',
            'lcp_sl_carryover_chk' => 'sl_carryover_enabled = 1 OR sl_carryover_limit IS NULL',
        ];
    }
};
