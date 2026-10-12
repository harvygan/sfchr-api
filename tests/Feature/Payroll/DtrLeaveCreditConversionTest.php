<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Models\EmployeeModel;
use App\Models\LateRecordPost;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrLateRecordController;
use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController;
use App\Services\DTR\DtrLeaveCreditConversionService;
use App\Services\DTR\DtrMinuteAllocationService;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\Report\LeaveReportDataService;
use App\Services\System\ActivityLogger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Throwable;

final class DtrLeaveCreditConversionTest extends TestCase
{
    private DtrLeaveCreditConversionService $conversions;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('DTR Leave Credit conversion tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();

        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        $migration->up();
        $allocationMigration = require database_path('migrations/2026_09_17_000005_create_dtr_minute_allocations_table.php');
        $allocationMigration->up();

        $schedule = \Mockery::mock(EmployeeScheduleResolver::class);
        $schedule->shouldReceive('resolve')->andReturn([
            'is_rest_day' => false,
            'am_in' => '08:00:00',
            'am_out' => '12:00:00',
            'pm_in' => '13:00:00',
            'pm_out' => '17:00:00',
        ]);
        $this->app->instance(EmployeeScheduleResolver::class, $schedule);
        $this->conversions = app(DtrLeaveCreditConversionService::class);
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_migration_creates_exact_case_bucket_check_and_rejects_noncanonical_values(): void
    {
        self::assertTrue(Schema::hasTable('dtr_leave_credit_conversions'));
        self::assertTrue(Schema::hasColumn('dtr_leave_credit_conversions', 'posting_fingerprint'));
        self::assertSame(1, (int) DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_leave_credit_conversions')
            ->where('CONSTRAINT_NAME', 'dlcc_bucket_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count());

        foreach ([null, 'vl', 'sl', 'sil'] as $index => $bucket) {
            DB::table('dtr_leave_credit_conversions')->insert($this->conversionRow(
                sourceRecordId: 100 + $index,
                fingerprint: hash('sha256', 'valid-'.$index),
                bucket: $bucket,
            ));
        }

        foreach (['VL', 'SL', 'SIL', 'forced', '', 'abc'] as $index => $bucket) {
            $rejected = false;
            try {
                DB::table('dtr_leave_credit_conversions')->insert($this->conversionRow(
                    sourceRecordId: 200 + $index,
                    fingerprint: hash('sha256', 'invalid-'.$index),
                    bucket: $bucket,
                ));
            } catch (Throwable) {
                $rejected = true;
            }
            self::assertTrue($rejected, 'Expected canonical bucket CHECK rejection for '.$bucket);
        }
    }

    public function test_partial_table_is_reconciled_and_missing_check_is_added_on_retry(): void
    {
        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        $migration->down();

        Schema::create('dtr_leave_credit_conversions', static function (Blueprint $table): void {
            $table->bigIncrements('id');
        });

        $migration->up();

        foreach ([
            'source_record_id', 'employee_id', 'employee_dtr_id', 'source_date', 'credit_year',
            'credit_month', 'credit_cutoff', 'posting_mode', 'bucket', 'late_minutes',
            'scheduled_workday_minutes', 'leave_units', 'domain_version', 'snapshot_id', 'actor_id',
            'status', 'reversal_of_id', 'posting_fingerprint', 'voided_at', 'created_at', 'updated_at',
        ] as $column) {
            self::assertTrue(Schema::hasColumn('dtr_leave_credit_conversions', $column), $column);
        }
        self::assertSame(1, (int) DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_leave_credit_conversions')
            ->where('CONSTRAINT_NAME', 'dlcc_bucket_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count());
    }

    public function test_wrong_existing_check_is_rejected_without_silent_replacement(): void
    {
        DB::statement('ALTER TABLE `dtr_leave_credit_conversions` DROP CONSTRAINT `dlcc_bucket_chk`');
        DB::statement("ALTER TABLE `dtr_leave_credit_conversions` ADD CONSTRAINT `dlcc_bucket_chk` CHECK (bucket IS NULL OR bucket IN ('vl','sl'))");

        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        try {
            $migration->up();
            self::fail('An incompatible same-name bucket CHECK must abort migration reconciliation.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incompatible definition', strtolower($exception->getMessage()));
        }

        self::assertSame(1, (int) DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_leave_credit_conversions')
            ->where('CONSTRAINT_NAME', 'dlcc_bucket_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count());
    }

    public function test_wrong_existing_column_is_rejected_without_silent_alteration(): void
    {
        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        $migration->down();

        Schema::create('dtr_leave_credit_conversions', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('source_record_id', 20);
        });

        try {
            $migration->up();
            self::fail('An incompatible expected-name column must abort migration reconciliation.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('source_record_id', $exception->getMessage());
            self::assertStringContainsString('incompatible definition', strtolower($exception->getMessage()));
        }

        self::assertSame('varchar', DB::table('information_schema.COLUMNS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_leave_credit_conversions')
            ->where('COLUMN_NAME', 'source_record_id')
            ->value('DATA_TYPE'));
    }

    public function test_partial_table_missing_required_primary_id_is_rejected(): void
    {
        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        $migration->down();

        Schema::create('dtr_leave_credit_conversions', static function (Blueprint $table): void {
            $table->unsignedInteger('source_record_id');
        });

        try {
            $migration->up();
            self::fail('A partial ledger without its immutable primary identity must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('missing its required id primary key', strtolower($exception->getMessage()));
        }

        self::assertFalse(Schema::hasColumn('dtr_leave_credit_conversions', 'id'));
        self::assertTrue(Schema::hasColumn('dtr_leave_credit_conversions', 'source_record_id'));
    }

    public function test_clean_down_removes_empty_ledger_and_preserves_retry_safe_migration_shape(): void
    {
        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        $migration->down();

        self::assertFalse(Schema::hasTable('dtr_leave_credit_conversions'));
        self::assertTrue(Schema::hasTable('employee'));
        self::assertTrue(Schema::hasTable('laterecordpost'));
    }

    public function test_down_refuses_to_discard_immutable_conversion_history(): void
    {
        DB::table('dtr_leave_credit_conversions')->insert($this->conversionRow(
            sourceRecordId: 301,
            fingerprint: hash('sha256', 'rollback-history'),
            bucket: 'sil',
        ));

        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        try {
            $migration->down();
            self::fail('Rollback must refuse to discard immutable conversion history.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('immutable posting history', strtolower($exception->getMessage()));
        }

        self::assertTrue(Schema::hasTable('dtr_leave_credit_conversions'));
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_down_refuses_unknown_same_name_bucket_check(): void
    {
        DB::statement('ALTER TABLE `dtr_leave_credit_conversions` DROP CONSTRAINT `dlcc_bucket_chk`');
        DB::statement("ALTER TABLE `dtr_leave_credit_conversions` ADD CONSTRAINT `dlcc_bucket_chk` CHECK (bucket IS NULL OR bucket IN ('vl','sl'))");

        $migration = require database_path('migrations/2026_09_15_000001_create_dtr_leave_credit_conversions_table.php');
        try {
            $migration->down();
            self::fail('Rollback must not drop an unknown same-name CHECK.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incompatible definition', strtolower($exception->getMessage()));
        }

        self::assertTrue(Schema::hasTable('dtr_leave_credit_conversions'));
        self::assertSame(1, (int) DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_leave_credit_conversions')
            ->where('CONSTRAINT_NAME', 'dlcc_bucket_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count());
    }

    public function test_leave_credit_post_uses_authoritative_schedule_and_is_idempotent(): void
    {
        $employee = $this->employee(1, 1101, 2, '2.000');
        $source = $this->source($employee, 2026, '2026-09-15');

        $first = $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
        $retry = $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);

        self::assertSame(480, $first['scheduled_workday_minutes']);
        self::assertSame(0.125, $first['leave_units']);
        self::assertSame((int) $first['conversion']->id, (int) $retry['conversion']->id);
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->count());

        $balance = app(\App\Services\Leave\LeaveCreditBalanceService::class)
            ->calculate($employee, 2026, '2026-09-15');
        self::assertSame(0.125, $balance['consumed_sil']);
        self::assertSame(1.875, $balance['remaining_sil']);
    }

    public function test_minute_allocation_migration_freezes_frame_identity_and_canonical_checks(): void
    {
        self::assertTrue(Schema::hasTable('dtr_minute_allocations'));
        foreach (['base_date_from', 'base_date_to', 'source_date', 'source_minutes', 'allocated_minutes', 'allocation_mode', 'posting_fingerprint'] as $column) {
            self::assertTrue(Schema::hasColumn('dtr_minute_allocations', $column), $column);
        }

        foreach ([
            'dlma_mode_chk',
            'dlma_bucket_chk',
            'dlma_amount_chk',
            'dlma_positive_amount_chk',
            'dlma_mode_bucket_chk',
            'dlma_status_chk',
            'dlma_frame_date_chk',
            'dlma_period_month_chk',
            'dlma_period_cutoff_chk',
            'dlma_period_year_chk',
        ] as $constraint) {
            self::assertSame(1, (int) DB::table('information_schema.TABLE_CONSTRAINTS')
                ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
                ->where('TABLE_NAME', 'dtr_minute_allocations')
                ->where('CONSTRAINT_NAME', $constraint)
                ->where('CONSTRAINT_TYPE', 'CHECK')
                ->count());
        }

        foreach (['dlma_leave_conversion_idx', 'dlma_salary_post_idx', 'dlma_period_status_idx'] as $index) {
            self::assertSame(1, (int) DB::table('information_schema.STATISTICS')
                ->whereRaw('TABLE_SCHEMA = DATABASE()')
                ->where('TABLE_NAME', 'dtr_minute_allocations')
                ->where('INDEX_NAME', $index)
                ->distinct('INDEX_NAME')
                ->count('INDEX_NAME'));
        }
    }

    public function test_minute_allocation_migration_down_succeeds_when_unused_and_blocks_material_history(): void
    {
        $migration = require database_path('migrations/2026_09_17_000005_create_dtr_minute_allocations_table.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('dtr_minute_allocations'));

        $migration->up();
        DB::table('dtr_minute_allocations')->insert([
            'employee_id' => 1,
            'employee_dtr_id' => '1101',
            'dtr_record_id' => 1,
            'source_date' => '2026-09-15',
            'base_date_from' => '2026-09-01',
            'base_date_to' => '2026-09-15',
            'source_minutes' => 60,
            'allocated_minutes' => 30,
            'allocation_mode' => 'leave_credit',
            'bucket' => 'vl',
            'credit_year' => 2026,
            'credit_month' => 9,
            'credit_cutoff' => '1',
            'batch_fingerprint' => hash('sha256', 'down-guard-batch'),
            'posting_fingerprint' => hash('sha256', 'down-guard-post'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $migration->down();
            self::fail('Allocation history must block destructive rollback.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('allocation history', strtolower($exception->getMessage()));
        }

        self::assertTrue(Schema::hasTable('dtr_minute_allocations'));
    }

    public function test_minute_allocation_integrity_checks_reject_invalid_rows(): void
    {
        $base = [
            'employee_id' => 1,
            'employee_dtr_id' => '1101',
            'dtr_record_id' => 1,
            'source_date' => '2026-09-15',
            'base_date_from' => '2026-09-01',
            'base_date_to' => '2026-09-15',
            'source_minutes' => 60,
            'allocated_minutes' => 30,
            'allocation_mode' => 'leave_credit',
            'bucket' => 'vl',
            'credit_year' => 2026,
            'credit_month' => 9,
            'credit_cutoff' => '1',
            'batch_fingerprint' => hash('sha256', 'integrity-batch'),
            'posting_fingerprint' => hash('sha256', 'integrity-post'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ([
            ['allocated_minutes' => 0],
            ['allocated_minutes' => 61],
            ['allocation_mode' => 'salary', 'bucket' => 'vl'],
            ['allocation_mode' => 'leave_credit', 'bucket' => null],
            ['status' => 'pending'],
            ['base_date_from' => '2026-09-16'],
            ['credit_month' => 13],
            ['credit_cutoff' => '9'],
        ] as $index => $override) {
            $rejected = false;
            try {
                DB::table('dtr_minute_allocations')->insert(array_merge(
                    $base,
                    $override,
                    ['posting_fingerprint' => hash('sha256', 'integrity-post-'.$index)]
                ));
            } catch (Throwable) {
                $rejected = true;
            }
            self::assertTrue($rejected, 'Expected minute allocation integrity rejection for case '.$index);
        }

        DB::table('dtr_minute_allocations')->insert(array_merge($base, [
            'allocation_mode' => 'salary',
            'bucket' => null,
            'posting_fingerprint' => hash('sha256', 'integrity-valid-salary'),
        ]));
        self::assertSame(1, DB::table('dtr_minute_allocations')->count());
    }

    public function test_old_active_leave_history_remains_consumed_when_new_ledger_is_empty(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(20, 1120, 2, '2.000');
        $recordId = $this->rawIncident($employee, '2026-09-10', 100);
        $row = $this->conversionRow($recordId, hash('sha256', 'old-active-leave'), 'vl');
        $row['employee_id'] = $employee->id;
        $row['employee_dtr_id'] = (string) $employee->dtrid;
        $row['source_date'] = '2026-09-10';
        $row['late_minutes'] = 40;
        $row['leave_units'] = '0.083';
        DB::table('dtr_leave_credit_conversions')->insert($row);

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(100, $frame['total_eligible_minutes']);
        self::assertSame(40, $frame['leave_allocated_minutes']);
        self::assertSame(60, $frame['remaining_unallocated_minutes']);
    }

    public function test_old_voided_leave_history_is_available_again_when_new_ledger_is_empty(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(21, 1121, 2, '2.000');
        $recordId = $this->rawIncident($employee, '2026-09-10', 100);
        $row = $this->conversionRow($recordId, hash('sha256', 'old-voided-leave'), 'vl');
        $row['employee_id'] = $employee->id;
        $row['employee_dtr_id'] = (string) $employee->dtrid;
        $row['source_date'] = '2026-09-10';
        $row['late_minutes'] = 40;
        $row['leave_units'] = '0.083';
        $row['status'] = 'voided';
        $row['voided_at'] = now();
        DB::table('dtr_leave_credit_conversions')->insert($row);

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(0, $frame['leave_allocated_minutes']);
        self::assertSame(100, $frame['remaining_unallocated_minutes']);
    }

    public function test_old_salary_history_remains_consumed_when_new_ledger_is_empty(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(22, 1122, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 100);
        LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 40,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(40, $frame['salary_allocated_minutes']);
        self::assertSame(60, $frame['remaining_unallocated_minutes']);
    }

    public function test_mixed_old_leave_and_salary_history_leaves_only_the_residual(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(23, 1123, 2, '2.000');
        $recordId = $this->rawIncident($employee, '2026-09-10', 100);
        $row = $this->conversionRow($recordId, hash('sha256', 'mixed-old-leave'), 'vl');
        $row['employee_id'] = $employee->id;
        $row['employee_dtr_id'] = (string) $employee->dtrid;
        $row['source_date'] = '2026-09-10';
        $row['late_minutes'] = 30;
        $row['leave_units'] = '0.063';
        DB::table('dtr_leave_credit_conversions')->insert($row);
        LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 20,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(30, $frame['leave_allocated_minutes']);
        self::assertSame(20, $frame['salary_allocated_minutes']);
        self::assertSame(50, $frame['remaining_unallocated_minutes']);
    }

    public function test_new_leave_allocation_linked_to_conversion_is_not_double_subtracted(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(24, 1124, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $this->rawIncident($employee, '2026-09-10', 100);

        app(DtrMinuteAllocationService::class)->allocateLeave(
            $employee,
            '2026-09-01',
            '2026-09-15',
            40,
            'vl',
            2026,
            9,
            '1',
            77,
            'new-leave-40'
        );

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(40, $frame['leave_allocated_minutes']);
        self::assertSame(60, $frame['remaining_unallocated_minutes']);
    }

    public function test_new_salary_allocation_linked_to_salary_post_is_not_double_subtracted(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(25, 1125, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 100);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 40,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        app(DtrMinuteAllocationService::class)->allocateSalary(
            $employee,
            '2026-09-01',
            '2026-09-15',
            40,
            (int) $salaryPost->id,
            2026,
            9,
            '1',
            77,
            'new-salary-40'
        );

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(40, $frame['salary_allocated_minutes']);
        self::assertSame(60, $frame['remaining_unallocated_minutes']);
    }

    public function test_aggregate_salary_http_paths_persist_the_selected_posting_cutoff_and_salary_mode(): void
    {
        $this->prepareControllerSourceSchema();

        $recordEmployee = $this->employee(955, 1955, 2, '2.000');
        $this->rawIncident($recordEmployee, '2026-09-10', 101);
        $recordResponse = app(DtrRecordController::class)->latePostSalary(Request::create('/dtr-record/post-salary', 'POST', [
            'dtrid' => (string) $recordEmployee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'post_month' => 9,
            'post_year' => 2026,
            'post_cutoff' => '2',
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
            'allocation_mode' => 'aggregate',
            'post_days' => 0,
            'post_hours' => 1,
            'post_minutes' => 41,
            'salary_day' => 770,
            'salary_hour' => 96.25,
            'salary_minute' => 1.60,
            'posting_token' => 'dtr-record-salary-cutoff-2',
        ]));

        self::assertSame(200, $recordResponse->getStatusCode());
        $recordAllocation = DB::table('dtr_minute_allocations')
            ->where('employee_dtr_id', (string) $recordEmployee->dtrid)
            ->first();
        self::assertNotNull($recordAllocation);
        self::assertSame('salary', $recordAllocation->allocation_mode);
        self::assertNull($recordAllocation->bucket);
        self::assertNull($recordAllocation->leave_conversion_id);
        self::assertSame('2', (string) $recordAllocation->credit_cutoff);
        self::assertSame('2', (string) DB::table('emlatededuc')
            ->where('emdtrid', (string) $recordEmployee->dtrid)
            ->value('paytypepost'));

        $lateEmployee = $this->employee(956, 1956, 2, '2.000');
        $this->rawIncident($lateEmployee, '2026-09-10', 101);
        $lateResponse = app(DtrLateRecordController::class)->latePostSalary(Request::create('/late-record/post-salary', 'POST', [
            'dtrid' => (string) $lateEmployee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'post_month' => 9,
            'post_year' => 2026,
            'post_cutoff' => '2',
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
            'allocation_mode' => 'aggregate',
            'post_days' => 0,
            'post_hours' => 1,
            'post_minutes' => 41,
            'salary_day' => 770,
            'salary_hour' => 96.25,
            'salary_minute' => 1.60,
            'deduction_type' => '',
            'posting_token' => 'late-record-salary-cutoff-2',
        ]));

        self::assertSame(200, $lateResponse->getStatusCode());
        $lateAllocation = DB::table('dtr_minute_allocations')
            ->where('employee_dtr_id', (string) $lateEmployee->dtrid)
            ->first();
        self::assertNotNull($lateAllocation);
        self::assertSame('salary', $lateAllocation->allocation_mode);
        self::assertNull($lateAllocation->bucket);
        self::assertSame('2', (string) $lateAllocation->credit_cutoff);
        self::assertSame('2', (string) DB::table('emlatededuc')
            ->where('emdtrid', (string) $lateEmployee->dtrid)
            ->value('paytypepost'));
    }

    public function test_salary_history_preserves_salary_mode_null_bucket_and_zero_leave_units(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(957, 1957, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 101);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 101,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        app(DtrMinuteAllocationService::class)->allocateSalary(
            employee: $employee,
            from: '2026-09-01',
            to: '2026-09-15',
            minutes: 101,
            salaryPostId: (int) $salaryPost->id,
            creditYear: 2026,
            creditMonth: 9,
            creditCutoff: '2',
            actorId: 77,
            postingToken: 'salary-history-contract',
        );

        $history = app(DtrMinuteAllocationService::class)->allocationHistory($employee, '2026-09-01', '2026-09-15');
        self::assertCount(1, $history);
        self::assertSame('salary', $history[0]['allocation_mode']);
        self::assertNull($history[0]['bucket']);
        self::assertSame(0.0, $history[0]['leave_units']);
        self::assertSame('2', (string) $history[0]['credit_cutoff']);
    }

    public function test_salary_history_endpoints_render_mode_and_posting_period_from_the_allocation_batch(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(958, 1958, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 101);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 101,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);
        app(DtrMinuteAllocationService::class)->allocateSalary(
            employee: $employee,
            from: '2026-09-01',
            to: '2026-09-15',
            minutes: 101,
            salaryPostId: (int) $salaryPost->id,
            creditYear: 2026,
            creditMonth: 9,
            creditCutoff: '2',
            postingToken: 'salary-history-endpoints',
        );

        $request = Request::create('/dtr-history', 'GET', [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
        ]);
        $dtrResponse = app(DtrRecordController::class)->latePostHistory($request);
        $dtrList = collect($dtrResponse->getData(true)['data']['list']);
        $dtrSalary = $dtrList->firstWhere('history_type', 'allocation');
        self::assertNotNull($dtrSalary);
        self::assertSame('Salary', $dtrSalary['remark']);
        self::assertSame('salary', $dtrSalary['allocation_mode']);
        self::assertNull($dtrSalary['bucket']);
        self::assertSame('2', (string) $dtrSalary['rtype']);

        $lateResponse = app(DtrLateRecordController::class)->latePostedList(Request::create('/late-history', 'GET', [
            'dtrid' => (string) $employee->dtrid,
            'year' => 2026,
        ]));
        $lateList = collect($lateResponse->getData(true)['data']['list']);
        $lateSalary = $lateList->firstWhere('history_type', 'allocation');
        self::assertNotNull($lateSalary);
        self::assertSame('Salary', $lateSalary['remark']);
        self::assertSame('salary', $lateSalary['allocation_mode']);
        self::assertNull($lateSalary['bucket']);
        self::assertSame('2', (string) $lateSalary['rtype']);
    }

    public function test_salary_batch_delete_uses_linked_source_period_when_history_uses_posting_period(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(959, 1959, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 101);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 101,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);
        app(DtrMinuteAllocationService::class)->allocateSalary(
            employee: $employee,
            from: '2026-09-01',
            to: '2026-09-15',
            minutes: 101,
            salaryPostId: (int) $salaryPost->id,
            creditYear: 2026,
            creditMonth: 9,
            creditCutoff: '2',
            postingToken: 'salary-delete-source-period',
        );
        DB::table('emlatededuc')->insert([
            'emid' => $employee->id,
            'emdtrid' => $employee->dtrid,
            'nolate' => 101,
            'paymon' => '09',
            'payyr' => '2026',
            'paytype' => 1,
            'paymonpost' => '09',
            'payyrpost' => '2026',
            'paytypepost' => 2,
            'payeeamt' => '161.85',
            'payroll' => 0,
            'deducid' => 0,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);
        $batch = (string) DB::table('dtr_minute_allocations')
            ->where('salary_post_id', $salaryPost->id)
            ->value('batch_fingerprint');

        $response = app(DtrLateRecordController::class)->deletePosted(Request::create('/late-delete', 'DELETE', [
            'id' => $salaryPost->id,
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'type' => 2,
            'crtype' => 1,
            'nolate' => 101,
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
            'batch_fingerprint' => $batch,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(0, DB::table('emlatededuc')->where('emdtrid', $employee->dtrid)->count());
        self::assertSame(1, DB::table('dtr_minute_allocations')->where('status', 'voided')->count());
        self::assertSame(0, LateRecordPost::query()->whereKey($salaryPost->id)->count());
    }

    public function test_salary_allocation_rejects_a_salary_post_from_another_employee_or_frame(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(29, 1129, 2, '2.000');
        $other = $this->employee(30, 1130, 2, '2.000');
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $other->dtrid,
            'nolate' => 40,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        try {
            app(DtrMinuteAllocationService::class)->allocateSalary(
                $employee,
                '2026-09-01',
                '2026-09-15',
                40,
                (int) $salaryPost->id,
                2026,
                9,
                '1',
                77,
                'wrong-owner-salary'
            );
            self::fail('A salary allocation must reject a source post owned by another employee.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('does not belong', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_minute_allocations')->count());
    }

    public function test_mixed_legacy_history_and_new_leave_allocation_preserves_the_exact_residual(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(27, 1127, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $recordId = $this->rawIncident($employee, '2026-09-10', 100);
        $row = $this->conversionRow($recordId, hash('sha256', 'mixed-legacy-new-leave'), 'vl');
        $row['employee_id'] = $employee->id;
        $row['employee_dtr_id'] = (string) $employee->dtrid;
        $row['source_date'] = '2026-09-10';
        $row['late_minutes'] = 30;
        $row['leave_units'] = '0.063';
        DB::table('dtr_leave_credit_conversions')->insert($row);
        LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 20,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        app(DtrMinuteAllocationService::class)->allocateLeave(
            $employee,
            '2026-09-01',
            '2026-09-15',
            25,
            'vl',
            2026,
            9,
            '1',
            77,
            'mixed-legacy-new-25'
        );

        $frame = app(DtrMinuteAllocationService::class)->frame($employee, '2026-09-01', '2026-09-15');

        self::assertSame(55, $frame['leave_allocated_minutes']);
        self::assertSame(20, $frame['salary_allocated_minutes']);
        self::assertSame(25, (int) DB::table('dtr_minute_allocations')->sum('allocated_minutes'));
        self::assertSame(25, $frame['remaining_unallocated_minutes']);
    }

    public function test_new_allocations_are_isolated_by_employee_and_base_date_frame(): void
    {
        $this->prepareControllerSourceSchema();
        $first = $this->employee(31, 1131, 2, '2.000');
        $second = $this->employee(32, 1132, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $first->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $this->rawIncident($first, '2026-09-10', 100);
        $this->rawIncident($first, '2026-09-20', 100);
        $this->rawIncident($second, '2026-09-10', 100);

        $allocations = app(DtrMinuteAllocationService::class);
        $allocations->allocateLeave($first, '2026-09-01', '2026-09-15', 40, 'vl', 2026, 9, '1', 77, 'isolation-40');

        self::assertSame(60, $allocations->frame($first, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);
        self::assertSame(100, $allocations->frame($first, '2026-09-16', '2026-09-30')['remaining_unallocated_minutes']);
        self::assertSame(100, $allocations->frame($second, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);
    }

    public function test_salary_to_leave_transition_voids_new_salary_allocations_and_restores_minutes_once(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(28, 1128, 2, '2.000');
        $this->rawIncident($employee, '2026-09-10', 100);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 40,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-10',
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);
        app(DtrMinuteAllocationService::class)->allocateSalary(
            $employee,
            '2026-09-01',
            '2026-09-15',
            40,
            (int) $salaryPost->id,
            2026,
            9,
            '1',
            77,
            'void-salary-40'
        );

        $this->conversions->clearSalaryPostingForLeaveCredit('1128', '09', '2026', '1', '2026-09-01', '2026-09-15');

        self::assertSame(0, DB::table('dtr_minute_allocations')->where('status', 'active')->count());
        self::assertSame(1, DB::table('dtr_minute_allocations')->where('status', 'voided')->count());
        self::assertSame(0, LateRecordPost::query()->where('id', $salaryPost->id)->count());
        self::assertSame(100, app(DtrMinuteAllocationService::class)
            ->frame($employee, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);
    }

    public function test_mode_transition_voids_new_allocations_and_restores_source_minutes_once(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(26, 1126, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $this->rawIncident($employee, '2026-09-10', 100);
        app(DtrMinuteAllocationService::class)->allocateLeave(
            $employee,
            '2026-09-01',
            '2026-09-15',
            40,
            'vl',
            2026,
            9,
            '1',
            77,
            'void-leave-40'
        );

        $this->conversions->clearLeaveCreditPostingForSalary('1126', '09', '2026', '1', '2026-09-01', '2026-09-15');

        self::assertSame(0, DB::table('dtr_minute_allocations')->where('status', 'active')->count());
        self::assertSame(1, DB::table('dtr_minute_allocations')->where('status', 'voided')->count());
        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('status', 'active')->count());
        self::assertSame(100, app(DtrMinuteAllocationService::class)
            ->frame($employee, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);
    }

    public function test_aggregate_leave_then_salary_allocates_oldest_first_without_double_charging(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(950, 1950, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $this->rawIncident($employee, '2026-09-10', 60);
        $this->rawIncident($employee, '2026-09-11', 60);

        $allocations = app(DtrMinuteAllocationService::class);
        $leave = $allocations->allocateLeave($employee, '2026-09-01', '2026-09-15', 75, 'vl', 2026, 9, '1');
        self::assertSame(75, $leave['allocated_minutes']);
        self::assertSame(2, DB::table('dtr_minute_allocations')->where('allocation_mode', 'leave_credit')->count());
        self::assertSame(60, (int) DB::table('dtr_minute_allocations')->where('dtr_record_id', 1)->sum('allocated_minutes'));
        self::assertSame(15, (int) DB::table('dtr_minute_allocations')->where('dtr_record_id', 2)->sum('allocated_minutes'));

        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 45,
            'nod' => 0,
            'nohr' => 0,
            'nomin' => 45,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-15',
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);
        $salary = $allocations->allocateSalary($employee, '2026-09-01', '2026-09-15', 45, (int) $salaryPost->id, 2026, 9, '1');
        self::assertSame(45, $salary['allocated_minutes']);
        self::assertSame(120, (int) DB::table('dtr_minute_allocations')->sum('allocated_minutes'));
        self::assertSame(0, (int) app(DtrMinuteAllocationService::class)
            ->frame($employee, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);

        $retry = $allocations->allocateLeave($employee, '2026-09-01', '2026-09-15', 75, 'vl', 2026, 9, '1');
        self::assertSame(75, $retry['allocated_minutes']);
        self::assertSame(2, DB::table('dtr_minute_allocations')->where('allocation_mode', 'leave_credit')->count());
    }

    public function test_aggregate_leave_credit_uses_pooled_bucket_order_and_falls_back_when_preferred_credit_is_exhausted(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(951, 1951, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'opening_vl' => '0.050',
            'opening_sl' => '2.000',
            'opening_sil' => '2.000',
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);
        $this->rawIncident($employee, '2026-09-10', 480);

        $result = app(DtrMinuteAllocationService::class)->allocateLeave(
            $employee,
            '2026-09-01',
            '2026-09-15',
            480,
            null,
            2026,
            9,
            '1',
            77,
            'pooled-vl-sl-fallback'
        );

        self::assertSame(480, $result['allocated_minutes']);
        self::assertSame(['vl', 'sl'], DB::table('dtr_minute_allocations')
            ->orderBy('id')
            ->pluck('bucket')
            ->all());
        self::assertSame([24, 456], DB::table('dtr_minute_allocations')
            ->orderBy('id')
            ->pluck('allocated_minutes')
            ->map(fn ($minutes): int => (int) $minutes)
            ->all());
        self::assertSame(1.000, (float) DB::table('dtr_leave_credit_conversions')->sum('leave_units'));
    }

    public function test_rowell_equivalent_pooled_preview_and_post_use_all_current_dtr_sources(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(960, 1960, 2, '9.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'opening_vl' => '8.000',
            'opening_sl' => '9.000',
            'opening_sil' => '9.000',
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => null,
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);
        $this->rawIncident($employee, '2026-09-15', 16);

        $allocations = app(DtrMinuteAllocationService::class);
        $conversionCountBefore = DB::table('dtr_leave_credit_conversions')->count();
        $allocationCountBefore = DB::table('dtr_minute_allocations')->count();
        $preview = $allocations->previewLeave($employee, '2026-09-01', '2026-09-15', 16, null, 2026);

        self::assertSame(26.0, (float) $preview['total_available_leave_credit']);
        self::assertSame(16, (int) $preview['requested_minutes']);
        self::assertSame(0.033, (float) $preview['leave_credit_to_use']);
        self::assertSame(25.967, (float) $preview['remaining_after_posting']);
        self::assertSame(0, (int) $preview['uncovered_minutes']);
        self::assertTrue((bool) $preview['can_post']);
        self::assertSame($conversionCountBefore, DB::table('dtr_leave_credit_conversions')->count());
        self::assertSame($allocationCountBefore, DB::table('dtr_minute_allocations')->count());

        $posted = $allocations->allocateLeave($employee, '2026-09-01', '2026-09-15', 16, null, 2026, 9, '1', 77, 'rowell-equivalent-16-minutes');
        self::assertSame(16, (int) $posted['allocated_minutes']);
        self::assertSame('0.033', (string) DB::table('dtr_leave_credit_conversions')->where('employee_id', $employee->id)->value('leave_units'));
        $after = app(\App\Services\Leave\LeaveCreditBalanceService::class)
            ->calculate($employee, 2026, '2026-09-15');
        self::assertSame(25.967, round(
            (float) $after['available_vl'] + (float) $after['available_sl'] + (float) $after['available_sil'],
            3,
        ));
    }

    public function test_two_leave_batches_group_by_user_operation_and_drive_frame_status(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(954, 1954, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'sl',
            'dtr_leave_credit_conversion_eligible_vl' => false,
            'dtr_leave_credit_conversion_eligible_sl' => true,
            'dtr_leave_credit_conversion_eligible_sil' => true,
        ]);

        foreach ([
            '2026-09-14' => 20,
            '2026-09-15' => 50,
            '2026-09-16' => 10,
            '2026-09-17' => 15,
            '2026-09-18' => 5,
            '2026-09-19' => 1,
            '2026-09-21' => 30,
            '2026-09-22' => 120,
            '2026-09-24' => 25,
            '2026-09-26' => 25,
        ] as $date => $minutes) {
            $this->rawIncident($employee, $date, $minutes);
        }

        $allocations = app(DtrMinuteAllocationService::class);
        $first = $allocations->allocateLeave($employee, '2026-09-13', '2026-09-28', 200, 'sl', 2026, 9, '2', 77, 'rowell-batch-200');
        $second = $allocations->allocateLeave($employee, '2026-09-13', '2026-09-28', 101, 'sil', 2026, 9, '2', 77, 'rowell-batch-101');

        self::assertSame(200, $first['allocated_minutes']);
        self::assertSame(101, $second['allocated_minutes']);
        self::assertSame(301, (int) DB::table('dtr_minute_allocations')->sum('allocated_minutes'));

        $history = $allocations->allocationHistory($employee, '2026-09-13', '2026-09-28', 2026, 9, '2');
        self::assertCount(2, $history);
        self::assertSame([200, 101], array_map(fn (array $row): int => $row['allocated_minutes'], $history));
        self::assertSame(['sl', 'sil'], array_map(fn (array $row): string => $row['bucket'], $history));
        self::assertSame(8, count($history[0]['source_breakdown']));
        self::assertSame(3, count($history[1]['source_breakdown']));
        self::assertSame(200, array_sum(array_map(fn (array $row): int => $row['allocated_minutes'], $history[0]['source_breakdown'])));
        self::assertSame(101, array_sum(array_map(fn (array $row): int => $row['allocated_minutes'], $history[1]['source_breakdown'])));

        $historyResponse = app(DtrRecordController::class)->latePostHistory(Request::create('/history', 'GET', [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => 2,
            'base_from' => '2026-09-13',
            'base_to' => '2026-09-28',
        ]));
        $historyPayload = json_decode($historyResponse->getContent(), true);
        self::assertSame(200, $historyResponse->getStatusCode());
        self::assertCount(2, $historyPayload['data']['list']);
        self::assertSame(['sl', 'sil'], array_column($historyPayload['data']['list'], 'bucket'));

        // DTR Record history is scoped by the selected source frame. The
        // posting cutoff is displayed as history data but must not hide a
        // current-frame batch posted under another cutoff.
        $frameHistoryResponse = app(DtrRecordController::class)->latePostHistory(Request::create('/history', 'GET', [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => 1,
            'base_from' => '2026-09-13',
            'base_to' => '2026-09-28',
        ]));
        $frameHistoryPayload = json_decode($frameHistoryResponse->getContent(), true);
        self::assertSame(200, $frameHistoryResponse->getStatusCode());
        self::assertCount(2, $frameHistoryPayload['data']['list']);
        self::assertSame(['sl', 'sil'], array_column($frameHistoryPayload['data']['list'], 'bucket'));

        $detailResponse = app(DtrRecordController::class)->dtrAll(Request::create('/detail', 'GET', [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => 2,
            'base_from' => '2026-09-13',
            'base_to' => '2026-09-28',
        ]));
        $detailPayload = json_decode($detailResponse->getContent(), true);
        self::assertSame(200, $detailResponse->getStatusCode());
        $detailRows = collect($detailPayload['data']['list']);
        $splitSource = $detailRows->firstWhere('dtrdate', '2026-09-22');
        self::assertNotNull($splitSource);
        self::assertSame('fully_allocated', $splitSource['allocation_status']);
        self::assertSame(120, (int) $splitSource['leave_allocated_minutes']);
        self::assertSame(0, (int) $splitSource['remaining_unallocated_minutes']);
        self::assertSame(['sl', 'sil'], collect($splitSource['leave_allocation_breakdown'])->pluck('bucket')->all());
        self::assertSame([69, 51], collect($splitSource['leave_allocation_breakdown'])->pluck('allocated_minutes')->all());

        $frame = $allocations->frame($employee, '2026-09-13', '2026-09-28');
        self::assertSame(301, $frame['total_eligible_minutes']);
        self::assertSame(301, $frame['leave_allocated_minutes']);
        self::assertSame(0, $frame['salary_allocated_minutes']);
        self::assertSame(0, $frame['remaining_unallocated_minutes']);
        self::assertSame('fully_allocated', $frame['allocation_status']);

        $allocations->voidForLeaveSourcePosts($history[1]['source_post_ids']);
        $partial = $allocations->frame($employee, '2026-09-13', '2026-09-28');
        self::assertSame(200, $partial['leave_allocated_minutes']);
        self::assertSame(101, $partial['remaining_unallocated_minutes']);
        self::assertSame('partially_posted', $partial['allocation_status']);

        $historyAfterVoid = $allocations->allocationHistory($employee, '2026-09-13', '2026-09-28', 2026, 9, '2');
        self::assertSame('active', $historyAfterVoid[0]['status']);
        self::assertSame('voided', $historyAfterVoid[1]['status']);
        self::assertCount(2, $historyAfterVoid);

        $allocations->voidForLeaveSourcePosts($historyAfterVoid[0]['source_post_ids']);
        $unposted = $allocations->frame($employee, '2026-09-13', '2026-09-28');
        self::assertSame(0, $unposted['leave_allocated_minutes']);
        self::assertSame(301, $unposted['remaining_unallocated_minutes']);
        self::assertSame('unposted', $unposted['allocation_status']);
    }

    public function test_aggregate_conversion_rounds_each_mixed_schedule_source_before_summing(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(951, 1951, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
        ]);
        $schedule = \Mockery::mock(EmployeeScheduleResolver::class);
        $schedule->shouldReceive('resolve')->andReturnUsing(static function ($employee, string $date): array {
            return [
                'is_rest_day' => false,
                'am_in' => '08:00:00',
                'am_out' => '12:00:00',
                'pm_in' => $date === '2026-09-11' ? '13:00:00' : '13:00:00',
                'pm_out' => $date === '2026-09-11' ? '15:00:00' : '17:00:00',
            ];
        });
        $this->app->instance(EmployeeScheduleResolver::class, $schedule);
        $this->rawIncident($employee, '2026-09-10', 60);
        $this->rawIncident($employee, '2026-09-11', 60);

        $result = app(DtrMinuteAllocationService::class)->allocateLeave($employee, '2026-09-01', '2026-09-15', 120, 'vl', 2026, 9, '1');
        self::assertSame(0.292, (float) DB::table('dtr_leave_credit_conversions')->sum('leave_units'));
        self::assertSame(120, $result['allocated_minutes']);
    }

    public function test_salary_can_be_allocated_before_leave_and_the_residual_is_still_available(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(953, 1953, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
        ]);
        $this->rawIncident($employee, '2026-09-12', 60);
        $salaryPost = LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 30,
            'nod' => 0,
            'nohr' => 0,
            'nomin' => 30,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => '2026-09-15',
            'basedatefr' => '2026-09-01',
            'basedateto' => '2026-09-15',
        ]);

        $allocations = app(DtrMinuteAllocationService::class);
        $allocations->allocateSalary($employee, '2026-09-01', '2026-09-15', 30, (int) $salaryPost->id, 2026, 9, '1');
        $leave = $allocations->allocateLeave($employee, '2026-09-01', '2026-09-15', 30, 'vl', 2026, 9, '1');

        self::assertSame(30, $leave['allocated_minutes']);
        self::assertSame(60, (int) DB::table('dtr_minute_allocations')->sum('allocated_minutes'));
        self::assertSame(0, (int) $allocations->frame($employee, '2026-09-01', '2026-09-15')['remaining_unallocated_minutes']);
    }

    public function test_both_dtr_http_aggregate_leave_paths_derive_356_minutes_and_742_units(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(952, 1952, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
        ]);
        $this->rawIncident($employee, '2026-09-10', 356);
        $payload = [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
            'post_month' => 9,
            'post_year' => 2026,
            'post_cutoff' => '1',
            'posting_mode' => 'leave_credit',
            'allocation_mode' => 'aggregate',
            'leave_credit_minutes' => 356,
            'bucket' => 'vl',
        ];
        $late = app(DtrLateRecordController::class)->latePostLeave(Request::create('/late', 'POST', $payload));
        self::assertSame(200, $late->getStatusCode());

        $this->rawIncident($employee, '2026-09-11', 356);
        $payload['posting_token'] = 'second-aggregate-post';
        $record = app(DtrRecordController::class)->latePostLeave(Request::create('/record', 'POST', array_merge($payload, [
            'leave_credit_minutes' => 356,
        ])));
        self::assertSame(200, $record->getStatusCode());
        self::assertSame(0.742, (float) DB::table('dtr_leave_credit_conversions')->where('source_date', '2026-09-10')->value('leave_units'));
        self::assertSame(0.742, (float) DB::table('dtr_leave_credit_conversions')->where('source_date', '2026-09-11')->value('leave_units'));
    }

    public function test_late_record_http_leave_credit_post_derives_source_minutes_and_ignores_zero_request_value(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(901, 1901, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        DB::table('laterecord')->insert([
            'emid' => $employee->dtrid,
            'nolate' => 356,
            'nod' => 0,
            'nohr' => 5,
            'nomin' => 56,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
        ]);
        $dtrRecordId = DB::table('dtrrec')->insertGetId([
            'emid' => $employee->dtrid,
            'dtrdate' => '2026-09-15',
        ]);
        DB::table('evaltime')->insert([
            'emdtrid' => $employee->dtrid,
            'ddate' => '2026-09-15',
            'nlateam' => 356,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
        ]);
        $this->app->instance(ActivityLogger::class, \Mockery::mock(ActivityLogger::class)->shouldIgnoreMissing());

        $response = app(DtrLateRecordController::class)->latePostLeave(Request::create('/test/dtr-late/post-leave', 'POST', [
            'dtrid' => (string) $employee->dtrid,
            'post_date' => '2026-09-15',
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'post_month' => 9,
            'post_year' => 2026,
            'post_cutoff' => '1',
            'posting_mode' => 'leave_credit',
            'bucket' => 'vl',
            'leave_credit_minutes' => 0,
            'source_date' => '2026-09-14',
            'dtr_record_id' => $dtrRecordId,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(356, (int) DB::table('laterecordpost')->value('nolate'));
        self::assertSame('0.742', (string) DB::table('dtr_leave_credit_conversions')->value('leave_units'));
        self::assertSame('2026-09-15', (string) DB::table('dtr_leave_credit_conversions')->value('source_date'));
    }

    public function test_dtr_record_http_leave_credit_post_uses_authoritative_period_minutes(): void
    {
        $this->prepareControllerSourceSchema();
        $employee = $this->employee(902, 1902, 2, '2.000');
        DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->update([
            'dtr_leave_credit_conversion_enabled' => true,
            'dtr_leave_credit_conversion_bucket' => 'vl',
            'dtr_leave_credit_conversion_eligible_vl' => true,
            'dtr_leave_credit_conversion_eligible_sl' => false,
            'dtr_leave_credit_conversion_eligible_sil' => false,
        ]);
        $dtrRecordId = DB::table('dtrrec')->insertGetId(['emid' => $employee->dtrid, 'dtrdate' => '2026-09-10']);
        DB::table('evaltime')->insert([
            'emdtrid' => $employee->dtrid,
            'ddate' => '2026-09-10',
            'nlateam' => 356,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
        ]);
        $this->app->instance(ActivityLogger::class, \Mockery::mock(ActivityLogger::class)->shouldIgnoreMissing());

        $response = app(DtrRecordController::class)->latePostLeave(Request::create('/test/dtr-record/post-leave', 'POST', [
            'dtrid' => (string) $employee->dtrid,
            'month' => 9,
            'year' => 2026,
            'cutoff' => '1',
            'base_from' => '2026-09-01',
            'base_to' => '2026-09-15',
            'post_date' => '2026-09-10',
            'post_month' => 9,
            'post_year' => 2026,
            'post_cutoff' => '1',
            'posting_mode' => 'leave_credit',
            'bucket' => 'vl',
            'leave_credit_minutes' => 0,
            'source_date' => '2026-09-11',
            'dtr_record_id' => $dtrRecordId,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(356, (int) DB::table('laterecordpost')->value('nolate'));
        self::assertSame('0.742', (string) DB::table('dtr_leave_credit_conversions')->value('leave_units'));
        self::assertSame('2026-09-10', (string) DB::table('dtr_leave_credit_conversions')->value('source_date'));
    }

    public function test_policy_driven_conversion_uses_canonical_746_over_480_units(): void
    {
        $employee = $this->employee(23, 1123, 2, '2.000');
        $source = $this->source($employee, 2026, '2026-09-17', 746);

        $posted = $this->conversions->post(
            $employee,
            $source,
            '2026-09-17',
            2026,
            9,
            '1',
            'sil',
            746,
            77
        );

        self::assertSame(480, $posted['scheduled_workday_minutes']);
        self::assertSame(1.554, $posted['leave_units']);
        self::assertSame(746, (int) $posted['conversion']->late_minutes);
        self::assertNotSame(0.713, $posted['leave_units']);
    }

    public function test_current_snapshot_dtr_policy_is_the_server_authority_for_the_posting_bucket(): void
    {
        Schema::table('leave_credit_year_snapshots', static function (Blueprint $table): void {
            $table->boolean('dtr_leave_credit_conversion_enabled')->default(false);
            $table->string('dtr_leave_credit_conversion_bucket', 3)->nullable();
        });

        $allowed = $this->employee(21, 1121, 2, '2.000');
        DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $allowed->id)
            ->update([
                'dtr_leave_credit_conversion_enabled' => true,
                'dtr_leave_credit_conversion_bucket' => 'sil',
            ]);

        try {
            $this->conversions->post(
                $allowed,
                $this->source($allowed, 2026, '2026-09-15'),
                '2026-09-15',
                2026,
                9,
                '1',
                'vl',
                60,
                77
            );
            self::fail('A client-selected bucket must not override the frozen snapshot bucket.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('restricted to the frozen SIL bucket', $exception->getMessage());
        }

        $posted = $this->conversions->post(
            $allowed,
            $this->source($allowed, 2026, '2026-09-16'),
            '2026-09-16',
            2026,
            9,
            '1',
            'sil',
            60,
            77
        );

        self::assertSame('sil', $posted['conversion']->bucket);
        self::assertSame(0.125, $posted['leave_units']);

        $disabled = $this->employee(22, 1122, 2, '2.000');
        try {
            $this->conversions->post(
                $disabled,
                $this->source($disabled, 2026, '2026-09-15'),
                '2026-09-15',
                2026,
                9,
                '1',
                'vl',
                60,
                77
            );
            self::fail('A disabled snapshot must not accept DTR Leave Credit conversion.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('conversion is disabled', strtolower($exception->getMessage()));
        }

        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_domain_bucket_matrix_allows_legacy_vl_sl_and_rejects_legacy_sil(): void
    {
        $legacyVl = $this->employee(11, 1111, 1, '0.000');
        $legacySl = $this->employee(12, 1112, 1, '0.000');
        $legacySil = $this->employee(13, 1113, 1, '0.000');

        $vl = $this->conversions->post($legacyVl, $this->source($legacyVl, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'vl', 60, 77);
        $sl = $this->conversions->post($legacySl, $this->source($legacySl, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'sl', 60, 77);

        self::assertSame('vl', $vl['conversion']->bucket);
        self::assertSame('sl', $sl['conversion']->bucket);
        self::assertSame(1, (int) $vl['conversion']->domain_version);
        self::assertSame(1, (int) $sl['conversion']->domain_version);

        try {
            $this->conversions->post($legacySil, $this->source($legacySil, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
            self::fail('SIL conversion must be rejected for a legacy domain year.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('sil-aware year', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('employee_id', $legacySil->id)->count());
    }

    public function test_uninitialized_employee_cannot_use_leave_credit_mode(): void
    {
        DB::table('employee')->insert([
            'id' => 14,
            'dtrid' => 1114,
            'ecode' => 'DTR14',
            'lname' => 'Employee14',
            'fname' => 'DTR',
            'entrydate' => '2020-01-01',
        ]);
        $employee = EmployeeModel::query()->findOrFail(14);

        try {
            $this->conversions->post($employee, $this->source($employee, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'vl', 60, 77);
            self::fail('An uninitialized employee/year must not use Leave Credit mode.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('exceeds the available balance', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_leave_credit_mode_uses_available_not_remaining(): void
    {
        $employee = $this->employee(15, 1115, 2, '2.000');
        DB::table('leavefile')->insert([
            'emid' => $employee->id,
            'modleave' => 6,
            'filingdate' => '2026-09-01',
            'dincfdate' => '2026-09-20',
            'silnoday' => '1.950',
            'leave_credit_bucket' => 'sil',
            'apprec' => 0,
            'hrrev' => 0,
        ]);

        $balance = app(\App\Services\Leave\LeaveCreditBalanceService::class)
            ->calculate($employee, 2026, '2026-09-15');
        self::assertSame(2.0, $balance['remaining_sil']);
        self::assertSame(0.05, $balance['available_sil']);

        try {
            $this->conversions->post($employee, $this->source($employee, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
            self::fail('Leave Credit mode must use Available rather than Remaining.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('exceeds the available balance', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_integer_thousandth_rounding_boundaries_are_deterministic(): void
    {
        self::assertSame(125, $this->conversions->minutesToUnits(60, 480));
        self::assertSame(1, $this->conversions->minutesToUnits(1, 2000));
        self::assertSame(0, $this->conversions->minutesToUnits(1, 2001));
        self::assertSame(0, $this->conversions->minutesToUnits(0, 480));
    }

    public function test_changed_post_revisions_void_the_previous_row_and_retain_reversal_link(): void
    {
        $employee = $this->employee(2, 1102, 2, '2.000');
        $source = $this->source($employee, 2026, '2026-09-15', 60);

        $first = $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
        $source->update(['nolate' => 120]);
        $source->refresh();
        $second = $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'vl', 120, 77);

        self::assertNotSame((int) $first['conversion']->id, (int) $second['conversion']->id);
        self::assertSame(2, DB::table('dtr_leave_credit_conversions')->count());
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('status', 'voided')->count());
        self::assertSame((int) $first['conversion']->id, (int) $second['conversion']->reversal_of_id);
        self::assertSame('vl', $second['conversion']->bucket);
        self::assertSame(0.250, $second['leave_units']);
    }

    public function test_historical_report_includes_only_the_active_normalized_sil_conversion(): void
    {
        $employee = $this->employee(10, 1110, 2, '2.000');
        $source = $this->source($employee, 2026, '2026-09-15', 60);

        $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
        $source->update(['nolate' => 120]);
        $source->refresh();
        $this->conversions->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 120, 77);

        $rows = app(LeaveReportDataService::class)->rows([
            'date_from' => '2026-09-01',
            'date_to' => '2026-09-30',
            'employee' => 'DTR10',
        ]);

        self::assertCount(1, $rows);
        self::assertSame(['2026-09-15'], $rows[0]['paid_leave']);
        self::assertSame(['2026-09-15'], $rows[0]['paid_leave_sil']);
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('status', 'active')->count());
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('status', 'voided')->count());
    }

    public function test_leave_credit_mode_refuses_rest_day_without_writing(): void
    {
        $schedule = \Mockery::mock(EmployeeScheduleResolver::class);
        $schedule->shouldReceive('resolve')->andReturn([
            'is_rest_day' => true,
            'am_in' => null,
            'am_out' => null,
            'pm_in' => null,
            'pm_out' => null,
        ]);
        $this->app->instance(EmployeeScheduleResolver::class, $schedule);
        $service = app(DtrLeaveCreditConversionService::class);
        $employee = $this->employee(3, 1103, 2, '2.000');
        $source = $this->source($employee, 2026, '2026-09-15');

        try {
            $service->post($employee, $source, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
            self::fail('A rest-day schedule must make Leave Credit mode unavailable.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('authoritative schedule', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_leave_credit_mode_refuses_missing_schedule_minutes_without_writing(): void
    {
        $schedule = \Mockery::mock(EmployeeScheduleResolver::class);
        $schedule->shouldReceive('resolve')->andReturn([
            'is_rest_day' => false,
            'am_in' => null,
            'am_out' => null,
            'pm_in' => null,
            'pm_out' => null,
        ]);
        $this->app->instance(EmployeeScheduleResolver::class, $schedule);
        $service = app(DtrLeaveCreditConversionService::class);
        $employee = $this->employee(16, 1116, 2, '2.000');

        try {
            $service->post($employee, $this->source($employee, 2026, '2026-09-15'), '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
            self::fail('Missing authoritative workday minutes must make Leave Credit mode unavailable.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('authoritative schedule', strtolower($exception->getMessage()));
        }

        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->count());
    }

    public function test_salary_to_leave_credit_transition_clears_unfinalized_salary_state(): void
    {
        $employee = $this->employee(6, 1106, 2, '2.000');
        $sourceDate = '2026-09-15';

        DB::table('emlatededuc')->insert([
            'emid' => $employee->id,
            'emdtrid' => $employee->dtrid,
            'nolate' => 60,
            'paymon' => '09',
            'payyr' => '2026',
            'paytype' => 1,
            'payroll' => 0,
            'basedatefr' => $sourceDate,
            'basedateto' => $sourceDate,
        ]);
        LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => 60,
            'recmon' => '09',
            'recyr' => '2026',
            'rtype' => 1,
            'crtype' => 1,
            'postdate' => $sourceDate,
            'postad' => 0,
            'postype' => 1,
            'basedatefr' => $sourceDate,
            'basedateto' => $sourceDate,
        ]);

        $this->conversions->clearSalaryPostingForLeaveCredit('1106', '09', '2026', '1', $sourceDate, $sourceDate);

        self::assertSame(0, DB::table('emlatededuc')->count());
        self::assertSame(0, LateRecordPost::query()->where('emid', $employee->dtrid)->where('crtype', 1)->count());
    }

    public function test_salary_transition_supports_the_real_emlatededuc_schema_without_an_id_column(): void
    {
        Schema::dropIfExists('emlatededuc');
        Schema::create('emlatededuc', static function (Blueprint $table): void {
            $table->integer('emid')->nullable();
            $table->integer('emdtrid')->nullable();
            $table->integer('nolate')->nullable();
            $table->string('paymon', 2)->nullable();
            $table->string('payyr', 4)->nullable();
            $table->integer('paytype')->nullable();
            $table->integer('payroll')->default(0);
            $table->date('basedatefr')->nullable();
            $table->date('basedateto')->nullable();
        });

        DB::table('emlatededuc')->insert([
            'emid' => 1,
            'emdtrid' => 1110,
            'nolate' => 60,
            'paymon' => '09',
            'payyr' => '2026',
            'paytype' => 1,
            'payroll' => 0,
            'basedatefr' => '2026-09-15',
            'basedateto' => '2026-09-15',
        ]);

        $this->conversions->clearSalaryPostingForLeaveCredit('1110', '09', '2026', '1', '2026-09-15', '2026-09-15');

        self::assertSame(0, DB::table('emlatededuc')->count());
    }

    public function test_leave_credit_to_salary_transition_voids_unfinalized_conversion_atomically(): void
    {
        $employee = $this->employee(7, 1107, 2, '2.000');
        $sourceDate = '2026-09-15';
        $source = $this->source($employee, 2026, $sourceDate);
        $source->update(['postad' => 0]);
        DB::table('leavecreditrec')->insert([
            'emdtrid' => $employee->dtrid,
            'recid' => $source->id,
            'typerec' => 5,
            'sickrec' => 0,
            'vacrec' => 0,
            'yrlv' => 2026,
            'postad' => 0,
        ]);
        $this->conversions->post($employee, $source, $sourceDate, 2026, 9, '1', 'sil', 60, 77);

        $this->conversions->clearLeaveCreditPostingForSalary('1107', '09', '2026', '1', $sourceDate, $sourceDate);

        self::assertSame(0, LateRecordPost::query()->where('id', $source->id)->count());
        self::assertSame(0, DB::table('leavecreditrec')->count());
        self::assertSame(0, DB::table('dtr_leave_credit_conversions')->where('status', 'active')->count());
        self::assertSame(1, DB::table('dtr_leave_credit_conversions')->where('status', 'voided')->count());
    }

    public function test_mode_transition_refuses_payroll_or_finalized_leave_state(): void
    {
        $payrollEmployee = $this->employee(8, 1108, 2, '2.000');
        $sourceDate = '2026-09-15';
        DB::table('emlatededuc')->insert([
            'emid' => $payrollEmployee->id,
            'emdtrid' => $payrollEmployee->dtrid,
            'paymon' => '09',
            'payyr' => '2026',
            'paytype' => 1,
            'payroll' => 1,
            'basedatefr' => $sourceDate,
            'basedateto' => $sourceDate,
        ]);

        try {
            $this->conversions->clearSalaryPostingForLeaveCredit('1108', '09', '2026', '1', $sourceDate, $sourceDate);
            self::fail('Payroll-used salary posting must block a mode transition.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('payroll', strtolower($exception->getMessage()));
        }

        $finalEmployee = $this->employee(9, 1109, 2, '2.000');
        $finalSource = $this->source($finalEmployee, 2026, $sourceDate);
        DB::table('leavecreditrec')->insert([
            'emdtrid' => $finalEmployee->dtrid,
            'recid' => $finalSource->id,
            'typerec' => 5,
            'sickrec' => 0,
            'vacrec' => 0,
            'yrlv' => 2026,
            'postad' => 1,
        ]);

        try {
            $this->conversions->clearLeaveCreditPostingForSalary('1109', '09', '2026', '1', $sourceDate, $sourceDate);
            self::fail('Finalized Leave Credit posting must block a mode transition.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('finalized', strtolower($exception->getMessage()));
        }
    }

    public function test_calculate_many_reads_normalized_conversions_in_one_batch_shape(): void
    {
        $first = $this->employee(4, 1104, 2, '2.000');
        $second = $this->employee(5, 1105, 2, '3.000');
        $firstSource = $this->source($first, 2026, '2026-09-15', 60);
        $secondSource = $this->source($second, 2026, '2026-09-15', 120);

        $this->conversions->post($first, $firstSource, '2026-09-15', 2026, 9, '1', 'sil', 60, 77);
        $this->conversions->post($second, $secondSource, '2026-09-15', 2026, 9, '1', 'sil', 120, 77);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $results = app(\App\Services\Leave\LeaveCreditBalanceService::class)
            ->calculateMany(collect([$first, $second]), 2026, '2026-09-15');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        self::assertSame(0.125, $results[$first->id]['consumed_sil']);
        self::assertSame(0.250, $results[$second->id]['consumed_sil']);
        // The compatibility bridge performs one optional schema probe for the
        // additive requested-funding ledger on legacy fixtures; reservation
        // loading remains set-based and bounded rather than per-employee.
        self::assertLessThanOrEqual(21, count($queries));
    }

    /** @return array<string, mixed> */
    private function conversionRow(int $sourceRecordId, string $fingerprint, ?string $bucket): array
    {
        return [
            'source_record_id' => $sourceRecordId,
            'employee_id' => 1,
            'employee_dtr_id' => '1101',
            'source_date' => '2026-09-15',
            'credit_year' => 2026,
            'credit_month' => 9,
            'credit_cutoff' => '1',
            'posting_mode' => 'leave_credit',
            'bucket' => $bucket,
            'late_minutes' => 60,
            'scheduled_workday_minutes' => 480,
            'leave_units' => '0.125',
            'domain_version' => 2,
            'snapshot_id' => 1,
            'actor_id' => 77,
            'status' => 'active',
            'reversal_of_id' => null,
            'posting_fingerprint' => $fingerprint,
            'voided_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function employee(int $id, int $dtrId, int $domainVersion, string $openingSil): EmployeeModel
    {
        DB::table('employee')->insert([
            'id' => $id,
            'dtrid' => $dtrId,
            'ecode' => 'DTR'.$id,
            'lname' => 'Employee'.$id,
            'fname' => 'DTR',
            'entrydate' => '2020-01-01',
        ]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $dtrId,
            'yrleave' => 2026,
            'vacleave' => '0.000',
            'sickleave' => '0.000',
            'silleave' => '0.000',
            'remvleave' => '0.000',
            'remsleave' => '0.000',
            'remsilleave' => '0.000',
            'montheffect' => 1,
        ]);
        DB::table('leave_credit_year_snapshots')->insert([
            'id' => $id,
            'emleaverec_id' => $creditId,
            'employee_id' => $id,
            'employee_dtr_id_snapshot' => $dtrId,
            'employee_code_snapshot' => 'DTR'.$id,
            'credit_year' => 2026,
            'policy_name_snapshot' => 'DTR test',
            'source' => 'policy',
            'domain_version' => $domainVersion,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '0.000',
            'sl_credit_amount' => '0.000',
            'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year',
            'resolved_effectivity_month' => 1,
            'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null,
            'calculated_annual_grant_sil' => null,
            'opening_vl' => '2.000',
            'opening_sl' => '2.000',
            'opening_sil' => $openingSil,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return EmployeeModel::query()->findOrFail($id);
    }

    private function source(EmployeeModel $employee, int $year, string $date, int $lateMinutes = 60): LateRecordPost
    {
        return LateRecordPost::query()->create([
            'emid' => $employee->dtrid,
            'nolate' => $lateMinutes,
            'nod' => 0,
            'nohr' => 1,
            'nomin' => 0,
            'recmon' => '09',
            'recyr' => (string) $year,
            'rtype' => 1,
            'crtype' => 2,
            'postdate' => $date,
            'postad' => 1,
            'postype' => 2,
            'basedatefr' => $date,
            'basedateto' => $date,
        ]);
    }

    private function rawIncident(EmployeeModel $employee, string $date, int $lateMinutes): int
    {
        $id = DB::table('dtrrec')->insertGetId([
            'emid' => $employee->dtrid,
            'dtrdate' => $date,
        ]);
        DB::table('evaltime')->insert([
            'emdtrid' => $employee->dtrid,
            'ddate' => $date,
            'nlateam' => $lateMinutes,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
        ]);
        return (int) $id;
    }

    private function prepareControllerSourceSchema(): void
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
        Schema::create('laterecord', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('nolate')->default(0);
            $table->integer('nod')->default(0);
            $table->integer('nohr')->default(0);
            $table->integer('nomin')->default(0);
            $table->string('recmon', 2)->nullable();
            $table->string('recyr', 4)->nullable();
            $table->integer('rtype')->nullable();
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
        Schema::table('leave_credit_year_snapshots', static function (Blueprint $table): void {
            $table->boolean('dtr_leave_credit_conversion_enabled')->default(false);
            $table->string('dtr_leave_credit_conversion_bucket', 3)->nullable();
            $table->boolean('dtr_leave_credit_conversion_eligible_vl')->nullable();
            $table->boolean('dtr_leave_credit_conversion_eligible_sl')->nullable();
            $table->boolean('dtr_leave_credit_conversion_eligible_sil')->nullable();
        });
    }

    private function createSchema(): void
    {
        Schema::create('employee', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('dtrid')->nullable();
            $table->string('ecode')->nullable();
            $table->string('lname')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->date('entrydate')->nullable();
            $table->integer('branch')->nullable();
            $table->integer('dept')->nullable();
        });
        Schema::create('combranch', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('comoffice', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('emleaverec', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('yrleave');
            foreach (['vacleave', 'sickleave', 'silleave', 'remvleave', 'remsleave', 'remsilleave'] as $column) {
                $table->decimal($column, 11, 3)->default(0);
            }
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leave_credit_year_snapshots', static function (Blueprint $table): void {
            $table->id();
            $table->integer('emleaverec_id');
            $table->integer('employee_id');
            $table->integer('employee_dtr_id_snapshot')->nullable();
            $table->string('employee_code_snapshot', 20)->nullable();
            $table->unsignedSmallInteger('credit_year');
            $table->string('policy_name_snapshot', 100);
            $table->string('source', 24);
            $table->unsignedTinyInteger('domain_version')->default(1);
            $table->string('accrual_method', 24);
            $table->decimal('vl_credit_amount', 11, 3);
            $table->decimal('sl_credit_amount', 11, 3);
            $table->decimal('sil_credit_amount', 11, 3);
            $table->string('effectivity_basis', 24);
            $table->unsignedTinyInteger('resolved_effectivity_month');
            $table->decimal('calculated_annual_grant_vl', 11, 3)->nullable();
            $table->decimal('calculated_annual_grant_sl', 11, 3)->nullable();
            $table->decimal('calculated_annual_grant_sil', 11, 3)->nullable();
            $table->decimal('opening_vl', 11, 3);
            $table->decimal('opening_sl', 11, 3);
            $table->decimal('opening_sil', 11, 3);
            $table->timestamps();
        });
        Schema::create('leavefile', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid');
            $table->integer('modleave')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->decimal('vlnoday', 10, 3)->nullable()->default(0);
            $table->decimal('slnoday', 10, 3)->nullable()->default(0);
            $table->decimal('silnoday', 10, 3)->nullable()->default(0);
            $table->decimal('remvlnoday', 11, 3)->nullable()->default(0);
            $table->decimal('remslnoday', 11, 3)->nullable()->default(0);
            $table->decimal('remsilnoday', 11, 3)->nullable()->default(0);
            $table->string('leave_credit_bucket', 3)->nullable();
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
        });
        Schema::create('leaveconsume', static function (Blueprint $table): void {
            $table->increments('int');
            $table->integer('leavefile')->nullable();
            $table->integer('emid');
            $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->nullable()->default(0);
            $table->decimal('sl', 11, 3)->nullable()->default(0);
            $table->decimal('sil', 11, 3)->nullable()->default(0);
        });
        Schema::create('leavecreditrec', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emdtrid');
            $table->integer('recid');
            $table->integer('typerec');
            $table->decimal('sickrec', 11, 3)->default(0);
            $table->decimal('vacrec', 11, 3)->default(0);
            $table->integer('yrlv');
            $table->integer('postad')->default(0);
        });
        Schema::create('emlatededuc', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('emid')->nullable();
            $table->integer('emdtrid')->nullable();
            $table->integer('nolate')->nullable();
            $table->integer('crday')->nullable();
            $table->integer('crhr')->nullable();
            $table->integer('crmn')->nullable();
            $table->decimal('crsalday', 11, 2)->nullable();
            $table->decimal('crsalhr', 11, 2)->nullable();
            $table->decimal('crsalmn', 11, 2)->nullable();
            $table->string('paymon', 2)->nullable();
            $table->string('payyr', 4)->nullable();
            $table->integer('paytype')->nullable();
            $table->string('paymonpost', 2)->nullable();
            $table->string('payyrpost', 4)->nullable();
            $table->integer('paytypepost')->nullable();
            $table->decimal('payeeamt', 11, 2)->nullable();
            $table->integer('payroll')->default(0);
            $table->integer('deducid')->nullable();
            $table->integer('postad')->default(0);
            $table->date('basedatefr')->nullable();
            $table->date('basedateto')->nullable();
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
    }
}
