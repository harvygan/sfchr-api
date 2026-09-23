<?php

declare(strict_types=1);

namespace Tests\Feature\Retention;

use App\Services\Payroll\EmployeeRetentionDeductionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class RetentionAtomicScheduleIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Retention schedule integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::create('deduction', fn (Blueprint $table) => [$table->increments('id'), $table->string('code'), $table->string('name')->nullable()]);
        Schema::create('employee_retention_requests', fn (Blueprint $table) => [$table->id()]);
        Schema::create('employee_retention_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('retention_request_id')->nullable();
            $table->decimal('deduction_amount', 12, 2)->default(0);
            $table->decimal('deduction_percentage', 7, 4)->nullable();
            $table->string('deduction_type')->default('fixed_amount');
            $table->string('deduction_method')->default('fixed_amount');
            $table->string('status')->default('active');
            $table->dateTime('ended_at')->nullable();
        });
        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_setting_id');
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->unsignedInteger('installment_sequence');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('payroll_coverage_type')->default('cutoff');
            $table->string('deduction_method');
            $table->decimal('scheduled_amount', 12, 2)->nullable();
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->string('status')->default('pending');
        });
        Schema::create('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('retention_setting_id')->nullable();
            $table->string('withdrawal_type')->nullable();
            $table->date('effective_retention_end_date')->nullable();
            $table->string('status')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();
        });
        DB::table('deduction')->insert(['code' => 'RETENTION_SAVINGS', 'name' => 'Retention / Employee Savings']);
        DB::table('employee_retention_requests')->insert(['id' => 1]);
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropIfExists('employee_retention_schedules');
            Schema::dropIfExists('employee_retention_withdrawal_requests');
            Schema::dropIfExists('employee_retention_settings');
            Schema::dropIfExists('employee_retention_requests');
            Schema::dropIfExists('deduction');
        }
        parent::tearDown();
    }

    public function test_regular_both_cutoffs_are_independent_and_combined_period_three_never_duplicates(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_amount' => 500,
            'deduction_type' => 'fixed_amount',
            'deduction_method' => 'fixed_amount',
            'status' => 'active',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 500, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 500, 'status' => 'pending'],
        ]);

        $service = app(EmployeeRetentionDeductionService::class);
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 1, null, 'cutoff', 0));
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'cutoff', 0));
        self::assertCount(2, $service->dueRowsForEmployee(1, 9, 2026, 3, null, 'cutoff', 0));
        self::assertNotContains(3, DB::table('employee_retention_schedules')->pluck('payroll_period')->all());

        DB::table('employee_retention_schedules')->where('payroll_period', 1)->update(['status' => 'deducted']);
        $remaining = $service->dueRowsForEmployee(1, 9, 2026, 3, null, 'cutoff', 0);
        self::assertCount(1, $remaining);
        self::assertSame(2, (int) $remaining[0]->retention_period);

        self::assertCount(0, $service->dueRowsForEmployee(1, 9, 2026, 1, null, 'cutoff', 0));
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'cutoff', 0));

        DB::table('employee_retention_schedules')->where('payroll_period', 2)->update(['status' => 'deducted']);
        self::assertCount(0, $service->dueRowsForEmployee(1, 9, 2026, 3, null, 'cutoff', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 9, 2026, 1, null, 'cutoff', 0));
    }

    public function test_combined_percentage_uses_each_atomic_cutoff_gross_independently(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_percentage' => 5,
            'deduction_type' => 'percentage',
            'deduction_method' => 'percentage',
            'status' => 'active',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'percentage', 'scheduled_amount' => null, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'percentage', 'scheduled_amount' => null, 'status' => 'pending'],
        ]);

        $rows = app(EmployeeRetentionDeductionService::class)->dueRowsForEmployee(
            1, 9, 2026, 3, null, 'cutoff', 0, [1 => 10000, 2 => 8000]
        );

        self::assertSame([500.0, 400.0], array_map(static fn ($row): float => (float) $row->amount, $rows));

        $first = app(EmployeeRetentionDeductionService::class)->dueRowsForEmployee(
            1, 9, 2026, 1, null, 'cutoff', 0, [1 => 10000]
        );
        $second = app(EmployeeRetentionDeductionService::class)->dueRowsForEmployee(
            1, 9, 2026, 2, null, 'cutoff', 0, [2 => 8000]
        );
        self::assertSame([500.0], array_map(static fn ($row): float => (float) $row->amount, $first));
        self::assertSame([400.0], array_map(static fn ($row): float => (float) $row->amount, $second));
    }

    public function test_weekly_due_rows_match_only_selected_atomic_weekly_periods(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_amount' => 500,
            'deduction_type' => 'fixed_amount',
            'deduction_method' => 'fixed_amount',
            'status' => 'active',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 4, 'payroll_coverage_type' => 'weekly', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 500, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 6, 'payroll_coverage_type' => 'weekly', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 500, 'status' => 'pending'],
        ]);

        $service = app(EmployeeRetentionDeductionService::class);
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 1, null, 'weekly', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'weekly', 0));
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 3, null, 'weekly', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 9, 2026, 4, null, 'weekly', 0));

        DB::table('employee_retention_schedules')->where('payroll_period', 4)->update(['status' => 'deducted']);
        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 3, null, 'weekly', 0));
    }

    public function test_weekly_percentage_uses_the_selected_week_gross_independently(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_percentage' => 5,
            'deduction_type' => 'percentage',
            'deduction_method' => 'percentage',
            'status' => 'active',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 4, 'payroll_coverage_type' => 'weekly', 'deduction_method' => 'percentage', 'scheduled_amount' => null, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 5, 'payroll_coverage_type' => 'weekly', 'deduction_method' => 'percentage', 'scheduled_amount' => null, 'status' => 'pending'],
        ]);

        $service = app(EmployeeRetentionDeductionService::class);
        $first = $service->dueRowsForEmployee(1, 9, 2026, 1, null, 'weekly', 10000);
        $second = $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'weekly', 8000);

        self::assertSame([500.0], array_map(static fn ($row): float => (float) $row->amount, $first));
        self::assertSame([400.0], array_map(static fn ($row): float => (float) $row->amount, $second));
    }

    public function test_ended_setting_keeps_prior_periods_collectible_but_blocks_boundary_and_cancelled_future_rows(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_amount' => 200,
            'deduction_type' => 'fixed_amount',
            'deduction_method' => 'fixed_amount',
            'status' => 'ended',
            'ended_at' => '2026-10-30 23:59:59',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 3, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'cancelled'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 4, 'payroll_year' => 2026, 'payroll_month' => 11, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'cancelled'],
        ]);

        $service = app(EmployeeRetentionDeductionService::class);

        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'cutoff', 0));
        self::assertCount(1, $service->dueRowsForEmployee(1, 10, 2026, 1, null, 'cutoff', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 10, 2026, 2, null, 'cutoff', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 11, 2026, 1, null, 'cutoff', 0));
    }

    public function test_legacy_active_setting_with_released_end_history_keeps_only_pre_boundary_periods_collectible(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_amount' => 200,
            'deduction_type' => 'fixed_amount',
            'deduction_method' => 'fixed_amount',
            'status' => 'active',
            'ended_at' => '2026-10-31 23:59:59',
        ]);
        DB::table('employee_retention_withdrawal_requests')->insert([
            'employee_id' => 1,
            'retention_setting_id' => $settingId,
            'withdrawal_type' => 'end_retention',
            'effective_retention_end_date' => '2026-10-31',
            'status' => 'released',
            'released_at' => '2026-09-23 12:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 3, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 4, 'payroll_year' => 2026, 'payroll_month' => 11, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
        ]);

        $service = app(EmployeeRetentionDeductionService::class);

        self::assertCount(1, $service->dueRowsForEmployee(1, 9, 2026, 2, null, 'cutoff', 0));
        self::assertCount(1, $service->dueRowsForEmployee(1, 10, 2026, 1, null, 'cutoff', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 10, 2026, 2, null, 'cutoff', 0));
        self::assertCount(0, $service->dueRowsForEmployee(1, 11, 2026, 1, null, 'cutoff', 0));
    }

    public function test_legacy_active_end_history_also_suppresses_legacy_payroll_fallback(): void
    {
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => 1,
            'retention_request_id' => 1,
            'deduction_amount' => 200,
            'status' => 'active',
            'ended_at' => '2026-10-30 23:59:59',
        ]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'pending'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'cancelled'],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 3, 'payroll_year' => 2026, 'payroll_month' => 11, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200, 'status' => 'cancelled'],
        ]);
        DB::table('employee_retention_withdrawal_requests')->insert([
            'employee_id' => 1,
            'retention_setting_id' => $settingId,
            'withdrawal_type' => 'end_retention',
            'effective_retention_end_date' => '2026-10-30',
            'status' => 'released',
            'released_at' => '2026-10-01 10:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $method = new \ReflectionMethod($service, 'hasActiveCanonicalRetention');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($service, 1, 11, 2026, 2));
    }
}
