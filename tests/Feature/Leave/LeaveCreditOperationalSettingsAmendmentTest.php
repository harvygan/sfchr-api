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

final class LeaveCreditOperationalSettingsAmendmentTest extends AuthorizationContextTestCase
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
            $table->string('entrydate', 32)->nullable();
        });

        Schema::create('emleaverec', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid'); $table->integer('yrleave');
            $table->decimal('remvleave', 11, 3)->default(0); $table->decimal('remsleave', 11, 3)->default(0);
            $table->decimal('vacleave', 11, 3)->default(0); $table->decimal('sickleave', 11, 3)->default(0);
            $table->integer('montheffect')->nullable();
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
            '2026_09_16_000001_add_leave_credit_monetization_policy_fields.php',
            '2026_09_16_000002_add_leave_credit_monetization_snapshot_fields.php',
            '2026_09_16_000003_create_leave_credit_monetizations_table.php',
            '2026_09_17_000001_add_leave_credit_value_and_dtr_policy_fields.php',
            '2026_09_17_000002_add_leave_credit_value_and_dtr_snapshot_fields.php',
            '2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php',
            '2026_09_17_000004_add_monetization_payroll_cutoff_fields.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => 'Operational Settings Administrator', 'guard_name' => 'web', 'is_employee_role' => false]);
        $this->admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'operational-settings-admin');
        $this->unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'operational-settings-none');
        $this->admin->assignRole($role);
        $role->givePermissionTo(Permission::findByName('manage leave credit policies', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_policy_save_is_non_propagating_then_explicit_apply_updates_only_operational_settings(): void
    {
        $policy = $this->policy('Operational Policy', [
            'monetization_enabled' => true,
            'monetization_cutoff_month' => 12,
            'monetization_cutoff_day' => 15,
            'monetization_payroll_cutoff' => 1,
            'monetization_eligible_vl' => true,
            'monetization_eligible_sl' => false,
            'monetization_eligible_sil' => true,
            'monetization_classification' => 1,
            'remaining_value_eligible_vl' => true,
            'remaining_value_eligible_sl' => true,
            'remaining_value_eligible_sil' => true,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $this->setDefault($policy);
        $this->insertEmployeeSnapshot(601, $policy->id);

        $before = (array) DB::table('leave_credit_year_snapshots')->where('employee_id', 601)->first();
        $changed = $this->policyPayload([
            'name' => 'Operational Policy',
            'remaining_value_eligible_vl' => true,
            'remaining_value_eligible_sl' => false,
            'remaining_value_eligible_sil' => false,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
            'monetization_enabled' => true,
            'monetization_cutoff_month' => 11,
            'monetization_cutoff_day' => 30,
            'monetization_payroll_cutoff' => 2,
            'monetization_eligible_vl' => false,
            'monetization_eligible_sl' => true,
            'monetization_eligible_sil' => false,
            'monetization_classification' => 3,
        ]);

        $this->actingAs($this->admin)
            ->putJson(route('setup.leave-credit-policies.update', ['policy' => $policy->id]), $changed)
            ->assertOk();
        self::assertSame($before, (array) DB::table('leave_credit_year_snapshots')->where('employee_id', 601)->first());

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.preview', ['policy' => $policy->id]), ['credit_year' => 2026])
            ->assertOk()
            ->assertJsonPath('data.eligible_snapshots', 1)
            ->assertJsonPath('data.will_update', 1)
            ->assertJsonPath('data.locked_monetization', 0);

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), [
                'credit_year' => 2026,
                'reason' => 'HR updated 2026 operational settings.',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $after = (array) DB::table('leave_credit_year_snapshots')->where('employee_id', 601)->first();
        foreach (['accrual_method', 'vl_credit_amount', 'sl_credit_amount', 'opening_vl', 'opening_sl', 'carryover_vl', 'carryover_sl'] as $field) {
            self::assertSame($before[$field], $after[$field], $field.' must remain immutable');
        }
        self::assertSame(1, (int) $after['remaining_value_eligible_vl']);
        self::assertSame(0, (int) $after['remaining_value_eligible_sl']);
        self::assertSame(0, (int) $after['remaining_value_eligible_sil']);
        self::assertSame(0, (int) $after['dtr_leave_credit_conversion_eligible_vl']);
        self::assertSame(1, (int) $after['dtr_leave_credit_conversion_eligible_sl']);
        self::assertSame(1, (int) $after['dtr_leave_credit_conversion_eligible_sil']);
        self::assertSame(1, (int) $after['monetization_enabled']);
        self::assertSame(11, (int) $after['monetization_cutoff_month']);
        self::assertSame(2, (int) $after['monetization_payroll_cutoff']);
        self::assertSame(3, (int) $after['monetization_classification']);

        $policyNow = DB::table('leave_credit_policies')->where('id', $policy->id)->first();
        $mismatches = [];
        foreach ([
            'remaining_value_eligible_vl', 'remaining_value_eligible_sl', 'remaining_value_eligible_sil',
            'dtr_leave_credit_conversion_enabled', 'dtr_leave_credit_conversion_bucket',
            'dtr_leave_credit_conversion_eligible_vl', 'dtr_leave_credit_conversion_eligible_sl', 'dtr_leave_credit_conversion_eligible_sil',
            'monetization_enabled', 'monetization_cutoff_month', 'monetization_cutoff_day', 'monetization_payroll_cutoff',
            'monetization_eligible_vl', 'monetization_eligible_sl', 'monetization_eligible_sil', 'monetization_classification',
        ] as $field) {
            if ((string) ($policyNow->{$field} ?? '') !== (string) ($after[$field] ?? '')) {
                $mismatches[$field] = [(string) ($policyNow->{$field} ?? 'NULL'), (string) ($after[$field] ?? 'NULL')];
            }
        }
        self::assertSame([], $mismatches);

        $auditCount = DB::table('ulog')->where('module_key', 'leave_credit_operational_settings')->count();
        $repeat = $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), [
                'credit_year' => 2026,
                'reason' => 'Repeat should be idempotent.',
            ])
            ->assertOk();
        self::assertSame(0, (int) $repeat->json('data.updated'), json_encode($repeat->json('data.details')));
        self::assertSame($auditCount, DB::table('ulog')->where('module_key', 'leave_credit_operational_settings')->count());

        $audit = (string) DB::table('ulog')->where('module_key', 'leave_credit_operational_settings')->value('activity');
        self::assertStringContainsString('"before"', $audit);
        self::assertStringContainsString('"after"', $audit);
        self::assertStringContainsString('HR updated 2026 operational settings.', $audit);
    }

    public function test_apply_requires_reason_and_skips_current_override_mismatch(): void
    {
        $policy = $this->policy('Default Operational Policy');
        $other = $this->policy('Employee Override Policy');
        $this->setDefault($policy);
        $this->insertEmployeeSnapshot(602, $policy->id);
        DB::table('employee_leave_credit_policy_assignments')->insert([
            'employee_id' => 602, 'policy_id' => $other->id, 'effective_from_year' => 2026,
            'assigned_by' => $this->admin->id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), ['credit_year' => 2026, 'reason' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.preview', ['policy' => $policy->id]), ['credit_year' => 2026])
            ->assertOk()
            ->assertJsonPath('data.eligible_snapshots', 0)
            ->assertJsonPath('data.skipped', 1);
    }

    public function test_existing_monetization_event_locks_only_monetization_settings(): void
    {
        $policy = $this->policy('Locked Monetization Policy', [
            'monetization_enabled' => true,
            'monetization_cutoff_month' => 12,
            'monetization_cutoff_day' => 15,
            'monetization_payroll_cutoff' => 1,
            'monetization_eligible_vl' => true,
            'monetization_classification' => 1,
            'remaining_value_eligible_sl' => false,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
        ]);
        $this->setDefault($policy);
        $this->insertEmployeeSnapshot(603, $policy->id);
        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', 603)->first();

        DB::table('leave_credit_monetizations')->insert([
            'employee_id' => 603, 'snapshot_id' => $snapshot->id, 'policy_id' => $policy->id, 'credit_year' => 2026,
            'cutoff_date' => '2026-12-15', 'bucket' => 'vl', 'available_units' => '5.000', 'monetized_units' => '5.000',
            'daily_salary' => '500.00', 'monetized_value' => '2500.00', 'classification' => 1,
            'is_taxable' => 1, 'is_contribution_bearing' => 1, 'status' => 'active', 'source' => 'cutoff',
            'event_key' => hash('sha256', 'event-'.$snapshot->id), 'fingerprint' => hash('sha256', 'fingerprint-'.$snapshot->id),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.preview', ['policy' => $policy->id]), ['credit_year' => 2026])
            ->assertOk()
            ->assertJsonPath('data.eligible_snapshots', 1)
            ->assertJsonPath('data.skipped', 0)
            ->assertJsonPath('data.locked_monetization', 1);

        $this->actingAs($this->admin)
            ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), [
                'credit_year' => 2026, 'reason' => 'Separate future DTR settings from frozen monetization.',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.locked_monetization', 1);

        $after = DB::table('leave_credit_year_snapshots')->where('employee_id', 603)->first();
        self::assertSame(0, (int) $after->remaining_value_eligible_sl);
        self::assertSame(1, (int) $after->dtr_leave_credit_conversion_eligible_vl);
        self::assertSame(1, (int) $after->monetization_enabled);
        self::assertSame(1, (int) $after->monetization_classification);
    }

    public function test_operational_settings_endpoints_reuse_policy_management_authority(): void
    {
        $policy = $this->policy('Authorization Policy');

        $this->actingAs($this->unauthorized)
            ->postJson(route('setup.leave-credit-policies.operational-settings.preview', ['policy' => $policy->id]), ['credit_year' => 2026])
            ->assertForbidden();
        $this->actingAs($this->unauthorized)
            ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), ['credit_year' => 2026, 'reason' => 'Not authorized'])
            ->assertForbidden();
    }

    public function test_amendment_rolls_back_snapshot_changes_when_audit_write_fails(): void
    {
        $policy = $this->policy('Atomic Amendment Policy');
        $this->setDefault($policy);
        $this->insertEmployeeSnapshot(604, $policy->id);
        DB::table('leave_credit_policies')->where('id', $policy->id)->update(['remaining_value_eligible_sl' => 0]);
        $before = (array) DB::table('leave_credit_year_snapshots')->where('employee_id', 604)->first();

        DB::unprepared("CREATE TRIGGER operational_settings_fail_audit BEFORE INSERT ON ulog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced audit failure'");
        try {
            $this->actingAs($this->admin)
                ->postJson(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => $policy->id]), [
                    'credit_year' => 2026, 'reason' => 'Atomicity test.',
                ])
                ->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER operational_settings_fail_audit');
        }

        self::assertSame($before, (array) DB::table('leave_credit_year_snapshots')->where('employee_id', 604)->first());
    }

    private function policy(string $name, array $overrides = []): object
    {
        return $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.store'), $this->policyPayload(array_merge(['name' => $name], $overrides)))->assertCreated()->json('data')
            ? (object) DB::table('leave_credit_policies')->where('name', $name)->first()
            : throw new \RuntimeException('Policy creation failed.');
    }

    private function setDefault(object $policy): void
    {
        $this->actingAs($this->admin)->postJson(route('setup.leave-credit-policies.set-default', ['policy' => $policy->id]))->assertOk();
    }

    private function insertEmployeeSnapshot(int $employeeId, int $policyId): void
    {
        DB::table('employee')->insert(['id' => $employeeId, 'ecode' => 'E'.$employeeId, 'dtrid' => $employeeId, 'emrem' => 1]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employeeId, 'yrleave' => 2026, 'remvleave' => '15.000', 'remsleave' => '15.000',
            'vacleave' => '15.000', 'sickleave' => '15.000', 'silleave' => '15.000', 'montheffect' => 1,
        ]);
        $policy = DB::table('leave_credit_policies')->where('id', $policyId)->first();
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId, 'employee_id' => $employeeId, 'employee_dtr_id_snapshot' => $employeeId,
            'employee_code_snapshot' => 'E'.$employeeId, 'credit_year' => 2026, 'policy_id' => $policyId,
            'policy_name_snapshot' => $policy->name, 'source' => 'policy', 'domain_version' => 2,
            'accrual_method' => 'monthly', 'vl_credit_amount' => '1.250', 'sl_credit_amount' => '1.250',
            'sil_credit_amount' => '1.250', 'effectivity_basis' => 'calendar_year', 'resolved_effectivity_month' => 1,
            'opening_vl' => '0.000', 'opening_sl' => '0.000', 'opening_sil' => '0.000',
            'carryover_vl' => '0.000', 'carryover_sl' => '0.000', 'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000', 'manual_opening_adjustment_sl' => '0.000', 'manual_opening_adjustment_sil' => '0.000',
            'monetization_enabled' => (int) $policy->monetization_enabled,
            'monetization_cutoff_month' => $policy->monetization_cutoff_month,
            'monetization_cutoff_day' => $policy->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $policy->monetization_payroll_cutoff,
            'monetization_eligible_vl' => (int) $policy->monetization_eligible_vl,
            'monetization_eligible_sl' => (int) $policy->monetization_eligible_sl,
            'monetization_eligible_sil' => (int) $policy->monetization_eligible_sil,
            'monetization_classification' => $policy->monetization_classification,
            'remaining_value_eligible_vl' => (int) $policy->remaining_value_eligible_vl,
            'remaining_value_eligible_sl' => (int) $policy->remaining_value_eligible_sl,
            'remaining_value_eligible_sil' => (int) $policy->remaining_value_eligible_sil,
            'dtr_leave_credit_conversion_enabled' => (int) $policy->dtr_leave_credit_conversion_enabled,
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => (int) $policy->dtr_leave_credit_conversion_eligible_vl,
            'dtr_leave_credit_conversion_eligible_sl' => (int) $policy->dtr_leave_credit_conversion_eligible_sl,
            'dtr_leave_credit_conversion_eligible_sil' => (int) $policy->dtr_leave_credit_conversion_eligible_sil,
            'initialized_by' => $this->admin->id, 'initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function policyPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Policy '.bin2hex(random_bytes(4)), 'description' => null, 'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.250', 'sl_credit_amount' => '1.250', 'sil_credit_amount' => '1.250',
            'effectivity_basis' => 'calendar_year', 'effectivity_month' => null, 'annual_proration_method' => null,
            'vl_carryover_mode' => 'disabled', 'vl_carryover_limit' => null, 'sl_carryover_mode' => 'disabled', 'sl_carryover_limit' => null,
            'sil_carryover_mode' => 'disabled', 'sil_carryover_limit' => null, 'monetization_enabled' => false,
            'monetization_cutoff_month' => null, 'monetization_cutoff_day' => null, 'monetization_payroll_cutoff' => null,
            'monetization_eligible_vl' => false, 'monetization_eligible_sl' => false, 'monetization_eligible_sil' => false,
            'monetization_classification' => null, 'remaining_value_eligible_vl' => true, 'remaining_value_eligible_sl' => true,
            'remaining_value_eligible_sil' => true, 'dtr_leave_credit_conversion_enabled' => false,
            'dtr_leave_credit_conversion_bucket' => null, 'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => false, 'dtr_leave_credit_conversion_eligible_sil' => false,
            'is_active' => true,
        ], $overrides);
    }
}
