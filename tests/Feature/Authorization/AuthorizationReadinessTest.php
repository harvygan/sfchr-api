<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Authorization\RoleAssignmentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AuthorizationReadinessTest extends AuthorizationContextTestCase
{
    private const INVALID_ACCOUNT_MESSAGE = 'This account is not configured for this application area. Please contact an administrator.';

    private const NOT_READY_MESSAGE = 'The application is temporarily unavailable while access configuration is being completed. Please try again later.';

    public function test_stage_one_only_allows_valid_accounts_and_isolates_unresolved_account(): void
    {
        $this->rollbackStageTwo();

        $this->employee(70);
        $employee = $this->account(UserModel::CONTEXT_EMPLOYEE, 70, 'stage-one-employee');
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'stage-one-admin');
        $unresolved = UserModel::create([
            'username' => 'stage-one-unresolved',
            'uname' => 'stage-one-unresolved',
            'fullname' => 'Unresolved',
            'spassword' => bcrypt('secret'),
            'account_context' => null,
        ]);

        app(RoleAssignmentService::class)->assign($employee, $this->role('Stage One Employee', true));
        app(RoleAssignmentService::class)->assign($admin, $this->role('Stage One Admin', false));

        $this->actingAs($employee)->getJson('/_context-test/employee')->assertOk();
        $this->actingAs($admin)->getJson('/_context-test/backoffice')->assertOk();
        $this->actingAs($unresolved)->getJson('/_context-test/backoffice')
            ->assertForbidden()
            ->assertJsonPath('message', self::INVALID_ACCOUNT_MESSAGE);

        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(refresh: true)['ready']);
        $this->assertFalse(app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness()['ready']);
        $this->assertFalse(app(AuthorizationContextDeploymentInspector::class)->inspectCutoverReadiness()['ready']);

        $this->assertSame(0, Artisan::call('authorization:verify-context', ['--mode' => 'runtime']));
        $this->assertSame(1, Artisan::call('authorization:verify-context', ['--mode' => 'enforcement']));
        $this->assertSame(1, Artisan::call('authorization:verify-context', ['--mode' => 'cutover']));
    }

    public function test_stage_two_artifacts_are_not_required_for_runtime(): void
    {
        $this->rollbackStageTwo();
        $this->employee(71);
        $account = $this->account(UserModel::CONTEXT_EMPLOYEE, 71, 'without-stage-two');
        app(RoleAssignmentService::class)->assign($account, $this->role('Without Stage Two', true));

        $this->assertFalse(Schema::hasColumn('muser', 'employee_account_employee_id'));
        $this->actingAs($account)->getJson('/_context-test/employee')->assertOk();
        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(refresh: true)['ready']);
        $this->assertTrue(app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness()['ready']);
        $this->assertFalse(app(AuthorizationContextDeploymentInspector::class)->inspectCutoverReadiness()['ready']);
    }

    public function test_missing_stage_one_column_returns_controlled_503_for_page_and_successful_password_login(): void
    {
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'readiness-admin');
        app(RoleAssignmentService::class)->assign($account, $this->role('Readiness Admin', false));

        Schema::table('permissions', fn ($table) => $table->dropColumn('permission_context'));
        app(AuthorizationContextReadinessService::class)->forgetCached();

        $this->actingAs($account)->getJson('/_context-test/backoffice')
            ->assertStatus(503)
            ->assertJsonPath('message', self::NOT_READY_MESSAGE);

        auth()->logout();
        $this->postJson('/login', ['username' => $account->username, 'password' => 'secret'])
            ->assertStatus(503)
            ->assertJsonPath('message', self::NOT_READY_MESSAGE);
        $this->assertGuest();
    }

    public function test_missing_stage_one_column_has_safe_html_503_and_invalid_account_has_safe_html_403(): void
    {
        $unresolved = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'html-errors');

        $this->actingAs($unresolved)->get('/_context-test/backoffice')
            ->assertForbidden()
            ->assertSee(self::INVALID_ACCOUNT_MESSAGE);

        Schema::table('permissions', fn ($table) => $table->dropColumn('permission_context'));
        app(AuthorizationContextReadinessService::class)->forgetCached();

        $this->actingAs($unresolved)->get('/_context-test/backoffice')
            ->assertStatus(503)
            ->assertSee(self::NOT_READY_MESSAGE);
    }

    public function test_unrelated_unresolved_role_and_permission_do_not_block_valid_account(): void
    {
        $this->rollbackStageTwo();
        $admin = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'resolved-admin');
        app(RoleAssignmentService::class)->assign($admin, $this->role('Resolved Admin', false));

        $unresolvedRole = Role::create([
            'name' => 'Unresolved Role',
            'guard_name' => 'web',
            'is_employee_role' => null,
        ]);
        Permission::create([
            'name' => 'unresolved permission',
            'guard_name' => 'web',
            'permission_context' => null,
        ]);

        $this->actingAs($admin)->getJson('/_context-test/backoffice')->assertOk();
        $this->expectException(RuntimeException::class);
        app(RoleAssignmentService::class)->assign($admin, $unresolvedRole);
    }

    public function test_failed_runtime_readiness_is_not_cached_and_recovers_after_stage_one(): void
    {
        $this->rollbackStageTwo();
        $expand = require database_path('migrations/2026_08_22_000011_expand_authorization_context_columns.php');
        $expand->down();

        $readiness = app(AuthorizationContextReadinessService::class);
        $this->assertFalse($readiness->inspect(refresh: true)['ready']);

        $expand->up();

        $this->assertTrue($readiness->inspect()['ready']);
    }

    public function test_verify_command_supports_all_modes_refresh_and_cutover_default(): void
    {
        $this->assertSame(0, Artisan::call('authorization:verify-context', ['--mode' => 'runtime', '--refresh' => true]));
        $this->assertStringContainsString('Mode: RUNTIME', Artisan::output());

        $this->assertSame(0, Artisan::call('authorization:verify-context', ['--mode' => 'enforcement']));
        $this->assertStringContainsString('Mode: ENFORCEMENT', Artisan::output());

        $this->assertSame(0, Artisan::call('authorization:verify-context', ['--mode' => 'cutover']));
        $this->assertStringContainsString('Mode: CUTOVER', Artisan::output());

        $this->assertSame(0, Artisan::call('authorization:verify-context'));
        $this->assertStringContainsString('Mode: CUTOVER', Artisan::output());
    }

    public function test_cached_runtime_request_does_not_scan_global_data_or_information_schema(): void
    {
        $this->employee(72);
        $account = $this->account(UserModel::CONTEXT_EMPLOYEE, 72, 'bounded-runtime');
        app(RoleAssignmentService::class)->assign($account, $this->role('Bounded Runtime Employee', true));
        app(AuthorizationContextReadinessService::class)->inspect(refresh: true);

        \DB::enableQueryLog();
        \DB::flushQueryLog();
        $this->actingAs($account)->getJson('/_context-test/employee')->assertOk();
        $sql = collect(\DB::getQueryLog())->pluck('query')->map(fn ($query) => strtolower($query))->implode("\n");

        $this->assertStringNotContainsString('information_schema', $sql);
        $this->assertStringNotContainsString('account_context` is null', $sql);
        $this->assertStringNotContainsString('group by `employee_id`', $sql);
    }

    public function test_enforcement_aborts_before_ddl_when_transition_data_is_unresolved(): void
    {
        $this->rollbackStageTwo();

        UserModel::create([
            'username' => 'migration-unresolved',
            'uname' => 'migration-unresolved',
            'fullname' => 'Migration Unresolved',
            'spassword' => bcrypt('secret'),
            'account_context' => null,
        ]);

        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');

        try {
            $enforce->up();
            $this->fail('Expected enforcement to abort for unresolved data.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('unresolved account contexts', $exception->getMessage());
        }

        $column = collect(Schema::getColumns('muser'))->firstWhere('name', 'account_context');
        $this->assertTrue($column['nullable']);
        $this->assertFalse(Schema::hasColumn('muser', 'employee_account_employee_id'));
    }

    private function rollbackStageTwo(): void
    {
        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
        $enforce->down();
        app(AuthorizationContextReadinessService::class)->forgetCached();
    }
}
