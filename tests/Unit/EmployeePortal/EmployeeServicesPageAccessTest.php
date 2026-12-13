<?php

declare(strict_types=1);

namespace Tests\Unit\EmployeePortal;

use App\Http\Mobile\Controllers\EmployeePortal\EmployeeServicesApiController;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Http\Request;
use Tests\TestCase;

final class EmployeeServicesPageAccessTest extends TestCase
{
    public function test_catalog_returns_only_pages_allowed_by_source_permissions(): void
    {

        $permissions = [
            'employee government loan filing' => true,
            'employee payslip.view' => true,
            'employee_page.mydtr.view' => true,
        ];
        [$controller, $request] = $this->controller($permissions);

        $response = $controller->pages($request);
        $items = json_decode((string) $response->getContent(), true)['data']['items'];
        $pageKeys = array_column($items, 'service');
        sort($pageKeys);

        self::assertSame([
            'announcements',
            'authorization-to-deduct',
            'government-loans',
            'issued-items',
            'memos',
            'mydtr',
            'payslips',
        ], $pageKeys);
        self::assertSame(200, $response->getStatusCode());
    }

    public function test_restricted_employee_sees_only_memos(): void
    {
        [$controller, $request] = $this->controller([], suspended: true);

        $response = $controller->pages($request);
        $items = json_decode((string) $response->getContent(), true)['data']['items'];

        self::assertSame([['service' => 'memos', 'title' => 'Memos']], $items);
        self::assertSame(200, $response->getStatusCode());
    }

    /** @param array<string, bool> $permissions */
    private function controller(array $permissions, bool $suspended = false): array
    {
        $user = $this->getMockBuilder(UserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['can'])
            ->getMock();
        $user->setAttribute('employee_id', 72);
        $user->method('can')->willReturnCallback(
            static fn (string $permission): bool => $permissions[$permission] ?? false,
        );

        $employee = new EmployeeModel();
        $employee->setAttribute('id', 72);
        $request = Request::create('/api/me/pages', 'GET');
        $request->attributes->set('mobile_user', $user);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', 18);

        $restrictions = $this->createMock(MemoRestrictionService::class);
        $restrictions->expects(self::once())
            ->method('employeeIsSuspended')
            ->with($employee)
            ->willReturn($suspended);
        if ($suspended) {
            $restrictions->expects(self::never())->method('employeeNeedsAttention');
        } else {
            $restrictions->expects(self::once())
                ->method('employeeNeedsAttention')
                ->with($employee)
                ->willReturn(false);
        }

        return [
            new EmployeeServicesApiController(
                new EmployeeContextResolver(),
                new EmployeePortalJsonResponder(),
                $restrictions,
            ),
            $request,
        ];
    }
}
