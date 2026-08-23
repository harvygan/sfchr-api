<?php

namespace Tests\Feature\Authorization;

use App\Models\UserManagement\UserModel;

use App\Models\Permission;
use App\Services\Authorization\RoleAssignmentService;

class RibbonContextTest extends AuthorizationContextTestCase
{
    public function test_employee_and_admin_ribbons_are_selected_by_context(): void
    {
        $this->employee(70);
        $employeeRole = $this->role('Name Does Not Matter', true);
        $adminRole = $this->role('Amazing Admin', false);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 70, 'ribbon-employee');
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'ribbon-admin');
        app(RoleAssignmentService::class)->assign($employee, $employeeRole);
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $this->actingAs($employee);
        $employeeHtml = view('shared.ribbon-parent')->render();
        $this->assertStringContainsString('data-ribbon="employee-dashboard"', $employeeHtml);
        $this->assertStringNotContainsString('data-ribbon="setup"', $employeeHtml);

        $setup = $this->permission('setup', Permission::CONTEXT_ADMIN);
        $adminRole->givePermissionTo($setup);
        $this->actingAs($admin);
        $adminHtml = view('shared.ribbon-parent')->render();
        $this->assertStringContainsString('data-ribbon="setup"', $adminHtml);
        $this->assertStringNotContainsString('data-ribbon="employee-dashboard"', $adminHtml);
    }
}
