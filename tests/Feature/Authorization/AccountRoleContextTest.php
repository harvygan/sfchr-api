<?php

namespace Tests\Feature\Authorization;

use App\Services\Authorization\AccountContextService;
use App\Services\Authorization\RoleAssignmentService;
use RuntimeException;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use App\Models\Permission;
use App\Models\Role;

class AccountRoleContextTest extends AuthorizationContextTestCase
{
    public function test_employee_and_backoffice_accounts_require_exactly_one_matching_role(): void
    {
        $this->employee(10);
        $employeeRole = $this->role('Amazing Employee', true);
        $adminRole = $this->role('Amazing Admin', false);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 10, 'employee-user');
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'admin-user');

        app(RoleAssignmentService::class)->assign($employee, $employeeRole);
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $this->assertTrue(app(AccountContextService::class)->isEmployee($employee->fresh()));
        $this->assertTrue(app(AccountContextService::class)->isBackOffice($admin->fresh()));

        $this->expectException(RuntimeException::class);
        app(RoleAssignmentService::class)->assign($employee, $adminRole);
    }

    public function test_zero_multiple_wrong_context_and_dangling_accounts_are_invalid(): void
    {
        $this->employee(20);
        $this->employee(22);
        $this->employee(23);
        $employeeRole = $this->role('Employee A', true);
        $adminRole = $this->role('Admin A', false);
        $service = app(AccountContextService::class);

        $zero = $this->account(UserModel::CONTEXT_EMPLOYEE, 20, 'zero');
        $this->assertFalse($service->isEmployee($zero));

        $multiple = $this->account(UserModel::CONTEXT_EMPLOYEE, 22, 'multiple');
        $multiple->assignRole($employeeRole);
        $multiple->assignRole($adminRole);
        $this->assertFalse($service->isEmployee($multiple));

        $wrong = $this->account(UserModel::CONTEXT_EMPLOYEE, 23, 'wrong');
        $wrong->assignRole($adminRole);
        $this->assertFalse($service->isEmployee($wrong));

        $dangling = $this->account(UserModel::CONTEXT_EMPLOYEE, 999, 'dangling');
        $dangling->assignRole($employeeRole);
        $this->assertFalse($service->isEmployee($dangling));
    }

    public function test_database_allows_multiple_linked_backoffice_accounts_but_only_one_employee_account(): void
    {
        $this->employee(21);
        $this->account(UserModel::CONTEXT_BACK_OFFICE, 21, 'admin-one');
        $this->account(UserModel::CONTEXT_BACK_OFFICE, 21, 'admin-two');
        $this->account(UserModel::CONTEXT_EMPLOYEE, 21, 'employee-one');

        $this->assertSame(3, UserModel::where('employee_id', 21)->count());

        $this->expectException(UniqueConstraintViolationException::class);
        $this->account(UserModel::CONTEXT_EMPLOYEE, 21, 'employee-two');
    }

    public function test_null_role_and_permission_contexts_are_unresolved_not_backoffice(): void
    {
        $role = new Role(['name' => 'Unresolved Role', 'guard_name' => 'web', 'is_employee_role' => null]);
        $permission = new Permission(['name' => 'unresolved permission', 'guard_name' => 'web', 'permission_context' => null]);

        try {
            $role->isBackOfficeContext();
            $this->fail('Null role context must not be Back Office.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Role context is unresolved.', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $permission->isCompatibleWithRole($this->role('Resolved Admin Role', false));
    }
}
