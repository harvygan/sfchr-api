<?php

namespace Tests\Feature\Authorization;

use App\Http\Controllers\Pages\Setup\EmployeeController;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Employee\EmployeeAccountResolution;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;

class EmployeeProvisioningRoleTest extends AuthorizationContextTestCase
{
    public function test_new_account_gets_one_default_role_and_alternative_employee_role_is_preserved(): void
    {
        $this->employee(50);
        $default = $this->role('employee', true);
        $alternative = $this->role('Amazing Employee', true);
        $employee = EmployeeModel::findOrFail(50);

        $this->invokeSync($employee);
        $account = UserModel::where('employee_id', 50)->firstOrFail();
        $this->assertSame([$default->name], $account->roles()->pluck('name')->all());

        app(RoleAssignmentService::class)->assign($account, $alternative);
        $this->invokeSync($employee);

        $this->assertSame([$alternative->name], $account->fresh()->roles()->pluck('name')->all());
        $this->assertSame(1, $account->fresh()->roles()->count());
    }

    public function test_missing_or_misclassified_default_role_fails_new_provisioning(): void
    {
        $this->employee(51);
        $this->role('employee', false);

        $this->expectException(ValidationException::class);
        $this->invokeSync(EmployeeModel::findOrFail(51));
    }

    public function test_linked_backoffice_account_is_not_reused_by_employee_provisioning(): void
    {
        $this->employee(1);
        $employee = EmployeeModel::findOrFail(1);
        $adminRole = $this->role('Amazing Admin', false);
        $backOffice = $this->account(UserModel::CONTEXT_BACK_OFFICE, 1, 'gtechadmin-fixture');
        app(RoleAssignmentService::class)->assign($backOffice, $adminRole);

        $first = $this->invokeSync($employee);
        $second = $this->invokeSync($employee);

        $this->assertNotSame($backOffice->id, $first->id);
        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $first->account_context);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('gtechadmin-fixture', $backOffice->fresh()->username);
        $this->assertSame(UserModel::CONTEXT_BACK_OFFICE, $backOffice->fresh()->account_context);
        $this->assertSame(2, UserModel::where('employee_id', 1)->count());
    }

    public function test_invalid_default_role_blocks_only_provisioning_not_existing_employee_login(): void
    {
        $this->mock(MemoRestrictionService::class, function ($mock): void {
            $mock->shouldReceive('employeeIsSuspended')->andReturnFalse();
            $mock->shouldReceive('employeeNeedsAttention')->andReturnFalse();
        });

        $this->employee(52);
        $existing = $this->account(UserModel::CONTEXT_EMPLOYEE, 52, 'existing-employee');
        app(RoleAssignmentService::class)->assign($existing, $this->role('Existing Employee Role', true));
        config(['authorization.default_employee_role' => 'missing-provisioning-role']);

        $this->postJson('/login', ['username' => $existing->username, 'password' => 'secret'])
            ->assertOk();
        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(refresh: true)['ready']);
        $this->assertFalse(app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness()['ready']);

        auth()->logout();
        $this->employee(53);

        try {
            $this->invokeSync(EmployeeModel::findOrFail(53));
            $this->fail('Expected provisioning to reject an invalid default Employee role.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }
    }

    private function invokeSync(EmployeeModel $employee): UserModel
    {
        $method = new ReflectionMethod(EmployeeController::class, 'syncEmployeeToUser');
        $method->setAccessible(true);

        $resolution = $method->invoke(app(EmployeeController::class), $employee);
        $this->assertInstanceOf(EmployeeAccountResolution::class, $resolution);

        return $resolution->account;
    }
}
