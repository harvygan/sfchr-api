<?php

namespace Tests\Feature\Authorization;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Employee\EmployeeAccountLifecycleService;
use RuntimeException;

class EmployeeDeletionContextTest extends AuthorizationContextTestCase
{
    public function test_employee_only_account_is_deleted_by_lifecycle_service(): void
    {
        $this->employee(80);
        $account = $this->account(UserModel::CONTEXT_EMPLOYEE, 80, 'delete-employee');

        $deleted = app(EmployeeAccountLifecycleService::class)
            ->deleteEmployeeAccount(EmployeeModel::findOrFail(80));

        $this->assertSame(1, $deleted);
        $this->assertFalse(UserModel::whereKey($account->id)->exists());
    }

    public function test_linked_backoffice_account_blocks_employee_account_deletion(): void
    {
        $this->employee(81);
        $employeeAccount = $this->account(UserModel::CONTEXT_EMPLOYEE, 81, 'employee-delete-blocked');
        $backOffice = $this->account(UserModel::CONTEXT_BACK_OFFICE, 81, 'admin-delete-blocker');

        try {
            app(EmployeeAccountLifecycleService::class)
                ->deleteEmployeeAccount(EmployeeModel::findOrFail(81));
            $this->fail('Expected linked Back Office account to block deletion.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Back Office', $exception->getMessage());
        }

        $this->assertTrue(UserModel::whereKey($employeeAccount->id)->exists());
        $this->assertTrue(UserModel::whereKey($backOffice->id)->exists());
    }

    public function test_backoffice_only_link_blocks_employee_deletion(): void
    {
        $this->employee(82);
        $backOffice = $this->account(UserModel::CONTEXT_BACK_OFFICE, 82, 'admin-only-link');

        try {
            app(EmployeeAccountLifecycleService::class)
                ->deleteEmployeeAccount(EmployeeModel::findOrFail(82));
            $this->fail('Expected linked Back Office account to block deletion.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $this->assertTrue(UserModel::whereKey($backOffice->id)->exists());
    }
}
