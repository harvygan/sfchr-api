<?php

declare(strict_types=1);

namespace Tests\Feature\DepartmentApprover;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class ApproverSetupMigrationTest extends TestCase
{
    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') $this->markTestSkipped('Approver Setup migration tests require disposable MariaDB.');
        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('permissions', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->string('permission_context', 16), $t->string('fname')->nullable(), $t->string('sub_name')->nullable(), $t->string('group')->nullable(), $t->string('sub_group')->nullable(), $t->timestamps(), $t->unique(['name','guard_name'])]);
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK (permission_context IN ('admin','employee','shared'))");
        Schema::create('combranch', fn (Blueprint $t) => $t->integer('id')->primary());
        Schema::create('comoffice', fn (Blueprint $t) => [$t->integer('id')->primary(), $t->integer('headid')->nullable(), $t->unsignedBigInteger('department_head_employee_id')->nullable(), $t->unsignedBigInteger('substitute_head_employee_id')->nullable()]);
        Schema::create('employee', fn (Blueprint $t) => $t->integer('id')->primary());
        Schema::create('muser', fn (Blueprint $t) => $t->integer('id')->primary());
        DB::table('combranch')->insert(['id' => 1]); DB::table('comoffice')->insert(['id' => 2, 'headid' => 99, 'department_head_employee_id' => null, 'substitute_head_employee_id' => null]); DB::table('employee')->insert([['id' => 3], ['id' => 4]]); DB::table('muser')->insert(['id' => 5]);
        $this->migration = require database_path('migrations/2026_08_30_000002_create_department_approver_assignments.php');
        $this->migration->up();
    }

    public function test_apply_creates_scoped_assignment_audit_and_admin_permissions(): void
    {
        self::assertTrue(Schema::hasTable('department_approver_assignments'));
        self::assertTrue(Schema::hasTable('department_approver_reassignments'));
        self::assertSame(['manage approver setup' => 'admin', 'view approver setup' => 'admin'], DB::table('permissions')->orderBy('name')->pluck('permission_context', 'name')->all());
        self::assertSame('int(11)', DB::selectOne("SHOW COLUMNS FROM department_approver_assignments WHERE Field='approver_employee_id'")->Type);
        self::assertSame(99, (int) DB::table('comoffice')->value('headid'));
    }

    public function test_constraints_reject_invalid_priority_dates_and_foreign_keys(): void
    {
        DB::table('department_approver_assignments')->insert(['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 1, 'effective_from' => '2026-08-01', 'created_at' => now(), 'updated_at' => now()]);
        self::assertSame(1, DB::table('department_approver_assignments')->count());
        foreach ([
            ['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 0, 'effective_from' => '2026-08-01'],
            ['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 2, 'effective_from' => '2026-08-02', 'effective_to' => '2026-08-01'],
            ['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 999, 'priority' => 2, 'effective_from' => '2026-08-01'],
        ] as $invalid) {
            try { DB::table('department_approver_assignments')->insert($invalid + ['created_at' => now(), 'updated_at' => now()]); self::fail('Invalid assignment accepted.'); } catch (\Illuminate\Database\QueryException) { self::assertTrue(true); }
        }
    }

    public function test_rollback_and_reapply_preserve_legacy_department_fields(): void
    {
        $this->migration->down();
        self::assertFalse(Schema::hasTable('department_approver_assignments'));
        self::assertTrue(Schema::hasColumns('comoffice', ['headid', 'department_head_employee_id', 'substitute_head_employee_id']));
        self::assertSame(99, (int) DB::table('comoffice')->value('headid'));
        self::assertSame(0, DB::table('permissions')->whereIn('name', ['view approver setup', 'manage approver setup'])->count());
        $this->migration->up();
        self::assertTrue(Schema::hasTable('department_approver_assignments'));
        self::assertSame(2, DB::table('permissions')->whereIn('name', ['view approver setup', 'manage approver setup'])->count());
    }

    public function test_retry_reconciles_assignment_table_only_partial_state(): void
    {
        $this->migration->down();
        Schema::create('department_approver_assignments', fn (Blueprint $table) => [
            $table->id(), $table->integer('branch_id'), $table->integer('department_id'),
            $table->integer('approver_employee_id'), $table->unsignedSmallInteger('priority'),
            $table->date('effective_from'), $table->date('effective_to')->nullable(),
            $table->timestamp('deactivated_at')->nullable(), $table->integer('created_by_user_id')->nullable(),
            $table->integer('updated_by_user_id')->nullable(), $table->timestamps(),
        ]);
        DB::table('department_approver_assignments')->insert(['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 1, 'effective_from' => '2026-08-01']);

        $this->migration->up();

        self::assertTrue(Schema::hasColumns('department_approver_assignments', ['approver_employee_id', 'priority', 'effective_from', 'deactivated_at']));
        self::assertTrue(Schema::hasTable('department_approver_reassignments'));
        self::assertSame(1, DB::table('department_approver_assignments')->count());
    }

    public function test_retry_reconciles_a_table_left_with_only_its_primary_key(): void
    {
        $this->migration->down();
        Schema::create('department_approver_assignments', fn (Blueprint $table) => $table->id());

        $this->migration->up();

        self::assertTrue(Schema::hasColumns('department_approver_assignments', [
            'id', 'branch_id', 'department_id', 'approver_employee_id', 'priority',
            'effective_from', 'effective_to', 'deactivated_at', 'created_by_user_id',
            'updated_by_user_id', 'created_at', 'updated_at',
        ]));
        self::assertTrue(Schema::hasTable('department_approver_reassignments'));
        self::assertSame(2, DB::table('permissions')->whereIn('name', ['view approver setup', 'manage approver setup'])->count());
    }

    public function test_retry_reconciles_missing_index_and_check_without_losing_rows(): void
    {
        DB::statement('ALTER TABLE department_approver_assignments DROP INDEX daa_deactivated_idx');
        DB::statement('ALTER TABLE department_approver_assignments DROP CONSTRAINT daa_dates_chk');
        DB::table('department_approver_assignments')->insert(['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 1, 'effective_from' => '2026-08-01']);

        $this->migration->up();

        self::assertSame(1, DB::table('department_approver_assignments')->count());
        self::assertSame(1, DB::table('information_schema.STATISTICS')->whereRaw('TABLE_SCHEMA = DATABASE()')->where('TABLE_NAME', 'department_approver_assignments')->where('INDEX_NAME', 'daa_deactivated_idx')->distinct()->count('INDEX_NAME'));
        self::assertSame(1, DB::table('information_schema.TABLE_CONSTRAINTS')->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')->where('TABLE_NAME', 'department_approver_assignments')->where('CONSTRAINT_NAME', 'daa_dates_chk')->count());
    }

    public function test_retry_reconciles_missing_foreign_keys_without_losing_rows(): void
    {
        DB::table('department_approver_assignments')->insert(['branch_id' => 1, 'department_id' => 2, 'approver_employee_id' => 3, 'priority' => 1, 'effective_from' => '2026-08-01']);
        DB::statement('ALTER TABLE department_approver_assignments DROP FOREIGN KEY daa_employee_fk');
        DB::statement('ALTER TABLE department_approver_reassignments DROP FOREIGN KEY dar_new_employee_fk');

        $this->migration->up();

        self::assertSame(1, DB::table('department_approver_assignments')->count());
        foreach ([
            ['department_approver_assignments', 'daa_employee_fk'],
            ['department_approver_reassignments', 'dar_new_employee_fk'],
        ] as [$tableName, $constraintName]) {
            self::assertTrue(DB::table('information_schema.TABLE_CONSTRAINTS')
                ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
                ->where('TABLE_NAME', $tableName)
                ->where('CONSTRAINT_NAME', $constraintName)
                ->exists(), $constraintName.' was not restored.');
        }
    }

    public function test_retry_reconciles_missing_permissions_independently(): void
    {
        DB::table('permissions')->where('name', 'manage approver setup')->delete();
        DB::table('permissions')->where('name', 'view approver setup')->update(['permission_context' => 'shared']);

        $this->migration->up();

        self::assertSame(['manage approver setup' => 'admin', 'view approver setup' => 'admin'], DB::table('permissions')->whereIn('name', ['view approver setup', 'manage approver setup'])->orderBy('name')->pluck('permission_context', 'name')->all());
    }

    public function test_existing_phase_one_to_four_and_workflow_rows_survive_apply_rollback_reapply(): void
    {
        $this->migration->down();
        DB::table('permissions')->insert(['name' => 'existing payroll permission', 'guard_name' => 'web', 'permission_context' => 'admin', 'fname' => 'Payroll', 'sub_name' => 'Existing', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([
            'leavefile' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '0.00'],
            'obtime' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '0.00'],
            'travel_passes' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '0.00'],
            'ovtimereq' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '0.00'],
            'employee_retention_requests' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '500.00'],
            'employee_retention_withdrawal_requests' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '100.00'],
            'cash_advances' => ['owner_id' => 3, 'status' => 'pending', 'amount' => '500.00'],
            'government_loans' => ['owner_id' => 3, 'status' => 'active', 'amount' => '24000.00'],
            'government_loan_schedules' => ['owner_id' => 3, 'status' => 'scheduled', 'amount' => '500.00'],
            'government_loan_transactions' => ['owner_id' => 3, 'status' => 'effective', 'amount' => '500.00'],
            'payroll_deduction_policies' => ['owner_id' => 3, 'status' => 'enabled', 'amount' => '500.00'],
            'payroll_deduction_arrears' => ['owner_id' => 3, 'status' => 'open', 'amount' => '500.00'],
            'payrelease' => ['owner_id' => 3, 'status' => 'released', 'amount' => '1500.00'],
        ] as $tableName => $row) {
            Schema::create($tableName, fn (Blueprint $table) => [$table->id(), $table->integer('owner_id'), $table->string('status'), $table->decimal('amount', 14, 2)]);
            DB::table($tableName)->insert($row);
        }
        $baseline = collect(array_keys([
            'leavefile' => 1, 'obtime' => 1, 'travel_passes' => 1, 'ovtimereq' => 1,
            'employee_retention_requests' => 1, 'employee_retention_withdrawal_requests' => 1, 'cash_advances' => 1,
            'government_loans' => 1, 'government_loan_schedules' => 1, 'government_loan_transactions' => 1,
            'payroll_deduction_policies' => 1, 'payroll_deduction_arrears' => 1, 'payrelease' => 1,
        ]))->mapWithKeys(fn (string $tableName) => [$tableName => (array) DB::table($tableName)->first()])->all();

        $this->migration->up();
        foreach ($baseline as $tableName => $row) self::assertSame($row, (array) DB::table($tableName)->first(), $tableName.' changed during apply.');
        self::assertSame(1, DB::table('permissions')->where('name', 'existing payroll permission')->count());

        $this->migration->down();
        foreach ($baseline as $tableName => $row) self::assertSame($row, (array) DB::table($tableName)->first(), $tableName.' changed during rollback.');
        self::assertTrue(Schema::hasColumns('comoffice', ['headid', 'department_head_employee_id', 'substitute_head_employee_id']));

        $this->migration->up();
        foreach ($baseline as $tableName => $row) self::assertSame($row, (array) DB::table($tableName)->first(), $tableName.' changed during reapply.');
        self::assertSame(2, DB::table('permissions')->whereIn('name', ['view approver setup', 'manage approver setup'])->count());
    }
}
