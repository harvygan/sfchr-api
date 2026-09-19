<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Exceptions\InvalidLeaveCreditPolicyAssignment;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\LeaveCreditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditPolicyResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditPolicyP4Test extends AuthorizationContextTestCase
{
    private UserModel $admin;
    private UserModel $unauthorized;

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
            $table->integer('branch')->nullable();
            $table->tinyInteger('emrem')->default(1);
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
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => 'P4 Assigner', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo($this->permissions(['assign leave credit policy', 'view leave credit policies', 'manage leave credit policies']));
        $this->admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p4-admin');
        $this->admin->assignRole($role);
        $this->unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p4-none');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_assignment_page_requires_assign_permission_and_never_writes_on_view(): void
    {
        $this->actingAs($this->admin)->get(route('setup.leave-credit-policy-overrides.index'))
            ->assertOk()->assertSee('Employee Policy Overrides');
        $this->actingAs($this->unauthorized)->get(route('setup.leave-credit-policy-overrides.index'))->assertForbidden();
        $this->actingAs($this->unauthorized)->postJson(route('setup.leave-credit-policy-overrides.store'), [])->assertForbidden();

        $employeeRole = Role::create(['name' => 'P4 Employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $employeeRole->givePermissionTo(Permission::findByName('assign leave credit policy', 'web'));
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 900, 'p4-employee');
        $employee->assignRole($employeeRole);
        $this->actingAs($employee)->get(route('setup.leave-credit-policy-overrides.index'))->assertForbidden();

        self::assertSame(0, EmployeeLeaveCreditPolicyAssignment::query()->count());
        self::assertSame(0, DB::table('role_has_permissions')->where('role_id', '<>', $employeeRole->id)->where('permission_id', Permission::findByName('assign leave credit policy', 'web')->id)->count() - 1);
    }

    public function test_active_employee_can_receive_monthly_override_with_authoritative_audit_payload(): void
    {
        $this->makeEmployee(101, true);
        $policy = $this->policy('Standard Monthly');
        $beforeGrants = DB::table('role_has_permissions')->count();
        $response = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policy-overrides.store'), [
            'employee_id' => 101, 'policy_id' => $policy->id, 'effective_from_year' => now()->year,
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Employee policy override assigned.')
            ->assertJsonPath('data.employee.id', 101)
            ->assertJsonPath('data.employee.name', 'Employee, Test')
            ->assertJsonPath('data.policy.id', $policy->id)
            ->assertJsonPath('data.policy.name', 'Standard Monthly')
            ->assertJsonPath('data.effective_from_year', now()->year)
            ->assertJsonPath('data.resolution.source', 'employee_override');
        $assignmentId = (int) $response->json('data.id');
        $this->assertDatabaseHas('employee_leave_credit_policy_assignments', [
            'id' => $assignmentId, 'employee_id' => 101, 'policy_id' => $policy->id,
            'effective_from_year' => now()->year, 'assigned_by' => $this->admin->id,
        ]);
        self::assertNotNull(EmployeeLeaveCreditPolicyAssignment::query()->findOrFail($assignmentId)->assigned_at);
        self::assertSame($beforeGrants, DB::table('role_has_permissions')->count());
        self::assertSame(1, DB::table('ulog')->where('action_key', 'assign')->count());
    }

    public function test_new_assignment_rejects_ineligible_employee_policy_missing_records_backdating_and_duplicates(): void
    {
        $this->makeEmployee(102, false);
        $this->makeEmployee(103, true);
        $this->makeEmployee(104, true);
        $monthly = $this->policy('Monthly');
        $inactive = $this->policy('Inactive', false);
        $annual = $this->policy('Annual', true, LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT);
        $route = route('setup.leave-credit-policy-overrides.store');

        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 102, 'policy_id' => $monthly->id, 'effective_from_year' => now()->year])->assertStatus(422)->assertJsonValidationErrors('employee_id');
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 103, 'policy_id' => $inactive->id, 'effective_from_year' => now()->year])->assertStatus(422)->assertJsonValidationErrors('policy_id');
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 104, 'policy_id' => $annual->id, 'effective_from_year' => now()->year])->assertCreated()->assertJsonPath('data.policy.accrual_method', LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT);
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 9999, 'policy_id' => $monthly->id, 'effective_from_year' => now()->year])->assertStatus(422)->assertJsonValidationErrors('employee_id');
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 103, 'policy_id' => 9999, 'effective_from_year' => now()->year])->assertStatus(422)->assertJsonValidationErrors('policy_id');
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 103, 'policy_id' => $monthly->id, 'effective_from_year' => now()->year - 1])->assertStatus(422)->assertJsonValidationErrors('effective_from_year');
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 103, 'policy_id' => $monthly->id, 'effective_from_year' => now()->year + 1])->assertCreated();
        $this->actingAs($this->admin)->postJson($route, ['employee_id' => 103, 'policy_id' => $monthly->id, 'effective_from_year' => now()->year + 2])->assertStatus(422)->assertJsonValidationErrors('employee_id');
        self::assertSame(1, EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', 103)->count());
    }

    public function test_reassignment_updates_one_row_actor_and_time_without_touching_snapshots(): void
    {
        $this->makeEmployee(104, true);
        $first = $this->policy('First');
        $second = $this->policy('Second');
        $assignment = $this->assign(104, $first, now()->year);
        $this->snapshot(104, now()->year);
        $snapshotBefore = (array) DB::table('leave_credit_year_snapshots')->first();

        $response = $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policy-overrides.update', $assignment), [
            'policy_id' => $second->id, 'effective_from_year' => now()->year + 1,
        ]);
        $response->assertOk()->assertJsonPath('data.id', $assignment->id)->assertJsonPath('data.policy.id', $second->id)->assertJsonPath('data.effective_from_year', now()->year + 1);
        self::assertSame(1, EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', 104)->count());
        $this->assertDatabaseHas('employee_leave_credit_policy_assignments', ['id' => $assignment->id, 'policy_id' => $second->id, 'assigned_by' => $this->admin->id]);
        self::assertSame($snapshotBefore, (array) DB::table('leave_credit_year_snapshots')->first());
        self::assertSame(1, DB::table('ulog')->where('action_key', 'reassign')->count());
    }

    public function test_clear_removes_only_assignment_and_resolver_falls_back_to_default_or_none(): void
    {
        $this->makeEmployee(105, false);
        $override = $this->policy('Override');
        $default = $this->policy('Default');
        $assignment = $this->assign(105, $override, now()->year);
        $this->setDefault($default);
        $this->snapshot(105, now()->year);
        $snapshotBefore = (array) DB::table('leave_credit_year_snapshots')->first();

        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policy-overrides.clear', $assignment))
            ->assertOk()->assertJsonPath('data.employee_id', 105)->assertJsonPath('data.resolution.source', 'company_default');
        self::assertSame(0, EmployeeLeaveCreditPolicyAssignment::query()->count());
        self::assertSame($snapshotBefore, (array) DB::table('leave_credit_year_snapshots')->first());
        self::assertSame(1, DB::table('ulog')->where('action_key', 'clear')->count());

        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => null]);
        self::assertSame('none', app(LeaveCreditPolicyResolver::class)->resolve(105, now()->year)['source']);
    }

    public function test_resolver_hierarchy_honors_effective_year_and_explicit_same_policy_override(): void
    {
        $this->makeEmployee(106, true);
        $default = $this->policy('Company Default');
        $override = $this->policy('Employee Override');
        $this->setDefault($default);
        $this->assign(106, $override, now()->year + 1);
        $resolver = app(LeaveCreditPolicyResolver::class);

        self::assertSame('company_default', $resolver->resolve(106, now()->year)['source']);
        self::assertSame($default->id, $resolver->resolve(106, now()->year)['policy']->id);
        self::assertSame('employee_override', $resolver->resolve(106, now()->year + 1)['source']);
        self::assertSame($override->id, $resolver->resolve(106, now()->year + 1)['policy']->id);

        EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', 106)->update(['policy_id' => $default->id]);
        self::assertSame('employee_override', $resolver->resolve(106, now()->year + 1)['source']);
        self::assertSame($default->id, $resolver->resolve(106, now()->year + 1)['policy']->id);
    }

    public function test_corrupt_effective_override_is_explicitly_invalid_and_never_falls_through(): void
    {
        $this->makeEmployee(107, true);
        $default = $this->policy('Safe Default');
        $override = $this->policy('Will Become Invalid');
        $this->setDefault($default);
        $this->assign(107, $override, now()->year);
        DB::table('leave_credit_policies')->where('id', $override->id)->update(['is_active' => 0]);

        $this->expectException(InvalidLeaveCreditPolicyAssignment::class);
        app(LeaveCreditPolicyResolver::class)->resolve(107, now()->year);
    }

    public function test_assignment_operations_never_initialize_or_adjust_leave_credit_data(): void
    {
        $this->makeEmployee(108, true);
        $policy = $this->policy('No Initialization');
        $assignment = $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policy-overrides.store'), [
            'employee_id' => 108, 'policy_id' => $policy->id, 'effective_from_year' => now()->year,
        ])->assertCreated()->json('data');
        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policy-overrides.update', $assignment['id']), ['policy_id' => $policy->id, 'effective_from_year' => now()->year + 1])->assertOk();
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policy-overrides.clear', $assignment['id']))->assertOk();

        self::assertSame(0, DB::table('emleaverec')->count());
        self::assertSame(0, DB::table('leave_credit_year_snapshots')->count());
        self::assertSame(0, DB::table('leave_credit_adjustments')->count());
    }

    public function test_assigned_policy_cannot_be_deactivated_or_switched_to_annual_but_harmless_edit_is_allowed(): void
    {
        $this->makeEmployee(109, true);
        $policy = $this->policy('Assigned Monthly');
        $this->assign(109, $policy, now()->year);

        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', $policy), $this->policyPayload(['is_active' => false]))
            ->assertStatus(422)->assertJsonValidationErrors('is_active');
        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', $policy), $this->policyPayload([
            'accrual_method' => 'annual_upfront', 'annual_proration_method' => 'full_grant',
        ]))->assertStatus(422)->assertJsonValidationErrors('accrual_method');
        $this->actingAs($this->admin)->putJson(route('setup.leave-credit-policies.update', $policy), $this->policyPayload(['name' => 'Harmless Rename']))
            ->assertOk()->assertJsonPath('data.name', 'Harmless Rename');
        $this->assertDatabaseHas('employee_leave_credit_policy_assignments', ['employee_id' => 109, 'policy_id' => $policy->id]);
    }

    private function makeEmployee(int $id, bool $active): void
    {
        $this->employee($id);
        DB::table('employee')->where('id', $id)->update(['dtrid' => $id + 1000, 'emrem' => $active ? 1 : 0]);
    }

    private function policy(string $name, bool $active = true, string $method = LeaveCreditPolicy::ACCRUAL_MONTHLY): LeaveCreditPolicy
    {
        return LeaveCreditPolicy::query()->create([
            'name' => $name, 'description' => null, 'accrual_method' => $method,
            'vl_credit_amount' => '5.000', 'sl_credit_amount' => '5.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year', 'effectivity_month' => null,
            'annual_proration_method' => $method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT ? 'full_grant' : null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null,
            'is_active' => $active, 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id,
        ]);
    }

    private function assign(int $employeeId, LeaveCreditPolicy $policy, int $year): EmployeeLeaveCreditPolicyAssignment
    {
        return EmployeeLeaveCreditPolicyAssignment::query()->create([
            'employee_id' => $employeeId, 'policy_id' => $policy->id, 'effective_from_year' => $year,
            'assigned_by' => $this->admin->id, 'assigned_at' => now(),
        ]);
    }

    private function snapshot(int $employeeId, int $year): void
    {
        DB::table('emleaverec')->insert(['emid' => $employeeId, 'yrleave' => $year, 'remvleave' => 1, 'remsleave' => 2, 'vacleave' => 5, 'sickleave' => 5]);
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => DB::table('emleaverec')->where('emid', $employeeId)->value('id'), 'employee_id' => $employeeId,
            'employee_dtr_id_snapshot' => $employeeId + 1000, 'employee_code_snapshot' => 'E'.$employeeId, 'credit_year' => $year,
            'policy_id' => null, 'policy_name_snapshot' => 'Legacy Monthly', 'source' => 'legacy', 'accrual_method' => 'monthly',
            'vl_credit_amount' => 5, 'sl_credit_amount' => 5, 'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 1,
            'opening_vl' => 1, 'opening_sl' => 2,
        ]);
    }

    private function setDefault(LeaveCreditPolicy $policy): void
    {
        DB::table('leave_credit_policy_settings')->insert([
            'id' => 1,
            'default_policy_id' => $policy->id,
            'updated_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function policyPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Assigned Monthly', 'description' => null, 'accrual_method' => 'monthly',
            'vl_credit_amount' => '5.000', 'sl_credit_amount' => '5.000', 'effectivity_basis' => 'calendar_year',
            'sil_credit_amount' => '0.000',
            'effectivity_month' => null, 'annual_proration_method' => null,
            'vl_carryover_mode' => 'disabled', 'vl_carryover_limit' => null,
            'sl_carryover_mode' => 'disabled', 'sl_carryover_limit' => null,
            'sil_carryover_mode' => 'disabled', 'sil_carryover_limit' => null, 'is_active' => true,
        ], $overrides);
    }

    /** @param array<int, string> $names */
    private function permissions(array $names): array
    {
        return array_map(fn (string $name): Permission => Permission::findByName($name, 'web'), $names);
    }
}
