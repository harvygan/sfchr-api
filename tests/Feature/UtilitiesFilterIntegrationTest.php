<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Pages\Report\CashAdvanceReportController;
use App\Http\Controllers\Pages\Report\CompanyLoanReportController;
use App\Http\Controllers\Pages\Report\RetentionReportController;
use App\Http\Controllers\Pages\Transactions\CashAdvanceController;
use App\Http\Controllers\Pages\Transactions\CompanyIssuedItemTransactionController;
use App\Http\Controllers\Pages\Transactions\CompanyLoanController;
use App\Http\Controllers\Pages\Transactions\EmployeeAccountChargeController;
use App\Http\Controllers\Pages\Transactions\GovernmentLoanController;
use App\Http\Controllers\Pages\Transactions\RetentionRequestController;
use App\Http\Controllers\Pages\Transactions\RetentionWithdrawalController;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class UtilitiesFilterIntegrationTest extends TestCase
{
    private array $tables = [
        'employee_issued_items', 'company_items', 'employee_charge_authorization_requests',
        'employee_account_charge_histories', 'employee_account_charge_deductions',
        'employee_charge_authorization_histories',
        'employee_charge_categories',
        'employee_account_charge_schedules', 'employee_account_charges', 'cash_advances',
        'cash_advance_additional_deduction_requests', 'company_loan_additional_deduction_requests',
        'company_loan_requests', 'employee_retention_withdrawal_requests',
        'employee_retention_stop_requests', 'employee_retention_transactions',
        'employee_retention_schedules', 'employee_retention_settings',
        'employee_retention_request_histories', 'employee_retention_requests',
        'government_loan_transactions', 'government_loans', 'government_loan_agencies',
        'government_loan_types', 'emloan', 'deduction', 'muser', 'employee', 'comoffice', 'combranch',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Utilities filter integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        $this->dropFixtures();
        $this->createSchema();
        $this->seedOrganization();
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            $this->dropFixtures();
        }

        parent::tearDown();
    }

    public function test_transaction_tool_lists_filter_by_branch_and_department_independently(): void
    {
        $this->seedGovernmentLoans();
        $this->seedCashAdvances();
        $this->seedRetentionRequests();
        $this->seedWithdrawals();
        $this->seedCompanyLoans();

        self::assertSame([1], $this->ids($this->invoke(GovernmentLoanController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([11], $this->ids($this->invoke(CashAdvanceController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([21], $this->ids($this->invoke(RetentionRequestController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([31], $this->ids($this->invoke(RetentionWithdrawalController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([41], $this->ids($this->invoke(CompanyLoanController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));

        self::assertSame([], $this->ids($this->invoke(GovernmentLoanController::class, 'list', ['branch_id' => 2, 'department_id' => 21])));
        self::assertSame([], $this->ids($this->invoke(CashAdvanceController::class, 'list', ['branch_id' => 2, 'department_id' => 21])));
        self::assertSame([], $this->ids($this->invoke(RetentionRequestController::class, 'list', ['branch_id' => 2, 'department_id' => 21])));
        self::assertSame([], $this->ids($this->invoke(RetentionWithdrawalController::class, 'list', ['branch_id' => 2, 'department_id' => 21])));
        self::assertSame([], $this->ids($this->invoke(CompanyLoanController::class, 'list', ['branch_id' => 2, 'department_id' => 21])));
    }

    public function test_employee_record_lists_apply_the_same_independent_predicates(): void
    {
        $this->seedCashAdvances();
        $this->seedCompanyLoans();
        $this->seedRetentionRequests();
        $this->seedAccountCharges();
        $this->seedIssuedItems();

        self::assertSame([11], $this->ids($this->invoke(CashAdvanceReportController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([41], $this->ids($this->invoke(CompanyLoanReportController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([21], $this->ids($this->invoke(RetentionReportController::class, 'list', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([61], $this->ids($this->invoke(EmployeeAccountChargeController::class, 'reportList', ['branch_id' => 1, 'department_id' => 31])));
        self::assertSame([71], $this->historyIds($this->invoke(CompanyIssuedItemTransactionController::class, 'monitoringLoad', ['branch_id' => 1, 'department_id' => 31])));
    }

    public function test_multi_tab_endpoints_receive_organizational_filters(): void
    {
        $this->seedCashAdvanceAdditionalDeduction();
        $this->seedCompanyLoanAdditionalDeduction();
        $this->seedRetentionStopRequests();

        self::assertSame([81], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'branch_id' => 1, 'department_id' => 31])));
        self::assertSame([82], $this->ids($this->invoke(CompanyLoanController::class, 'additionalDeductionRequests', ['status' => 'all', 'branch_id' => 2, 'department_id' => 31])));
        self::assertSame([83], $this->ids($this->invoke(RetentionRequestController::class, 'stopList', ['branch_id' => 1, 'department_id' => 31])));
    }

    public function test_cash_advance_additional_deduction_filters_are_independent_and_read_only(): void
    {
        $this->seedCashAdvanceAdditionalDeduction();
        $before = DB::table('cash_advance_additional_deduction_requests')->where('id', 81)->first();

        self::assertSame([81], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'pending'])));
        self::assertSame([82], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'approved'])));
        self::assertSame([82, 81], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'branch_id' => 1])));
        self::assertSame([81], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'department_id' => 31])));
        self::assertSame([81], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'pending', 'branch_id' => 1, 'department_id' => 31, 'date_from' => '2026-11-01', 'date_to' => '2026-11-01'])));
        self::assertSame([], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'branch_id' => 2, 'department_id' => 31])));
        self::assertSame([82], $this->ids($this->invoke(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'date_from' => '2026-11-02'])));

        $this->expectValidationFailure(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'branch_id' => 999]);
        $this->expectValidationFailure(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'all', 'department_id' => 999]);
        $this->expectValidationFailure(CashAdvanceController::class, 'additionalDeductionRequests', ['status' => 'invalid']);

        self::assertEquals($before, DB::table('cash_advance_additional_deduction_requests')->where('id', 81)->first());
    }

    public function test_invalid_organization_ids_are_rejected_by_all_list_contracts(): void
    {
        $cases = [
            [GovernmentLoanController::class, 'list'],
            [CashAdvanceController::class, 'list'],
            [CashAdvanceController::class, 'additionalDeductionRequests'],
            [RetentionRequestController::class, 'list'],
            [RetentionWithdrawalController::class, 'list'],
            [CompanyLoanController::class, 'list'],
            [CashAdvanceReportController::class, 'list'],
            [CompanyLoanReportController::class, 'list'],
            [RetentionReportController::class, 'list'],
            [EmployeeAccountChargeController::class, 'reportList'],
            [CompanyIssuedItemTransactionController::class, 'monitoringLoad'],
        ];

        foreach ($cases as [$controller, $method]) {
            $this->expectValidationFailure($controller, $method, ['branch_id' => 999]);
            $this->expectValidationFailure($controller, $method, ['department_id' => 999]);
        }
    }

    private function seedOrganization(): void
    {
        DB::table('combranch')->insert([
            ['id' => 1, 'name' => 'Branch A'],
            ['id' => 2, 'name' => 'Branch B'],
        ]);
        DB::table('comoffice')->insert([
            ['id' => 21, 'combranch' => null, 'name' => 'Shared Services'],
            ['id' => 31, 'combranch' => null, 'name' => 'Operations'],
        ]);
        DB::table('employee')->insert([
            ['id' => 1, 'ecode' => 'E001', 'fname' => 'A', 'mname' => '', 'lname' => 'Shared A', 'branch' => 1, 'dept' => 31, 'emrem' => 1],
            ['id' => 2, 'ecode' => 'E002', 'fname' => 'B', 'mname' => '', 'lname' => 'Shared B', 'branch' => 2, 'dept' => 31, 'emrem' => 1],
            ['id' => 3, 'ecode' => 'E003', 'fname' => 'C', 'mname' => '', 'lname' => 'Other', 'branch' => 1, 'dept' => 21, 'emrem' => 1],
        ]);
        DB::table('muser')->insert(['id' => 1, 'fullname' => 'Test User', 'username' => 'test-user', 'uname' => 'test-user', 'account_context' => UserModel::CONTEXT_BACK_OFFICE]);
    }

    private function seedGovernmentLoans(): void
    {
        DB::table('government_loan_agencies')->insert(['id' => 1, 'name' => 'Agency', 'code' => 'AG']);
        DB::table('government_loan_types')->insert(['id' => 1, 'name' => 'Loan', 'code' => 'LN']);
        DB::table('government_loans')->insert([
            ['id' => 1, 'employee_id' => 1, 'government_loan_agency_id' => 1, 'government_loan_type_id' => 1, 'application_reference' => 'GL-1', 'application_date' => '2026-11-01', 'requested_principal' => 100, 'filed_at' => '2026-11-01 00:00:00', 'status' => 'pending_admin', 'agency_status' => 'pending', 'employee_name_snapshot' => 'A Shared A', 'department_snapshot' => 'Operations', 'fees' => 0, 'penalties' => 0, 'prior_balance' => 0],
            ['id' => 2, 'employee_id' => 3, 'government_loan_agency_id' => 1, 'government_loan_type_id' => 1, 'application_reference' => 'GL-2', 'application_date' => '2026-11-01', 'requested_principal' => 100, 'filed_at' => '2026-11-01 00:00:00', 'status' => 'pending_admin', 'agency_status' => 'pending', 'employee_name_snapshot' => 'C Other', 'department_snapshot' => 'Shared Services', 'fees' => 0, 'penalties' => 0, 'prior_balance' => 0],
        ]);
    }

    private function seedCashAdvances(): void
    {
        DB::table('cash_advances')->insert([
            ['id' => 11, 'employee_id' => 1, 'requested_amount' => 100, 'approved_amount' => 100, 'purpose' => 'Test', 'requested_at' => '2026-11-01 00:00:00', 'status' => 'pending', 'existing_balance_amount' => 0, 'filing_gate_status' => 'actionable'],
            ['id' => 12, 'employee_id' => 3, 'requested_amount' => 100, 'approved_amount' => 100, 'purpose' => 'Other', 'requested_at' => '2026-11-01 00:00:00', 'status' => 'pending', 'existing_balance_amount' => 0, 'filing_gate_status' => 'actionable'],
        ]);
    }

    private function seedRetentionRequests(): void
    {
        DB::table('employee_retention_requests')->insert([
            ['id' => 21, 'reference_no' => 'RET-1', 'employee_id' => 1, 'approved_setting_id' => 21, 'deduction_amount' => 10, 'total_amount' => 100, 'deduction_type' => 'fixed_amount', 'mode_of_payment' => 'payroll_deduction', 'purpose' => 'Test', 'status' => 'approved', 'employee_name_snapshot' => 'A Shared A', 'employee_code_snapshot' => 'E001', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
            ['id' => 22, 'reference_no' => 'RET-2', 'employee_id' => 3, 'approved_setting_id' => 22, 'deduction_amount' => 10, 'total_amount' => 100, 'deduction_type' => 'fixed_amount', 'mode_of_payment' => 'payroll_deduction', 'purpose' => 'Other', 'status' => 'approved', 'employee_name_snapshot' => 'C Other', 'employee_code_snapshot' => 'E003', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
        ]);
        DB::table('employee_retention_settings')->insert([
            ['id' => 21, 'retention_request_id' => 21, 'employee_id' => 1, 'deduction_amount' => 10, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'status' => 'active'],
            ['id' => 22, 'retention_request_id' => 22, 'employee_id' => 3, 'deduction_amount' => 10, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'status' => 'active'],
        ]);
    }

    private function seedWithdrawals(): void
    {
        DB::table('employee_retention_withdrawal_requests')->insert([
            ['id' => 31, 'employee_id' => 1, 'retention_setting_id' => 21, 'requested_amount' => 5, 'current_balance_at_request' => 10, 'withdrawal_type' => 'balance_only', 'status' => 'pending', 'request_reason' => 'Test', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
            ['id' => 32, 'employee_id' => 3, 'retention_setting_id' => 22, 'requested_amount' => 5, 'current_balance_at_request' => 10, 'withdrawal_type' => 'balance_only', 'status' => 'pending', 'request_reason' => 'Other', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
        ]);
        DB::table('employee_retention_transactions')->insert(['id' => 1, 'employee_id' => 1, 'retention_setting_id' => 21, 'transaction_type' => 'payroll_deduction', 'amount' => 10]);
    }

    private function seedCompanyLoans(): void
    {
        DB::table('company_loan_requests')->insert([
            ['id' => 41, 'employee_id' => 1, 'requested_amount' => 100, 'requested_term_months' => 2, 'purpose' => 'Test', 'status' => 'pending', 'department_approval_status' => 'approved', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
            ['id' => 42, 'employee_id' => 3, 'requested_amount' => 100, 'requested_term_months' => 2, 'purpose' => 'Other', 'status' => 'pending', 'department_approval_status' => 'approved', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
        ]);
    }

    private function seedAccountCharges(): void
    {
        DB::table('employee_charge_categories')->insert(['id' => 1, 'code' => 'other', 'name' => 'Other']);
        DB::table('employee_charge_authorization_requests')->insert([
            ['id' => 61, 'employee_id' => 1, 'reference_no' => 'AC-1', 'category' => 'other', 'total_amount' => 100, 'installment_amount' => 50, 'number_of_installments' => 2, 'filed_at' => '2026-11-01 00:00:00', 'status' => 'pending_employee_authorization', 'workflow_stage' => 'employee_authorization', 'department_approval_status' => null],
            ['id' => 62, 'employee_id' => 3, 'reference_no' => 'AC-2', 'category' => 'other', 'total_amount' => 100, 'installment_amount' => 50, 'number_of_installments' => 2, 'filed_at' => '2026-11-01 00:00:00', 'status' => 'pending_employee_authorization', 'workflow_stage' => 'employee_authorization', 'department_approval_status' => null],
        ]);
    }

    private function seedIssuedItems(): void
    {
        DB::table('company_items')->insert(['id' => 1, 'item_name' => 'Laptop', 'category' => 'IT', 'default_value' => 1000, 'is_active' => 1]);
        DB::table('employee_issued_items')->insert([
            ['id' => 71, 'employee_id' => 1, 'company_item_id' => 1, 'quantity' => 1, 'returned_quantity' => 0, 'lost_quantity' => 0, 'damaged_quantity' => 0, 'date_issued' => '2026-11-01', 'issued_by' => 1, 'status' => 'issued', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
            ['id' => 72, 'employee_id' => 3, 'company_item_id' => 1, 'quantity' => 1, 'returned_quantity' => 0, 'lost_quantity' => 0, 'damaged_quantity' => 0, 'date_issued' => '2026-11-01', 'issued_by' => 1, 'status' => 'issued', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
        ]);
    }

    private function seedCashAdvanceAdditionalDeduction(): void
    {
        DB::table('employee_account_charges')->insert([
            ['id' => 81, 'employee_id' => 1, 'source_type' => 'cash_advance', 'source_id' => 11, 'approved_amount' => 100, 'remaining_balance' => 100, 'deduction_per_payroll' => 10, 'status' => 'active'],
            ['id' => 82, 'employee_id' => 3, 'source_type' => 'cash_advance', 'source_id' => 12, 'approved_amount' => 120, 'remaining_balance' => 90, 'deduction_per_payroll' => 12, 'status' => 'active'],
        ]);
        DB::table('cash_advance_additional_deduction_requests')->insert([
            ['id' => 81, 'employee_account_charge_id' => 81, 'employee_id' => 1, 'requested_amount' => 5, 'requested_effective_date' => '2026-11-15', 'status' => 'pending', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00'],
            ['id' => 82, 'employee_account_charge_id' => 82, 'employee_id' => 3, 'requested_amount' => 7, 'requested_effective_date' => '2026-11-30', 'status' => 'approved', 'created_at' => '2026-11-02 00:00:00', 'updated_at' => '2026-11-02 00:00:00'],
        ]);
        DB::table('cash_advances')->insert([
            ['id' => 11, 'employee_id' => 1, 'requested_amount' => 100, 'approved_amount' => 100, 'purpose' => 'Test', 'requested_at' => '2026-11-01 00:00:00', 'status' => 'approved', 'existing_balance_amount' => 0],
            ['id' => 12, 'employee_id' => 3, 'requested_amount' => 120, 'approved_amount' => 120, 'purpose' => 'Test 2', 'requested_at' => '2026-11-02 00:00:00', 'status' => 'approved', 'existing_balance_amount' => 0],
        ]);
    }

    private function seedCompanyLoanAdditionalDeduction(): void
    {
        DB::table('company_loan_requests')->insert(['id' => 82, 'employee_id' => 2, 'requested_amount' => 100, 'requested_term_months' => 2, 'purpose' => 'Test', 'status' => 'approved', 'approved_amount' => 100, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
        DB::table('company_loan_additional_deduction_requests')->insert(['id' => 82, 'company_loan_request_id' => 82, 'employee_id' => 2, 'emloan_id' => 0, 'requested_amount' => 5, 'requested_effective_period' => '2026-11-15', 'status' => 'pending', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
    }

    private function seedRetentionStopRequests(): void
    {
        DB::table('employee_retention_requests')->insert(['id' => 83, 'reference_no' => 'RET-83', 'employee_id' => 1, 'approved_setting_id' => 83, 'deduction_amount' => 10, 'total_amount' => 100, 'deduction_type' => 'fixed_amount', 'mode_of_payment' => 'payroll_deduction', 'purpose' => 'Test', 'status' => 'approved', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
        DB::table('employee_retention_settings')->insert(['id' => 83, 'retention_request_id' => 83, 'employee_id' => 1, 'deduction_amount' => 10, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'status' => 'active']);
        DB::table('employee_retention_stop_requests')->insert(['id' => 83, 'retention_request_id' => 83, 'retention_setting_id' => 83, 'employee_id' => 1, 'reference_no' => 'STOP-83', 'stop_reason' => 'Test', 'status' => 'pending_hr', 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
    }

    private function createSchema(): void
    {
        Schema::create('combranch', function (Blueprint $table): void { $table->increments('id')->comment('branch'); $table->string('name')->nullable(); });
        Schema::create('comoffice', function (Blueprint $table): void { $table->increments('id'); $table->unsignedInteger('combranch')->nullable(); $table->string('name')->nullable(); });
        Schema::create('employee', function (Blueprint $table): void { $table->increments('id'); $table->string('ecode')->nullable(); $table->string('fname')->nullable(); $table->string('mname')->nullable(); $table->string('lname')->nullable(); $table->unsignedInteger('branch')->nullable(); $table->unsignedInteger('dept')->nullable(); $table->unsignedInteger('empos')->nullable(); $table->unsignedTinyInteger('emrem')->default(1); });
        Schema::create('muser', function (Blueprint $table): void { $table->increments('id'); $table->string('fullname')->nullable(); $table->string('username')->nullable(); $table->string('uname')->nullable(); $table->unsignedInteger('employee_id')->nullable(); $table->string('account_context')->nullable(); });
        Schema::create('government_loan_agencies', function (Blueprint $table): void { $table->id(); $table->string('name')->nullable(); $table->string('code')->nullable(); });
        Schema::create('government_loan_types', function (Blueprint $table): void { $table->id(); $table->string('name')->nullable(); $table->string('code')->nullable(); });
        Schema::create('deduction', function (Blueprint $table): void { $table->increments('id'); $table->string('name')->nullable(); $table->string('code')->nullable(); });
        Schema::create('emloan', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedInteger('employee')->nullable(); $table->unsignedInteger('deduction')->nullable(); });
        Schema::create('government_loans', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->unsignedBigInteger('government_loan_agency_id'); $table->unsignedBigInteger('government_loan_type_id'); $table->string('application_reference')->nullable(); $table->date('application_date')->nullable(); $table->decimal('requested_principal', 14, 2)->default(0); $table->dateTime('filed_at')->nullable(); $table->string('status')->nullable(); $table->string('agency_status')->nullable(); $table->string('employee_name_snapshot')->nullable(); $table->string('department_snapshot')->nullable(); $table->decimal('fees', 14, 2)->default(0); $table->decimal('penalties', 14, 2)->default(0); $table->decimal('prior_balance', 14, 2)->default(0); $table->timestamps(); });
        Schema::create('government_loan_transactions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('government_loan_id')->nullable();
        });
        Schema::create('cash_advances', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->decimal('requested_amount', 12, 2)->default(0); $table->decimal('approved_amount', 12, 2)->nullable(); $table->text('purpose')->nullable(); $table->dateTime('requested_at')->nullable(); $table->string('status')->nullable(); $table->decimal('existing_balance_amount', 12, 2)->nullable(); $table->string('filing_gate_status')->nullable(); $table->timestamps(); });
        Schema::create('employee_account_charges', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedInteger('employee_id')->nullable(); $table->string('source_type')->nullable(); $table->unsignedBigInteger('source_id')->nullable(); $table->decimal('approved_amount', 12, 2)->default(0); $table->decimal('remaining_balance', 12, 2)->default(0); $table->decimal('paid_amount', 12, 2)->default(0); $table->decimal('deduction_per_payroll', 12, 2)->default(0); $table->decimal('additional_recurring_deduction', 12, 2)->default(0); $table->string('status')->nullable(); $table->timestamps(); });
        Schema::create('employee_account_charge_schedules', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedBigInteger('employee_account_charge_id')->nullable(); $table->string('status')->nullable(); $table->date('scheduled_deduction_date')->nullable(); $table->integer('installment_sequence')->nullable(); $table->decimal('scheduled_amount', 12, 2)->default(0); $table->decimal('deducted_amount', 12, 2)->default(0); $table->decimal('remaining_after', 12, 2)->default(0); $table->date('due_date')->nullable(); $table->timestamps(); });
        Schema::create('employee_account_charge_deductions', fn (Blueprint $table) => $table->bigIncrements('id'));
        Schema::create('employee_account_charge_histories', fn (Blueprint $table) => $table->bigIncrements('id'));
        Schema::create('cash_advance_additional_deduction_requests', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedBigInteger('employee_account_charge_id')->nullable(); $table->unsignedInteger('employee_id')->nullable(); $table->decimal('requested_amount', 12, 2)->default(0); $table->date('requested_effective_date')->nullable(); $table->string('status')->nullable(); $table->timestamps(); });
        Schema::create('company_loan_requests', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->decimal('requested_amount', 12, 2)->default(0); $table->unsignedSmallInteger('requested_term_months')->default(1); $table->text('purpose')->nullable(); $table->string('status')->nullable(); $table->decimal('approved_amount', 12, 2)->nullable(); $table->string('department_approval_status')->nullable(); $table->unsignedBigInteger('emloan_id')->nullable(); $table->timestamps(); });
        Schema::create('company_loan_additional_deduction_requests', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedBigInteger('company_loan_request_id')->nullable(); $table->unsignedInteger('employee_id')->nullable(); $table->unsignedBigInteger('emloan_id')->nullable(); $table->decimal('requested_amount', 12, 2)->default(0); $table->string('requested_effective_period')->nullable(); $table->string('status')->nullable(); $table->timestamps(); });
        Schema::create('employee_retention_requests', function (Blueprint $table): void { $table->id(); $table->string('reference_no')->nullable(); $table->unsignedInteger('employee_id'); $table->unsignedBigInteger('approved_setting_id')->nullable(); $table->unsignedInteger('requested_by_user_id')->nullable(); $table->decimal('deduction_amount', 12, 2)->default(0); $table->decimal('deduction_percentage', 8, 2)->nullable(); $table->decimal('total_amount', 12, 2)->nullable(); $table->string('deduction_type')->nullable(); $table->string('deduction_method')->nullable(); $table->string('mode_of_payment')->nullable(); $table->string('payment_schedule')->nullable(); $table->string('deduction_frequency')->nullable(); $table->string('payroll_coverage_type')->nullable(); $table->string('retention_type')->nullable(); $table->text('purpose')->nullable(); $table->string('status')->nullable(); $table->string('request_origin')->nullable(); $table->string('employee_name_snapshot')->nullable(); $table->string('employee_code_snapshot')->nullable(); $table->dateTime('employee_approved_at')->nullable(); $table->dateTime('operations_manager_approved_at')->nullable(); $table->string('operations_manager_status')->nullable(); $table->string('employee_acknowledgment_status')->nullable(); $table->timestamps(); });
        Schema::create('employee_retention_settings', function (Blueprint $table): void { $table->id(); $table->unsignedBigInteger('retention_request_id')->nullable(); $table->unsignedInteger('employee_id'); $table->decimal('deduction_amount', 12, 2)->default(0); $table->decimal('deduction_percentage', 8, 2)->nullable(); $table->string('deduction_method')->nullable(); $table->string('deduction_frequency')->nullable(); $table->string('payroll_coverage_type')->nullable(); $table->string('status')->nullable(); $table->dateTime('started_at')->nullable(); $table->dateTime('ended_at')->nullable(); $table->dateTime('stopped_at')->nullable(); $table->unsignedInteger('stopped_by')->nullable(); $table->unsignedBigInteger('stop_request_id')->nullable(); $table->timestamps(); });
        Schema::create('employee_retention_transactions', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedInteger('employee_id')->nullable(); $table->unsignedBigInteger('retention_setting_id')->nullable(); $table->string('transaction_type')->nullable(); $table->decimal('amount', 12, 2)->default(0); $table->unsignedBigInteger('withdrawal_request_id')->nullable(); $table->timestamps(); });
        Schema::create('employee_retention_schedules', fn (Blueprint $table) => $table->bigIncrements('id'));
        Schema::create('employee_retention_request_histories', fn (Blueprint $table) => $table->bigIncrements('id'));
        Schema::create('employee_retention_withdrawal_requests', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->unsignedBigInteger('retention_setting_id')->nullable(); $table->decimal('requested_amount', 12, 2)->default(0); $table->decimal('current_balance_at_request', 12, 2)->default(0); $table->string('withdrawal_type')->nullable(); $table->string('status')->nullable(); $table->string('request_reason')->nullable(); $table->unsignedInteger('operations_manager_employee_id')->nullable(); $table->string('operations_manager_status')->nullable(); $table->timestamps(); });
        Schema::create('employee_retention_stop_requests', function (Blueprint $table): void { $table->id(); $table->unsignedBigInteger('retention_request_id')->nullable(); $table->unsignedBigInteger('retention_setting_id')->nullable(); $table->unsignedInteger('employee_id')->nullable(); $table->string('reference_no')->nullable(); $table->text('stop_reason')->nullable(); $table->string('status')->nullable(); $table->timestamps(); });
        Schema::create('employee_charge_authorization_requests', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->string('reference_no')->nullable(); $table->string('category')->nullable(); $table->decimal('total_amount', 12, 2)->default(0); $table->decimal('installment_amount', 12, 2)->default(0); $table->integer('number_of_installments')->default(0); $table->dateTime('filed_at')->nullable(); $table->string('status')->nullable(); $table->string('workflow_stage')->nullable(); $table->string('department_approval_status')->nullable(); $table->unsignedBigInteger('employee_account_charge_id')->nullable(); $table->timestamps(); });
        Schema::create('employee_charge_authorization_histories', function (Blueprint $table): void { $table->bigIncrements('id'); $table->unsignedBigInteger('request_id')->nullable(); $table->timestamps(); });
        Schema::create('employee_charge_categories', function (Blueprint $table): void { $table->id(); $table->string('code')->nullable(); $table->string('name')->nullable(); });
        Schema::create('company_items', function (Blueprint $table): void { $table->id(); $table->string('item_name')->nullable(); $table->string('category')->nullable(); $table->decimal('default_value', 12, 2)->nullable(); $table->boolean('is_active')->default(true); $table->timestamps(); });
        Schema::create('employee_issued_items', function (Blueprint $table): void { $table->id(); $table->unsignedInteger('employee_id'); $table->unsignedBigInteger('company_item_id'); $table->unsignedInteger('quantity')->default(1); $table->unsignedInteger('returned_quantity')->default(0); $table->unsignedInteger('lost_quantity')->default(0); $table->unsignedInteger('damaged_quantity')->default(0); $table->date('date_issued')->nullable(); $table->unsignedInteger('issued_by')->nullable(); $table->string('item_condition')->nullable(); $table->text('remarks')->nullable(); $table->string('status')->nullable(); $table->date('date_returned')->nullable(); $table->unsignedInteger('returned_by')->nullable(); $table->timestamps(); });
    }

    private function dropFixtures(): void
    {
        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function invoke(string $controller, string $method, array $filters): JsonResponse
    {
        /** @var JsonResponse $response */
        $response = app($controller)->{$method}(Request::create('/', 'GET', $filters));
        self::assertSame(200, $response->getStatusCode(), $response->getContent());
        return $response;
    }

    private function ids(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $rows = $payload['data']['list'] ?? $payload['data'] ?? [];
        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    private function historyIds(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        return array_map(static fn (array $row): int => (int) $row['id'], $payload['data']['history'] ?? []);
    }

    private function expectValidationFailure(string $controller, string $method, array $filters): void
    {
        try {
            $this->invoke($controller, $method, $filters);
            self::fail($controller.'::'.$method.' accepted an invalid organizational filter.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertNotEmpty($exception->errors());
        }
    }
}
