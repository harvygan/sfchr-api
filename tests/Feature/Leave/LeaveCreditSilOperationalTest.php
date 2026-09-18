<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Support\Leave\LeaveCreditBucketBalanceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditSilOperationalTest extends AuthorizationContextTestCase
{
    private UserModel $initializer;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-09-03 10:00:00');
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
            $table->integer('branch')->nullable();
            $table->tinyInteger('emrem')->default(1);
            $table->string('entrydate', 32)->nullable();
        });

        Schema::create('emleaverec', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid');
            $table->integer('yrleave');
            $table->decimal('remvleave', 11, 3)->default(0);
            $table->decimal('remsleave', 11, 3)->default(0);
            $table->decimal('vacleave', 11, 3)->default(0);
            $table->decimal('sickleave', 11, 3)->default(0);
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid');
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->decimal('vlnoday', 10, 3)->nullable()->default(0);
            $table->decimal('slnoday', 10, 3)->nullable()->default(0);
            $table->decimal('remvlnoday', 11, 3)->nullable()->default(0);
            $table->decimal('remslnoday', 11, 3)->nullable()->default(0);
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
        });
        Schema::create('leavehrapp', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('leavefile')->nullable();
            $table->decimal('rem', 11, 3)->nullable()->default(0);
            $table->decimal('slapp', 11, 3)->nullable()->default(0);
            $table->decimal('vlapp', 11, 3)->nullable()->default(0);
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->integer('int')->autoIncrement()->primary();
            $table->integer('leavefile')->nullable();
            $table->integer('emid');
            $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->nullable()->default(0);
            $table->decimal('sl', 11, 3)->nullable()->default(0);
        });

        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
            '2026_09_14_000001_add_sil_transaction_fields_to_leave_lifecycle.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => '2B Initializer', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo(Permission::findByName('initialize leave credits', 'web'));
        $this->initializer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, '2b-initializer');
        $this->initializer->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_monthly_initialization_creates_a_v2_sil_snapshot_and_compatibility_values(): void
    {
        $employee = $this->makeEmployee(401, 1401, '2020-04-15');
        $policy = $this->policy('Monthly SIL', [
            'vl_credit_amount' => '1.125',
            'sl_credit_amount' => '0.625',
            'sil_credit_amount' => '1.250',
            'effectivity_basis' => 'configured_month',
            'effectivity_month' => 9,
        ]);
        $this->setDefault($policy);

        $preview = $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.domain_version', 2)
            ->assertJsonPath('data.sil_credit_amount', '1.250')
            ->assertJsonPath('data.calculated_annual_grant_sil', null)
            ->assertJsonPath('data.opening_sil', '0.000')
            ->json('data');

        $this->initialize($employee, $preview)->assertCreated();
        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', 401)->first();
        $credit = DB::table('emleaverec')->where('emid', 1401)->where('yrleave', 2026)->first();

        self::assertSame(2, (int) $snapshot->domain_version);
        self::assertSame('1.250', (string) $snapshot->sil_credit_amount);
        self::assertNull($snapshot->calculated_annual_grant_sil);
        self::assertSame('0.000', (string) $snapshot->opening_sil);
        self::assertSame('0.000', (string) $snapshot->manual_opening_adjustment_sil);
        self::assertSame('1.250', (string) $credit->silleave);
        self::assertSame('0.000', (string) $credit->remsilleave);
    }

    public function test_annual_upfront_initialization_stores_sil_grant_separately_from_opening(): void
    {
        $employee = $this->makeEmployee(402, 1402, '2020-01-01');
        $policy = $this->policy('Annual SIL', [
            'accrual_method' => 'annual_upfront',
            'vl_credit_amount' => '15.125',
            'sl_credit_amount' => '5.500',
            'sil_credit_amount' => '2.500',
            'effectivity_basis' => 'configured_month',
            'effectivity_month' => 9,
            'annual_proration_method' => 'remaining_months',
        ]);
        $this->setDefault($policy);

        $preview = $this->preview($employee)
            ->assertJsonPath('data.calculated_annual_grant_sil', '0.833')
            ->assertJsonPath('data.opening_sil', '0.000')
            ->json('data');
        $this->initialize($employee, $preview)->assertCreated();

        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', 402)->first();
        $credit = DB::table('emleaverec')->where('emid', 1402)->where('yrleave', 2026)->first();
        self::assertSame('0.833', (string) $snapshot->calculated_annual_grant_sil);
        self::assertSame('0.000', (string) $credit->silleave);
        self::assertSame('0.000', (string) $snapshot->opening_sil);
        self::assertSame('0.000', (string) $credit->remsilleave);
    }

    public function test_zero_sil_entitlement_still_creates_an_explicit_v2_snapshot(): void
    {
        $employee = $this->makeEmployee(409, 1409, '2020-01-01');
        $policy = $this->policy('Zero SIL', [
            'sil_credit_amount' => '0.000',
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
        ]);
        $this->setDefault($policy);

        $preview = $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.domain_version', 2)
            ->assertJsonPath('data.sil_credit_amount', '0.000')
            ->assertJsonPath('data.opening_sil', '0.000')
            ->json('data');

        $this->initialize($employee, $preview)->assertCreated();

        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->first();
        $credit = DB::table('emleaverec')->where('emid', $employee->dtrid)->where('yrleave', 2026)->first();

        self::assertSame(2, (int) $snapshot->domain_version);
        self::assertSame('0.000', (string) $snapshot->sil_credit_amount);
        self::assertSame('0.000', (string) $snapshot->opening_sil);
        self::assertSame('0.000', (string) $credit->silleave);
        self::assertSame('0.000', (string) $credit->remsilleave);
    }

    public function test_prior_v1_history_has_zero_sil_carryover_without_vl_to_sil_transfer(): void
    {
        $employee = $this->makeEmployee(403, 1403, '2020-01-01');
        $this->legacySnapshot($employee, 2025, ['remvleave' => '9.000', 'remsleave' => '8.000', 'vacleave' => '9.000', 'sickleave' => '8.000']);
        $policy = $this->policy('V1 Carryover Boundary', [
            'sil_credit_amount' => '1.000',
            'sil_carryover_enabled' => true,
            'sil_carryover_limit' => null,
        ]);
        $this->setDefault($policy);

        $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.prior_remaining_sil', '0.000')
            ->assertJsonPath('data.carryover_sil', '0.000');
    }

    public function test_prior_v2_monthly_sil_remaining_uses_opening_accrual_adjustment_and_consumption(): void
    {
        $employee = $this->makeEmployee(404, 1404, '2020-01-01');
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => 1404, 'yrleave' => 2025, 'vacleave' => '0.000', 'sickleave' => '0.000', 'silleave' => '1.000',
            'remvleave' => '0.000', 'remsleave' => '0.000', 'remsilleave' => '2.000', 'montheffect' => 1,
        ]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId($this->snapshotData($employee, $creditId, 2025, [
            'domain_version' => 2,
            'sil_credit_amount' => '1.000',
            'opening_sil' => '2.000',
            'resolved_effectivity_month' => 1,
        ]));
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId, 'effective_date' => '2025-06-01', 'vl_amount' => '0.000', 'sl_amount' => '0.000',
            'sil_amount' => '0.500', 'reason' => 'SIL carryover test', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        $leaveId = DB::table('leavefile')->insertGetId([
            'emid' => 404, 'filingdate' => '2025-09-15', 'dincfdate' => '2025-09-20', 'vlnoday' => '0.000', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.500', 'apprec' => 1, 'hrrev' => 0, 'leave_credit_bucket' => 'sil',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $leaveId, 'emid' => 404, 'dateeffect' => '2025-10-01', 'vl' => '0.000', 'sl' => '0.000', 'sil' => '0.250',
        ]);

        $policy = $this->policy('V2 Carryover', [
            'sil_credit_amount' => '1.000', 'sil_carryover_enabled' => true, 'sil_carryover_limit' => null,
        ]);
        $this->setDefault($policy);

        $this->preview($employee)
            ->assertJsonPath('data.prior_remaining_sil', '14.250')
            ->assertJsonPath('data.carryover_sil', '14.250')
            ->assertJsonPath('data.prior_reserved_sil', '0.000');
    }

    public function test_prior_v2_sil_carryover_nets_an_accepted_reversal_row(): void
    {
        $employee = $this->makeEmployee(410, 1410, '2020-01-01');
        $creditId = $this->v2Snapshot($employee, 2025, '1.000', '2.000');
        $snapshotId = (int) DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)
            ->where('credit_year', 2025)
            ->value('id');

        $adjustmentId = DB::table('leave_credit_adjustments')->insertGetId([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2025-06-01',
            'vl_amount' => '0.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.500',
            'reason' => 'SIL adjustment reversal source',
            'created_by' => $this->initializer->id,
            'created_at' => now(),
        ]);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2025-06-02',
            'vl_amount' => '0.000',
            'sl_amount' => '0.000',
            'sil_amount' => '-0.500',
            'reason' => 'Accepted reversal of SIL adjustment',
            'created_by' => $this->initializer->id,
            'reverses_adjustment_id' => $adjustmentId,
            'created_at' => now(),
        ]);

        $policy = $this->policy('SIL Reversal Carryover', [
            'sil_credit_amount' => '1.000',
            'sil_carryover_enabled' => true,
            'sil_carryover_limit' => null,
        ]);
        $this->setDefault($policy);

        $this->preview($employee)
            ->assertJsonPath('data.prior_remaining_sil', '14.000')
            ->assertJsonPath('data.carryover_sil', '14.000');

        self::assertSame($creditId, (int) DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)
            ->where('credit_year', 2025)
            ->value('emleaverec_id'));
    }

    public function test_prior_sil_reservation_blocks_only_the_matching_employee_and_year(): void
    {
        $employee = $this->makeEmployee(405, 1405, '2020-01-01');
        $other = $this->makeEmployee(406, 1406, '2020-01-01');
        $this->v2Snapshot($employee, 2025, '1.000', '0.000');
        $this->v2Snapshot($other, 2025, '1.000', '0.000');
        DB::table('leavefile')->insert([
            'emid' => 405, 'filingdate' => '2025-09-15', 'dincfdate' => '2025-09-20', 'vlnoday' => '0.000', 'slnoday' => '0.000', 'silnoday' => '0.500',
            'remvlnoday' => '0.000', 'remsilnoday' => '9.000', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => 'sil',
        ]);
        DB::table('leavefile')->insert([
            'emid' => 405, 'filingdate' => '2024-09-15', 'dincfdate' => '2024-09-20', 'vlnoday' => '0.000', 'slnoday' => '0.000', 'silnoday' => '0.500',
            'remvlnoday' => '0.000', 'remsilnoday' => '0.500', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => 'sil',
        ]);
        DB::table('leavefile')->insert([
            'emid' => 406, 'filingdate' => '2025-09-15', 'dincfdate' => '2025-09-20', 'vlnoday' => '0.000', 'slnoday' => '0.000', 'silnoday' => '0.500',
            'remvlnoday' => '0.500', 'remsilnoday' => '0.500', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => 'sil',
        ]);
        self::assertTrue(Schema::hasColumn('leavefile', 'silnoday'));
        self::assertSame(1, DB::table('leavefile')->where('emid', 405)->where('leave_credit_bucket', 'sil')->whereYear('filingdate', 2025)->count());
        $policy = $this->policy('Reservation Boundary', ['sil_credit_amount' => '1.000', 'sil_carryover_enabled' => true]);
        $this->setDefault($policy);

        $blocked = $this->preview($employee)->json('data');
        self::assertSame('pending_prior_reservations', $blocked['blocker_code'] ?? null, json_encode($blocked, JSON_THROW_ON_ERROR));

        DB::table('leavefile')->where('emid', 405)->whereYear('filingdate', 2025)->delete();
        $this->preview($employee)->assertJsonPath('data.status', 'ready')->assertJsonPath('data.carryover_sil', '12.000');
    }

    public function test_reset_blockers_are_scoped_to_target_employee_and_year(): void
    {
        $employee = $this->makeEmployee(411, 1411, '2020-01-01');
        $other = $this->makeEmployee(412, 1412, '2020-01-01');
        $policy = $this->policy('Reset Scope', ['sil_credit_amount' => '1.000']);
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();

        $targetSnapshotId = (int) DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)->where('credit_year', 2026)->value('id');
        $otherSnapshotId = $this->v2Snapshot($other, 2026, '1.000', '0.000');
        $this->v2Snapshot($employee, 2025, '1.000', '0.000');

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $otherSnapshotId, 'effective_date' => '2026-06-01', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'sil_amount' => '0.000', 'reason' => 'Unrelated employee', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => (int) DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->where('credit_year', 2025)->value('id'),
            'effective_date' => '2025-06-01', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'sil_amount' => '0.000', 'reason' => 'Unrelated year', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        DB::table('leaveconsume')->insert([
            'emid' => $other->id, 'dateeffect' => '2026-06-01', 'vl' => '0.125', 'sl' => '0.000', 'sil' => '0.000',
        ]);
        DB::table('leaveconsume')->insert([
            'emid' => $employee->id, 'dateeffect' => '2025-06-01', 'vl' => '0.125', 'sl' => '0.000', 'sil' => '0.000',
        ]);
        DB::table('leavefile')->insert([
            'emid' => $other->id, 'filingdate' => '2026-06-01', 'dincfdate' => '2026-06-10', 'vlnoday' => '0.125', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => null,
        ]);
        DB::table('leavefile')->insert([
            'emid' => $employee->id, 'filingdate' => '2025-06-01', 'dincfdate' => '2025-06-10', 'vlnoday' => '0.125', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => null,
        ]);

        $this->preview($employee)->assertJsonPath('data.reset_eligible', true);

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $targetSnapshotId, 'effective_date' => '2026-06-01', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'sil_amount' => '0.000', 'reason' => 'Target employee and year', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        $this->preview($employee)
            ->assertJsonPath('data.reset_eligible', false)
            ->assertJsonPath('data.reset_blocker_code', 'adjustments_exist');
    }

    public function test_explicit_bucket_reset_uses_the_accepted_lifecycle_and_finalized_history_rules(): void
    {
        $employee = $this->makeEmployee(413, 1413, '2020-01-01');
        $policy = $this->policy('Explicit Bucket Reset', ['sil_credit_amount' => '1.000']);
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();

        DB::table('leavefile')->insert([
            'emid' => $employee->id, 'filingdate' => '2026-09-01', 'dincfdate' => '2026-09-10', 'vlnoday' => '0.000', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000', 'apprec' => 0, 'hrrev' => 0, 'leave_credit_bucket' => 'sil',
        ]);
        $this->preview($employee)->assertJsonPath('data.reset_eligible', false);
        DB::table('leavefile')->delete();

        // The application represents deleted/disapproved filings through the
        // established disapproved lifecycle rather than a separate delete flag.
        DB::table('leavefile')->insert([
            'emid' => $employee->id, 'filingdate' => '2026-09-01', 'dincfdate' => '2026-09-02', 'vlnoday' => '0.000', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000', 'apprec' => 2, 'hrrev' => 2, 'leave_credit_bucket' => 'sil',
        ]);
        $this->preview($employee)->assertJsonPath('data.reset_eligible', true);
        DB::table('leavefile')->delete();

        $leaveId = DB::table('leavefile')->insertGetId([
            'emid' => $employee->id, 'filingdate' => '2026-08-01', 'dincfdate' => '2026-08-01', 'vlnoday' => '0.000', 'slnoday' => '0.000',
            'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.250', 'apprec' => 1, 'hrrev' => 1, 'leave_credit_bucket' => 'sil',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $leaveId, 'emid' => $employee->id, 'dateeffect' => '2026-08-01', 'vl' => '0.000', 'sl' => '0.000', 'sil' => '0.250',
        ]);
        $this->preview($employee)
            ->assertJsonPath('data.reset_eligible', false)
            ->assertJsonPath('data.reset_blocker_code', 'consumption_exists');
    }

    public function test_dtr_reset_blockers_are_scoped_to_employee_and_year(): void
    {
        Schema::create('leavecreditrec', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emdtrid');
            $table->integer('typerec')->nullable();
            $table->integer('yrlv')->nullable();
            $table->integer('recid')->nullable();
        });
        Schema::create('laterecordpost', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->string('emid', 32)->nullable();
            $table->integer('recyr')->nullable();
            $table->integer('crtype')->nullable();
            $table->date('postdate')->nullable();
        });

        $employee = $this->makeEmployee(414, 1414, '2020-01-01');
        $other = $this->makeEmployee(415, 1415, '2020-01-01');
        $policy = $this->policy('DTR Reset Scope');
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();

        DB::table('laterecordpost')->insert([
            ['id' => 1, 'emid' => (string) $employee->dtrid, 'recyr' => 2025, 'crtype' => 2, 'postdate' => '2025-06-01'],
            ['id' => 2, 'emid' => (string) $other->dtrid, 'recyr' => 2026, 'crtype' => 2, 'postdate' => '2026-06-01'],
        ]);
        DB::table('leavecreditrec')->insert([
            ['emdtrid' => $employee->dtrid, 'typerec' => 5, 'yrlv' => 2025, 'recid' => 1],
            ['emdtrid' => $other->dtrid, 'typerec' => 5, 'yrlv' => 2026, 'recid' => 2],
        ]);

        $this->preview($employee)->assertJsonPath('data.reset_eligible', true);

        DB::table('laterecordpost')->insert(['id' => 3, 'emid' => (string) $employee->dtrid, 'recyr' => 2026, 'crtype' => 2, 'postdate' => '2026-06-01']);
        DB::table('leavecreditrec')->insert(['emdtrid' => $employee->dtrid, 'typerec' => 5, 'yrlv' => 2026, 'recid' => 3]);
        $this->preview($employee)
            ->assertJsonPath('data.reset_eligible', false)
            ->assertJsonPath('data.reset_blocker_code', 'late_consumption_exists');
    }

    public function test_pristine_v1_reset_leaves_uninitialized_then_explicit_initialization_creates_v2(): void
    {
        $employee = $this->makeEmployee(407, 1407, '2020-01-01');
        $this->legacySnapshot($employee, 2026);
        $policy = $this->policy('V2 Replacement', ['sil_credit_amount' => '0.750']);
        $this->setDefault($policy);

        $legacy = $this->preview($employee)->assertJsonPath('data.domain_version', 1)->assertJsonPath('data.domain_label', 'Legacy')->json('data');
        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $legacy['reset_fingerprint'], 'reason' => 'Replace unused legacy initialization.',
        ])->assertOk()->assertJsonPath('data.status', 'ready');
        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(0, DB::table('emleaverec')->count());

        $ready = $this->preview($employee)->assertJsonPath('data.domain_version', 2)->json('data');
        $this->initialize($employee, $ready)->assertCreated();
        self::assertSame(2, (int) DB::table('leave_credit_year_snapshots')->value('domain_version'));
    }

    public function test_snapshot_is_immutable_when_sil_policy_changes_after_initialization(): void
    {
        $employee = $this->makeEmployee(408, 1408, '2020-01-01');
        $policy = $this->policy('Immutable SIL', ['sil_credit_amount' => '1.125']);
        $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data');
        $this->initialize($employee, $preview)->assertCreated();
        $before = (array) DB::table('leave_credit_year_snapshots')->first();

        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['sil_credit_amount' => '9.999']);
        self::assertSame($before, (array) DB::table('leave_credit_year_snapshots')->first());
    }

    public function test_shared_bucket_calculator_preserves_integer_precision_and_negative_states(): void
    {
        $result = (new LeaveCreditBucketBalanceCalculator())->calculate(1125, 625, -125, 1500, 250);

        self::assertSame(1625, $result['earned']);
        self::assertSame(125, $result['remaining']);
        self::assertSame(-125, $result['available']);
    }

    private function preview(EmployeeModel $employee)
    {
        return $this->actingAs($this->initializer)->getJson(route('setup.leave-credit-year-initialization.preview', $employee));
    }

    /** @param array<string, mixed> $preview */
    private function initialize(EmployeeModel $employee, array $preview)
    {
        return $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.initialize', $employee), ['fingerprint' => $preview['fingerprint']]);
    }

    private function makeEmployee(int $id, int $dtrId, ?string $entrydate): EmployeeModel
    {
        $this->employee($id);
        DB::table('employee')->where('id', $id)->update(['dtrid' => $dtrId, 'emrem' => 1, 'entrydate' => $entrydate]);

        return EmployeeModel::query()->findOrFail($id);
    }

    /** @param array<string, mixed> $overrides */
    private function policy(string $name, array $overrides = []): LeaveCreditPolicy
    {
        return LeaveCreditPolicy::query()->create(array_replace([
            'name' => $name,
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '1.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
            'is_active' => true,
            'created_by' => $this->initializer->id,
            'updated_by' => $this->initializer->id,
        ], $overrides));
    }

    private function setDefault(LeaveCreditPolicy $policy): void
    {
        DB::table('leave_credit_policy_settings')->updateOrInsert(
            ['id' => 1],
            ['default_policy_id' => $policy->id, 'updated_by' => $this->initializer->id, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /** @param array<string, mixed> $overrides */
    private function legacySnapshot(EmployeeModel $employee, int $year, array $overrides = []): void
    {
        $credit = array_replace([
            'emid' => $employee->dtrid, 'yrleave' => $year, 'vacleave' => '1.000', 'sickleave' => '1.000', 'silleave' => '0.000',
            'remvleave' => '0.000', 'remsleave' => '0.000', 'remsilleave' => '0.000', 'montheffect' => 1,
        ], $overrides);
        $creditId = DB::table('emleaverec')->insertGetId($credit);
        DB::table('leave_credit_year_snapshots')->insert($this->snapshotData($employee, $creditId, $year));
    }

    private function v2Snapshot(EmployeeModel $employee, int $year, string $rate, string $opening): int
    {
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid, 'yrleave' => $year, 'vacleave' => '0.000', 'sickleave' => '0.000', 'silleave' => $rate,
            'remvleave' => '0.000', 'remsleave' => '0.000', 'remsilleave' => $opening, 'montheffect' => 1,
        ]);
        DB::table('leave_credit_year_snapshots')->insert($this->snapshotData($employee, $creditId, $year, [
            'domain_version' => 2, 'sil_credit_amount' => $rate, 'opening_sil' => $opening,
        ]));

        return $creditId;
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function snapshotData(EmployeeModel $employee, int $creditId, int $year, array $overrides = []): array
    {
        return array_replace([
            'emleaverec_id' => $creditId,
            'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode,
            'credit_year' => $year,
            'policy_id' => null,
            'policy_name_snapshot' => 'Synthetic Snapshot',
            'source' => 'legacy',
            'domain_version' => 1,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '0.000',
            'sl_credit_amount' => '0.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year',
            'resolved_effectivity_month' => 1,
            'annual_proration_method' => null,
            'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null,
            'calculated_annual_grant_sil' => null,
            'vl_carryover_enabled' => null,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => null,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => null,
            'sil_carryover_limit' => null,
            'opening_vl' => '0.000',
            'opening_sl' => '0.000',
            'opening_sil' => '0.000',
            'carryover_vl' => null,
            'carryover_sl' => null,
            'carryover_sil' => null,
            'manual_opening_adjustment_vl' => null,
            'manual_opening_adjustment_sl' => null,
            'manual_opening_adjustment_sil' => null,
            'manual_opening_reason' => null,
            'initialized_by' => null,
            'initialized_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}
