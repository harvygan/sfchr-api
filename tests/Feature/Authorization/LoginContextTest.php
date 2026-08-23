<?php

namespace Tests\Feature\Authorization;

use App\Services\Authorization\RoleAssignmentService;
use App\Services\Memo\MemoRestrictionService;
use App\Models\UserManagement\UserModel;

class LoginContextTest extends AuthorizationContextTestCase
{
    public function test_amazing_employee_and_amazing_admin_receive_context_redirects(): void
    {
        $this->mock(MemoRestrictionService::class, function ($mock): void {
            $mock->shouldReceive('employeeIsSuspended')->andReturnFalse();
            $mock->shouldReceive('employeeNeedsAttention')->andReturnFalse();
        });

        $this->employee(40);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 40, 'login-employee');
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'login-admin');
        app(RoleAssignmentService::class)->assign($employee, $this->role('Amazing Employee', true));
        app(RoleAssignmentService::class)->assign($admin, $this->role('Amazing Admin', false));

        $this->postJson('/login', ['username' => 'login-employee', 'password' => 'secret'])
            ->assertOk()
            ->assertJsonPath('redirect', route('employee_page.dashboard'));

        auth()->logout();

        $this->postJson('/login', ['username' => 'login-admin', 'password' => 'secret'])
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));
    }

    public function test_invalid_role_integrity_and_dangling_linkage_are_rejected_without_session(): void
    {
        $this->employee(41);
        $this->employee(42);
        $employeeRole = $this->role('Employee Context', true);
        $adminRole = $this->role('Admin Context', false);

        $zero = $this->account(UserModel::CONTEXT_EMPLOYEE, 41, 'login-zero');
        $this->postJson('/login', ['username' => $zero->username, 'password' => 'secret'])
            ->assertForbidden()
            ->assertJsonPath('message', 'This account is not configured for this application area. Please contact an administrator.');
        $this->assertGuest();

        $multiple = $this->account(UserModel::CONTEXT_EMPLOYEE, 42, 'login-multiple');
        $multiple->assignRole($employeeRole);
        $multiple->assignRole($adminRole);
        $this->postJson('/login', ['username' => $multiple->username, 'password' => 'secret'])->assertForbidden();
        $this->assertGuest();

        $wrong = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'login-wrong');
        $wrong->assignRole($employeeRole);
        $this->postJson('/login', ['username' => $wrong->username, 'password' => 'secret'])->assertForbidden();
        $this->assertGuest();

        $dangling = $this->account(UserModel::CONTEXT_EMPLOYEE, 999, 'login-dangling');
        $dangling->assignRole($employeeRole);
        $this->postJson('/login', ['username' => $dangling->username, 'password' => 'secret'])->assertForbidden();
        $this->assertGuest();
    }

    public function test_employee_linked_backoffice_account_logs_in_and_redirects_to_admin_dashboard(): void
    {
        $this->employee(44);
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, 44, 'linked-admin-login');
        app(RoleAssignmentService::class)->assign($account, $this->role('Linked Amazing Admin', false));

        $this->postJson('/login', ['username' => $account->username, 'password' => 'secret'])
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));
    }
}
