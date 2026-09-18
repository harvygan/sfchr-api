<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveCreditAdjustment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditPolicyP6Test extends AuthorizationContextTestCase
{
    private UserModel $adjuster;
    private UserModel $unauthorized;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-09-04 10:00:00');
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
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
            $table->decimal('vlnoday', 11, 3)->default(0);
            $table->decimal('slnoday', 11, 3)->default(0);
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->integer('int')->autoIncrement()->primary();
            $table->integer('leavefile')->nullable();
            $table->integer('emid');
            $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->default(0);
            $table->decimal('sl', 11, 3)->default(0);
        });
        Schema::create('salarygrade', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('dayamt', 11, 2)->default(0);
        });
        Schema::create('emsalary', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('salid');
        });

        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => 'P6 Adjuster', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo(Permission::findByName('adjust leave credits', 'web'));
        $this->adjuster = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p6-adjuster');
        $this->adjuster->assignRole($role);
        $this->unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p6-none');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_adjust_permission_alone_controls_every_endpoint_and_page_is_non_writing(): void
    {
        $snapshotId = $this->snapshot($this->makeEmployee(301), 'legacy');
        $beforeGrants = DB::table('role_has_permissions')->count();

        $this->actingAs($this->adjuster)->get(route('setup.leave-credit-adjustments.index'))
            ->assertOk()->assertSee('Adjustment History')->assertSee('Add Adjustment');
        $preview = $this->preview($snapshotId, '1.000', '0.000');
        $preview->assertOk()->assertJsonPath('data.status', 'ready');
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
        self::assertSame(0, DB::table('ulog')->where('module_key', 'leave_credit_adjustment')->count());

        foreach (['index', 'preview', 'store'] as $endpoint) {
            $response = match ($endpoint) {
                'index' => $this->actingAs($this->unauthorized)->get(route('setup.leave-credit-adjustments.index')),
                'preview' => $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-adjustments.preview'), $this->payload($snapshotId)),
                default => $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-adjustments.store'), $this->payload($snapshotId, ['fingerprint' => 'x'])),
            };
            $response->assertForbidden();
        }
        $adjustmentId = DB::table('leave_credit_adjustments')->insertGetId($this->adjustmentData($snapshotId, '1.000', '0.000'));
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-adjustments.reversal-preview', $adjustmentId), ['reason' => 'No authority'])->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-adjustments.reverse', $adjustmentId), ['reason' => 'No authority', 'fingerprint' => 'x'])->assertForbidden();

        foreach (['view leave credit policies', 'manage leave credit policies', 'assign leave credit policy', 'initialize leave credits'] as $name) {
            $role = Role::create(['name' => 'Only '.$name, 'guard_name' => 'web', 'is_employee_role' => false]);
            $role->givePermissionTo(Permission::findByName($name, 'web'));
            $user = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p6-'.str_replace(' ', '-', $name));
            $user->assignRole($role);
            $this->actingAs($user)->get(route('setup.leave-credit-adjustments.index'))->assertForbidden();
        }

        $employeeRole = Role::create(['name' => 'P6 Employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $employeeRole->givePermissionTo(Permission::findByName('adjust leave credits', 'web'));
        $employeeUser = $this->account(UserModel::CONTEXT_EMPLOYEE, 301, 'p6-employee');
        $employeeUser->assignRole($employeeRole);
        $this->actingAs($employeeUser)->get(route('setup.leave-credit-adjustments.index'))->assertForbidden();
        $namedRole = Role::create(['name' => 'Administrator', 'guard_name' => 'web', 'is_employee_role' => false]);
        $namedUser = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p6-role-name-only');
        $namedUser->assignRole($namedRole);
        $this->actingAs($namedUser)->get(route('setup.leave-credit-adjustments.index'))->assertForbidden();
        self::assertSame($beforeGrants + 5, DB::table('role_has_permissions')->count());
    }

    public function test_policy_and_legacy_targets_preview_exact_thousandths_without_writes(): void
    {
        $legacy = $this->snapshot($this->makeEmployee(302), 'legacy');
        $policy = $this->snapshot($this->makeEmployee(303), 'policy');

        $this->preview($legacy, '0.125', '-1.5', '2026-08-31', ' Backdated correction ')
            ->assertOk()->assertJsonPath('data.target.source', 'legacy')
            ->assertJsonPath('data.entered.vl_amount', '0.125')->assertJsonPath('data.entered.sl_amount', '-1.500')
            ->assertJsonPath('data.entered.reason', 'Backdated correction')
            ->assertJsonPath('data.warnings.0', 'This adjustment is backdated and will change prior as-of balances within the current year.');
        $this->preview($policy, '1', '2.250')->assertOk()->assertJsonPath('data.target.source', 'policy')
            ->assertJsonPath('data.entered.vl_amount', '1.000')->assertJsonPath('data.entered.sl_amount', '2.250');
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_delta_reason_and_date_validation_rejects_bad_material(): void
    {
        $snapshot = $this->snapshot($this->makeEmployee(304));
        foreach ([
            ['0', '0', '2026-09-04', 'Reason'],
            ['0.0001', '0', '2026-09-04', 'Reason'],
            ['abc', '0', '2026-09-04', 'Reason'],
            ['100000000', '0', '2026-09-04', 'Reason'],
            ['1', '0', '2026-09-05', 'Reason'],
            ['1', '0', '2025-12-31', 'Reason'],
            ['1', '0', '2026-09-04', '   '],
            ['1', '0', '2026-09-04', str_repeat('x', 1001)],
        ] as [$vl, $sl, $date, $reason]) {
            $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.preview'), $this->payload($snapshot, [
                'vl_amount' => $vl, 'sl_amount' => $sl, 'effective_date' => $date, 'reason' => $reason,
            ]))->assertStatus(422);
        }
        $this->preview($snapshot, '99999999.999', '0')->assertOk();
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_post_creates_one_audited_row_and_only_balance_projection_changes(): void
    {
        $employee = $this->makeEmployee(305);
        $snapshotId = $this->snapshot($employee, 'policy', ['remvleave' => '2.000', 'remsleave' => '3.000']);
        $snapshotBefore = (array) DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->first();
        $creditBefore = (array) DB::table('emleaverec')->first();
        $salaryId = DB::table('salarygrade')->insertGetId(['dayamt' => '100.00']);
        DB::table('emsalary')->insert(['emid' => $employee->id, 'salid' => $salaryId]);
        $preview = $this->preview($snapshotId, '1.125', '-0.125')->json('data');

        $response = $this->postAdjustment($snapshotId, '1.125', '-0.125', $preview['fingerprint']);
        $response->assertCreated()->assertJsonPath('data.adjustment.vl_amount', '1.125')
            ->assertJsonPath('data.adjustment.sl_amount', '-0.125')->assertJsonPath('data.adjustment.status', 'active')
            ->assertJsonPath('data.balance.remaining_leave_value', '2400.00');
        self::assertSame(1, DB::table('leave_credit_adjustments')->count());
        $row = DB::table('leave_credit_adjustments')->first();
        self::assertSame($snapshotId, (int) $row->snapshot_id);
        self::assertSame($this->adjuster->id, (int) $row->created_by);
        self::assertSame('Test adjustment', $row->reason);
        self::assertSame(1, DB::table('ulog')->where('module_key', 'leave_credit_adjustment')->where('action_key', 'create')->count());
        self::assertSame($snapshotBefore, (array) DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->first());
        self::assertSame($creditBefore, (array) DB::table('emleaverec')->first());
        self::assertSame(0, DB::table('employee_leave_credit_policy_assignments')->count());
        self::assertSame(0, DB::table('leave_credit_policy_settings')->count());

        $balance = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-09-04');
        self::assertSame(12125, $balance['remaining_vl_units']);
        self::assertSame(11875, $balance['remaining_sl_units']);
    }

    public function test_negative_deficit_is_allowed_without_reservations_but_bucket_reservations_block(): void
    {
        $employee = $this->makeEmployee(306);
        $snapshot = $this->snapshot($employee, 'legacy', ['vacleave' => '0.000', 'sickleave' => '0.000']);
        DB::table('leaveconsume')->insert(['emid' => 306, 'dateeffect' => '2026-02-01', 'vl' => '2.000', 'sl' => '2.000']);

        $allowed = $this->preview($snapshot, '-1.000', '0.000');
        $allowed->assertOk()->assertJsonPath('data.can_post', true)->assertJsonPath('data.projected.remaining_vl', '-3.000');
        self::assertStringContainsString('negative leave-credit balance', implode(' ', $allowed->json('data.warnings')));
        $this->preview($snapshot, '3.000', '0.000')->assertOk()->assertJsonPath('data.can_post', true)
            ->assertJsonPath('data.projected.remaining_vl', '1.000');

        DB::table('leavefile')->insert(['emid' => 306, 'filingdate' => '2026-09-01', 'dincfdate' => '2026-09-10', 'vlnoday' => '0.500', 'slnoday' => '0.000', 'apprec' => 1, 'hrrev' => 0]);
        $this->preview($snapshot, '-0.125', '0.000')->assertOk()->assertJsonPath('data.can_post', false)
            ->assertJsonPath('data.fingerprint', null)->assertJsonStructure(['data' => ['blockers' => ['vl_amount']]]);
        $this->preview($snapshot, '0.000', '-0.125')->assertOk()->assertJsonPath('data.can_post', true);

        DB::table('leavefile')->insert(['emid' => 306, 'filingdate' => '2026-09-02', 'dincfdate' => '2026-09-11', 'vlnoday' => '0.000', 'slnoday' => '0.500', 'apprec' => 1, 'hrrev' => 0]);
        $this->preview($snapshot, '0.125', '-0.125')->assertOk()->assertJsonPath('data.can_post', false)
            ->assertJsonStructure(['data' => ['blockers' => ['sl_amount']]]);
        DB::table('leavefile')->where('vlnoday', '>', 0)->delete();
        $this->preview($snapshot, '-0.125', '0.125')->assertOk()->assertJsonPath('data.can_post', true);
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_stale_adjustment_reservation_consumption_and_tampering_are_rejected(): void
    {
        $employee = $this->makeEmployee(307);
        $snapshot = $this->snapshot($employee);

        $preview = $this->preview($snapshot, '1.000', '0.000')->json('data');
        DB::table('leave_credit_adjustments')->insert($this->adjustmentData($snapshot, '0.125', '0.000'));
        $this->postAdjustment($snapshot, '1.000', '0.000', $preview['fingerprint'])->assertStatus(409)->assertJsonPath('category', 'stale_preview');

        $preview = $this->preview($snapshot, '1.000', '0.000')->json('data');
        DB::table('leavefile')->insert(['emid' => 307, 'filingdate' => '2026-09-01', 'dincfdate' => '2026-09-08', 'vlnoday' => '0.125', 'slnoday' => 0, 'apprec' => 1, 'hrrev' => 0]);
        $this->postAdjustment($snapshot, '1.000', '0.000', $preview['fingerprint'])->assertStatus(409);

        DB::table('leavefile')->delete();
        $preview = $this->preview($snapshot, '1.000', '0.000')->json('data');
        DB::table('leaveconsume')->insert(['emid' => 307, 'dateeffect' => '2026-09-02', 'vl' => '0.125', 'sl' => 0]);
        $this->postAdjustment($snapshot, '1.000', '0.000', $preview['fingerprint'])->assertStatus(409);

        $fresh = $this->preview($snapshot, '1.000', '0.000')->json('data');
        $this->postAdjustment($snapshot, '2.000', '0.000', $fresh['fingerprint'])->assertStatus(409);
        $this->postAdjustment($snapshot, '1.000', '0.000', $fresh['fingerprint'], ['reason' => 'Tampered reason'])->assertStatus(409);
        $this->postAdjustment($snapshot, '1.000', '0.000', $fresh['fingerprint'], ['effective_date' => '2026-09-03'])->assertStatus(409);
        self::assertSame(1, DB::table('leave_credit_adjustments')->count());
    }

    public function test_reversal_is_one_exact_inverse_today_and_as_of_behavior_is_preserved(): void
    {
        $employee = $this->makeEmployee(308);
        $snapshot = $this->snapshot($employee);
        $preview = $this->preview($snapshot, '1.125', '-0.250', '2026-08-01')->json('data');
        $original = $this->postAdjustment($snapshot, '1.125', '-0.250', $preview['fingerprint'], ['effective_date' => '2026-08-01'])->json('data.adjustment');

        $reversalPreview = $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.reversal-preview', $original['id']), ['reason' => 'Undo correction']);
        $reversalPreview->assertOk()->assertJsonPath('data.entered.vl_amount', '-1.125')
            ->assertJsonPath('data.entered.sl_amount', '0.250')->assertJsonPath('data.entered.effective_date', '2026-09-04');
        $reverse = $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.reverse', $original['id']), [
            'reason' => 'Undo correction', 'fingerprint' => $reversalPreview->json('data.fingerprint'),
        ]);
        $reverse->assertCreated()->assertJsonPath('data.original.status', 'reversed')
            ->assertJsonPath('data.reversal.status', 'reversal')->assertJsonPath('data.reversal.reverses_adjustment_id', $original['id']);
        self::assertSame(2, DB::table('leave_credit_adjustments')->count());
        self::assertSame('2026-09-04', DB::table('leave_credit_adjustments')->whereNotNull('reverses_adjustment_id')->value('effective_date'));

        $beforeReversal = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-09-03');
        $fromReversal = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-09-04');
        self::assertSame(10125, $beforeReversal['remaining_vl_units']);
        self::assertSame(8750, $beforeReversal['remaining_sl_units']);
        self::assertSame(9000, $fromReversal['remaining_vl_units']);
        self::assertSame(9000, $fromReversal['remaining_sl_units']);

        $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.reversal-preview', $original['id']), ['reason' => 'Again'])
            ->assertStatus(409)->assertJsonPath('category', 'already_reversed');
        $reversalId = $reverse->json('data.reversal.id');
        $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.reversal-preview', $reversalId), ['reason' => 'Chain'])
            ->assertStatus(422)->assertJsonPath('category', 'reversal_chain');
        $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.reversal-preview', $reversalId), ['reason' => '   '])
            ->assertStatus(422);
    }

    public function test_target_integrity_and_noncurrent_year_are_blocked(): void
    {
        $prior = $this->snapshot($this->makeEmployee(309), 'legacy', [], 2025);
        $this->preview($prior, '1.000', '0.000')->assertStatus(422)->assertJsonPath('category', 'year_not_current');

        $mismatch = $this->snapshot($this->makeEmployee(310));
        DB::table('leave_credit_year_snapshots')->where('id', $mismatch)->update(['employee_dtr_id_snapshot' => 9999]);
        $this->preview($mismatch, '1.000', '0.000')->assertStatus(422)->assertJsonPath('category', 'identity_mismatch');

        $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.preview'), $this->payload(999999))
            ->assertStatus(422)->assertJsonPath('category', 'uninitialized_year');
    }

    public function test_model_is_immutable_and_no_update_or_delete_route_exists(): void
    {
        $snapshot = $this->snapshot($this->makeEmployee(311));
        $id = DB::table('leave_credit_adjustments')->insertGetId($this->adjustmentData($snapshot, '1.000', '0.000'));
        $model = LeaveCreditAdjustment::query()->findOrFail($id);

        try {
            $model->reason = 'Changed';
            $model->save();
            self::fail('Adjustment update unexpectedly succeeded.');
        } catch (LogicException $exception) {
            self::assertSame('Leave-credit adjustments are immutable.', $exception->getMessage());
        }
        $this->expectException(LogicException::class);
        $model->delete();
    }

    public function test_activity_failure_rolls_back_the_adjustment(): void
    {
        $snapshot = $this->snapshot($this->makeEmployee(312));
        $preview = $this->preview($snapshot, '1.000', '0.000')->json('data');
        DB::unprepared("CREATE TRIGGER p6_fail_audit BEFORE INSERT ON ulog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced audit failure'");
        $this->postAdjustment($snapshot, '1.000', '0.000', $preview['fingerprint'])->assertStatus(500);
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
        DB::unprepared('DROP TRIGGER p6_fail_audit');
    }

    private function makeEmployee(int $id): EmployeeModel
    {
        $this->employee($id);
        DB::table('employee')->where('id', $id)->update(['dtrid' => $id + 1000, 'emrem' => 1, 'entrydate' => '2020-01-01']);

        return EmployeeModel::query()->findOrFail($id);
    }

    /** @param array<string, mixed> $creditOverrides */
    private function snapshot(EmployeeModel $employee, string $source = 'legacy', array $creditOverrides = [], int $year = 2026): int
    {
        $credit = array_replace([
            'emid' => $employee->dtrid, 'yrleave' => $year, 'remvleave' => '0.000', 'remsleave' => '0.000',
            'vacleave' => '1.000', 'sickleave' => '1.000', 'montheffect' => 1,
        ], $creditOverrides);
        $creditId = DB::table('emleaverec')->insertGetId($credit);

        return DB::table('leave_credit_year_snapshots')->insertGetId([
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id, 'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode, 'credit_year' => $year, 'policy_id' => null,
            'policy_name_snapshot' => $source === 'legacy' ? 'Legacy Monthly' : 'Frozen Monthly Policy',
            'source' => $source, 'accrual_method' => 'monthly', 'vl_credit_amount' => $credit['vacleave'], 'sl_credit_amount' => $credit['sickleave'],
            'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1,
            'opening_vl' => $credit['remvleave'], 'opening_sl' => $credit['remsleave'],
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(int $snapshotId, array $overrides = []): array
    {
        return array_replace([
            'snapshot_id' => $snapshotId, 'vl_amount' => '1.000', 'sl_amount' => '0.000', 'sil_amount' => '0.000',
            'effective_date' => '2026-09-04', 'reason' => 'Test adjustment',
        ], $overrides);
    }

    private function preview(int $snapshotId, string $vl, string $sl, string $date = '2026-09-04', string $reason = 'Test adjustment')
    {
        return $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.preview'), $this->payload($snapshotId, [
            'vl_amount' => $vl, 'sl_amount' => $sl, 'effective_date' => $date, 'reason' => $reason,
        ]));
    }

    /** @param array<string, mixed> $overrides */
    private function postAdjustment(int $snapshotId, string $vl, string $sl, string $fingerprint, array $overrides = [])
    {
        return $this->actingAs($this->adjuster)->postJson(route('setup.leave-credit-adjustments.store'), $this->payload($snapshotId, array_replace([
            'vl_amount' => $vl, 'sl_amount' => $sl, 'fingerprint' => $fingerprint,
        ], $overrides)));
    }

    /** @return array<string, mixed> */
    private function adjustmentData(int $snapshotId, string $vl, string $sl): array
    {
        return [
            'snapshot_id' => $snapshotId, 'effective_date' => '2026-09-04', 'vl_amount' => $vl, 'sl_amount' => $sl,
            'reason' => 'Concurrent material', 'created_by' => $this->adjuster->id, 'created_at' => now(),
        ];
    }
}
