<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\Authorization\AuthorizationContextReadinessService;

class UsernameContextTest extends AuthorizationContextTestCase
{
    public function test_create_and_edit_reject_roles_from_the_wrong_account_context(): void
    {
        $adminRole = $this->role('Amazing Admin', false);
        $employeeRole = $this->role('Amazing Employee', true);
        $operatorRole = $this->role('User Administrator', false);
        foreach (['create users', 'edit users', 'assign roles'] as $name) {
            $operatorRole->givePermissionTo($this->permission($name, Permission::CONTEXT_ADMIN));
        }
        $operator = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'user-operator');
        app(RoleAssignmentService::class)->assign($operator, $operatorRole);

        $payload = [
            'role_name' => $employeeRole->name,
            'fullname' => 'Manipulated Admin',
            'position' => 'Tester',
            'username' => 'manipulated-admin',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ];

        $this->actingAs($operator)->postJson('/setup/create-user', $payload)->assertStatus(422);
        $this->assertFalse(UserModel::where('username', 'manipulated-admin')->exists());

        $this->actingAs($operator)->postJson('/setup/create-user', array_merge($payload, [
            'role_name' => $adminRole->name,
            'username' => 'valid-admin',
        ]))->assertOk();

        $this->employee(60);
        $linked = $this->account(UserModel::CONTEXT_EMPLOYEE, 60, 'linked-employee');
        app(RoleAssignmentService::class)->assign($linked, $employeeRole);

        $this->actingAs($operator)->putJson('/setup/update-user', [
            'id' => $linked->id,
            'role_name' => $adminRole->name,
            'fullname' => 'Linked Employee',
            'position' => 'Tester',
            'username' => 'linked-employee',
            'password' => '',
            'password_confirmation' => '',
        ])->assertStatus(422);

        $this->assertSame($employeeRole->name, $linked->fresh()->roles()->first()->name);
    }

    public function test_unresolved_target_is_visible_but_cannot_be_normally_updated(): void
    {
        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
        $enforce->down();
        app(AuthorizationContextReadinessService::class)->forgetCached();

        $operatorRole = $this->role('Transition User Administrator', false);
        foreach (['view users', 'edit users', 'assign roles'] as $name) {
            $operatorRole->givePermissionTo($this->permission($name, Permission::CONTEXT_ADMIN));
        }
        $operator = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'transition-user-operator');
        app(RoleAssignmentService::class)->assign($operator, $operatorRole);
        $unresolved = UserModel::create([
            'username' => 'unresolved-target',
            'uname' => 'unresolved-target',
            'fullname' => 'Unresolved Target',
            'account_context' => null,
        ]);

        $load = $this->actingAs($operator)->getJson('/setup/load-user')->assertOk();
        $row = collect($load->json('data.users'))->firstWhere('id', $unresolved->id);
        $this->assertSame('unresolved', $row['account_context']);

        $this->actingAs($operator)->putJson('/setup/update-user', [
            'id' => $unresolved->id,
            'role_name' => $operatorRole->name,
            'fullname' => 'Unresolved Target',
            'position' => '',
            'username' => 'unresolved-target',
        ])->assertStatus(409);
    }
}
