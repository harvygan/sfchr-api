<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class GeneralChargeAuthorizationMigrationTest extends TestCase
{
    private object $migration;
    private array $legacyBaseline;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('General Charge workflow migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->baselineSchema();
        $this->seedLegacyRows();
        $this->legacyBaseline = $this->legacyBusinessSnapshot();

        $this->migration = require database_path('migrations/2026_09_27_000001_create_general_charge_authorization_workflow.php');
        $this->migration->up();
    }

    public function test_migration_preserves_legacy_arrears_and_registers_new_workflow_lookup_data(): void
    {
        self::assertTrue(Schema::hasTable('employee_charge_authorization_requests'));
        self::assertTrue(Schema::hasTable('employee_charge_authorization_histories'));
        self::assertSame(3, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(['retention', 'cash_advance', 'government_loan'], DB::table('payroll_deduction_arrears')->orderBy('id')->pluck('source_type')->all());
        self::assertSame(4, DB::table('permissions')->whereIn('name', [
            'transaction general charge atd file',
            'transaction general charge atd cancel',
            'report general charge atd view',
            'report general charge atd print',
        ])->count());
        self::assertSame(1, DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->count());
        self::assertSame('Pre-existing filing permission label', DB::table('permissions')->where('name', 'transaction general charge atd file')->value('fname'));
        self::assertSame('Pre-existing report permission label', DB::table('permissions')->where('name', 'report general charge atd view')->value('fname'));
        self::assertSame('General Employee Charge', DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->value('name'));
        self::assertSame($this->legacyBaseline, $this->legacyBusinessSnapshot());
    }

    public function test_extended_source_check_accepts_general_charge_and_rejects_ambiguous_source(): void
    {
        DB::table('payroll_deduction_arrears')->insert($this->generalChargeArrear('valid-general-charge'));
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());

        try {
            DB::table('payroll_deduction_arrears')->insert($this->generalChargeArrear('ambiguous-general-charge', [
                'employee_retention_schedule_id' => 100,
            ]));
            self::fail('The source check accepted an ambiguous General Charge arrear row.');
        } catch (QueryException) {
            self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
        }
    }

    public function test_v2_migration_preserves_v1_requests_and_rolls_back_only_after_test_fixture_removal(): void
    {
        $legacyRequestId = DB::table('employee_charge_authorization_requests')->insertGetId([
            'reference_no' => 'ATD-CHG-2026-LEGACY',
            'employee_id' => 41,
            'category' => 'property_damage',
            'description' => 'V1 request awaiting employee authorization',
            'total_amount' => '125.00',
            'deduction_method' => 'fixed_installment',
            'installment_amount' => '25.00',
            'frequency' => 'semi_monthly',
            'start_year' => 2026,
            'start_month' => 9,
            'start_cutoff' => 1,
            'status' => 'pending_employee_authorization',
            'workflow_stage' => 'employee_authorization',
            'filed_at' => now(),
        ]);

        $v2Migration = require database_path('migrations/2026_09_27_000002_upgrade_general_charge_to_v2.php');
        $v2Migration->up();

        self::assertTrue(Schema::hasTable('employee_charge_categories'));
        self::assertTrue(Schema::hasColumn('employee_charge_authorization_requests', 'department_approver_snapshot'));
        self::assertTrue(Schema::hasColumn('employee_charge_authorization_requests', 'number_of_installments'));
        self::assertSame(['employee_accountability', 'lost_unreturned_company_property', 'other', 'property_damage'], DB::table('employee_charge_categories')->orderBy('code')->pluck('code')->all());
        $legacy = DB::table('employee_charge_authorization_requests')->where('id', $legacyRequestId)->first();
        self::assertSame('ATD-CHG-2026-LEGACY', $legacy->reference_no);
        self::assertSame('pending_employee_authorization', $legacy->status);
        self::assertSame('employee_authorization', $legacy->workflow_stage);
        self::assertSame(1, (int) $legacy->start_cutoff);
        self::assertNull($legacy->number_of_installments);
        self::assertNull($legacy->department_approval_status);
        $legacyModel = \App\Models\EmployeeChargeAuthorizationRequest::query()->findOrFail($legacyRequestId);
        self::assertTrue($legacyModel->isEmployeeActionable(), 'A V1 request already awaiting employee consent remains actionable after V2 migration.');
        self::assertSame('approved', $legacyModel->departmentApprovalStatus());

        try {
            $v2Migration->down();
            self::fail('V2 rollback must protect existing V1 request history.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Cannot roll back Account Charge V2', $exception->getMessage());
        }
        self::assertSame('ATD-CHG-2026-LEGACY', DB::table('employee_charge_authorization_requests')->where('id', $legacyRequestId)->value('reference_no'));

        // Remove only this disposable fixture so the migration's guarded down()
        // can prove its schema rollback/reapply behavior without deleting data.
        DB::table('employee_charge_authorization_requests')->where('id', $legacyRequestId)->delete();
        $v2Migration->down();
        self::assertFalse(Schema::hasTable('employee_charge_categories'));
        self::assertFalse(Schema::hasColumn('employee_charge_authorization_requests', 'department_approver_snapshot'));
        self::assertTrue(Schema::hasTable('employee_charge_authorization_requests'));
        self::assertSame(1, DB::table('permissions')->where('name', 'transaction general charge atd file')->count());

        $v2Migration->up();
        self::assertTrue(Schema::hasTable('employee_charge_categories'));
        self::assertTrue(Schema::hasColumn('employee_charge_authorization_requests', 'department_approver_snapshot'));
        self::assertSame(4, DB::table('employee_charge_categories')->count());
    }

    public function test_migration_rolls_back_and_reapplies_without_losing_legacy_rows(): void
    {
        $this->migration->down();

        self::assertFalse(Schema::hasTable('employee_charge_authorization_requests'));
        self::assertFalse(Schema::hasTable('employee_charge_authorization_histories'));
        self::assertSame(3, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
        self::assertSame(4, DB::table('permissions')->whereIn('name', [
            'transaction general charge atd file',
            'transaction general charge atd cancel',
            'report general charge atd view',
            'report general charge atd print',
        ])->count());
        self::assertSame('Pre-existing filing permission label', DB::table('permissions')->where('name', 'transaction general charge atd file')->value('fname'));
        self::assertSame(1, DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->count());

        try {
            DB::table('payroll_deduction_arrears')->insert($this->generalChargeArrear('general-charge-after-down'));
            self::fail('The restored legacy source constraint accepted a General Charge arrear.');
        } catch (QueryException) {
            self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
        }
        self::assertSame($this->legacyBaseline, $this->legacyBusinessSnapshot());

        $this->migration->up();
        self::assertTrue(Schema::hasTable('employee_charge_authorization_requests'));
        self::assertSame(3, DB::table('payroll_deduction_arrears')->count());
        DB::table('payroll_deduction_arrears')->insert($this->generalChargeArrear('reapplied-general-charge'));
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
    }

    public function test_permission_display_name_forward_migration_preserves_identity_and_assignments(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->default(false);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->unique(['permission_id', 'role_id']);
        });

        DB::table('permissions')->where('name', 'report general charge atd view')->update([
            'fname' => 'Unused Legacy Account Charge Report Permission',
        ]);
        DB::table('permissions')->where('name', 'report general charge atd print')->update([
            'fname' => 'Unused Legacy Account Charge Print Permission',
        ]);
        DB::table('roles')->insert([
            ['id' => 501, 'name' => 'Account Charge Reporter', 'guard_name' => 'web', 'is_employee_role' => false],
            ['id' => 502, 'name' => 'Account Charge Printer', 'guard_name' => 'web', 'is_employee_role' => false],
        ]);

        $permissionIds = DB::table('permissions')->whereIn('name', [
            'report general charge atd view',
            'report general charge atd print',
        ])->orderBy('name')->pluck('id', 'name')->all();
        DB::table('role_has_permissions')->insert([
            ['permission_id' => $permissionIds['report general charge atd view'], 'role_id' => 501],
            ['permission_id' => $permissionIds['report general charge atd print'], 'role_id' => 502],
        ]);
        $assignmentSnapshot = DB::table('role_has_permissions')->orderBy('permission_id')->orderBy('role_id')->get()->map(fn ($row) => (array) $row)->all();

        $migration = require database_path('migrations/2026_09_29_000002_rename_general_charge_permission_display_names.php');
        $migration->up();

        self::assertSame($permissionIds, DB::table('permissions')->whereIn('name', array_keys($permissionIds))->orderBy('name')->pluck('id', 'name')->all());
        self::assertSame('Account Charge Report Permission', DB::table('permissions')->where('name', 'report general charge atd view')->value('fname'));
        self::assertSame('Account Charge Print Permission', DB::table('permissions')->where('name', 'report general charge atd print')->value('fname'));
        self::assertSame($assignmentSnapshot, DB::table('role_has_permissions')->orderBy('permission_id')->orderBy('role_id')->get()->map(fn ($row) => (array) $row)->all());
        self::assertSame(1, DB::table('permissions')->where('fname', 'Account Charge Report Permission')->count());
        self::assertSame(1, DB::table('permissions')->where('fname', 'Account Charge Print Permission')->count());

        $migration->down();

        self::assertSame('Unused Legacy Account Charge Report Permission', DB::table('permissions')->where('name', 'report general charge atd view')->value('fname'));
        self::assertSame('Unused Legacy Account Charge Print Permission', DB::table('permissions')->where('name', 'report general charge atd print')->value('fname'));
        self::assertSame($assignmentSnapshot, DB::table('role_has_permissions')->orderBy('permission_id')->orderBy('role_id')->get()->map(fn ($row) => (array) $row)->all());
    }

    private function baselineSchema(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('permission_context', 16);
            $table->string('fname')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('group')->nullable();
            $table->string('sub_group')->nullable();
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK (permission_context IN ('admin','employee','shared'))");

        Schema::create('employee_account_charges', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id')->default(1);
            $table->string('source_type', 30)->default('other');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_balance', 12, 2)->default(0);
            $table->string('status', 30)->default('ongoing');
        });
        Schema::create('employee_account_charge_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
            $table->decimal('scheduled_amount', 12, 2);
            $table->string('status', 30);
        });
        Schema::create('employee_retention_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_no');
            $table->unsignedInteger('employee_id');
            $table->string('status', 30);
        });
        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->decimal('scheduled_amount', 12, 2);
            $table->string('status', 30);
        });
        Schema::create('cash_advances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->decimal('approved_amount', 12, 2);
            $table->string('status', 30);
        });
        Schema::create('government_loans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->decimal('paid_balance', 12, 2)->default(0);
            $table->string('status', 30);
        });
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->boolean('payrel')->default(false);
            $table->decimal('eeamt', 12, 2)->default(0);
        });
        Schema::create('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('employee_retention_schedule_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable();
            $table->unsignedBigInteger('government_loan_id')->nullable();
            $table->unsignedBigInteger('government_loan_schedule_id')->nullable();
            $table->unsignedSmallInteger('original_year');
            $table->unsignedTinyInteger('original_month');
            $table->unsignedTinyInteger('original_cutoff');
            $table->decimal('amount_deferred', 12, 2);
            $table->decimal('amount_resolved', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2);
            $table->string('reason_code', 50);
            $table->string('status', 20)->default('open');
            $table->string('created_payroll_run_key', 180);
            $table->string('resolved_payroll_run_key', 180)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT pda_exactly_one_source_chk CHECK ("
            ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL))");

        Schema::create('deduction', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('obliga')->nullable();
            $table->string('deductype')->nullable();
            $table->string('contritype')->nullable();
            $table->string('groupto')->nullable();
            $table->string('taxable')->nullable();
            $table->integer('ssscon')->default(0);
        });

        DB::table('employee_account_charges')->insert(['id' => 100]);
    }

    private function seedLegacyRows(): void
    {
        DB::table('payroll_deduction_arrears')->insert([
            $this->legacyArrear('retention', 'legacy-retention', ['employee_retention_schedule_id' => 10]),
            $this->legacyArrear('cash_advance', 'legacy-cash-advance', ['employee_account_charge_id' => 100]),
            $this->legacyArrear('government_loan', 'legacy-government-loan', ['government_loan_id' => 200, 'government_loan_schedule_id' => 201]),
        ]);
        DB::table('permissions')->insert([
            ['name' => 'transaction general charge atd file', 'guard_name' => 'web', 'permission_context' => 'admin', 'fname' => 'Pre-existing filing permission label', 'sub_name' => 'Legacy filing', 'group' => 'transaction', 'sub_group' => 'Page', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'report general charge atd view', 'guard_name' => 'web', 'permission_context' => 'admin', 'fname' => 'Pre-existing report permission label', 'sub_name' => 'Legacy report', 'group' => 'reports', 'sub_group' => 'Page', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('deduction')->insert([
            'code' => 'GENERAL_EMPLOYEE_CHARGE', 'name' => 'General Employee Charge', 'obliga' => '0',
            'deductype' => '0', 'contritype' => '2', 'groupto' => '0', 'taxable' => '0', 'ssscon' => 0,
        ]);

        DB::table('employee_retention_requests')->insert(['id' => 10, 'reference_no' => 'RET-SYN-001', 'employee_id' => 1, 'status' => 'approved']);
        DB::table('employee_retention_schedules')->insert(['id' => 11, 'employee_retention_request_id' => 10, 'scheduled_amount' => '200.00', 'status' => 'pending']);
        DB::table('cash_advances')->insert(['id' => 20, 'employee_id' => 1, 'approved_amount' => '500.00', 'status' => 'approved']);
        DB::table('government_loans')->insert(['id' => 30, 'employee_id' => 1, 'paid_balance' => '0.00', 'status' => 'active']);
        DB::table('employee_account_charges')->insert([
            ['id' => 40, 'employee_id' => 1, 'source_type' => 'cash_advance', 'source_id' => 20, 'original_amount' => '500.00', 'paid_amount' => '0.00', 'remaining_balance' => '500.00', 'status' => 'ongoing'],
            ['id' => 41, 'employee_id' => 1, 'source_type' => 'other', 'source_id' => 900, 'original_amount' => '75.00', 'paid_amount' => '25.00', 'remaining_balance' => '50.00', 'status' => 'ongoing'],
        ]);
        DB::table('employee_account_charge_schedules')->insert(['id' => 50, 'employee_account_charge_id' => 40, 'scheduled_amount' => '100.00', 'status' => 'pending']);
        DB::table('payrelease')->insert([
            ['id' => 60, 'emid' => 1, 'lmnth' => 9, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0, 'eeamt' => '200.00'],
            ['id' => 61, 'emid' => 1, 'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => '500.00'],
        ]);
    }

    private function legacyBusinessSnapshot(): array
    {
        return [
            'retention' => DB::table('employee_retention_requests')->get()->map(fn ($row) => (array) $row)->all(),
            'retention_schedules' => DB::table('employee_retention_schedules')->get()->map(fn ($row) => (array) $row)->all(),
            'cash_advances' => DB::table('cash_advances')->get()->map(fn ($row) => (array) $row)->all(),
            'government_loans' => DB::table('government_loans')->get()->map(fn ($row) => (array) $row)->all(),
            'account_charges' => DB::table('employee_account_charges')->get()->map(fn ($row) => (array) $row)->all(),
            'charge_schedules' => DB::table('employee_account_charge_schedules')->get()->map(fn ($row) => (array) $row)->all(),
            'payrelease' => DB::table('payrelease')->get()->map(fn ($row) => (array) $row)->all(),
            'arrears' => DB::table('payroll_deduction_arrears')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function legacyArrear(string $source, string $key, array $references): array
    {
        return array_merge([
            'employee_id' => 1,
            'source_type' => $source,
            'employee_retention_schedule_id' => null,
            'employee_account_charge_id' => null,
            'employee_account_charge_schedule_id' => null,
            'government_loan_id' => null,
            'government_loan_schedule_id' => null,
            'original_year' => 2026,
            'original_month' => 9,
            'original_cutoff' => 1,
            'amount_deferred' => '10.00',
            'amount_resolved' => '0.00',
            'remaining_amount' => '10.00',
            'reason_code' => 'minimum_take_home',
            'status' => 'open',
            'created_payroll_run_key' => $key,
            'idempotency_key' => hash('sha256', $key),
            'created_at' => now(),
            'updated_at' => now(),
        ], $references);
    }

    private function generalChargeArrear(string $key, array $overrides = []): array
    {
        return array_merge($this->legacyArrear('general_charge', $key, [
            'employee_account_charge_id' => 100,
            'employee_account_charge_schedule_id' => 1000,
        ]), $overrides);
    }
}
