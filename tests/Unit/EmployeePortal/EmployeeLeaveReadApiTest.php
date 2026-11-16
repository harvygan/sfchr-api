<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Controllers\EmployeePortal\EmployeeLeaveApiController;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Http\Mobile\Services\EmployeePortal\LeaveReadPresenter;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\UserManagement\UserModel;
use App\Services\Leave\LeaveDurationService;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidationFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeLeaveReadApiTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        $translator = new Translator(new ArrayLoader(), 'en');
        $this->container->instance('translator', $translator);
        $this->container->instance(
            'validator',
            new ValidationFactory($translator, $this->container),
        );

        Facade::setFacadeApplication($this->container);
        Facade::clearResolvedInstance('validator');
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstance('validator');
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_index_scopes_to_bound_employee_and_returns_bounded_paginated_dto(): void
    {
        $rows = [];
        for ($id = 1; $id <= 22; $id++) {
            $rows[] = $this->leave([
                'id' => $id,
                'filingdate' => new \DateTimeImmutable('2026-03-05'),
            ]);
        }
        $rows[] = $this->leave([
            'id' => 99,
            'emid' => 999,
            'filingdate' => new \DateTimeImmutable('2026-03-05'),
        ]);
        $rows[] = $this->leave([
            'id' => 100,
            'filingdate' => new \DateTimeImmutable('2026-02-28'),
        ]);

        $builder = new SyntheticLeaveQueryBuilder($rows);
        $request = Request::create(
            '/api/me/leave?from=2026-03-01&to=2026-03-31&page=2&per_page=10',
            'GET',
        );
        $controller = $this->controller($builder, $request);
        $response = $controller->index($request);
        $body = $this->body($response);

        $expectedColumns = [
            'id',
            'filingdate',
            'dincfdate',
            'dinctdate',
            'noworkday',
            'leavenoday',
            'duration_type',
        ];

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['emid', 41]], $builder->whereCalls);
        self::assertSame([
            ['filingdate', '>=', '2026-03-01'],
            ['filingdate', '<=', '2026-03-31'],
        ], $builder->whereDateCalls);
        self::assertSame(['id'], $builder->orderByDescColumns);
        self::assertSame([10, $expectedColumns, 'page', 2], $builder->paginationArguments);
        self::assertSame(
            ['where', 'whereDate', 'whereDate', 'orderByDesc', 'paginate'],
            $builder->operations,
        );
        self::assertSame(1, $controller->queryCalls);
        self::assertTrue($body['ok']);
        self::assertSame(range(12, 3), array_column($body['data']['items'], 'id'));
        self::assertSame([
            'page' => 2,
            'per_page' => 10,
            'total' => 22,
            'last_page' => 3,
        ], $body['data']['pagination']);
        foreach ($body['data']['items'] as $item) {
            self::assertSame([
                'id',
                'filing_date',
                'inclusive_from',
                'inclusive_to',
                'number_of_working_days',
                'leave_days',
                'duration_type',
                'duration_label',
            ], array_keys($item));
        }
        self::assertStringNotContainsString('999', (string) $response->getContent());
        $this->assertPrivateNoStore($response);
        self::assertSame('Authorization', $response->headers->get('Vary'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_index_rejects_client_employee_selectors_before_querying(): void
    {
        $builder = $this->createMock(Builder::class);
        $request = Request::create('/api/me/leave?employee_id=999', 'GET');
        $controller = $this->controller($builder, $request);

        $response = $controller->index($request);
        $body = $this->body($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, $controller->queryCalls);
        self::assertStringNotContainsString('999', (string) $response->getContent());
        self::assertFalse($body['ok']);
        $this->assertPrivateNoStore($response);
    }

    public function test_missing_mobile_context_returns_safe_401_without_querying(): void
    {
        $builder = $this->createMock(Builder::class);
        $request = Request::create('/api/me/leave', 'GET');
        $controller = $this->controller($builder, $request, withContext: false);

        $response = $controller->index($request);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(
            ['ok' => false, 'message' => 'Authentication required.'],
            $this->body($response),
        );
        self::assertSame(0, $controller->queryCalls);
        $this->assertPrivateNoStore($response);
    }

    public function test_missing_read_permission_returns_safe_403_without_querying(): void
    {
        $builder = $this->createMock(Builder::class);
        $request = Request::create('/api/me/leave', 'GET');
        $controller = $this->controller($builder, $request, permitted: false);

        $response = $controller->index($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(
            ['ok' => false, 'message' => 'Access denied.'],
            $this->body($response),
        );
        self::assertSame(0, $controller->queryCalls);
        $this->assertPrivateNoStore($response);
    }

    public function test_detail_applies_id_and_employee_predicates_before_fetch(): void
    {
        $builder = new SyntheticLeaveQueryBuilder([$this->leave()]);
        $request = Request::create('/api/me/leave/17', 'GET');
        $controller = $this->controller($builder, $request);
        $response = $controller->show($request, 17);
        $body = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['id', 17], ['emid', 41]], $builder->whereCalls);
        self::assertSame([
            'id',
            'filingdate',
            'dincfdate',
            'dinctdate',
            'noworkday',
            'leavenoday',
            'duration_type',
        ], $builder->selectedColumns);
        self::assertSame(['select', 'where', 'where', 'first'], $builder->operations);
        self::assertSame(1, $controller->queryCalls);
        self::assertSame(17, $body['data']['id']);
        self::assertSame([
            'id',
            'filing_date',
            'inclusive_from',
            'inclusive_to',
            'number_of_working_days',
            'leave_days',
            'duration_type',
            'duration_label',
        ], array_keys($body['data']));
        self::assertArrayNotHasKey('emid', $body['data']);
        self::assertArrayNotHasKey('purpose', $body['data']);
        $this->assertPrivateNoStore($response);
    }

    public function test_foreign_and_missing_detail_records_have_identical_generic_404(): void
    {
        $cases = [
            [
                'id' => 51,
                'rows' => [$this->leave([
                    'id' => 51,
                    'emid' => 99,
                ])],
            ],
            [
                'id' => 52,
                'rows' => [],
            ],
        ];
        $responses = [];
        $builders = [];

        foreach ($cases as $case) {
            $builder = new SyntheticLeaveQueryBuilder($case['rows']);
            $request = Request::create('/api/me/leave/'.$case['id'], 'GET');
            $controller = $this->controller($builder, $request);
            $responses[] = $controller->show($request, $case['id']);
            $builders[] = $builder;
        }

        foreach ($cases as $index => $case) {
            self::assertSame(404, $responses[$index]->getStatusCode());
            self::assertSame(
                [['id', $case['id']], ['emid', 41]],
                $builders[$index]->whereCalls,
            );
            self::assertSame([
                'id',
                'filingdate',
                'dincfdate',
                'dinctdate',
                'noworkday',
                'leavenoday',
                'duration_type',
            ], $builders[$index]->selectedColumns);
            self::assertSame(
                ['select', 'where', 'where', 'first'],
                $builders[$index]->operations,
            );
            self::assertStringNotContainsString((string) $case['id'], (string) $responses[$index]->getContent());
            self::assertStringNotContainsString('41', (string) $responses[$index]->getContent());
            $this->assertPrivateNoStore($responses[$index]);
        }

        self::assertSame($responses[0]->getContent(), $responses[1]->getContent());
        self::assertSame(
            ['ok' => false, 'message' => 'Resource not found.'],
            $this->body($responses[0]),
        );
    }

    public function test_invalid_dates_pagination_and_nonpositive_detail_id_return_safe_422(): void
    {
        $builder = $this->createMock(Builder::class);
        $request = Request::create(
            '/api/me/leave?from=2026-02-30&per_page=51',
            'GET',
        );
        $controller = $this->controller($builder, $request);
        $listResponse = $controller->index($request);

        self::assertSame(422, $listResponse->getStatusCode());
        self::assertFalse($this->body($listResponse)['ok']);
        self::assertSame(0, $controller->queryCalls);
        self::assertStringNotContainsString('2026-02-30', (string) $listResponse->getContent());

        $detailRequest = Request::create('/api/me/leave/0', 'GET');
        $detailController = $this->controller($builder, $detailRequest);
        $detailResponse = $detailController->show($detailRequest, 0);

        self::assertSame(422, $detailResponse->getStatusCode());
        self::assertFalse($this->body($detailResponse)['ok']);
        self::assertSame(0, $detailController->queryCalls);
        $this->assertPrivateNoStore($detailResponse);
    }

    public function test_restriction_lookup_failure_returns_generic_private_503(): void
    {
        $builder = $this->createMock(Builder::class);
        $request = Request::create('/api/me/leave', 'GET');
        $controller = $this->controller(
            $builder,
            $request,
            restrictionFailure: true,
        );

        $response = $controller->index($request);

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(
            ['ok' => false, 'message' => 'Service temporarily unavailable.'],
            $this->body($response),
        );
        self::assertSame(0, $controller->queryCalls);
        self::assertStringNotContainsString('Database secret detail', (string) $response->getContent());
        $this->assertPrivateNoStore($response);
    }

    private function controller(
        Builder $builder,
        Request $request,
        bool $permitted = true,
        bool $withContext = true,
        bool $restrictionFailure = false,
    ): TestableEmployeeLeaveApiController {
        $user = $this->getMockBuilder(UserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['can'])
            ->getMock();
        $user->setAttribute('employee_id', 41);
        $user->method('can')
            ->with('view employee leave')
            ->willReturn($permitted);

        $employee = new EmployeeModel();
        $employee->setAttribute('id', 41);

        if ($withContext) {
            $request->attributes->set('mobile_user', $user);
            $request->attributes->set('mobile_employee', $employee);
            $request->attributes->set('mobile_token_id', 73);
        }

        $restriction = $this->createMock(MemoRestrictionService::class);
        if ($restrictionFailure) {
            $restriction->expects(self::once())
                ->method('employeeIsSuspended')
                ->with($employee)
                ->willThrowException(new RuntimeException('Database secret detail.'));
            $restriction->expects(self::never())
                ->method('employeeNeedsAttention');
        } else {
            $restriction->method('employeeIsSuspended')->willReturn(false);
            $restriction->method('employeeNeedsAttention')->willReturn(false);
        }

        $resolver = new EmployeeContextResolver();
        $policy = new EmployeePortalAccessPolicy($resolver, $restriction);

        return new TestableEmployeeLeaveApiController(
            $resolver,
            $policy,
            new EmployeePortalJsonResponder(),
            new LeaveReadPresenter(new LeaveDurationService()),
            $builder,
        );
    }

    private function leave(array $overrides = []): TestApiLeaveFile
    {
        return new TestApiLeaveFile(array_replace([
            'id' => 17,
            'emid' => 41,
            'filingdate' => new \DateTimeImmutable('2026-03-05'),
            'dincfdate' => new \DateTimeImmutable('2026-03-10'),
            'dinctdate' => new \DateTimeImmutable('2026-03-10'),
            'noworkday' => 0.5,
            'leavenoday' => 0.5,
            'duration_type' => 'first_half',
        ], $overrides));
    }

    private function assertPrivateNoStore(Response $response): void
    {
        $directives = array_map(
            'trim',
            explode(',', strtolower((string) $response->headers->get('Cache-Control'))),
        );
        sort($directives);

        self::assertSame(['max-age=0', 'no-store', 'private'], $directives);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
}

/**
 * Supports the read-only fluent calls used by the controller and evaluates
 * predicates against synthetic LeaveFile records without opening a connection.
 */
final class SyntheticLeaveQueryBuilder extends Builder
{
    /** @var list<array<int, mixed>> */
    public array $whereCalls = [];

    /** @var list<array<int, mixed>> */
    public array $whereDateCalls = [];

    /** @var list<string> */
    public array $orderByDescColumns = [];

    /** @var list<string>|null */
    public ?array $selectedColumns = null;

    /** @var list<mixed>|null */
    public ?array $paginationArguments = null;

    /** @var list<string> */
    public array $operations = [];

    /** @var list<LeaveFile> */
    private array $records;

    /**
     * @param list<LeaveFile> $records
     */
    public function __construct(array $records)
    {
        $this->records = $records;
    }

    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        $this->operations[] = 'where';
        $this->whereCalls[] = func_get_args();

        return $this;
    }

    public function whereDate($column, $operator, $value = null, $boolean = 'and')
    {
        $this->operations[] = 'whereDate';
        $this->whereDateCalls[] = func_get_args();

        return $this;
    }

    public function select($columns = ['*'])
    {
        $this->operations[] = 'select';
        $this->selectedColumns = is_array($columns) ? array_values($columns) : [$columns];

        return $this;
    }

    public function orderByDesc($column)
    {
        $this->operations[] = 'orderByDesc';
        $this->orderByDescColumns[] = $column;

        return $this;
    }

    public function paginate($perPage = null, $columns = ['*'], $pageName = 'page', $page = null, $total = null)
    {
        $this->operations[] = 'paginate';
        $this->paginationArguments = func_get_args();
        $perPage = (int) ($perPage ?? 20);
        $page = (int) ($page ?? 1);
        $records = $this->matchingRecords();

        foreach (array_reverse($this->orderByDescColumns) as $column) {
            usort(
                $records,
                fn (LeaveFile $left, LeaveFile $right): int =>
                    (int) $right->getAttribute($column) <=> (int) $left->getAttribute($column),
            );
        }

        $count = is_int($total) ? $total : count($records);

        return new LengthAwarePaginator(
            array_slice($records, max(0, ($page - 1) * $perPage), $perPage),
            $count,
            $perPage,
            $page,
            ['path' => '/api/me/leave', 'pageName' => $pageName],
        );
    }

    public function first($columns = ['*'])
    {
        $this->operations[] = 'first';

        return $this->matchingRecords()[0] ?? null;
    }

    /**
     * @return list<LeaveFile>
     */
    private function matchingRecords(): array
    {
        return array_values(array_filter(
            $this->records,
            fn (LeaveFile $record): bool => $this->matchesWhere($record)
                && $this->matchesDateWhere($record),
        ));
    }

    private function matchesWhere(LeaveFile $record): bool
    {
        foreach ($this->whereCalls as $predicate) {
            $column = $predicate[0] ?? null;
            if (! is_string($column)) {
                return false;
            }

            if (count($predicate) === 2) {
                $operator = '=';
                $expected = $predicate[1];
            } elseif (count($predicate) >= 3) {
                $operator = $predicate[1];
                $expected = $predicate[2];
            } else {
                return false;
            }

            $actual = $record->getAttribute($column);
            $matches = is_numeric($actual) && is_numeric($expected)
                ? (float) $actual === (float) $expected
                : (string) $actual === (string) $expected;

            if ($operator !== '=' || ! $matches) {
                return false;
            }
        }

        return true;
    }

    private function matchesDateWhere(LeaveFile $record): bool
    {
        foreach ($this->whereDateCalls as $predicate) {
            [$column, $operator, $expected] = $predicate;
            $rawDate = $record->getAttribute($column);
            if ($rawDate instanceof \DateTimeInterface) {
                $actual = $rawDate->format('Y-m-d');
            } elseif (is_string($rawDate)) {
                $actual = substr($rawDate, 0, 10);
            } else {
                return false;
            }

            $comparison = strcmp($actual, (string) $expected);
            $matches = match ($operator) {
                '>=' => $comparison >= 0,
                '<=' => $comparison <= 0,
                default => false,
            };

            if (! $matches) {
                return false;
            }
        }

        return true;
    }
}

/**
 * Raw synthetic attributes avoid Eloquent connection/cast setup in unit tests.
 */
final class TestApiLeaveFile extends LeaveFile
{
    public function __construct(private readonly array $fixture)
    {
    }

    public function getKey()
    {
        return $this->fixture['id'] ?? null;
    }

    public function getAttribute($key)
    {
        return $this->fixture[$key] ?? null;
    }
}

/**
 * Supplies a synthetic query builder without booting Laravel or opening a DB.
 */
final class TestableEmployeeLeaveApiController extends EmployeeLeaveApiController
{
    public int $queryCalls = 0;

    public function __construct(
        EmployeeContextResolver $contextResolver,
        EmployeePortalAccessPolicy $accessPolicy,
        EmployeePortalJsonResponder $jsonResponder,
        LeaveReadPresenter $presenter,
        private readonly Builder $builder,
    ) {
        parent::__construct($contextResolver, $accessPolicy, $jsonResponder, $presenter);
    }

    protected function leaveQuery(): Builder
    {
        $this->queryCalls++;

        return $this->builder;
    }
}
