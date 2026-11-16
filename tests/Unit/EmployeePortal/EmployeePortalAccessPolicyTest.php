<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EmployeePortalAccessPolicyTest extends TestCase
{
    public function test_allows_exact_server_permission_for_the_bound_employee(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest([
            'employee_id' => '999', 'emid' => '999', 'permission' => 'employee admin',
        ]);
        $user->expects(self::once())->method('can')->with('employee payslip.view')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')->with($employee)->willReturn(false);
        $restriction->expects(self::once())->method('employeeNeedsAttention')->with($employee)->willReturn(false);

        (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
            ->assertEmployeeAccess($request, 'employee payslip.view');
    }

    public function test_empty_or_malformed_permission_fails_closed(): void
    {
        foreach (['', ' employee payslip.view', "employee payslip.view\nother"] as $permission) {
            [$request, $user] = $this->authenticatedRequest();
            $user->expects(self::never())->method('can');
            $restriction = $this->createMock(MemoRestrictionService::class);
            $restriction->expects(self::never())->method('employeeIsSuspended');

            try {
                (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
                    ->assertEmployeeAccess($request, $permission);
                self::fail('Expected invalid permission to be denied.');
            } catch (AuthorizationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_permission_denial_stops_before_restriction_queries(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->with('employee payslip.view')->willReturn(false);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');

        $this->expectException(AuthorizationException::class);
        (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
            ->assertEmployeeAccess($request, 'employee payslip.view');
    }

    public function test_suspension_denies_access_without_checking_other_restrictions(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')->with($employee)->willReturn(true);
        $restriction->expects(self::never())->method('employeeNeedsAttention');

        $this->expectException(AuthorizationException::class);
        (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
            ->assertEmployeeAccess($request, 'employee payslip.view');
    }

    public function test_required_memo_attention_denies_standard_access(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')->with($employee)->willReturn(false);
        $restriction->expects(self::once())->method('employeeNeedsAttention')->with($employee)->willReturn(true);

        $this->expectException(AuthorizationException::class);
        (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
            ->assertEmployeeAccess($request, 'employee payslip.view');
    }

    public function test_unapproved_nonstandard_mode_is_denied(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::never())->method('can');
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::never())->method('employeeIsSuspended');

        $this->expectException(AuthorizationException::class);
        (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
            ->assertEmployeeAccess($request, 'employee memo.view', 'restricted_memo');
    }

    public function test_restriction_lookup_failure_fails_closed_with_safe_503(): void
    {
        [$request, $user] = $this->authenticatedRequest();
        $user->expects(self::once())->method('can')->willReturn(true);
        $restriction = $this->createMock(MemoRestrictionService::class);
        $restriction->expects(self::once())->method('employeeIsSuspended')
            ->willThrowException(new \RuntimeException('SQLSTATE secret C:\\private\\db.log'));

        try {
            (new EmployeePortalAccessPolicy(new EmployeeContextResolver(), $restriction))
                ->assertEmployeeAccess($request, 'employee payslip.view');
            self::fail('Expected restriction lookup failure.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->getStatusCode());
            self::assertStringNotContainsString('SQLSTATE', $exception->getMessage());
            self::assertStringNotContainsString('private', $exception->getMessage());
        }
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
}