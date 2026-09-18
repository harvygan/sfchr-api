<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Exceptions\LeaveCreditAdjustmentException;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditAdjustmentService;
use App\Services\Leave\LeaveCreditBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditSilBalanceAdjustmentTest extends AuthorizationContextTestCase
{
    private LeaveCreditBalanceService $balances;
    private LeaveCreditAdjustmentService $adjustments;
    private UserModel $actor;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-09-14 10:00:00');
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
            $table->string('entrydate', 32)->nullable();
        });

        $this->createLegacyLeaveTables();
        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_13_000002_add_sil_fields_to_leave_credit_policies.php',
            '2026_09_13_000003_add_sil_domain_fields_to_leave_credit_year_snapshots.php',
            '2026_09_13_000004_add_sil_amount_to_leave_credit_adjustments.php',
            '2026_09_13_000005_add_sil_balance_columns_to_emleaverec.php',
            '2026_09_14_000001_add_sil_transaction_fields_to_leave_lifecycle.php',
            '2026_09_17_000001_add_leave_credit_value_and_dtr_policy_fields.php',
            '2026_09_17_000002_add_leave_credit_value_and_dtr_snapshot_fields.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        $this->actor = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'sil-2c-actor');
        $this->balances = app(LeaveCreditBalanceService::class);
        $this->adjustments = app(LeaveCreditAdjustmentService::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_v1_remains_sil_zero_and_v2_monthly_and_annual_use_frozen_domain_values(): void
    {
        $v1 = $this->makeEmployee(501, 1501);
        $v2Monthly = $this->makeEmployee(502, 1502);
        $v2Annual = $this->makeEmployee(503, 1503);

        $this->snapshot($v1, 1, ['opening_vl' => '2.000', 'opening_sl' => '3.000', 'sil_credit_amount' => '9.000']);
        $this->snapshot($v2Monthly, 2, ['sil_credit_amount' => '1.250']);
        $this->snapshot($v2Annual, 2, [
            'accrual_method' => 'annual_upfront',
            'sil_credit_amount' => '99.000',
            'calculated_annual_grant_vl' => '4.000',
            'calculated_annual_grant_sl' => '3.000',
            'calculated_annual_grant_sil' => '2.375',
        ]);

        $legacy = $this->balances->calculate($v1, 2026, '2026-09-14');
        self::assertSame(1, $legacy['domain_version']);
        self::assertFalse($legacy['is_sil_aware']);
        foreach (['opening_sil', 'monthly_accrual_sil', 'accrued_sil', 'adjustment_sil', 'earned_sil', 'consumed_sil', 'reserved_sil', 'remaining_sil', 'available_sil', 'display_remaining_sil', 'display_available_sil', 'projected_year_sil'] as $key) {
            self::assertSame(0.0, $legacy[$key], $key);
        }
        self::assertSame($legacy['projected_year_total'], $legacy['projected_year_total_all_buckets']);
        self::assertSame($legacy['projected_year_entitlement'], $legacy['projected_year_entitlement_all_buckets']);

        $monthly = $this->balances->calculate($v2Monthly, 2026, '2026-09-14');
        self::assertSame(2, $monthly['domain_version']);
        self::assertTrue($monthly['is_sil_aware']);
        self::assertSame(11.25, $monthly['accrued_sil']);
        self::assertSame(11.25, $monthly['remaining_sil']);
        self::assertSame(15.0, $monthly['projected_year_sil']);
        self::assertSame($monthly['projected_year_total'] + 15.0, $monthly['projected_year_total_all_buckets']);

        $annual = $this->balances->calculate($v2Annual, 2026, '2026-09-14');
        self::assertSame(2.375, $annual['annual_grant_sil']);
        self::assertSame(2.375, $annual['accrued_sil']);
        self::assertSame(2.375, $annual['projected_year_sil']);
    }

    public function test_employee_filing_total_uses_vl_sl_for_v1_and_all_buckets_for_v2(): void
    {
        $legacy = $this->makeEmployee(515, 1515);
        $aware = $this->makeEmployee(516, 1516);
        $zeroSilAware = $this->makeEmployee(517, 1517);

        $this->snapshot($legacy, 1, ['opening_vl' => '2.000', 'opening_sl' => '3.000', 'opening_sil' => '9.000']);
        $this->snapshot($aware, 2, ['opening_vl' => '2.000', 'opening_sl' => '3.000', 'opening_sil' => '4.000']);
        $this->snapshot($zeroSilAware, 2, ['opening_vl' => '2.000', 'opening_sl' => '3.000', 'opening_sil' => '0.000']);

        $role = Role::create(['name' => 'SIL filing balance viewer', 'guard_name' => 'web', 'is_employee_role' => true]);
        $role->givePermissionTo($this->permission('view employee leave', Permission::CONTEXT_EMPLOYEE));
        // This focused fixture intentionally does not build the unrelated Memo
        // domain queried by the active-account middleware. Keep the real route,
        // auth, context, and permission checks active while excluding only that
        // independently tested guard.
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);

        foreach ([
            [$legacy, 5.0, false],
            [$aware, 9.0, true],
            [$zeroSilAware, 5.0, true],
        ] as [$employee, $expectedTotal, $silAware]) {
            $user = $this->account(UserModel::CONTEXT_EMPLOYEE, $employee->id, 'filing-balance-'.$employee->id);
            $user->assignRole($role);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $data = $this->actingAs($user)
                ->getJson(route('employee_page.filling.leave.balance', ['filing_date' => '2026-09-14']))
                ->assertOk()
                ->json('data');

            self::assertSame($silAware, $data['is_sil_aware']);
            self::assertSame($expectedTotal, (float) $data['remaining_total']);
            self::assertSame($expectedTotal, (float) $data['available_total']);
            self::assertSame($expectedTotal, (float) $data['available_total_all_buckets']);
        }
    }

    public function test_explicit_and_permanent_null_bucket_identity_drive_consumption_and_reservations(): void
    {
        $employee = $this->makeEmployee(504, 1504);
        $this->snapshot($employee, 2, ['opening_vl' => '10.000', 'opening_sl' => '10.000', 'opening_sil' => '10.000']);

        $explicitSil = $this->leave($employee, ['modleave' => 4, 'leave_credit_bucket' => 'sil', 'silnoday' => '0.750', 'remsilnoday' => '9.000']);
        $this->leave($employee, ['modleave' => 4, 'leave_credit_bucket' => null, 'vlnoday' => '1.250']);
        $this->leave($employee, ['modleave' => 2, 'leave_credit_bucket' => null, 'slnoday' => '0.500']);
        $this->leave($employee, ['modleave' => 3, 'leave_credit_bucket' => null, 'vlnoday' => '8.000', 'slnoday' => '8.000']);
        $finalSil = $this->leave($employee, ['modleave' => 1, 'leave_credit_bucket' => 'sil', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-08-01']);
        DB::table('leaveconsume')->insert([
            'leavefile' => $finalSil, 'emid' => $employee->id, 'dateeffect' => '2026-08-01',
            'vl' => '4.000', 'sl' => '0.000', 'sil' => '2.000',
        ]);

        $balance = $this->balances->calculate($employee, 2026, '2026-09-14');
        self::assertSame(2.0, $balance['consumed_sil']);
        self::assertSame(0.0, $balance['consumed_vl']);
        self::assertSame(0.75, $balance['reserved_sil']);
        self::assertSame(1.25, $balance['reserved_vl']);
        self::assertSame(0.5, $balance['reserved_sl']);
        self::assertSame(7.25, $balance['available_sil']);
        self::assertNotSame((int) $explicitSil, 0);
    }

    public function test_lifecycle_scope_ignores_disapproved_and_counts_future_approved(): void
    {
        $employee = $this->makeEmployee(505, 1505);
        $this->snapshot($employee, 2, ['opening_sil' => '5.000']);
        $this->leave($employee, ['leave_credit_bucket' => 'sil', 'silnoday' => '1.000', 'apprec' => 2, 'hrrev' => 0]);
        $this->leave($employee, ['leave_credit_bucket' => 'sil', 'silnoday' => '1.500', 'apprec' => 1, 'hrrev' => 2]);
        $this->leave($employee, ['leave_credit_bucket' => 'sil', 'silnoday' => '0.625', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-10-01']);
        $this->leave($employee, ['leave_credit_bucket' => 'sil', 'silnoday' => '4.000', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-08-01']);

        $balance = $this->balances->calculate($employee, 2026, '2026-09-14');
        self::assertSame(0.625, $balance['reserved_sil']);
        self::assertSame(4.375, $balance['available_sil']);
    }

    public function test_raw_negative_sil_is_preserved_while_display_is_clamped(): void
    {
        $employee = $this->makeEmployee(506, 1506);
        $snapshotId = $this->snapshot($employee, 2, ['opening_sil' => '1.000']);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId, 'effective_date' => '2026-09-01',
            'vl_amount' => '0.000', 'sl_amount' => '0.000', 'sil_amount' => '-2.001',
            'reason' => 'Synthetic negative', 'created_by' => $this->actor->id, 'created_at' => now(),
        ]);

        $balance = $this->balances->calculate($employee, 2026, '2026-09-14');
        self::assertSame(-1.001, $balance['remaining_sil']);
        self::assertSame(-1.001, $balance['available_sil']);
        self::assertSame(0.0, $balance['display_remaining_sil']);
        self::assertSame(0.0, $balance['display_available_sil']);
        self::assertSame(-1001, $balance['remaining_sil_units']);
    }

    public function test_calculate_many_matches_single_and_remains_set_based(): void
    {
        $first = $this->makeEmployee(507, 1507);
        $second = $this->makeEmployee(508, 1508);
        $this->snapshot($first, 1, ['opening_vl' => '2.000', 'opening_sl' => '3.000']);
        $this->snapshot($second, 2, ['sil_credit_amount' => '1.250', 'opening_sil' => '1.000']);
        $this->leave($second, ['leave_credit_bucket' => 'sil', 'silnoday' => '0.500']);

        $singles = [
            $first->id => $this->balances->calculate($first, 2026, '2026-09-14'),
            $second->id => $this->balances->calculate($second, 2026, '2026-09-14'),
        ];
        DB::flushQueryLog();
        DB::enableQueryLog();
        $batch = $this->balances->calculateMany(collect([$first, $second]), 2026, '2026-09-14');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach ([$first->id, $second->id] as $id) {
            foreach (['domain_version', 'is_sil_aware', 'earned_vl', 'earned_sl', 'earned_sil', 'consumed_sil', 'reserved_sil', 'remaining_sil', 'available_sil', 'projected_year_sil', 'remaining_leave_value'] as $key) {
                self::assertSame($singles[$id][$key], $batch[$id][$key], $id.':'.$key);
            }
        }
        // The monetization capability check adds one schema-introspection
        // query in legacy fixtures that intentionally predate the ledger.
        // The bound still rejects an employee-loop/N+1 implementation.
        self::assertLessThanOrEqual(21, $queryCount, 'calculateMany must remain set-based rather than adding per-employee query loops.');
        self::assertStringNotContainsString('$this->calculate(', file_get_contents(app_path('Services/Leave/LeaveCreditBalanceService.php')) ?: '');
    }

    public function test_v1_rejects_sil_while_v2_posts_and_reverses_exactly(): void
    {
        $legacy = $this->makeEmployee(509, 1509);
        $aware = $this->makeEmployee(510, 1510);
        $legacySnapshot = $this->snapshot($legacy, 1);
        $awareSnapshot = $this->snapshot($aware, 2, ['opening_sil' => '5.000']);

        $legacyPreview = $this->adjustments->preview($legacySnapshot, '0', '0', '0.500', '2026-09-14', 'Legacy forged SIL');
        self::assertFalse($legacyPreview['can_post']);
        self::assertArrayHasKey('sil_amount', $legacyPreview['blockers']);
        self::assertNull($legacyPreview['fingerprint']);

        $preview = $this->adjustments->preview($awareSnapshot, '0.125', '-0.250', '1.375', '2026-09-14', 'Mixed SIL adjustment');
        self::assertSame('1.375', $preview['entered']['sil_amount']);
        $posted = $this->adjustments->post($awareSnapshot, '0.125', '-0.250', '1.375', '2026-09-14', 'Mixed SIL adjustment', $preview['fingerprint'], $this->actor->id);
        self::assertSame('1.375', $posted['adjustment']['sil_amount']);
        $originalId = (int) $posted['adjustment']['id'];

        $reversePreview = $this->adjustments->reversalPreview($originalId, 'Reverse mixed SIL adjustment');
        $reversed = $this->adjustments->reverse($originalId, 'Reverse mixed SIL adjustment', $reversePreview['fingerprint'], $this->actor->id);
        self::assertSame('-1.375', $reversed['reversal']['sil_amount']);
        self::assertSame((string) $originalId, (string) $reversed['reversal']['reverses_adjustment_id']);
        self::assertSame(0.0, $this->balances->calculate($aware, 2026, '2026-09-14')['adjustment_sil']);
        self::assertSame(2, DB::table('leave_credit_adjustments')->where('snapshot_id', $awareSnapshot)->count());
    }

    public function test_sil_reservation_protection_and_stale_fingerprint_are_server_enforced(): void
    {
        $employee = $this->makeEmployee(511, 1511);
        $snapshotId = $this->snapshot($employee, 2, ['opening_sil' => '1.000']);
        $this->leave($employee, ['leave_credit_bucket' => 'sil', 'silnoday' => '0.750']);

        $blocked = $this->adjustments->preview($snapshotId, '0', '0', '-0.500', '2026-09-14', 'Would over reserve');
        self::assertContains('sil_amount', array_keys($blocked['blockers']));
        self::assertNull($blocked['fingerprint']);

        $preview = $this->adjustments->preview($snapshotId, '0', '0', '0.500', '2026-09-14', 'Safe increase');
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId, 'effective_date' => '2026-09-14',
            'vl_amount' => '0.000', 'sl_amount' => '0.000', 'sil_amount' => '0.001',
            'reason' => 'Concurrent SIL ledger change', 'created_by' => $this->actor->id, 'created_at' => now(),
        ]);
        $this->expectException(LeaveCreditAdjustmentException::class);
        $this->adjustments->post($snapshotId, '0', '0', '0.500', '2026-09-14', 'Safe increase', $preview['fingerprint'], $this->actor->id);
    }

    public function test_sil_consumption_and_reservation_changes_each_stale_an_adjustment_preview(): void
    {
        $consumptionEmployee = $this->makeEmployee(514, 1514);
        $consumptionSnapshot = $this->snapshot($consumptionEmployee, 2, ['opening_sil' => '5.000']);
        $consumptionPreview = $this->adjustments->preview(
            $consumptionSnapshot,
            '0',
            '0',
            '0.500',
            '2026-09-14',
            'Consumption stale check'
        );
        $finalizedLeave = $this->leave($consumptionEmployee, [
            'leave_credit_bucket' => 'sil',
            'apprec' => 1,
            'hrrev' => 1,
            'dincfdate' => '2026-09-01',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $finalizedLeave,
            'emid' => $consumptionEmployee->id,
            'dateeffect' => '2026-09-01',
            'vl' => '0.000',
            'sl' => '0.000',
            'sil' => '0.250',
        ]);

        try {
            $this->adjustments->post(
                $consumptionSnapshot,
                '0',
                '0',
                '0.500',
                '2026-09-14',
                'Consumption stale check',
                $consumptionPreview['fingerprint'],
                $this->actor->id
            );
            self::fail('A finalized SIL consumption change must stale the preview fingerprint.');
        } catch (LeaveCreditAdjustmentException $exception) {
            self::assertStringContainsString('changed after preview', strtolower($exception->getMessage()));
        }

        $reservationEmployee = $this->makeEmployee(515, 1515);
        $reservationSnapshot = $this->snapshot($reservationEmployee, 2, ['opening_sil' => '5.000']);
        $reservationPreview = $this->adjustments->preview(
            $reservationSnapshot,
            '0',
            '0',
            '0.500',
            '2026-09-14',
            'Reservation stale check'
        );
        $this->leave($reservationEmployee, [
            'leave_credit_bucket' => 'sil',
            'silnoday' => '0.250',
        ]);

        try {
            $this->adjustments->post(
                $reservationSnapshot,
                '0',
                '0',
                '0.500',
                '2026-09-14',
                'Reservation stale check',
                $reservationPreview['fingerprint'],
                $this->actor->id
            );
            self::fail('An active SIL reservation change must stale the preview fingerprint.');
        } catch (LeaveCreditAdjustmentException $exception) {
            self::assertStringContainsString('changed after preview', strtolower($exception->getMessage()));
        }
    }

    public function test_remaining_leave_value_adds_nonnegative_sil_only_for_v2(): void
    {
        $legacy = $this->makeEmployee(512, 1512);
        $aware = $this->makeEmployee(513, 1513);
        $this->snapshot($legacy, 1, ['opening_vl' => '1.001', 'opening_sl' => '2.002', 'opening_sil' => '9.000']);
        $this->snapshot($aware, 2, ['opening_vl' => '1.001', 'opening_sl' => '2.002', 'opening_sil' => '3.003']);
        $grade = DB::table('salarygrade')->insertGetId(['dayamt' => '123.45']);
        DB::table('emsalary')->insert([
            ['emid' => $legacy->id, 'salid' => $grade],
            ['emid' => $aware->id, 'salid' => $grade],
        ]);

        $v1 = $this->balances->calculate($legacy, 2026, '2026-09-14');
        $v2 = $this->balances->calculate($aware, 2026, '2026-09-14');
        self::assertSame(round((1.001 + 2.002) * 123.45, 2), $v1['remaining_leave_value']);
        self::assertSame(round((1.001 + 2.002 + 3.003) * 123.45, 2), $v2['remaining_leave_value']);
    }

    public function test_policy_frozen_value_buckets_and_dtr_conversion_are_exposed_by_single_and_batch_balance_paths(): void
    {
        $employee = $this->makeEmployee(514, 1514);
        $this->snapshot($employee, 2, [
            'opening_vl' => '1.000',
            'opening_sl' => '2.000',
            'opening_sil' => '3.000',
            'remaining_value_eligible_vl' => true,
            'remaining_value_eligible_sl' => false,
            'remaining_value_eligible_sil' => true,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'sil',
        ]);
        $grade = DB::table('salarygrade')->insertGetId(['dayamt' => '100.00']);
        DB::table('emsalary')->insert(['emid' => $employee->id, 'salid' => $grade]);

        $single = $this->balances->calculate($employee, 2026, '2026-09-14');
        $batch = $this->balances->calculateMany(collect([$employee]), 2026, '2026-09-14')[$employee->id];

        self::assertTrue($single['remaining_value_eligible_vl']);
        self::assertFalse($single['remaining_value_eligible_sl']);
        self::assertTrue($single['remaining_value_eligible_sil']);
        self::assertTrue($single['dtr_leave_credit_conversion_enabled']);
        self::assertSame('sil', $single['dtr_leave_credit_conversion_bucket']);
        self::assertSame(400.0, $single['remaining_leave_value']);
        foreach ([
            'remaining_value_eligible_vl', 'remaining_value_eligible_sl', 'remaining_value_eligible_sil',
            'dtr_leave_credit_conversion_enabled', 'dtr_leave_credit_conversion_bucket', 'remaining_leave_value',
        ] as $field) {
            self::assertSame($single[$field], $batch[$field], $field);
        }
    }

    public function test_v1_stray_sil_storage_is_zeroed_at_the_shared_composition_boundary(): void
    {
        $employee = $this->makeEmployee(516, 1516);
        $snapshotId = $this->snapshot($employee, 1, [
            'opening_vl' => '1.000',
            'opening_sl' => '2.000',
            'opening_sil' => '9.000',
            'sil_credit_amount' => '8.000',
            'calculated_annual_grant_sil' => '7.000',
        ]);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2026-09-01',
            'vl_amount' => '0.000',
            'sl_amount' => '0.000',
            'sil_amount' => '3.000',
            'reason' => 'Injected v1 SIL adjustment',
            'created_by' => $this->actor->id,
            'created_at' => now(),
        ]);
        $this->leave($employee, [
            'leave_credit_bucket' => 'sil',
            'silnoday' => '0.750',
            'remsilnoday' => '99.000',
        ]);
        $finalized = $this->leave($employee, [
            'leave_credit_bucket' => 'sil',
            'apprec' => 1,
            'hrrev' => 1,
            'dincfdate' => '2026-09-01',
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $finalized,
            'emid' => $employee->id,
            'dateeffect' => '2026-09-01',
            'vl' => '0.000',
            'sl' => '0.000',
            'sil' => '1.250',
        ]);
        $grade = DB::table('salarygrade')->insertGetId(['dayamt' => '100.00']);
        DB::table('emsalary')->insert(['emid' => $employee->id, 'salid' => $grade]);

        $single = $this->balances->calculate($employee, 2026, '2026-09-14');
        $batch = $this->balances->calculateMany(collect([$employee]), 2026, '2026-09-14')[$employee->id];

        foreach ([
            'opening_sil', 'monthly_accrual_sil', 'accrued_sil', 'adjustment_sil', 'earned_sil',
            'consumed_sil', 'reserved_sil', 'remaining_sil', 'available_sil',
            'display_remaining_sil', 'display_available_sil', 'projected_year_sil',
        ] as $field) {
            self::assertSame(0.0, $single[$field], $field);
            self::assertSame(0.0, $batch[$field], 'batch '.$field);
        }
        foreach ([
            'opening_sil_units', 'earned_sil_units', 'consumed_sil_units', 'reserved_sil_units',
            'remaining_sil_units', 'available_sil_units',
        ] as $field) {
            self::assertSame(0, $single[$field], $field);
            self::assertSame(0, $batch[$field], 'batch '.$field);
        }
        self::assertNull($single['annual_grant_sil']);
        self::assertNull($batch['annual_grant_sil']);
        self::assertSame(1, $single['domain_version']);
        self::assertFalse($single['is_sil_aware']);
        self::assertSame($single['projected_year_total'], $single['projected_year_total_all_buckets']);
        self::assertSame($single['projected_year_entitlement'], $single['projected_year_entitlement_all_buckets']);
        self::assertSame(300.0, $single['remaining_leave_value']);
        self::assertSame($single['remaining_leave_value'], $batch['remaining_leave_value']);
        self::assertSame(1.0, $single['remaining_vl']);
        self::assertSame(2.0, $single['remaining_sl']);
    }

    public function test_excluding_one_linked_request_retains_other_linked_and_unlinked_history(): void
    {
        $employee = $this->makeEmployee(517, 1517);
        $this->snapshot($employee, 2, ['opening_vl' => '20.000', 'opening_sl' => '20.000', 'opening_sil' => '20.000']);
        $excluded = $this->leave($employee, ['leave_credit_bucket' => 'sil', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-08-01']);
        $other = $this->leave($employee, ['modleave' => 2, 'leave_credit_bucket' => 'vl', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-08-02']);
        DB::table('leaveconsume')->insert([
            ['leavefile' => $excluded, 'emid' => $employee->id, 'dateeffect' => '2026-08-01', 'vl' => '0.000', 'sl' => '0.000', 'sil' => '1.000'],
            ['leavefile' => $other, 'emid' => $employee->id, 'dateeffect' => '2026-08-02', 'vl' => '2.000', 'sl' => '9.000', 'sil' => '0.000'],
            ['leavefile' => null, 'emid' => $employee->id, 'dateeffect' => '2026-08-03', 'vl' => '3.000', 'sl' => '4.000', 'sil' => '8.000'],
        ]);

        $balance = $this->balances->calculate($employee, 2026, '2026-09-14', $excluded);
        self::assertSame(5.0, $balance['consumed_vl']);
        self::assertSame(4.0, $balance['consumed_sl']);
        self::assertSame(0.0, $balance['consumed_sil']);
        self::assertSame(15.0, $balance['remaining_vl']);
        self::assertSame(16.0, $balance['remaining_sl']);
        self::assertSame(20.0, $balance['remaining_sil']);
    }

    public function test_single_and_batch_match_for_annual_adjustment_consumption_and_negative_states(): void
    {
        $v1Annual = $this->makeEmployee(518, 1518);
        $v2Annual = $this->makeEmployee(519, 1519);
        $adjusted = $this->makeEmployee(520, 1520);
        $consumed = $this->makeEmployee(521, 1521);
        $negative = $this->makeEmployee(522, 1522);

        $this->snapshot($v1Annual, 1, [
            'accrual_method' => 'annual_upfront',
            'calculated_annual_grant_vl' => '3.125',
            'calculated_annual_grant_sl' => '2.250',
            'calculated_annual_grant_sil' => '9.000',
        ]);
        $this->snapshot($v2Annual, 2, [
            'accrual_method' => 'annual_upfront',
            'calculated_annual_grant_vl' => '3.125',
            'calculated_annual_grant_sl' => '2.250',
            'calculated_annual_grant_sil' => '1.375',
        ]);
        $adjustedSnapshot = $this->snapshot($adjusted, 2, ['opening_vl' => '2.000', 'opening_sl' => '2.000', 'opening_sil' => '2.000']);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $adjustedSnapshot, 'effective_date' => '2026-09-01',
            'vl_amount' => '0.125', 'sl_amount' => '-0.250', 'sil_amount' => '0.375',
            'reason' => 'Parity adjustment', 'created_by' => $this->actor->id, 'created_at' => now(),
        ]);
        $this->snapshot($consumed, 2, ['opening_vl' => '4.000', 'opening_sl' => '4.000', 'opening_sil' => '4.000']);
        $consumedLeave = $this->leave($consumed, ['leave_credit_bucket' => 'sil', 'apprec' => 1, 'hrrev' => 1, 'dincfdate' => '2026-08-01']);
        DB::table('leaveconsume')->insert([
            'leavefile' => $consumedLeave, 'emid' => $consumed->id, 'dateeffect' => '2026-08-01',
            'vl' => '0.000', 'sl' => '0.000', 'sil' => '1.125',
        ]);
        $negativeSnapshot = $this->snapshot($negative, 2, ['opening_sil' => '1.000']);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $negativeSnapshot, 'effective_date' => '2026-09-01',
            'vl_amount' => '0.000', 'sl_amount' => '0.000', 'sil_amount' => '-2.000',
            'reason' => 'Parity negative', 'created_by' => $this->actor->id, 'created_at' => now(),
        ]);
        $this->leave($negative, ['leave_credit_bucket' => 'sil', 'silnoday' => '0.500']);

        $employees = collect([$v1Annual, $v2Annual, $adjusted, $consumed, $negative]);
        $batch = $this->balances->calculateMany($employees, 2026, '2026-09-14');
        foreach ($employees as $employee) {
            $single = $this->balances->calculate($employee, 2026, '2026-09-14');
            foreach ($this->parityFields() as $field) {
                self::assertSame($single[$field], $batch[$employee->id][$field], $employee->id.':'.$field);
            }
        }
    }

    public function test_explicit_vl_and_sl_override_conflicting_types_and_balance_scopes_employee_and_year(): void
    {
        $target = $this->makeEmployee(523, 1523);
        $other = $this->makeEmployee(524, 1524);
        $this->snapshot($target, 2, ['opening_vl' => '10.000', 'opening_sl' => '10.000', 'opening_sil' => '10.000']);
        $this->snapshot($other, 2, ['opening_sil' => '10.000']);

        $this->leave($target, [
            'modleave' => 2, 'leave_credit_bucket' => 'vl',
            'vlnoday' => '1.000', 'slnoday' => '8.000', 'silnoday' => '8.000',
        ]);
        $this->leave($target, [
            'modleave' => 4, 'leave_credit_bucket' => 'sl',
            'vlnoday' => '7.000', 'slnoday' => '2.000', 'silnoday' => '7.000',
        ]);
        $this->leave($other, ['leave_credit_bucket' => 'sil', 'silnoday' => '6.000']);
        $this->leave($target, ['filingdate' => '2025-09-01', 'dincfdate' => '2025-10-01', 'leave_credit_bucket' => 'sil', 'silnoday' => '5.000']);

        $balance = $this->balances->calculate($target, 2026, '2026-09-14');
        self::assertSame(1.0, $balance['reserved_vl']);
        self::assertSame(2.0, $balance['reserved_sl']);
        self::assertSame(0.0, $balance['reserved_sil']);
        self::assertSame(9.0, $balance['available_vl']);
        self::assertSame(8.0, $balance['available_sl']);
        self::assertSame(10.0, $balance['available_sil']);
    }

    public function test_negative_sil_adjustment_without_reservation_is_allowed_with_warning(): void
    {
        $employee = $this->makeEmployee(525, 1525);
        $snapshotId = $this->snapshot($employee, 2, ['opening_sil' => '0.250']);

        $preview = $this->adjustments->preview($snapshotId, '0', '0', '-0.500', '2026-09-14', 'Allowed SIL deficit');
        self::assertTrue($preview['can_post']);
        self::assertSame([], $preview['blockers']);
        self::assertStringContainsString('negative leave-credit balance', implode(' ', $preview['warnings']));
        $posted = $this->adjustments->post(
            $snapshotId, '0', '0', '-0.500', '2026-09-14', 'Allowed SIL deficit',
            $preview['fingerprint'], $this->actor->id,
        );
        self::assertSame('-0.500', $posted['adjustment']['sil_amount']);
        self::assertSame('-0.250', $posted['balance']['remaining_sil']);
        self::assertSame('-0.250', $posted['balance']['available_sil']);
    }

    public function test_v1_remaining_leave_value_clamps_each_bucket_and_preserves_missing_salary_and_cent_rounding(): void
    {
        $negativeVl = $this->makeEmployee(526, 1526);
        $negativeSl = $this->makeEmployee(527, 1527);
        $missingSalary = $this->makeEmployee(528, 1528);
        $centBoundary = $this->makeEmployee(529, 1529);
        $vlSnapshot = $this->snapshot($negativeVl, 1, ['opening_vl' => '1.000', 'opening_sl' => '2.000']);
        $slSnapshot = $this->snapshot($negativeSl, 1, ['opening_vl' => '1.000', 'opening_sl' => '2.000']);
        $this->snapshot($missingSalary, 1, ['opening_vl' => '1.234']);
        $this->snapshot($centBoundary, 1, ['opening_vl' => '1.005', 'opening_sl' => '2.006']);
        foreach ([[$vlSnapshot, '-2.000', '0.000'], [$slSnapshot, '0.000', '-3.000']] as [$snapshotId, $vl, $sl]) {
            DB::table('leave_credit_adjustments')->insert([
                'snapshot_id' => $snapshotId, 'effective_date' => '2026-09-01',
                'vl_amount' => $vl, 'sl_amount' => $sl, 'sil_amount' => '0.000',
                'reason' => 'Valuation clamp', 'created_by' => $this->actor->id, 'created_at' => now(),
            ]);
        }
        $grade = DB::table('salarygrade')->insertGetId(['dayamt' => '99.99']);
        $centGrade = DB::table('salarygrade')->insertGetId(['dayamt' => '123.47']);
        DB::table('emsalary')->insert([
            ['emid' => $negativeVl->id, 'salid' => $grade],
            ['emid' => $negativeSl->id, 'salid' => $grade],
            ['emid' => $centBoundary->id, 'salid' => $centGrade],
        ]);

        self::assertSame(199.98, $this->balances->calculate($negativeVl, 2026, '2026-09-14')['remaining_leave_value']);
        self::assertSame(99.99, $this->balances->calculate($negativeSl, 2026, '2026-09-14')['remaining_leave_value']);
        self::assertSame(0.0, $this->balances->calculate($missingSalary, 2026, '2026-09-14')['remaining_leave_value']);
        self::assertSame(371.77, $this->balances->calculate($centBoundary, 2026, '2026-09-14')['remaining_leave_value']);
    }

    public function test_filing_activation_reuses_existing_controllers_without_a_new_filing_service(): void
    {
        $filing = file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeLeaveController.php')) ?: '';
        $approval = file_get_contents(app_path('Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php')) ?: '';
        self::assertStringContainsString('validateFilingAllocationWithSil', $filing);
        self::assertStringContainsString('leave_credit_bucket', $filing);
        self::assertStringContainsString('silapp', $approval);
        self::assertStringContainsString('silnoday', $approval);
        self::assertStringContainsString('leaveconsume', $approval);
        self::assertFileDoesNotExist(app_path('Services/Leave/LeaveCreditFilingService.php'));
    }

    public function test_filing_domain_matrix_and_sil_finalization_are_server_authoritative_and_idempotent(): void
    {
        $legacy = $this->makeEmployee(530, 1530);
        $this->snapshot($legacy, 1, ['opening_vl' => '2.000', 'opening_sl' => '2.000']);
        $legacyBalance = $this->balances->calculate($legacy, 2026, '2026-09-01');

        self::assertSame('vl', $this->balances->validateFilingAllocationWithSil('Vacation Leave', 0.5, 0.5, 0, 0, $legacyBalance)['bucket']);
        self::assertSame('sl', $this->balances->validateFilingAllocationWithSil('Sick Leave', 0.5, 0, 0.5, 0, $legacyBalance)['bucket']);
        self::assertSame('vl', $this->balances->validateFilingAllocationWithSil('Forced Leave', 0.5, 0.5, 0, 0, $legacyBalance)['bucket']);
        try {
            $this->balances->validateFilingAllocationWithSil('Service Incentive Leave', 0.5, 0, 0, 0.5, $legacyBalance);
            self::fail('Legacy domain must reject code-6 SIL filing.');
        } catch (\DomainException) {
            self::assertTrue(true);
        }

        $aware = $this->makeEmployee(531, 1531);
        $this->snapshot($aware, 2, ['opening_vl' => '2.000', 'opening_sl' => '2.000', 'opening_sil' => '2.000']);
        $awareBalance = $this->balances->calculate($aware, 2026, '2026-09-01');
        self::assertSame('vl', $this->balances->validateFilingAllocationWithSil('Vacation Leave', 0.5, 0.5, 0, 0, $awareBalance)['bucket']);
        self::assertSame('sl', $this->balances->validateFilingAllocationWithSil('Sick Leave', 0.5, 0, 0.5, 0, $awareBalance)['bucket']);
        self::assertSame('sil', $this->balances->validateFilingAllocationWithSil('Forced Leave', 0.5, 0, 0, 0.5, $awareBalance)['bucket']);
        self::assertSame('sil', $this->balances->validateFilingAllocationWithSil('Service Incentive Leave', 0.5, 0, 0, 0.5, $awareBalance)['bucket']);
        self::assertNull($this->balances->validateFilingAllocationWithSil('Maternity/Paternity', 0.5, 0, 0, 0, $awareBalance)['bucket']);
        self::assertNull($this->balances->validateFilingAllocationWithSil('Others', 0.5, 0, 0, 0, $awareBalance)['bucket']);

        $leaveId = $this->leave($aware, [
            'modleave' => 6, 'noworkday' => '0.500', 'leavenoday' => '0.500',
            'dincfdate' => '2026-09-10', 'dinctdate' => '2026-09-10',
            'leave_credit_bucket' => 'sil', 'silnoday' => '0.500', 'remsilnoday' => '2.000',
            'apprec' => 1, 'hrrev' => 0,
        ]);
        Gate::before(static fn (): bool => true);
        $this->actingAs($this->actor);
        $controller = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController::class);
        $response = $controller->approve(Request::create('/transaction/leave/approve', 'POST', ['id' => $leaveId]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('0.500', (string) DB::table('leavehrapp')->where('leavefile', $leaveId)->value('silapp'));
        self::assertSame('0.500', (string) DB::table('leaveconsume')->where('leavefile', $leaveId)->value('sil'));
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $leaveId)->count());

        try {
            $controller->approve(Request::create('/transaction/leave/approve', 'POST', ['id' => $leaveId]));
            self::fail('Finalization retry must not create duplicate consumption.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $leaveId)->count());
    }

    private function makeEmployee(int $id, int $dtrId): EmployeeModel
    {
        $this->employee($id);
        DB::table('employee')->where('id', $id)->update(['dtrid' => $dtrId, 'entrydate' => '2020-01-01']);

        return EmployeeModel::query()->findOrFail($id);
    }

    /** @param array<string, mixed> $overrides */
    private function snapshot(EmployeeModel $employee, int $domainVersion, array $overrides = []): int
    {
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid, 'yrleave' => 2026,
            'vacleave' => '0.000', 'sickleave' => '0.000', 'silleave' => '0.000',
            'remvleave' => '0.000', 'remsleave' => '0.000', 'remsilleave' => '0.000', 'montheffect' => 1,
        ]);

        return (int) DB::table('leave_credit_year_snapshots')->insertGetId(array_replace([
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid, 'employee_code_snapshot' => 'SIL-'.$employee->id,
            'credit_year' => 2026, 'policy_id' => null, 'policy_name_snapshot' => '2C Synthetic',
            'source' => 'policy', 'domain_version' => $domainVersion, 'accrual_method' => 'monthly',
            'vl_credit_amount' => '0.000', 'sl_credit_amount' => '0.000', 'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year', 'resolved_effectivity_month' => 1,
            'annual_proration_method' => null, 'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null, 'calculated_annual_grant_sil' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null,
            'opening_vl' => '0.000', 'opening_sl' => '0.000', 'opening_sil' => '0.000',
            'carryover_vl' => '0.000', 'carryover_sl' => '0.000', 'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000', 'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_adjustment_sil' => '0.000', 'manual_opening_reason' => null,
            'initialized_by' => null, 'initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function leave(EmployeeModel $employee, array $overrides): int
    {
        return (int) DB::table('leavefile')->insertGetId(array_replace([
            'emid' => $employee->id, 'emdtrid' => $employee->dtrid, 'filingdate' => '2026-09-01',
            'dincfdate' => '2026-10-01', 'modleave' => 1, 'vlnoday' => '0.000', 'slnoday' => '0.000',
            'silnoday' => '0.000', 'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000',
            'apprec' => 0, 'hrrev' => 0,
        ], $overrides));
    }

    private function createLegacyLeaveTables(): void
    {
        Schema::create('emleaverec', fn (Blueprint $table) => [
            $table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('yrleave'),
            $table->decimal('remvleave', 11, 3)->default(0), $table->decimal('remsleave', 11, 3)->default(0),
            $table->decimal('vacleave', 11, 3)->default(0), $table->decimal('sickleave', 11, 3)->default(0),
            $table->integer('montheffect')->nullable(),
        ]);
        Schema::create('leavefile', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('emid'), $table->integer('emdtrid')->nullable(),
            $table->date('filingdate')->nullable(), $table->date('dincfdate')->nullable(), $table->date('dinctdate')->nullable(),
            $table->integer('modleave')->nullable(), $table->decimal('vlnoday', 10, 3)->nullable()->default(0),
            $table->decimal('slnoday', 10, 3)->nullable()->default(0), $table->decimal('remvlnoday', 11, 3)->nullable()->default(0),
            $table->decimal('remslnoday', 11, 3)->nullable()->default(0), $table->decimal('noworkday', 10, 3)->nullable(),
            $table->decimal('leavenoday', 10, 3)->nullable(), $table->decimal('appday', 10, 3)->nullable(),
            $table->decimal('appwpay', 10, 3)->nullable(), $table->decimal('appother', 10, 3)->nullable(),
            $table->string('appdayname')->nullable(), $table->string('apprecname')->nullable(),
            $table->integer('apprec')->nullable(), $table->integer('hrrev')->nullable(),
        ]);
        Schema::create('leavehrapp', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('leavefile')->nullable(), $table->decimal('rem', 11, 3)->nullable()->default(0),
            $table->decimal('slapp', 11, 3)->nullable()->default(0), $table->decimal('vlapp', 11, 3)->nullable()->default(0),
        ]);
        Schema::create('leaveconsume', fn (Blueprint $table) => [
            $table->increments('int'), $table->integer('leavefile')->nullable(), $table->integer('emid'),
            $table->date('datefile')->nullable(), $table->date('dateeffect')->nullable(), $table->decimal('vl', 11, 3)->nullable()->default(0), $table->decimal('sl', 11, 3)->nullable()->default(0),
        ]);
        Schema::create('salarygrade', fn (Blueprint $table) => [
            $table->increments('id'), $table->decimal('dayamt', 12, 2)->default(0),
        ]);
        Schema::create('emsalary', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('emid'), $table->integer('salid')->nullable(),
        ]);
    }

    /** @return list<string> */
    private function parityFields(): array
    {
        return [
            'configured', 'integrity_error', 'credit_year', 'as_of_date', 'effectivity_month',
            'stored_effectivity_month', 'accrual_method', 'snapshot_id', 'snapshot_source',
            'domain_version', 'is_sil_aware',
            'remaining_value_eligible_vl', 'remaining_value_eligible_sl', 'remaining_value_eligible_sil',
            'dtr_leave_credit_conversion_enabled', 'dtr_leave_credit_conversion_bucket', 'earned_months',
            'opening_vl', 'opening_sl', 'opening_sil',
            'monthly_accrual_vl', 'monthly_accrual_sl', 'monthly_accrual_sil',
            'accrued_vl', 'accrued_sl', 'accrued_sil',
            'adjustment_vl', 'adjustment_sl', 'adjustment_sil',
            'earned_vl', 'earned_sl', 'earned_sil',
            'consumed_vl', 'consumed_sl', 'consumed_sil',
            'reserved_vl', 'reserved_sl', 'reserved_sil',
            'remaining_vl', 'remaining_sl', 'remaining_sil',
            'available_vl', 'available_sl', 'available_sil',
            'display_remaining_vl', 'display_remaining_sl', 'display_remaining_sil',
            'display_available_vl', 'display_available_sl', 'display_available_sil',
            'annual_grant_vl', 'annual_grant_sl', 'annual_grant_sil',
            'projected_year_vl', 'projected_year_sl', 'projected_year_sil',
            'projected_year_total', 'projected_year_entitlement',
            'projected_year_total_all_buckets', 'projected_year_entitlement_all_buckets',
            'daily_salary', 'remaining_leave_value', 'integrity_warnings',
            'opening_vl_units', 'opening_sl_units', 'opening_sil_units',
            'earned_vl_units', 'earned_sl_units', 'earned_sil_units',
            'consumed_vl_units', 'consumed_sl_units', 'consumed_sil_units',
            'reserved_vl_units', 'reserved_sl_units', 'reserved_sil_units',
            'remaining_vl_units', 'remaining_sl_units', 'remaining_sil_units',
            'available_vl_units', 'available_sl_units', 'available_sil_units',
        ];
    }
}
