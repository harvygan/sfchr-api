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
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
        });
        Schema::create('government_loan_agencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('government_loan_types', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('government_loan_agency_id');
            $table->string('name');
        });
        Schema::create('government_loans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('government_loan_agency_id');
            $table->unsignedBigInteger('government_loan_type_id');
            $table->unsignedInteger('department_approver_employee_id')->nullable();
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
        DB::table('employee')->insert([['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4], ['id' => 5]]);
        $agencyId = DB::table('government_loan_agencies')->insertGetId(['name' => 'Agency']);
        $typeId = DB::table('government_loan_types')->insertGetId(['government_loan_agency_id' => $agencyId, 'name' => 'Loan']);
        DB::table('government_loans')->insert([
            ['employee_id' => 1, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'requested_principal' => 1000, 'status' => 'pending_admin', 'agency_status' => 'pending'],
            ['employee_id' => 2, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'requested_principal' => 2000, 'status' => 'pending_admin', 'agency_status' => 'approved'],
            ['employee_id' => 5, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'requested_principal' => 5000, 'status' => 'pending_admin', 'agency_status' => 'declined'],
            ['employee_id' => 3, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'requested_principal' => 3000, 'status' => 'active', 'agency_status' => 'approved'],
            ['employee_id' => 4, 'government_loan_agency_id' => $agencyId, 'government_loan_type_id' => $typeId, 'requested_principal' => 4000, 'status' => 'completed', 'agency_status' => 'approved'],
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
    }
}
