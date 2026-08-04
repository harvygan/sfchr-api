<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addChargeColumns();
        $this->addScheduleColumns();
        $this->addDeductionColumns();
        $this->addAdditionalRequestTable();
        $this->addPermissions();
        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_advance_additional_deduction_requests')) {
            Schema::drop('cash_advance_additional_deduction_requests');
        }

        if (Schema::hasTable('employee_account_charge_deductions')) {
            foreach (['eac_deduction_schedule_run_unique', 'eac_deduction_run_unique'] as $index) $this->dropIndexIfExists('employee_account_charge_deductions', $index);
            Schema::table('employee_account_charge_deductions', function (Blueprint $table) {
                foreach (['payroll_run_key', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to'] as $column) {
                    if (Schema::hasColumn('employee_account_charge_deductions', $column)) $table->dropColumn($column);
                }
            });
        }

        if (Schema::hasTable('employee_account_charge_schedules')) {
            foreach (['eac_schedule_installment_unique', 'eac_schedule_run_unique', 'eac_sched_coverage_idx'] as $index) {
                $this->dropIndexIfExists('employee_account_charge_schedules', $index);
            }
            Schema::table('employee_account_charge_schedules', function (Blueprint $table) {
                foreach (['payroll_run_key', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'normal_amount', 'carryover_before', 'skip_reason', 'scheduled_deduction_date', 'installment_sequence'] as $column) {
                    if (Schema::hasColumn('employee_account_charge_schedules', $column)) $table->dropColumn($column);
                }
            });
        }

        if (Schema::hasTable('employee_account_charges')) {
            foreach (['eac_start_date_idx', 'eac_schedule_mode_idx'] as $index) $this->dropIndexIfExists('employee_account_charges', $index);
            Schema::table('employee_account_charges', function (Blueprint $table) {
                foreach (['amortization_basis', 'start_deduction_date', 'schedule_mode', 'successful_deduction_count', 'skipped_payroll_count', 'additional_recurring_deduction', 'additional_deduction_effective_date', 'carryover_amount', 'last_successful_deduction_date', 'deduction_interval_days'] as $column) {
                    if (Schema::hasColumn('employee_account_charges', $column)) $table->dropColumn($column);
                }
            });
        }

        DB::table('permissions')->whereIn('name', array_column($this->permissions(), 'name'))->where('guard_name', 'web')->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function addChargeColumns(): void
    {
        if (!Schema::hasTable('employee_account_charges')) return;
        Schema::table('employee_account_charges', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_account_charges', 'amortization_basis')) $table->string('amortization_basis', 30)->nullable();
            if (!Schema::hasColumn('employee_account_charges', 'start_deduction_date')) $table->date('start_deduction_date')->nullable();
            if (!Schema::hasColumn('employee_account_charges', 'deduction_interval_days')) $table->unsignedSmallInteger('deduction_interval_days')->nullable();
            if (!Schema::hasColumn('employee_account_charges', 'schedule_mode')) $table->string('schedule_mode', 30)->default('legacy_fixed');
            if (!Schema::hasColumn('employee_account_charges', 'successful_deduction_count')) $table->unsignedInteger('successful_deduction_count')->default(0);
            if (!Schema::hasColumn('employee_account_charges', 'skipped_payroll_count')) $table->unsignedInteger('skipped_payroll_count')->default(0);
            if (!Schema::hasColumn('employee_account_charges', 'additional_recurring_deduction')) $table->decimal('additional_recurring_deduction', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charges', 'additional_deduction_effective_date')) $table->date('additional_deduction_effective_date')->nullable();
            if (!Schema::hasColumn('employee_account_charges', 'carryover_amount')) $table->decimal('carryover_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charges', 'last_successful_deduction_date')) $table->date('last_successful_deduction_date')->nullable();
        });
        $this->addIndexIfMissing('employee_account_charges', 'eac_start_date_idx', ['start_deduction_date']);
        $this->addIndexIfMissing('employee_account_charges', 'eac_schedule_mode_idx', ['schedule_mode']);
    }

    private function addScheduleColumns(): void
    {
        if (!Schema::hasTable('employee_account_charge_schedules')) return;
        Schema::table('employee_account_charge_schedules', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_account_charge_schedules', 'installment_sequence')) $table->unsignedInteger('installment_sequence')->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'scheduled_deduction_date')) $table->date('scheduled_deduction_date')->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'payroll_run_key')) $table->string('payroll_run_key', 180)->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'payroll_coverage_type')) $table->string('payroll_coverage_type', 30)->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'payroll_coverage_from')) $table->date('payroll_coverage_from')->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'payroll_coverage_to')) $table->date('payroll_coverage_to')->nullable();
            if (!Schema::hasColumn('employee_account_charge_schedules', 'normal_amount')) $table->decimal('normal_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_schedules', 'carryover_before')) $table->decimal('carryover_before', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_schedules', 'skip_reason')) $table->string('skip_reason', 40)->nullable();
        });
        // Projected rows are date/sequence based; payroll_period is only a
        // legacy field and must be nullable for projected rows.
        DB::statement('ALTER TABLE employee_account_charge_schedules MODIFY payroll_period TINYINT UNSIGNED NULL');

        // The old unique key was cutoff-oriented. Remove it only when its exact
        // or equivalent column set is actually present.
        $this->dropEquivalentIndex('employee_account_charge_schedules', ['employee_account_charge_id', 'payroll_month', 'payroll_year', 'payroll_period']);
        $this->dropIndexIfExists('employee_account_charge_schedules', 'eac_schedule_run_unique');
        $this->addIndexIfMissing('employee_account_charge_schedules', 'eac_schedule_installment_unique', ['employee_account_charge_id', 'installment_sequence'], true);
        $this->addIndexIfMissing('employee_account_charge_schedules', 'eac_sched_coverage_idx', ['payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to']);
    }

    private function addDeductionColumns(): void
    {
        if (!Schema::hasTable('employee_account_charge_deductions')) return;
        Schema::table('employee_account_charge_deductions', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_account_charge_deductions', 'payroll_run_key')) $table->string('payroll_run_key', 180)->nullable();
            if (!Schema::hasColumn('employee_account_charge_deductions', 'payroll_coverage_type')) $table->string('payroll_coverage_type', 30)->nullable();
            if (!Schema::hasColumn('employee_account_charge_deductions', 'payroll_coverage_from')) $table->date('payroll_coverage_from')->nullable();
            if (!Schema::hasColumn('employee_account_charge_deductions', 'payroll_coverage_to')) $table->date('payroll_coverage_to')->nullable();
        });
        $this->dropEquivalentIndex('employee_account_charge_deductions', ['employee_account_charge_id', 'payroll_month', 'payroll_year', 'payroll_period']);
            foreach (['eac_deduction_schedule_run_unique', 'eac_deduction_run_unique'] as $index) $this->dropIndexIfExists('employee_account_charge_deductions', $index);
        $this->addIndexIfMissing('employee_account_charge_deductions', 'eac_deduction_schedule_run_unique', ['employee_account_charge_id', 'employee_account_charge_schedule_id', 'payroll_run_key'], true);
    }

    private function addAdditionalRequestTable(): void
    {
        $tableName = 'cash_advance_additional_deduction_requests';

        if (!Schema::hasTable($tableName)) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_account_charge_id');
                $table->unsignedInteger('employee_id');
                $table->decimal('requested_amount', 12, 2);
                $table->decimal('approved_amount', 12, 2)->nullable();
                $table->date('requested_effective_date');
                $table->boolean('authorization_confirmed')->default(false);
                $table->text('employee_reason')->nullable();
                $table->string('status', 30)->default('pending');
                $table->text('rejection_reason')->nullable();
                $table->unsignedInteger('reviewed_by_user_id')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->timestamps();
            });
        }

        // MariaDB limits identifiers to 64 characters. Explicit short names
        // also let this migration safely repair a table left by a failed run.
        $this->addIndexIfMissing($tableName, 'ca_add_req_charge_idx', ['employee_account_charge_id']);
        $this->addIndexIfMissing($tableName, 'ca_add_req_employee_idx', ['employee_id']);
        $this->addIndexIfMissing($tableName, 'ca_add_req_status_idx', ['status']);
        $this->addIndexIfMissing($tableName, 'ca_add_req_reviewer_idx', ['reviewed_by_user_id']);
        $this->addIndexIfMissing($tableName, 'ca_add_req_emp_status_idx', ['employee_id', 'status']);
        $this->addForeignKeyIfMissing(
            $tableName,
            'employee_account_charge_id',
            'employee_account_charges',
            'id',
            'ca_add_req_charge_fk'
        );
    }

    private function addPermissions(): void
    {
        foreach ($this->permissions() as $permission) {
            DB::table('permissions')->updateOrInsert(['name' => $permission['name'], 'guard_name' => 'web'], array_merge($permission, ['created_at' => now(), 'updated_at' => now()]));
        }
    }

    private function permissions(): array
    {
        return [
            ['name' => 'employee cash advance additional deduction request', 'fname' => 'Request Additional Vale Deduction', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'transaction cash advance additional deduction approve', 'fname' => 'Approve Additional Vale Deduction', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'transaction cash advance additional deduction reject', 'fname' => 'Reject Additional Vale Deduction', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
        ];
    }

    private function indexes(string $table): array
    {
        $rows = DB::select('SHOW INDEX FROM `' . str_replace('`', '``', $table) . '`');
        $indexes = [];
        foreach ($rows as $row) $indexes[$row->Key_name][(int) $row->Seq_in_index] = $row->Column_name;
        foreach ($indexes as &$columns) ksort($columns);
        return $indexes;
    }

    private function addIndexIfMissing(string $table, string $name, array $columns, bool $unique = false): void
    {
        foreach ($this->indexes($table) as $existingName => $existingColumns) {
            if ($existingName === $name || array_values($existingColumns) === $columns) return;
        }
        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name, $unique) {
            $unique ? $blueprint->unique($columns, $name) : $blueprint->index($columns, $name);
        });
    }

    private function dropEquivalentIndex(string $table, array $columns): void
    {
        foreach ($this->indexes($table) as $name => $existingColumns) {
            if ($name !== 'PRIMARY' && array_values($existingColumns) === $columns) {
                $this->dropIndexIfExists($table, $name);
                return;
            }
        }
    }

    private function dropIndexIfExists(string $table, string $name): void
    {
        if (!array_key_exists($name, $this->indexes($table))) return;
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
    }

    private function addForeignKeyIfMissing(
        string $table,
        string $column,
        string $referencedTable,
        string $referencedColumn,
        string $name
    ): void {
        $exists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->where('REFERENCED_TABLE_NAME', $referencedTable)
            ->where('REFERENCED_COLUMN_NAME', $referencedColumn)
            ->exists();

        if ($exists) return;

        Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable, $referencedColumn, $name) {
            $blueprint->foreign($column, $name)
                ->references($referencedColumn)
                ->on($referencedTable)
                ->cascadeOnDelete();
        });
    }
};
