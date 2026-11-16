<?php

declare(strict_types=1);

namespace Tests\Feature\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Testing\TestResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class EmployeePayslipHttpPipelineTest extends TestCase
{
    private const TOKEN = 'synthetic-payslip-token';
    private const USER_ID = 7001;
    private const EMPLOYEE_ID = 9001;

    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', DB::getDriverName(), 'The HTTP test must use SQLite.');
        self::assertSame(':memory:', DB::connection()->getDatabaseName(), 'The HTTP test must use an in-memory database.');

        config([
            'employee_payslip_api.enabled' => true,
            'employee_payslip_api.production_enabled' => false,
        ]);

        $this->createSyntheticSchema();
        $this->createEmployees();
        $this->createPayrollRows();
        $this->bindMemoRestrictions();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_registered_history_and_detail_routes_authenticate_and_scope_to_owned_released_payslips(): void
    {
        $this->issueEmployeeToken();

        $history = $this->get('/api/me/payslips?page=1&per_page=10', $this->bearer());
        $history->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.page', 1)
            ->assertJsonPath('data.items.0.id', 1)
            ->assertJsonPath('data.items.0.month', 9)
            ->assertJsonPath('data.items.0.year', 2026);
        $this->assertPrivateHeaders($history);
        self::assertSame(
            ['id', 'month', 'month_label', 'year', 'period', 'title', 'coverage_type', 'coverage_from', 'coverage_to', 'run_label'],
            array_keys($history->json('data.items.0')),
        );

        $detail = $this->get('/api/me/payslips/1', $this->bearer());
        $detail->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.period.title', '15th of the Month')
            ->assertJsonPath('data.summary.basic_salary', 1200)
            ->assertJsonPath('data.summary.other_earnings', 100)
            ->assertJsonPath('data.summary.gross_pay', 1300)
            ->assertJsonPath('data.summary.total_deductions', 50)
            ->assertJsonPath('data.summary.net_pay', 1250);
        $this->assertPrivateHeaders($detail);
        self::assertSame(['period', 'summary', 'earnings', 'deductions'], array_keys($detail->json('data')));
        self::assertArrayNotHasKey('employee', $detail->json('data'));
        self::assertArrayNotHasKey('employer_contributions', $detail->json('data.summary'));
        self::assertCount(2, $detail->json('data.earnings'));
        self::assertCount(1, $detail->json('data.deductions'));
        self::assertSame('Basic Salary', $detail->json('data.earnings.0.label'));
        self::assertSame('Synthetic benefit', $detail->json('data.earnings.1.label'));
        self::assertSame('Synthetic deduction', $detail->json('data.deductions.0.label'));

        $foreign = $this->get('/api/me/payslips/5', $this->bearer());
        $missing = $this->get('/api/me/payslips/9999', $this->bearer());
        self::assertSame(404, $foreign->getStatusCode());
        self::assertSame(404, $missing->getStatusCode());
        self::assertSame($foreign->getContent(), $missing->getContent());
        $this->assertPrivateHeaders($foreign);
        $this->assertPrivateHeaders($missing);

        $selector = $this->get('/api/me/payslips?employee_id=9002', $this->bearer());
        self::assertSame(422, $selector->getStatusCode());
        self::assertSame('Validation failed.', $selector->json('message'));

        $mismatchedSelector = $this->get('/api/me/payslips?emid=9002', $this->bearer());
        self::assertSame(403, $mismatchedSelector->getStatusCode());
        self::assertSame('Access denied.', $mismatchedSelector->json('message'));
    }

    public function test_default_off_gate_and_bearer_authentication_fail_safely(): void
    {
        config(['employee_payslip_api.enabled' => false]);
        $disabled = $this->get('/api/me/payslips');
        self::assertSame(404, $disabled->getStatusCode());
        self::assertSame('Resource not found.', $disabled->json('message'));
        $this->assertPrivateHeaders($disabled);

        config(['employee_payslip_api.enabled' => true]);
        $missing = $this->get('/api/me/payslips');
        self::assertSame(401, $missing->getStatusCode());
        self::assertSame('Authentication required.', $missing->json('message'));
        $this->assertPrivateHeaders($missing);

        $invalid = $this->get('/api/me/payslips', ['Authorization' => 'Bearer invalid-synthetic-token']);
        self::assertSame(401, $invalid->getStatusCode());
        self::assertSame('Authentication required.', $invalid->json('message'));
        $this->assertPrivateHeaders($invalid);
    }

    public function test_missing_permission_is_denied(): void
    {
        $this->issueEmployeeToken(withPermission: false);
        $denied = $this->get('/api/me/payslips', $this->bearer());
        self::assertSame(403, $denied->getStatusCode());
        self::assertSame('Access denied.', $denied->json('message'));
        $this->assertPrivateHeaders($denied);
    }

    public function test_account_employee_mismatch_fails_closed(): void
    {
        $this->issueEmployeeToken(userEmployeeId: 9002, tokenEmployeeId: 9001);
        $mismatched = $this->get('/api/me/payslips', $this->bearer());
        self::assertSame(401, $mismatched->getStatusCode());
        self::assertSame('Authentication required.', $mismatched->json('message'));
        $this->assertPrivateHeaders($mismatched);
    }

    public function test_memo_restriction_remains_enforced_after_real_mobile_authentication(): void
    {
        $this->issueEmployeeToken();
        $memo = Mockery::mock(MemoRestrictionService::class);
        $memo->shouldReceive('employeeIsSuspended')->andReturn(true);
        $memo->shouldNotReceive('employeeNeedsAttention');
        app()->instance(MemoRestrictionService::class, $memo);

        $restricted = $this->get('/api/me/payslips', $this->bearer());
        self::assertSame(403, $restricted->getStatusCode());
        self::assertSame('Access denied.', $restricted->json('message'));
        $this->assertPrivateHeaders($restricted);
    }

    private function createSyntheticSchema(): void
    {
        Schema::create('employee', function ($table): void {
            $table->increments('id');
            $table->string('ecode');
            $table->string('dtrid');
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->unsignedInteger('empos')->nullable();
            $table->unsignedInteger('branch')->nullable();
            $table->unsignedInteger('dept')->nullable();
        });
        Schema::create('emposition', function ($table): void {
            $table->increments('id');
            $table->string('title')->nullable();
        });
        Schema::create('combranch', function ($table): void {
            $table->increments('id');
            $table->string('name')->nullable();
        });
        Schema::create('comoffice', function ($table): void {
            $table->increments('id');
            $table->string('name')->nullable();
        });
        Schema::create('muser', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('account_context')->nullable();
        });
        Schema::create('roles', function ($table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->nullable();
        });
        Schema::create('permissions', function ($table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
            $table->string('permission_context')->nullable();
        });
        Schema::create('model_has_roles', function ($table): void {
            $table->unsignedInteger('role_id');
            $table->string('model_type');
            $table->unsignedInteger('model_id');
        });
        Schema::create('role_has_permissions', function ($table): void {
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('role_id');
        });
        Schema::create('model_has_permissions', function ($table): void {
            $table->unsignedInteger('permission_id');
            $table->string('model_type');
            $table->unsignedInteger('model_id');
        });
        Schema::create('mobile_api_tokens', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('token_hash', 64);
            $table->string('device_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payrelease', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->boolean('payrel')->default(false);
            $table->unsignedTinyInteger('paytype');
            $table->unsignedInteger('payid')->nullable();
            $table->decimal('eeamt', 12, 2)->default(0);
            $table->decimal('eramt', 12, 2)->default(0);
            $table->string('payroll_run_key')->nullable();
            $table->string('payroll_coverage_type')->nullable();
            $table->date('payroll_coverage_from')->nullable();
            $table->date('payroll_coverage_to')->nullable();
            $table->unsignedInteger('government_loan_id')->nullable();
        });
        Schema::create('benefit', function ($table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('deduction', function ($table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('payperiordrec', function ($table): void {
            $table->increments('id');
            $table->string('title')->nullable();
        });
    }

    private function createEmployees(): void
    {
        DB::table('employee')->insert([
            ['id' => 9001, 'ecode' => 'SYNTH-9001', 'dtrid' => 'DTR-9001', 'fname' => 'Synthetic', 'mname' => '', 'lname' => 'Employee'],
            ['id' => 9002, 'ecode' => 'SYNTH-9002', 'dtrid' => 'DTR-9002', 'fname' => 'Other', 'mname' => '', 'lname' => 'Employee'],
        ]);
        DB::table('payperiordrec')->insert(['id' => 1, 'title' => '15th of the Month']);
        DB::table('benefit')->insert(['id' => 11, 'name' => 'Synthetic benefit']);
        DB::table('deduction')->insert(['id' => 22, 'name' => 'Synthetic deduction']);
    }

    private function createPayrollRows(): void
    {
        $this->payrollRow(9001, 1, 1, 1200, 'owned-run');
        $this->payrollRow(9001, 3, 11, 100, 'owned-run');
        $this->payrollRow(9001, 4, 22, 50, 'owned-run');
        $this->payrollRow(9001, 1, null, 9999, 'unreleased-run', false);
        $this->payrollRow(9002, 1, null, 8888, 'foreign-run');
    }

    private function payrollRow(int $employeeId, int $type, ?int $payId, float $amount, string $run, bool $released = true): void
    {
        DB::table('payrelease')->insert([
            'emid' => $employeeId,
            'lmnth' => 9,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => $released ? 1 : 0,
            'paytype' => $type,
            'payid' => $payId,
            'eeamt' => $amount,
            'eramt' => 12,
            'payroll_run_key' => $run,
            'payroll_coverage_type' => 'cutoff',
            'payroll_coverage_from' => '2026-09-01',
            'payroll_coverage_to' => '2026-09-15',
        ]);
    }

    private function issueEmployeeToken(
        bool $withPermission = true,
        int $userEmployeeId = self::EMPLOYEE_ID,
        int $tokenEmployeeId = self::EMPLOYEE_ID,
        string $token = self::TOKEN,
    ): void {
        DB::table('roles')->insert([
            'id' => 101,
            'name' => 'Synthetic Employee',
            'guard_name' => 'web',
            'is_employee_role' => true,
        ]);
        DB::table('permissions')->insert([
            'id' => 201,
            'name' => 'employee payslip.view',
            'guard_name' => 'web',
            'permission_context' => 'employee',
        ]);
        DB::table('muser')->insert([
            'id' => self::USER_ID,
            'employee_id' => $userEmployeeId,
            'account_context' => 'employee',
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 101,
            'model_type' => UserModel::class,
            'model_id' => self::USER_ID,
        ]);
        if ($withPermission) {
            DB::table('role_has_permissions')->insert([
                'permission_id' => 201,
                'role_id' => 101,
            ]);
        }
        DB::table('mobile_api_tokens')->insert([
            'user_id' => self::USER_ID,
            'employee_id' => $tokenEmployeeId,
            'token_hash' => hash('sha256', $token),
            'device_id' => 'synthetic-device',
            'expires_at' => now()->addHour(),
            'revoked_at' => null,
            'last_used_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function bindMemoRestrictions(): void
    {
        $memo = Mockery::mock(MemoRestrictionService::class);
        $memo->shouldReceive('employeeIsSuspended')->andReturn(false);
        $memo->shouldReceive('employeeNeedsAttention')->andReturn(false);
        app()->instance(MemoRestrictionService::class, $memo);
    }

    private function bearer(string $token = self::TOKEN): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function assertPrivateHeaders(TestResponse $response): void
    {
        $cache = strtolower((string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-store', $cache);
        self::assertSame('no-cache', $response->headers->get('Pragma'));
        self::assertStringContainsString('Authorization', (string) $response->headers->get('Vary'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }
}

