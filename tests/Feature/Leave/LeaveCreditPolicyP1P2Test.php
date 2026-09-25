<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class LeaveCreditPolicyP1P2Test extends TestCase
{
    /** @var array<int, object> */
    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit P1/P2 tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createLegacyFixture();
        $this->applyMigrations();
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }
        parent::tearDown();
    }

    public function test_fresh_schema_has_required_tables_constraints_and_signed_legacy_foreign_keys(): void
    {
        foreach ([
            'leave_credit_policies',
            'leave_credit_policy_settings',
            'employee_leave_credit_policy_assignments',
            'leave_credit_year_snapshots',
            'leave_credit_adjustments',
        ] as $table) {
            self::assertTrue(Schema::hasTable($table), $table);
        }

        self::assertSame('int(11)', strtolower((string) DB::selectOne("SHOW COLUMNS FROM employee WHERE Field='id'")->Type));
        self::assertSame('int(11)', strtolower((string) DB::selectOne("SHOW COLUMNS FROM leave_credit_year_snapshots WHERE Field='employee_id'")->Type));
        self::assertSame('int(11)', strtolower((string) DB::selectOne("SHOW COLUMNS FROM leave_credit_policies WHERE Field='created_by'")->Type));
        self::assertSame(0, DB::table('leave_credit_policy_settings')->count());
        self::assertSame(0, DB::table('leave_credit_policies')->count());

        self::assertConstraint('lcp_accrual_method_chk', 'CHECK');
        self::assertConstraint('lcps_singleton_chk', 'CHECK');
        self::assertConstraint('elcpa_effective_year_chk', 'CHECK');
        self::assertConstraint('lcys_source_chk', 'CHECK');
        self::assertConstraint('lca_nonzero_amount_chk', 'CHECK');
        self::assertConstraint('lcys_employee_fk', 'FOREIGN KEY');
        self::assertConstraint('lca_reverses_fk', 'FOREIGN KEY');

        $permissions = DB::table('permissions')
            ->whereIn('name', $this->policyPermissionNames())
            ->orderBy('name')
            ->pluck('permission_context', 'name')
            ->all();
        $expectedPermissions = array_fill_keys($this->policyPermissionNames(), 'admin');
        ksort($expectedPermissions);
        self::assertSame($expectedPermissions, $permissions);
    }

    public function test_rollback_before_use_and_reapply_are_safe(): void
    {
        $this->rollbackMigrations();

        self::assertTrue(Schema::hasTable('employee'));
        self::assertTrue(Schema::hasTable('emleaverec'));
        self::assertFalse(Schema::hasTable('leave_credit_policies'));
        self::assertSame(0, DB::table('permissions')->whereIn('name', $this->policyPermissionNames())->count());

        $this->applyMigrations();
        self::assertTrue(Schema::hasTable('leave_credit_adjustments'));
        self::assertSame(5, DB::table('permissions')->whereIn('name', $this->policyPermissionNames())->count());
    }

    public function test_retry_repairs_missing_index_foreign_key_and_check_without_dropping_rows(): void
    {
        DB::table('leave_credit_policies')->insert([
            'name' => 'Temporary', 'accrual_method' => 'monthly', 'vl_credit_amount' => 1,
            'sl_credit_amount' => 1, 'effectivity_basis' => 'calendar_year',
            'is_active' => true,
        ]);
        DB::statement('ALTER TABLE leave_credit_policies DROP FOREIGN KEY lcp_updated_by_fk');
        DB::statement('ALTER TABLE leave_credit_policies DROP INDEX lcp_updated_by_idx');
        DB::statement('ALTER TABLE leave_credit_policies DROP CONSTRAINT lcp_accrual_method_chk');

        $this->migration('2026_09_03_000001_create_leave_credit_policies_table.php')->up();

        self::assertSame(1, DB::table('leave_credit_policies')->count());
        self::assertIndex('leave_credit_policies', 'lcp_updated_by_idx');
        self::assertConstraint('lcp_updated_by_fk', 'FOREIGN KEY');
        self::assertConstraint('lcp_accrual_method_chk', 'CHECK');
    }

    public function test_partial_table_retry_reconciles_columns(): void
    {
        $this->rollbackMigrations();
        Schema::create('leave_credit_policies', fn (Blueprint $table) => $table->id());

        $this->applyMigrations();

        self::assertTrue(Schema::hasColumns('leave_credit_policies', [
            'id', 'name', 'description', 'accrual_method', 'vl_credit_amount', 'sl_credit_amount',
            'effectivity_basis', 'effectivity_month', 'annual_proration_method',
            'vl_carryover_enabled', 'vl_carryover_limit', 'sl_carryover_enabled', 'sl_carryover_limit',
            'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at',
        ]));
    }

    public function test_rollback_refuses_live_policy_snapshot_or_adjustment_metadata(): void
    {
        DB::table('leave_credit_policies')->insert([
            'name' => 'Live', 'accrual_method' => 'monthly', 'vl_credit_amount' => 1,
            'sl_credit_amount' => 1, 'effectivity_basis' => 'calendar_year', 'is_active' => true,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('while policy data exists');
        $this->migration('2026_09_03_000001_create_leave_credit_policies_table.php')->down();
    }

    public function test_permission_reconciliation_repairs_context_without_granting_roles(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'view leave credit policies')->value('id');
        DB::table('permissions')->where('id', $permissionId)->update(['permission_context' => 'shared']);
        $this->migration('2026_09_03_000006_add_leave_credit_policy_permissions.php')->up();

        self::assertSame('admin', DB::table('permissions')->where('id', $permissionId)->value('permission_context'));
        self::assertSame(0, DB::table('role_has_permissions')->where('permission_id', $permissionId)->count());
    }

    public function test_dry_run_is_read_only_and_execute_is_idempotent(): void
    {
        $this->employeeWithCredit(1001, 'LC-001', 2026, '2.000', '3.000', '1.250', '1.250', null);
        $before = DB::table('leave_credit_year_snapshots')->count();

        self::assertSame(Command::SUCCESS, Artisan::call('leave-credit:backfill-legacy-snapshots', ['--dry-run' => true]));
        self::assertSame($before, DB::table('leave_credit_year_snapshots')->count());
        self::assertStringContainsString('eligible:', Artisan::output());

        self::assertSame(Command::SUCCESS, Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]));
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(Command::SUCCESS, Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]));
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->whereNull('policy_id')->whereNull('initialized_at')->count());
    }

    public function test_backfill_maps_null_and_non_null_effectivity_and_preserves_values(): void
    {
        $this->employeeWithCredit(1001, 'LC-001', 2026, '2.000', '3.000', '1.250', '1.250', null);
        $this->employeeWithCredit(1002, 'LC-002', 2026, '0.000', '0.000', '5.000', '5.000', 9);

        Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]);
        $rows = DB::table('leave_credit_year_snapshots')->orderBy('employee_id')->get();

        self::assertSame([1, 9], $rows->pluck('resolved_effectivity_month')->all());
        self::assertSame(['2.000', '0.000'], $rows->pluck('opening_vl')->all());
        self::assertSame(['1.250', '5.000'], $rows->pluck('vl_credit_amount')->all());
        self::assertSame(['configured_month'], $rows->pluck('effectivity_basis')->unique()->values()->all());
        self::assertSame(2, $rows->whereNull('policy_id')->count());
    }

    public function test_backfill_skips_missing_ambiguous_and_conflicting_identity(): void
    {
        DB::table('emleaverec')->insert([
            ['emid' => 9999, 'yrleave' => 2026, 'remvleave' => 1, 'remsleave' => 1, 'vacleave' => 1, 'sickleave' => 1, 'montheffect' => 1],
        ]);
        $this->employeeWithCredit(1001, 'LC-001', 2026, '1.000', '1.000', '1.000', '1.000', 1);
        DB::table('employee')->insert([
            ['dtrid' => 1002, 'ecode' => 'LC-002', 'fname' => 'Ambiguous', 'lname' => 'One'],
            ['dtrid' => 1002, 'ecode' => 'LC-003', 'fname' => 'Ambiguous', 'lname' => 'Two'],
        ]);
        DB::table('emleaverec')->insert([
            'emid' => 1002, 'yrleave' => 2026, 'remvleave' => 1, 'remsleave' => 1,
            'vacleave' => 1, 'sickleave' => 1, 'montheffect' => 1,
        ]);

        self::assertSame(Command::SUCCESS, Artisan::call('leave-credit:backfill-legacy-snapshots', ['--dry-run' => true]));
        $output = Artisan::output();
        self::assertStringContainsString('ambiguous:', $output);
        self::assertStringContainsString('skipped:', $output);

        Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]);
        $snapshot = DB::table('leave_credit_year_snapshots')->first();
        DB::table('leave_credit_year_snapshots')->where('id', $snapshot->id)->update(['opening_vl' => '9.000']);
        self::assertSame(Command::SUCCESS, Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]));
        self::assertSame('9.000', DB::table('leave_credit_year_snapshots')->where('id', $snapshot->id)->value('opening_vl'));
    }

    public function test_legacy_balance_is_identical_before_and_after_snapshot_backfill(): void
    {
        $employee = $this->employeeWithCredit(1001, 'LC-001', 2026, '2.000', '3.000', '1.250', '1.250', null);
        $service = app(LeaveCreditBalanceService::class);
        $before = $service->calculate($employee, 2026, '2026-03-31');

        Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]);
        $after = $service->calculate($employee->fresh(), 2026, '2026-03-31');

        foreach ([
            'opening_vl', 'opening_sl', 'earned_months', 'monthly_accrual_vl', 'monthly_accrual_sl',
            'accrued_vl', 'accrued_sl', 'earned_vl', 'earned_sl', 'consumed_vl', 'consumed_sl',
            'reserved_vl', 'reserved_sl', 'remaining_vl', 'remaining_sl', 'available_vl', 'available_sl',
            'remaining_leave_value',
        ] as $field) {
            self::assertSame($before[$field], $after[$field], $field);
        }
        self::assertSame('legacy', $after['snapshot_source']);
    }

    public function test_legacy_parity_covers_zero_rates_five_rates_null_effectivity_and_september(): void
    {
        $cases = [
            ['LC-010', '0.000', '0.000', '0.000', '0.000', 1, '2026-06-01'],
            ['LC-011', '0.000', '0.000', '5.000', '5.000', 1, '2026-06-01'],
            ['LC-012', '2.000', '3.000', '1.250', '1.250', null, '2026-03-01'],
            ['LC-013', '1.000', '2.000', '0.500', '0.250', 9, '2026-09-01'],
        ];
        $service = app(LeaveCreditBalanceService::class);
        $before = [];
        foreach ($cases as [$code, $openingVl, $openingSl, $monthlyVl, $monthlySl, $month, $asOf]) {
            $employee = $this->employeeWithCredit(1010 + count($before), $code, 2026, $openingVl, $openingSl, $monthlyVl, $monthlySl, $month);
            $before[$code] = [$employee, $asOf, $service->calculate($employee, 2026, $asOf)];
        }

        Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]);
        foreach ($before as $code => [$employee, $asOf, $balance]) {
            $after = $service->calculate($employee->fresh(), 2026, $asOf);
            foreach (['opening_vl', 'opening_sl', 'earned_months', 'accrued_vl', 'accrued_sl', 'earned_vl', 'earned_sl', 'consumed_vl', 'consumed_sl', 'reserved_vl', 'reserved_sl', 'remaining_vl', 'remaining_sl', 'available_vl', 'available_sl', 'remaining_leave_value'] as $field) {
                self::assertSame($balance[$field], $after[$field], $code.' '.$field);
            }
        }
    }

    public function test_snapshot_monthly_adjustments_are_effective_by_date_and_leave_flows_remain_authoritative(): void
    {
        $employee = $this->employeeWithCredit(1001, 'LC-001', 2026, '2.000', '3.000', '1.000', '1.000', 1);
        Artisan::call('leave-credit:backfill-legacy-snapshots', ['--execute' => true]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->value('id');
        DB::table('leave_credit_adjustments')->insert([
            ['snapshot_id' => $snapshotId, 'effective_date' => '2026-02-01', 'vl_amount' => '0.125', 'sl_amount' => '-0.250', 'reason' => 'test', 'created_at' => now()],
            ['snapshot_id' => $snapshotId, 'effective_date' => '2026-12-01', 'vl_amount' => '5.000', 'sl_amount' => '5.000', 'reason' => 'future', 'created_at' => now()],
        ]);
        DB::table('leaveconsume')->insert(['leavefile' => 1, 'dateeffect' => '2026-02-15', 'emid' => $employee->id, 'vl' => '0.500', 'sl' => '0.000']);
        DB::table('leavefile')->insert(['id' => 2, 'emid' => $employee->id, 'filingdate' => '2026-02-20', 'dincfdate' => '2026-08-01', 'vlnoday' => '0.500', 'slnoday' => '0.000', 'apprec' => 0, 'hrrev' => 0]);

        $balance = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-03-01');

        self::assertSame('0.125', number_format($balance['adjustment_vl'], 3, '.', ''));
        self::assertSame('-0.250', number_format($balance['adjustment_sl'], 3, '.', ''));
        self::assertSame(4.625, $balance['remaining_vl']);
        self::assertSame(5.75, $balance['remaining_sl']);
        self::assertSame(0.5, $balance['reserved_vl']);
        self::assertSame(4.125, $balance['available_vl']);
    }

    public function test_annual_upfront_snapshot_calculation_is_supported_without_creating_a_default(): void
    {
        $employee = $this->employeeWithCredit(1001, 'LC-001', 2026, '0.000', '0.000', '0.000', '0.000', 9);
        $creditId = DB::table('emleaverec')->where('emid', $employee->dtrid)->value('id');
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id, 'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode, 'credit_year' => 2026, 'policy_name_snapshot' => 'Annual Foundation',
            'source' => 'policy', 'accrual_method' => 'annual_upfront', 'vl_credit_amount' => '12.000', 'sl_credit_amount' => '12.000',
            'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 9, 'annual_proration_method' => 'full_grant',
            'calculated_annual_grant_vl' => '12.000', 'calculated_annual_grant_sl' => '12.000', 'opening_vl' => '0.000', 'opening_sl' => '0.000',
        ]);

        $service = app(LeaveCreditBalanceService::class);
        self::assertSame(0.0, $service->calculate($employee, 2026, '2026-08-31')['earned_vl']);
        self::assertSame(12.0, $service->calculate($employee, 2026, '2026-09-01')['earned_vl']);
        self::assertSame(0, DB::table('leave_credit_policy_settings')->count());
    }

    /** @return array<int, string> */
    private function policyPermissionNames(): array
    {
        return [
            'view leave credit policies', 'manage leave credit policies', 'assign leave credit policy',
            'initialize leave credits', 'adjust leave credits',
        ];
    }

    private function employeeWithCredit(int $dtrId, string $code, int $year, string $openingVl, string $openingSl, string $monthlyVl, string $monthlySl, ?int $month): EmployeeModel
    {
        $employee = EmployeeModel::query()->create(['dtrid' => $dtrId, 'ecode' => $code, 'fname' => 'Leave', 'lname' => 'Tester']);
        DB::table('emleaverec')->insert([
            'emid' => $dtrId, 'yrleave' => $year, 'remvleave' => $openingVl, 'remsleave' => $openingSl,
            'vacleave' => $monthlyVl, 'sickleave' => $monthlySl, 'montheffect' => $month,
        ]);
        return $employee;
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function applyMigrations(): void
    {
        $this->migrations = array_map(fn (string $file): object => $this->migration($file), [
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
        ]);
        foreach ($this->migrations as $migration) {
            $migration->up();
        }
    }

    private function rollbackMigrations(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }
        $this->migrations = [];
    }

    private function assertConstraint(string $name, string $type): void
    {
        self::assertSame(1, DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('CONSTRAINT_NAME', $name)
            ->where('CONSTRAINT_TYPE', $type)
            ->count(), $name);
    }

    private function assertIndex(string $table, string $name): void
    {
        self::assertSame(1, DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)
            ->where('INDEX_NAME', $name)
            ->distinct()
            ->count('INDEX_NAME'), $name);
    }

    private function createLegacyFixture(): void
    {
        Schema::create('employee', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('dtrid')->nullable(), $table->string('ecode', 20)->nullable(), $table->string('fname')->nullable(), $table->string('lname')->nullable()]);
        Schema::create('muser', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('emleaverec', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('yrleave'), $table->decimal('remvleave', 11, 3), $table->decimal('remsleave', 11, 3), $table->decimal('vacleave', 11, 3), $table->decimal('sickleave', 11, 3), $table->integer('montheffect')->nullable()]);
        Schema::create('leavefile', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->date('filingdate')->nullable(), $table->date('dincfdate')->nullable(), $table->decimal('vlnoday', 11, 3)->default(0), $table->decimal('slnoday', 11, 3)->default(0), $table->integer('apprec')->nullable(), $table->integer('hrrev')->nullable()]);
        Schema::create('leaveconsume', fn (Blueprint $table) => [$table->integer('int')->autoIncrement()->primary(), $table->integer('leavefile')->nullable(), $table->integer('emid'), $table->date('dateeffect')->nullable(), $table->decimal('vl', 11, 3)->default(0), $table->decimal('sl', 11, 3)->default(0)]);
        Schema::create('permissions', fn (Blueprint $table) => [$table->id(), $table->string('name'), $table->string('guard_name'), $table->string('permission_context', 16), $table->string('fname')->nullable(), $table->string('sub_name')->nullable(), $table->string('group')->nullable(), $table->string('sub_group')->nullable(), $table->timestamps(), $table->unique(['name', 'guard_name'])]);
        Schema::create('roles', fn (Blueprint $table) => $table->id());
        Schema::create('role_has_permissions', fn (Blueprint $table) => [$table->unsignedBigInteger('permission_id'), $table->unsignedBigInteger('role_id')]);
        Schema::create('model_has_permissions', fn (Blueprint $table) => [$table->unsignedBigInteger('permission_id'), $table->unsignedBigInteger('model_id')]);
        Schema::create('salarygrade', fn (Blueprint $table) => [$table->integer('id')->primary(), $table->decimal('dayamt', 12, 2)->default(0)]);
        Schema::create('emsalary', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('salid')->nullable()]);
    }
}
