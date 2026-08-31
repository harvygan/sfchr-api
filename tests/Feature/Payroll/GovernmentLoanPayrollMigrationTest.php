<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class GovernmentLoanPayrollMigrationTest extends TestCase
{
    private object $phaseOnePolicy;
    private object $phaseOneArrears;
    /** @var list<object> */
    private array $phaseThree;
    private object $phaseFour;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Phase 4 migration tests require disposable MariaDB.');
        }
        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->baselineSchema();

        $this->phaseOnePolicy = require database_path('migrations/2026_08_27_000001_create_payroll_deduction_policies_table.php');
        $this->phaseOneArrears = require database_path('migrations/2026_08_27_000002_create_payroll_deduction_arrears_tables.php');
        $this->phaseThree = [
            require database_path('migrations/2026_08_28_000001_create_government_loan_masters.php'),
            require database_path('migrations/2026_08_28_000002_create_government_loans_table.php'),
            require database_path('migrations/2026_08_28_000003_create_government_loan_support_tables.php'),
        ];
        $this->phaseFour = require database_path('migrations/2026_08_30_000001_add_government_loans_to_protected_payroll.php');

        $this->phaseOnePolicy->up();
        $this->phaseOneArrears->up();
        foreach ($this->phaseThree as $migration) {
            $migration->up();
        }
        $this->seedGovernmentLoan();
        DB::table('payroll_deduction_arrears')->insert([
            'employee_id' => 10,
            'source_type' => 'retention',
            'employee_retention_schedule_id' => 100,
            'original_year' => 2026,
            'original_month' => 8,
            'original_cutoff' => 2,
            'amount_deferred' => 100,
            'remaining_amount' => 100,
            'reason_code' => 'minimum_take_home',
            'created_payroll_run_key' => 'existing-phase12',
            'idempotency_key' => hash('sha256', 'existing-phase12'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->phaseFour->up();
    }

    public function test_phase_four_adds_compatible_references_indexes_and_preserves_existing_arrears(): void
    {
        self::assertTrue(Schema::hasColumns('payroll_deduction_arrears', ['government_loan_id', 'government_loan_schedule_id']));
        self::assertTrue(Schema::hasColumns('payrelease', ['government_loan_id', 'government_loan_schedule_id', 'government_loan_transaction_id']));
        self::assertTrue(Schema::hasColumn('government_loan_transactions', 'payroll_deduction_arrear_resolution_id'));
        self::assertSame('bigint(20) unsigned', DB::selectOne("SHOW COLUMNS FROM payroll_deduction_arrears WHERE Field='government_loan_id'")->Type);
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('created_payroll_run_key', 'existing-phase12')->count());

        $constraints = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->whereIn('CONSTRAINT_NAME', ['pda_government_loan_fk', 'pda_government_loan_schedule_fk', 'pda_exactly_one_source_chk', 'glt_arrear_resolution_fk'])
            ->pluck('CONSTRAINT_NAME');
        foreach (['pda_government_loan_fk', 'pda_government_loan_schedule_fk', 'pda_exactly_one_source_chk', 'glt_arrear_resolution_fk'] as $constraint) {
            self::assertContains($constraint, $constraints);
        }
    }

    public function test_exactly_one_source_constraint_accepts_government_loan_and_rejects_ambiguous_rows(): void
    {
        DB::table('payroll_deduction_arrears')->insert($this->governmentLoanArrear());
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->count());

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('payroll_deduction_arrears')->insert($this->governmentLoanArrear([
            'employee_retention_schedule_id' => 100,
            'idempotency_key' => hash('sha256', 'ambiguous'),
        ]));
    }

    public function test_phase_four_rolls_back_and_reapplies_without_losing_phase_one_or_phase_three(): void
    {
        $this->phaseFour->down();
        self::assertFalse(Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id'));
        self::assertTrue(Schema::hasTable('payroll_deduction_arrears'));
        self::assertTrue(Schema::hasTable('government_loans'));
        self::assertTrue(Schema::hasTable('government_loan_transactions'));
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('created_payroll_run_key', 'existing-phase12')->count());

        $this->phaseFour->up();
        DB::table('payroll_deduction_arrears')->insert($this->governmentLoanArrear());
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->count());
    }

    private function baselineSchema(): void
    {
        Schema::create('permissions', fn (Blueprint $table) => [$table->id(), $table->string('name'), $table->string('guard_name'), $table->string('permission_context', 16), $table->string('fname')->nullable(), $table->string('sub_name')->nullable(), $table->string('group')->nullable(), $table->string('sub_group')->nullable(), $table->timestamps(), $table->unique(['name', 'guard_name'])]);
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK (permission_context IN ('admin','employee','shared'))");
        Schema::create('employee', fn (Blueprint $table) => [$table->integer('id')->primary()]);
        Schema::create('muser', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('emloan', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('emloansched', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('employee_retention_schedules', fn (Blueprint $table) => $table->id());
        Schema::create('employee_account_charges', fn (Blueprint $table) => $table->id());
        Schema::create('employee_account_charge_schedules', fn (Blueprint $table) => [$table->id(), $table->unsignedBigInteger('employee_account_charge_id')]);
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->id();
            $table->integer('emid');
            $table->integer('payid')->default(0);
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->unsignedTinyInteger('paytype');
            $table->decimal('eeamt', 14, 2)->default(0);
        });
        DB::table('employee')->insert(['id' => 10]);
        DB::table('employee_retention_schedules')->insert(['id' => 100]);
    }

    private function seedGovernmentLoan(): void
    {
        $agencyId = (int) DB::table('government_loan_agencies')->where('code', 'SSS')->value('id');
        $typeId = (int) DB::table('government_loan_types')->where('government_loan_agency_id', $agencyId)->value('id');
        DB::table('government_loans')->insert([
            'id' => 200,
            'employee_id' => 10,
            'government_loan_agency_id' => $agencyId,
            'government_loan_type_id' => $typeId,
            'application_date' => '2026-08-01',
            'requested_principal' => 1000,
            'filed_at' => now(),
            'status' => 'active',
            'agency_status' => 'approved',
            'official_total_payable' => 1000,
            'official_monthly_amortization' => 1000,
            'frequency' => 'semi_monthly',
            'start_year' => 2026,
            'start_month' => 8,
            'start_cutoff' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('government_loan_schedules')->insert([
            'id' => 300,
            'government_loan_id' => 200,
            'year' => 2026,
            'month' => 8,
            'cutoff' => 2,
            'scheduled_amount' => 500,
            'monthly_sequence' => 1,
            'cutoff_sequence' => 1,
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function governmentLoanArrear(array $overrides = []): array
    {
        return array_replace([
            'employee_id' => 10,
            'source_type' => 'government_loan',
            'government_loan_id' => 200,
            'government_loan_schedule_id' => 300,
            'original_year' => 2026,
            'original_month' => 8,
            'original_cutoff' => 2,
            'amount_deferred' => 500,
            'remaining_amount' => 500,
            'reason_code' => 'minimum_take_home',
            'created_payroll_run_key' => 'phase4-run',
            'idempotency_key' => hash('sha256', 'phase4-run'),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}
