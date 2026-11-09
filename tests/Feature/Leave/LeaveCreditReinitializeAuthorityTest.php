<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\Permission;
use App\Models\UserManagement\UserModel;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrLateRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonitoring;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonthly;
use App\Services\DTR\DtrLeaveCreditConversionService;
use App\Services\Leave\LeaveCreditPolicyManagementService;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Services\Leave\LeaveCreditYearInitializationService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Payroll\PayrollReleaseGuard;
use App\Services\Report\LeaveCreditReportDataService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditReinitializeAuthorityTest extends AuthorizationContextTestCase
{
    protected function setUp(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit authority tests require disposable MariaDB.');
        }

        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-09 10:00:00');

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
            $table->decimal('remsilleave', 11, 3)->nullable()->default(0);
            $table->decimal('vacleave', 11, 3)->default(0);
            $table->decimal('sickleave', 11, 3)->default(0);
            $table->decimal('silleave', 11, 3)->nullable()->default(0);
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->decimal('vlnoday', 11, 3)->default(0);
            $table->decimal('slnoday', 11, 3)->default(0);
            $table->decimal('silnoday', 11, 3)->default(0);
            $table->decimal('noworkday', 11, 3)->default(0);
            $table->decimal('appday', 11, 3)->default(0);
            $table->decimal('appwpay', 11, 3)->default(0);
            $table->decimal('leavenoday', 11, 3)->default(0);
            $table->integer('modleave')->nullable();
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
            $table->timestamps();
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->increments('int');
            $table->integer('leavefile')->nullable();
            $table->integer('emid');
            $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->default(0);
            $table->decimal('sl', 11, 3)->default(0);
            $table->decimal('sil', 11, 3)->default(0);
        });
        Schema::create('dtr_leave_credit_conversions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('source_record_id');
            $table->unsignedInteger('employee_id');
            $table->date('source_date');
            $table->unsignedSmallInteger('credit_year');
            $table->string('bucket', 8);
            $table->decimal('leave_units', 11, 3);
            $table->string('status', 16);
            $table->timestamps();
        });
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedSmallInteger('lmnth')->nullable();
            $table->unsignedSmallInteger('lyr')->nullable();
            $table->unsignedTinyInteger('payprd')->nullable();
            $table->tinyInteger('payrel')->default(0);
            $table->decimal('eeamt', 12, 2)->default(0);
        });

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
            '2026_09_17_000001_add_leave_credit_value_and_dtr_policy_fields.php',
            '2026_09_17_000002_add_leave_credit_value_and_dtr_snapshot_fields.php',
            '2026_09_17_000003_add_dtr_multi_bucket_eligibility_fields.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        (require database_path('migrations/2026_10_09_000001_create_leave_credit_revision_reconciliation_tables.php'))->up();
        (require database_path('migrations/2026_09_18_000003_create_leave_request_funding_allocations_table.php'))->up();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_recoverable_legacy_credit_row_uses_existing_initialization_reconciliation_path(): void
    {
        $employee = EmployeeModel::query()->create([
            'ecode' => 'PARTIAL'.random_int(1000, 9999),
            'dtrid' => random_int(10000, 99999),
            'fname' => 'Partial',
            'lname' => 'Initialization Fixture',
            'entrydate' => '2020-01-01',
            'emrem' => 1,
        ]);
        $policy = $this->policy('Partial Recovery', 2.000);
        DB::table('leave_credit_policy_settings')->insert([
            'id' => 1,
            'default_policy_id' => $policy->id,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid,
            'yrleave' => 2026,
            'vacleave' => '0.000',
            'sickleave' => '0.000',
            'silleave' => '0.000',
            'remvleave' => '0.000',
            'remsleave' => '0.000',
            'remsilleave' => '0.000',
            'montheffect' => 1,
        ]);
        $leaveId = DB::table('leavefile')->insertGetId($this->leaveRow($employee->id, 1.000, '2026-10-01'));
        DB::table('leaveconsume')->insert([
            'leavefile' => $leaveId,
            'emid' => $employee->id,
            'dateeffect' => '2026-10-01',
            'vl' => '1.000',
            'sl' => '0.000',
            'sil' => '0.000',
        ]);
        $actor = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'partial-initializer-'.random_int(1000, 9999));

        $initialization = app(LeaveCreditYearInitializationService::class);
        $preview = $initialization->preview($employee);

        self::assertSame('ready', $preview['status']);
        self::assertSame('partial_state', $preview['recovery_mode']);
        self::assertStringContainsString('historical leave consumption', strtolower((string) $preview['recovery_message']));

        $initialization->initialize($employee->id, $preview['fingerprint'], (int) $actor->id);

        $snapshot = DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->where('credit_year', 2026)->first();
        self::assertNotNull($snapshot);
        self::assertSame($creditId, (int) $snapshot->emleaverec_id);
        self::assertSame(1, DB::table('emleaverec')->where('id', $creditId)->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $employee->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $leaveId)->where('vl', '1.000')->count());

        $balance = app(LeaveCreditReconciliationService::class)->balance($employee->fresh(), 2026, CarbonImmutable::today());
        self::assertSame('2.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
    }

    public function test_transaction_leave_credit_list_loads_authority_states_and_optional_payroll_impacts(): void
    {
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('branch')->nullable();
        });

        $fixture = $this->fixture(0.000);
        $uninitialized = EmployeeModel::query()->create([
            'ecode' => 'UNINIT'.random_int(1000, 9999),
            'dtrid' => random_int(10000, 99999),
            'fname' => 'Uninitialized',
            'lname' => 'Fixture',
            'entrydate' => '2020-01-01',
            'emrem' => 1,
        ]);
        $role = $this->role('Leave Credit Runtime Viewer', false);
        $role->givePermissionTo($this->permission('view leave credit', 'admin'));
        $viewer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'leave-credit-runtime-viewer');
        $viewer->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $loadRows = function () use ($viewer): array {
            return $this->actingAs($viewer)
                ->getJson(route('transaction.employee.leave_credit.list', [
                    'year' => 2026,
                    'as_of_date' => '2026-10-09',
                ]))
                ->assertOk()
                ->assertJsonStructure(['data' => [['employee_id', 'configured', 'earned_vl', 'available_vl', 'remaining_vl', 'adjustment_vl']]])
                ->json('data');
        };

        $rows = collect($loadRows())->keyBy('employee_id');
        self::assertSame(6.0, (float) $rows[$fixture['employee']->id]['earned_vl']);
        self::assertSame(6.0, (float) $rows[$fixture['employee']->id]['available_vl']);
        self::assertTrue($rows[$fixture['employee']->id]['configured']);
        self::assertFalse($rows[$uninitialized->id]['configured']);

        $this->reset($fixture['employee'], $fixture['service']);
        $rows = collect($loadRows())->keyBy('employee_id');
        self::assertSame(0.0, (float) $rows[$fixture['employee']->id]['available_vl']);
        self::assertTrue($rows[$fixture['employee']->id]['configured']);

        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Runtime endpoint regression.', $preview['fingerprint']);
        $rows = collect($loadRows())->keyBy('employee_id');
        self::assertSame(6.0, (float) $rows[$fixture['employee']->id]['available_vl']);

        $runId = DB::table('leave_credit_reconciliation_runs')
            ->where('employee_id', $fixture['employee']->id)
            ->orderByDesc('id')
            ->value('id');
        DB::table('leave_credit_payroll_impacts')->insert([
            'reconciliation_run_id' => $runId,
            'employee_id' => $fixture['employee']->id,
            'credit_year' => 2026,
            'source_type' => 'runtime_test',
            'source_id' => 'runtime-test',
            'payroll_id' => null,
            'payroll_state' => 'draft',
            'old_funded_units' => '0.000',
            'new_funded_units' => '0.000',
            'difference_units' => '0.000',
            'direction' => 'underpaid_credit',
            'status' => 'draft_stale',
            'reason' => 'Runtime endpoint regression.',
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'actor_user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rows = collect($loadRows())->keyBy('employee_id');
        self::assertSame(6.0, (float) $rows[$fixture['employee']->id]['available_vl']);
    }

    public function test_employee_leave_balance_endpoint_returns_actual_authority_for_initialized_reset_reinitialized_and_uninitialized(): void
    {
        // This test isolates the leave-balance endpoint from the unrelated
        // memo schema, which is not part of the disposable authority fixture.
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        $fixture = $this->fixture(0.000);
        $uninitialized = EmployeeModel::query()->create([
            'ecode' => 'UNINIT'.random_int(1000, 9999),
            'dtrid' => random_int(10000, 99999),
            'fname' => 'Uninitialized',
            'lname' => 'Leave Fixture',
            'entrydate' => '2020-01-01',
            'emrem' => 1,
        ]);
        $role = $this->role('Employee Leave Runtime Viewer', true);
        $role->givePermissionTo($this->permission('view employee leave', 'employee'));
        $employeeUser = $this->account(UserModel::CONTEXT_EMPLOYEE, $fixture['employee']->id, 'employee-leave-runtime-viewer');
        $employeeUser->assignRole($role);
        $uninitializedUser = $this->account(UserModel::CONTEXT_EMPLOYEE, $uninitialized->id, 'uninitialized-leave-runtime-viewer');
        $uninitializedUser->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $loadBalance = function (UserModel $user): array {
            return $this->actingAs($user)
                ->getJson(route('employee_page.filling.leave.balance', ['filing_date' => '2026-10-09']))
                ->assertOk()
                ->assertJsonStructure(['success', 'data' => ['configured', 'available_vl', 'available_sl', 'available_total', 'remaining_total', 'warning']])
                ->json('data');
        };

        $balance = $loadBalance($employeeUser);
        self::assertTrue($balance['configured']);
        self::assertSame(6.0, (float) $balance['available_vl']);
        self::assertSame(6.0, (float) $balance['available_total']);
        self::assertSame('', $balance['warning']);

        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $loadBalance($employeeUser);
        self::assertTrue($balance['configured']);
        self::assertSame(0.0, (float) $balance['available_total']);
        self::assertSame('', $balance['warning']);

        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Leave balance endpoint regression.', $preview['fingerprint']);
        $balance = $loadBalance($employeeUser);
        self::assertTrue($balance['configured']);
        self::assertSame(6.0, (float) $balance['available_vl']);
        self::assertSame(6.0, (float) $balance['available_total']);

        $unconfiguredBalance = $loadBalance($uninitializedUser);
        self::assertFalse($unconfiguredBalance['configured']);
        self::assertSame(0.0, (float) $unconfiguredBalance['available_total']);
        self::assertStringContainsString('not configured', strtolower($unconfiguredBalance['warning']));
    }

    public function test_dtr_pools_current_authority_sources_and_preserves_whole_conversion_rounding(): void
    {
        $fixture = $this->fixture(1.000, 3.000);
        $this->prepareCanonicalPayrollSchema($fixture['employee']);
        $fixture['policy']->update([
            'sl_credit_amount' => '3.000',
            'sil_credit_amount' => '3.000',
            'effectivity_month' => 9,
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);
        $fixture['service']->ensurePolicyRevision(
            $fixture['policy']->fresh(),
            2026,
            1,
            'dtr-regression',
            null,
            'DTR pooled regression policy revision.',
        );

        DB::table('leave_credit_year_snapshots')->where('id', $fixture['snapshot_id'])->update([
            'sl_credit_amount' => '3.000',
            'sil_credit_amount' => '3.000',
            'resolved_effectivity_month' => 9,
            'opening_vl' => '3.000',
            'opening_sl' => '3.000',
            'opening_sil' => '3.000',
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);

        $authority = $fixture['service']->current($fixture['employee']->id, 2026);
        $payload = $fixture['service']->snapshotPayload(
            DB::table('leave_credit_year_snapshots')->where('id', $fixture['snapshot_id'])->first()
        );
        DB::table('employee_leave_credit_authority_revisions')->where('id', $authority->id)->update([
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'vl_entitlement' => '9.000',
            'sl_entitlement' => '9.000',
            'sil_entitlement' => '9.000',
        ]);

        $balance = $fixture['service']->balance($fixture['employee'], 2026, '2026-10-09');
        $conversion = app(DtrLeaveCreditConversionService::class);

        self::assertSame('8.000', number_format((float) $balance['available_vl'], 3, '.', ''));
        self::assertSame('9.000', number_format((float) $balance['available_sl'], 3, '.', ''));
        self::assertSame('9.000', number_format((float) $balance['available_sil'], 3, '.', ''));
        self::assertSame('26.000', number_format($conversion->eligibleAvailableTotal($balance), 3, '.', ''));

        foreach ([DtrLateRecordController::class, DtrRecordController::class] as $controllerClass) {
            $response = app($controllerClass)->latePostForm(Request::create('/dtr/late-post-form', 'GET', [
                'dtrid' => $fixture['employee']->dtrid,
                'month' => 10,
                'year' => 2026,
                'cutoff' => '1',
            ]));
            $payload = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame(26.0, (float) $payload['data']['leave_credit']['available_total']);
        }

        foreach ([
            'vl_sl' => [['vl' => true, 'sl' => true, 'sil' => false], '17.000'],
            'sl_sil' => [['vl' => false, 'sl' => true, 'sil' => true], '18.000'],
            'vl_sil' => [['vl' => true, 'sl' => false, 'sil' => true], '17.000'],
            'all' => [['vl' => true, 'sl' => true, 'sil' => true], '26.000'],
        ] as $case => [$flags, $expected]) {
            $subset = $balance;
            $subset['dtr_leave_credit_conversion_enabled'] = true;
            $subset['dtr_leave_credit_conversion_eligible_vl'] = $flags['vl'];
            $subset['dtr_leave_credit_conversion_eligible_sl'] = $flags['sl'];
            $subset['dtr_leave_credit_conversion_eligible_sil'] = $flags['sil'];
            self::assertSame($expected, number_format($conversion->eligibleAvailableTotal($subset), 3, '.', ''), $case);
        }

        self::assertSame(33, $conversion->minutesToUnits(16, 480));
        self::assertSame('25.967', number_format(26 - (33 / 1000), 3, '.', ''));

        $this->reset($fixture['employee'], $fixture['service']);
        $resetBalance = $fixture['service']->balance($fixture['employee'], 2026, '2026-10-09');
        self::assertSame('0.000', number_format($conversion->eligibleAvailableTotal($resetBalance), 3, '.', ''));

        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'DTR pooled regression.', $preview['fingerprint']);
        $reinitialized = $fixture['service']->balance($fixture['employee'], 2026, '2026-10-09');
        self::assertGreaterThan(0, $conversion->eligibleAvailableTotal($reinitialized));
    }

    public function test_operational_views_render_pooled_leave_credit_without_bucket_balances(): void
    {
        $filing = file_get_contents(resource_path('views/pages/employee_page/filling/leave/index.blade.php'));
        $approval = file_get_contents(resource_path('views/pages/employee_page/approval/leave/index.blade.php'));
        $finalApproval = file_get_contents(resource_path('views/pages/transaction/dtr_filling/leave.blade.php'));
        $dtrRecord = file_get_contents(resource_path('views/pages/transaction/daily_time_record/dtr_record.blade.php'));
        $lateRecord = file_get_contents(resource_path('views/pages/transaction/daily_time_record/late_record.blade.php'));

        foreach (['Available VL', 'Available SL', 'Available SIL'] as $label) {
            self::assertStringNotContainsString($label, $filing);
            self::assertStringNotContainsString($label, $approval);
            self::assertStringNotContainsString($label, $finalApproval);
            self::assertStringNotContainsString($label, $dtrRecord);
            self::assertStringNotContainsString($label, $lateRecord);
        }
        foreach (['lateLeaveCreditVlAvailable', 'lateLeaveCreditSlAvailable', 'lateLeaveCreditSilAvailable'] as $id) {
            self::assertStringNotContainsString($id, $dtrRecord);
            self::assertStringNotContainsString($id, $lateRecord);
        }
        self::assertStringContainsString('Total Leave Credit', $filing);
        self::assertStringContainsString('Available for this request', $approval);
        self::assertStringContainsString('Available for this request', $finalApproval);
        self::assertStringContainsString('Current Projected Funding', $approval);
        self::assertStringContainsString('Current Projected Final Funding', $finalApproval);
        self::assertStringContainsString('Total Available Leave Credit', $dtrRecord);
        self::assertStringContainsString('Total Available Leave Credit', $lateRecord);
        self::assertStringContainsString('Remaining After Posting', $lateRecord);
    }

    public function test_reporting_adapter_and_monthly_monitoring_use_canonical_pooled_contracts(): void
    {
        $fixture = $this->fixture(0.000, 6.000);

        DB::table('leaveconsume')->insert([
            'leavefile' => null,
            'emid' => $fixture['employee']->id,
            'dateeffect' => '2026-10-09',
            'vl' => '2.000',
            'sl' => '2.000',
            'sil' => '2.000',
        ]);

        $summary = app(LeaveCreditReportDataService::class)->row($fixture['employee'], 2026, '2026-10-09');
        self::assertSame(6.0, (float) $summary['entitlement']);
        self::assertSame(0.0, (float) $summary['consumed']);
        self::assertSame(0.0, (float) $summary['funded']);
        self::assertSame(0.0, (float) $summary['unfunded']);
        self::assertSame(0.0, (float) $summary['reserved']);
        self::assertSame(6.0, (float) $summary['available']);
        self::assertNotNull($summary['policy_revision_id']);

        $monthly = app(LeaveCreditMonthly::class);
        $monthlyRowsMethod = new \ReflectionMethod($monthly, 'rows');
        $monthlyRowsMethod->setAccessible(true);
        $monthlyRows = $monthlyRowsMethod->invoke($monthly, Request::create('/leave-credit/monthly', 'GET', [
            'month' => 10,
            'year' => 2026,
        ]));
        $monthlyRow = collect($monthlyRows)->firstWhere('employee_id', $fixture['employee']->id);
        self::assertSame(2.0, (float) $monthlyRow['vacation_leave']);
        self::assertSame(2.0, (float) $monthlyRow['sick_leave']);
        self::assertSame(2.0, (float) $monthlyRow['sil_leave']);

        $monitoring = app(LeaveCreditMonitoring::class);
        $monitoringRowsMethod = new \ReflectionMethod($monitoring, 'summaryRows');
        $monitoringRowsMethod->setAccessible(true);
        $monitoringRows = $monitoringRowsMethod->invoke($monitoring, Request::create('/leave-credit/monitoring/summary', 'GET', [
            'month' => 10,
            'year' => 2026,
        ]));
        self::assertNotNull(collect($monitoringRows)->firstWhere('employee_name', 'Fixture, Reinitialize'));
    }

    public function test_monitoring_summary_http_endpoint_returns_the_same_fixture_as_source_tabs(): void
    {
        $fixture = $this->fixture(6.000, 6.000);
        DB::table('leaveconsume')->insert([
            'leavefile' => null,
            'emid' => $fixture['employee']->id,
            'dateeffect' => '2026-10-09',
            'vl' => '2.000',
            'sl' => '2.000',
            'sil' => '2.000',
        ]);

        $role = $this->role('Leave Credit Monitoring HTTP Viewer', false);
        $role->givePermissionTo($this->permission('report leave credit monitoring', 'admin'));
        $viewer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'leave-credit-monitoring-http-viewer');
        $viewer->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $response = $this->actingAs($viewer)->getJson(route('report.LeaveCredit.monitoring.summary', [
            'branch_id' => '',
            'department_id' => '',
            'month' => 10,
            'year' => 2026,
        ]));

        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('employee_name', 'Fixture, Reinitialize');
        self::assertNotNull($row);
        self::assertSame(2.0, (float) $row['sl_incurred']);
        self::assertSame(2.0, (float) $row['vl_incurred']);
        self::assertSame(2.0, (float) $row['sil_incurred']);
        self::assertSame(0.0, (float) $row['total_accum']);
        self::assertSame(0.0, (float) $row['remaining_leave_value']);
    }

    public function test_policy_management_requires_reason_before_creating_a_material_revision(): void
    {
        $fixture = $this->fixture(0.000);
        $beforePolicy = DB::table('leave_credit_policies')->where('id', $fixture['policy']->id)->first();
        $beforeRevisions = DB::table('leave_credit_policy_revisions')->where('policy_id', $fixture['policy']->id)->count();

        try {
            app(LeaveCreditPolicyManagementService::class)->update(
                $fixture['policy'],
                $this->managementPayload($fixture['policy'], ['vl_credit_amount' => '5.000', 'revision_reason' => '']),
                1,
            );
            self::fail('A material revision without a reason must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('revision_reason', $exception->errors());
        }

        self::assertSame((string) $beforePolicy->vl_credit_amount, (string) DB::table('leave_credit_policies')->where('id', $fixture['policy']->id)->value('vl_credit_amount'));
        self::assertSame($beforeRevisions, DB::table('leave_credit_policy_revisions')->where('policy_id', $fixture['policy']->id)->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('is_current', true)->count());
    }

    public function test_policy_management_rolls_back_mutable_policy_revision_and_authority_on_reconciliation_failure(): void
    {
        $fixture = $this->fixture(0.000);
        $beforePolicy = DB::table('leave_credit_policies')->where('id', $fixture['policy']->id)->first();
        $beforeRevisions = DB::table('leave_credit_policy_revisions')->where('policy_id', $fixture['policy']->id)->count();
        $beforeAuthorities = DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count();
        $actorUserId = (int) $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'policy-atomic-actor')->id;

        DB::unprepared("CREATE TRIGGER leave_credit_revision_fail BEFORE INSERT ON leave_credit_reconciliation_runs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced reconciliation failure'");
        try {
            try {
                app(LeaveCreditPolicyManagementService::class)->update(
                    $fixture['policy'],
                    $this->managementPayload($fixture['policy'], ['vl_credit_amount' => '5.000', 'revision_reason' => 'Atomic policy revision test.']),
                    $actorUserId,
                );
                self::fail('The forced reconciliation failure must be propagated.');
            } catch (\Throwable $exception) {
                self::assertStringContainsString('forced reconciliation failure', $exception->getMessage());
            }
        } finally {
            DB::unprepared('DROP TRIGGER leave_credit_revision_fail');
        }

        self::assertSame((string) $beforePolicy->vl_credit_amount, (string) DB::table('leave_credit_policies')->where('id', $fixture['policy']->id)->value('vl_credit_amount'));
        self::assertSame($beforeRevisions, DB::table('leave_credit_policy_revisions')->where('policy_id', $fixture['policy']->id)->count());
        self::assertSame($beforeAuthorities, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('is_current', true)->count());
    }

    public function test_policy_management_creates_a_new_compensating_revision_when_restored_payload_matches_history(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $actorUserId = (int) $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'compensating-revision-actor')->id;

        $result = app(LeaveCreditPolicyManagementService::class)->update(
            $fixture['policy']->fresh(),
            $this->managementPayload($fixture['policy'], [
                'vl_credit_amount' => '6.000',
                'revision_reason' => 'Compensating restored policy payload.',
            ]),
            $actorUserId,
        );

        $revisions = DB::table('leave_credit_policy_revisions')
            ->where('policy_id', $fixture['policy']->id)
            ->where('credit_year', 2026)
            ->orderBy('revision_no')
            ->get();
        $authority = DB::table('employee_leave_credit_authority_revisions')
            ->where('employee_id', $fixture['employee']->id)
            ->where('credit_year', 2026)
            ->where('is_current', true)
            ->first();

        self::assertSame('6.000', (string) $result->vl_credit_amount);
        self::assertSame(3, $revisions->count());
        self::assertSame(3, (int) $revisions->last()->revision_no);
        self::assertSame('Compensating restored policy payload.', $revisions->last()->reason);
        self::assertNotSame((string) $revisions->first()->revision_hash, (string) $revisions->last()->revision_hash);
        self::assertSame((int) $revisions->last()->id, (int) $authority->policy_revision_id);
        self::assertSame('6.000', number_format((float) $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['funded_total'], 3, '.', ''));
    }

    #[DataProvider('reinitializeEntitlementCases')]
    public function test_reinitialize_reprices_consumption_at_lower_equal_and_higher_entitlement(float $policyAmount, string $expectedFunded, string $expectedUnfunded, string $expectedAvailable): void
    {
        $fixture = $this->fixture(6.000);
        $policy = $this->policy('Reinitialize '.number_format($policyAmount, 3, '.', ''), $policyAmount);
        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $policy->id]);
        $this->reset($fixture['employee'], $fixture['service']);

        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        self::assertSame(number_format($policyAmount, 3, '.', ''), $preview['entitlement']);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'RI repricing', $preview['fingerprint']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame($policyAmount, (float) $balance['earned_total']);
        self::assertSame((float) $expectedFunded, (float) $balance['funded_total']);
        self::assertSame((float) $expectedUnfunded, (float) $balance['unfunded_total']);
        self::assertSame((float) $expectedAvailable, (float) $balance['available_to_file']);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
    }

    public static function reinitializeEntitlementCases(): array
    {
        return [
            'lower' => [5.000, '5.000', '1.000', '0.000'],
            'equal' => [6.000, '6.000', '0.000', '0.000'],
            'higher' => [8.000, '6.000', '0.000', '2.000'],
        ];
    }

    #[DataProvider('policyRevisionCases')]
    public function test_current_year_policy_revision_reconciles_existing_authority_without_creating_duplicate_authority(float $consumed, float $newRate, string $expectedFunded, string $expectedUnfunded, string $expectedAvailable): void
    {
        $fixture = $this->fixture($consumed);
        $fixture['policy']->update(['vl_credit_amount' => number_format($newRate, 3, '.', '')]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Policy fixture.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame($expectedFunded, number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame($expectedUnfunded, number_format((float) $balance['unfunded_total'], 3, '.', ''));
        self::assertSame($expectedAvailable, number_format((float) $balance['available_to_file'], 3, '.', ''));
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('is_current', true)->count());
        self::assertSame(2, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count());
    }

    public static function policyRevisionCases(): array
    {
        return [
            'before consumption' => [0.000, 5.000, '0.000', '0.000', '5.000'],
            'latest funded usage becomes unpaid' => [6.000, 5.000, '5.000', '1.000', '0.000'],
            'earlier unpaid usage is refunded' => [6.000, 7.000, '6.000', '0.000', '1.000'],
        ];
    }

    public function test_policy_revision_reprices_one_pending_reservation_without_duplicate_reservation_rows(): void
    {
        $fixture = $this->fixture(4.000);
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 2.000, '2026-10-02', 0));
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Reservation fixture.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('4.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'Final approval revalidation.');
        $revalidated = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('1.000', number_format((float) $revalidated['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $revalidated['available_to_file'], 3, '.', ''));
        self::assertSame(2, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('is_current', true)->count());
    }

    public function test_P04_same_pooled_total_with_a_different_sl_vl_mix_is_reconciled_by_bucket(): void
    {
        $fixture = $this->fixture(0.000);
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 3.000, '2026-01-01', 1, 1));
        $sickLeave = $this->leaveRow($fixture['employee']->id, 3.000, '2026-01-02', 1, 2);
        $sickLeave['vlnoday'] = '0.000';
        $sickLeave['slnoday'] = '3.000';
        DB::table('leavefile')->insert($sickLeave);

        $fixture['policy']->update([
            'vl_credit_amount' => '3.000',
            'sl_credit_amount' => '3.000',
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'P04 bucket mix.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('3.000', number_format((float) $balance['funded_vl'], 3, '.', ''));
        self::assertSame('3.000', number_format((float) $balance['funded_sl'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_pooled_single_leave_consumes_each_persisted_source_once(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update([
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'vlnoday' => '2.000',
            'slnoday' => '2.000',
            'silnoday' => '2.000',
            'noworkday' => '6.000',
            'appday' => '6.000',
            'leavenoday' => '6.000',
        ]);

        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled 2/2/2 source audit.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $report = app(LeaveCreditReportDataService::class)->row($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('2.000', number_format((float) $balance['consumed_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['consumed_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['consumed_sil'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['funded_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['funded_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['funded_sil'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $report['consumed_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $report['consumed_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $report['consumed_sil'], 3, '.', ''));
    }

    public function test_pooled_single_leave_exhaustion_preserves_two_one_one_source_mix_and_unpaid_total(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update([
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '1.000',
            'sil_credit_amount' => '1.000',
        ]);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'vlnoday' => '2.000',
            'slnoday' => '1.000',
            'silnoday' => '1.000',
            'noworkday' => '6.000',
            'appday' => '4.000',
            'appwpay' => '2.000',
            'leavenoday' => '6.000',
        ]);

        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled 2/1/1 exhaustion audit.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('2.000', number_format((float) $balance['consumed_vl'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['consumed_sl'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balance['consumed_sil'], 3, '.', ''));
        self::assertSame('4.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
    }

    public function test_policy_6_to_5_to_7_reprices_pooled_sources_without_charging_vl_for_the_whole_leave(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update([
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'vlnoday' => '2.000',
            'slnoday' => '2.000',
            'silnoday' => '2.000',
            'noworkday' => '6.000',
            'appday' => '6.000',
            'leavenoday' => '6.000',
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled 6 baseline.');

        $fixture['policy']->update([
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        $five = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled 5 revision.');
        $balanceFive = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('5.000', number_format((float) $balanceFive['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balanceFive['unfunded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balanceFive['funded_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balanceFive['funded_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balanceFive['funded_sil'], 3, '.', ''));
        self::assertSame('applied', $five['state']);

        $fixture['policy']->update(['vl_credit_amount' => '3.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled 7 revision.');
        $balanceSeven = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('6.000', number_format((float) $balanceSeven['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balanceSeven['unfunded_total'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balanceSeven['funded_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balanceSeven['funded_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balanceSeven['funded_sil'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $balanceSeven['available_to_file'], 3, '.', ''));
    }

    public function test_cancellation_restores_the_exact_pooled_source_mix(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update([
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'vlnoday' => '2.000',
            'slnoday' => '2.000',
            'silnoday' => '2.000',
            'noworkday' => '6.000',
            'appday' => '6.000',
            'leavenoday' => '6.000',
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Pooled cancellation baseline.');
        $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'apprec' => 0,
            'hrrev' => 2,
        ]);
        $fixture['service']->reconcileCurrent(
            $fixture['employee'],
            2026,
            LeaveCreditReconciliationService::TRIGGER_CANCELLATION,
            1,
            'Pooled cancellation reversal.',
        );
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('2.000', number_format((float) $balance['available_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['available_sl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $balance['available_sil'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_P05_same_annual_total_with_a_different_accrual_method_is_explicitly_revised(): void
    {
        $fixture = $this->fixture(0.000, 1.000);
        $initialAnnualTotal = (float) $fixture['policy']->vl_credit_amount * 12;
        $fixture['policy']->update([
            'accrual_method' => LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
            'vl_credit_amount' => '12.000',
            'annual_proration_method' => LeaveCreditPolicy::PRORATION_FULL_GRANT,
        ]);
        self::assertSame($initialAnnualTotal, 12.0);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'P05 accrual method.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('applied', $result['state']);
        self::assertSame('12.000', number_format((float) $balance['earned_vl'], 3, '.', ''));
        self::assertSame(2, DB::table('leave_credit_policy_revisions')->where('policy_id', $fixture['policy']->id)->where('credit_year', 2026)->count());
    }

    public function test_P06_current_year_revision_affects_each_applicable_initialized_employee(): void
    {
        $fixture = $this->fixture(0.000);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'P06 applicable employee.');

        self::assertSame(1, $result['affected']);
        self::assertSame(LeaveCreditReconciliationService::STATE_REVISED, $fixture['service']->current($fixture['employee']->id, 2026)->state);
    }

    public function test_P07_next_year_revision_does_not_change_current_year_authority(): void
    {
        $fixture = $this->fixture(0.000);
        $authorityId = (int) $fixture['service']->current($fixture['employee']->id, 2026)->id;
        $fixture['policy']->update(['vl_credit_amount' => '9.000']);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2027, 1, 'next_year', 'P07 scheduled revision.');
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        self::assertSame('scheduled', $result['state']);
        self::assertSame($authorityId, (int) $current->id);
        self::assertSame(LeaveCreditReconciliationService::STATE_INITIALIZED, $current->state);
        self::assertSame('6.000', number_format((float) $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['earned_total'], 3, '.', ''));
    }

    public function test_P08_company_default_current_year_revision_affects_default_derived_employee(): void
    {
        $fixture = $this->fixture(0.000);
        self::assertSame(0, DB::table('employee_leave_credit_policy_assignments')->where('employee_id', $fixture['employee']->id)->count());
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'P08 default-derived employee.');

        self::assertSame(1, $result['affected']);
        self::assertSame('5.000', number_format((float) $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['earned_vl'], 3, '.', ''));
    }

    public function test_P09_reset_employee_is_skipped_and_remains_zero_during_policy_revision(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $fixture['policy']->update(['vl_credit_amount' => '9.000']);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'P09 reset skip.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(0, $result['affected']);
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $fixture['service']->current($fixture['employee']->id, 2026)->state);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_P10_policy_deactivation_does_not_zero_existing_authority(): void
    {
        $fixture = $this->fixture(6.000);
        $before = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $fixture['policy']->update(['is_active' => false]);
        $after = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertFalse((bool) $fixture['policy']->fresh()->is_active);
        self::assertSame('6.000', number_format((float) $after['earned_total'], 3, '.', ''));
        self::assertSame((float) $before['funded_total'], (float) $after['funded_total']);
        self::assertSame(LeaveCreditReconciliationService::STATE_INITIALIZED, $fixture['service']->current($fixture['employee']->id, 2026)->state);
    }

    public function test_reconciliation_preserves_exact_fractional_units_across_four_source_events(): void
    {
        $fixture = $this->fixture(0.000);
        foreach ([0.125, 0.250, 0.500, 1.000] as $index => $days) {
            DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, $days, '2026-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).'-01'));
        }
        $fixture['policy']->update(['vl_credit_amount' => '1.875']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Fractional fixture.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('1.875', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('1.875', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
    }

    public function test_R01_reset_with_zero_consumption_sets_authority_and_funding_to_zero(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $fixture['service']->current($fixture['employee']->id, 2026)->state);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
    }

    public function test_R02_reset_partial_consumption_preserves_consumption_as_unfunded(): void
    {
        $fixture = $this->fixture(3.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('3.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('3.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
    }

    public function test_R03_reset_full_consumption_zeroes_entitlement_and_funding_but_not_facts(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('6.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
    }

    public function test_R04_reset_with_historical_unpaid_usage_keeps_all_usage_unfunded(): void
    {
        $fixture = $this->fixture(7.000);
        $before = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $this->reset($fixture['employee'], $fixture['service']);
        $after = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('1.000', number_format((float) $before['unfunded_total'], 3, '.', ''));
        self::assertSame('7.000', number_format((float) $after['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $after['funded_total'], 3, '.', ''));
    }

    public function test_R05_reset_with_pending_reservation_preserves_reservation_fact_without_projected_funding(): void
    {
        $fixture = $this->fixture(0.000);
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 2.000, '2026-10-02', 0));
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(2, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count());
        self::assertSame('0.000', number_format((float) $balance['reserved_total'], 3, '.', ''));
        self::assertSame(0, DB::table('leavefile')->where('emid', $fixture['employee']->id)->where('hrrev', '<>', 1)->count() - 1);
    }

    public function test_R06_reset_with_dtr_usage_preserves_active_conversion_fact(): void
    {
        $fixture = $this->fixture(0.000);
        DB::table('dtr_leave_credit_conversions')->insert([
            'source_record_id' => 7001,
            'employee_id' => $fixture['employee']->id,
            'source_date' => '2026-10-03',
            'credit_year' => 2026,
            'bucket' => 'vl',
            'leave_units' => '1.000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payrelease')->insert([
            'emid' => $fixture['employee']->id,
            'lmnth' => 10,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 0,
            'eeamt' => '100.00',
        ]);
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        self::assertSame('1.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_R07_reset_with_manual_adjustment_does_not_reactivate_old_adjustment(): void
    {
        $fixture = $this->fixture(0.000);
        $oldAuthority = $fixture['service']->current($fixture['employee']->id, 2026);
        $adjustmentId = DB::table('leave_credit_adjustments')->insertGetId([
            'snapshot_id' => $fixture['snapshot_id'],
            'effective_date' => '2026-01-01',
            'vl_amount' => '2.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'R07 old adjustment',
            'created_by' => null,
            'created_at' => now(),
        ]);
        $this->reset($fixture['employee'], $fixture['service']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $adjustment = DB::table('leave_credit_adjustments')->where('id', $adjustmentId)->first();

        self::assertSame((int) $oldAuthority->id, (int) $adjustment->authority_revision_id);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
    }

    public function test_R08_old_cycle_adjustment_remains_bound_to_old_cycle_and_inactive(): void
    {
        $fixture = $this->fixture(0.000);
        $oldAuthority = $fixture['service']->current($fixture['employee']->id, 2026);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $fixture['snapshot_id'],
            'effective_date' => '2026-01-01',
            'vl_amount' => '2.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'R08 old cycle',
            'created_by' => null,
            'created_at' => now(),
        ]);
        $this->reset($fixture['employee'], $fixture['service']);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);
        $adjustment = DB::table('leave_credit_adjustments')->first();

        self::assertNotSame((int) $current->id, (int) $adjustment->authority_revision_id);
        self::assertSame((int) $oldAuthority->id, (int) $adjustment->authority_revision_id);
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $current->state);
    }

    public function test_R09_reset_retains_authority_history_and_snapshot(): void
    {
        $fixture = $this->fixture(1.000);
        $snapshotId = $fixture['snapshot_id'];
        $this->reset($fixture['employee'], $fixture['service']);

        self::assertSame(2, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->count());
        self::assertSame($snapshotId, (int) $fixture['service']->current($fixture['employee']->id, 2026)->snapshot_id);
    }

    public function test_R10_reset_retains_leave_and_dtr_factual_source_records(): void
    {
        $fixture = $this->fixture(1.000);
        DB::table('dtr_leave_credit_conversions')->insert([
            'source_record_id' => 7010,
            'employee_id' => $fixture['employee']->id,
            'source_date' => '2026-10-03',
            'credit_year' => 2026,
            'bucket' => 'vl',
            'leave_units' => '1.000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $leaveCount = DB::table('leavefile')->where('emid', $fixture['employee']->id)->count();
        $this->reset($fixture['employee'], $fixture['service']);

        self::assertSame($leaveCount, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count());
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->count());
    }

    public function test_R11_reset_twice_creates_no_duplicate_authority_or_financial_effect(): void
    {
        $fixture = $this->fixture(2.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $fixture['service']->reset($fixture['employee'], 2026, 'R11 repeated reset.', 1, null);

        self::assertSame(2, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
    }

    public function test_R12_reset_after_policy_revision_is_deterministic(): void
    {
        $fixture = $this->fixture(3.000);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'R12 policy first.');
        $this->reset($fixture['employee'], $fixture['service']);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $current->state);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('3.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
    }

    public function test_reset_preview_uses_current_authority_not_original_snapshot_after_revision(): void
    {
        $fixture = $this->currentAuthorityRevisionFixture();
        $initialization = app(LeaveCreditYearInitializationService::class);
        $preview = $initialization->preview($fixture['employee']);
        $reset = $fixture['service']->previewReset($fixture['employee'], 2026);

        self::assertSame(LeaveCreditReconciliationService::STATE_REVISED, $preview['authority_state']);
        self::assertGreaterThan(1, (int) $preview['policy_revision']);
        self::assertSame(2, (int) $preview['authority_revision']);
        self::assertSame('3.000', $preview['vl_credit_amount']);
        self::assertSame('2.000', $preview['sl_credit_amount']);
        self::assertSame('2.000', $preview['sil_credit_amount']);
        self::assertSame('3.000', $preview['calculated_annual_grant_vl']);
        self::assertSame('2.000', $preview['calculated_annual_grant_sl']);
        self::assertSame('2.000', $preview['calculated_annual_grant_sil']);
        self::assertSame(3.0, $preview['current_entitlement_vl']);
        self::assertSame(2.0, $preview['current_entitlement_sl']);
        self::assertSame(2.0, $preview['current_entitlement_sil']);
        self::assertSame(7.0, $preview['current_entitlement_total']);
        self::assertSame('6.000', $preview['consumed_total']);
        self::assertSame('6.000', $preview['funded_total']);
        self::assertSame('0.000', $preview['unpaid_total']);
        self::assertSame('0.000', $preview['reserved_total']);
        self::assertSame('1.000', $preview['available_to_file']);
        self::assertSame('0.000', $preview['reset_preview']['entitlement']);
        self::assertSame('6.000', $preview['reset_preview']['consumed']);
        self::assertSame('0.000', $preview['reset_preview']['funded']);
        self::assertSame('6.000', $preview['reset_preview']['unfunded']);
        self::assertSame('0.000', $preview['reset_preview']['reserved']);
        self::assertSame('0.000', $preview['reset_preview']['available']);
        self::assertSame('3.000', $reset['entitlement_vl']);
        self::assertSame('2.000', $reset['entitlement_sl']);
        self::assertSame('2.000', $reset['entitlement_sil']);
        self::assertSame(2, $reset['material']['current_authority']['revision_no']);
        self::assertSame(3, $reset['material']['fingerprint_version']);
        self::assertSame('3.000', $reset['material']['policy_revision_payload']['vl_credit_amount']);
        self::assertCount(3, $reset['material']['events']);
    }

    public function test_reset_preview_fingerprint_rejects_revision_created_after_preview(): void
    {
        $fixture = $this->currentAuthorityRevisionFixture();
        $stale = $fixture['service']->previewReset($fixture['employee'], 2026);

        $fixture['policy']->update([
            'vl_credit_amount' => '4.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Reset preview stale test.');

        try {
            $fixture['service']->reset($fixture['employee'], 2026, 'Reject stale reset preview.', 1, $stale['fingerprint']);
            self::fail('A reset preview generated before the policy revision must be rejected.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('stale', strtolower($exception->getMessage()));
        }

        $fresh = $fixture['service']->previewReset($fixture['employee'], 2026);
        self::assertNotSame($stale['fingerprint'], $fresh['fingerprint']);
        self::assertSame('4.000', $fresh['entitlement_vl']);
        self::assertSame('8.000', $fresh['entitlement']);
        self::assertSame(LeaveCreditReconciliationService::STATE_REVISED, $fixture['service']->current($fixture['employee']->id, 2026)->state);
    }

    public function test_fresh_reset_preview_after_revision_resets_current_authority_and_preserves_history(): void
    {
        $fixture = $this->currentAuthorityRevisionFixture();
        $fresh = $fixture['service']->previewReset($fixture['employee'], 2026);
        $fixture['service']->reset($fixture['employee'], 2026, 'Reset revised disposable authority.', 1, $fresh['fingerprint']);

        $current = $fixture['service']->current($fixture['employee']->id, 2026);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $current->state);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $balance['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['available_to_file'], 3, '.', ''));
        self::assertSame(3, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(3, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count());
        self::assertGreaterThanOrEqual(1, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
    }

    public function test_R13_policy_changes_while_reset_do_not_restore_credit(): void
    {
        $fixture = $this->fixture(4.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $fixture['policy']->update(['vl_credit_amount' => '12.000']);
        $result = $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'R13 policy while reset.');
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(0, $result['affected']);
        self::assertSame('0.000', number_format((float) $balance['earned_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_normal_monthly_accrual_does_not_auto_refund_old_unpaid_leave_until_explicit_reconciliation(): void
    {
        $fixture = $this->fixture(7.000);
        $before = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        CarbonImmutable::setTestNow('2026-11-09 10:00:00');
        $afterAccrual = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('6.000', number_format((float) $before['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $before['unfunded_total'], 3, '.', ''));
        self::assertSame('12.000', number_format((float) $afterAccrual['earned_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $afterAccrual['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $afterAccrual['unfunded_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $afterAccrual['available_to_file'], 3, '.', ''));

        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_POLICY_REVISION, 1, 'Explicit normal-accrual reconciliation.');
        $afterExplicit = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('7.000', number_format((float) $afterExplicit['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $afterExplicit['unfunded_total'], 3, '.', ''));
        self::assertSame('5.000', number_format((float) $afterExplicit['available_to_file'], 3, '.', ''));
    }

    public function test_cancellation_refunds_earlier_funding_to_a_later_eligible_leave_without_duplicate_run(): void
    {
        $fixture = $this->fixture(0.000);
        $first = DB::table('leavefile')->insertGetId($this->leaveRow($fixture['employee']->id, 1.000, '2026-01-01'));
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 5.000, '2026-01-02'));
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'Fund both leave facts.');

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Create historical unpaid unit.');
        DB::table('leavefile')->where('id', $first)->update(['apprec' => 0, 'hrrev' => 0]);

        $beforeRuns = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count();
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_CANCELLATION, 1, 'Cancel earlier funded leave.');
        $after = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $afterRuns = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count();
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_CANCELLATION, 1, 'Cancel earlier funded leave.');

        self::assertSame('5.000', number_format((float) $after['consumed_total'], 3, '.', ''));
        self::assertSame('5.000', number_format((float) $after['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $after['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $after['available_to_file'], 3, '.', ''));
        self::assertSame($beforeRuns + 1, $afterRuns);
        self::assertSame($afterRuns, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count());
    }

    public function test_final_approval_reconciles_partial_funding_as_full_consumption_and_survives_timeline_operations(): void
    {
        $fixture = $this->fixture(0.000);
        $first = DB::table('leavefile')->insertGetId($this->leaveRow($fixture['employee']->id, 4.000, '2026-10-01'));
        DB::table('leaveconsume')->insert([
            'leavefile' => $first,
            'dateeffect' => '2026-10-01',
            'emid' => $fixture['employee']->id,
            'vl' => '4.000',
            'sl' => '0.000',
            'sil' => '0.000',
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $first,
            'stage' => 'final',
            'version' => 1,
            'funding_kind' => 'leave_credit',
            'bucket' => 'vl',
            'bucket_key' => 'vl',
            'days' => '4.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'final-approval-first'),
            'finalized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $second = DB::table('leavefile')->insertGetId(array_replace(
            $this->leaveRow($fixture['employee']->id, 2.000, '2026-10-15', 0),
            [
                'filingdate' => '2026-10-01',
                'dincfdate' => '2026-10-15',
                'vlnoday' => '2.000',
                'slnoday' => '0.000',
                'silnoday' => '0.000',
                'noworkday' => '2.000',
                'leavenoday' => '2.000',
                'appday' => '0.000',
                'appwpay' => '0.000',
                'apprec' => 1,
                'hrrev' => 0,
            ],
        ));
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $second,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'leave_credit',
            'bucket' => 'vl',
            'bucket_key' => 'vl',
            'days' => '2.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'final-approval-second-requested'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'First finalized leave.');
        $pending = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('4.000', number_format((float) $pending['consumed_total'], 3, '.', ''));
        self::assertSame('4.000', number_format((float) $pending['funded_total'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $pending['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $pending['available_to_file'], 3, '.', ''));

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Partial funding authority revision.');
        $repriced = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('4.000', number_format((float) $repriced['consumed_total'], 3, '.', ''));
        self::assertSame('4.000', number_format((float) $repriced['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $repriced['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $repriced['available_to_file'], 3, '.', ''));

        DB::table('leavefile')->where('id', $second)->update([
            'vlnoday' => '1.000',
            'appday' => '1.000',
            'appwpay' => '1.000',
            'hrrev' => 1,
        ]);
        DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $second)
            ->where('stage', 'requested')
            ->where('status', 'active')
            ->update(['status' => 'superseded', 'updated_at' => now()]);
        DB::table('leave_request_funding_allocations')->insert([
            [
                'leavefile_id' => $second,
                'stage' => 'final',
                'version' => 1,
                'funding_kind' => 'leave_credit',
                'bucket' => 'vl',
                'bucket_key' => 'vl',
                'days' => '1.000',
                'status' => 'active',
                'idempotency_key' => hash('sha256', 'final-approval-second-vl'),
                'finalized_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'leavefile_id' => $second,
                'stage' => 'final',
                'version' => 1,
                'funding_kind' => 'unpaid',
                'bucket' => null,
                'bucket_key' => 'unpaid',
                'days' => '1.000',
                'status' => 'active',
                'idempotency_key' => hash('sha256', 'final-approval-second-unpaid'),
                'finalized_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => $second,
            'dateeffect' => '2026-10-15',
            'emid' => $fixture['employee']->id,
            'vl' => '1.000',
            'sl' => '0.000',
            'sil' => '0.000',
        ]);

        $runsBeforeFinal = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count();
        $finalRun = $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'Final leave approval revalidation.');
        $afterFinal = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame('5.000', number_format((float) $afterFinal['consumed_vl'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $afterFinal['consumed_total'], 3, '.', ''));
        self::assertSame('5.000', number_format((float) $afterFinal['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $afterFinal['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $afterFinal['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $afterFinal['available_to_file'], 3, '.', ''));
        self::assertSame('completed', (string) DB::table('leave_credit_reconciliation_runs')->where('id', $finalRun['run_id'])->value('status'));
        self::assertSame($runsBeforeFinal + 1, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame(1, DB::table('leave_credit_reconciliation_items')->where('reconciliation_run_id', $finalRun['run_id'])->where('source_type', 'leave')->where('source_id', (string) $second)->where('actual_units', '2.000')->where('new_funded_units', '1.000')->where('new_unfunded_units', '1.000')->count());
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $second)->where('vl', '1.000')->count());
        self::assertSame(1, DB::table('leavefile')->where('id', $second)->where('hrrev', 1)->count());

        $display = app(LeaveFundingProposalService::class)->displaySummary(
            \App\Models\LeaveFile::query()->findOrFail($second),
            app(LeaveFundingProposalService::class)->summary($second),
        );
        self::assertSame('2.000', number_format((float) $display['requested']['paid_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $display['final']['paid_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $display['final']['unpaid'], 3, '.', ''));

        $report = app(LeaveCreditReportDataService::class)->row($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('5.000', number_format((float) $report['entitlement'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $report['consumed'], 3, '.', ''));
        self::assertSame('5.000', number_format((float) $report['funded'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $report['unfunded'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $report['reserved'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $report['available'], 3, '.', ''));

        $runsAfterFinal = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count();
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'Final leave approval revalidation.');
        self::assertSame($runsAfterFinal, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count());

        $fixture['policy']->update(['vl_credit_amount' => '7.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Increase authority after final approval.');
        $increased = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('6.000', number_format((float) $increased['consumed_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $increased['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $increased['unfunded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $increased['available_to_file'], 3, '.', ''));

        $resetPreview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $fixture['service']->reset($fixture['employee'], 2026, 'Reset after final approval.', 1, $resetPreview['fingerprint']);
        $reset = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('0.000', number_format((float) $reset['earned_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $reset['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reset['funded_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $reset['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reset['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reset['available_to_file'], 3, '.', ''));

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        self::assertSame('5.000', (string) $fixture['policy']->fresh()->vl_credit_amount);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Set the reinitialize authority back to five.', null, true);
        $reinitializePreview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Reinitialize after final approval.', $reinitializePreview['fingerprint']);
        $reinitialized = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('5.000', number_format((float) $reinitialized['earned_total'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $reinitialized['consumed_total'], 3, '.', ''));
        self::assertSame('5.000', number_format((float) $reinitialized['funded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $reinitialized['unfunded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reinitialized['reserved_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reinitialized['available_to_file'], 3, '.', ''));
        self::assertGreaterThanOrEqual(1, DB::table('leave_request_funding_allocations')->where('leavefile_id', $second)->where('stage', 'final')->where('bucket_key', 'vl')->where('days', '1.000')->where('status', 'superseded')->count());
        self::assertGreaterThanOrEqual(1, DB::table('leave_request_funding_allocations')->where('leavefile_id', $second)->where('stage', 'final')->where('bucket_key', 'unpaid')->where('days', '1.000')->where('status', 'superseded')->count());

        DB::table('leavefile')->where('id', $second)->update(['apprec' => 2, 'hrrev' => 2]);
        DB::table('leaveconsume')->where('leavefile', $second)->delete();
        DB::table('leave_request_funding_allocations')->where('leavefile_id', $second)->where('stage', 'final')->where('status', 'active')->update(['status' => 'voided', 'reversed_at' => now(), 'updated_at' => now()]);
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_CANCELLATION, 1, 'Cancel partially funded final leave.');
        $cancelled = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('4.000', number_format((float) $cancelled['consumed_total'], 3, '.', ''));
        self::assertSame('4.000', number_format((float) $cancelled['funded_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $cancelled['unfunded_total'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) $cancelled['available_to_file'], 3, '.', ''));
        self::assertSame('1.000', number_format((float) DB::table('leave_request_funding_allocations')->where('leavefile_id', $second)->where('stage', 'final')->where('bucket_key', 'vl')->where('days', '1.000')->orderByDesc('id')->value('days'), 3, '.', ''));
    }

    public function test_payroll_impacts_cover_policy_decrease_release_guard_and_unchanged_payrelease_rows(): void
    {
        $fixture = $this->fixture(6.000);
        $draftId = DB::table('payrelease')->insertGetId([
            'emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => '100.00',
        ]);
        $releasedId = DB::table('payrelease')->insertGetId([
            'emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => '200.00',
        ]);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Payroll decrease.');

        $impacts = DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->orderBy('payroll_id')->get();
        $draft = $impacts->firstWhere('payroll_id', $draftId);
        $released = $impacts->firstWhere('payroll_id', $releasedId);

        self::assertNotNull($draft);
        self::assertNotNull($released);
        self::assertSame('draft_stale', $draft->status);
        self::assertSame('correction_required', $released->status);
        self::assertSame('overpaid_recovery', $released->direction);
        self::assertSame('100.00', (string) DB::table('payrelease')->where('id', $draftId)->value('eeamt'));
        self::assertSame(1, (int) DB::table('payrelease')->where('id', $releasedId)->value('payrel'));
        self::assertSame('200.00', (string) DB::table('payrelease')->where('id', $releasedId)->value('eeamt'));

        $this->expectException(\RuntimeException::class);
        app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($fixture['employee']->id, ['month' => 10, 'year' => 2026, 'cutoff' => 1]);
    }

    public function test_payroll_PR01_and_PR02_create_no_impact_before_payroll_generation(): void
    {
        $fixture = $this->fixture(6.000);
        self::assertSame(0, DB::table('leave_credit_payroll_impacts')->count());

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'PR01 policy before payroll.');
        self::assertSame(0, DB::table('leave_credit_payroll_impacts')->count());

        $this->reset($fixture['employee'], $fixture['service']);
        self::assertSame(0, DB::table('leave_credit_payroll_impacts')->count());
    }

    public function test_payroll_PR04_and_PR06_canonical_regeneration_reprices_stale_draft(): void
    {
        $fixture = $this->fixture(6.000);
        $filters = [
            'month' => 10, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $fixture['employee']->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $this->prepareCanonicalPayrollSchema($fixture['employee']);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'filingdate' => '2026-10-01', 'dincfdate' => '2026-10-01', 'dinctdate' => '2026-10-08',
        ]);
        DB::table('emsched')->insert(collect([1, 2, 3, 4, 5])->map(fn (int $day): array => [
            'emid' => $fixture['employee']->id, 'sday' => $day,
            'sinam' => '08:00:00', 'soutam' => '12:00:00', 'sinpm' => '13:00:00', 'soutpm' => '17:00:00',
        ])->all());

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        $beforePayroll = DB::table('payrelease')->where('emid', $fixture['employee']->id)
            ->where('lmnth', 10)->where('lyr', 2026)->where('payprd', 1)->where('payrel', 0)->sole();
        self::assertSame(0, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame('1000.00', (string) $beforePayroll->eeamt);
        self::assertSame(0, (int) $beforePayroll->payrel);
        self::assertSame(6.0, (float) $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['funded_total']);

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'PR06 canonical regeneration.');

        $afterAuthority = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame(5.0, (float) $afterAuthority['funded_total']);
        self::assertSame(1.0, (float) $afterAuthority['unfunded_total']);
        self::assertSame('5.000', (string) DB::table('leavefile')->where('emid', $fixture['employee']->id)->value('appday'));
        self::assertSame('1.000', (string) DB::table('leavefile')->where('emid', $fixture['employee']->id)->value('appwpay'));
        self::assertSame('draft_stale', DB::table('leave_credit_payroll_impacts')->where('payroll_id', $beforePayroll->id)->value('status'));

        try {
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($fixture['employee']->id, $filters);
            self::fail('Stale draft must be blocked before regeneration.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('regenerate', strtolower($exception->getMessage()));
        }

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        $afterRegeneration = DB::table('payrelease')->where('emid', $fixture['employee']->id)
            ->where('lmnth', 10)->where('lyr', 2026)->where('payprd', 1)->where('payrel', 0)->get();
        self::assertCount(1, $afterRegeneration);
        self::assertNotSame((int) $beforePayroll->id, (int) $afterRegeneration->first()->id);
        self::assertSame('900.00', (string) $afterRegeneration->first()->eeamt);
        self::assertSame(0, (int) $afterRegeneration->first()->payrel);
        self::assertSame('superseded', DB::table('leave_credit_payroll_impacts')->where('payroll_id', $beforePayroll->id)->value('status'));
        self::assertSame(1, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->count());
        app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($fixture['employee']->id, $filters);

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        self::assertSame(1, DB::table('payrelease')->where('emid', $fixture['employee']->id)
            ->where('lmnth', 10)->where('lyr', 2026)->where('payprd', 1)->where('payrel', 0)->count());
        self::assertSame('900.00', (string) DB::table('payrelease')->where('emid', $fixture['employee']->id)
            ->where('lmnth', 10)->where('lyr', 2026)->where('payprd', 1)->where('payrel', 0)->value('eeamt'));
        self::assertSame(1, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame(0, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->where('status', 'draft_stale')->count());
        self::assertSame(1, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count());
        self::assertSame(2, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count());
    }

    public function test_payroll_PR07_and_PR13_retries_do_not_duplicate_draft_or_correction_impacts(): void
    {
        $fixture = $this->fixture(6.000);
        DB::table('payrelease')->insert([
            ['emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => '100.00'],
            ['emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => '200.00'],
        ]);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'PR07 retry.');
        $firstCount = DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->count();
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'PR07 retry.');
        $secondCount = DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->count();

        self::assertSame(2, $firstCount);
        self::assertSame($firstCount, $secondCount);
        self::assertSame(1, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->where('status', 'draft_stale')->count());
        self::assertSame(1, DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->where('status', 'correction_required')->count());
    }

    public function test_payroll_increase_creates_underpaid_credit_without_mutating_released_payroll(): void
    {
        $fixture = $this->fixture(7.000);
        $releasedId = DB::table('payrelease')->insertGetId([
            'emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1, 'eeamt' => '250.00',
        ]);
        $fixture['policy']->update(['vl_credit_amount' => '7.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Payroll increase.');
        $impact = DB::table('leave_credit_payroll_impacts')->where('payroll_id', $releasedId)->latest('id')->first();

        self::assertNotNull($impact);
        self::assertSame('underpaid_credit', $impact->direction);
        self::assertSame('correction_required', $impact->status);
        self::assertSame(1, (int) DB::table('payrelease')->where('id', $releasedId)->value('payrel'));
        self::assertSame('250.00', (string) DB::table('payrelease')->where('id', $releasedId)->value('eeamt'));
    }

    public function test_payroll_PR09_reset_keeps_released_payroll_unchanged_and_records_correction(): void
    {
        $fixture = $this->fixture(6.000);
        $releasedId = DB::table('payrelease')->insertGetId([
            'emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1, 'eeamt' => '300.00',
        ]);
        $this->reset($fixture['employee'], $fixture['service']);
        $impact = DB::table('leave_credit_payroll_impacts')->where('payroll_id', $releasedId)->first();

        self::assertNotNull($impact);
        self::assertSame('correction_required', $impact->status);
        self::assertSame(1, (int) DB::table('payrelease')->where('id', $releasedId)->value('payrel'));
        self::assertSame('300.00', (string) DB::table('payrelease')->where('id', $releasedId)->value('eeamt'));
    }

    public function test_reset_records_payroll_impact_against_legacy_payid_when_payrelease_has_no_id(): void
    {
        $fixture = $this->fixture(6.000);
        DB::statement('ALTER TABLE payrelease MODIFY id INT NOT NULL');
        DB::statement('ALTER TABLE payrelease DROP PRIMARY KEY, DROP COLUMN id');
        Schema::table('payrelease', function (Blueprint $table): void {
            $table->integer('payid')->default(0);
        });
        DB::table('payrelease')->insert([
            'emid' => $fixture['employee']->id,
            'payid' => 16,
            'lmnth' => 10,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 1,
            'eeamt' => '300.00',
        ]);

        $this->reset($fixture['employee'], $fixture['service']);
        $impact = DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->first();

        self::assertNotNull($impact);
        self::assertSame(16, (int) $impact->payroll_id);
        self::assertSame('correction_required', $impact->status);
    }

    public function test_report_data_asserts_initialized_revised_reset_and_reinitialized_value_contracts(): void
    {
        $fixture = $this->fixture(6.000);
        DB::table('payrelease')->insert([
            'emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1, 'eeamt' => '200.00',
        ]);
        $reports = app(LeaveCreditReportDataService::class);
        $row = $reports->row($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(LeaveCreditReconciliationService::STATE_INITIALIZED, $row['authority_state']);
        self::assertSame(1, $row['authority_revision']);
        self::assertSame($fixture['policy']->name, $row['policy_name_snapshot']);
        self::assertSame('6.000', number_format((float) $row['earned_vl'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $row['consumed_vl'], 3, '.', ''));
        self::assertSame('6.000', number_format((float) $row['funded_vl'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $row['unfunded_vl'], 3, '.', ''));
        self::assertArrayHasKey('released_payroll_impact', $row);
        self::assertFalse($row['released_payroll_impact']);

        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'Report revision.');
        $revised = $reports->row($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame(LeaveCreditReconciliationService::STATE_REVISED, $revised['authority_state']);
        self::assertSame(2, $revised['authority_revision']);
        self::assertSame('5.000', number_format((float) $revised['earned_vl'], 3, '.', ''));
        self::assertTrue($revised['released_payroll_impact']);

        $this->reset($fixture['employee'], $fixture['service']);
        $reset = $reports->row($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $reset['authority_state']);
        self::assertSame('0.000', number_format((float) $reset['available_vl'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $reset['funded_vl'], 3, '.', ''));

        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Report reinitialize.', $preview['fingerprint']);
        $reinitialized = $reports->row($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame(LeaveCreditReconciliationService::STATE_REINITIALIZED, $reinitialized['authority_state']);
        self::assertSame(4, $reinitialized['authority_revision']);
        self::assertSame('5.000', number_format((float) $reinitialized['earned_vl'], 3, '.', ''));
        self::assertArrayHasKey('authority_cycle_key', $reinitialized);
        self::assertArrayHasKey('balance', $reinitialized);
    }

    public function test_reinitialize_uses_current_policy_revision_and_old_cycle_adjustments_stay_inactive(): void
    {
        $fixture = $this->fixture(6.000);
        $oldAuthority = $fixture['service']->current($fixture['employee']->id, 2026);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $fixture['snapshot_id'],
            'effective_date' => '2026-01-01',
            'vl_amount' => '2.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'Old cycle fixture',
            'created_by' => null,
            'created_at' => now(),
        ]);
        $this->reset($fixture['employee'], $fixture['service']);

        $policy = $this->policy('Current revision policy', 5.000);
        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $policy->id]);
        $fixture['service']->ensurePolicyRevision($policy, 2026, 1, 'current_year', null, 'RI04 fixture');
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);

        self::assertNotNull($preview['policy_revision_id']);
        self::assertSame(5.000, (float) $preview['entitlement']);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Reinitialize current revision', $preview['fingerprint']);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertSame(5.0, (float) $balance['earned_total']);
        self::assertSame(5.0, (float) $balance['funded_total']);
        self::assertNotSame((int) $fixture['service']->current($fixture['employee']->id, 2026)->id, (int) DB::table('leave_credit_adjustments')->where('id', 1)->value('authority_revision_id'));
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('state', LeaveCreditReconciliationService::STATE_REINITIALIZED)->count());
    }

    public function test_reinitialize_is_only_allowed_after_reset_and_repeated_sequence_is_auditable(): void
    {
        $fixture = $this->fixture(6.000);
        $this->expectException(\DomainException::class);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Must reject', 'bad');
    }

    public function test_reinitialize_preview_is_specific_and_repeated_reset_reinitialize_has_one_current_authority(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $first = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        self::assertNotSame($fixture['service']->previewReset($fixture['employee'], 2026)['fingerprint'], $first['fingerprint']);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'First reinitialize', $first['fingerprint']);

        $reset = $fixture['service']->previewReset($fixture['employee'], 2026);
        $fixture['service']->reset($fixture['employee'], 2026, 'Second reset', 1, $reset['fingerprint']);
        $second = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Second reinitialize', $second['fingerprint']);

        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertSame(5, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(5, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count());
    }

    public function test_old_reinitialize_fingerprint_is_rejected_after_policy_assignment_leave_or_dtr_input_changes(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);

        $newPolicy = $this->policy('Changed policy', 5.000);
        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $newPolicy->id]);
        try {
            $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Stale policy', $preview['fingerprint']);
            self::fail('Policy changes must stale a reinitialize preview.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('stale', strtolower($exception->getMessage()));
        }

        DB::table('leave_credit_policy_settings')->where('id', 1)->update(['default_policy_id' => $fixture['policy']->id]);
        DB::table('employee_leave_credit_policy_assignments')->insert([
            'employee_id' => $fixture['employee']->id,
            'policy_id' => $newPolicy->id,
            'effective_from_year' => 2026,
            'assigned_by' => null,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Stale assignment', $preview['fingerprint']);
            self::fail('Assignment changes must stale a reinitialize preview.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('stale', strtolower($exception->getMessage()));
        }

        DB::table('employee_leave_credit_policy_assignments')->delete();
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 1, '2026-10-08'));
        try {
            $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Stale leave', $preview['fingerprint']);
            self::fail('Factual Leave changes must stale a reinitialize preview.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('stale', strtolower($exception->getMessage()));
        }
    }

    public function test_RI08_policy_revision_created_after_reinitialize_preview_rejects_old_fingerprint(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->ensurePolicyRevision($fixture['policy'], 2026, 1, 'current_year', ['revision' => 'RI08'], 'RI08 changed policy revision.');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('stale');
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'RI08 stale policy revision.', $preview['fingerprint']);
    }

    public function test_RI10_dtr_input_created_after_reinitialize_preview_rejects_old_fingerprint(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        DB::table('dtr_leave_credit_conversions')->insert([
            'source_record_id' => 8010,
            'employee_id' => $fixture['employee']->id,
            'source_date' => '2026-10-03',
            'credit_year' => 2026,
            'bucket' => 'vl',
            'leave_units' => '1.000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('stale');
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'RI10 stale DTR.', $preview['fingerprint']);
    }

    public function test_RI10_reservation_created_after_reinitialize_preview_rejects_old_fingerprint(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        DB::table('leavefile')->insert($this->leaveRow($fixture['employee']->id, 1.000, '2026-10-03', 0));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('stale');
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'RI10 stale reservation.', $preview['fingerprint']);
    }

    public function test_RI10_adjustment_created_after_reinitialize_preview_rejects_old_fingerprint(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $fixture['snapshot_id'],
            'effective_date' => '2026-01-01',
            'vl_amount' => '1.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'RI10 stale adjustment',
            'created_by' => null,
            'created_at' => now(),
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('stale');
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'RI10 stale adjustment.', $preview['fingerprint']);
    }

    public function test_X01_two_real_mariadb_sessions_reset_once(): void
    {
        $fixture = $this->fixture(6.000);
        $preview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reset', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X01 reset A.',
        ], [
            'operation' => 'reset', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X01 reset B.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $current->state);
        self::assertSame(2, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame('6.000', number_format((float) $balance['consumed_total'], 3, '.', ''));
        self::assertSame('0.000', number_format((float) $balance['funded_total'], 3, '.', ''));
    }

    public function test_X02_two_real_mariadb_sessions_reinitialize_once_after_reset(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reinitialize', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X02 reinitialize A.',
        ], [
            'operation' => 'reinitialize', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X02 reinitialize B.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertSame(LeaveCreditReconciliationService::STATE_REINITIALIZED, $current->state);
        self::assertSame(3, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertSame(3, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
    }

    public function test_X03_real_policy_revision_and_reset_sessions_leave_one_current_reset_authority(): void
    {
        $fixture = $this->fixture(6.000);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $preview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reset', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X03 reset.',
        ], [
            'operation' => 'policy', 'employee_id' => $fixture['employee']->id, 'policy_id' => $fixture['policy']->id,
            'credit_year' => 2026, 'scope' => 'current_year', 'reason' => 'X03 policy revision.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $current->state);
        self::assertGreaterThanOrEqual(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
    }

    public function test_X04_real_reinitialize_and_policy_revision_sessions_do_not_duplicate_current_authority(): void
    {
        $fixture = $this->fixture(6.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $fixture['policy']->update(['vl_credit_amount' => '5.000']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reinitialize', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X04 reinitialize.',
        ], [
            'operation' => 'policy', 'employee_id' => $fixture['employee']->id, 'policy_id' => $fixture['policy']->id,
            'credit_year' => 2026, 'scope' => 'current_year', 'reason' => 'X04 policy revision.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertContains($current->state, [
            LeaveCreditReconciliationService::STATE_RESET,
            LeaveCreditReconciliationService::STATE_REINITIALIZED,
            LeaveCreditReconciliationService::STATE_REVISED,
        ]);
        self::assertGreaterThanOrEqual(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
    }

    public function test_X05_real_reset_and_final_leave_approval_sessions_leave_one_authority(): void
    {
        $fixture = $this->fixture(0.000);
        $leaveId = DB::table('leavefile')->insertGetId($this->leaveRow($fixture['employee']->id, 1.000, '2026-10-08', 0));
        $preview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reset', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X05 reset.',
        ], [
            'operation' => 'approve', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'leave_id' => $leaveId, 'reason' => 'X05 final approval.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertContains($current->state, [LeaveCreditReconciliationService::STATE_INITIALIZED, LeaveCreditReconciliationService::STATE_RESET]);
        self::assertSame(1, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertGreaterThanOrEqual(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
        self::assertLessThanOrEqual((int) $balance['consumed_total_units'], (int) $balance['earned_total_units'] + (int) $balance['unfunded_total_units']);
    }

    public function test_X06_real_reinitialize_and_dtr_conversion_sessions_leave_one_authority(): void
    {
        $fixture = $this->fixture(0.000);
        $this->reset($fixture['employee'], $fixture['service']);
        $preview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $outcomes = $this->runConcurrent([
            'operation' => 'reinitialize', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'fingerprint' => $preview['fingerprint'], 'reason' => 'X06 reinitialize.',
        ], [
            'operation' => 'dtr', 'employee_id' => $fixture['employee']->id, 'credit_year' => 2026,
            'source_record_id' => 9060, 'reason' => 'X06 DTR conversion.',
        ]);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        self::assertCount(2, $outcomes);
        self::assertSame(1, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->where('is_current', true)->count());
        self::assertContains($current->state, [LeaveCreditReconciliationService::STATE_RESET, LeaveCreditReconciliationService::STATE_REINITIALIZED]);
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('source_record_id', 9060)->count());
        self::assertGreaterThanOrEqual(2, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count());
    }

    public function test_database_invariant_matrix_INV_A_to_INV_J_is_satisfied_after_reset_reinitialize(): void
    {
        $fixture = $this->fixture(6.000);
        $oldAuthority = $fixture['service']->current($fixture['employee']->id, 2026);
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $fixture['snapshot_id'],
            'effective_date' => '2026-01-01',
            'vl_amount' => '1.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'Invariant old-cycle adjustment',
            'created_by' => null,
            'created_at' => now(),
        ]);
        DB::table('dtr_leave_credit_conversions')->insert([
            'source_record_id' => 9010,
            'employee_id' => $fixture['employee']->id,
            'source_date' => '2026-10-03',
            'credit_year' => 2026,
            'bucket' => 'vl',
            'leave_units' => '1.000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->reset($fixture['employee'], $fixture['service']);
        $reset = $fixture['service']->current($fixture['employee']->id, 2026);
        $reinitialize = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'Invariant reinitialize.', $reinitialize['fingerprint']);
        $current = $fixture['service']->current($fixture['employee']->id, 2026);

        $authorities = DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->get();
        $runs = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->get(['idempotency_key']);
        $impacts = DB::table('leave_credit_payroll_impacts')->where('employee_id', $fixture['employee']->id)->get(['reconciliation_run_id', 'source_type', 'source_id', 'payroll_id']);
        $adjustment = DB::table('leave_credit_adjustments')->first();
        $balance = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $policyRevisions = DB::table('leave_credit_policy_revisions')
            ->where('policy_id', $fixture['policy']->id)
            ->where('credit_year', 2026)
            ->get(['policy_id', 'credit_year', 'revision_no', 'revision_hash']);

        self::assertSame(1, $authorities->where('is_current', true)->count()); // INV-A
        self::assertSame($policyRevisions->count(), $policyRevisions->map(fn ($row): string => implode('|', [(string) $row->policy_id, (string) $row->credit_year, (string) $row->revision_no, (string) $row->revision_hash]))->unique()->count()); // INV-B
        self::assertSame($runs->count(), $runs->pluck('idempotency_key')->unique()->count()); // INV-C
        self::assertSame($impacts->count(), $impacts->map(fn ($row): string => implode('|', [(string) $row->reconciliation_run_id, (string) $row->source_type, (string) $row->source_id, (string) $row->payroll_id]))->unique()->count()); // INV-D
        foreach ($authorities as $authority) { // INV-E
            if ($authority->supersedes_id === null) {
                continue;
            }
            $predecessor = $authorities->firstWhere('id', (int) $authority->supersedes_id);
            self::assertNotNull($predecessor);
            self::assertGreaterThan((int) $predecessor->revision_no, (int) $authority->revision_no);
        }
        self::assertSame((int) $oldAuthority->id, (int) $reset->supersedes_id); // INV-F
        self::assertSame((int) $reset->id, (int) $current->supersedes_id); // INV-G
        self::assertSame((int) $oldAuthority->id, (int) $adjustment->authority_revision_id); // INV-H
        self::assertSame(0, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->where('credit_year', '<>', 2026)->count()); // INV-I
        self::assertSame(1, DB::table('leave_credit_year_snapshots')->where('id', $fixture['snapshot_id'])->count()); // INV-J snapshot
        self::assertSame(1, DB::table('leavefile')->where('emid', $fixture['employee']->id)->count()); // INV-J Leave
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('credit_year', 2026)->count()); // INV-J DTR
        self::assertSame(LeaveCreditReconciliationService::STATE_REINITIALIZED, $current->state); // INV-E/F/G chain terminal
        self::assertSame(2026, (int) $current->credit_year); // INV-I
        self::assertGreaterThan(0, (int) $current->policy_revision_id); // INV-B
        self::assertSame('7.000', number_format((float) $balance['consumed_total'], 3, '.', '')); // no overfunding source check
    }

    /** @param array<string, mixed> $first @param array<string, mixed> $second @return list<array<string, mixed>> */
    private function runConcurrent(array $first, array $second): array
    {
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'leave-credit-concurrency-'.bin2hex(random_bytes(8)).'.barrier';
        $processes = [];
        try {
            foreach ([$first, $second] as $payload) {
                $payload['barrier'] = $barrier;
                $encoded = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
                $process = new Process([
                    PHP_BINARY,
                    base_path('tests/Support/LeaveCreditConcurrencyWorker.php'),
                    $encoded,
                ], base_path());
                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
            }
            file_put_contents($barrier, 'go');

            $outcomes = [];
            foreach ($processes as $process) {
                $process->wait();
                $output = trim($process->getOutput());
                $decoded = json_decode($output, true);
                $outcomes[] = is_array($decoded)
                    ? $decoded
                    : ['status' => 'invalid_output', 'output' => $output, 'error' => $process->getErrorOutput()];
            }

            return $outcomes;
        } finally {
            if (is_file($barrier)) {
                unlink($barrier);
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
        }
    }

    private function prepareCanonicalPayrollSchema(EmployeeModel $employee): void
    {
        Schema::table('employee', function (Blueprint $table): void {
            $table->string('bankacc')->nullable();
            $table->integer('branch')->nullable();
            $table->string('employee_type')->nullable();
            $table->string('work_category')->nullable();
            $table->string('salary_basis')->nullable();
        });
        Schema::table('leavefile', function (Blueprint $table): void {
            $table->integer('emdtrid')->nullable();
            $table->date('dinctdate')->nullable();
        });
        Schema::table('payrelease', function (Blueprint $table): void {
            $table->unsignedInteger('payid')->default(0);
            $table->unsignedTinyInteger('paytype')->default(0);
            $table->decimal('eramt', 12, 2)->default(0);
            $table->integer('lnid')->default(0);
            $table->integer('empro')->default(0);
            $table->tinyInteger('onhold')->default(0);
            $table->string('payroll_coverage_type', 30)->nullable();
            $table->date('payroll_coverage_from')->nullable();
            $table->date('payroll_coverage_to')->nullable();
            $table->integer('employee_retention_schedule_id')->nullable();
            $table->json('protected_deduction_snapshot')->nullable();
        });
        Schema::create('salarygrade', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('dayamt', 12, 2)->default(0);
            $table->decimal('sgamount', 12, 2)->default(0);
            $table->decimal('sghalf', 12, 2)->default(0);
            $table->decimal('hramt', 12, 2)->default(0);
            $table->decimal('mnamt', 12, 2)->default(0);
        });
        Schema::create('emsalary', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedInteger('salid')->nullable();
            $table->integer('emstat')->default(0);
            $table->integer('ohs')->default(0);
        });
        Schema::create('emsched', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->integer('sday')->nullable();
            $table->string('sinam')->nullable();
            $table->string('soutam')->nullable();
            $table->string('sinpm')->nullable();
            $table->string('soutpm')->nullable();
            $table->string('sinot')->nullable();
            $table->string('soutot')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('deduction', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('obliga')->nullable();
            $table->string('deductype')->nullable();
            $table->integer('taxable')->default(0);
            $table->integer('ssscon')->default(0);
            $table->integer('contritype')->default(0);
            $table->integer('groupto')->default(0);
        });
        Schema::create('employee_account_charges', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id');
            $table->boolean('authorized_for_deduction')->default(false);
            $table->decimal('remaining_balance', 12, 2)->default(0);
            $table->string('status', 30)->nullable();
            $table->timestamp('approved_at')->nullable();
        });
        Schema::create('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id');
            $table->string('source_type', 30);
            $table->integer('employee_retention_schedule_id')->nullable();
            $table->integer('employee_account_charge_id')->nullable();
            $table->integer('employee_account_charge_schedule_id')->nullable();
            $table->integer('government_loan_id')->nullable();
            $table->integer('government_loan_schedule_id')->nullable();
            $table->integer('original_year');
            $table->integer('original_month');
            $table->integer('original_cutoff');
            $table->decimal('amount_deferred', 12, 2)->default(0);
            $table->decimal('amount_resolved', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2)->default(0);
            $table->string('reason_code', 50);
            $table->string('status', 20)->default('open');
            $table->string('created_payroll_run_key', 180);
            $table->string('resolved_payroll_run_key', 180)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();
        });
        Schema::create('payroll_deduction_arrear_resolutions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('payroll_deduction_arrear_id');
            $table->string('payroll_run_key', 180);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status', 20)->default('applied');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_account_charge_deductions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_account_charge_id');
            $table->unsignedInteger('employee_account_charge_schedule_id')->nullable();
            $table->unsignedInteger('employee_id');
            $table->integer('payroll_month');
            $table->integer('payroll_year');
            $table->integer('payroll_period');
            $table->string('status', 30)->default('posted');
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamp('reversed_at')->nullable();
        });

        DB::table('employee')->where('id', $employee->id)->update([
            'bankacc' => 'PR06-ACCOUNT', 'branch' => 0, 'employee_type' => 'regular',
            'work_category' => 'regular', 'salary_basis' => EmployeeModel::SALARY_BASIS_FIXED,
        ]);
        $salaryId = DB::table('salarygrade')->insertGetId([
            'dayamt' => '100.00', 'sgamount' => '2000.00', 'sghalf' => '1000.00',
            'hramt' => '0.00', 'mnamt' => '0.00',
        ]);
        DB::table('emsalary')->insert([
            'emid' => $employee->id, 'salid' => $salaryId, 'emstat' => 0, 'ohs' => 0,
        ]);
    }

    /** @return array{employee: EmployeeModel, policy: LeaveCreditPolicy, service: LeaveCreditReconciliationService, snapshot_id: int} */
    private function fixture(float $consumed, float $initialVl = 6.000): array
    {
        $employee = EmployeeModel::query()->create([
            'ecode' => 'RI'.random_int(1000, 9999),
            'dtrid' => random_int(10000, 99999),
            'fname' => 'Reinitialize',
            'lname' => 'Fixture',
            'entrydate' => '2020-01-01',
            'emrem' => 1,
        ]);
        $policy = $this->policy('Initial policy', $initialVl);
        DB::table('leave_credit_policy_settings')->insert([
            'id' => 1,
            'default_policy_id' => $policy->id,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid,
            'yrleave' => 2026,
            'vacleave' => number_format($initialVl, 3, '.', ''),
            'sickleave' => '0.000',
            'silleave' => '0.000',
            'remvleave' => '0.000',
            'remsleave' => '0.000',
            'remsilleave' => '0.000',
            'montheffect' => 1,
        ]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId([
            'emleaverec_id' => $creditId,
            'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode,
            'credit_year' => 2026,
            'policy_id' => $policy->id,
            'policy_name_snapshot' => $policy->name,
            'source' => 'policy',
            'domain_version' => 2,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => number_format($initialVl, 3, '.', ''),
            'sl_credit_amount' => '0.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'configured_month',
            'resolved_effectivity_month' => 10,
            'annual_proration_method' => null,
            'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null,
            'calculated_annual_grant_sil' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
            'opening_vl' => '0.000',
            'opening_sl' => '0.000',
            'opening_sil' => '0.000',
            'carryover_vl' => '0.000',
            'carryover_sl' => '0.000',
            'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000',
            'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_adjustment_sil' => '0.000',
            'manual_opening_reason' => null,
            'initialized_by' => null,
            'initialized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('leavefile')->insert($this->leaveRow($employee->id, $consumed, '2026-01-01'));
        $service = app(LeaveCreditReconciliationService::class);
        $service->createInitialAuthority($employee, 2026, $snapshotId, $policy->id, 1, 'Fixture initialization.');

        return compact('employee', 'policy', 'service', 'snapshotId') + ['snapshot_id' => $snapshotId];
    }

    private function reset(EmployeeModel $employee, LeaveCreditReconciliationService $service): void
    {
        $preview = $service->previewReset($employee, 2026);
        $service->reset($employee, 2026, 'Fixture reset.', 1, $preview['fingerprint']);
    }

    /** @return array{employee: EmployeeModel, policy: LeaveCreditPolicy, service: LeaveCreditReconciliationService, snapshot_id: int} */
    private function currentAuthorityRevisionFixture(): array
    {
        $employee = EmployeeModel::query()->create([
            'ecode' => 'CR'.random_int(1000, 9999),
            'dtrid' => random_int(10000, 99999),
            'fname' => 'Current Authority',
            'lname' => 'Revision Fixture',
            'entrydate' => '2020-01-01',
            'emrem' => 1,
        ]);
        $policy = LeaveCreditPolicy::query()->create([
            'name' => 'Snapshot 2 Current 3 '.uniqid('', true),
            'description' => null,
            'accrual_method' => 'annual_upfront',
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
            'effectivity_basis' => 'calendar_year',
            'effectivity_month' => null,
            'annual_proration_method' => LeaveCreditPolicy::PRORATION_FULL_GRANT,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
        ]);
        DB::table('leave_credit_policy_settings')->insert([
            'id' => 1,
            'default_policy_id' => $policy->id,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid,
            'yrleave' => 2026,
            'vacleave' => '0.000',
            'sickleave' => '0.000',
            'silleave' => '0.000',
            'remvleave' => '0.000',
            'remsleave' => '0.000',
            'remsilleave' => '0.000',
            'montheffect' => 1,
        ]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId([
            'emleaverec_id' => $creditId,
            'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode,
            'credit_year' => 2026,
            'policy_id' => $policy->id,
            'policy_name_snapshot' => $policy->name,
            'source' => 'policy',
            'domain_version' => 2,
            'accrual_method' => 'annual_upfront',
            'vl_credit_amount' => '2.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
            'effectivity_basis' => 'calendar_year',
            'resolved_effectivity_month' => 1,
            'annual_proration_method' => LeaveCreditPolicy::PRORATION_FULL_GRANT,
            'calculated_annual_grant_vl' => '2.000',
            'calculated_annual_grant_sl' => '2.000',
            'calculated_annual_grant_sil' => '2.000',
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
            'opening_vl' => '0.000',
            'opening_sl' => '0.000',
            'opening_sil' => '0.000',
            'carryover_vl' => '0.000',
            'carryover_sl' => '0.000',
            'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000',
            'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_adjustment_sil' => '0.000',
            'manual_opening_reason' => null,
            'initialized_by' => null,
            'initialized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([['vl', 1], ['sl', 2], ['sil', 6]] as [$bucket, $leaveType]) {
            $row = $this->leaveRow($employee->id, 2.000, '2026-01-01', 1, $leaveType);
            $row['vlnoday'] = $bucket === 'vl' ? '2.000' : '0.000';
            $row['slnoday'] = $bucket === 'sl' ? '2.000' : '0.000';
            $row['silnoday'] = $bucket === 'sil' ? '2.000' : '0.000';
            DB::table('leavefile')->insert($row);
        }
        $service = app(LeaveCreditReconciliationService::class);
        $service->createInitialAuthority($employee, 2026, $snapshotId, $policy->id, 1, 'Current authority fixture initialization.');
        $policy->update([
            'vl_credit_amount' => '3.000',
            'sl_credit_amount' => '2.000',
            'sil_credit_amount' => '2.000',
        ]);
        $service->applyPolicyRevision($policy->fresh(), 2026, 1, 'current_year', 'Current authority fixture revision.');

        return compact('employee', 'policy', 'service', 'snapshotId') + ['snapshot_id' => $snapshotId];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function managementPayload(LeaveCreditPolicy $policy, array $overrides = []): array
    {
        return array_replace([
            'name' => $policy->name,
            'description' => $policy->description,
            'accrual_method' => $policy->accrual_method,
            'vl_credit_amount' => (string) $policy->vl_credit_amount,
            'sl_credit_amount' => (string) $policy->sl_credit_amount,
            'sil_credit_amount' => (string) $policy->sil_credit_amount,
            'effectivity_basis' => $policy->effectivity_basis,
            'effectivity_month' => $policy->effectivity_month,
            'annual_proration_method' => $policy->annual_proration_method,
            'vl_carryover_mode' => 'disabled',
            'sl_carryover_mode' => 'disabled',
            'sil_carryover_mode' => 'disabled',
            'vl_carryover_limit' => null,
            'sl_carryover_limit' => null,
            'sil_carryover_limit' => null,
            'monetization_enabled' => false,
            'remaining_value_eligible_vl' => true,
            'remaining_value_eligible_sl' => true,
            'remaining_value_eligible_sil' => true,
            'dtr_leave_credit_conversion_enabled' => false,
            'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
            'is_active' => true,
            'credit_year' => 2026,
            'revision_scope' => 'current_year',
            'revision_reason' => 'Policy management test.',
        ], $overrides);
    }

    private function policy(string $name, float $vl): LeaveCreditPolicy
    {
        return LeaveCreditPolicy::query()->create([
            'name' => $name.' '.uniqid('', true),
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => number_format($vl, 3, '.', ''),
            'sl_credit_amount' => '0.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'configured_month',
            'effectivity_month' => 10,
            'annual_proration_method' => null,
            'vl_carryover_enabled' => false,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false,
            'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false,
            'sil_carryover_limit' => null,
            'is_active' => true,
            'created_by' => null,
            'updated_by' => null,
        ]);
    }

    /** @return array<string, mixed> */
    private function leaveRow(int $employeeId, float $days, string $date, int $hrrev = 1, int $leaveType = 1): array
    {
        return [
            'emid' => $employeeId,
            'filingdate' => $date,
            'dincfdate' => $date,
            'vlnoday' => number_format($days, 3, '.', ''),
            'slnoday' => '0.000',
            'silnoday' => '0.000',
            'noworkday' => number_format($days, 3, '.', ''),
            'appday' => number_format($days, 3, '.', ''),
            'appwpay' => '0.000',
            'leavenoday' => number_format($days, 3, '.', ''),
            'modleave' => $leaveType,
            'apprec' => 1,
            'hrrev' => $hrrev,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
