<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Models\PayrollDeductionArrear;
use App\Models\PayrollDeductionPolicy;
use App\Services\Payroll\PayrollDeductionArrearsService;
use App\Services\Payroll\PayrollDeductionPolicyService;
use App\ValueObjects\Payroll\PayrollDeductionArrearRequest;
use App\ValueObjects\Payroll\PayrollDeductionArrearSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class PayrollDeductionArrearsFoundationTest extends TestCase
{
    private Migration $policyMigration;
    private Migration $arrearsMigration;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Payroll deduction arrears foundation tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSourceSchema();
        $this->policyMigration = require database_path('migrations/2026_08_27_000001_create_payroll_deduction_policies_table.php');
        $this->arrearsMigration = require database_path('migrations/2026_08_27_000002_create_payroll_deduction_arrears_tables.php');
        $this->policyMigration->up();
        $this->arrearsMigration->up();
    }

    public function test_migrations_match_real_key_types_and_have_no_government_loan_foreign_key(): void
    {
        $employeeId = DB::selectOne("SHOW COLUMNS FROM payroll_deduction_arrears WHERE Field = 'employee_id'");
        self::assertSame('int(11)', $employeeId->Type);
        self::assertTrue(Schema::hasTable('payroll_deduction_arrear_resolutions'));
        self::assertFalse(Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id'));

        $foreignKeys = DB::select(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_deduction_arrears' AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        self::assertCount(4, $foreignKeys);
    }

    public function test_deferred_creation_is_idempotent_and_policy_defaults_to_five_hundred(): void
    {
        $this->seedRetentionSchedule();
        $service = app(PayrollDeductionArrearsService::class);
        $request = $this->retentionRequest(20000, 'run-retention-1');

        $first = $service->recordDeferred($request);
        $second = $service->recordDeferred($request);

        self::assertSame($first->id, $second->id);
        self::assertSame(1, PayrollDeductionArrear::count());
        self::assertSame(50000, app(PayrollDeductionPolicyService::class)->minimumTakeHomeCents());

        PayrollDeductionPolicy::create([
            'policy_key' => PayrollDeductionPolicy::KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS,
            'minimum_take_home' => '523.45',
            'enabled' => true,
        ]);
        self::assertSame(52345, app(PayrollDeductionPolicyService::class)->minimumTakeHomeCents());

        PayrollDeductionPolicy::query()->update(['minimum_take_home' => '0.00']);
        self::assertSame(0, app(PayrollDeductionPolicyService::class)->minimumTakeHomeCents());

        PayrollDeductionPolicy::query()->update(['minimum_take_home' => '-1.00']);
        $this->expectException(LogicException::class);
        app(PayrollDeductionPolicyService::class)->minimumTakeHomeCents();
    }

    public function test_weekly_canonical_periods_are_valid_arrear_ownership_and_period_three_is_rejected(): void
    {
        $this->seedRetentionSchedule();
        $service = app(PayrollDeductionArrearsService::class);

        $weekly = new PayrollDeductionArrearRequest(
            employeeId: 10,
            source: new PayrollDeductionArrearSource(
                sourceType: PayrollDeductionArrear::SOURCE_RETENTION,
                retentionScheduleId: 100,
            ),
            originalYear: 2026,
            originalMonth: 9,
            originalCutoff: 6,
            amountDeferredCents: 20000,
            reasonCode: 'minimum_take_home',
            payrollRunKey: 'run-retention-weekly-3',
        );

        $arrear = $service->recordDeferred($weekly);
        self::assertSame(6, (int) $arrear->original_cutoff);

        $this->expectException(\InvalidArgumentException::class);
        new PayrollDeductionArrearRequest(
            employeeId: 10,
            source: new PayrollDeductionArrearSource(
                sourceType: PayrollDeductionArrear::SOURCE_RETENTION,
                retentionScheduleId: 100,
            ),
            originalYear: 2026,
            originalMonth: 9,
            originalCutoff: 3,
            amountDeferredCents: 20000,
            reasonCode: 'minimum_take_home',
            payrollRunKey: 'run-retention-invalid-period-3',
        );
    }

    public function test_fifo_resolution_tracks_lineage_and_can_be_reversed_by_payroll_run(): void
    {
        $this->seedAccountChargeSchedules();
        $service = app(PayrollDeductionArrearsService::class);
        $source = new PayrollDeductionArrearSource(
            sourceType: PayrollDeductionArrear::SOURCE_CASH_ADVANCE,
            accountChargeId: 20,
        );

        $service->recordDeferred($this->cashAdvanceRequest(20000, 101, 'run-ca-original-a', 1));
        $service->recordDeferred($this->cashAdvanceRequest(30000, 102, 'run-ca-original-b', 2));
        $resolutions = $service->resolveFifo($source, 40000, 'run-ca-resolution');

        self::assertCount(2, $resolutions);
        $arrears = $service->openForSource($source);
        self::assertCount(1, $arrears);
        self::assertSame('100.00', (string) $arrears->first()->remaining_amount);
        self::assertSame(10000, $service->openTotalCents($source));

        $service->reverseForPayrollRun('run-ca-resolution');
        self::assertSame(50000, $service->openTotalCents($source));
        self::assertSame(2, $service->openForSource($source)->count());
    }

    public function test_foundation_migrations_rollback_and_reapply_cleanly(): void
    {
        $this->arrearsMigration->down();
        $this->policyMigration->down();
        self::assertFalse(Schema::hasTable('payroll_deduction_arrears'));
        self::assertFalse(Schema::hasTable('payroll_deduction_policies'));

        $this->policyMigration->up();
        $this->arrearsMigration->up();
        self::assertTrue(Schema::hasTable('payroll_deduction_arrears'));
        self::assertTrue(Schema::hasTable('payroll_deduction_arrear_resolutions'));
        self::assertTrue(Schema::hasTable('payroll_deduction_policies'));
    }

    private function createSourceSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->integer('id')->primary();
        });
        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('employee_account_charges', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('employee_account_charge_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
        });

        DB::table('employee')->insert(['id' => 10]);
    }

    private function seedRetentionSchedule(): void
    {
        DB::table('employee_retention_schedules')->insert(['id' => 100]);
    }

    private function seedAccountChargeSchedules(): void
    {
        DB::table('employee_account_charges')->insert(['id' => 20]);
        DB::table('employee_account_charge_schedules')->insert([
            ['id' => 101, 'employee_account_charge_id' => 20],
            ['id' => 102, 'employee_account_charge_id' => 20],
        ]);
    }

    private function retentionRequest(int $amountCents, string $runKey): PayrollDeductionArrearRequest
    {
        return new PayrollDeductionArrearRequest(
            employeeId: 10,
            source: new PayrollDeductionArrearSource(
                sourceType: PayrollDeductionArrear::SOURCE_RETENTION,
                retentionScheduleId: 100,
            ),
            originalYear: 2026,
            originalMonth: 8,
            originalCutoff: 2,
            amountDeferredCents: $amountCents,
            reasonCode: 'minimum_take_home',
            payrollRunKey: $runKey,
        );
    }

    private function cashAdvanceRequest(int $amountCents, int $scheduleId, string $runKey, int $cutoff): PayrollDeductionArrearRequest
    {
        return new PayrollDeductionArrearRequest(
            employeeId: 10,
            source: new PayrollDeductionArrearSource(
                sourceType: PayrollDeductionArrear::SOURCE_CASH_ADVANCE,
                accountChargeId: 20,
                accountChargeScheduleId: $scheduleId,
            ),
            originalYear: 2026,
            originalMonth: 8,
            originalCutoff: $cutoff,
            amountDeferredCents: $amountCents,
            reasonCode: 'minimum_take_home',
            payrollRunKey: $runKey,
        );
    }
}
