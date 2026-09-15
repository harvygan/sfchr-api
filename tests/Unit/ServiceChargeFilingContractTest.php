<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ServiceChargeFilingContractTest extends TestCase
{
    public function test_pending_employee_service_charge_filing_does_not_assign_an_approver(): void
    {
        $source = $this->read('app/Http/Controllers/Employee_Pages/EmployeeServiceChargeFilingController.php');

        self::assertStringContainsString("'approved_by' => null", $source);
        self::assertStringNotContainsString('$approverId = $employee->superid', $source);
    }

    public function test_unapproved_legacy_service_charge_approvers_are_cleared(): void
    {
        $source = $this->read('database/migrations/2026_09_10_000002_clear_unapproved_service_charge_approvers.php');

        self::assertStringContainsString("whereIn('status', ['pending', 'disapproved', 'cancelled'])", $source);
        self::assertStringContainsString("whereNull('approved_at')", $source);
        self::assertStringContainsString("'approved_by' => null", $source);
    }

    public function test_service_charge_uses_department_approver_setup_as_routing_owner(): void
    {
        $controller = $this->read('app/Http/Controllers/Employee_Pages/EmployeeServiceChargeFilingController.php');
        $preview = $this->read('app/Http/Controllers/Approval/DepartmentApproverPreviewController.php');
        $bundle = $this->read('app/Support/Authorization/DepartmentApproverPermissionBundle.php');
        $view = $this->read('resources/views/pages/employee_page/filling/service_charge/index.blade.php');
        $migration = $this->read('database/migrations/2026_09_10_000003_add_department_approver_to_service_charge_filings.php');

        self::assertStringContainsString("resolve(\$employee, 'service_charge'", $controller);
        self::assertStringContainsString("'department_approver_employee_id'", $controller);
        self::assertStringContainsString("'service_charge'", $preview);
        self::assertStringContainsString("'service_charge' =>", $bundle);
        self::assertStringContainsString('data-department-approver-type="service_charge"', $view);
        self::assertStringContainsString('department_approver_employee_id', $migration);
    }

    public function test_hr_can_only_act_after_department_approval(): void
    {
        $model = $this->read('app/Models/ServiceChargeFiling.php');
        $hrController = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/ServiceChargeFilingController.php');
        $departmentController = $this->read('app/Http/Controllers/Employee_Pages/EmployeeServiceChargeApprovalController.php');
        $backOfficeNotifications = $this->read('app/Services/BackOfficeNotificationService.php');
        $backfill = $this->read('database/migrations/2026_09_10_000004_route_existing_service_charge_filings.php');

        self::assertStringContainsString("STATUS_DEPARTMENT_APPROVED = 'department_approved'", $model);
        self::assertStringContainsString('return $filing->status === ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED', $hrController);
        self::assertStringContainsString("'status' => ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED", $departmentController);
        self::assertStringContainsString('ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED', $backOfficeNotifications);
        self::assertStringContainsString("where('status', ServiceChargeFiling::STATUS_PENDING)", $backfill);
        self::assertStringContainsString("resolve(\$employee, 'service_charge'", $backfill);
    }

    public function test_disapproval_reason_dialog_can_receive_text_from_a_details_modal(): void
    {
        $adminScript = $this->read('public/js/transaction/dtr_filling/service_charge.js');
        $employeeScript = $this->read('public/js/employee_page/approval/service_charge/service_charge.js');

        foreach ([$adminScript, $employeeScript] as $script) {
            self::assertStringContainsString("input: 'textarea'", $script);
            self::assertStringContainsString('inputPlaceholder', $script);
            self::assertStringContainsString("hidden.bs.modal", $script);
            self::assertStringContainsString('Swal.getInput()?.focus()', $script);
        }
    }

    public function test_hr_details_expose_disapproval_audit_fields(): void
    {
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/ServiceChargeFilingController.php');
        $script = $this->read('public/js/transaction/dtr_filling/service_charge.js');
        $view = $this->read('resources/views/pages/transaction/dtr_filling/service_charge.blade.php');

        self::assertStringContainsString("'disapproved_by' =>", $controller);
        self::assertStringContainsString("'disapproval_reason'", $controller);
        self::assertStringContainsString('Disapproved By:', $script);
        self::assertStringContainsString('Disapproval Notes:', $script);
        self::assertStringContainsString('Department Approver:', $script);
        self::assertStringNotContainsString('<th>Department Approver</th>', $view);
        self::assertStringNotContainsString('<th>Disapproved By</th>', $view);
    }

    public function test_remarks_are_removed_from_service_charge_screens(): void
    {
        $hrView = $this->read('resources/views/pages/transaction/dtr_filling/service_charge.blade.php');
        $employeeView = $this->read('resources/views/pages/employee_page/filling/service_charge/index.blade.php');
        $hrScript = $this->read('public/js/transaction/dtr_filling/service_charge.js');
        $employeeScript = $this->read('public/js/employee_page/filling/service_charge/service_charge.js');

        self::assertStringNotContainsString('Remarks', $hrView);
        self::assertStringNotContainsString('Remarks', $employeeView);
        self::assertStringNotContainsString('scRemarks', $hrScript);
        self::assertStringNotContainsString('escRemarks', $employeeScript);
        self::assertStringNotContainsString('row.remarks', $hrScript);
    }

    private function read(string $relative): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }
}
