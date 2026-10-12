<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\UserManagement\UserModel;
use App\Services\DTR\DtrLeaveCreditConversionService;
use App\Services\DTR\DtrMinuteAllocationService;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Payroll\PayrollReleaseGuard;
use App\Services\Report\LeaveCreditReportDataService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

#[Group('leave-credit-acceptance')]
final class LeaveCreditEndToEndAcceptanceTest extends AuthorizationContextTestCase
{
    protected function setUp(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit acceptance requires disposable MariaDB.');
        }

        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-12 10:00:00');

        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
            $table->tinyInteger('emrem')->default(1);
            $table->date('entrydate')->nullable();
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
            $table->integer('emdtrid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->decimal('vlnoday', 11, 3)->default(0);
            $table->decimal('slnoday', 11, 3)->default(0);
            $table->decimal('silnoday', 11, 3)->default(0);
            $table->decimal('remvlnoday', 11, 3)->default(0);
            $table->decimal('remslnoday', 11, 3)->default(0);
            $table->decimal('remsilnoday', 11, 3)->default(0);
            $table->decimal('noworkday', 11, 3)->default(0);
            $table->decimal('appday', 11, 3)->default(0);
            $table->decimal('appwpay', 11, 3)->default(0);
            $table->decimal('leavenoday', 11, 3)->default(0);
            $table->integer('modleave')->nullable();
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
            $table->string('leave_credit_bucket', 3)->nullable();
            $table->string('duration_type', 32)->nullable();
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
        (require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php'))->up();
        (require database_path('migrations/2026_09_17_000005_create_dtr_minute_allocations_table.php'))->up();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_1_pooled_ui_report_and_internal_bucket_contract(): void
    {
        $filing = file_get_contents(resource_path('views/pages/employee_page/filling/leave/index.blade.php'));
        $approval = file_get_contents(resource_path('views/pages/employee_page/approval/leave/index.blade.php'));
        $dtr = file_get_contents(resource_path('views/pages/transaction/daily_time_record/late_record.blade.php'));
        $dtrRecord = file_get_contents(resource_path('views/pages/transaction/daily_time_record/dtr_record.blade.php'));
        $filingJs = file_get_contents(public_path('js/employee_page/filling/leave/leave.js'));
        $approvalJs = file_get_contents(public_path('js/employee_page/approval/leave/leave.js'));
        $dtrJs = file_get_contents(public_path('js/transaction/daily_time_record/late_record.js'));
        $dtrRecordJs = file_get_contents(public_path('js/transaction/daily_time_record/dtr_record.js'));

        foreach ([$filing, $approval, $dtr, $dtrRecord, $filingJs, $approvalJs, $dtrJs, $dtrRecordJs] as $view) {
            foreach (['Available VL', 'Available SL', 'Available SIL'] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $view);
            }
        }
        self::assertStringContainsString('Total Leave Credit', $filing);
        self::assertStringContainsString('Available for this request', $approval);
        self::assertStringContainsString('Total Available Leave Credit', $dtr);
        self::assertStringContainsString('Total Available Leave Credit', $dtrRecord);

        $fixture = $this->fixture(0.000);
        $report = app(LeaveCreditReportDataService::class)->row($fixture['employee'], 2026, CarbonImmutable::today());
        foreach (['authority_state', 'policy_name_snapshot', 'policy_revision_id', 'authority_revision_id', 'entitlement', 'consumed', 'funded', 'unfunded', 'reserved', 'available'] as $key) {
            self::assertArrayHasKey($key, $report, $key);
        }
        $reportService = app(LeaveCreditReportDataService::class);
        $monthAsOf = $reportService->asOfForMonth(2026, 10, CarbonImmutable::today());
        self::assertNotNull($monthAsOf);
        $monthly = $reportService->row($fixture['employee'], 2026, $monthAsOf);
        self::assertSame($this->number($report['available']), $this->number($monthly['available']));
        self::assertSame('2026-10-12', $monthAsOf->toDateString());
        self::assertArrayHasKey('available_vl', $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today()));
        self::assertArrayHasKey('available_sl', $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today()));
        self::assertArrayHasKey('available_sil', $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today()));
    }

    public function test_2_policy_6_to_5_to_7_preserves_historical_leave_and_pool_accounting(): void
    {
        $fixture = $this->fixture(6.000);
        $historical = DB::table('leavefile')->where('emid', $fixture['employee']->id)->first();
        $this->assertBalance($fixture['service'], $fixture['employee'], [6, 6, 6, 0, 0, 0]);

        $this->applyPolicy($fixture, 1.000, 2.000, 2.000, 'TEST 2 policy 6 to 5.');
        $this->assertBalance($fixture['service'], $fixture['employee'], [5, 6, 5, 1, 0, 0]);
        $this->assertPoolInvariants($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today()));

        $this->applyPolicy($fixture, 3.000, 2.000, 2.000, 'TEST 2 policy 5 to 7.');
        $this->assertBalance($fixture['service'], $fixture['employee'], [7, 6, 6, 0, 0, 1]);
        $current = DB::table('leavefile')->where('id', $historical->id)->first();
        self::assertSame((string) $historical->noworkday, (string) $current->noworkday);
        self::assertSame((string) $historical->filingdate, (string) $current->filingdate);
        self::assertSame((string) $historical->dincfdate, (string) $current->dincfdate);
    }

    public function test_3_reset_current_revision_reinitialize_and_history_chain(): void
    {
        $fixture = $this->fixture(6.000);
        $this->applyPolicy($fixture, 3.000, 2.000, 2.000, 'TEST 3 policy 6 to 7.');
        $authorityCountBeforeReset = DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count();

        $resetPreview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $fixture['service']->reset($fixture['employee'], 2026, 'TEST 3 reset.', 1, $resetPreview['fingerprint']);
        $this->assertBalance($fixture['service'], $fixture['employee'], [0, 6, 0, 6, 0, 0]);
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $fixture['service']->current($fixture['employee']->id, 2026)->state);

        $this->applyPolicy($fixture, 1.000, 2.000, 2.000, 'TEST 3 policy while reset.');
        self::assertSame(LeaveCreditReconciliationService::STATE_RESET, $fixture['service']->current($fixture['employee']->id, 2026)->state);
        $this->assertBalance($fixture['service'], $fixture['employee'], [0, 6, 0, 6, 0, 0]);

        $reinitializePreview = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'TEST 3 reinitialize.', $reinitializePreview['fingerprint']);
        $this->assertBalance($fixture['service'], $fixture['employee'], [5, 6, 5, 1, 0, 0]);
        self::assertSame(LeaveCreditReconciliationService::STATE_REINITIALIZED, $fixture['service']->current($fixture['employee']->id, 2026)->state);
        self::assertGreaterThan($authorityCountBeforeReset, DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $fixture['employee']->id)->count());

        $duplicateRejected = false;
        try {
            $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'TEST 3 duplicate reinitialize.', null);
        } catch (\DomainException) {
            $duplicateRejected = true;
        }
        self::assertTrue($duplicateRejected);

        $staleFixture = $this->fixture(0.000);
        $stalePreview = $staleFixture['service']->previewReset($staleFixture['employee'], 2026);
        $this->applyPolicy($staleFixture, 4.000, 2.000, 2.000, 'TEST 3 stale reset revision.');
        $staleRejected = false;
        try {
            $staleFixture['service']->reset($staleFixture['employee'], 2026, 'TEST 3 stale reset.', 1, $stalePreview['fingerprint']);
        } catch (\DomainException $exception) {
            $staleRejected = str_contains(strtolower($exception->getMessage()), 'stale');
        }
        self::assertTrue($staleRejected);
    }

    public function test_4_pending_reservation_repricing_and_final_approval(): void
    {
        $fixture = $this->fixture(4.000);
        $pendingId = $this->insertLeave($fixture['employee']->id, 2.000, '2026-10-16', 0, [2, 0, 0]);
        $funding = app(LeaveFundingProposalService::class);
        $funding->replaceRequested(\App\Models\LeaveFile::query()->findOrFail($pendingId), [
            'vl' => 2, 'sl' => 0, 'sil' => 0, 'unpaid' => 0, 'other' => 0,
            'paid_total' => 2, 'total' => 2, 'bucket' => 'vl',
            'lines' => [['funding_kind' => 'leave_credit', 'bucket' => 'vl', 'bucket_key' => 'vl', 'days' => '2.000']],
        ], 1, $fixture['employee']->id);

        $pending = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('4.000', $this->number($pending['consumed_total']));
        self::assertSame('4.000', $this->number($pending['funded_total']));
        self::assertSame('2.000', $this->number($pending['reserved_total']));
        self::assertSame('0.000', $this->number($pending['available_to_file']));

        $this->applyPolicy($fixture, 1.000, 2.000, 2.000, 'TEST 4 pending repricing.');
        $repriced = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('1.000', $this->number($repriced['reserved_total']));
        self::assertSame('0.000', $this->number($repriced['available_to_file']));

        $beforeFingerprint = $funding->approvalFingerprint(
            \App\Models\LeaveFile::query()->findOrFail($pendingId),
            $repriced,
            $funding->summary($pendingId)['requested_version'],
        );
        $this->finalizeLeave($fixture['employee']->id, $pendingId, 1.000, 1.000, 'sil');
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_APPROVAL, 1, 'TEST 4 final approval.');
        $after = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $this->assertBalance($fixture['service'], $fixture['employee'], [5, 6, 5, 1, 0, 0]);
        self::assertNotSame($beforeFingerprint, $funding->approvalFingerprint(
            \App\Models\LeaveFile::query()->findOrFail($pendingId),
            $after,
            $funding->summary($pendingId)['requested_version'],
        ));

        $display = $funding->displaySummary(\App\Models\LeaveFile::query()->findOrFail($pendingId), $funding->summary($pendingId));
        self::assertSame('2.000', $this->number($display['requested']['paid_total']));
        self::assertSame('1.000', $this->number($display['final']['paid_total']));
        self::assertSame('1.000', $this->number($display['final']['unpaid']));
        self::assertSame(1, DB::table('leave_credit_reconciliation_items')->where('source_type', 'leave')->where('source_id', (string) $pendingId)->where('actual_units', '2.000')->where('new_funded_units', '1.000')->count());
        $leave = DB::table('leavefile')->where('id', $pendingId)->first();
        self::assertSame('2026-10-16', (string) $leave->dincfdate);
        self::assertSame('2026-10-17', (string) $leave->dinctdate);
    }

    public function test_5_dtr_pooled_conversion_matrix_preview_nonmutation_retry_and_reset(): void
    {
        $this->prepareDtrSchema();
        $fixture = $this->fixture(0.000, 8.000, 9.000, 9.000);
        $fixture['policy']->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'TEST 5 DTR pooled policy.', [$fixture['employee']->id], true);
        $incident = $this->rawIncident($fixture['employee'], '2026-10-12', 16);
        $allocations = app(DtrMinuteAllocationService::class);
        $before = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        $runsBefore = DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count();
        $preview = $allocations->previewLeave($fixture['employee'], '2026-10-01', '2026-10-12', 16, null, 2026);
        self::assertSame('26.000', $this->number($preview['total_available_leave_credit']));
        self::assertSame('0.033', $this->number($preview['leave_credit_to_use']));
        self::assertTrue($preview['can_post']);
        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame($runsBefore, DB::table('leave_credit_reconciliation_runs')->where('employee_id', $fixture['employee']->id)->count());
        self::assertSame('26.000', $this->number($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['available_to_file']));

        $posted = $allocations->allocateLeave($fixture['employee'], '2026-10-01', '2026-10-12', 16, null, 2026, 10, '1', 1, 'acceptance-dtr');
        self::assertSame(16, (int) $posted['allocated_minutes']);
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        $retry = $allocations->allocateLeave($fixture['employee'], '2026-10-01', '2026-10-12', 16, null, 2026, 10, '1', 1, 'acceptance-dtr');
        self::assertSame((int) $posted['allocated_minutes'], (int) $retry['allocated_minutes']);
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        self::assertSame(1, DB::table('dtr_minute_allocations')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        self::assertNotNull($incident);
        self::assertSame('25.967', $this->number($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['available_to_file']));

        $sourcePostIds = DB::table('laterecordpost')->where('emid', $fixture['employee']->dtrid)->where('recmon', '10')->where('recyr', '2026')->where('crtype', 2)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $allocations->voidForLeaveSourcePosts($sourcePostIds);
        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        self::assertSame(0, DB::table('dtr_minute_allocations')->where('employee_id', $fixture['employee']->id)->where('status', 'active')->count());
        self::assertSame('26.000', $this->number($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['available_to_file']));

        $balance = $before;
        foreach ([
            'vl_sl' => [['vl' => true, 'sl' => true, 'sil' => false], '17.000'],
            'sl_sil' => [['vl' => false, 'sl' => true, 'sil' => true], '18.000'],
            'vl_sil' => [['vl' => true, 'sl' => false, 'sil' => true], '17.000'],
            'all' => [['vl' => true, 'sl' => true, 'sil' => true], '26.000'],
        ] as $case => [$flags, $expected]) {
            $subset = $balance;
            $subset['dtr_leave_credit_conversion_eligible_vl'] = $flags['vl'];
            $subset['dtr_leave_credit_conversion_eligible_sl'] = $flags['sl'];
            $subset['dtr_leave_credit_conversion_eligible_sil'] = $flags['sil'];
            self::assertSame($expected, $this->number(app(DtrLeaveCreditConversionService::class)->eligibleAvailableTotal($subset)), $case);
        }

        $this->reset($fixture);
        $reset = $fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today());
        self::assertSame('0.000', $this->number(app(DtrLeaveCreditConversionService::class)->eligibleAvailableTotal($reset)));
        $previewReinit = $fixture['service']->previewReinitialize($fixture['employee'], 2026);
        $fixture['service']->reinitialize($fixture['employee'], 2026, 1, 'TEST 5 DTR reinitialize.', $previewReinit['fingerprint']);
        self::assertGreaterThan(0, app(DtrLeaveCreditConversionService::class)->eligibleAvailableTotal($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())));
    }

    public function test_6_dtr_insufficient_credit_rejects_whole_request_without_mutation(): void
    {
        $this->prepareDtrSchema();
        $fixture = $this->fixture(0.000, 0.020, 0.000, 0.000);
        $fixture['policy']->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', 'TEST 6 DTR insufficient policy.', [$fixture['employee']->id], true);
        $this->rawIncident($fixture['employee'], '2026-10-12', 16);
        $allocations = app(DtrMinuteAllocationService::class);
        $preview = $allocations->previewLeave($fixture['employee'], '2026-10-01', '2026-10-12', 16, 'vl', 2026);
        self::assertFalse($preview['can_post']);
        self::assertGreaterThan(0, (int) $preview['uncovered_minutes']);
        try {
            $allocations->allocateLeave($fixture['employee'], '2026-10-01', '2026-10-12', 16, 'vl', 2026, 10, '1', 1, 'acceptance-insufficient');
            self::fail('Insufficient DTR credit must reject the whole request.');
        } catch (RuntimeException) {
            self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('employee_id', $fixture['employee']->id)->count());
            self::assertSame(0, DB::table('dtr_minute_allocations')->where('employee_id', $fixture['employee']->id)->count());
            self::assertSame('0.020', $this->number($fixture['service']->balance($fixture['employee'], 2026, CarbonImmutable::today())['available_to_file']));
        }
    }

    public function test_7_draft_payroll_regeneration_and_released_payroll_immutability(): void
    {
        $fixture = $this->fixture(6.000);
        $this->prepareCanonicalPayrollSchema($fixture['employee']);
        DB::table('leavefile')->where('emid', $fixture['employee']->id)->update([
            'filingdate' => '2026-10-01', 'dincfdate' => '2026-10-01', 'dinctdate' => '2026-10-08',
        ]);
        foreach ([1, 2, 3, 4, 5] as $day) {
            DB::table('emsched')->insert(['emid' => $fixture['employee']->id, 'sday' => $day, 'sinam' => '08:00:00', 'soutam' => '12:00:00', 'sinpm' => '13:00:00', 'soutpm' => '17:00:00']);
        }
        $filters = ['month' => 10, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $fixture['employee']->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];
        $generator = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $generator->generate($filters);
        $draft = DB::table('payrelease')->where('emid', $fixture['employee']->id)->where('payrel', 0)->sole();
        self::assertSame('1000.00', (string) $draft->eeamt);

        $this->applyPolicy($fixture, 1.000, 2.000, 2.000, 'TEST 6 stale payroll.');
        self::assertSame('draft_stale', DB::table('leave_credit_payroll_impacts')->where('payroll_id', $draft->id)->value('status'));
        $blocked = false;
        try {
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($fixture['employee']->id, $filters);
        } catch (RuntimeException) {
            $blocked = true;
        }
        self::assertTrue($blocked);
        $generator->generate($filters);
        self::assertSame(1, DB::table('payrelease')->where('emid', $fixture['employee']->id)->where('payrel', 0)->count());
        self::assertSame('900.00', (string) DB::table('payrelease')->where('emid', $fixture['employee']->id)->where('payrel', 0)->value('eeamt'));
        app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($fixture['employee']->id, $filters);
        $generator->generate($filters);
        self::assertSame(1, DB::table('payrelease')->where('emid', $fixture['employee']->id)->where('payrel', 0)->count());

        $released = DB::table('payrelease')->insertGetId(['emid' => $fixture['employee']->id, 'lmnth' => 10, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => '777.77']);
        $this->applyPolicy($fixture, 3.000, 2.000, 2.000, 'TEST 7 released payroll increase.');
        self::assertSame(1, (int) DB::table('payrelease')->where('id', $released)->value('payrel'));
        self::assertSame('777.77', (string) DB::table('payrelease')->where('id', $released)->value('eeamt'));
        self::assertSame('underpaid_credit', DB::table('leave_credit_payroll_impacts')->where('payroll_id', $released)->latest('id')->value('direction'));
    }

    public function test_8_cancellation_reversal_reports_year_isolation_and_permissions(): void
    {
        $fixture = $this->fixture(6.000);
        $this->prepareSecondYear($fixture['employee'], $fixture['policy']);
        $before2027 = app(LeaveCreditReconciliationService::class)->balance($fixture['employee'], 2027, CarbonImmutable::today());
        $leaveId = (int) DB::table('leavefile')->where('emid', $fixture['employee']->id)->value('id');
        DB::table('leavefile')->where('id', $leaveId)->update(['apprec' => 2, 'hrrev' => 2]);
        DB::table('leaveconsume')->where('leavefile', $leaveId)->delete();
        DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->where('stage', 'final')->where('status', 'active')->update(['status' => 'voided', 'reversed_at' => now(), 'updated_at' => now()]);
        $fixture['service']->reconcileCurrent($fixture['employee'], 2026, LeaveCreditReconciliationService::TRIGGER_CANCELLATION, 1, 'TEST 8 cancellation reversal.');
        $this->assertBalance($fixture['service'], $fixture['employee'], [6, 0, 0, 0, 0, 6]);
        $after2027 = app(LeaveCreditReconciliationService::class)->balance($fixture['employee'], 2027, CarbonImmutable::today());
        self::assertSame($this->number($before2027['earned_total']), $this->number($after2027['earned_total']));
        self::assertSame($this->number($before2027['available_to_file']), $this->number($after2027['available_to_file']));

        foreach (['transaction.employee.leave_credit.list', 'setup.leave-credit-year-initialization.preview'] as $routeName) {
            $route = app('router')->getRoutes()->getByName($routeName);
            self::assertNotNull($route, $routeName);
            self::assertTrue(collect($route->gatherMiddleware())->contains(fn (string $middleware): bool => str_contains($middleware, 'permission:')));
        }
        self::assertTrue(collect(app('router')->getRoutes()->getByName('setup.leave-credit-year-initialization.reset')->gatherMiddleware())->contains(fn (string $middleware): bool => str_contains($middleware, 'permission:initialize leave credits')));
        self::assertTrue(collect(app('router')->getRoutes()->getByName('transaction.daily_time_record.late_record.post_leave')->gatherMiddleware())->contains(fn (string $middleware): bool => str_contains($middleware, 'permission:')));

        $unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'acceptance-unauthorized');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($unauthorized)->getJson(route('transaction.employee.leave_credit.list', ['year' => 2026]))->assertForbidden();
        $this->actingAs($unauthorized)->postJson(route('setup.leave-credit-year-initialization.reset', $fixture['employee']), ['fingerprint' => 'blocked'])->assertForbidden();
        $this->actingAs($unauthorized)->postJson(route('transaction.daily_time_record.late_record.post_leave'), [])->assertForbidden();
    }

    private function fixture(float $consumed, float $vl = 2.000, float $sl = 2.000, float $sil = 2.000): array
    {
        $employee = EmployeeModel::query()->create([
            'ecode' => 'ACC'.random_int(1000, 9999), 'dtrid' => random_int(10000, 99999),
            'fname' => 'Acceptance', 'lname' => 'Fixture', 'entrydate' => '2020-01-01', 'emrem' => 1,
        ]);
        $policy = LeaveCreditPolicy::query()->create([
            'name' => 'Acceptance '.uniqid('', true), 'description' => null, 'accrual_method' => 'monthly',
            'vl_credit_amount' => number_format($vl, 3, '.', ''), 'sl_credit_amount' => number_format($sl, 3, '.', ''), 'sil_credit_amount' => number_format($sil, 3, '.', ''),
            'effectivity_basis' => 'configured_month', 'effectivity_month' => 10, 'annual_proration_method' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null, 'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null, 'is_active' => true, 'created_by' => null, 'updated_by' => null,
        ]);
        DB::table('leave_credit_policy_settings')->updateOrInsert(['id' => 1], ['default_policy_id' => $policy->id, 'created_at' => now(), 'updated_at' => now()]);
        $creditId = DB::table('emleaverec')->insertGetId(['emid' => $employee->dtrid, 'yrleave' => 2026, 'vacleave' => $vl, 'sickleave' => $sl, 'silleave' => $sil, 'remvleave' => 0, 'remsleave' => 0, 'remsilleave' => 0, 'montheffect' => 10]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId($this->snapshotRow($employee, $policy, $creditId, 2026, $vl, $sl, $sil));
        $leaveId = $this->insertLeave($employee->id, $consumed, '2026-01-01', 1, [$consumed > 0 ? $vl : 0, $consumed > 0 ? $sl : 0, $consumed > 0 ? $sil : 0]);
        if ($consumed > 0) {
            DB::table('leaveconsume')->insert(['leavefile' => $leaveId, 'emid' => $employee->id, 'dateeffect' => '2026-01-01', 'vl' => $vl, 'sl' => $sl, 'sil' => $sil]);
        }
        $service = app(LeaveCreditReconciliationService::class);
        $service->createInitialAuthority($employee, 2026, $snapshotId, $policy->id, 1, 'Acceptance fixture initialization.');
        return compact('employee', 'policy', 'service', 'snapshotId', 'leaveId') + ['snapshot_id' => $snapshotId];
    }

    private function snapshotRow(EmployeeModel $employee, LeaveCreditPolicy $policy, int $creditId, int $year, float $vl, float $sl, float $sil): array
    {
        return [
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id, 'employee_dtr_id_snapshot' => $employee->dtrid, 'employee_code_snapshot' => $employee->ecode,
            'credit_year' => $year, 'policy_id' => $policy->id, 'policy_name_snapshot' => $policy->name, 'source' => 'policy', 'domain_version' => 2,
            'accrual_method' => 'monthly', 'vl_credit_amount' => number_format($vl, 3, '.', ''), 'sl_credit_amount' => number_format($sl, 3, '.', ''), 'sil_credit_amount' => number_format($sil, 3, '.', ''),
            'effectivity_basis' => 'configured_month', 'resolved_effectivity_month' => 10, 'annual_proration_method' => null,
            'calculated_annual_grant_vl' => null, 'calculated_annual_grant_sl' => null, 'calculated_annual_grant_sil' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null, 'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null, 'opening_vl' => 0, 'opening_sl' => 0, 'opening_sil' => 0,
            'carryover_vl' => 0, 'carryover_sl' => 0, 'carryover_sil' => 0, 'manual_opening_adjustment_vl' => 0, 'manual_opening_adjustment_sl' => 0,
            'manual_opening_adjustment_sil' => 0, 'manual_opening_reason' => null, 'initialized_by' => null, 'initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function insertLeave(int $employeeId, float $days, string $date, int $hrrev, array $sources): int
    {
        $to = CarbonImmutable::parse($date)->addDay()->toDateString();
        return (int) DB::table('leavefile')->insertGetId([
            'emid' => $employeeId, 'emdtrid' => DB::table('employee')->where('id', $employeeId)->value('dtrid'), 'filingdate' => $date,
            'dincfdate' => $date, 'dinctdate' => $to, 'vlnoday' => number_format((float) $sources[0], 3, '.', ''), 'slnoday' => number_format((float) $sources[1], 3, '.', ''),
            'silnoday' => number_format((float) $sources[2], 3, '.', ''), 'noworkday' => number_format($days, 3, '.', ''), 'appday' => number_format($hrrev ? $days : 0, 3, '.', ''),
            'appwpay' => '0.000', 'leavenoday' => number_format($days, 3, '.', ''), 'modleave' => 1, 'apprec' => $hrrev ? 1 : 0, 'hrrev' => $hrrev,
            'leave_credit_bucket' => 'vl', 'duration_type' => 'whole_day', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function finalizeLeave(int $employeeId, int $leaveId, float $paid, float $unpaid, string $bucket): void
    {
        DB::table('leavefile')->where('id', $leaveId)->update(['vlnoday' => $bucket === 'vl' ? number_format($paid, 3, '.', '') : '0.000', 'slnoday' => $bucket === 'sl' ? number_format($paid, 3, '.', '') : '0.000', 'silnoday' => $bucket === 'sil' ? number_format($paid, 3, '.', '') : '0.000', 'appday' => number_format($paid, 3, '.', ''), 'appwpay' => number_format($unpaid, 3, '.', ''), 'hrrev' => 1, 'apprec' => 1, 'leave_credit_bucket' => $bucket]);
        DB::table('leaveconsume')->insert(['leavefile' => $leaveId, 'emid' => $employeeId, 'dateeffect' => '2026-10-16', 'vl' => $bucket === 'vl' ? $paid : 0, 'sl' => $bucket === 'sl' ? $paid : 0, 'sil' => $bucket === 'sil' ? $paid : 0]);
        DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->where('stage', 'requested')->where('status', 'active')->update(['status' => 'superseded', 'updated_at' => now()]);
        $version = 1;
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId, 'stage' => 'final', 'version' => $version, 'funding_kind' => 'leave_credit', 'bucket' => $bucket, 'bucket_key' => $bucket,
            'days' => number_format($paid, 3, '.', ''), 'status' => 'active', 'idempotency_key' => hash('sha256', 'acceptance-final-'.$leaveId), 'finalized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId, 'stage' => 'final', 'version' => $version, 'funding_kind' => 'unpaid', 'bucket' => null, 'bucket_key' => 'unpaid',
            'days' => number_format($unpaid, 3, '.', ''), 'status' => 'active', 'idempotency_key' => hash('sha256', 'acceptance-unpaid-'.$leaveId), 'finalized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function applyPolicy(array $fixture, float $vl, float $sl, float $sil, string $reason): void
    {
        $fixture['policy']->update(['vl_credit_amount' => number_format($vl, 3, '.', ''), 'sl_credit_amount' => number_format($sl, 3, '.', ''), 'sil_credit_amount' => number_format($sil, 3, '.', '')]);
        $fixture['service']->applyPolicyRevision($fixture['policy']->fresh(), 2026, 1, 'current_year', $reason, null, true);
    }

    private function reset(array $fixture): void
    {
        $preview = $fixture['service']->previewReset($fixture['employee'], 2026);
        $fixture['service']->reset($fixture['employee'], 2026, 'Acceptance reset.', 1, $preview['fingerprint']);
    }

    private function assertBalance(LeaveCreditReconciliationService $service, EmployeeModel $employee, array $expected): void
    {
        $balance = $service->balance($employee, 2026, CarbonImmutable::today());
        $actual = array_map(fn (string $key): float => (float) $balance[$key], ['earned_total', 'consumed_total', 'funded_total', 'unfunded_total', 'reserved_total', 'available_to_file']);
        self::assertSame(array_map(static fn ($value): float => (float) $value, $expected), $actual);
        $this->assertPoolInvariants($balance);
    }

    private function assertPoolInvariants(array $balance): void
    {
        self::assertGreaterThanOrEqual((float) $balance['funded_total'], (float) $balance['consumed_total']);
        self::assertSame(round((float) $balance['funded_total'] + (float) $balance['unfunded_total'], 3), round((float) $balance['consumed_total'], 3));
        self::assertGreaterThanOrEqual(0, (float) $balance['available_to_file']);
        self::assertGreaterThanOrEqual(0, (float) $balance['reserved_total']);
        if ((float) $balance['unfunded_total'] > 0) {
            self::assertSame(0.0, (float) $balance['available_to_file']);
        }
    }

    private function number(mixed $value): string
    {
        return number_format((float) $value, 3, '.', '');
    }

    private function prepareDtrSchema(): void
    {
        Schema::create('salarygrade', static function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('sgamount', 11, 2)->nullable();
            $table->decimal('sghalf', 11, 2)->nullable();
            $table->decimal('dayamt', 11, 2)->nullable();
            $table->decimal('hramt', 11, 2)->nullable();
            $table->decimal('mnamt', 11, 2)->nullable();
        });
        Schema::create('emsalary', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('salid');
        });
        Schema::create('dtrrec', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->date('dtrdate');
        });
        Schema::create('evaltime', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emdtrid');
            $table->date('ddate');
            $table->integer('nlateam')->default(0);
            $table->integer('nlateoutam')->default(0);
            $table->integer('nlatepm')->default(0);
            $table->integer('nlateoutpm')->default(0);
        });
        Schema::create('laterecordpost', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('nolate')->nullable();
            $table->integer('nod')->nullable();
            $table->integer('nohr')->nullable();
            $table->integer('nomin')->nullable();
            $table->string('recmon', 2)->nullable();
            $table->string('recyr', 4)->nullable();
            $table->integer('rtype')->nullable();
            $table->integer('crtype')->nullable();
            $table->date('postdate')->nullable();
            $table->integer('postad')->nullable();
            $table->integer('postype')->nullable();
            $table->date('basedatefr')->nullable();
            $table->date('basedateto')->nullable();
        });
        $schedule = \Mockery::mock(EmployeeScheduleResolver::class);
        $schedule->shouldReceive('resolve')->andReturn([
            'is_rest_day' => false, 'am_in' => '08:00:00', 'am_out' => '12:00:00',
            'pm_in' => '13:00:00', 'pm_out' => '17:00:00',
        ]);
        $this->app->instance(EmployeeScheduleResolver::class, $schedule);
    }

    private function rawIncident(EmployeeModel $employee, string $date, int $lateMinutes): int
    {
        $id = (int) DB::table('dtrrec')->insertGetId(['emid' => $employee->dtrid, 'dtrdate' => $date]);
        DB::table('evaltime')->insert([
            'emdtrid' => $employee->dtrid, 'ddate' => $date, 'nlateam' => $lateMinutes,
            'nlateoutam' => 0, 'nlatepm' => 0, 'nlateoutpm' => 0,
        ]);
        return $id;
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
        Schema::create('salarygrade', static function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('dayamt', 12, 2)->default(0);
            $table->decimal('sgamount', 12, 2)->default(0);
            $table->decimal('sghalf', 12, 2)->default(0);
            $table->decimal('hramt', 12, 2)->default(0);
            $table->decimal('mnamt', 12, 2)->default(0);
        });
        Schema::create('emsalary', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedInteger('salid')->nullable();
            $table->integer('emstat')->default(0);
            $table->integer('ohs')->default(0);
        });
        Schema::create('emsched', static function (Blueprint $table): void {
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
        Schema::create('deduction', static function (Blueprint $table): void {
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
        Schema::create('employee_account_charges', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id');
            $table->boolean('authorized_for_deduction')->default(false);
            $table->decimal('remaining_balance', 12, 2)->default(0);
            $table->string('status', 30)->nullable();
            $table->timestamp('approved_at')->nullable();
        });
        Schema::create('payroll_deduction_arrears', static function (Blueprint $table): void {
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
        Schema::create('payroll_deduction_arrear_resolutions', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('payroll_deduction_arrear_id');
            $table->string('payroll_run_key', 180);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status', 20)->default('applied');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_account_charge_deductions', static function (Blueprint $table): void {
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
            'bankacc' => 'ACCEPTANCE', 'branch' => 0, 'employee_type' => 'regular', 'work_category' => 'regular', 'salary_basis' => EmployeeModel::SALARY_BASIS_FIXED,
        ]);
        $salaryId = DB::table('salarygrade')->insertGetId(['dayamt' => '100.00', 'sgamount' => '2000.00', 'sghalf' => '1000.00', 'hramt' => '0.00', 'mnamt' => '0.00']);
        DB::table('emsalary')->insert(['emid' => $employee->id, 'salid' => $salaryId, 'emstat' => 0, 'ohs' => 0]);
    }

    private function prepareSecondYear(EmployeeModel $employee, LeaveCreditPolicy $policy): void
    {
        $creditId = DB::table('emleaverec')->insertGetId(['emid' => $employee->dtrid, 'yrleave' => 2027, 'vacleave' => '2.000', 'sickleave' => '2.000', 'silleave' => '2.000', 'remvleave' => 0, 'remsleave' => 0, 'remsilleave' => 0, 'montheffect' => 1]);
        $snapshotId = DB::table('leave_credit_year_snapshots')->insertGetId($this->snapshotRow($employee, $policy, $creditId, 2027, 2, 2, 2));
        app(LeaveCreditReconciliationService::class)->createInitialAuthority($employee, 2027, $snapshotId, $policy->id, 1, 'Acceptance 2027 fixture.');
    }
}
