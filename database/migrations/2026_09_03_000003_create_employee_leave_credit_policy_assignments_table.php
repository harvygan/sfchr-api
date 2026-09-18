<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'employee_leave_credit_policy_assignments';

    public function up(): void
    {
        LeaveCreditSchema::requireTables(['employee', 'muser', 'leave_credit_policies']);
        LeaveCreditSchema::ensureTable(self::TABLE);

        $this->column('id', fn (Blueprint $table): mixed => $table->id(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
            'primary' => true, 'auto_increment' => true,
        ]);
        $this->column('employee_id', fn (Blueprint $table): mixed => $table->integer('employee_id'), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => false,
        ]);
        $this->column('policy_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('policy_id'), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => false,
        ]);
        $this->column('effective_from_year', fn (Blueprint $table): mixed => $table->unsignedSmallInteger('effective_from_year'), [
            'data_type' => 'smallint', 'unsigned' => true, 'nullable' => false,
        ]);
        $this->column('assigned_by', fn (Blueprint $table): mixed => $table->integer('assigned_by')->nullable(), [
            'data_type' => 'int', 'unsigned' => false, 'nullable' => true,
        ]);
        $this->column('assigned_at', fn (Blueprint $table): mixed => $table->dateTime('assigned_at'), [
            'data_type' => 'datetime', 'nullable' => false,
        ]);
        $this->column('created_at', fn (Blueprint $table): mixed => $table->timestamp('created_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);
        $this->column('updated_at', fn (Blueprint $table): mixed => $table->timestamp('updated_at')->nullable(), [
            'data_type' => 'timestamp', 'nullable' => true,
        ]);

        LeaveCreditSchema::ensureIndex(self::TABLE, 'elcpa_employee_unique', ['employee_id'], true);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'elcpa_policy_year_idx', ['policy_id', 'effective_from_year']);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'elcpa_assigned_by_idx', ['assigned_by']);
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'elcpa_employee_fk', 'employee_id', 'employee', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'elcpa_policy_fk', 'policy_id', 'leave_credit_policies', 'id', 'RESTRICT');
        LeaveCreditSchema::ensureForeignKey(self::TABLE, 'elcpa_assigned_by_fk', 'assigned_by', 'muser', 'id', 'SET NULL');
        LeaveCreditSchema::ensureCheck(self::TABLE, 'elcpa_effective_year_chk', 'effective_from_year BETWEEN 2000 AND 2100');
    }

    public function down(): void
    {
        LeaveCreditSchema::assertUnused(self::TABLE, 'Cannot roll back employee_leave_credit_policy_assignments while assignments exist.');
        LeaveCreditSchema::dropCheckIfExists(self::TABLE, 'elcpa_effective_year_chk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'elcpa_assigned_by_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'elcpa_policy_fk');
        LeaveCreditSchema::dropForeignKeyIfExists(self::TABLE, 'elcpa_employee_fk');
        Schema::dropIfExists(self::TABLE);
    }

    /** @param callable $definition */
    private function column(string $name, callable $definition, array $expected): void
    {
        LeaveCreditSchema::ensureColumn(self::TABLE, $name, $definition, $expected);
    }
};
