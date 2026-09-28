<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Controllers\Pages\Transactions\GovernmentLoanController;
use App\Models\GovernmentLoan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class GovernmentLoanAdminListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Government Loan admin list tests require disposable MariaDB.');
        }
        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());

        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
        });
        Schema::create('government_loan_agencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
        });
        Schema::create('government_loan_types', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('government_loan_agency_id');
            $table->string('code')->nullable();
            $table->string('name');
        });
        Schema::create('government_loans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('government_loan_agency_id');
            $table->unsignedBigInteger('government_loan_type_id');
            $table->unsignedInteger('department_approver_employee_id')->nullable();
            $table->string('application_reference')->nullable();
            $table->string('official_loan_reference')->nullable();
            $table->string('employee_name_snapshot')->nullable();
            $table->decimal('requested_principal', 14, 2);
            $table->string('status');
            $table->string('agency_status');
            $table->timestamps();
        });
        Schema::create('government_loan_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('government_loan_id');
            $table->decimal('amount', 14, 2);
            $table->string('transaction_type');
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('government_loans');
        Schema::dropIfExists('government_loan_transactions');
        Schema::dropIfExists('government_loan_types');
        Schema::dropIfExists('government_loan_agencies');
        Schema::dropIfExists('employee');
        parent::tearDown();
    }

    public function test_all_pending_without_agency_filter_returns_all_pending_admin_rows(): void
    {
        DB::table('employee')->insert([
            ['id' => 1, 'ecode' => 'EMP-001', 'fname' => 'Alice', 'lname' => 'Santos'],
            ['id' => 2, 'ecode' => 'EMP-002', 'fname' => 'Ben', 'lname' => 'Reyes'],
            ['id' => 3, 'ecode' => 'EMP-003', 'fname' => 'Cara', 'lname' => 'Cruz'],
            ['id' => 4, 'ecode' => 'EMP-004', 'fname' => 'Dan', 'lname' => 'Garcia'],
            ['id' => 5, 'ecode' => 'EMP-005', 'fname' => 'Eli', 'lname' => 'Lim'],
            ['id' => 6, 'ecode' => 'EMP-006', 'fname' => 'Faye', 'lname' => 'Tan'],
            ['id' => 7, 'ecode' => 'EMP-007', 'fname' => 'Gio', 'lname' => 'Uy'],
            ['id' => 8, 'ecode' => 'EMP-008', 'fname' => 'Hana', 'lname' => 'Dizon'],
        ]);
        $agencyId = DB::table('government_loan_agencies')->insertGetId(['code' => 'AG-A', 'name' => 'Agency A']);
        $typeId = DB::table('government_loan_types')->insertGetId(['government_loan_agency_id' => $agencyId, 'code' => 'TYPE-A', 'name' => 'Loan A']);
        DB::table('government_loans')->insert([
            ['employee_id' => 1, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-001', 'official_loan_reference' => 'OFF-001', 'employee_name_snapshot' => 'Alice Santos', 'requested_principal' => 1000, 'status' => 'pending_admin', 'agency_status' => 'pending'],
            ['employee_id' => 2, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-002', 'official_loan_reference' => 'OFF-002', 'employee_name_snapshot' => 'Ben Reyes', 'requested_principal' => 2000, 'status' => 'pending_admin', 'agency_status' => 'approved'],
            ['employee_id' => 5, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-005', 'official_loan_reference' => 'OFF-005', 'employee_name_snapshot' => 'Eli Lim', 'requested_principal' => 5000, 'status' => 'pending_admin', 'agency_status' => 'declined'],
            ['employee_id' => 3, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-003', 'official_loan_reference' => 'OFF-003', 'employee_name_snapshot' => 'Cara Cruz', 'requested_principal' => 3000, 'status' => 'active', 'agency_status' => 'approved'],
            ['employee_id' => 4, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-004', 'official_loan_reference' => 'OFF-004', 'employee_name_snapshot' => 'Dan Garcia', 'requested_principal' => 4000, 'status' => 'completed', 'agency_status' => 'approved'],
            ['employee_id' => 6, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-006', 'official_loan_reference' => 'OFF-006', 'employee_name_snapshot' => 'Faye Tan', 'requested_principal' => 6000, 'status' => 'pending_department_approval', 'agency_status' => 'pending'],
            ['employee_id' => 7, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-007', 'official_loan_reference' => 'OFF-007', 'employee_name_snapshot' => 'Gio Uy', 'requested_principal' => 7000, 'status' => 'rejected', 'agency_status' => 'declined'],
            ['employee_id' => 8, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'application_reference' => 'APP-008', 'official_loan_reference' => 'OFF-008', 'employee_name_snapshot' => 'Hana Dizon', 'requested_principal' => 8000, 'status' => 'cancelled', 'agency_status' => 'declined'],
        ]);

        $controller = $this->app->make(GovernmentLoanController::class);

        foreach ([
            ['status' => 'pending_admin', 'agency_status' => 'all'],
            ['status' => 'pending_admin'],
            ['status' => 'pending_admin', 'agency_status' => ''],
        ] as $parameters) {
            $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', $parameters));
            $rows = $response->getData(true)['data'];
            self::assertCount(3, $rows);
            self::assertSame(['approved', 'declined', 'pending'], collect($rows)->pluck('agency_status')->sort()->values()->all());
        }

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'pending_admin', 'agency_status' => 'pending']));
        self::assertCount(1, $response->getData(true)['data']);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'pending_admin', 'agency_status' => 'approved']));
        self::assertCount(1, $response->getData(true)['data']);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'pending_admin', 'agency_status' => 'declined']));
        self::assertCount(1, $response->getData(true)['data']);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'active']));
        self::assertCount(1, $response->getData(true)['data']);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'completed']));
        self::assertCount(1, $response->getData(true)['data']);

        foreach (['all' => 8, 'pending' => 4, 'pending_department_approval' => 1, 'rejected' => 1, 'cancelled' => 1] as $status => $expectedCount) {
            $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => $status]));
            self::assertCount($expectedCount, $response->getData(true)['data']);
        }
    }

    public function test_all_status_and_combined_search_cover_employee_agency_type_and_reference(): void
    {
        DB::table('employee')->insert([
            ['id' => 1, 'ecode' => 'EMP-001', 'fname' => 'Alice', 'lname' => 'Santos'],
            ['id' => 2, 'ecode' => 'EMP-002', 'fname' => 'Ben', 'lname' => 'Reyes'],
        ]);
        $agencyA = DB::table('government_loan_agencies')->insertGetId(['code' => 'AG-A', 'name' => 'Agency A']);
        $agencyB = DB::table('government_loan_agencies')->insertGetId(['code' => 'AG-B', 'name' => 'Agency B']);
        $typeA = DB::table('government_loan_types')->insertGetId(['government_loan_agency_id' => $agencyA, 'code' => 'TYPE-A', 'name' => 'Housing Loan']);
        $typeB = DB::table('government_loan_types')->insertGetId(['government_loan_agency_id' => $agencyB, 'code' => 'TYPE-B', 'name' => 'Calamity Loan']);
        DB::table('government_loans')->insert([
            ['employee_id' => 1, 'government_loan_agency_id' => $agencyA, 'government_loan_type_id' => $typeA, 'application_reference' => 'APP-ALICE', 'official_loan_reference' => 'OFF-ALICE', 'employee_name_snapshot' => 'Alice Santos', 'requested_principal' => 1000, 'status' => 'pending_admin', 'agency_status' => 'pending'],
            ['employee_id' => 2, 'government_loan_agency_id' => $agencyB, 'government_loan_type_id' => $typeB, 'application_reference' => 'APP-BEN', 'official_loan_reference' => 'OFF-BEN', 'employee_name_snapshot' => 'Ben Reyes', 'requested_principal' => 2000, 'status' => 'active', 'agency_status' => 'approved'],
        ]);

        $controller = $this->app->make(GovernmentLoanController::class);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'all']));
        self::assertCount(2, $response->getData(true)['data']);

        foreach ([
            ['search' => 'EMP-001'],
            ['search' => 'Alice Santos'],
            ['search' => 'Agency B'],
            ['search' => 'Calamity Loan'],
            ['search' => 'OFF-BEN'],
        ] as $parameters) {
            $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', $parameters + ['status' => 'all']));
            self::assertCount(1, $response->getData(true)['data']);
        }

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'pending_admin', 'search' => 'Alice']));
        self::assertCount(1, $response->getData(true)['data']);

        $response = $controller->list(Request::create('/transaction/government-loans/list', 'GET', ['status' => 'pending_admin', 'search' => 'Ben']));
        self::assertCount(0, $response->getData(true)['data']);
    }
}
