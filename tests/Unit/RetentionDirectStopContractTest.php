<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class RetentionDirectStopContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(base_path($relativePath));
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_direct_stop_is_separate_from_employee_stop_workflow_and_uses_atomic_service_rules(): void
    {
        $service = $this->read('app/Services/RetentionStopService.php');
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');
        $routes = $this->read('routes/web.php');

        self::assertStringContainsString('function directStopByAdmin(', $service);
        self::assertStringContainsString('DB::transaction(function () use ($retentionRequest, $actorUserId, $reason, $ipAddress, $userAgent)', $service);
        self::assertStringContainsString('->lockForUpdate()', $service);
        self::assertStringContainsString("'retention_admin_direct_stopped'", $service);
        self::assertStringContainsString('EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER', $service);
        self::assertStringContainsString('EmployeeRetentionStopRequest::STATUS_PENDING_HR', $service);
        self::assertStringContainsString('EmployeeRetentionSchedule::STATUS_CANCELLED', $service);
        self::assertStringContainsString('public function directStop(Request $request, int $id)', $controller);
        self::assertStringContainsString("'confirmed' => ['accepted']", $controller);
        self::assertStringContainsString("permission:transaction retention direct stop", $controller);
        self::assertStringContainsString("Route::post('/{id}/direct-stop', 'directStop')", $routes);
        self::assertStringContainsString("'backoffice.context', 'permission:transaction retention direct stop'", $routes);
        self::assertStringContainsString("assertDirectStopTraceabilityAvailable", $service);
        self::assertStringContainsString("Schema::hasColumn('employee_retention_stop_requests', 'origin')", $service);
        self::assertStringContainsString("Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id')", $service);
    }

    public function test_direct_stop_traceability_is_additive_and_does_not_fabricate_manager_or_hr_approval(): void
    {
        $migration = $this->read('database/migrations/2026_11_02_000001_add_direct_stop_traceability_to_retention_stop_requests.php');
        $model = $this->read('app/Models/EmployeeRetentionStopRequest.php');
        $service = $this->read('app/Services/RetentionStopService.php');

        self::assertStringContainsString("'origin'", $model);
        self::assertStringContainsString("'direct_actor_user_id'", $model);
        self::assertStringContainsString("ORIGIN_ADMIN_DIRECT = 'admin_direct'", $model);
        self::assertStringContainsString("\$table->string('origin', 30)->nullable()", $migration);
        self::assertStringContainsString("\$table->unsignedInteger('direct_actor_user_id')->nullable()", $migration);
        self::assertStringContainsString("'manager_status' => null", $service);
        self::assertStringContainsString("'hr_status' => null", $service);
        self::assertStringContainsString("'approved_at' => null", $service);
        self::assertStringContainsString("'origin' => 'direct_admin_hr'", $service);
    }

    public function test_permission_is_backoffice_only_and_is_not_granted_to_employee_context_roles(): void
    {
        $enhancement = $this->read('database/seeders/EnhancementPermissionSeeder.php');
        $directStopSeeder = $this->read('database/seeders/DirectStopRetentionPermissionSeeder.php');
        $context = $this->read('database/seeders/PermissionContextSeeder.php');
        $routes = $this->read('database/seeders/RoutePermissionsSeeder.php');

        self::assertStringContainsString("public const PERMISSION = 'transaction retention direct stop'", $directStopSeeder);
        self::assertStringContainsString("public const ADMIN_ROLE = 'admin'", $directStopSeeder);
        self::assertStringContainsString("->where('name', self::ADMIN_ROLE)", $directStopSeeder);
        self::assertStringContainsString("->where('guard_name', self::GUARD)", $directStopSeeder);
        self::assertStringContainsString("'fname' => 'Direct Stop Employee Retention'", $directStopSeeder);
        self::assertStringContainsString("'sub_name' => 'Retention Requests'", $directStopSeeder);
        self::assertStringContainsString("'group' => 'transaction'", $directStopSeeder);
        self::assertStringContainsString("'permission_context' => Permission::CONTEXT_ADMIN", $directStopSeeder);
        self::assertStringContainsString("role_has_permissions')->updateOrInsert", $directStopSeeder);
        self::assertStringContainsString("Cache::forget('spatie.permission.cache')", $directStopSeeder);
        self::assertStringContainsString("'transaction retention direct stop'", $context);
        self::assertStringNotContainsString("'transaction retention direct stop'", $enhancement);
        self::assertStringNotContainsString("'transaction retention direct stop'", $routes);

        self::assertStringNotContainsString("'transaction retention direct stop'", $this->employeePermissionSection($enhancement));
    }

    public function test_user_level_can_manage_the_admin_context_permission_without_granting_it_to_employee_roles(): void
    {
        $userLevel = $this->read('app/Http/Controllers/Pages/Setup/UserLevelController.php');
        $permissionContext = $this->read('app/Services/Authorization/PermissionContextService.php');
        $role = $this->read('app/Models/Role.php');

        self::assertStringContainsString("can('assign permissions')", $userLevel);
        self::assertStringContainsString('allowedQuery($role)', $userLevel);
        self::assertStringContainsString('$role->syncPermissions($permissions->pluck(\'name\')->all())', $userLevel);
        self::assertStringContainsString('whereIn(\'permission_context\', $role->allowedPermissionContexts())', $permissionContext);
        self::assertStringContainsString('Permission::CONTEXT_ADMIN, Permission::CONTEXT_SHARED', $role);
    }

    public function test_admin_ui_exposes_direct_stop_only_for_server_marked_eligible_rows(): void
    {
        $view = $this->read('resources/views/pages/transaction/retention_requests.blade.php');
        $script = $this->read('public/js/transaction/retention_requests.js');
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');

        self::assertStringContainsString('Stop Retention', $view);
        self::assertStringContainsString('retentionRequestDetailsStopButton', $view);
        self::assertStringContainsString('Previously collected Retention and released payroll records will remain unchanged.', $view);
        self::assertStringContainsString('maxlength="2000"', $view);
        self::assertStringContainsString('Confirm Stop Retention', $view);
        self::assertStringContainsString('const directStopEligible = Boolean(PERMISSIONS.directStop && row.direct_stop_eligible);', $script);
        self::assertStringContainsString('openDirectStopFromDetails', $script);
        self::assertStringContainsString(".one('hidden.bs.modal'", $script);
        self::assertStringNotContainsString('class="btn btn-sm btn-outline-danger btn-direct-stop-retention"', $script);
        self::assertStringContainsString("ROUTES.directStop.replace('__ID__'", $script);
        self::assertStringContainsString("'direct_stop_eligible'", $controller);
        self::assertStringContainsString('approvedSetting.stopRequest', $controller);
        self::assertStringContainsString("approvedSetting?->ended_at === null", $controller);
        self::assertStringContainsString('isExplicitlyEnded()', $controller);
    }

    private function employeePermissionSection(string $contents): string
    {
        $start = strpos($contents, '$employeeNames = [');
        $end = strpos($contents, '$managerNames = [', $start);

        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($contents, $start, $end - $start);
    }
}
