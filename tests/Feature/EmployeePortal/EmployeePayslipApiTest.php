<?php

declare(strict_types=1);

namespace Tests\Feature\EmployeePortal;

use App\Http\Controllers\Employee_Pages\EmployeePayslipController;
use App\Http\Mobile\Controllers\EmployeePortal\EmployeePayslipApiController;
use App\Http\Mobile\Middleware\EmployeePayslipResponseBoundary;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePayslipPresenter;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Payroll\EmployeePayslipReadService;
use App\Services\Memo\MemoRestrictionService;
use App\Services\System\ActivityLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Tests\TestCase;

final class EmployeePayslipApiTest extends TestCase
{
    private bool $allowPayslipPermission = true;

    protected function setUp(): void
    {
        parent::setUp();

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
        Schema::create('employee', function ($table): void {
            $table->increments('id');
            $table->string('ecode')->nullable();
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
        Schema::create('payperiordrec', function ($table): void {
            $table->increments('id');
            $table->string('title')->nullable();
        });

        DB::table('employee')->insert([
            'id' => 9001,
            'ecode' => 'SYNTH-9001',
            'fname' => 'Synthetic',
            'mname' => '',
            'lname' => 'Employee',
        ]);
        DB::table('payperiordrec')->insert(['id' => 1, 'title' => '15th of the Month']);
        DB::table('benefit')->insert(['id' => 11, 'name' => 'Synthetic benefit']);
        DB::table('deduction')->insert(['id' => 22, 'name' => 'Synthetic deduction']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_history_returns_only_owned_released_runs_with_allowlisted_fields(): void
    {
        $this->releaseRow(9001, 9, 2026, 1, 1, 1200, 'run-a');
        $this->releaseRow(9001, 9, 2026, 1, 3, 100, 'run-a', 11);
        $this->releaseRow(9001, 9, 2026, 1, 4, 50, 'run-a', 22);
        $this->releaseRow(9001, 9, 2026, 1, 1, 9999, 'draft', null, false);
        $this->releaseRow(9002, 9, 2026, 1, 1, 8888, 'foreign');

        $response = $this->controller($this->authorizedPolicy())
            ->index($this->request('/api/me/payslips?per_page=10'));

        $body = $this->body($response);
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($body['ok']);
        self::assertSame(1, $body['data']['pagination']['total']);
        self::assertSame(1, $body['data']['items'][0]['id']);
        self::assertSame([
            'id', 'month', 'month_label', 'year', 'period', 'title',
            'coverage_type', 'coverage_from', 'coverage_to', 'run_label',
        ], array_keys($body['data']['items'][0]));
        self::assertSame([1], array_column($body['data']['items'], 'id'));
        self::assertPrivateHeaders($response);
    }

    public function test_history_is_newest_first_and_rejects_unbounded_page_size(): void
    {
        $this->releaseRow(9001, 8, 2026, 1, 1, 100, 'older');
        $this->releaseRow(9001, 9, 2026, 1, 1, 100, 'newer');

        $response = $this->controller($this->authorizedPolicy())
            ->index($this->request('/api/me/payslips?page=1&per_page=1'));
        $body = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, $body['data']['pagination']['total']);
        self::assertSame(1, $body['data']['pagination']['per_page']);
        self::assertSame(9, $body['data']['items'][0]['month']);

        $invalid = $this->controller($this->authorizedPolicy())
            ->index($this->request('/api/me/payslips?per_page=51'));
        self::assertSame(422, $invalid->getStatusCode());
        self::assertPrivateHeaders($invalid);
    }

    public function test_owned_detail_reuses_employee_web_projection_and_mobile_allowlist(): void
    {
        $this->releaseRow(9001, 9, 2026, 1, 1, 1200, 'run-a');
        $this->releaseRow(9001, 9, 2026, 1, 3, 100, 'run-a', 11);
        $this->releaseRow(9001, 9, 2026, 1, 4, 50, 'run-a', 22, true, 12);

        $response = $this->controller($this->authorizedPolicy())
            ->show($this->request('/api/me/payslips/1'), '1');
        $body = $this->body($response);
        $data = $body['data'];
        $expectedPeriod = [
            'month' => 9,
            'month_label' => 'September',
            'year' => 2026,
            'period' => 1,
            'title' => '15th of the Month',
            'coverage_type' => 'cutoff',
            'coverage_from' => '2026-09-01',
            'coverage_to' => '2026-09-15',
            'run_label' => 'Regular Cut-Off - Sep 1, 2026 to Sep 15, 2026 - Run 66b1eb',
        ];

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['period', 'summary', 'earnings', 'deductions'], array_keys($data));
        self::assertSame($expectedPeriod, $data['period']);
        self::assertSame([
            'basic_salary', 'other_earnings', 'gross_pay', 'total_deductions', 'net_pay',
        ], array_keys($data['summary']));
        self::assertNumericJsonAmount(1200.0, $data['summary']['basic_salary']);
        self::assertNumericJsonAmount(100.0, $data['summary']['other_earnings']);
        self::assertNumericJsonAmount(1300.0, $data['summary']['gross_pay']);
        self::assertNumericJsonAmount(50.0, $data['summary']['total_deductions']);
        self::assertNumericJsonAmount(1250.0, $data['summary']['net_pay']);
        self::assertCount(2, $data['earnings']);
        self::assertSame(['label', 'category', 'amount'], array_keys($data['earnings'][0]));
        self::assertSame('Basic Salary', $data['earnings'][0]['label']);
        self::assertSame('Base pay', $data['earnings'][0]['category']);
        self::assertNumericJsonAmount(1200.0, $data['earnings'][0]['amount']);
        self::assertSame(['label', 'category', 'amount'], array_keys($data['earnings'][1]));
        self::assertSame('Synthetic benefit', $data['earnings'][1]['label']);
        self::assertSame('Benefit', $data['earnings'][1]['category']);
        self::assertNumericJsonAmount(100.0, $data['earnings'][1]['amount']);
        self::assertCount(1, $data['deductions']);
        self::assertSame(['label', 'category', 'amount'], array_keys($data['deductions'][0]));
        self::assertSame('Synthetic deduction', $data['deductions'][0]['label']);
        self::assertSame('Payroll deduction', $data['deductions'][0]['category']);
        self::assertNumericJsonAmount(50.0, $data['deductions'][0]['amount']);
        self::assertArrayNotHasKey('employee', $data);
        self::assertArrayNotHasKey('employer_contributions', $data['summary']);
        self::assertArrayNotHasKey('employer_amount', $data['earnings'][0]);
        self::assertArrayNotHasKey('paytype', $data['earnings'][0]);
        self::assertArrayNotHasKey('payid', $data['earnings'][0]);
        self::assertArrayNotHasKey('employer_amount', $data['deductions'][0]);
        self::assertPrivateHeaders($response);

        // Exercise the existing web controller against the same synthetic rows.
        // Its period/run wrappers and full detail projection are compared with
        // the pre-extraction employee-facing contract, while mobile remains
        // restricted to its separate presenter allowlist above.
        $activityLogger = Mockery::mock(ActivityLogger::class);
        $activityLogger->shouldReceive('write')->once();
        $webUser = new UserModel();
        $webUser->setAttribute('employee_id', 9001);
        Auth::setUser($webUser);

        $webController = new EmployeePayslipController($activityLogger, new EmployeePayslipReadService());
        $periods = $webController->periods(Request::create(
            '/employee_page/employee-pay-slip/periods?month=09&year=2026',
            'GET',
        ))->getData(true);
        self::assertSame([
            ['id' => 1, 'coverage_type' => 'cutoff', 'value' => '1|cutoff', 'title' => '15th of the Month'],
        ], $periods['periods']);

        $runs = $webController->runs(Request::create(
            '/employee_page/employee-pay-slip/runs?month=09&year=2026&period=1&coverage_type=cutoff',
            'GET',
        ))->getData(true)['runs'];
        self::assertCount(1, $runs);
        self::assertSame(['key', 'label'], array_keys($runs[0]));
        self::assertSame('Regular Cut-Off - Sep 1, 2026 to Sep 15, 2026 - Run 66b1eb', $runs[0]['label']);

        $webDetail = $webController->show(Request::create('/employee_page/employee-pay-slip/show', 'GET', [
            'month' => '09',
            'year' => '2026',
            'period' => '1',
            'coverage_type' => 'cutoff',
            'run' => $runs[0]['key'],
        ]))->getData(true);

        self::assertSame(['employee', 'period', 'summary', 'earnings', 'deductions', 'utility_breakdown'], array_keys($webDetail));
        self::assertSame('Synthetic  Employee', $webDetail['employee']['name']);
        self::assertSame('15th of the Month', $webDetail['period']['title']);
        self::assertSame($expectedPeriod, $webDetail['period']);
        self::assertSame([
            'basic_salary', 'other_earnings', 'gross_pay', 'total_deductions',
            'employer_contributions', 'net_pay',
        ], array_keys($webDetail['summary']));
        self::assertNumericJsonAmount(1200.0, $webDetail['summary']['basic_salary']);
        self::assertNumericJsonAmount(100.0, $webDetail['summary']['other_earnings']);
        self::assertNumericJsonAmount(1300.0, $webDetail['summary']['gross_pay']);
        self::assertNumericJsonAmount(50.0, $webDetail['summary']['total_deductions']);
        self::assertNumericJsonAmount(12.0, $webDetail['summary']['employer_contributions']);
        self::assertNumericJsonAmount(1250.0, $webDetail['summary']['net_pay']);
        self::assertCount(2, $webDetail['earnings']);
        self::assertSame(
            ['label', 'category', 'amount', 'paytype', 'payid'],
            array_keys($webDetail['earnings'][0]),
        );
        self::assertSame('Basic Salary', $webDetail['earnings'][0]['label']);
        self::assertSame('Base pay', $webDetail['earnings'][0]['category']);
        self::assertNumericJsonAmount(1200.0, $webDetail['earnings'][0]['amount']);
        self::assertSame(1, $webDetail['earnings'][0]['paytype']);
        self::assertNull($webDetail['earnings'][0]['payid']);
        self::assertSame(
            ['label', 'category', 'amount', 'paytype', 'payid'],
            array_keys($webDetail['earnings'][1]),
        );
        self::assertSame('Synthetic benefit', $webDetail['earnings'][1]['label']);
        self::assertSame('Benefit', $webDetail['earnings'][1]['category']);
        self::assertNumericJsonAmount(100.0, $webDetail['earnings'][1]['amount']);
        self::assertSame(3, $webDetail['earnings'][1]['paytype']);
        self::assertSame(11, $webDetail['earnings'][1]['payid']);
        self::assertCount(1, $webDetail['deductions']);
        self::assertSame(
            ['label', 'category', 'amount', 'employer_amount', 'paytype', 'payid'],
            array_keys($webDetail['deductions'][0]),
        );
        self::assertSame('Synthetic deduction', $webDetail['deductions'][0]['label']);
        self::assertSame('Payroll deduction', $webDetail['deductions'][0]['category']);
        self::assertNumericJsonAmount(50.0, $webDetail['deductions'][0]['amount']);
        self::assertNumericJsonAmount(12.0, $webDetail['deductions'][0]['employer_amount']);
        self::assertSame(4, $webDetail['deductions'][0]['paytype']);
        self::assertSame(22, $webDetail['deductions'][0]['payid']);
        self::assertSame(['Regular Days', 'Allowances'], array_column($webDetail['utility_breakdown']['earnings'], 'label'));
        self::assertSame(['Gross Pay', 'Gross Pay'], array_column($webDetail['utility_breakdown']['earnings'], 'category'));
        self::assertNumericJsonAmount(1200.0, $webDetail['utility_breakdown']['earnings'][0]['amount']);
        self::assertNumericJsonAmount(100.0, $webDetail['utility_breakdown']['earnings'][1]['amount']);
        self::assertSame(['Other Charges'], array_column($webDetail['utility_breakdown']['deductions'], 'label'));
        self::assertNumericJsonAmount(50.0, $webDetail['utility_breakdown']['deductions'][0]['amount']);
        self::assertNumericJsonAmount(12.0, $webDetail['utility_breakdown']['deductions'][0]['employer_amount']);
    }

    public function test_foreign_and_missing_detail_ids_return_identical_generic_404(): void
    {
        $this->releaseRow(9002, 9, 2026, 1, 1, 1000, 'foreign');

        $controller = $this->controller($this->authorizedPolicy(2));
        $foreign = $controller->show($this->request('/api/me/payslips/1'), '1');
        $missing = $controller->show($this->request('/api/me/payslips/9999'), '9999');

        self::assertSame(404, $foreign->getStatusCode());
        self::assertSame(404, $missing->getStatusCode());
        self::assertSame($foreign->getContent(), $missing->getContent());
        self::assertSame(
            ['ok' => false, 'message' => 'Resource not found.'],
            $this->body($foreign),
        );
        self::assertPrivateHeaders($foreign);
        self::assertPrivateHeaders($missing);
    }

    public function test_employee_selectors_and_unknown_query_keys_are_rejected(): void
    {
        $response = $this->controller($this->authorizedPolicy())
            ->index($this->request('/api/me/payslips?employee_id=9002'));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            ['ok' => false, 'message' => 'Validation failed.', 'errors' => ['query' => ['The supplied value is invalid.']]],
            $this->body($response),
        );
        self::assertPrivateHeaders($response);
    }

    public function test_permission_and_memo_restrictions_fail_closed_with_private_errors(): void
    {
        $this->allowPayslipPermission = false;
        $response = $this->controller($this->authorizedPolicy(0))
            ->index($this->request('/api/me/payslips'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Access denied.'], $this->body($response));
        self::assertPrivateHeaders($response);

        $this->allowPayslipPermission = true;
        $suspended = $this->controller($this->authorizedPolicy(1, suspended: true))
            ->index($this->request('/api/me/payslips'));
        self::assertSame(403, $suspended->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Access denied.'], $this->body($suspended));
        self::assertPrivateHeaders($suspended);

        $failedMemoLookup = Mockery::mock(MemoRestrictionService::class);
        $failedMemoLookup->shouldReceive('employeeIsSuspended')
            ->once()
            ->with(Mockery::type(EmployeeModel::class))
            ->andThrow(new \RuntimeException('synthetic restricted failure detail'));
        $failedMemoLookup->shouldNotReceive('employeeNeedsAttention');
        $unavailable = $this->controller(new EmployeePortalAccessPolicy(
            new EmployeeContextResolver(),
            $failedMemoLookup,
        ))->index($this->request('/api/me/payslips'));
        self::assertSame(503, $unavailable->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Service temporarily unavailable.'], $this->body($unavailable));
        self::assertPrivateHeaders($unavailable);
    }

    public function test_invalid_detail_id_and_missing_authentication_are_denied_before_lookup(): void
    {
        $response = $this->controller($this->authorizedPolicy())
            ->show($this->request('/api/me/payslips/0'), '0');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Validation failed.', $this->body($response)['message']);
        self::assertSame(0, DB::table('payrelease')->count());
        self::assertPrivateHeaders($response);

        $missingContext = $this->controller($this->authorizedPolicy(0))
            ->index(Request::create('/api/me/payslips', 'GET'));
        self::assertSame(401, $missingContext->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Authentication required.'], $this->body($missingContext));
        self::assertSame(0, DB::table('payrelease')->count());
        self::assertPrivateHeaders($missingContext);
    }

    public function test_response_boundary_normalizes_auth_and_protocol_errors_and_merges_vary(): void
    {
        $boundary = new EmployeePayslipResponseBoundary(new EmployeePortalJsonResponder());
        $unauthorized = $boundary->handle(
            $this->request('/api/me/payslips'),
            static fn (): JsonResponse => new JsonResponse(
                ['ok' => false, 'message' => 'Invalid token secret detail'],
                401,
                ['Vary' => 'Accept'],
            ),
        );
        $forbidden = $boundary->handle(
            $this->request('/api/me/payslips'),
            static fn (): JsonResponse => new JsonResponse(['message' => 'role internals'], 403),
        );

        self::assertSame(401, $unauthorized->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Authentication required.'], $this->body($unauthorized));
        self::assertStringContainsString('Accept', (string) $unauthorized->headers->get('Vary'));
        self::assertStringContainsString('Authorization', (string) $unauthorized->headers->get('Vary'));
        self::assertSame(403, $forbidden->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Access denied.'], $this->body($forbidden));
        self::assertPrivateHeaders($unauthorized);
        self::assertPrivateHeaders($forbidden);
        self::assertSame(1, substr_count(strtolower((string) $unauthorized->headers->get('Vary')), 'authorization'));

        $tooManyRequests = $boundary->handle(
            $this->request('/api/me/payslips'),
            static fn (): JsonResponse => new JsonResponse(['message' => 'internal'], 429, [
                'Retry-After' => '60',
            ]),
        );
        self::assertSame(429, $tooManyRequests->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Too many requests.'], $this->body($tooManyRequests));
        self::assertSame('60', $tooManyRequests->headers->get('Retry-After'));
        self::assertPrivateHeaders($tooManyRequests);

        $methodNotAllowed = $boundary->handle(
            $this->request('/api/me/payslips'),
            static fn (): JsonResponse => new JsonResponse(['message' => 'internal'], 405, [
                'Allow' => 'GET',
            ]),
        );
        self::assertSame(405, $methodNotAllowed->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'Method not allowed.'], $this->body($methodNotAllowed));
        self::assertSame('GET', $methodNotAllowed->headers->get('Allow'));
        self::assertPrivateHeaders($methodNotAllowed);
    }

    public function test_response_boundary_preserves_success_and_leaves_unrelated_paths_alone(): void
    {
        $boundary = new EmployeePayslipResponseBoundary(new EmployeePortalJsonResponder());
        $success = $boundary->handle(
            $this->request('/api/me/payslips'),
            static fn (): JsonResponse => new JsonResponse(['ok' => true, 'data' => ['items' => []]], 200),
        );
        $unrelatedResponse = new JsonResponse(['ok' => false, 'message' => 'unchanged'], 403);
        $originalCacheControl = $unrelatedResponse->headers->get('Cache-Control');
        $unrelated = $boundary->handle(
            $this->request('/api/events/my'),
            static fn (): JsonResponse => $unrelatedResponse,
        );

        self::assertSame(200, $success->getStatusCode());
        self::assertSame(['ok' => true, 'data' => ['items' => []]], $this->body($success));
        self::assertPrivateHeaders($success);
        self::assertSame(403, $unrelated->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'unchanged'], $this->body($unrelated));
        self::assertSame($originalCacheControl, $unrelated->headers->get('Cache-Control'));
    }

    private function controller(EmployeePortalAccessPolicy $policy): EmployeePayslipApiController
    {
        return new EmployeePayslipApiController(
            new EmployeeContextResolver(),
            $policy,
            new EmployeePortalJsonResponder(),
            new EmployeePayslipReadService(),
            new EmployeePayslipPresenter(),
        );
    }

    private function authorizedPolicy(
        int $times = 1,
        bool $suspended = false,
        bool $attention = false,
    ): EmployeePortalAccessPolicy
    {
        $memoRestrictions = Mockery::mock(MemoRestrictionService::class);
        $memoRestrictions->shouldReceive('employeeIsSuspended')
            ->times($times)
            ->with(Mockery::type(EmployeeModel::class))
            ->andReturn($suspended);
        $memoRestrictions->shouldReceive('employeeNeedsAttention')
            ->times($suspended ? 0 : $times)
            ->with(Mockery::type(EmployeeModel::class))
            ->andReturn($attention);

        return new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $memoRestrictions);
    }

    private function request(string $uri): Request
    {
        $request = Request::create($uri, 'GET');
        $user = Mockery::mock(UserModel::class)->makePartial();
        $user->shouldReceive('can')
            ->with('employee payslip.view')
            ->andReturn($this->allowPayslipPermission);
        $user->setAttribute('employee_id', 9001);
        $employee = new EmployeeModel();
        $employee->setAttribute('id', 9001);
        $request->attributes->set('mobile_user', $user);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', 71);

        return $request;
    }

    private function releaseRow(
        int $employee,
        int $month,
        int $year,
        int $period,
        int $type,
        float $amount,
        string $run,
        ?int $payId = null,
        bool $released = true,
        float $employerAmount = 0,
    ): int {
        return (int) DB::table('payrelease')->insertGetId([
            'emid' => $employee,
            'lmnth' => $month,
            'lyr' => $year,
            'payprd' => $period,
            'payrel' => $released ? 1 : 0,
            'paytype' => $type,
            'payid' => $payId,
            'eeamt' => $amount,
            'eramt' => $employerAmount,
            'payroll_run_key' => $run,
            'payroll_coverage_type' => 'cutoff',
            'payroll_coverage_from' => '2026-09-01',
            'payroll_coverage_to' => '2026-09-15',
        ]);
    }

    private function body($response): array
    {
        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function assertNumericJsonAmount(float $expected, mixed $actual): void
    {
        self::assertTrue(is_int($actual) || is_float($actual), 'Expected the JSON amount to remain numeric.');
        // One micro-unit is far below a cent, so this tolerates JSON's int/float decoding without masking a cent-level error.
        self::assertEqualsWithDelta($expected, (float) $actual, 0.000001);
    }

    private static function assertPrivateHeaders($response): void
    {
        $cache = strtolower((string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-store', $cache);
        self::assertSame('no-cache', $response->headers->get('Pragma'));
        self::assertStringContainsString('Authorization', (string) $response->headers->get('Vary'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }
}
