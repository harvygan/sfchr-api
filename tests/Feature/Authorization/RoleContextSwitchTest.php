<?php

namespace Tests\Feature\Authorization;

use App\Models\UserManagement\UserModel;

use App\Models\Permission;
use App\Services\Authorization\RoleAssignmentService;

class RoleContextSwitchTest extends AuthorizationContextTestCase
{
    public function test_configured_default_employee_role_cannot_be_renamed_or_reclassified(): void
    {
        $editRoles = $this->permission('edit roles', Permission::CONTEXT_ADMIN);
        $adminRole = $this->role('Administrator', false);
        $adminRole->givePermissionTo($editRoles);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'default-role-owner');
        app(RoleAssignmentService::class)->assign($admin, $adminRole);
        $defaultRole = $this->role('employee', true);

        $this->actingAs($admin)->putJson('/setup/update-level', [
            'role_id' => $defaultRole->id,
            'code' => 'Renamed Employee',
            'is_employee_role' => true,
        ])->assertStatus(422);

        $this->actingAs($admin)->putJson('/setup/update-level', [
            'role_id' => $defaultRole->id,
            'code' => 'employee',
            'is_employee_role' => false,
        ])->assertStatus(422);
    }

    public function test_assigned_role_cannot_switch_context(): void
    {
        $editRoles = $this->permission('edit roles', Permission::CONTEXT_ADMIN);
        $adminRole = $this->role('Administrator', false);
        $adminRole->givePermissionTo($editRoles);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'switch-admin');
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $this->actingAs($admin)->putJson('/setup/update-level', [
            'role_id' => $adminRole->id,
            'code' => $adminRole->name,
            'is_employee_role' => true,
        ])->assertStatus(409)->assertJsonPath('assigned_account_count', 1);
    }

    public function test_unassigned_role_requires_confirmation_then_removes_only_incompatible_permissions(): void
    {
        $editRoles = $this->permission('edit roles', Permission::CONTEXT_ADMIN);
        $employeePermission = $this->permission('employee-only', Permission::CONTEXT_EMPLOYEE);
        $adminPermission = $this->permission('admin-only', Permission::CONTEXT_ADMIN);
        $shared = $this->permission('shared-print', Permission::CONTEXT_SHARED);
        $adminRole = $this->role('Administrator', false);
        $adminRole->givePermissionTo($editRoles);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'switch-owner');
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $target = $this->role('Unassigned Admin Role', false);
        $target->givePermissionTo([$adminPermission, $shared]);

        $payload = [
            'role_id' => $target->id,
            'code' => $target->name,
            'is_employee_role' => true,
        ];

        $this->actingAs($admin)->putJson('/setup/update-level', $payload)
            ->assertStatus(409)
            ->assertJsonPath('requires_confirmation', true)
            ->assertJsonPath('incompatible_permission_count', 1);

        $this->actingAs($admin)->putJson('/setup/update-level', $payload + ['confirm_context_change' => true])
            ->assertOk();

        $target->refresh()->load('permissions');
        $this->assertTrue($target->isEmployeeContext());
        $this->assertTrue($target->hasPermissionTo($shared));
        $this->assertFalse($target->hasPermissionTo($adminPermission));
        $this->assertFalse($target->hasPermissionTo($employeePermission));
    }
}
