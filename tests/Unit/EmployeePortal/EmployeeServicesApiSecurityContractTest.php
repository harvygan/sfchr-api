<?php

declare(strict_types=1);

namespace Tests\Unit\EmployeePortal;

use Tests\TestCase;

final class EmployeeServicesApiSecurityContractTest extends TestCase
{
    public function test_employee_service_routes_remain_scoped_to_employee_tokens(): void
    {
        $routeNames = [
            'api.me.pages.index',
            'api.me.announcements.index',
            'api.me.announcements.show',
            'api.me.memos.index',
            'api.me.memos.respond',
            'api.me.issued_items.index',
            'api.me.payables.index',
            'api.me.government_loans.index',
            'api.me.retention.index',
            'api.me.charge_authorizations.index',
            'api.me.memos.acknowledge',
            'api.me.payables.additional_deduction',
            'api.me.retention.stop',
            'api.me.charge_authorizations.authorize',
        ];

        foreach ($routeNames as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            self::assertNotNull($route, "Expected registered route {$name}.");
            self::assertContains('mobile.auth:self', $route->gatherMiddleware(), "{$name} must be employee-token scoped.");
            self::assertNotContains('RequireEmployeeMobileServiceWrites', $route->gatherMiddleware(), "{$name} must rely on SFCHR permissions and source workflow checks.");
        }

        $source = file_get_contents(app_path('Http/Mobile/Controllers/EmployeePortal/EmployeeServicesApiController.php'));
        self::assertIsString($source);
        self::assertStringContainsString('$this->assertEmployeeAccountAvailable', $source);
        self::assertStringContainsString('$this->contextResolver->requireEmployee', $source);
    }

    public function test_overtime_claim_mobile_mutation_keeps_employee_token_and_source_action(): void
    {
        $route = app('router')->getRoutes()->getByName('api.mobile.filings.overtime_claim');
        self::assertNotNull($route);
        self::assertContains('mobile.auth:self', $route->gatherMiddleware());

        $source = file_get_contents(app_path('Http/Mobile/Controllers/EmployeePortal/EmployeeFilingApiController.php'));
        self::assertIsString($source);
        self::assertStringContainsString("'claimOvertime'", $source);
        self::assertStringContainsString("'claim employee overtime claim'", $source);
    }
}

