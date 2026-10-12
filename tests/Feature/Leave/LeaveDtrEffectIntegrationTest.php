<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveDtrEffectService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Leave\LeaveScheduleReviewService;
use App\Services\LeavePrintService;
use App\Services\System\ActivityLogger;
use App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class LeaveDtrEffectIntegrationTest extends TestCase
{
    private EmployeeModel $employee;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave DTR-effect integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();

        $this->employee = EmployeeModel::query()->create([
            'dtrid' => 7001,
            'ecode' => 'DTR-LEAVE-001',
            'fname' => 'Leave',
            'lname' => 'DTR Tester',
        ]);

        DB::table('emsalary')->insert([
            'emid' => $this->employee->id,
            'emstat' => 1,
        ]);

        foreach (range(1, 6) as $weekday) {
            DB::table('emsched')->insert([
                'emid' => $this->employee->id,
                'sday' => $weekday,
                'sinam' => $weekday === 6 ? null : '08:00',
                'soutam' => $weekday === 6 ? null : '12:00',
                'sinpm' => $weekday === 6 ? null : '13:00',
                'soutpm' => $weekday === 6 ? null : '17:00',
            ]);
        }
    }

    public function test_carbon_cast_dates_reach_the_real_dtr_effect_path_and_retry_is_idempotent(): void
    {
        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18');
        $leave = LeaveFile::query()->findOrFail($leaveId);

        self::assertInstanceOf(\Carbon\CarbonInterface::class, $leave->dinctdate);

        $result = app(LeaveDtrEffectService::class)->apply($leave);

        self::assertSame('2026-09-21', (string) DB::table('obtime')->where('leavefile', $leaveId)->value('dateresume'));
        self::assertSame(1, DB::table('obtime')->where('leavefile', $leaveId)->count());
        self::assertSame(1, DB::table('obtimerec')->where('obtimeid', $result['obtime_id'])->count());
        self::assertSame('2026-09-18', (string) DB::table('obtimerec')->where('obtimeid', $result['obtime_id'])->value('ddate'));

        app(LeaveDtrEffectService::class)->apply(LeaveFile::query()->findOrFail($leaveId));

        self::assertSame(1, DB::table('obtime')->where('leavefile', $leaveId)->count());
        self::assertSame(1, DB::table('obtimerec')->where('obtimeid', $result['obtime_id'])->count());
    }

    public function test_hr_approval_executes_the_effect_path_and_commits_each_side_effect_once(): void
    {
        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18', [
            'modleave' => 5,
            'modname' => 'Others',
            'hrrev' => 0,
        ]);
        DB::table('leavehrapp')->delete();
        DB::table('leaveconsume')->delete();
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'unpaid',
            'bucket' => null,
            'bucket_key' => 'unpaid',
            'days' => '1.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'approval-regression-requested'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balance = [
            'configured' => true,
            'integrity_error' => false,
            'integrity_warnings' => [],
            'credit_year' => 2026,
            'domain_version' => 2,
            'display_available_vl' => 0.0,
            'display_available_sl' => 0.0,
            'display_available_sil' => 0.0,
            'available_vl_units' => 0,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
        ];
        $balanceService = $this->createMock(LeaveCreditBalanceService::class);
        $balanceService->method('calculate')->willReturn($balance);
        $balanceService->method('bucketForFilingType')->willReturn(null);

        Auth::setUser(new class extends Authenticatable {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        });

        $controller = new LeaveController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(LeavePrintService::class),
            $balanceService,
            new LeaveFundingProposalService($balanceService, app(\App\Services\Leave\LeaveWorkdayCalculator::class)),
            app(LeaveDtrEffectService::class),
            app(LeaveScheduleReviewService::class),
        );
        $response = $controller->approve(Request::create('/transaction/leave/approve', 'POST', [
            'id' => $leaveId,
            'funding_version' => 1,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertSame(1, DB::table('leavehrapp')->where('leavefile', $leaveId)->count());
        self::assertSame(1, DB::table('leaveconsume')->where('leavefile', $leaveId)->count());
        self::assertSame(1, DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->where('stage', 'final')->where('status', 'active')->count());
        self::assertSame(1, DB::table('obtime')->where('leavefile', $leaveId)->count());
        self::assertSame(1, DB::table('obtimerec')->where('obtimeid', DB::table('obtime')->where('leavefile', $leaveId)->value('id'))->count());
    }

    public function test_hr_approval_rejects_stale_preview_and_reprices_to_current_paid_unpaid_projection(): void
    {
        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18', [
            'modleave' => 1,
            'modname' => 'Vacation Leave',
            'noworkday' => 2,
            'leavenoday' => 2,
            'hrrev' => 0,
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'leave_credit',
            'bucket' => 'vl',
            'bucket_key' => 'vl',
            'days' => '2.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'approval-repricing-requested'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oldBalance = [
            'configured' => true,
            'integrity_error' => false,
            'integrity_warnings' => [],
            'credit_year' => 2026,
            'domain_version' => 2,
            'is_sil_aware' => true,
            'display_available_vl' => 2.0,
            'display_available_sl' => 0.0,
            'display_available_sil' => 0.0,
            'available_vl_units' => 2000,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
            'available_to_file_units' => 2000,
            'authority_revision_id' => 10,
            'policy_revision_id' => 3,
            'reserved_total_units' => 0,
        ];
        $currentBalance = array_replace($oldBalance, [
            'display_available_vl' => 1.0,
            'available_vl_units' => 1000,
            'available_to_file_units' => 1000,
            'authority_revision_id' => 11,
            'policy_revision_id' => 4,
        ]);
        $balanceService = $this->createMock(LeaveCreditBalanceService::class);
        $balanceService->method('calculate')->willReturn($currentBalance);
        $balanceService->method('bucketForFilingType')->willReturn('vl');

        Auth::setUser(new class extends Authenticatable {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        });

        $fundingService = new LeaveFundingProposalService(
            $balanceService,
            app(\App\Services\Leave\LeaveWorkdayCalculator::class),
        );
        $leave = LeaveFile::query()->findOrFail($leaveId);
        $staleFingerprint = $fundingService->approvalFingerprint($leave, $oldBalance, 1);
        $controller = new LeaveController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(LeavePrintService::class),
            $balanceService,
            $fundingService,
            app(LeaveDtrEffectService::class),
            app(LeaveScheduleReviewService::class),
        );

        try {
            $controller->approve(Request::create('/transaction/leave/approve', 'POST', [
                'id' => $leaveId,
                'funding_version' => 1,
                'approval_fingerprint' => $staleFingerprint,
            ]));
            self::fail('A stale approval preview must be rejected.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        self::assertSame(0, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));

        $currentFingerprint = $fundingService->approvalFingerprint($leave, $currentBalance, 1);
        $response = $controller->approve(Request::create('/transaction/leave/approve', 'POST', [
            'id' => $leaveId,
            'funding_version' => 1,
            'approval_fingerprint' => $currentFingerprint,
            'funding_reason' => 'Current authority repriced the pending request.',
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1.0, (float) DB::table('leavefile')->where('id', $leaveId)->value('appday'));
        self::assertSame(1.0, (float) DB::table('leavefile')->where('id', $leaveId)->value('appwpay'));
        self::assertSame(1, DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leaveId)
            ->where('stage', 'final')
            ->where('bucket_key', 'vl')
            ->where('status', 'active')
            ->count());
        self::assertSame(1, DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leaveId)
            ->where('stage', 'final')
            ->where('bucket_key', 'unpaid')
            ->where('status', 'active')
            ->count());

        $display = $fundingService->displaySummary(
            LeaveFile::query()->findOrFail($leaveId),
            $fundingService->summary($leaveId),
        );
        self::assertSame(2.0, (float) $display['requested']['paid_total']);
        self::assertSame(0.0, (float) $display['requested']['unpaid']);
        self::assertSame(1.0, (float) $display['final']['paid_total']);
        self::assertSame(1.0, (float) $display['final']['unpaid']);
    }

    public function test_zero_credit_pending_leave_remains_approvable_as_fully_unpaid(): void
    {
        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18', [
            'modleave' => 1,
            'modname' => 'Vacation Leave',
            'noworkday' => 1,
            'leavenoday' => 1,
            'hrrev' => 0,
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'unpaid',
            'bucket' => null,
            'bucket_key' => 'unpaid',
            'days' => '1.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'approval-zero-credit-requested'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balance = [
            'configured' => true,
            'integrity_error' => false,
            'integrity_warnings' => [],
            'credit_year' => 2026,
            'domain_version' => 2,
            'is_sil_aware' => true,
            'display_available_vl' => 0.0,
            'display_available_sl' => 0.0,
            'display_available_sil' => 0.0,
            'available_vl_units' => 0,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
            'available_to_file_units' => 0,
            'authority_revision_id' => 10,
            'policy_revision_id' => 3,
            'reserved_total_units' => 0,
        ];
        $balanceService = $this->createMock(LeaveCreditBalanceService::class);
        $balanceService->method('calculate')->willReturn($balance);
        $balanceService->method('bucketForFilingType')->willReturn('vl');
        $fundingService = new LeaveFundingProposalService(
            $balanceService,
            app(\App\Services\Leave\LeaveWorkdayCalculator::class),
        );
        $leave = LeaveFile::query()->findOrFail($leaveId);

        Auth::setUser(new class extends Authenticatable {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        });
        $controller = new LeaveController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(LeavePrintService::class),
            $balanceService,
            $fundingService,
            app(LeaveDtrEffectService::class),
            app(LeaveScheduleReviewService::class),
        );

        $response = $controller->approve(Request::create('/transaction/leave/approve', 'POST', [
            'id' => $leaveId,
            'funding_version' => 1,
            'approval_fingerprint' => $fundingService->approvalFingerprint($leave, $balance, 1),
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertSame(0.0, (float) DB::table('leavefile')->where('id', $leaveId)->value('appday'));
        self::assertSame(1.0, (float) DB::table('leavefile')->where('id', $leaveId)->value('appwpay'));
    }

    public function test_unexpected_dtr_failure_returns_generic_error_and_rolls_approval_back(): void
    {
        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18', [
            'modleave' => 5,
            'modname' => 'Others',
            'hrrev' => 0,
        ]);
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'unpaid',
            'bucket_key' => 'unpaid',
            'days' => '1.000',
            'status' => 'active',
            'idempotency_key' => hash('sha256', 'approval-regression-failure'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Schema::drop('obtime');

        $balanceService = $this->createMock(LeaveCreditBalanceService::class);
        $balanceService->method('calculate')->willReturn([
            'configured' => true,
            'integrity_error' => false,
            'integrity_warnings' => [],
            'credit_year' => 2026,
            'domain_version' => 2,
            'display_available_vl' => 0.0,
            'display_available_sl' => 0.0,
            'display_available_sil' => 0.0,
            'available_vl_units' => 0,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
        ]);
        $balanceService->method('bucketForFilingType')->willReturn(null);
        Auth::setUser(new class extends Authenticatable {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        });

        $controller = new LeaveController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(LeavePrintService::class),
            $balanceService,
            new LeaveFundingProposalService($balanceService, app(\App\Services\Leave\LeaveWorkdayCalculator::class)),
            app(LeaveDtrEffectService::class),
            app(LeaveScheduleReviewService::class),
        );
        $response = $controller->approve(Request::create('/transaction/leave/approve', 'POST', [
            'id' => $leaveId,
            'funding_version' => 1,
        ]));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('Unable to approve the leave request. Please refresh and try again.', $response->getData(true)['message']);
        self::assertSame(0, (int) DB::table('leavefile')->where('id', $leaveId)->value('hrrev'));
        self::assertSame(0, DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->where('stage', 'final')->count());
        self::assertSame(1, DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->where('stage', 'requested')->where('status', 'active')->count());
        self::assertSame(0, DB::table('leavehrapp')->where('leavefile', $leaveId)->count());
        self::assertSame(0, DB::table('leaveconsume')->where('leavefile', $leaveId)->count());
    }

    public function test_special_schedule_rest_override_is_used_before_weekly_fallback(): void
    {
        $specialId = DB::table('schedspecial')->insertGetId([
            'emid' => $this->employee->dtrid,
            'lmnth' => 9,
            'lyr' => 2026,
            'initialized_from_weekly_at' => '2026-09-01 00:00:00',
            'is_active' => 1,
        ]);
        DB::table('schedspecialdet')->insert([
            'schedspec' => $specialId,
            'specdate' => '2026-09-21',
            'day_type' => 'rest',
        ]);

        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18');
        app(LeaveDtrEffectService::class)->apply(LeaveFile::query()->findOrFail($leaveId));

        self::assertSame('2026-09-22', (string) DB::table('obtime')->where('leavefile', $leaveId)->value('dateresume'));
    }

    public function test_holiday_is_skipped_when_finding_the_next_workday(): void
    {
        DB::table('holiday')->insert([
            'ddate' => '2026-09-21',
            'branchhol' => 0,
            'title' => 'Test holiday',
        ]);

        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-18');
        app(LeaveDtrEffectService::class)->apply(LeaveFile::query()->findOrFail($leaveId));

        self::assertSame('2026-09-22', (string) DB::table('obtime')->where('leavefile', $leaveId)->value('dateresume'));
    }

    public function test_schedule_review_is_read_only_and_exposes_actual_attendance_without_creating_leave_dtr(): void
    {
        DB::table('dtrrec')->insert([
            'emid' => $this->employee->dtrid,
            'dtrdate' => '2026-09-18',
            'amin' => '08:10',
            'amout' => '12:00',
            'pmin' => '13:00',
            'pmout' => '17:00',
        ]);
        DB::table('evaltime')->insert([
            'emdtrid' => $this->employee->dtrid,
            'ddate' => '2026-09-18',
            'nlateam' => 10,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
        ]);

        $leaveId = $this->approvedLeave('2026-09-18', '2026-09-21', [
            'hrrev' => 0,
            'apprec' => 0,
            'noworkday' => 2,
            'leavenoday' => 2,
        ]);
        $review = app(LeaveScheduleReviewService::class)->review(LeaveFile::query()->findOrFail($leaveId));

        self::assertSame(2.0, $review['number_of_working_days']);
        self::assertCount(4, $review['rows']);
        self::assertSame('Actual DTR Exists', $review['rows'][0]['current_dtr_status']);
        self::assertSame('08:10', $review['rows'][0]['actual_time_in']);
        self::assertSame('Working Day', $review['rows'][0]['day_type']);
        self::assertSame('Rest Day', $review['rows'][1]['day_type']);
        self::assertStringContainsString('Will be marked Leave after final HR approval', $review['rows'][0]['proposed_leave_effect']);
        self::assertSame('Pending HR Approval', $review['dtr_effect']['status']);
        self::assertSame(0, DB::table('obtime')->count());
        self::assertSame(0, DB::table('obtimerec')->count());
    }

    public function test_first_half_leave_preserves_actual_pm_attendance_and_writes_only_first_segment(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->string('duration_type', 20)->default('whole_day');
        });
        DB::table('dtrrec')->insert([
            'emid' => $this->employee->dtrid,
            'dtrdate' => '2026-09-18',
            'amin' => null,
            'amout' => null,
            'pmin' => '13:00',
            'pmout' => '17:00',
        ]);
        DB::table('leavefile')->insert([
            'emid' => $this->employee->id,
            'emdtrid' => $this->employee->dtrid,
            'filingdate' => '2026-09-01',
            'dincfdate' => '2026-09-18',
            'dinctdate' => '2026-09-18',
            'noworkday' => '0.500',
            'duration_type' => 'first_half',
            'appday' => '0.500',
            'hrrev' => 1,
            'apprec' => 1,
        ]);
        $leave = LeaveFile::query()->latest('id')->firstOrFail();

        app(LeaveDtrEffectService::class)->apply($leave);
        app(\App\Services\DTR\DtrEvaluationService::class)->evaluateEmployee((string) $this->employee->dtrid, '2026-09-18', '2026-09-18');

        $obtime = DB::table('obtime')->where('leavefile', $leave->id)->first();
        $dtr = DB::table('dtrrec')->where('emid', $this->employee->dtrid)->where('dtrdate', '2026-09-18')->first();
        $print = DB::table('dtrrecprint')->where('emid', $this->employee->dtrid)->where('dtrdate', '2026-09-18')->first();

        self::assertSame('08:00', substr((string) $obtime->tinam, 0, 5));
        self::assertSame('00:00', substr((string) $obtime->tinpm, 0, 5));
        self::assertSame('13:00', substr((string) $dtr->pmin, 0, 5));
        self::assertSame('17:00', substr((string) $dtr->pmout, 0, 5));
        self::assertSame('Leave', $print->amin);
        self::assertSame('13:00', substr((string) $print->pmin, 0, 5));
    }

    public function test_second_half_leave_preserves_actual_am_attendance(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->string('duration_type', 20)->default('whole_day');
        });
        DB::table('dtrrec')->insert([
            'emid' => $this->employee->dtrid,
            'dtrdate' => '2026-09-18',
            'amin' => '08:10',
            'amout' => '12:00',
            'pmin' => null,
            'pmout' => null,
        ]);
        DB::table('leavefile')->insert([
            'emid' => $this->employee->id,
            'emdtrid' => $this->employee->dtrid,
            'filingdate' => '2026-09-01',
            'dincfdate' => '2026-09-18',
            'dinctdate' => '2026-09-18',
            'noworkday' => '0.500',
            'duration_type' => 'second_half',
            'appday' => '0.000',
            'appwpay' => '0.500',
            'hrrev' => 1,
            'apprec' => 1,
        ]);
        $leave = LeaveFile::query()->latest('id')->firstOrFail();

        app(LeaveDtrEffectService::class)->apply($leave);
        app(\App\Services\DTR\DtrEvaluationService::class)->evaluateEmployee((string) $this->employee->dtrid, '2026-09-18', '2026-09-18');

        $dtr = DB::table('dtrrec')->where('emid', $this->employee->dtrid)->where('dtrdate', '2026-09-18')->first();
        self::assertSame('08:10', substr((string) $dtr->amin, 0, 5));
        self::assertSame('12:00', substr((string) $dtr->amout, 0, 5));
        self::assertSame('13:00', substr((string) $dtr->pmin, 0, 5));
        self::assertSame('17:00', substr((string) $dtr->pmout, 0, 5));
        self::assertSame(10, (int) DB::table('evaltime')->where('emdtrid', $this->employee->dtrid)->where('ddate', '2026-09-18')->value('nlateam'));
    }

    /** @param array<string, mixed> $overrides */
    private function approvedLeave(string $from, string $to, array $overrides = []): int
    {
        return (int) DB::table('leavefile')->insertGetId(array_replace([
            'emid' => $this->employee->id,
            'emdtrid' => $this->employee->dtrid,
            'filingdate' => '2026-09-01',
            'dincfdate' => $from,
            'dinctdate' => $to,
            'noworkday' => 1,
            'slnoday' => 0,
            'vlnoday' => 0,
            'leavenoday' => 1,
            'hrrev' => 1,
            'apprec' => 1,
            'purpose' => 'DTR effect regression',
        ], $overrides));
    }

    private function createSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('dtrid')->nullable();
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('lname')->nullable();
        });

        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedInteger('emdtrid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->integer('modleave')->nullable();
            $table->string('modname')->nullable();
            $table->decimal('noworkday', 10, 3)->default(0);
            $table->decimal('slnoday', 10, 3)->default(0);
            $table->decimal('vlnoday', 10, 3)->default(0);
            $table->decimal('leavenoday', 10, 3)->default(0);
            $table->decimal('appday', 10, 3)->default(0);
            $table->decimal('appwpay', 10, 3)->default(0);
            $table->decimal('appother', 10, 3)->default(0);
            $table->string('appdayname')->nullable();
            $table->string('apprecname')->nullable();
            $table->integer('hrrev')->default(0);
            $table->integer('apprec')->default(0);
            $table->text('purpose')->nullable();
            $table->integer('headapp')->nullable();
        });

        Schema::create('emsalary', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->integer('emstat')->default(0);
        });

        Schema::create('emsched', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('sday');
            $table->string('sinam')->nullable();
            $table->string('soutam')->nullable();
            $table->string('sinpm')->nullable();
            $table->string('soutpm')->nullable();
            $table->string('sinot')->nullable();
            $table->string('soutot')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
        });

        Schema::create('schedspecial', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->dateTime('initialized_from_weekly_at')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('schedspecialdet', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('schedspec');
            $table->date('specdate');
            $table->string('day_type', 20)->nullable();
            $table->boolean('is_overnight')->default(false);
            $table->string('amintime')->nullable();
            $table->string('amouttime')->nullable();
            $table->string('pmintime')->nullable();
            $table->string('pmouttime')->nullable();
            $table->string('aminottime')->nullable();
            $table->string('amoutottime')->nullable();
            $table->string('pminottime')->nullable();
            $table->string('pmoutottime')->nullable();
        });

        Schema::create('holiday', function (Blueprint $table): void {
            $table->increments('id');
            $table->date('ddate');
            $table->integer('branchhol')->default(0);
            $table->string('title')->nullable();
        });

        Schema::create('dtrrec', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->date('dtrdate');
            $table->string('amin')->nullable();
            $table->string('amout')->nullable();
            $table->string('pmin')->nullable();
            $table->string('pmout')->nullable();
            $table->string('otin')->nullable();
            $table->string('otout')->nullable();
            $table->integer('olev')->nullable();
            $table->integer('cntprob')->nullable();
            $table->integer('otdtr')->nullable();
        });

        Schema::create('dtrrecprint', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->date('dtrdate');
            $table->string('amin')->nullable();
            $table->string('amout')->nullable();
            $table->string('pmin')->nullable();
            $table->string('pmout')->nullable();
            $table->string('otin')->nullable();
            $table->string('otout')->nullable();
            $table->integer('olev')->nullable();
            $table->integer('cntprob')->nullable();
        });

        Schema::create('evaltime', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emdtrid');
            $table->date('ddate');
            $table->integer('nlateam')->default(0);
            $table->integer('nlateoutam')->default(0);
            $table->integer('nlatepm')->default(0);
            $table->integer('nlateoutpm')->default(0);
            $table->integer('otime')->default(0);
            $table->string('nday')->nullable();
        });

        Schema::create('obtime', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('dtremid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dfdate')->nullable();
            $table->date('dtdate')->nullable();
            $table->text('lpurpos')->nullable();
            $table->integer('typerec')->nullable();
            $table->decimal('noday', 10, 3)->nullable();
            $table->decimal('slnoday', 10, 3)->nullable();
            $table->decimal('vlnoday', 10, 3)->nullable();
            $table->string('tinam')->nullable();
            $table->string('toutam')->nullable();
            $table->string('tinpm')->nullable();
            $table->string('toutpm')->nullable();
            $table->integer('klev')->nullable();
            $table->integer('obtype')->nullable();
            $table->integer('emreq')->nullable();
            $table->integer('aplv')->nullable();
            $table->string('typeofleave')->nullable();
            $table->date('dateresume')->nullable();
            $table->integer('superid')->nullable();
            $table->integer('saplv')->nullable();
            $table->string('placevisit')->nullable();
            $table->integer('leavefile')->nullable();
            $table->integer('leavefileapp')->nullable();
        });

        Schema::create('obtimerec', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emdtrid')->nullable();
            $table->unsignedInteger('obtimeid')->nullable();
            $table->integer('typerec')->nullable();
            $table->date('ddate')->nullable();
            $table->string('tinam')->nullable();
            $table->string('toutam')->nullable();
            $table->string('tinpm')->nullable();
            $table->string('toutpm')->nullable();
            $table->integer('obtype')->nullable();
        });

        Schema::create('leavehrapp', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('leavefile');
            $table->integer('rem')->nullable();
            $table->decimal('slapp', 10, 3)->default(0);
            $table->decimal('vlapp', 10, 3)->default(0);
            $table->decimal('silapp', 10, 3)->default(0);
        });

        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->increments('int');
            $table->unsignedInteger('leavefile')->nullable();
            $table->date('datefile')->nullable();
            $table->date('dateeffect')->nullable();
            $table->unsignedInteger('emid')->nullable();
            $table->decimal('vl', 10, 3)->default(0);
            $table->decimal('sl', 10, 3)->default(0);
            $table->decimal('sil', 10, 3)->default(0);
        });

        $migration = require database_path('migrations/2026_09_18_000003_create_leave_request_funding_allocations_table.php');
        $migration->up();
    }
}
