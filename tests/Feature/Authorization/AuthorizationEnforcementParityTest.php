<?php

namespace Tests\Feature\Authorization;

use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use App\Services\Authorization\RoleAssignmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AuthorizationEnforcementParityTest extends AuthorizationContextTestCase
{
    public function test_existing_role_with_missing_permission_target_blocks_enforcement_and_stage_two(): void
    {
        $this->rollbackStageTwo();
        $role = $this->role('Dangling Permission Role', false);
        DB::table('role_has_permissions')->insert(['role_id' => $role->id, 'permission_id' => 999999]);

        $result = app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true);
        $this->assertFalse($result['ready']);
        $this->assertContains('role permission context mismatches exist', $result['failures']);

        $this->assertStageTwoRefuses('role permission context mismatches exist');
        $this->assertFalse(Schema::hasColumn('muser', 'employee_account_employee_id'));
    }

    public function test_missing_user_role_pivot_is_diagnostic_and_nonblocking(): void
    {
        $this->rollbackStageTwo();
        $role = $this->role('Historical Orphan Role', false);
        DB::table('model_has_roles')->insert([
            'role_id' => $role->id,
            'model_type' => UserModel::class,
            'model_id' => 999998,
        ]);
        $permission = $this->permission('employee leave print', 'employee');
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permission->id,
            'model_type' => UserModel::class,
            'model_id' => 999998,
        ]);
        DB::table('role_has_permissions')->insert([
            'permission_id' => $permission->id,
            'role_id' => 999998,
        ]);

        $this->assertTrue(
            app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true)['ready']
        );

        $this->stageTwo()->up();
        $this->assertTrue(Schema::hasColumn('muser', 'employee_account_employee_id'));
        $this->assertDatabaseHas('model_has_roles', ['model_id' => 999998, 'role_id' => $role->id]);
        $this->assertDatabaseHas('model_has_permissions', ['model_id' => 999998, 'permission_id' => $permission->id]);
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 999998, 'permission_id' => $permission->id]);
    }

    public function test_existing_user_with_missing_role_target_blocks(): void
    {
        $this->rollbackStageTwo();
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'missing-role-target');
        DB::table('model_has_roles')->insert([
            'role_id' => 999997,
            'model_type' => UserModel::class,
            'model_id' => $account->id,
        ]);

        $this->assertFalse(
            app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true)['ready']
        );
        $this->assertStageTwoRefuses('account linkage, guard, or role compatibility errors exist');
    }

    public function test_existing_user_with_missing_direct_permission_target_blocks(): void
    {
        $this->rollbackStageTwo();
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'missing-direct-target');
        app(RoleAssignmentService::class)->assign($account, $this->role('Direct Permission Admin', false));
        DB::table('model_has_permissions')->insert([
            'permission_id' => 999996,
            'model_type' => UserModel::class,
            'model_id' => $account->id,
        ]);

        $this->assertFalse(
            app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true)['ready']
        );
        $this->assertStageTwoRefuses('direct permission context mismatches exist');
    }

    public function test_wrong_guard_and_manifest_divergence_block_enforcement(): void
    {
        $this->rollbackStageTwo();
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'employee leave print',
            'guard_name' => 'api',
            'permission_context' => 'employee',
        ]);
        $role = $this->role('Wrong Guard Admin', false);
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'wrong-guard-admin');
        app(RoleAssignmentService::class)->assign($account, $role);
        DB::table('role_has_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permissionId]);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permissionId,
            'model_type' => UserModel::class,
            'model_id' => $account->id,
        ]);

        $result = app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true);
        $this->assertFalse($result['ready']);
        $this->assertContains('role permission context mismatches exist', $result['failures']);
        $this->assertContains('direct permission context mismatches exist', $result['failures']);
        $this->assertContains('permission manifest mismatches exist', $result['failures']);
        $this->assertStageTwoRefuses('permission manifest mismatches exist');
    }

    public function test_known_permission_with_wrong_valid_context_blocks_enforcement(): void
    {
        $this->rollbackStageTwo();
        DB::table('permissions')->insert([
            'name' => 'employee leave print',
            'guard_name' => 'web',
            'permission_context' => 'admin',
        ]);

        $result = app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true);
        $this->assertFalse($result['ready']);
        $this->assertContains('permission manifest mismatches exist', $result['failures']);
    }

    private function assertStageTwoRefuses(string $message): void
    {
        try {
            $this->stageTwo()->up();
            $this->fail('Expected Stage 2 preconditions to reject the fixture.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function rollbackStageTwo(): void
    {
        $this->stageTwo()->down();
    }

    private function stageTwo(): object
    {
        return require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
    }
}
