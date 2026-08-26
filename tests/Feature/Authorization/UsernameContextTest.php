<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\Authorization\AuthorizationContextReadinessService;

class UsernameContextTest extends AuthorizationContextTestCase
{
    public function test_username_position_requires_and_persists_canonical_position_master_id(): void
    {
        $positionId = \DB::table('emposition')->insertGetId(['title' => 'Payroll Associate']);
        $adminRole = $this->role('Canonical Position Admin', false);
        $operatorRole = $this->role('Canonical Position Operator', false);
        foreach (['view users', 'create users', 'edit users', 'assign roles'] as $name) {
            $operatorRole->givePermissionTo($this->permission($name, Permission::CONTEXT_ADMIN));
        }
        $operator = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'position-operator');
        app(RoleAssignmentService::class)->assign($operator, $operatorRole);

        $base = [
            'role_name' => $adminRole->name,
            'fullname' => 'Position Master User',
            'username' => 'position-master-user',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ];

        $this->actingAs($operator)->postJson('/setup/create-user', $base + [
            'position' => 'Arbitrary Free Text',
        ])->assertStatus(422)->assertJsonValidationErrors('position_id');

        $this->actingAs($operator)->postJson('/setup/create-user', $base + [
            'position_id' => $positionId,
        ])->assertOk();

        $created = UserModel::where('username', 'position-master-user')->firstOrFail();
        $this->assertSame($positionId, (int) $created->position_id);
        $this->assertSame('Payroll Associate', $created->position);

        $load = $this->actingAs($operator)->getJson('/setup/load-user')->assertOk();
        $row = collect($load->json('data.users'))->firstWhere('id', $created->id);
        $this->assertSame($positionId, $row['position_id']);
        $this->assertSame('Payroll Associate', $row['position']);
        $this->assertContains(['id' => $positionId, 'title' => 'Payroll Associate'], $load->json('data.positions'));
    }

    public function test_create_and_edit_reject_roles_from_the_wrong_account_context(): void
    {
        $positionId = \DB::table('emposition')->insertGetId(['title' => 'Tester']);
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
            'position_id' => $positionId,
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
            'position_id' => $positionId,
            'username' => 'linked-employee',
            'password' => '',
            'password_confirmation' => '',
        ])->assertStatus(422);

        $this->assertSame($employeeRole->name, $linked->fresh()->roles()->first()->name);
    }

    public function test_unresolved_target_is_visible_but_cannot_be_normally_updated(): void
    {
        $positionId = \DB::table('emposition')->insertGetId(['title' => 'Tester']);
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
            'position_id' => $positionId,
            'username' => 'unresolved-target',
        ])->assertStatus(409);
    }
}
