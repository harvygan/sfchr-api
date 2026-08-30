<?php

declare(strict_types=1);

namespace Tests\Unit;

use Database\Seeders\PermissionContextSeeder;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class GovernmentLoanWorkflowContractTest extends TestCase
{
    public function test_employee_approver_and_admin_routes_have_server_permissions(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($route) => $route->getName());
        foreach (['employee_page.filling.government_loans.store','employee_page.approval.government_loans.approve','employee_page.approval.government_loans.reject','employee_page.approval.government_loans.attachment','employee_page.payables.show_government_loan','transaction.government_loans.available_start_cutoffs','transaction.government_loans.activate','transaction.government_loans.attachments.store'] as $name) {
            self::assertTrue($routes->has($name), "Missing route {$name}");
            self::assertStringContainsString('permission:', implode('|', $routes[$name]->gatherMiddleware()));
        }
    }

    public function test_employee_form_contains_only_filing_inputs_and_private_attachment_contract(): void
    {
        $blade = file_get_contents(resource_path('views/pages/employee_page/filling/government_loan/index.blade.php'));
        foreach (['government_loan_agency_id','government_loan_type_id','application_reference','requested_principal','application_date','attachment','employee_remarks'] as $field) {
            self::assertStringContainsString($field, $blade);
        }
        foreach (['official_total_payable','official_monthly_amortization','employer_certified_at'] as $adminOnly) {
            self::assertStringNotContainsString($adminOnly, $blade);
        }
        self::assertStringContainsString("private/government-loans/", file_get_contents(app_path('Services/GovernmentLoanAttachmentService.php')));
    }

    public function test_admin_form_separates_agency_state_certification_and_official_terms(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        foreach (['agency_status','certification_reference','official_loan_reference','official_total_payable','official_monthly_amortization','calculator_mode','start_cutoff'] as $field) {
            self::assertStringContainsString($field, $blade);
        }
        self::assertStringContainsString('Save Processing', $blade);
        self::assertStringContainsString('Activate', $blade);
        foreach (['Estimated Total:', 'Use Estimate as Official Total', 'View Full Schedule', 'governmentLoanAdminDetailModal', 'governmentLoanScheduleModal'] as $ui) {
            self::assertStringContainsString($ui, $blade);
        }
    }

    public function test_phase_three_detail_surfaces_and_payables_are_visible_without_native_alert_details(): void
    {
        $employeeBlade = file_get_contents(resource_path('views/pages/employee_page/filling/government_loan/index.blade.php'));
        $employeeJs = file_get_contents(public_path('js/employee_page/filling/government_loan.js'));
        $approverBlade = file_get_contents(resource_path('views/pages/employee_page/approval/government_loans/index.blade.php'));
        $approverJs = file_get_contents(public_path('js/employee_page/approval/government_loans.js'));
        $payables = file_get_contents(public_path('js/employee_page/payables/payables.js'));

        self::assertStringContainsString('governmentLoanEmployeeDetailModal', $employeeBlade);
        self::assertStringContainsString('Amortization Schedule', $employeeJs);
        self::assertStringContainsString('Total Scheduled', $employeeJs);
        self::assertStringNotContainsString('alert(', $employeeJs);
        self::assertStringContainsString('governmentLoanApprovalDetailModal', $approverBlade);
        self::assertStringContainsString('View Details', $approverJs);
        self::assertStringContainsString('attachmentEndpoint', $approverJs);
        self::assertStringContainsString("type === 'government_loan'", $payables);
        self::assertStringContainsString('Official government-agency obligation', $payables);
    }

    public function test_server_preview_and_release_availability_are_authoritative(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php'));
        $activation = file_get_contents(app_path('Services/GovernmentLoanActivationService.php'));
        self::assertStringContainsString('availableStartCutoffs', $controller);
        self::assertStringContainsString('assertAvailableForEmployee', $controller);
        self::assertStringContainsString('assertAvailableForEmployee', $activation);
        self::assertStringContainsString('government_loan_id', $controller);
    }

    public function test_processing_uses_controlled_start_dropdowns_and_sweetalert_workflow(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));
        $approverJs = file_get_contents(public_path('js/employee_page/approval/government_loans.js'));
        self::assertMatchesRegularExpression('/<select[^>]+name="start_year"/', $blade);
        self::assertMatchesRegularExpression('/<select[^>]+name="start_month"/', $blade);
        self::assertStringNotContainsString('type="number" name="start_year"', $blade);
        self::assertStringNotContainsString('type="number" name="start_month"', $blade);
        self::assertStringContainsString('No available payroll cutoff remains for the selected month.', $adminJs);
        self::assertStringContainsString('availableStartCutoffs', $adminJs);
        self::assertStringContainsString("title:'Activate Government Loan?'", $adminJs);
        self::assertStringContainsString("title: 'Approve Government Loan Request?'", $approverJs);
        self::assertStringNotContainsString('confirm(', $adminJs.$approverJs);
        self::assertStringNotContainsString('alert(', $adminJs.$approverJs);
    }

    public function test_schema_has_no_manual_balance_and_no_employee_reacknowledgment(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_08_28_000002_create_government_loans_table.php'));
        self::assertStringNotContainsString("'remaining_balance'", $migration);
        self::assertStringNotContainsString('employee_acknowledgment', $migration);
        self::assertStringContainsString("'official_total_payable'", $migration);
    }

    public function test_government_loan_permissions_have_authoritative_context_manifest_entries(): void
    {
        $map = PermissionContextSeeder::contextMap();

        foreach ([
            'employee government loan filing',
            'employee government loan view',
            'employee government loan approvals view',
            'employee government loan approvals approve',
            'employee government loan approvals reject',
        ] as $permission) {
            self::assertSame('employee', $map[$permission] ?? null, $permission);
        }

        self::assertSame('admin', $map['transaction government loan manage'] ?? null);
    }
}
