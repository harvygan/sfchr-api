<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditPolicyP5Test extends AuthorizationContextTestCase
{
    private UserModel $initializer;
    private UserModel $unauthorized;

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
        Schema::create('combranch', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
        });
        Schema::create('comoffice', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('combranch')->nullable();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
        });
        Schema::create('emleaverec', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid'); $table->integer('yrleave');
            $table->decimal('remvleave', 11, 3)->default(0); $table->decimal('remsleave', 11, 3)->default(0);
            $table->decimal('vacleave', 11, 3)->default(0); $table->decimal('sickleave', 11, 3)->default(0);
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary(); $table->integer('emid');
            $table->date('filingdate')->nullable(); $table->date('dincfdate')->nullable();
            $table->decimal('vlnoday', 11, 3)->default(0); $table->decimal('slnoday', 11, 3)->default(0);
            $table->integer('apprec')->nullable(); $table->integer('hrrev')->nullable();
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->integer('int')->autoIncrement()->primary(); $table->integer('leavefile')->nullable();
            $table->integer('emid'); $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->default(0); $table->decimal('sl', 11, 3)->default(0);
        });

        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
        ] as $file) (require database_path('migrations/'.$file))->up();

        foreach ([
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => 'P5 Initializer', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo(Permission::findByName('initialize leave credits', 'web'));
        $this->initializer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p5-initializer');
        $this->initializer->assignRole($role);
        $this->unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p5-none');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_authorization_is_initialize_permission_only_and_page_preview_are_non_writing(): void
    {
        $employee = $this->makeEmployee(201);
        $policy = $this->policy('Default Monthly'); $this->setDefault($policy);
        $beforeGrants = DB::table('role_has_permissions')->count();

        $this->actingAs($this->initializer)->get(route('setup.leave-credit-year-initialization.index'))
            ->assertOk()->assertSee('Leave Credit Year Initialization')->assertSee('2026');
        $response = $this->actingAs($this->initializer)->getJson(route('setup.leave-credit-year-initialization.preview', $employee));
        $response->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.credit_year', 2026)
            ->assertJsonPath('data.policy.name', 'Default Monthly')->assertJsonPath('data.resolution_source', 'company_default');
        self::assertIsString($response->json('data.fingerprint'));
        self::assertGreaterThan(60, strlen($response->json('data.fingerprint')));
        self::assertArrayNotHasKey('material', $response->json('data'));
        self::assertSame(0, DB::table('emleaverec')->count());
        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(0, DB::table('ulog')->where('module_key', 'leave_credit_year_initialization')->count());

        $this->actingAs($this->unauthorized)->get(route('setup.leave-credit-year-initialization.index'))->assertForbidden();
        $this->actingAs($this->unauthorized)->getJson(route('setup.leave-credit-year-initialization.preview', $employee))->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-year-initialization.initialize', $employee), [])->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), ['fingerprint' => 'blocked'])->assertForbidden();
        foreach (['manage leave credit policies', 'assign leave credit policy', 'adjust leave credits'] as $permissionName) {
            $role = Role::create(['name' => 'Only '.$permissionName, 'guard_name' => 'web', 'is_employee_role' => false]);
            $role->givePermissionTo(Permission::findByName($permissionName, 'web'));
            $user = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'only-'.str_replace(' ', '-', $permissionName)); $user->assignRole($role);
            $this->actingAs($user)->get(route('setup.leave-credit-year-initialization.index'))->assertForbidden();
        }
        $employeeRole = Role::create(['name' => 'P5 Employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $employeeRole->givePermissionTo(Permission::findByName('initialize leave credits', 'web'));
        $employeeUser = $this->account(UserModel::CONTEXT_EMPLOYEE, 201, 'p5-employee'); $employeeUser->assignRole($employeeRole);
        $this->actingAs($employeeUser)->get(route('setup.leave-credit-year-initialization.index'))->assertForbidden();
        self::assertSame($beforeGrants + 4, DB::table('role_has_permissions')->count());
    }

    public function test_server_side_reset_reinitialize_policy_revision_and_payroll_permissions_are_enforced(): void
    {
        $employee = $this->makeEmployee(250);
        $policy = $this->policy('Permission Matrix');
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();
        $initialized = $this->preview($employee)->json('data');

        $this->actingAs($this->unauthorized)->getJson(route('setup.leave-credit-year-initialization.preview', $employee))->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $initialized['reset_fingerprint'], 'reason' => 'blocked reset',
        ])->assertForbidden();

        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $initialized['reset_fingerprint'], 'reason' => 'permission reset',
        ])->assertOk();
        $this->preview($employee)->assertOk();

        $this->actingAs($this->unauthorized)->getJson(route('setup.leave-credit-year-initialization.preview', $employee))->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-year-initialization.reinitialize', $employee), [
            'fingerprint' => 'blocked', 'reason' => 'blocked reinitialize',
        ])->assertForbidden();

        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-policies.revision-preview', $policy), [
            'scope' => 'current_year', 'credit_year' => 2026,
        ])->assertForbidden();
        $this->actingAs($this->unauthorized)->putJson(route('setup.leave-credit-policies.update', $policy), [])->assertForbidden();
        $this->actingAs($this->unauthorized)->getJson(route('transaction.payroll.payroll_sheet.load', [
            'month' => 9, 'year' => 2026, 'cutoff' => 1,
        ]))->assertForbidden();
    }

    public function test_valid_initialization_creates_exact_atomic_pair_and_frozen_mapping(): void
    {
        $employee = $this->makeEmployee(202, 1202, '2020-04-15');
        $policy = $this->policy('September Monthly', ['vl_credit_amount' => '1.125', 'sl_credit_amount' => '0.625', 'effectivity_basis' => 'configured_month', 'effectivity_month' => 9]);
        $this->setDefault($policy);
        $preview = $this->preview($employee)->assertJsonPath('data.resolved_effectivity_month', 9)->json('data');
        $response = $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.initialize', $employee), ['fingerprint' => $preview['fingerprint']]);
        $response->assertCreated()->assertJsonPath('data.status', 'initialized')->assertJsonPath('data.policy.name', 'September Monthly');

        self::assertSame(1, DB::table('emleaverec')->count()); self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        $credit = DB::table('emleaverec')->first(); $snapshot = DB::table('leave_credit_year_snapshots')->first();
        self::assertSame(1202, (int) $credit->emid); self::assertSame(2026, (int) $credit->yrleave);
        self::assertSame('1.125', $credit->vacleave); self::assertSame('0.625', $credit->sickleave);
        self::assertSame('0.000', $credit->remvleave); self::assertSame('0.000', $credit->remsleave); self::assertSame(9, (int) $credit->montheffect);
        self::assertSame((int) $credit->id, (int) $snapshot->emleaverec_id); self::assertSame(202, (int) $snapshot->employee_id);
        self::assertSame(1202, (int) $snapshot->employee_dtr_id_snapshot); self::assertSame('E202', $snapshot->employee_code_snapshot);
        self::assertSame('policy', $snapshot->source); self::assertSame((int) $policy->id, (int) $snapshot->policy_id);
        self::assertSame('September Monthly', $snapshot->policy_name_snapshot); self::assertSame('monthly', $snapshot->accrual_method);
        self::assertNull($snapshot->annual_proration_method); self::assertNull($snapshot->calculated_annual_grant_vl); self::assertNull($snapshot->calculated_annual_grant_sl);
        self::assertSame('0.000', $snapshot->manual_opening_adjustment_vl); self::assertSame('0.000', $snapshot->manual_opening_adjustment_sl); self::assertNull($snapshot->manual_opening_reason);
        self::assertSame($this->initializer->id, (int) $snapshot->initialized_by); self::assertNotNull($snapshot->initialized_at);
        self::assertSame(1, DB::table('ulog')->where('module_key', 'leave_credit_year_initialization')->where('employee_id', 202)->count());
        self::assertSame(0, DB::table('employee_leave_credit_policy_assignments')->count()); self::assertSame(1, DB::table('leave_credit_policy_settings')->count()); self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_manual_opening_is_previewed_frozen_and_audited(): void
    {
        $employee = $this->makeEmployee(241);
        $policy = $this->policy('Manual Opening');
        $this->setDefault($policy);
        $manual = [
            'manual_opening_vl' => '0.500',
            'manual_opening_sl' => '0.250',
            'manual_opening_sil' => '0.125',
            'manual_opening_reason' => 'Approved opening balance correction.',
        ];

        $preview = $this->actingAs($this->initializer)
            ->postJson(route('setup.leave-credit-year-initialization.preview-input', $employee), $manual)
            ->assertOk()
            ->assertJsonPath('data.manual_opening_vl', '0.500')
            ->assertJsonPath('data.manual_opening_sl', '0.250')
            ->assertJsonPath('data.manual_opening_sil', '0.125')
            ->json('data');

        $this->actingAs($this->initializer)
            ->postJson(route('setup.leave-credit-year-initialization.initialize', $employee), array_merge($manual, [
                'fingerprint' => $preview['fingerprint'],
            ]))
            ->assertCreated();

        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->first();
        self::assertSame('0.500', (string) $snapshot->manual_opening_adjustment_vl);
        self::assertSame('0.250', (string) $snapshot->manual_opening_adjustment_sl);
        self::assertSame('0.125', (string) $snapshot->manual_opening_adjustment_sil);
        self::assertSame('Approved opening balance correction.', $snapshot->manual_opening_reason);
        self::assertSame('0.500', (string) DB::table('emleaverec')->where('id', $snapshot->emleaverec_id)->value('remvleave'));

        $audit = (string) DB::table('ulog')
            ->where('module_key', 'leave_credit_year_initialization')
            ->where('action_key', 'initialize')
            ->value('activity');
        self::assertStringContainsString('manual_opening_vl=0.500', $audit);
        self::assertStringContainsString('manual_opening_reason=Approved opening balance correction.', $audit);
    }

    public function test_manual_opening_preview_allows_missing_reason(): void
    {
        $employee = $this->makeEmployee(242);
        $this->setDefault($this->policy('Manual Opening Reason Optional'));

        $this->actingAs($this->initializer)
            ->postJson(route('setup.leave-credit-year-initialization.preview-input', $employee), [
                'manual_opening_vl' => '3.000',
                'manual_opening_sl' => '3.000',
                'manual_opening_sil' => '3.000',
                'manual_opening_reason' => '',
            ])
            ->assertOk()
            ->assertJsonPath('data.manual_opening_vl', '3.000')
            ->assertJsonPath('data.manual_opening_sl', '3.000')
            ->assertJsonPath('data.manual_opening_sil', '3.000')
            ->assertJsonPath('data.manual_opening_reason', null);
    }

    public function test_resolver_hierarchy_future_override_no_policy_invalid_and_annual_resolution(): void
    {
        $employee = $this->makeEmployee(203); $default = $this->policy('Default'); $override = $this->policy('Override'); $this->setDefault($default);
        $this->assign($employee, $override, 2027);
        $this->preview($employee)->assertJsonPath('data.resolution_source', 'company_default')->assertJsonPath('data.policy.id', $default->id);
        DB::table('employee_leave_credit_policy_assignments')->where('employee_id', 203)->update(['effective_from_year' => 2026]);
        $this->preview($employee)->assertJsonPath('data.resolution_source', 'employee_override')->assertJsonPath('data.policy.id', $override->id);
        DB::table('leave_credit_policies')->where('id', $override->id)->update(['is_active' => 0]);
        $this->preview($employee)->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.blocker_code', 'invalid_policy_resolution');
        DB::table('employee_leave_credit_policy_assignments')->delete(); DB::table('leave_credit_policy_settings')->delete();
        $this->preview($employee)->assertJsonPath('data.blocker_code', 'no_policy');
        $annual = $this->policy('Annual', ['accrual_method' => 'annual_upfront', 'annual_proration_method' => 'full_grant']); $this->setDefault($annual);
        $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.accrual_method', 'annual_upfront')
            ->assertJsonPath('data.calculated_annual_grant_vl', '1.000')
            ->assertJsonPath('data.calculated_annual_grant_sl', '1.000');
    }

    public function test_annual_upfront_initialization_freezes_grants_and_keeps_monthly_legacy_fields_zero(): void
    {
        $employee = $this->makeEmployee(230, 1230, '2020-01-01');
        $policy = $this->policy('Annual P8', [
            'accrual_method' => 'annual_upfront', 'vl_credit_amount' => '15.000', 'sl_credit_amount' => '5.000',
            'effectivity_basis' => 'configured_month', 'effectivity_month' => 9,
            'annual_proration_method' => 'remaining_months',
        ]);
        $this->setDefault($policy);

        $preview = $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.resolved_effectivity_month', 9)
            ->assertJsonPath('data.calculated_annual_grant_vl', '5.000')
            ->assertJsonPath('data.calculated_annual_grant_sl', '1.667')
            ->json('data');

        $this->initialize($employee, $preview)->assertCreated();
        $credit = DB::table('emleaverec')->where('emid', 1230)->where('yrleave', 2026)->first();
        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', 230)->where('credit_year', 2026)->first();

        self::assertSame('0.000', (string) $credit->vacleave);
        self::assertSame('0.000', (string) $credit->sickleave);
        self::assertSame(9, (int) $credit->montheffect);
        self::assertSame('annual_upfront', $snapshot->accrual_method);
        self::assertSame('15.000', (string) $snapshot->vl_credit_amount);
        self::assertSame('5.000', (string) $snapshot->sl_credit_amount);
        self::assertSame('remaining_months', $snapshot->annual_proration_method);
        self::assertSame('5.000', (string) $snapshot->calculated_annual_grant_vl);
        self::assertSame('1.667', (string) $snapshot->calculated_annual_grant_sl);

        $balance = app(LeaveCreditBalanceService::class);
        self::assertSame(0, $balance->calculate($employee->fresh(), 2026, '2026-08-31')['earned_vl_units']);
        self::assertSame(5000, $balance->calculate($employee->fresh(), 2026, '2026-09-01')['earned_vl_units']);
        self::assertSame(1667, $balance->calculate($employee->fresh(), 2026, '2026-09-01')['earned_sl_units']);
    }

    public function test_identity_and_target_integrity_states_block_or_report_initialized(): void
    {
        $policy = $this->policy('Identity Default'); $this->setDefault($policy);
        $missing = $this->makeEmployee(204); DB::table('employee')->where('id', 204)->update(['dtrid' => null]); $missing->refresh();
        $this->preview($missing)->assertJsonPath('data.blocker_code', 'missing_dtr_identity');
        $ambiguous = $this->makeEmployee(205, 1205); $this->makeEmployee(206, 1205); $this->preview($ambiguous)->assertJsonPath('data.blocker_code', 'ambiguous_dtr_identity');
        $partial = $this->makeEmployee(207); DB::table('emleaverec')->insert($this->creditData(1207, 2026));
        $this->preview($partial)->assertJsonPath('data.blocker_code', 'partial_state');
        DB::table('emleaverec')->delete();
        $initialized = $this->makeEmployee(208); $this->legacySnapshot($initialized, 2026);
        $this->preview($initialized)->assertJsonPath('data.status', 'initialized')->assertJsonPath('data.resolution_source_label', 'Legacy Monthly');
        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.initialize', $initialized), ['fingerprint' => 'not-a-token'])
            ->assertStatus(409)->assertJsonPath('category', 'stale_preview');
    }

    public function test_additional_partial_duplicate_and_mismatched_target_states_are_blocked(): void
    {
        $policy = $this->policy('Integrity'); $this->setDefault($policy);
        $duplicate = $this->makeEmployee(226); DB::table('emleaverec')->insert([$this->creditData(1226, 2026), $this->creditData(1226, 2026)]);
        $this->preview($duplicate)->assertJsonPath('data.blocker_code', 'duplicate_credit');

        DB::table('emleaverec')->delete();
        $mismatch = $this->makeEmployee(227); $foreignCreditId = DB::table('emleaverec')->insertGetId($this->creditData(9999, 2026));
        DB::table('emleaverec')->insert($this->creditData(1227, 2026));
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $foreignCreditId, 'employee_id' => 227, 'employee_dtr_id_snapshot' => 1227, 'employee_code_snapshot' => 'E227',
            'credit_year' => 2026, 'policy_id' => null, 'policy_name_snapshot' => 'Legacy Monthly', 'source' => 'legacy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => 1, 'sl_credit_amount' => 1, 'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1,
            'opening_vl' => 0, 'opening_sl' => 0,
        ]);
        $this->preview($mismatch)->assertJsonPath('data.blocker_code', 'identity_mismatch');

        DB::statement('SET FOREIGN_KEY_CHECKS=0'); DB::table('leave_credit_year_snapshots')->delete(); DB::table('emleaverec')->delete();
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => 99999, 'employee_id' => 227, 'employee_dtr_id_snapshot' => 1227, 'employee_code_snapshot' => 'E227',
            'credit_year' => 2026, 'policy_id' => null, 'policy_name_snapshot' => 'Legacy Monthly', 'source' => 'legacy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => 1, 'sl_credit_amount' => 1, 'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1,
            'opening_vl' => 0, 'opening_sl' => 0,
        ]); DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->preview($mismatch)->assertJsonPath('data.blocker_code', 'partial_state');
    }

    public function test_effectivity_mapping_is_strict_and_january_is_explicit(): void
    {
        $calendar = $this->makeEmployee(209); $policy = $this->policy('Calendar'); $this->setDefault($policy);
        $preview = $this->preview($calendar)->assertJsonPath('data.resolved_effectivity_month', 1)->json('data');
        $this->initialize($calendar, $preview)->assertCreated();
        self::assertSame(1, (int) DB::table('emleaverec')->where('emid', 1209)->value('montheffect'));

        $hire = $this->makeEmployee(210, 1210, '2026-04-15'); DB::table('leave_credit_policies')->where('id', $policy->id)->update(['effectivity_basis' => 'hire_month']);
        $this->preview($hire)->assertJsonPath('data.resolved_effectivity_month', 4);
        $later = $this->makeEmployee(211, 1211, '2020-04-15'); $this->preview($later)->assertJsonPath('data.resolved_effectivity_month', 1);
        $missing = $this->makeEmployee(212, 1212, null); $this->preview($missing)->assertJsonPath('data.blocker_code', 'invalid_entrydate');
        $invalid = $this->makeEmployee(213, 1213, '2024-02-31'); $this->preview($invalid)->assertJsonPath('data.blocker_code', 'invalid_entrydate');
        $future = $this->makeEmployee(214, 1214, '2027-01-01'); $this->preview($future)->assertJsonPath('data.blocker_code', 'before_hire_year');
    }

    public function test_carryover_uses_exact_prior_remaining_caps_and_independent_modes(): void
    {
        $employee = $this->makeEmployee(215, 1215, '2020-01-01');
        $policy = $this->policy('Carryover', ['vl_carryover_enabled' => true, 'vl_carryover_limit' => '8.125', 'sl_carryover_enabled' => true, 'sl_carryover_limit' => null]); $this->setDefault($policy);
        $this->legacySnapshot($employee, 2025, ['vacleave' => '1.125', 'sickleave' => '0.625', 'remvleave' => '1.000', 'remsleave' => '2.000']);
        DB::table('leaveconsume')->insert(['emid' => 215, 'dateeffect' => '2025-06-01', 'vl' => '1.375', 'sl' => '0.125']);
        $preview = $this->preview($employee)->assertJsonPath('data.status', 'ready')->json('data');
        // VL remaining is 1 + 12(1.125) - 1.375 = 13.125, capped at 8.125.
        self::assertSame('13.125', $preview['prior_remaining_vl']); self::assertSame('8.125', $preview['carryover_vl']);
        self::assertSame('9.375', $preview['prior_remaining_sl']); self::assertSame('9.375', $preview['carryover_sl']);
        $this->initialize($employee, $preview)->assertCreated();
        $snapshot = DB::table('leave_credit_year_snapshots')->where('credit_year', 2026)->first();
        self::assertSame('8.125', $snapshot->carryover_vl); self::assertSame('9.375', $snapshot->carryover_sl);
        self::assertSame('8.125', $snapshot->opening_vl); self::assertSame('9.375', $snapshot->opening_sl);
    }

    public function test_pending_reservation_and_no_prior_history_rules_are_safe(): void
    {
        $employee = $this->makeEmployee(216, 1216, '2020-01-01'); $policy = $this->policy('Unlimited', ['vl_carryover_enabled' => true]); $this->setDefault($policy);
        $this->legacySnapshot($employee, 2025);
        DB::table('leavefile')->insert(['emid' => 216, 'filingdate' => '2025-12-01', 'dincfdate' => '2025-12-10', 'vlnoday' => '0.500', 'slnoday' => 0, 'apprec' => 1, 'hrrev' => 0]);
        $this->preview($employee)->assertJsonPath('data.blocker_code', 'pending_prior_reservations');

        $established = $this->makeEmployee(217, 1217, '2020-01-01'); $this->preview($established)->assertJsonPath('data.blocker_code', 'prior_history_missing');
        $unknown = $this->makeEmployee(218, 1218, null); $this->preview($unknown)->assertJsonPath('data.blocker_code', 'prior_history_unproven');
        $newHire = $this->makeEmployee(219, 1219, '2026-02-01'); $this->preview($newHire)->assertJsonPath('data.status', 'ready')->assertJsonPath('data.carryover_vl', '0.000');

        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['vl_carryover_enabled' => 0, 'vl_carryover_limit' => null]);
        $noHistoryNeeded = $this->makeEmployee(220, 1220, null); $this->preview($noHistoryNeeded)->assertJsonPath('data.status', 'ready')->assertJsonPath('data.carryover_vl', '0.000');
    }

    public function test_carryover_modes_are_independent_cap_above_remaining_and_negative_is_zero(): void
    {
        $employee = $this->makeEmployee(228, 1228, '2020-01-01');
        $policy = $this->policy('Independent', ['vl_carryover_enabled' => false, 'sl_carryover_enabled' => true, 'sl_carryover_limit' => '99.000']); $this->setDefault($policy);
        $this->legacySnapshot($employee, 2025, ['vacleave' => '0.000', 'sickleave' => '0.000', 'remvleave' => '3.000', 'remsleave' => '2.125']);
        $preview = $this->preview($employee)->json('data');
        self::assertSame('0.000', $preview['carryover_vl']); self::assertSame('2.125', $preview['carryover_sl']);
        self::assertSame('disabled', $preview['vl_carryover']['mode']); self::assertSame('capped', $preview['sl_carryover']['mode']);

        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['vl_carryover_enabled' => 1, 'vl_carryover_limit' => null, 'sl_carryover_enabled' => 0, 'sl_carryover_limit' => null]);
        DB::table('leaveconsume')->insert(['emid' => 228, 'dateeffect' => '2025-02-01', 'vl' => '4.000', 'sl' => 0]);
        $negative = $this->preview($employee)->json('data');
        self::assertSame('-1.000', $negative['prior_remaining_vl']); self::assertSame('0.000', $negative['carryover_vl']); self::assertSame('0.000', $negative['carryover_sl']);
    }

    public function test_stale_policy_default_assignment_and_prior_balance_are_rejected_without_writes(): void
    {
        $employee = $this->makeEmployee(221, 1221, '2020-01-01'); $policy = $this->policy('Stale'); $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data');
        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['vl_credit_amount' => '2.000', 'updated_at' => now()->addSecond()]);
        $this->initialize($employee, $preview)->assertStatus(409)->assertJsonPath('category', 'stale_preview');
        self::assertSame(0, DB::table('emleaverec')->count());

        $preview = $this->preview($employee)->json('data'); $other = $this->policy('Other'); DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $other->id, 'updated_at' => now()->addSeconds(2)]);
        $this->initialize($employee, $preview)->assertStatus(409); self::assertSame(0, DB::table('emleaverec')->count());

        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $policy->id]); $override = $this->policy('Override');
        $preview = $this->preview($employee)->json('data'); $this->assign($employee, $override, 2026);
        $this->initialize($employee, $preview)->assertStatus(409); self::assertSame(0, DB::table('emleaverec')->count());
    }

    public function test_stale_prior_balance_and_repeat_confirmation_leave_exactly_one_pair(): void
    {
        $employee = $this->makeEmployee(224, 1224, '2020-01-01');
        $policy = $this->policy('Prior Material', ['vl_carryover_enabled' => true]); $this->setDefault($policy);
        $this->legacySnapshot($employee, 2025);
        $preview = $this->preview($employee)->json('data');
        $priorSnapshotId = DB::table('leave_credit_year_snapshots')->where('credit_year', 2025)->value('id');
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $priorSnapshotId, 'effective_date' => '2025-12-31', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'reason' => 'P5 stale test', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        $this->initialize($employee, $preview)->assertStatus(409)->assertJsonPath('category', 'stale_preview');
        self::assertSame(0, DB::table('emleaverec')->where('yrleave', 2026)->count());

        $fresh = $this->preview($employee)->json('data');
        $this->initialize($employee, $fresh)->assertCreated();
        $this->initialize($employee, $fresh)->assertStatus(409)->assertJsonPath('category', 'already_initialized');
        self::assertSame(1, DB::table('emleaverec')->where('yrleave', 2026)->count());
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->where('credit_year', 2026)->count());
    }

    public function test_snapshot_failure_rolls_back_credit_and_success_freezes_against_later_configuration_changes(): void
    {
        $employee = $this->makeEmployee(222); $policy = $this->policy('Frozen'); $this->setDefault($policy); $preview = $this->preview($employee)->json('data');
        DB::unprepared("CREATE TRIGGER p5_fail_snapshot BEFORE INSERT ON leave_credit_year_snapshots FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced test failure'");
        $this->initialize($employee, $preview)->assertStatus(500)->assertJsonPath('message', 'Unable to initialize the leave-credit year. Please review the current preview and try again.');
        self::assertSame(0, DB::table('emleaverec')->count()); self::assertSame(0, DB::table('leave_credit_year_snapshots')->count()); self::assertSame(0, DB::table('ulog')->where('module_key', 'leave_credit_year_initialization')->count());
        DB::unprepared('DROP TRIGGER p5_fail_snapshot');
        DB::unprepared("CREATE TRIGGER p5_fail_audit BEFORE INSERT ON ulog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced audit failure'");
        $preview = $this->preview($employee)->json('data');
        $this->initialize($employee, $preview)->assertStatus(500);
        self::assertSame(0, DB::table('emleaverec')->count()); self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        DB::unprepared('DROP TRIGGER p5_fail_audit');
        $preview = $this->preview($employee)->json('data'); $this->initialize($employee, $preview)->assertCreated();
        $before = (array) DB::table('leave_credit_year_snapshots')->first();
        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['name' => 'Renamed', 'vl_credit_amount' => '9.000', 'effectivity_basis' => 'configured_month', 'effectivity_month' => 9]);
        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => null]);
        self::assertSame($before, (array) DB::table('leave_credit_year_snapshots')->first());
    }

    public function test_policy_initialized_year_is_read_by_phase_b_and_legacy_editor_cannot_mutate_it(): void
    {
        $employee = $this->makeEmployee(223); $policy = $this->policy('Phase B', ['vl_credit_amount' => '1.250', 'sl_credit_amount' => '0.500', 'effectivity_basis' => 'configured_month', 'effectivity_month' => 9]); $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data'); $this->initialize($employee, $preview)->assertCreated();
        $balance = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-09-30');
        self::assertTrue($balance['configured']); self::assertSame('policy', $balance['snapshot_source']); self::assertSame(1, $balance['earned_months']);
        self::assertSame(1250, $balance['earned_vl_units']); self::assertSame(500, $balance['earned_sl_units']);
        self::assertSame(1250, $balance['remaining_vl_units']); self::assertSame(1250, $balance['available_vl_units']);
        $before = (array) DB::table('emleaverec')->first();
        $this->actingAs($this->initializer)->postJson(route('transaction.employee.leave_credit.save'), [
            'year' => 2026, 'items' => [['employee_id' => 223, 'rem_vl' => 99, 'rem_sl' => 99, 'monthly_vl' => 99, 'monthly_sl' => 99, 'effectivity' => 'January']],
        ])->assertForbidden();
        // Exercise the controller guard with its existing permission, not the P5 permission.
        $role = Role::create(['name' => 'Legacy Credit Editor', 'guard_name' => 'web', 'is_employee_role' => false]);
        $legacyPermission = Permission::query()->where('name', 'update leave credit')->first();
        if ($legacyPermission === null) $legacyPermission = $this->permission('update leave credit', 'admin');
        $role->givePermissionTo($legacyPermission); $editor = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'legacy-editor'); $editor->assignRole($role);
        $this->actingAs($editor)->postJson(route('transaction.employee.leave_credit.save'), [
            'year' => 2026, 'items' => [['employee_id' => 223, 'rem_vl' => 99, 'rem_sl' => 99, 'monthly_vl' => 99, 'monthly_sl' => 99, 'effectivity' => 'January']],
        ])->assertStatus(422)->assertJsonPath('message', 'Policy-initialized leave-credit years cannot be changed in the legacy Leave Credit editor.');
        self::assertSame($before, (array) DB::table('emleaverec')->first());

        $legacyEmployee = $this->makeEmployee(225); $this->legacySnapshot($legacyEmployee, 2026);
        $this->actingAs($editor)->postJson(route('transaction.employee.leave_credit.save'), [
            'year' => 2026, 'items' => [['employee_id' => 225, 'rem_vl' => '2.125', 'rem_sl' => '1.500', 'monthly_vl' => '1.250', 'monthly_sl' => '0.750', 'effectivity' => 'January']],
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('emleaverec', ['emid' => 1225, 'yrleave' => 2026, 'remvleave' => '2.125', 'vacleave' => '1.250']);
    }

    public function test_phase_b_consumption_reservation_precision_and_configuration_changes_do_not_rewrite_snapshot(): void
    {
        $employee = $this->makeEmployee(229); $policy = $this->policy('Integrated', ['vl_credit_amount' => '1.250', 'sl_credit_amount' => '0.500', 'effectivity_basis' => 'configured_month', 'effectivity_month' => 9]); $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data'); $this->initialize($employee, $preview)->assertCreated();
        DB::table('leaveconsume')->insert(['emid' => 229, 'dateeffect' => '2026-09-15', 'vl' => '0.250', 'sl' => '0.125']);
        DB::table('leavefile')->insert(['emid' => 229, 'filingdate' => '2026-09-20', 'dincfdate' => '2026-09-20', 'vlnoday' => '0.125', 'slnoday' => '0.125', 'apprec' => 1, 'hrrev' => 0]);
        $balance = app(LeaveCreditBalanceService::class)->calculate($employee->fresh(), 2026, '2026-09-30');
        self::assertSame(1, $balance['earned_months']); self::assertSame(1250, $balance['earned_vl_units']); self::assertSame(500, $balance['earned_sl_units']);
        self::assertSame(1000, $balance['remaining_vl_units']); self::assertSame(375, $balance['remaining_sl_units']);
        self::assertSame(125, $balance['reserved_vl_units']); self::assertSame(125, $balance['reserved_sl_units']);
        self::assertSame(875, $balance['available_vl_units']); self::assertSame(250, $balance['available_sl_units']);
        $before = (array) DB::table('leave_credit_year_snapshots')->where('credit_year', 2026)->first();
        $other = $this->policy('Later Override'); $this->assign($employee, $other, 2027); DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $other->id]);
        self::assertSame($before, (array) DB::table('leave_credit_year_snapshots')->where('credit_year', 2026)->first());
        self::assertSame(1, DB::table('employee_leave_credit_policy_assignments')->count()); self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_pristine_current_year_policy_initialization_can_be_reset_and_reinitialized(): void
    {
        $employee = $this->makeEmployee(231);
        $first = $this->policy('Reset First');
        $this->setDefault($first);

        $preview = $this->preview($employee)->assertJsonPath('data.status', 'ready')->json('data');
        $this->initialize($employee, $preview)->assertCreated();
        $initialized = $this->preview($employee)
            ->assertJsonPath('data.status', 'initialized')
            ->assertJsonPath('data.reset_eligible', true)
            ->json('data');
        self::assertIsString($initialized['reset_fingerprint']);

        $response = $this->actingAs($this->initializer)->postJson(
            route('setup.leave-credit-year-initialization.reset', $employee),
            ['fingerprint' => $initialized['reset_fingerprint'], 'reason' => 'Correct an accidental policy selection.']
        );

        $response->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.policy.name', 'Reset First');
        self::assertSame(0, DB::table('emleaverec')->count());
        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(1, DB::table('ulog')->where('module_key', 'leave_credit_year_initialization')->where('action_key', 'reset')->count());

        $second = $this->policy('Reset Second');
        $this->setDefault($second);
        $repreview = $this->preview($employee)->assertJsonPath('data.status', 'ready')->assertJsonPath('data.policy.name', 'Reset Second')->json('data');
        $this->initialize($employee, $repreview)->assertCreated();
        self::assertSame(1, DB::table('emleaverec')->count());
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame('Reset Second', DB::table('leave_credit_year_snapshots')->value('policy_name_snapshot'));
    }

    public function test_reset_requires_reason_and_blocks_non_pristine_initializations(): void
    {
        $employee = $this->makeEmployee(232);
        $policy = $this->policy('Reset Blocked');
        $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data');
        $this->initialize($employee, $preview)->assertCreated();
        $initialized = $this->preview($employee)->json('data');

        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $initialized['reset_fingerprint'], 'reason' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors('reason');

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => DB::table('leave_credit_year_snapshots')->value('id'),
            'effective_date' => '2026-09-03', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'reason' => 'Protect reset test', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);
        $blocked = $this->preview($employee)->assertJsonPath('data.reset_eligible', false)->assertJsonPath('data.reset_blocker_code', 'adjustments_exist')->json('data');
        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $blocked['reset_fingerprint'] ?? $initialized['reset_fingerprint'], 'reason' => 'Try blocked reset',
        ])->assertStatus(422)->assertJsonPath('category', 'adjustments_exist');
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
    }

    public function test_pristine_current_year_legacy_initialization_can_be_reset_and_reinitialized_under_current_policy(): void
    {
        $employee = $this->makeEmployee(233);
        $policy = $this->policy('Legacy Replacement');
        $this->setDefault($policy);
        $this->legacySnapshot($employee, 2026);

        $legacyPreview = $this->preview($employee)
            ->assertJsonPath('data.status', 'initialized')
            ->assertJsonPath('data.resolution_source', 'legacy')
            ->assertJsonPath('data.reset_eligible', true)
            ->json('data');
        self::assertIsString($legacyPreview['reset_fingerprint']);

        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $legacyPreview['reset_fingerprint'],
            'reason' => 'Replace an unused Legacy Monthly initialization.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.policy.name', 'Legacy Replacement');

        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(0, DB::table('emleaverec')->count());
        $audit = (string) DB::table('ulog')
            ->where('module_key', 'leave_credit_year_initialization')
            ->where('action_key', 'reset')
            ->value('activity');
        self::assertStringContainsString('source=legacy', $audit);
        self::assertStringContainsString('policy_id=null', $audit);
        self::assertStringContainsString('policy_name=Legacy Monthly', $audit);
        self::assertStringContainsString('reason=Replace an unused Legacy Monthly initialization.', $audit);

        $repreview = $this->preview($employee)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.policy.name', 'Legacy Replacement')
            ->json('data');
        $this->initialize($employee, $repreview)->assertCreated();
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->where('source', 'policy')->count());
        self::assertSame(1, DB::table('emleaverec')->count());
    }

    public function test_used_current_year_legacy_initialization_remains_non_resettable(): void
    {
        $employee = $this->makeEmployee(234);
        $this->legacySnapshot($employee, 2026);
        $snapshotId = (int) DB::table('leave_credit_year_snapshots')->value('id');

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2026-09-03',
            'vl_amount' => '0.125',
            'sl_amount' => '0.000',
            'reason' => 'Legacy use blocks reset',
            'created_by' => $this->initializer->id,
            'created_at' => now(),
        ]);

        $legacyPreview = $this->preview($employee)
            ->assertJsonPath('data.status', 'initialized')
            ->assertJsonPath('data.reset_eligible', false)
            ->assertJsonPath('data.reset_blocker_code', 'adjustments_exist')
            ->json('data');
        self::assertNull($legacyPreview['reset_fingerprint']);
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(1, DB::table('emleaverec')->count());
    }

    public function test_transaction_balance_response_exposes_strategy_neutral_policy_row_data(): void
    {
        $employee = $this->makeEmployee(237);
        $policy = $this->policy('Transaction Annual', [
            'accrual_method' => 'annual_upfront',
            'annual_proration_method' => 'full_grant',
        ]);
        $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data');
        $this->initialize($employee, $preview)->assertCreated();

        $role = $this->role('Transaction Balance Viewer', false);
        $role->givePermissionTo($this->permission('view leave credit', 'admin'));
        $viewer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'transaction-balance-viewer');
        $viewer->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $row = $this->actingAs($viewer)->getJson(route('transaction.employee.leave_credit.list', ['year' => 2026]))
            ->assertOk()->json('data.0');

        foreach (['source', 'source_label', 'policy_id', 'policy_name', 'accrual_method', 'accrual_method_label', 'earned_vl', 'earned_sl', 'consumed_vl', 'consumed_sl', 'adjustment_vl', 'adjustment_sl', 'remaining_vl', 'remaining_sl', 'available_vl', 'available_sl', 'remaining_value', 'effectivity_label', 'effectivity_month', 'editable'] as $key) {
            self::assertArrayHasKey($key, $row);
        }
        self::assertSame('policy', $row['source']);
        self::assertSame('Policy Snapshot', $row['source_label']);
        self::assertSame('Transaction Annual', $row['policy_name']);
        self::assertSame('annual_upfront', $row['accrual_method']);
        self::assertSame('Annual Upfront', $row['accrual_method_label']);
        self::assertFalse($row['editable']);
    }

    public function test_transaction_balance_list_handles_monthly_annual_legacy_uninitialized_and_integrity_rows(): void
    {
        $monthlyEmployee = $this->makeEmployee(250);
        $annualEmployee = $this->makeEmployee(251);
        $legacyEmployee = $this->makeEmployee(252);
        $uninitializedEmployee = $this->makeEmployee(253);
        $integrityEmployee = $this->makeEmployee(254);

        $monthly = $this->policy('Transaction Monthly');
        $this->setDefault($monthly);
        $this->initialize($monthlyEmployee, $this->preview($monthlyEmployee)->json('data'))->assertCreated();

        $annual = $this->policy('Transaction Annual Mixed', [
            'accrual_method' => 'annual_upfront',
            'annual_proration_method' => 'full_grant',
        ]);
        $this->setDefault($annual);
        $this->initialize($annualEmployee, $this->preview($annualEmployee)->json('data'))->assertCreated();
        $this->legacySnapshot($legacyEmployee, 2026);
        DB::table('emleaverec')->insert($this->creditData((int) $integrityEmployee->dtrid, 2026));
        DB::table('emleaverec')->insert($this->creditData((int) $integrityEmployee->dtrid, 2026));

        $role = $this->role('Mixed Transaction Balance Viewer', false);
        $role->givePermissionTo($this->permission('view leave credit', 'admin'));
        $viewer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'mixed-transaction-balance-viewer');
        $viewer->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $response = $this->actingAs($viewer)
            ->getJson(route('transaction.employee.leave_credit.list', ['year' => 2026]))
            ->assertOk()
            ->assertJsonCount(5, 'data');
        $rows = collect($response->json('data'))->keyBy('employee_id');

        self::assertSame('monthly', $rows[$monthlyEmployee->id]['accrual_method']);
        self::assertSame('annual_upfront', $rows[$annualEmployee->id]['accrual_method']);
        self::assertSame('legacy', $rows[$legacyEmployee->id]['source']);
        self::assertSame('monthly', $rows[$legacyEmployee->id]['accrual_method']);
        self::assertNull($rows[$uninitializedEmployee->id]['source']);
        self::assertNull($rows[$uninitializedEmployee->id]['accrual_method']);
        self::assertSame('Not configured', $rows[$uninitializedEmployee->id]['source_label']);
        self::assertTrue($rows[$integrityEmployee->id]['integrity_error']);
        self::assertArrayHasKey('accrual_method', $rows[$integrityEmployee->id]);

        foreach ($rows as $row) {
            foreach (['earned_vl', 'earned_sl', 'consumed_vl', 'consumed_sl', 'adjustment_vl', 'adjustment_sl', 'remaining_vl', 'remaining_sl', 'available_vl', 'available_sl', 'remaining_value', 'effectivity_month', 'as_of_date'] as $field) {
                self::assertArrayHasKey($field, $row);
            }
        }
    }

    public function test_pristine_annual_upfront_initialization_uses_the_same_reset_boundary(): void
    {
        $employee = $this->makeEmployee(238);
        $policy = $this->policy('Reset Annual', [
            'accrual_method' => 'annual_upfront',
            'annual_proration_method' => 'full_grant',
        ]);
        $this->setDefault($policy);
        $preview = $this->preview($employee)->json('data');
        $this->initialize($employee, $preview)->assertCreated();
        $initialized = $this->preview($employee)->assertJsonPath('data.accrual_method', 'annual_upfront')->json('data');

        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $initialized['reset_fingerprint'], 'reason' => 'Correct annual policy initialization.',
        ])->assertOk()->assertJsonPath('data.status', 'ready');

        $audit = (string) DB::table('ulog')->where('module_key', 'leave_credit_year_initialization')->where('action_key', 'reset')->value('activity');
        self::assertStringContainsString('calculated_annual_grant_vl=', $audit);
        self::assertStringContainsString('calculated_annual_grant_sl=', $audit);
        self::assertStringContainsString('carryover_vl=', $audit);
        self::assertStringContainsString('carryover_sl=', $audit);
        self::assertStringContainsString('manual_opening_adjustment_vl=', $audit);
        self::assertStringContainsString('actor_user_id=', $audit);

        self::assertSame(0, DB::table('emleaverec')->count());
        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
    }

    public function test_finalized_consumption_and_active_reservations_block_pristine_reset(): void
    {
        $employee = $this->makeEmployee(239);
        $policy = $this->policy('Reset Dependencies');
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();
        $initialized = $this->preview($employee)->json('data');

        DB::table('leaveconsume')->insert(['emid' => 239, 'dateeffect' => '2026-09-03', 'vl' => '0.125', 'sl' => '0.000']);
        $this->preview($employee)->assertJsonPath('data.reset_eligible', false)->assertJsonPath('data.reset_blocker_code', 'consumption_exists');
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());

        DB::table('leaveconsume')->delete();
        DB::table('leavefile')->insert(['emid' => 239, 'filingdate' => '2026-09-03', 'dincfdate' => '2026-09-10', 'vlnoday' => '0.125', 'slnoday' => '0.000', 'apprec' => 1, 'hrrev' => 0]);
        $blocked = $this->preview($employee)->assertJsonPath('data.reset_eligible', false)->assertJsonPath('data.reset_blocker_code', 'reservations_exist')->json('data');
        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $blocked['reset_fingerprint'] ?? $initialized['reset_fingerprint'], 'reason' => 'Attempt blocked reset.',
        ])->assertStatus(422)->assertJsonPath('category', 'reservations_exist');
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
    }

    public function test_reset_rejects_a_stale_fingerprint_when_activity_appears_after_preview(): void
    {
        $employee = $this->makeEmployee(240);
        $policy = $this->policy('Reset Stale Activity');
        $this->setDefault($policy);
        $this->initialize($employee, $this->preview($employee)->json('data'))->assertCreated();
        $initialized = $this->preview($employee)->json('data');

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => DB::table('leave_credit_year_snapshots')->value('id'),
            'effective_date' => '2026-09-03', 'vl_amount' => '0.125', 'sl_amount' => '0.000',
            'reason' => 'Appeared after reset preview', 'created_by' => $this->initializer->id, 'created_at' => now(),
        ]);

        $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.reset', $employee), [
            'fingerprint' => $initialized['reset_fingerprint'], 'reason' => 'Reset after stale preview.',
        ])->assertStatus(409)->assertJsonPath('category', 'stale_preview');

        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(1, DB::table('emleaverec')->count());
    }

    private function preview($employee)
    {
        return $this->actingAs($this->initializer)->getJson(route('setup.leave-credit-year-initialization.preview', $employee));
    }

    private function initialize($employee, array $preview)
    {
        return $this->actingAs($this->initializer)->postJson(route('setup.leave-credit-year-initialization.initialize', $employee), ['fingerprint' => $preview['fingerprint']]);
    }

    private function makeEmployee(int $id, ?int $dtrId = null, ?string $entrydate = '2020-01-01')
    {
        $this->employee($id); DB::table('employee')->where('id', $id)->update(['dtrid' => $dtrId ?? $id + 1000, 'emrem' => 1, 'entrydate' => $entrydate]);
        return EmployeeModel::query()->findOrFail($id);
    }

    /** @param array<string, mixed> $overrides */
    private function policy(string $name, array $overrides = []): LeaveCreditPolicy
    {
        return LeaveCreditPolicy::query()->create(array_replace([
            'name' => $name, 'description' => null, 'accrual_method' => 'monthly', 'vl_credit_amount' => '1.000', 'sl_credit_amount' => '1.000',
            'effectivity_basis' => 'calendar_year', 'effectivity_month' => null, 'annual_proration_method' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null, 'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'is_active' => true, 'created_by' => $this->initializer->id, 'updated_by' => $this->initializer->id,
        ], $overrides));
    }

    private function setDefault(LeaveCreditPolicy $policy): void
    {
        DB::table('leave_credit_policy_settings')->updateOrInsert(['id' => 1], ['default_policy_id' => $policy->id, 'updated_by' => $this->initializer->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assign($employee, LeaveCreditPolicy $policy, int $year): void
    {
        EmployeeLeaveCreditPolicyAssignment::query()->create(['employee_id' => $employee->id, 'policy_id' => $policy->id, 'effective_from_year' => $year, 'assigned_by' => $this->initializer->id, 'assigned_at' => now()]);
    }

    /** @param array<string, mixed> $overrides */
    private function legacySnapshot($employee, int $year, array $overrides = []): void
    {
        $data = array_replace($this->creditData((int) $employee->dtrid, $year), $overrides);
        $creditId = DB::table('emleaverec')->insertGetId($data);
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id, 'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode, 'credit_year' => $year, 'policy_id' => null, 'policy_name_snapshot' => 'Legacy Monthly',
            'source' => 'legacy', 'accrual_method' => 'monthly', 'vl_credit_amount' => $data['vacleave'], 'sl_credit_amount' => $data['sickleave'],
            'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1, 'opening_vl' => $data['remvleave'], 'opening_sl' => $data['remsleave'],
        ]);
    }

    /** @return array<string, mixed> */
    private function creditData(int $dtrId, int $year): array
    {
        return ['emid' => $dtrId, 'yrleave' => $year, 'remvleave' => '0.000', 'remsleave' => '0.000', 'vacleave' => '1.000', 'sickleave' => '1.000', 'montheffect' => 1];
    }
}
