<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Middleware\EnsureEmployeePortalAccess;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class EnsureEmployeePortalAccessTest extends TestCase
{
    public function test_permitted_request_continues_using_server_permission_and_bound_identity(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest([
            'employee_id' => 999, 'emid' => 999, 'permission' => 'employee admin',
        ]);
        $user->expects(self::once())->method('can')->with('employee payslip.view')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')->with($employee)->willReturn(false);
        $restriction->expects(self::once())->method('employeeNeedsAttention')->with($employee)->willReturn(false);
        $middleware = $this->middleware($restriction);
        $continued = false;

        $response = $middleware->handle($request, static function (Request $nextRequest) use (&$continued, $employee): Response {
            $continued = true;
            self::assertSame($employee, $nextRequest->attributes->get('mobile_employee'));

            return new Response('continued', 200);
        }, 'employee payslip.view');

        self::assertTrue($continued);
        self::assertSame('continued', $response->getContent());
    }

    public function test_missing_context_returns_safe_401_without_continuing(): void
    {
        $request = Request::create('/api/me/payslips');
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        }, 'employee payslip.view');

        self::assertFalse($continued);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Authentication required.', $this->body($response)['message']);
    }

    public function test_missing_permission_returns_safe_403_without_continuing(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::never())->method('can');
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        });

        self::assertFalse($continued);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('Access denied.', $this->body($response)['message']);
    }

    public function test_restriction_returns_403_without_continuing(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')->with($employee)->willReturn(true);
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        }, 'employee payslip.view');

        self::assertFalse($continued);
        self::assertSame(403, $response->getStatusCode());
    }

    public function test_unapproved_mode_returns_403_without_continuing(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::never())->method('can');
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        }, 'employee payslip.view', 'memo_exception');

        self::assertFalse($continued);
        self::assertSame(403, $response->getStatusCode());
    }

    public function test_restriction_exception_is_redacted_and_returns_503(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')
            ->willThrowException(new \RuntimeException('SQLSTATE secret /private/db.log'));
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        }, 'employee payslip.view');

        self::assertFalse($continued);
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('Service temporarily unavailable.', $this->body($response)['message']);
        self::assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        self::assertStringNotContainsString('/private', (string) $response->getContent());
    }

    public function test_unexpected_policy_exception_returns_generic_500(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')
            ->willThrowException(new \RuntimeException('internal path SQLSTATE'));
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');
        $continued = false;
        $response = $this->middleware($restriction)->handle($request, static function () use (&$continued): Response {
            $continued = true;
            return new Response('continued');
        }, 'employee payslip.view');

        self::assertFalse($continued);
        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        self::assertStringNotContainsString('internal path', (string) $response->getContent());
    }

    private function middleware(MemoRestrictionService $restriction): EnsureEmployeePortalAccess
    {
        return new EnsureEmployeePortalAccess(
            new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction),
            new EmployeePortalJsonResponder(),
        );
    }

    private function authenticatedRequest(array $input = []): array
    {
        $user = $this->getMockBuilder(UserModel::class)->disableOriginalConstructor()
            ->onlyMethods(['can'])->getMock();
        $user->setAttribute('employee_id', 41);
        $employee = new EmployeeModel();
        $employee->setAttribute('id', 41);
        $request = Request::create('/api/me/payslips', 'POST', $input);
        $request->attributes->set('mobile_user', $user);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', 73);

        return [$request, $user, $employee];
    }

    private function body(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }
}