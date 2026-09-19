<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class ApproverSetupRedesignContractTest extends TestCase
{
    public function test_department_page_no_longer_edits_workflow_head_or_substitute(): void
    {
        $view = file_get_contents(resource_path('views/pages/setup/department/index.blade.php'));
        $js = file_get_contents(public_path('js/setup/department.js'));
        self::assertStringNotContainsString('department_head_employee_id', $view.$js);
        self::assertStringNotContainsString('substitute_head_employee_id', $view.$js);
    }

    public function test_preview_has_no_manual_fallback_authority(): void
    {
        $js = file_get_contents(public_path('js/approval/department_approver_preview.js'));
        self::assertStringNotContainsString('MANUAL_DEPARTMENT_HEAD_REQUIRED', $js);
        self::assertStringNotContainsString('Select an available Department Head', $js);
        self::assertStringNotContainsString('data-approver-fallback', $js);
        self::assertStringNotContainsString('$select', $js);
    }

    public function test_migration_is_additive_and_permissions_are_admin_context(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_08_30_000002_create_department_approver_assignments.php'));
        self::assertStringContainsString("Schema::create('department_approver_assignments'", $migration);
        self::assertStringContainsString("Schema::create('department_approver_reassignments'", $migration);
        self::assertStringContainsString("'view approver setup'", $migration);
        self::assertStringContainsString("'manage approver setup'", $migration);
        self::assertSame(2, substr_count($migration, "'permission_context' => 'admin'"));
        self::assertStringNotContainsString('department_head_employee_id', $migration);
    }

    public function test_department_head_resolver_and_signatory_fallback_are_removed(): void
    {
        $flow = file_get_contents(app_path('Services/Approval/ApprovalFlowResolver.php'));
        $cash = file_get_contents(app_path('Services/CashAdvancePrintService.php'));
        self::assertStringNotContainsString('checkedByDepartmentHead', $flow);
        self::assertStringNotContainsString("departmentApprover?->full_name ?? \$cashAdvance->approvedByEmployee", $cash);
    }

    public function test_setup_and_reassignment_routes_are_admin_permission_guarded(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        self::assertStringContainsString("permission:view approver setup", $routes);
        self::assertGreaterThanOrEqual(5, substr_count($routes, "permission:manage approver setup"));
        self::assertStringContainsString("->name('approver-setup.reassign')", $routes);
        $service = file_get_contents(app_path('Services/Approval/DepartmentApproverReassignmentService.php'));
        self::assertStringContainsString('resolveOrFail($employee, $filingType, [$previous])', $service);
        self::assertStringNotContainsString("'new_approver_employee_id' => \$data", $service);
    }

    public function test_assignment_writes_have_deterministic_scope_locks(): void
    {
        $service = file_get_contents(app_path('Services/Approval/DepartmentApproverAssignmentService.php'));
        $branchLock = strpos($service, 'ComBranch::query()->lockForUpdate()');
        $departmentLock = strpos($service, 'DepartmentModel::query()->lockForUpdate()');
        self::assertNotFalse($branchLock);
        self::assertNotFalse($departmentLock);
        self::assertLessThan($departmentLock, $branchLock);
        self::assertStringContainsString('whereNull(\'deactivated_at\')', $service);
    }

    public function test_approver_setup_uses_the_standard_filtered_setup_table_layout(): void
    {
        $view = file_get_contents(resource_path('views/pages/setup/approver_setup/index.blade.php'));
        $js = file_get_contents(public_path('js/setup/approver_setup.js'));

        self::assertStringContainsString('class="table-responsive"', $view);
        self::assertStringContainsString('table-light text-uppercase small', $view);
        self::assertStringContainsString('id="scopeBranchFilter"', $view);
        self::assertStringContainsString('id="scopeDepartmentFilter"', $view);
        self::assertStringContainsString('id="scopeStatusFilter"', $view);
        self::assertStringContainsString('initializeScopeFilters()', $js);
        self::assertStringContainsString("minimumResultsForSearch: Infinity", $js);
        self::assertStringContainsString("<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>", $js);
        $filterPosition = strpos($view, 'class="approver-filters"');
        $tabPosition = strpos($view, 'class="nav nav-tabs approver-tabs');
        self::assertNotFalse($filterPosition);
        self::assertNotFalse($tabPosition);
        self::assertLessThan($tabPosition, $filterPosition);
        self::assertStringNotContainsString('approver-summary-card', $view);
        self::assertStringNotContainsString('approverScopeEmptyState', $view.$js);
        self::assertStringNotContainsString("scrollY: '40vh'", $js);
        self::assertStringNotContainsString('scheduleTableHeight', $js);
    }

    public function test_approver_health_does_not_report_global_permission_issue(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Setup/ApproverSetupController.php'));
        $view = file_get_contents(resource_path('views/pages/setup/approver_setup/index.blade.php'));
        $js = file_get_contents(public_path('js/setup/approver_setup.js'));

        self::assertStringNotContainsString("'Permission problem'", $controller);
        self::assertStringNotContainsString('Permission Issue', $view.$js);
        self::assertStringNotContainsString('permission_issue', $view.$js);
    }
}
