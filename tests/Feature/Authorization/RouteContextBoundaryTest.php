<?php

namespace Tests\Feature\Authorization;

use App\Services\Authorization\RoleAssignmentService;
use App\Models\UserManagement\UserModel;
use App\Models\EmployeeModel;

class RouteContextBoundaryTest extends AuthorizationContextTestCase
{
    public function test_amazing_employee_and_amazing_admin_are_isolated_by_context_not_name(): void
    {
        $this->employee(30);
        $employeeRole = $this->role('Amazing Employee', true);
        $adminRole = $this->role('Amazing Admin', false);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 30, 'amazing-employee');
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'amazing-admin');
        app(RoleAssignmentService::class)->assign($employee, $employeeRole);
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $this->actingAs($employee)->get('/_context-test/employee')->assertOk()->assertSee('employee-ok');
        $this->actingAs($employee)->get('/_context-test/backoffice')->assertForbidden();
        $this->actingAs($admin)->get('/_context-test/backoffice')->assertOk()->assertSee('backoffice-ok');
        $this->actingAs($admin)->get('/_context-test/employee')->assertForbidden();

        $employeeRole->update(['name' => 'Renamed Completely']);
        $this->actingAs($employee->fresh())->get('/_context-test/employee')->assertOk();

        $this->employee(31);
        $currentEmployee = $this->account(UserModel::CONTEXT_EMPLOYEE, 31, 'current-employee-role');
        app(RoleAssignmentService::class)->assign($currentEmployee, $this->role('employee', true));
        $this->actingAs($currentEmployee)->get('/_context-test/employee')->assertOk();
    }

    public function test_linked_backoffice_and_employee_accounts_for_same_person_remain_separate(): void
    {
        $this->employee(32);
        $employeeAccount = $this->account(UserModel::CONTEXT_EMPLOYEE, 32, 'person-employee');
        $backOfficeAccount = $this->account(UserModel::CONTEXT_BACK_OFFICE, 32, 'person-admin');
        app(RoleAssignmentService::class)->assign($employeeAccount, $this->role('Amazing Employee Two', true));
        app(RoleAssignmentService::class)->assign($backOfficeAccount, $this->role('Amazing Admin Two', false));

        $person = EmployeeModel::findOrFail(32);
        $this->assertSame(2, $person->userAccounts()->count());
        $this->assertSame($employeeAccount->id, $person->employeeAccount()->value('muser.id'));
        $this->assertSame([$backOfficeAccount->id], $person->backOfficeAccounts()->pluck('muser.id')->all());

        $this->actingAs($employeeAccount)->get('/_context-test/employee')->assertOk();
        $this->actingAs($employeeAccount)->get('/_context-test/backoffice')->assertForbidden();
        $this->actingAs($backOfficeAccount)->get('/_context-test/backoffice')->assertOk();
        $this->actingAs($backOfficeAccount)->get('/_context-test/employee')->assertForbidden();
    }
}
