<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\Emleaverec;
use App\Models\LeaveCreditAdjustment;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditYearSnapshot;
use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Throwable;

final class LeaveCreditSilFoundationTest extends TestCase
{
    private const OLD_ADJUSTMENT_CHECK = 'lca_nonzero_amount_chk';
    private const SIL_ADJUSTMENT_CHECK = 'lca_nonzero_amount_sil_chk';

    private int $snapshotId;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('SIL foundation migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createLegacyFixture();
        $this->applyBaseMigrations();
        $this->seedLegacyRows();
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_four_migrations_add_foundation_defaults_without_rewriting_legacy_values(): void
    {
        self::assertSame(LeaveCreditSchema::SIL_CAPABILITY_PRE_SIL, LeaveCreditSchema::silFoundationCapability());
        $before = [
            'policy' => DB::table('leave_credit_policies')->first(),
            'snapshot' => DB::table('leave_credit_year_snapshots')->first(),
            'adjustment' => DB::table('leave_credit_adjustments')->first(),
            'credit' => DB::table('emleaverec')->first(),
        ];

        $this->applySilMigrations();

        self::assertSame(LeaveCreditSchema::SIL_CAPABILITY_FOUNDATION, LeaveCreditSchema::silFoundationCapability());
        self::assertSame($before['policy']->vl_credit_amount, DB::table('leave_credit_policies')->value('vl_credit_amount'));
        self::assertSame($before['policy']->sl_credit_amount, DB::table('leave_credit_policies')->value('sl_credit_amount'));
        self::assertSame('0.000', DB::table('leave_credit_policies')->value('sil_credit_amount'));
        self::assertSame(0, (int) DB::table('leave_credit_policies')->value('sil_carryover_enabled'));
        self::assertNull(DB::table('leave_credit_policies')->value('sil_carryover_limit'));

        $snapshot = DB::table('leave_credit_year_snapshots')->first();
        self::assertSame(1, (int) $snapshot->domain_version);
        self::assertSame($before['snapshot']->opening_vl, $snapshot->opening_vl);
        self::assertSame($before['snapshot']->opening_sl, $snapshot->opening_sl);
        self::assertSame('0.000', $snapshot->sil_credit_amount);
        self::assertSame('0.000', $snapshot->opening_sil);
        self::assertNull($snapshot->calculated_annual_grant_sil);
        self::assertNull($snapshot->sil_carryover_enabled);
        self::assertNull($snapshot->sil_carryover_limit);
        self::assertNull($snapshot->carryover_sil);
        self::assertNull($snapshot->manual_opening_adjustment_sil);

        self::assertSame($before['adjustment']->vl_amount, DB::table('leave_credit_adjustments')->value('vl_amount'));
        self::assertSame($before['adjustment']->sl_amount, DB::table('leave_credit_adjustments')->value('sl_amount'));
        self::assertSame('0.000', DB::table('leave_credit_adjustments')->value('sil_amount'));
        self::assertSame($before['credit']->vacleave, DB::table('emleaverec')->value('vacleave'));
        self::assertSame($before['credit']->sickleave, DB::table('emleaverec')->value('sickleave'));
        self::assertSame('0.000', DB::table('emleaverec')->value('silleave'));
        self::assertSame('0.000', DB::table('emleaverec')->value('remsilleave'));
    }

    public function test_capability_is_incomplete_until_all_four_foundation_migrations_exist(): void
    {
        $this->migration('2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php')->up();

        self::assertSame(LeaveCreditSchema::SIL_CAPABILITY_INCOMPLETE, LeaveCreditSchema::silFoundationCapability());
    }

    public function test_foundation_migrations_fit_a_121_record_migration_repository_shape(): void
    {
        Schema::create('migrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });

        $existing = [];
        for ($index = 1; $index <= 121; $index++) {
            $existing[] = ['migration' => 'frozen_migration_'.$index, 'batch' => 1];
        }
        DB::table('migrations')->insert($existing);
        self::assertSame(121, DB::table('migrations')->count());

        foreach ([
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
        ] as $file) {
            $this->migration($file)->up();
            DB::table('migrations')->insert([
                'migration' => pathinfo($file, PATHINFO_FILENAME),
                'batch' => 2,
            ]);
        }

        self::assertSame(125, DB::table('migrations')->count());
        self::assertSame(LeaveCreditSchema::SIL_CAPABILITY_FOUNDATION, LeaveCreditSchema::silFoundationCapability());
    }

    public function test_models_expose_foundation_fields_without_operational_calculation(): void
    {
        $this->applySilMigrations();

        $policy = LeaveCreditPolicy::query()->firstOrFail();
        self::assertSame('0.000', (string) $policy->sil_credit_amount);
        self::assertFalse($policy->sil_carryover_enabled);
        self::assertNull($policy->sil_carryover_limit);
        $policy->fill(['sil_credit_amount' => '1.125'])->save();
        self::assertSame('1.125', (string) $policy->fresh()->sil_credit_amount);

        $snapshot = LeaveCreditYearSnapshot::query()->firstOrFail();
        self::assertSame(1, $snapshot->domain_version);
        self::assertSame('0.000', (string) $snapshot->sil_credit_amount);
        self::assertSame('0.000', (string) $snapshot->opening_sil);

        $adjustment = LeaveCreditAdjustment::query()->firstOrFail();
        self::assertSame('0.000', (string) $adjustment->sil_amount);

        $credit = Emleaverec::query()->firstOrFail();
        self::assertSame(0.0, $credit->silleave);
        self::assertSame(0.0, $credit->remsilleave);
    }

    public function test_foundation_does_not_add_forced_bucket_or_phase_two_transaction_columns(): void
    {
        $this->applySilMigrations();

        foreach (['leave_credit_policies', 'leave_credit_year_snapshots', 'leave_credit_adjustments', 'emleaverec'] as $table) {
            $columns = array_map('strtolower', Schema::getColumnListing($table));
            self::assertSame([], array_values(array_filter($columns, static fn (string $column): bool => str_contains($column, 'forced'))));
        }

        self::assertFalse(Schema::hasColumn('leavefile', 'silleave'));
        self::assertFalse(Schema::hasColumn('leavehrapp', 'silleave'));
        self::assertFalse(Schema::hasColumn('leaveconsume', 'silleave'));
    }

    public function test_mariadb_foundation_constraints_reject_invalid_policy_and_snapshot_values(): void
    {
        $this->applySilMigrations();

        $this->assertWriteFails(static function (): void {
            DB::table('leave_credit_policies')->where('id', 1)->update(['sil_credit_amount' => '-1.000']);
        });
        $this->assertWriteFails(static function (): void {
            DB::table('leave_credit_policies')->where('id', 1)->update(['sil_carryover_enabled' => 0, 'sil_carryover_limit' => '1.000']);
        });
        $this->assertWriteFails(static function (): void {
            DB::table('leave_credit_year_snapshots')->where('id', 1)->update(['opening_sil' => '-1.000']);
        });
    }

    public function test_adjustment_up_uses_overlapping_constraints_and_allows_sil_only_amount(): void
    {
        $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->up();

        $this->assertConstraintAbsent(self::OLD_ADJUSTMENT_CHECK);
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');

        $this->assertWriteFails(function (): void {
            $this->insertAdjustment('0.000', '0.000', '0.000');
        });
        $this->insertAdjustment('0.000', '0.000', '1.000');

        self::assertSame(1, DB::table('leave_credit_adjustments')->where('sil_amount', '1.000')->count());
    }

    public function test_up_rejects_wrong_new_definition_before_dropping_old_constraint(): void
    {
        $this->addSilAmountColumn();
        $this->addCheck(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0');

        $exception = null;
        try {
            $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->up();
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('Incompatible or missing CHECK constraint', (string) $exception?->getMessage());
        self::assertConstraint(self::OLD_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0');
        self::assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0');
    }

    public function test_up_reconciles_both_constraints_to_sil_only(): void
    {
        $this->addSilAmountColumn();
        $this->addCheck(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');

        $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->up();

        self::assertConstraintAbsent(self::OLD_ADJUSTMENT_CHECK);
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
    }

    public function test_up_reconciles_existing_sil_column_with_old_constraint(): void
    {
        $this->addSilAmountColumn();

        $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->up();

        self::assertConstraintAbsent(self::OLD_ADJUSTMENT_CHECK);
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
    }

    public function test_up_is_safe_to_retry_when_sil_state_is_already_effective(): void
    {
        $migration = $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php');
        $migration->up();
        $migration->up();

        self::assertConstraintAbsent(self::OLD_ADJUSTMENT_CHECK);
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
    }

    public function test_adjustment_down_restores_old_constraint_before_removing_sil_column(): void
    {
        $migration = $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php');
        $migration->up();
        $migration->down();

        self::assertTrue(Schema::hasColumn('leave_credit_adjustments', 'vl_amount'));
        self::assertFalse(Schema::hasColumn('leave_credit_adjustments', 'sil_amount'));
        self::assertConstraint(self::OLD_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0');
        self::assertConstraintAbsent(self::SIL_ADJUSTMENT_CHECK);

        $this->assertWriteFails(function (): void {
            DB::table('leave_credit_adjustments')->insert([
                'snapshot_id' => $this->snapshotId,
                'effective_date' => '2026-09-02',
                'vl_amount' => '0.000',
                'sl_amount' => '0.000',
                'reason' => 'Old invariant check',
            ]);
        });
    }

    public function test_adjustment_down_reconciles_both_constraints_to_old_only(): void
    {
        $this->addSilAmountColumn();
        $this->addCheck(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');

        $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->down();

        self::assertFalse(Schema::hasColumn('leave_credit_adjustments', 'sil_amount'));
        self::assertConstraint(self::OLD_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0');
        self::assertConstraintAbsent(self::SIL_ADJUSTMENT_CHECK);
    }

    public function test_adjustment_down_keeps_sil_state_when_old_constraint_definition_is_wrong(): void
    {
        $this->addSilAmountColumn();
        $this->dropCheck(self::OLD_ADJUSTMENT_CHECK);
        $this->addCheck(self::OLD_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
        $this->addCheck(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');

        $exception = null;
        try {
            $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->down();
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('Incompatible or missing CHECK constraint', (string) $exception?->getMessage());
        self::assertTrue(Schema::hasColumn('leave_credit_adjustments', 'sil_amount'));
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
        $this->assertConstraint(self::OLD_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
    }

    public function test_clean_default_rollback_restores_original_adjustment_invariant(): void
    {
        $this->applySilMigrations();

        $this->migration('2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php')->down();
        $this->migration('2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php')->down();
        $this->migration('2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php')->down();
        $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->down();

        self::assertSame(LeaveCreditSchema::SIL_CAPABILITY_PRE_SIL, LeaveCreditSchema::silFoundationCapability());
        self::assertFalse(Schema::hasColumn('leave_credit_adjustments', 'sil_amount'));
        self::assertConstraint('lca_nonzero_amount_chk', 'vl_amount <> 0 OR sl_amount <> 0');
    }

    public function test_nondefault_policy_configuration_blocks_rollback(): void
    {
        $this->applySilMigrations();
        DB::table('leave_credit_policies')->where('id', 1)->update(['sil_credit_amount' => '1.000']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non-default SIL policy configuration');
        $this->migration('2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php')->down();
    }

    public function test_version_two_snapshot_blocks_rollback(): void
    {
        $this->applySilMigrations();
        DB::table('leave_credit_year_snapshots')->where('id', $this->snapshotId)->update(['domain_version' => 2]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SIL-aware snapshot data');
        $this->migration('2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php')->down();
    }

    public function test_nonzero_sil_adjustment_blocks_rollback(): void
    {
        $this->applySilMigrations();
        DB::table('leave_credit_adjustments')->where('id', 1)->update(['sil_amount' => '1.000']);

        $exception = null;
        try {
            $this->migration('2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php')->down();
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('nonzero SIL adjustments', (string) $exception?->getMessage());
        self::assertTrue(Schema::hasColumn('leave_credit_adjustments', 'sil_amount'));
        $this->assertConstraint(self::SIL_ADJUSTMENT_CHECK, 'vl_amount <> 0 OR sl_amount <> 0 OR sil_amount <> 0');
    }

    public function test_nonzero_sil_compatibility_balance_blocks_rollback(): void
    {
        $this->applySilMigrations();
        DB::table('emleaverec')->where('id', 1)->update(['silleave' => '1.000']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nonzero SIL values');
        $this->migration('2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php')->down();
    }

    private function applyBaseMigrations(): void
    {
        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
        ] as $file) {
            $this->migration($file)->up();
        }
    }

    private function applySilMigrations(): void
    {
        foreach ([
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
        ] as $file) {
            $this->migration($file)->up();
        }
    }

    private function seedLegacyRows(): void
    {
        DB::table('leave_credit_policies')->insert([
            'name' => 'Legacy Policy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.125', 'sl_credit_amount' => '0.625',
            'effectivity_basis' => 'calendar_year', 'is_active' => true,
        ]);
        DB::table('emleaverec')->insert([
            'emid' => 1001, 'yrleave' => 2026, 'remvleave' => '2.000', 'remsleave' => '3.000',
            'vacleave' => '1.125', 'sickleave' => '0.625', 'montheffect' => 1,
        ]);
        $creditId = (int) DB::table('emleaverec')->value('id');
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId, 'employee_id' => 1, 'employee_dtr_id_snapshot' => 1001,
            'employee_code_snapshot' => 'SIL-001', 'credit_year' => 2026, 'policy_id' => 1,
            'policy_name_snapshot' => 'Legacy Policy', 'source' => 'policy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.125', 'sl_credit_amount' => '0.625', 'effectivity_basis' => 'calendar_year',
            'resolved_effectivity_month' => 1, 'opening_vl' => '2.000', 'opening_sl' => '3.000',
        ]);
        $this->snapshotId = (int) DB::table('leave_credit_year_snapshots')->value('id');
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $this->snapshotId, 'effective_date' => '2026-09-01',
            'vl_amount' => '0.125', 'sl_amount' => '-0.250', 'reason' => 'Legacy fixture',
        ]);
    }

    private function createLegacyFixture(): void
    {
        Schema::create('employee', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('dtrid')->nullable(), $table->string('ecode', 20)->nullable(), $table->string('fname')->nullable(), $table->string('lname')->nullable()]);
        Schema::create('muser', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('emleaverec', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('yrleave'), $table->decimal('remvleave', 11, 3)->nullable()->default(0), $table->decimal('remsleave', 11, 3)->nullable()->default(0), $table->decimal('vacleave', 11, 3)->nullable()->default(0), $table->decimal('sickleave', 11, 3)->nullable()->default(0), $table->integer('montheffect')->nullable()]);
        Schema::create('leavefile', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->date('filingdate')->nullable(), $table->date('dincfdate')->nullable(), $table->decimal('vlnoday', 11, 3)->default(0), $table->decimal('slnoday', 11, 3)->default(0), $table->integer('apprec')->nullable(), $table->integer('hrrev')->nullable()]);
        Schema::create('leavehrapp', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('leavefile')->nullable()]);
        Schema::create('leaveconsume', fn (Blueprint $table) => [$table->integer('int')->autoIncrement()->primary(), $table->integer('leavefile')->nullable(), $table->integer('emid'), $table->date('dateeffect')->nullable(), $table->decimal('vl', 11, 3)->default(0), $table->decimal('sl', 11, 3)->default(0)]);
        Schema::create('permissions', fn (Blueprint $table) => [$table->id(), $table->string('name'), $table->string('guard_name'), $table->string('permission_context', 16), $table->string('fname')->nullable(), $table->string('sub_name')->nullable(), $table->string('group')->nullable(), $table->string('sub_group')->nullable(), $table->timestamps(), $table->unique(['name', 'guard_name'])]);
        Schema::create('roles', fn (Blueprint $table) => $table->id());
        Schema::create('role_has_permissions', fn (Blueprint $table) => [$table->unsignedBigInteger('permission_id'), $table->unsignedBigInteger('role_id')]);
        Schema::create('model_has_permissions', fn (Blueprint $table) => [$table->unsignedBigInteger('permission_id'), $table->unsignedBigInteger('model_id')]);
        Schema::create('salarygrade', fn (Blueprint $table) => [$table->integer('id')->primary(), $table->decimal('dayamt', 12, 2)->default(0)]);
        Schema::create('emsalary', fn (Blueprint $table) => [$table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('salid')->nullable()]);
        DB::table('employee')->insert(['id' => 1, 'dtrid' => 1001, 'ecode' => 'SIL-001', 'fname' => 'Foundation', 'lname' => 'Tester']);
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function assertConstraint(string $name, string $expression): void
    {
        $row = DB::selectOne('SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?', [$name]);
        self::assertNotNull($row);
        self::assertSame(strtolower(preg_replace('/[`()\s]/', '', $expression)), strtolower(preg_replace('/[`()\s]/', '', (string) $row->CHECK_CLAUSE)));
    }

    private function assertConstraintAbsent(string $name): void
    {
        $row = DB::selectOne('SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?', [$name]);
        self::assertNull($row);
    }

    private function addSilAmountColumn(): void
    {
        if (! Schema::hasColumn('leave_credit_adjustments', 'sil_amount')) {
            Schema::table('leave_credit_adjustments', static fn (Blueprint $table): mixed => $table->decimal('sil_amount', 11, 3)->default(0));
        }
    }

    private function addCheck(string $name, string $expression): void
    {
        DB::statement("ALTER TABLE `leave_credit_adjustments` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
    }

    private function dropCheck(string $name): void
    {
        DB::statement("ALTER TABLE `leave_credit_adjustments` DROP CONSTRAINT `{$name}`");
    }

    private function insertAdjustment(string $vl, string $sl, string $sil): void
    {
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $this->snapshotId,
            'effective_date' => '2026-09-02',
            'vl_amount' => $vl,
            'sl_amount' => $sl,
            'sil_amount' => $sil,
            'reason' => 'Constraint transition check',
        ]);
    }

    private function assertWriteFails(callable $write): void
    {
        try {
            $write();
        } catch (Throwable) {
            self::assertTrue(true);
            return;
        }

        self::fail('Expected MariaDB CHECK constraint to reject invalid foundation data.');
    }
}
