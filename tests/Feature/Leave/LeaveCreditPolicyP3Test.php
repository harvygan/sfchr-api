<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditPolicyP3Test extends AuthorizationContextTestCase
{
    private UserModel $admin;

    private UserModel $viewOnly;

    protected function setUp(): void
    {
        parent::setUp();

        // The shared authorization fixture uses Laravel's unsigned increments;
        // P1/P2 intentionally references these legacy keys as signed INT.
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');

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
        foreach ([
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
            '2026_09_16_000001_add_leave_credit_monetization_policy_fields.php',
            '2026_09_17_000001_add_leave_credit_value_and_dtr_policy_fields.php',
            '2026_09_17_000002_add_leave_credit_value_and_dtr_snapshot_fields.php',
            '2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminRole = Role::create(['name' => 'P3 Administrator', 'guard_name' => 'web', 'is_employee_role' => false]);
        $viewRole = Role::create(['name' => 'P3 Viewer', 'guard_name' => 'web', 'is_employee_role' => false]);
        $this->admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p3-admin');
        $this->viewOnly = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p3-viewer');
        $this->admin->assignRole($adminRole);
        $this->viewOnly->assignRole($viewRole);

        $adminRole->givePermissionTo($this->permissions(['view leave credit policies', 'manage leave credit policies']));
        $viewRole->givePermissionTo(Permission::findByName('view leave credit policies', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_authorized_view_is_empty_without_creating_a_default_or_writing_settings(): void
    {
        $response = $this->actingAs($this->admin)->get(route('setup.leave-credit-policies.index'));

        $response->assertOk()
            ->assertSee('No Default Policy')
            ->assertSee('id="leaveCreditPoliciesTable"', false)
            ->assertSee('id="leaveCreditPoliciesBody"', false);
        self::assertSame(0, DB::table('leave_credit_policy_settings')->count());
        self::assertSame(0, DB::table('leave_credit_policies')->count());
    }

    public function test_unauthorized_and_view_only_accounts_cannot_write(): void
    {
        $this->actingAs($this->viewOnly)->get(route('setup.leave-credit-policies.index'))->assertOk();
        $this->actingAs($this->viewOnly)->postJson(route('setup.leave-credit-policies.store'), $this->payload())->assertForbidden();

        $policy = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Delete Authorization Policy']))
            ->assertCreated()
            ->json('data');
        $this->actingAs($this->viewOnly)
            ->deleteJson(route('setup.leave-credit-policies.destroy', ['policy' => $policy['id']]))
            ->assertForbidden();
        $this->assertDatabaseHas('leave_credit_policies', ['id' => $policy['id']]);

        $employeeRole = Role::create(['name' => 'P3 Employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 901, 'p3-employee');
        $employeeRole->givePermissionTo(Permission::findByName('view leave credit policies', 'web'));
        $employee->assignRole($employeeRole);

        $this->actingAs($employee)->get(route('setup.leave-credit-policies.index'))->assertForbidden();
    }

    public function test_create_monthly_policy_validates_uniqueness_precision_and_audit_fields(): void
    {
        $response = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Monthly Standard',
            'vl_credit_amount' => '5.25',
            'sl_credit_amount' => '5.000',
            'sil_credit_amount' => '1.125',
            'sil_carryover_mode' => 'capped',
            'sil_carryover_limit' => '4.500',
        ]));

        $response->assertCreated();
        $response->assertJsonPath('message', 'Leave-credit policy created.');
        $response->assertJsonPath('data.name', 'Monthly Standard')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.accrual_method', 'monthly')
            ->assertJsonPath('data.vl_credit_amount', '5.250')
            ->assertJsonPath('data.sl_credit_amount', '5.000')
            ->assertJsonPath('data.sil_credit_amount', '1.125')
            ->assertJsonPath('data.effectivity_basis', 'configured_month')
            ->assertJsonPath('data.effectivity_month', 9)
            ->assertJsonPath('data.annual_proration_method', null)
            ->assertJsonPath('data.vl_carryover_mode', 'disabled')
            ->assertJsonPath('data.vl_carryover_limit', null)
            ->assertJsonPath('data.sl_carryover_mode', 'disabled')
            ->assertJsonPath('data.sl_carryover_limit', null)
            ->assertJsonPath('data.sil_carryover_mode', 'capped')
            ->assertJsonPath('data.sil_carryover_limit', '4.500')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_default', false);
        $policyId = (int) $response->json('data.id');
        $this->assertDatabaseHas('leave_credit_policies', [
            'id' => $policyId,
            'name' => 'Monthly Standard',
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '5.250',
            'sl_credit_amount' => '5.000',
            'sil_credit_amount' => '1.125',
            'sil_carryover_enabled' => 1,
            'sil_carryover_limit' => '4.500',
            'effectivity_basis' => 'configured_month',
            'effectivity_month' => 9,
            'annual_proration_method' => null,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Monthly Standard']))
            ->assertStatus(422)->assertJsonValidationErrors('name');
        self::assertSame(1, DB::table('ulog')->where('action_key', 'create')->count());
    }

    public function test_dtr_and_monetization_eligible_buckets_round_trip_and_clear_stale_values(): void
    {
        $initial = $this->payload([
            'name' => 'Checkbox round trip',
            'monetization_enabled' => true,
            'monetization_cutoff_month' => 12,
            'monetization_cutoff_day' => 15,
            'monetization_eligible_vl' => true,
            'monetization_eligible_sl' => false,
            'monetization_eligible_sil' => true,
            'monetization_classification' => 3,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);

        $created = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.store'), $initial)
            ->assertCreated();
        $policyId = (int) $created->json('data.id');

        $this->assertDatabaseHas('leave_credit_policies', [
            'id' => $policyId,
            'monetization_eligible_vl' => 1,
            'monetization_eligible_sl' => 0,
            'monetization_eligible_sil' => 1,
            'dtr_leave_credit_conversion_eligible_vl' => 1,
            'dtr_leave_credit_conversion_eligible_sl' => 0,
            'dtr_leave_credit_conversion_eligible_sil' => 1,
        ]);
        $created->assertJsonPath('data.monetization_eligible_vl', true)
            ->assertJsonPath('data.monetization_eligible_sl', false)
            ->assertJsonPath('data.monetization_eligible_sil', true)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_vl', true)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_sl', false)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_sil', true);

        $changed = $this->payload([
            'name' => 'Checkbox round trip',
            'monetization_enabled' => true,
            'monetization_cutoff_month' => 12,
            'monetization_cutoff_day' => 15,
            'monetization_eligible_vl' => false,
            'monetization_eligible_sl' => true,
            'monetization_eligible_sil' => false,
            'monetization_classification' => 3,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'sl',
            'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);

        $updated = $this->actingAs($this->admin)
            ->putJson(route('setup.leave-credit-policies.update', ['policy' => $policyId]), $changed)
            ->assertOk();

        $this->assertDatabaseHas('leave_credit_policies', [
            'id' => $policyId,
            'monetization_eligible_vl' => 0,
            'monetization_eligible_sl' => 1,
            'monetization_eligible_sil' => 0,
            'dtr_leave_credit_conversion_eligible_vl' => 0,
            'dtr_leave_credit_conversion_eligible_sl' => 1,
            'dtr_leave_credit_conversion_eligible_sil' => 1,
        ]);
        $updated->assertJsonPath('data.monetization_eligible_vl', false)
            ->assertJsonPath('data.monetization_eligible_sl', true)
            ->assertJsonPath('data.monetization_eligible_sil', false)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_vl', false)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_sl', true)
            ->assertJsonPath('data.dtr_leave_credit_conversion_eligible_sil', true);

        $disabled = $this->payload([
            'name' => 'Checkbox round trip',
            'monetization_enabled' => false,
            'monetization_eligible_vl' => false,
            'monetization_eligible_sl' => false,
            'monetization_eligible_sil' => false,
            'dtr_leave_credit_conversion_enabled' => false,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);

        $this->actingAs($this->admin)
            ->putJson(route('setup.leave-credit-policies.update', ['policy' => $policyId]), $disabled)
            ->assertOk();
        $this->assertDatabaseHas('leave_credit_policies', [
            'id' => $policyId,
            'monetization_enabled' => 0,
            'monetization_eligible_vl' => 0,
            'monetization_eligible_sl' => 0,
            'monetization_eligible_sil' => 0,
            'dtr_leave_credit_conversion_enabled' => 0,
            'dtr_leave_credit_conversion_eligible_vl' => 0,
            'dtr_leave_credit_conversion_eligible_sl' => 0,
            'dtr_leave_credit_conversion_eligible_sil' => 0,
        ]);
    }

    public function test_create_annual_configuration_and_hire_month_configuration_do_not_require_an_employee(): void
    {
        $annual = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Annual Configuration',
            'accrual_method' => 'annual_upfront',
            'vl_credit_amount' => '60.000',
            'sl_credit_amount' => '30.000',
            'effectivity_basis' => 'calendar_year',
            'annual_proration_method' => 'remaining_months',
            'effectivity_month' => null,
        ]));
        $annual->assertJsonPath('message', 'Leave-credit policy created.');
        $annual->assertCreated();

        $hire = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Hire Month Monthly',
            'effectivity_basis' => 'hire_month',
            'effectivity_month' => null,
        ]));
        $hire->assertCreated();
    }

    public function test_invalid_strategy_effectivity_month_and_annual_proration_are_rejected(): void
    {
        $base = $this->payload();
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['accrual_method' => 'weekly']))
            ->assertStatus(422)->assertJsonValidationErrors('accrual_method');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['effectivity_basis' => 'weekly']))
            ->assertStatus(422)->assertJsonValidationErrors('effectivity_basis');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['effectivity_month' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('effectivity_month');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['effectivity_basis' => 'calendar_year', 'effectivity_month' => 9]))
            ->assertStatus(422)->assertJsonValidationErrors('effectivity_month');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['annual_proration_method' => 'full_grant']))
            ->assertStatus(422)->assertJsonValidationErrors('annual_proration_method');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['accrual_method' => 'annual_upfront', 'annual_proration_method' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('annual_proration_method');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), array_replace($base, ['vl_credit_amount' => '-1.000']))
            ->assertStatus(422)->assertJsonValidationErrors('vl_credit_amount');
    }

    public function test_carryover_modes_are_independent_and_invalid_cap_combinations_fail(): void
    {
        $policy = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Carryover Policy',
            'vl_carryover_mode' => 'capped',
            'vl_carryover_limit' => '12.345',
            'sl_carryover_mode' => 'unlimited',
            'sl_carryover_limit' => null,
        ]))->assertCreated()->json('data');

        $this->assertDatabaseHas('leave_credit_policies', [
            'id' => $policy['id'],
            'vl_carryover_enabled' => 1,
            'vl_carryover_limit' => '12.345',
            'sl_carryover_enabled' => 1,
            'sl_carryover_limit' => null,
        ]);

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Bad Disabled Cap', 'vl_carryover_mode' => 'disabled', 'vl_carryover_limit' => '1.000',
        ]))->assertStatus(422)->assertJsonValidationErrors('vl_carryover_limit');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Bad Missing Cap', 'sl_carryover_mode' => 'capped', 'sl_carryover_limit' => null,
        ]))->assertStatus(422)->assertJsonValidationErrors('sl_carryover_limit');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Bad SIL Cap', 'sil_carryover_mode' => 'disabled', 'sil_carryover_limit' => '1.000',
        ]))->assertStatus(422)->assertJsonValidationErrors('sil_carryover_limit');
    }

    public function test_edit_is_audited_does_not_modify_legacy_snapshots_and_delete_route_preserves_them(): void
    {
        $policy = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Editable Policy']))->assertCreated()->json('data');
        $this->employee(501);
        DB::table('emleaverec')->insert(['emid' => 501, 'yrleave' => 2026, 'remvleave' => '1.000', 'remsleave' => '2.000', 'vacleave' => '5.000', 'sickleave' => '5.000', 'montheffect' => null]);
        $creditId = (int) DB::table('emleaverec')->value('id');
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId, 'employee_id' => 501, 'employee_dtr_id_snapshot' => 501, 'employee_code_snapshot' => 'E501',
            'credit_year' => 2026, 'policy_id' => null, 'policy_name_snapshot' => 'Legacy Monthly', 'source' => 'legacy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => '5.000', 'sl_credit_amount' => '5.000', 'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1,
            'annual_proration_method' => null, 'calculated_annual_grant_vl' => null, 'calculated_annual_grant_sl' => null,
            'vl_carryover_enabled' => null, 'vl_carryover_limit' => null, 'sl_carryover_enabled' => null, 'sl_carryover_limit' => null,
            'opening_vl' => '1.000', 'opening_sl' => '2.000', 'carryover_vl' => null, 'carryover_sl' => null,
            'manual_opening_adjustment_vl' => null, 'manual_opening_adjustment_sl' => null, 'manual_opening_reason' => null,
            'initialized_by' => null, 'initialized_at' => null,
        ]);
        $snapshotBefore = DB::table('leave_credit_year_snapshots')->first();

        $updateResponse = $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', ['policy' => $policy['id']]), $this->payload([
            'name' => 'Edited Policy', 'effectivity_basis' => 'calendar_year', 'effectivity_month' => null,
        ]));
        $updateResponse->assertOk()
            ->assertJsonPath('message', 'Leave-credit policy updated.')
            ->assertJsonPath('data.id', $policy['id'])
            ->assertJsonPath('data.name', 'Edited Policy')
            ->assertJsonPath('data.effectivity_basis', 'calendar_year')
            ->assertJsonPath('data.effectivity_month', null)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_default', false);
        $snapshotAfter = DB::table('leave_credit_year_snapshots')->first();
        self::assertSame((array) $snapshotBefore, (array) $snapshotAfter);
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(1, DB::table('ulog')->where('action_key', 'update')->count());

        $this->actingAs($this->admin)
            ->deleteJson(route('setup.leave-credit-policies.destroy', ['policy' => $policy['id']]))
            ->assertOk()
            ->assertJsonPath('message', 'Leave-credit policy deleted.');
        $this->assertDatabaseMissing('leave_credit_policies', ['id' => $policy['id']]);
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->count());
    }

    public function test_delete_policy_is_blocked_when_an_employee_is_assigned_to_it(): void
    {
        $policy = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Assigned Policy']))
            ->assertCreated()
            ->json('data');
        $this->employee(502);
        DB::table('employee_leave_credit_policy_assignments')->insert([
            'employee_id' => 502,
            'policy_id' => $policy['id'],
            'effective_from_year' => 2026,
            'assigned_by' => $this->admin->id,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)
            ->deleteJson(route('setup.leave-credit-policies.destroy', ['policy' => $policy['id']]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors('policy')
            ->assertJsonPath('errors.policy.0', 'This leave-credit policy cannot be deleted because one or more employees are assigned to it. Reassign or clear those employee overrides first.');
        $this->assertDatabaseHas('leave_credit_policies', ['id' => $policy['id']]);
        $this->assertDatabaseHas('employee_leave_credit_policy_assignments', ['employee_id' => 502, 'policy_id' => $policy['id']]);
    }

    public function test_unreferenced_policy_can_be_deleted_and_is_audited(): void
    {
        $policy = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Deletable Policy']))
            ->assertCreated()
            ->json('data');

        $this->actingAs($this->admin)
            ->deleteJson(route('setup.leave-credit-policies.destroy', ['policy' => $policy['id']]))
            ->assertOk()
            ->assertJsonPath('message', 'Leave-credit policy deleted.');

        $this->assertDatabaseMissing('leave_credit_policies', ['id' => $policy['id']]);
        $this->assertDatabaseHas('ulog', [
            'module_key' => 'leave_credit_policy',
            'action_key' => 'delete',
            'actor_user_id' => $this->admin->id,
        ]);
    }

    public function test_company_default_policy_cannot_be_deleted(): void
    {
        $policy = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Default Protected Policy']))
            ->assertCreated()
            ->json('data');
        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $policy['id']]))
            ->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson(route('setup.leave-credit-policies.destroy', ['policy' => $policy['id']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('policy')
            ->assertJsonPath('errors.policy.0', 'This leave-credit policy is the company default. Clear or change the default before deleting it.');
        $this->assertDatabaseHas('leave_credit_policies', ['id' => $policy['id']]);
    }

    public function test_sil_material_policy_changes_are_protected_for_the_company_default(): void
    {
        $policy = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'SIL Protected',
            'sil_credit_amount' => '1.250',
            'sil_carryover_mode' => 'unlimited',
        ]))->assertCreated()->json('data');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $policy['id']]))->assertOk();

        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', ['policy' => $policy['id']]), $this->payload([
            'name' => 'SIL Protected',
            'sil_credit_amount' => '1.500',
            'sil_carryover_mode' => 'unlimited',
        ]))->assertStatus(422)->assertJsonValidationErrors('accrual_method');
    }

    public function test_monthly_default_can_be_set_cleared_and_is_recorded_without_role_grants(): void
    {
        $policy = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Default Monthly']))->assertCreated()->json('data');
        $roleGrantsBefore = DB::table('role_has_permissions')->count();

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $policy['id']]))
            ->assertOk()
            ->assertJsonPath('message', 'Company default policy saved.')
            ->assertJsonPath('data.default_policy_id', $policy['id']);
        $this->assertDatabaseHas('leave_credit_policy_settings', ['id' => 1, 'default_policy_id' => $policy['id'], 'updated_by' => $this->admin->id]);
        self::assertSame($roleGrantsBefore, DB::table('role_has_permissions')->count());

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.clear-default'))
            ->assertOk()
            ->assertJsonPath('message', 'Company default policy cleared.')
            ->assertJsonPath('data.default_policy_id', null);
        $this->assertDatabaseHas('leave_credit_policy_settings', ['id' => 1, 'default_policy_id' => null, 'updated_by' => $this->admin->id]);
    }

    public function test_inactive_policy_is_blocked_but_active_annual_policy_can_become_operational_default(): void
    {
        $inactive = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Inactive Monthly', 'is_active' => false]))->assertCreated()->json('data');
        $annual = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload([
            'name' => 'Annual Not Default', 'accrual_method' => 'annual_upfront', 'annual_proration_method' => 'full_grant', 'effectivity_month' => null, 'effectivity_basis' => 'calendar_year',
        ]))->assertCreated()->json('data');

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $inactive['id']]))
            ->assertStatus(422)->assertJsonValidationErrors('default_policy_id');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $annual['id']]))
            ->assertOk()
            ->assertJsonPath('data.default_policy_id', $annual['id']);
        self::assertSame(1, DB::table('leave_credit_policy_settings')->count());
    }

    public function test_current_default_cannot_be_deactivated_without_first_clearing_it(): void
    {
        $policy = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => 'Protected Default']))->assertCreated()->json('data');
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $policy['id']]))->assertOk();

        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', ['policy' => $policy['id']]), $this->payload([
            'name' => 'Protected Default', 'is_active' => false,
        ]))->assertStatus(422)->assertJsonValidationErrors('is_active');
        $this->assertDatabaseHas('leave_credit_policies', ['id' => $policy['id'], 'is_active' => 1]);
    }

    public function test_invalid_amount_precision_and_required_fields_are_rejected_server_side(): void
    {
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->payload(['name' => '', 'vl_credit_amount' => '1.2345']))
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'vl_credit_amount']);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Policy '.bin2hex(random_bytes(4)),
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '5.000',
            'sl_credit_amount' => '5.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'configured_month',
            'effectivity_month' => 9,
            'annual_proration_method' => null,
            'vl_carryover_mode' => 'disabled',
            'vl_carryover_limit' => null,
            'sl_carryover_mode' => 'disabled',
            'sl_carryover_limit' => null,
            'sil_carryover_mode' => 'disabled',
            'sil_carryover_limit' => null,
            'is_active' => true,
        ], $overrides);
    }

    /** @param array<int, string> $names */
    private function permissions(array $names): array
    {
        return array_map(fn (string $name): Permission => Permission::findByName($name, 'web'), $names);
    }
}
