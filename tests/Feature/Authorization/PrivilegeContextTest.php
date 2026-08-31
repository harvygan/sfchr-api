<?php

namespace Tests\Feature\Authorization;

use App\Models\UserManagement\UserModel;

use App\Models\Permission;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\Authorization\AuthorizationContextReadinessService;

class PrivilegeContextTest extends AuthorizationContextTestCase
{
    public function test_picker_filters_and_backend_rejects_cross_context_permissions(): void
    {
        $manage = $this->permission('assign permissions', Permission::CONTEXT_ADMIN, 'setup', 'Page');
        $employeePermission = $this->permission('employee feature', Permission::CONTEXT_EMPLOYEE);
        $employeeApprovalPermission = $this->permission('employee approval leave', Permission::CONTEXT_EMPLOYEE, 'approval', 'Permission');
        $adminPermission = $this->permission('admin feature', Permission::CONTEXT_ADMIN);
        $shared = $this->permission('employee official business print', Permission::CONTEXT_SHARED);
        $adminRole = $this->role('Privilege Admin', false);
        $employeeRole = $this->role('Privilege Employee', true);
        $adminRole->givePermissionTo($manage);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'priv-admin');
        app(RoleAssignmentService::class)->assign($admin, $adminRole);

        $employeeResponse = $this->actingAs($admin)->getJson('/setup/privileges/'.$employeeRole->id)->assertOk();
        $employeeNames = collect($employeeResponse->json('data.permissions'))->pluck('name');
        $this->assertTrue($employeeNames->contains($employeePermission->name));
        $this->assertTrue($employeeNames->contains($shared->name));
        $this->assertFalse($employeeNames->contains($adminPermission->name));

        $adminResponse = $this->actingAs($admin)->getJson('/setup/privileges/'.$adminRole->id)->assertOk();
        $adminNames = collect($adminResponse->json('data.permissions'))->pluck('name');
        $this->assertTrue($adminNames->contains($adminPermission->name));
        $this->assertTrue($adminNames->contains($shared->name));
        $this->assertFalse($adminNames->contains($employeePermission->name));
        $this->assertFalse($adminNames->contains($employeeApprovalPermission->name));

        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $employeeRole->id,
            'permissions' => [$employeePermission->id, $adminPermission->id],
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $employeeRole->id,
            'permissions' => [$employeePermission->id, $shared->id],
        ])->assertOk();

        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $adminRole->id,
            'permissions' => [$manage->id, $adminPermission->id, $shared->id],
        ])->assertOk();

        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $adminRole->id,
            'permissions' => [$manage->id, $adminPermission->id, $employeePermission->id],
        ])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_unresolved_permission_is_warned_excluded_and_rejected(): void
    {
        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
        $enforce->down();
        app(AuthorizationContextReadinessService::class)->forgetCached();

        $manage = $this->permission('assign permissions', Permission::CONTEXT_ADMIN, 'setup', 'Page');
        $role = $this->role('Transition Privilege Admin', false);
        $role->givePermissionTo($manage);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'transition-priv-admin');
        app(RoleAssignmentService::class)->assign($admin, $role);
        $unresolved = Permission::create([
            'name' => 'unresolved transition permission',
            'guard_name' => 'web',
            'permission_context' => null,
            'group' => 'setup',
            'sub_group' => 'Page',
        ]);

        $response = $this->actingAs($admin)->getJson('/setup/privileges/'.$role->id)->assertOk();
        $this->assertNotContains($unresolved->id, collect($response->json('data.permissions'))->pluck('id')->all());
        $this->assertContains($unresolved->id, collect($response->json('data.unresolved_permissions'))->pluck('id')->all());

        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $role->id,
            'permissions' => [$manage->id, $unresolved->id],
        ])->assertStatus(422);
    }

    public function test_unresolved_role_cannot_open_or_save_privileges(): void
    {
        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
        $enforce->down();
        app(AuthorizationContextReadinessService::class)->forgetCached();

        $manage = $this->permission('assign permissions', Permission::CONTEXT_ADMIN, 'setup', 'Page');
        $adminRole = $this->role('Resolved Privilege Operator', false);
        $adminRole->givePermissionTo($manage);
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'unresolved-role-operator');
        app(RoleAssignmentService::class)->assign($admin, $adminRole);
        $unresolvedRole = \App\Models\Role::create([
            'name' => 'Unresolved Managed Role',
            'guard_name' => 'web',
            'is_employee_role' => null,
        ]);

        $this->actingAs($admin)->getJson('/setup/privileges/'.$unresolvedRole->id)->assertStatus(409);
        $this->actingAs($admin)->postJson('/setup/privileges/save', [
            'role_id' => $unresolvedRole->id,
            'permissions' => [],
        ])->assertStatus(422);
    }
}
