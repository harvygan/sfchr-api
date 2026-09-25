<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveCreditMonetizationService;
use App\Services\Leave\LeaveCreditPolicyManagementService;
use App\Support\Leave\LeaveMonetizationClassification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditMonetizationTest extends AuthorizationContextTestCase
{
    private LeaveCreditBalanceService $balances;
    private LeaveCreditMonetizationService $monetization;
    private UserModel $actor;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave-credit monetization tests require disposable MariaDB.');
        }

        CarbonImmutable::setTestNow('2026-09-14 10:00:00');
        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('dtrid')->nullable();
            $table->string('entrydate', 32)->nullable();
        });

        $this->createLeaveSchema();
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
            '2026_09_16_000001_add_leave_credit_monetization_policy_fields.php',
            '2026_09_16_000002_add_leave_credit_monetization_snapshot_fields.php',
            '2026_09_16_000003_create_leave_credit_monetizations_table.php',
            '2026_09_16_000004_add_leave_credit_monetization_to_payrelease.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        app(AuthorizationContextReadinessService::class)->forgetCached();
        $this->actor = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'monetization-actor');
        $this->balances = app(LeaveCreditBalanceService::class);
        $this->monetization = app(LeaveCreditMonetizationService::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_cutoff_monetizes_available_not_remaining_and_is_idempotent(): void
    {
        $employee = $this->makeEmployee(701, 1701, 500.00);
        $policy = $this->policy(1, true, 1, ['vl' => true]);
        $this->snapshot($employee, $policy, [
            'opening_vl' => '3.000',
            'monetization_eligible_vl' => true,
        ]);
        $this->reservation($employee, '1.000');

        $beforeCutoff = $this->monetization->forPayroll($employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-14', $this->actor->id, 'before');
        self::assertCount(0, $beforeCutoff);

        $events = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'first-run');
        self::assertCount(1, $events);
        self::assertSame(2.0, (float) $events->first()->monetized_units);
        self::assertSame(2.0, (float) $events->first()->available_units);
        self::assertSame(1000.0, (float) $events->first()->monetized_value);
        self::assertSame(1, (int) $events->first()->classification);
        self::assertTrue((bool) $events->first()->is_taxable);
        self::assertTrue((bool) $events->first()->is_contribution_bearing);

        $again = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'regenerated');
        self::assertCount(1, $again);
        self::assertSame($events->first()->id, $again->first()->id);
        self::assertSame(1, DB::table('leave_credit_monetizations')->where('event_key', $events->first()->event_key)->count());

        $balance = $this->balances->calculate($employee, 2026, '2026-09-15');
        self::assertSame(1.0, $balance['remaining_vl']);
        self::assertSame(0.0, $balance['available_vl']);
        self::assertSame(2.0, $balance['monetized_vl']);
    }

    public function test_annual_cutoff_has_one_owner_and_later_payroll_does_not_create_a_second_event(): void
    {
        $employee = $this->makeEmployee(710, 1710, 500.00);
        $policy = $this->policy(30, true, 15, ['vl' => true]);
        $this->snapshot($employee, $policy, [
            'opening_vl' => '1.000',
            'monetization_eligible_vl' => true,
        ]);

        self::assertCount(0, $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-14', $this->actor->id, 'before-annual-cutoff'
        ));

        $owner = $this->monetization->forPayroll(
            $employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'annual-cutoff-owner'
        )->sole();

        self::assertCount(0, $this->monetization->forPayroll(
            $employee, 10, 2026, 1, 'cutoff', '2026-09-16', '2026-10-15', $this->actor->id, 'later-payroll'
        ));
        self::assertSame(1, DB::table('leave_credit_monetizations')->where('employee_id', $employee->id)->count());
        self::assertSame('2026-09-15 00:00:00', (string) $owner->cutoff_date);
    }

    public function test_future_approved_reservation_reduces_annual_cutoff_available(): void
    {
        $employee = $this->makeEmployee(711, 1711, 500.00);
        $policy = $this->policy(31, true, 15, ['vl' => true]);
        $this->snapshot($employee, $policy, [
            'opening_vl' => '3.000',
            'monetization_eligible_vl' => true,
        ]);
        DB::table('leavefile')->insert([
            'emid' => $employee->id,
            'emdtrid' => $employee->dtrid,
            'filingdate' => '2026-09-01',
            'dincfdate' => '2026-10-01',
            'modleave' => 1,
            'vlnoday' => '1.000',
            'slnoday' => '0.000',
            'silnoday' => '0.000',
            'remvlnoday' => '0.000',
            'remslnoday' => '0.000',
            'remsilnoday' => '0.000',
            'apprec' => 1,
            'hrrev' => 1,
        ]);

        $event = $this->monetization->forPayroll(
            $employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'future-approved-reservation'
        )->sole();

        self::assertSame(2.0, (float) $event->available_units);
        self::assertSame(2.0, (float) $event->monetized_units);
    }

    public function test_zero_available_evaluation_is_frozen_and_later_balance_does_not_create_an_event(): void
    {
        $employee = $this->makeEmployee(702, 1702, 500.00);
        $policy = $this->policy(2, true, 2, ['vl' => true]);
        $this->snapshot($employee, $policy, ['opening_vl' => '0.000', 'monetization_eligible_vl' => true]);

        $first = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'zero-run');
        self::assertCount(1, $first);
        self::assertSame(1, DB::table('leave_credit_monetizations')->where('employee_id', $employee->id)->count());
        self::assertSame(0.0, (float) DB::table('leave_credit_monetizations')->where('employee_id', $employee->id)->value('monetized_units'));

        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->value('id'),
            'effective_date' => '2026-09-15',
            'vl_amount' => '1.000',
            'sl_amount' => '0.000',
            'sil_amount' => '0.000',
            'reason' => 'After cutoff freeze',
            'created_by' => $this->actor->id,
            'created_at' => now(),
        ]);

        $second = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'later-run');
        self::assertCount(0, $second);
        self::assertSame(1, DB::table('leave_credit_monetizations')->where('employee_id', $employee->id)->count());
    }

    public function test_reversal_restores_leave_credit_once_and_original_event_stays_immutable(): void
    {
        $employee = $this->makeEmployee(703, 1703, 500.00);
        $policy = $this->policy(3, true, 3, ['sl' => true], 2);
        $this->snapshot($employee, $policy, ['opening_sl' => '2.000', 'monetization_eligible_sl' => true]);
        $event = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'reverse-run')->firstOrFail();

        self::assertSame(0.0, (float) $this->balances->calculate($employee, 2026, '2026-09-15')['remaining_sl']);
        $reversal = $this->monetization->reverse((int) $event->id, $this->actor->id, 'Correction');
        self::assertSame(-2.0, (float) $reversal->monetized_units);
        self::assertSame(2, DB::table('leave_credit_monetizations')->where('employee_id', $employee->id)->count());
        self::assertSame(0.0, (float) $this->balances->calculate($employee, 2026, '2026-09-15')['consumed_sl']);

        self::expectException(RuntimeException::class);
        $this->monetization->reverse((int) $event->id, $this->actor->id, 'Duplicate');
    }

    public function test_monetization_migration_down_refuses_to_remove_ledger_history(): void
    {
        $employee = $this->makeEmployee(704, 1704, 500.00);
        $policy = $this->policy(4, true, 4, ['sil' => true], 4);
        $this->snapshot($employee, $policy, ['opening_sil' => '1.000', 'monetization_eligible_sil' => true]);
        $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'down-guard');

        self::expectException(RuntimeException::class);
        (require database_path('migrations/2026_09_16_000003_create_leave_credit_monetizations_table.php'))->down();
    }

    public function test_monetization_schema_has_a_frozen_exactly_once_identity(): void
    {
        self::assertTrue(Schema::hasTable('leave_credit_monetizations'));
        foreach ([
            'employee_id', 'snapshot_id', 'policy_id', 'credit_year', 'cutoff_date', 'bucket',
            'available_units', 'monetized_units', 'daily_salary', 'monetized_value',
            'classification', 'is_taxable', 'is_contribution_bearing', 'payroll_run_key',
            'status', 'source', 'reversal_of_id', 'actor_id', 'event_key', 'fingerprint',
        ] as $column) {
            self::assertTrue(Schema::hasColumn('leave_credit_monetizations', $column), $column);
        }

        self::assertSame(1, DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'leave_credit_monetizations')
            ->where('INDEX_NAME', 'lcm_event_key_uq')
            ->where('NON_UNIQUE', 0)
            ->count());
        self::assertSame(1, DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'leave_credit_monetizations')
            ->where('CONSTRAINT_NAME', 'lcm_bucket_chk')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count());
    }

    public function test_monetization_bucket_check_accepts_only_lowercase_canonical_values(): void
    {
        $employee = $this->makeEmployee(705, 1705, 500.00);
        $policy = $this->policy(5, true, 15, ['vl' => true]);
        $snapshotId = $this->snapshot($employee, $policy, ['monetization_eligible_vl' => true]);

        foreach (['vl', 'sl', 'sil'] as $index => $bucket) {
            DB::table('leave_credit_monetizations')->insert([
                'employee_id' => $employee->id,
                'snapshot_id' => $snapshotId,
                'policy_id' => $policy,
                'credit_year' => 2026,
                'cutoff_date' => '2026-09-15',
                'bucket' => $bucket,
                'available_units' => '0.000',
                'monetized_units' => '0.000',
                'daily_salary' => '500.00',
                'monetized_value' => '0.00',
                'classification' => 1,
                'is_taxable' => true,
                'is_contribution_bearing' => true,
                'status' => 'active',
                'source' => 'cutoff',
                'event_key' => hash('sha256', 'bucket-'.$bucket),
                'fingerprint' => hash('sha256', 'fingerprint-'.$bucket),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::assertSame($bucket, DB::table('leave_credit_monetizations')->where('bucket', $bucket)->value('bucket'));
        }

        foreach (['VL', 'SL', 'SIL', 'forced', '', 'abc'] as $invalid) {
            try {
                DB::table('leave_credit_monetizations')->insert([
                    'employee_id' => $employee->id,
                    'snapshot_id' => $snapshotId,
                    'policy_id' => $policy,
                    'credit_year' => 2026,
                    'cutoff_date' => '2026-09-15',
                    'bucket' => $invalid,
                    'available_units' => '0.000',
                    'monetized_units' => '0.000',
                    'daily_salary' => '500.00',
                    'monetized_value' => '0.00',
                    'classification' => 1,
                    'is_taxable' => true,
                    'is_contribution_bearing' => true,
                    'status' => 'active',
                    'source' => 'cutoff',
                    'event_key' => hash('sha256', 'invalid-bucket-'.$invalid),
                    'fingerprint' => hash('sha256', 'invalid-fingerprint-'.$invalid),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                self::fail('The ledger accepted invalid bucket ['.$invalid.'].');
            } catch (QueryException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_all_four_classifications_freeze_independent_payroll_dimensions(): void
    {
        $expected = [
            1 => [true, true],
            2 => [true, false],
            3 => [false, false],
            4 => [false, true],
        ];

        foreach ($expected as $classification => [$taxable, $contributionBearing]) {
            $employee = $this->makeEmployee(720 + $classification, 1720 + $classification, 500.00);
            $policy = $this->policy(20 + $classification, true, 15, ['vl' => true], $classification);
            $this->snapshot($employee, $policy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true, 'monetization_classification' => $classification]);

            $event = $this->monetization->forPayroll($employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'classification-'.$classification)->firstOrFail();
            self::assertSame($classification, (int) $event->classification);
            self::assertSame($taxable, (bool) $event->is_taxable);
            self::assertSame($contributionBearing, (bool) $event->is_contribution_bearing);
        }
    }

    public function test_all_four_classifications_change_payroll_gross_taxable_and_contribution_bases_independently(): void
    {
        foreach (['bankacc', 'lname', 'mname', 'employee_type', 'work_category'] as $column) {
            if (! Schema::hasColumn('employee', $column)) {
                Schema::table('employee', fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
        foreach (['branch', 'dept', 'emrem'] as $column) {
            if (! Schema::hasColumn('employee', $column)) {
                Schema::table('employee', fn (Blueprint $table) => $table->integer($column)->nullable()->default($column === 'emrem' ? 1 : null));
            }
        }
        foreach (['sgamount' => 1000, 'sghalf' => 500] as $column => $value) {
            if (! Schema::hasColumn('salarygrade', $column)) {
                Schema::table('salarygrade', fn (Blueprint $table) => $table->decimal($column, 12, 2)->default(0));
            }
        }
        foreach (['emstat', 'ohs'] as $column) {
            if (! Schema::hasColumn('emsalary', $column)) {
                Schema::table('emsalary', fn (Blueprint $table) => $table->integer($column)->default(0));
            }
        }
        if (! Schema::hasColumn('emsalary', 'salary')) {
            Schema::table('emsalary', fn (Blueprint $table) => $table->decimal('salary', 12, 2)->default(0));
        }
        if (! Schema::hasTable('paycontribreak')) {
            Schema::create('paycontribreak', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('payid');
                $table->integer('paytype');
                $table->decimal('amount', 12, 2)->default(0);
                $table->integer('lmnth');
                $table->integer('lyr');
                $table->integer('emid');
                $table->integer('payprd');
            });
        }
        if (! Schema::hasTable('employee_account_charges')) {
            Schema::create('employee_account_charges', function (Blueprint $table): void {
                $table->increments('id');
            });
        }
        foreach (['employee_id', 'deduction_id'] as $column) {
            if (! Schema::hasColumn('employee_account_charges', $column)) {
                Schema::table('employee_account_charges', fn (Blueprint $table) => $table->integer($column)->nullable());
            }
        }
        if (! Schema::hasColumn('employee_account_charges', 'authorized_for_deduction')) {
            Schema::table('employee_account_charges', fn (Blueprint $table) => $table->boolean('authorized_for_deduction')->default(false));
        }
        if (! Schema::hasColumn('employee_account_charges', 'remaining_balance')) {
            Schema::table('employee_account_charges', fn (Blueprint $table) => $table->decimal('remaining_balance', 12, 2)->default(0));
        }
        foreach (['status', 'source_type', 'schedule_mode'] as $column) {
            if (! Schema::hasColumn('employee_account_charges', $column)) {
                Schema::table('employee_account_charges', fn (Blueprint $table) => $table->string($column, 40)->nullable());
            }
        }
        if (! Schema::hasColumn('employee_account_charges', 'approved_at')) {
            Schema::table('employee_account_charges', fn (Blueprint $table) => $table->timestamp('approved_at')->nullable());
        }
        if (! Schema::hasTable('employee_account_charge_schedules')) {
            Schema::create('employee_account_charge_schedules', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('employee_account_charge_id');
            });
        }
        if (! Schema::hasTable('employee_account_charge_deductions')) {
            Schema::create('employee_account_charge_deductions', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('employee_account_charge_id');
                $table->integer('employee_account_charge_schedule_id')->nullable();
                $table->integer('employee_id');
                $table->integer('payroll_month');
                $table->integer('payroll_year');
                $table->integer('payroll_period');
                $table->string('status', 30)->default('posted');
                $table->decimal('amount', 12, 2)->default(0);
                $table->timestamp('reversed_at')->nullable();
            });
        }
        if (! Schema::hasTable('employee_retention_transactions')) {
            Schema::create('employee_retention_transactions', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('employee_id');
                $table->integer('retention_setting_id')->nullable();
                $table->integer('employee_retention_schedule_id')->nullable();
                $table->integer('withdrawal_request_id')->nullable();
                $table->integer('payroll_month')->nullable();
                $table->integer('payroll_year')->nullable();
                $table->integer('payroll_period')->nullable();
                $table->string('payroll_coverage_type', 30)->nullable();
                $table->date('payroll_coverage_from')->nullable();
                $table->date('payroll_coverage_to')->nullable();
                $table->string('transaction_type', 30);
                $table->decimal('amount', 12, 2)->default(0);
                $table->decimal('running_balance', 12, 2)->default(0);
                $table->text('remarks')->nullable();
                $table->string('source_type', 40)->nullable();
                $table->string('reference_no', 180)->nullable();
                $table->string('payroll_run_key', 180)->nullable();
                $table->integer('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('payroll_deduction_arrears')) {
            Schema::create('payroll_deduction_arrears', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('employee_id');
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
        }
        if (! Schema::hasTable('payroll_deduction_arrear_resolutions')) {
            Schema::create('payroll_deduction_arrear_resolutions', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('payroll_deduction_arrear_id');
                $table->string('payroll_run_key', 180);
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('status', 20)->default('applied');
                $table->timestamp('reversed_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('deduction')) {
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
        }
        foreach (['payroll_coverage_type'] as $column) {
            if (! Schema::hasColumn('payrelease', $column)) {
                Schema::table('payrelease', fn (Blueprint $table) => $table->string($column, 30)->nullable());
            }
        }
        foreach (['payroll_coverage_from', 'payroll_coverage_to'] as $column) {
            if (! Schema::hasColumn('payrelease', $column)) {
                Schema::table('payrelease', fn (Blueprint $table) => $table->date($column)->nullable());
            }
        }

        $expected = [
            1 => ['taxable' => true, 'contribution' => true],
            2 => ['taxable' => true, 'contribution' => false],
            3 => ['taxable' => false, 'contribution' => false],
            4 => ['taxable' => false, 'contribution' => true],
        ];

        foreach ($expected as $classification => $dimensions) {
            $employee = $this->makeEmployee(760 + $classification, 1760 + $classification, 500.00);
            if (Schema::hasColumn('employee', 'employee_type')) {
                DB::table('employee')->where('id', $employee->id)->update(['employee_type' => 'key_personnel']);
            }
            $salaryId = (int) DB::table('emsalary')->where('emid', $employee->id)->value('salid');
            DB::table('salarygrade')->where('id', $salaryId)->update(['sgamount' => 1000, 'sghalf' => 500]);

            $policy = $this->policy(60 + $classification, true, 15, ['vl' => true], $classification);
            $this->snapshot($employee, $policy, [
                'opening_vl' => '1.000',
                'monetization_eligible_vl' => true,
                'monetization_classification' => $classification,
            ]);

            app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
                'month' => 9,
                'year' => 2026,
                'cutoff' => 1,
                'employee_id' => $employee->id,
                'on_hold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ]);

            $rows = DB::table('payrelease')
                ->where('emid', $employee->id)
                ->where('lmnth', 9)
                ->where('lyr', 2026)
                ->where('payprd', 1)
                ->get();
            $gross = round((float) $rows->whereIn('paytype', [1, 2, 3])->sum('eeamt'), 2);
            $taxableBase = round((float) $rows->whereIn('paytype', [1, 2])->sum('eeamt'), 2);
            $net = round(
                $gross - (float) $rows->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'),
                2
            );
            $contributionBase = round((float) DB::table('paycontribreak')
                ->where('emid', $employee->id)
                ->where('lmnth', 9)
                ->where('lyr', 2026)
                ->where('payprd', 1)
                ->sum('amount'), 2);
            $monetizationRow = $rows->first(fn (object $row): bool => (int) ($row->leave_credit_monetization_id ?? 0) > 0);

            self::assertNotNull($monetizationRow);
            self::assertSame(500.0, (float) $monetizationRow->eeamt);
            self::assertSame($dimensions['taxable'] ? 2 : 3, (int) $monetizationRow->paytype);
            self::assertSame(1000.0, $gross);
            self::assertSame($dimensions['taxable'] ? 1000.0 : 500.0, $taxableBase);
            self::assertSame($dimensions['contribution'] ? 1000.0 : 500.0, $contributionBase);
            self::assertSame(1000.0, $net);
        }
    }

    public function test_multiple_eligible_buckets_are_evaluated_independently(): void
    {
        $employee = $this->makeEmployee(706, 1706, 500.00);
        $policy = $this->policy(26, true, 15, ['vl' => true, 'sl' => true, 'sil' => true]);
        $this->snapshot($employee, $policy, [
            'opening_vl' => '1.000',
            'opening_sl' => '2.000',
            'opening_sil' => '3.000',
            'monetization_eligible_vl' => true,
            'monetization_eligible_sl' => true,
            'monetization_eligible_sil' => true,
        ]);

        $events = $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'multi-bucket'
        );

        self::assertSame(['vl', 'sl', 'sil'], $events->pluck('bucket')->all());
        self::assertSame([1.0, 2.0, 3.0], $events->pluck('monetized_units')->map(fn ($value) => (float) $value)->all());
        self::assertSame([500.0, 1000.0, 1500.0], $events->pluck('monetized_value')->map(fn ($value) => (float) $value)->all());
    }

    public function test_frozen_event_ignores_later_salary_and_policy_changes(): void
    {
        $employee = $this->makeEmployee(707, 1707, 500.00);
        $policy = $this->policy(27, true, 15, ['vl' => true], 1);
        $this->snapshot($employee, $policy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true]);
        $first = $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'frozen-event'
        )->sole();

        DB::table('salarygrade')->where('id', DB::table('emsalary')->where('emid', $employee->id)->value('salid'))->update(['dayamt' => 900]);
        DB::table('leave_credit_policies')->where('id', $policy)->update(['monetization_classification' => 4]);
        $again = $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'regenerated-after-change'
        )->sole();

        self::assertSame((int) $first->id, (int) $again->id);
        self::assertSame(500.0, (float) $again->daily_salary);
        self::assertSame(500.0, (float) $again->monetized_value);
        self::assertSame(1, (int) $again->classification);
    }

    public function test_finalized_payroll_blocks_monetization_reversal(): void
    {
        $employee = $this->makeEmployee(708, 1708, 500.00);
        $policy = $this->policy(28, true, 15, ['vl' => true]);
        $this->snapshot($employee, $policy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true]);
        $event = $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'finalized-guard'
        )->sole();

        DB::table('payrelease')->insert([
            'emid' => $employee->id,
            'payid' => 0,
            'lmnth' => 9,
            'lyr' => 2026,
            'payprd' => 1,
            'paytype' => 2,
            'eeamt' => 500,
            'eramt' => 0,
            'payrel' => 1,
            'onhold' => 0,
            'leave_credit_monetization_id' => $event->id,
        ]);

        self::expectException(RuntimeException::class);
        $this->monetization->reverse((int) $event->id, $this->actor->id, 'Finalized payroll');
    }

    public function test_monetization_history_reversal_is_user_operable_authorized_and_once_only(): void
    {
        $role = Role::create(['name' => 'Monetization history adjuster', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo([
            $this->permission('report leave credit individual', Permission::CONTEXT_ADMIN),
            $this->permission('adjust leave credits', Permission::CONTEXT_ADMIN),
        ]);
        $this->actor->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $employee = $this->makeEmployee(730, 1730, 500.00);
        $policy = $this->policy(40, true, 15, ['vl' => true], 4);
        $this->snapshot($employee, $policy, ['opening_vl' => '1.250', 'monetization_eligible_vl' => true, 'monetization_classification' => 4]);
        $event = $this->monetization->forPayroll(
            $employee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'history-ui'
        )->sole();

        $this->actingAs($this->actor)
            ->getJson(route('report.LeaveCredit.monetization-history.list'))
            ->assertOk()
            ->assertJsonPath('data.0.can_reverse', true)
            ->assertJsonPath('data.0.bucket', 'VL')
            ->assertJsonPath('data.0.classification', 4);

        $originalBefore = DB::table('leave_credit_monetizations')->where('id', $event->id)->first();
        $this->actingAs($this->actor)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $event->id]), ['reason' => 'Correct payroll event'])
            ->assertCreated()
            ->assertJsonPath('data.reversal_of_id', (int) $event->id);

        $originalAfter = DB::table('leave_credit_monetizations')->where('id', $event->id)->first();
        self::assertSame((array) $originalBefore, (array) $originalAfter);
        $reversal = DB::table('leave_credit_monetizations')->where('reversal_of_id', $event->id)->first();
        self::assertNotNull($reversal);
        self::assertSame(-1.25, (float) $reversal->monetized_units);
        self::assertSame(-625.0, (float) $reversal->monetized_value);
        self::assertSame('vl', $reversal->bucket);
        self::assertSame(4, (int) $reversal->classification);
        self::assertSame(1.25, (float) $this->balances->calculate($employee, 2026, '2026-09-15')['remaining_vl']);

        $this->actingAs($this->actor)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $event->id]), ['reason' => 'Duplicate'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This monetization event already has a compensating reversal.');
        $this->actingAs($this->actor)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $reversal->id]), ['reason' => 'Chain'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Only an active original monetization event may be reversed.');

        $unauthorized = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'monetization-history-unauthorized');
        $this->actingAs($unauthorized)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $event->id]), ['reason' => 'No authority'])
            ->assertForbidden();
    }

    public function test_monetization_history_exposes_draft_and_finalized_payroll_reversal_guards(): void
    {
        $role = Role::create(['name' => 'Monetization history guard viewer', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo([
            $this->permission('report leave credit individual', Permission::CONTEXT_ADMIN),
            $this->permission('adjust leave credits', Permission::CONTEXT_ADMIN),
        ]);
        $this->actor->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $draftEmployee = $this->makeEmployee(731, 1731, 500.00);
        $draftPolicy = $this->policy(41, true, 15, ['vl' => true]);
        $this->snapshot($draftEmployee, $draftPolicy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true]);
        $draft = $this->monetization->forPayroll($draftEmployee, 9, 2026, 2, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'draft-guard')->sole();
        DB::table('payrelease')->insert([
            'emid' => $draftEmployee->id, 'payid' => 0, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 2,
            'paytype' => 2, 'eeamt' => 500, 'eramt' => 0, 'payrel' => 0, 'onhold' => 0,
            'leave_credit_monetization_id' => $draft->id,
        ]);

        $finalEmployee = $this->makeEmployee(732, 1732, 500.00);
        $finalPolicy = $this->policy(42, true, 15, ['vl' => true]);
        $this->snapshot($finalEmployee, $finalPolicy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true]);
        $final = $this->monetization->forPayroll($finalEmployee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'final-guard')->sole();
        DB::table('payrelease')->insert([
            'emid' => $finalEmployee->id, 'payid' => 0, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1,
            'paytype' => 2, 'eeamt' => 500, 'eramt' => 0, 'payrel' => 1, 'onhold' => 0,
            'leave_credit_monetization_id' => $final->id,
        ]);

        $rows = $this->actingAs($this->actor)
            ->getJson(route('report.LeaveCredit.monetization-history.list'))
            ->assertOk()
            ->json('data');
        $draftRow = collect($rows)->firstWhere('id', (int) $draft->id);
        $finalRow = collect($rows)->firstWhere('id', (int) $final->id);
        self::assertFalse($draftRow['can_reverse']);
        self::assertSame('Delete or regenerate the draft payroll first', $draftRow['reversal_blocked_reason']);
        self::assertFalse($finalRow['can_reverse']);
        self::assertSame('Released payroll is immutable', $finalRow['reversal_blocked_reason']);

        $this->actingAs($this->actor)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $draft->id]), ['reason' => 'Draft still linked'])
            ->assertStatus(409);
        $this->actingAs($this->actor)
            ->postJson(route('report.LeaveCredit.monetization-history.reverse', ['event' => $final->id]), ['reason' => 'Finalized payroll'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'A finalized payroll cannot be mutated by reversing its monetization event.');
    }

    public function test_missing_authoritative_salary_blocks_cutoff_evaluation(): void
    {
        $employee = $this->makeEmployee(709, 1709, 0.00);
        $policy = $this->policy(29, true, 15, ['vl' => true]);
        $this->snapshot($employee, $policy, ['opening_vl' => '1.000', 'monetization_eligible_vl' => true]);

        self::expectException(RuntimeException::class);
        $this->monetization->forPayroll(
            $employee, 9, 2026, 1, 'cutoff', '2026-09-01', '2026-09-15', $this->actor->id, 'missing-salary'
        );
    }

    public function test_policy_validation_requires_explicit_classification_and_rejects_february_29(): void
    {
        $service = app(LeaveCreditPolicyManagementService::class);
        $base = [
            'name' => 'Validated monetization policy', 'description' => null,
            'accrual_method' => 'monthly', 'vl_credit_amount' => '1.000', 'sl_credit_amount' => '1.000', 'sil_credit_amount' => '1.000',
            'effectivity_basis' => 'calendar_year', 'effectivity_month' => null, 'annual_proration_method' => null,
            'vl_carryover_mode' => 'disabled', 'vl_carryover_limit' => null,
            'sl_carryover_mode' => 'disabled', 'sl_carryover_limit' => null,
            'sil_carryover_mode' => 'disabled', 'sil_carryover_limit' => null,
            'monetization_enabled' => true, 'monetization_cutoff_month' => 2, 'monetization_cutoff_day' => 28,
            'monetization_eligible_vl' => true, 'monetization_eligible_sl' => false, 'monetization_eligible_sil' => false,
            'monetization_classification' => null, 'is_active' => true,
        ];

        try {
            $service->create($base, $this->actor->id);
            self::fail('Enabled monetization must require an explicit classification.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('monetization_classification', $exception->errors());
        }

        $base['name'] = 'February policy';
        $base['monetization_classification'] = LeaveMonetizationClassification::TAXABLE_CONTRIBUTION_BEARING;
        $base['monetization_cutoff_day'] = 29;
        try {
            $service->create($base, $this->actor->id);
            self::fail('February 29 must be rejected for recurring V1 cutoffs.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('monetization_cutoff_day', $exception->errors());
        }

        $base['name'] = 'Disabled policy';
        $base['monetization_enabled'] = false;
        $base['monetization_cutoff_month'] = null;
        $base['monetization_cutoff_day'] = null;
        $base['monetization_eligible_vl'] = false;
        $base['monetization_classification'] = null;
        $policy = $service->create($base, $this->actor->id);
        self::assertFalse((bool) $policy->monetization_enabled);
        self::assertNull($policy->monetization_cutoff_day);
        self::assertNull($policy->monetization_classification);
    }

    private function makeEmployee(int $id, int $dtrId, float $dailySalary): EmployeeModel
    {
        DB::table('employee')->insert([
            'id' => $id, 'ecode' => 'E'.$id, 'fname' => 'Test', 'mname' => '', 'lname' => 'Monetization',
            'dtrid' => $dtrId, 'entrydate' => '2020-01-01',
        ]);
        $salaryId = DB::table('salarygrade')->insertGetId(['dayamt' => $dailySalary]);
        DB::table('emsalary')->insert(['emid' => $id, 'salid' => $salaryId]);

        return EmployeeModel::query()->findOrFail($id);
    }

    /** @param array{vl?: bool, sl?: bool, sil?: bool} $eligible */
    private function policy(int $id, bool $enabled, int $cutoffDay, array $eligible, int $classification = 1): int
    {
        return (int) DB::table('leave_credit_policies')->insertGetId([
            'name' => 'Monetization '.$id,
            'description' => null,
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '0.000', 'sl_credit_amount' => '0.000', 'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year', 'effectivity_month' => null, 'annual_proration_method' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null,
            'monetization_enabled' => $enabled,
            'monetization_cutoff_month' => $enabled ? 9 : null,
            'monetization_cutoff_day' => $enabled ? $cutoffDay : null,
            'monetization_eligible_vl' => (bool) ($eligible['vl'] ?? false),
            'monetization_eligible_sl' => (bool) ($eligible['sl'] ?? false),
            'monetization_eligible_sil' => (bool) ($eligible['sil'] ?? false),
            'monetization_classification' => $enabled ? $classification : null,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function snapshot(EmployeeModel $employee, int $policyId, array $overrides = []): int
    {
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid, 'yrleave' => 2026,
            'vacleave' => '0.000', 'sickleave' => '0.000', 'silleave' => '0.000',
            'remvleave' => '0.000', 'remsleave' => '0.000', 'remsilleave' => '0.000', 'montheffect' => 1,
        ]);

        return (int) DB::table('leave_credit_year_snapshots')->insertGetId(array_replace([
            'emleaverec_id' => $creditId, 'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid, 'employee_code_snapshot' => 'M-'.$employee->id,
            'credit_year' => 2026, 'policy_id' => $policyId, 'policy_name_snapshot' => 'Monetization policy',
            'source' => 'policy', 'domain_version' => 2, 'accrual_method' => 'monthly',
            'vl_credit_amount' => '0.000', 'sl_credit_amount' => '0.000', 'sil_credit_amount' => '0.000',
            'effectivity_basis' => 'calendar_year', 'resolved_effectivity_month' => 1,
            'annual_proration_method' => null, 'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null, 'calculated_annual_grant_sil' => null,
            'vl_carryover_enabled' => false, 'vl_carryover_limit' => null,
            'sl_carryover_enabled' => false, 'sl_carryover_limit' => null,
            'sil_carryover_enabled' => false, 'sil_carryover_limit' => null,
            'monetization_enabled' => true, 'monetization_cutoff_month' => 9, 'monetization_cutoff_day' => 15,
            'monetization_eligible_vl' => false, 'monetization_eligible_sl' => false, 'monetization_eligible_sil' => false,
            'monetization_classification' => 1,
            'opening_vl' => '0.000', 'opening_sl' => '0.000', 'opening_sil' => '0.000',
            'carryover_vl' => '0.000', 'carryover_sl' => '0.000', 'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000', 'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_adjustment_sil' => '0.000', 'manual_opening_reason' => null,
            'initialized_by' => null, 'initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function reservation(EmployeeModel $employee, string $units): void
    {
        DB::table('leavefile')->insert([
            'emid' => $employee->id, 'emdtrid' => $employee->dtrid, 'filingdate' => '2026-09-01',
            'dincfdate' => '2026-10-01', 'modleave' => 1, 'vlnoday' => $units, 'slnoday' => '0.000',
            'silnoday' => '0.000', 'remvlnoday' => '0.000', 'remslnoday' => '0.000', 'remsilnoday' => '0.000',
            'apprec' => 0, 'hrrev' => 0,
        ]);
    }

    private function createLeaveSchema(): void
    {
        Schema::create('emleaverec', fn (Blueprint $table) => [
            $table->integer('id')->autoIncrement()->primary(), $table->integer('emid'), $table->integer('yrleave'),
            $table->decimal('remvleave', 11, 3)->default(0), $table->decimal('remsleave', 11, 3)->default(0),
            $table->decimal('vacleave', 11, 3)->default(0), $table->decimal('sickleave', 11, 3)->default(0), $table->integer('montheffect')->nullable(),
        ]);
        Schema::create('leavefile', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('emid'), $table->integer('emdtrid')->nullable(),
            $table->date('filingdate')->nullable(), $table->date('dincfdate')->nullable(), $table->date('dinctdate')->nullable(),
            $table->integer('modleave')->nullable(), $table->decimal('vlnoday', 10, 3)->nullable()->default(0),
            $table->decimal('slnoday', 10, 3)->nullable()->default(0), $table->decimal('remvlnoday', 11, 3)->nullable()->default(0),
            $table->decimal('remslnoday', 11, 3)->nullable()->default(0), $table->integer('apprec')->nullable(), $table->integer('hrrev')->nullable(),
        ]);
        Schema::create('leavehrapp', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('leavefile')->nullable(), $table->decimal('rem', 11, 3)->nullable()->default(0),
            $table->decimal('slapp', 11, 3)->nullable()->default(0), $table->decimal('vlapp', 11, 3)->nullable()->default(0),
        ]);
        Schema::create('leaveconsume', fn (Blueprint $table) => [
            $table->increments('int'), $table->integer('leavefile')->nullable(), $table->integer('emid'),
            $table->date('datefile')->nullable(), $table->date('dateeffect')->nullable(), $table->decimal('vl', 11, 3)->nullable()->default(0), $table->decimal('sl', 11, 3)->nullable()->default(0),
        ]);
        Schema::create('salarygrade', fn (Blueprint $table) => [$table->increments('id'), $table->decimal('dayamt', 12, 2)->default(0)]);
        Schema::create('emsalary', fn (Blueprint $table) => [$table->increments('id'), $table->integer('emid'), $table->integer('salid')->nullable()]);
        Schema::create('payrelease', fn (Blueprint $table) => [
            $table->increments('id'), $table->integer('emid'), $table->integer('payid')->default(0),
            $table->integer('lmnth')->default(0), $table->integer('lyr')->default(0), $table->integer('payprd')->default(0),
            $table->integer('paytype')->default(0), $table->decimal('eeamt', 12, 2)->default(0), $table->decimal('eramt', 12, 2)->default(0),
            $table->integer('payrel')->default(0), $table->integer('lnid')->default(0), $table->integer('empro')->default(0), $table->integer('onhold')->default(0),
        ]);
    }
}
