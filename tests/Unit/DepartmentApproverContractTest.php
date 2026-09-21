<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DepartmentApproverContractTest extends TestCase
{
    public function test_overtime_form_exposes_only_the_department_approver_for_new_requests(): void
    {
        $blade = $this->read('resources/views/pages/employee_page/filling/overtime_request/index.blade.php');
        $javascript = $this->read('public/js/employee_page/filling/overtime_request/overtime_request.js');

        self::assertStringContainsString('Department Approver', $blade);
        self::assertStringContainsString('One Department approval, followed by Admin processing', $blade);
        self::assertStringNotContainsString('Final Approver', $blade);
        self::assertStringNotContainsString('name="approved_by_id"', $blade);
        self::assertStringNotContainsString('id="btnPickApprovedBy"', $blade);
        self::assertStringNotContainsString('Please select the final approver.', $javascript);
        self::assertStringContainsString('data: $otForm.serialize()', $javascript);
    }
    private function read(string $relative): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/' . $relative);
    }

    public function test_resolver_exposes_assignment_modes_and_no_head_authority(): void
    {
        $source = $this->read('app/Services/Approval/DepartmentApproverResolver.php');

        foreach (['PRIMARY_APPROVER_SELECTED', 'BACKUP_APPROVER_SELECTED', 'NO_ELIGIBLE_APPROVER', 'branch_department_assignment'] as $value) {
            self::assertStringContainsString("'{$value}'", $source);
        }

        self::assertStringContainsString('DepartmentApproverAssignment::query()', $source);
        self::assertStringNotContainsString('department_head_employee_id', $source);
        self::assertStringNotContainsString('substitute_head_employee_id', $source);
        self::assertStringContainsString('whereHas(\'hrApprovalRecord\'', $source);
        self::assertStringContainsString("where('apprec', 1)", $source);
        self::assertStringContainsString("where('hrrev', 1)", $source);
        self::assertStringNotContainsString('headid', $source);
        self::assertStringNotContainsString('superid', $source);
    }

    public function test_department_migration_is_additive_and_nullable(): void
    {
        $source = $this->read('database/migrations/2026_08_23_000013_add_department_approver_fields.php');

        self::assertStringContainsString("unsignedBigInteger('department_head_employee_id')->nullable()->index('comoffice_department_head_employee_idx')", $source);
        self::assertStringContainsString("unsignedBigInteger('substitute_head_employee_id')->nullable()->index('comoffice_substitute_head_employee_idx')", $source);
        self::assertStringContainsString("->nullable()->index", $source);
        self::assertStringNotContainsString("dropColumn('headid')", $source);
    }

    public function test_cash_advance_new_print_contract_uses_the_simplified_signatory_layout(): void
    {
        $view = $this->read('resources/views/pages/print/cash_advance_request_print.blade.php');

        self::assertStringContainsString('APPROVED BY:', $view);
        self::assertStringContainsString('VERIFIED BY:', $view);
        self::assertStringContainsString('NOTED BY:', $view);
        self::assertStringContainsString('{{ $verified_by }}', $view);
        self::assertStringContainsString('{{ $approved_by }}', $view);
        self::assertStringContainsString('$settings->verified_by_label', $view);
        self::assertStringContainsString('$settings->approved_by_label', $view);
        self::assertStringContainsString('$settings->noted_by_name', $view);
        self::assertStringContainsString('$settings->noted_by_label', $view);
        self::assertStringNotContainsString('CHECKED BY:', $view);
        self::assertStringNotContainsString('Planned Payments:', $view);
    }

    public function test_preview_route_is_server_backed(): void
    {
        $routes = $this->read('routes/web.php');
        $controller = $this->read('app/Http/Controllers/Approval/DepartmentApproverPreviewController.php');

        self::assertStringContainsString("approval/department-approver-preview", $routes);
        self::assertStringContainsString('DepartmentApproverResolver', $controller);
        self::assertStringContainsString('isEmployeeAccount()', $controller);
    }

    public function test_employee_approval_ribbon_has_an_isolated_dot_condition_for_every_visible_page(): void
    {
        $parent = $this->read('resources/views/shared/ribbon-parent.blade.php');
        $menu = $this->read('resources/views/shared/ribbon-sub.blade.php');
        $approvalStart = strpos($menu, 'data-ribbon-page="approval"');
        $approvalEnd = strpos($menu, 'data-ribbon-page="employee-others"');
        self::assertNotFalse($approvalStart);
        self::assertNotFalse($approvalEnd);
        $approvalMenu = substr($menu, $approvalStart, $approvalEnd - $approvalStart);
        $mapping = [
            'Leave' => 'leave',
            'Travel Pass' => 'travel_pass',
            'Official Business' => 'official_business',
            'Overtime Request' => 'overtime_request',
            'Overtime Claim' => 'overtime_claim',
            'Employee Retention Requests' => 'employee_retention_requests',
            'Retention Withdrawals' => 'retention_withdrawal_requests',
            'Cash Advance Request' => 'cash_advance_requests',
            'Service Charge' => 'service_charge',
        ];

        foreach ($mapping as $label => $key) {
            self::assertStringContainsString("<span>{$label}</span>", $approvalMenu);
            self::assertStringContainsString("\$employeeApprovalCounts['{$key}'] ?? 0", $approvalMenu);
        }

        self::assertStringNotContainsString('<span>Travel Order</span>', $approvalMenu);
        self::assertStringNotContainsString("\$employeeApprovalCounts['travel_order']", $approvalMenu);
        self::assertStringNotContainsString('<span>Authorization to Deduct</span>', $approvalMenu);
        self::assertStringNotContainsString("'travel_order' =>", $parent);
        self::assertStringContainsString("\$employeeApprovalHasPending = (\$employeeApprovalCounts['total'] ?? 0) > 0", $parent);
        self::assertStringContainsString('class="rb-tab-dot" aria-label="Pending approvals"', $parent);

        $othersMenu = substr($menu, $approvalEnd);
        self::assertStringContainsString('<span>Authorization to Deduct</span>', $othersMenu);
        self::assertStringContainsString('data-live-notification-category="atd_authorization"', $othersMenu);
        self::assertStringContainsString("str_starts_with(\$path, 'employee_page/retention-approvals') => 'employee-others'", $parent);
        self::assertStringContainsString('$employeeAtdAuthorizationHasUnread', $parent);
    }
}
