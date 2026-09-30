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
        foreach (['government_loan_agency_id','government_loan_type_id','requested_principal','application_date','attachment'] as $field) {
            self::assertStringContainsString($field, $blade);
        }
        self::assertStringContainsString('Loan Amount', $blade);
        self::assertStringContainsString('Required: Attach the official amortization file or amortization schedule issued by the government agency.', $blade);
        self::assertStringContainsString('name="attachment"', $blade);
        self::assertStringContainsString('required>', $blade);
        self::assertStringNotContainsString('(optional)', $blade);
        self::assertStringNotContainsString('readonly', $blade);
        self::assertStringContainsString('name="application_date"', $blade);
        self::assertStringNotContainsString('name="application_reference"', $blade);
        self::assertStringNotContainsString('name="employee_remarks"', $blade);
        foreach (['official_total_payable','official_monthly_amortization','employer_certified_at'] as $adminOnly) {
            self::assertStringNotContainsString($adminOnly, $blade);
        }
        self::assertStringContainsString("private/government-loans/", file_get_contents(app_path('Services/GovernmentLoanAttachmentService.php')));
        self::assertStringContainsString("'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']", file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeGovernmentLoanController.php')));
        self::assertStringContainsString("'attachment.required' => 'Supporting document is required.'", file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeGovernmentLoanController.php')));
    }

    public function test_admin_form_keeps_list_agency_filter_and_official_terms_inputs(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        foreach (['official_total_payable','official_monthly_amortization','calculator_mode','coverage_type','selected_periods'] as $field) {
            self::assertStringContainsString($field, $blade);
        }
        self::assertStringNotContainsString('name="agency_status"', $blade);
        self::assertStringNotContainsString('name="agency_approved_at"', $blade);
        self::assertStringContainsString('id="governmentLoanAgencyStatus"', $blade);
        foreach (['name="certification_reference"','name="certification_remarks"','name="official_loan_reference"','name="start_year"','name="start_cutoff"'] as $removed) {
            self::assertStringNotContainsString($removed, $blade);
        }
        foreach (['name="auto_start_period"', 'name="start_month"', 'name="start_pay_period"'] as $manualStartField) {
            self::assertStringContainsString($manualStartField, $blade);
        }
        self::assertStringContainsString('governmentLoanOfficialReference', $blade);
        self::assertStringContainsString('Generated upon activation', $blade);
        self::assertStringContainsString('Filed request', $blade);
        self::assertStringContainsString('Interest / Charges', $blade);
        self::assertStringContainsString('Save Processing', $blade);
        self::assertStringContainsString('Activate', $blade);
        foreach (['Estimated total:', 'Use Estimate', 'View Full Schedule', 'governmentLoanAdminDetailModal', 'governmentLoanScheduleModal'] as $ui) {
            self::assertStringContainsString($ui, $blade);
        }
    }

    public function test_transaction_modals_use_loan_amount_and_hide_agency_processing_details(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));

        self::assertStringContainsString('LOAN AMOUNT', $adminJs);
        self::assertStringNotContainsString('Requested amount', $adminJs);
        self::assertStringNotContainsString('name="agency_status"', $blade);
        self::assertStringNotContainsString('name="agency_approved_at"', $blade);
        self::assertStringNotContainsString("detailValue('Agency status'", $adminJs);
        self::assertStringNotContainsString("field('Agency status'", $adminJs);
        self::assertStringNotContainsString("field('Agency approval date'", $adminJs);
        self::assertStringContainsString('statusBadge(row.status)', $adminJs);
        self::assertStringContainsString('money(row.requested_principal)', $adminJs);
        self::assertStringContainsString("metric('Approved principal'", $adminJs);
        self::assertStringContainsString("field('Official reference'", $adminJs);
        self::assertStringContainsString('Approved Loan Amount', $blade.$adminJs);
        self::assertStringContainsString('Total Loan Amount with Interest', $blade.$adminJs);
    }

    public function test_view_details_hides_non_displayed_request_and_approval_metadata(): void
    {
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));

        foreach ([
            "field('Remarks'",
            "field('Department approver'",
            "field('Department approved at'",
            "field('Agency status'",
            "field('Agency approval date'",
        ] as $removed) {
            self::assertStringNotContainsString($removed, $adminJs);
        }
        foreach ([
            "field('Application reference'",
            "field('Agency'",
            "field('Loan type'",
            "field('Application date'",
            "field('Filed at'",
            "field('Employee'",
            "field('Department'",
            'LOAN AMOUNT',
            'row.attachments',
            'Supporting Document (Amortization File)',
        ] as $remaining) {
            self::assertStringContainsString($remaining, $adminJs);
        }
    }

    public function test_process_modal_official_terms_follow_the_requested_grid_order(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));

        $rowOne = [
            '<label class="form-label">Approved Loan Amount</label>',
            '<label class="form-label">Total Loan Amount with Interest</label>',
            '<label class="form-label">Official Loan Reference</label>',
            '<label class="form-label">Calculator Mode</label>',
        ];
        $rowTwo = [
            '<label class="form-label">Coverage Type</label>',
            '<label class="form-label">Monthly Amortization</label>',
            'id="governmentLoanSelectionTitle"',
        ];
        $rowThree = [
            '<label class="form-label">Schedule Basis</label>',
            'for="governmentLoanAutoStartPeriod">Start Period</label>',
            '<label class="form-label">Planned End</label>',
        ];

        foreach ([$rowOne, $rowTwo, $rowThree] as $labels) {
            $positions = array_map(fn (string $label): int => strpos($blade, $label), $labels);
            self::assertNotContains(false, $positions);
            for ($index = 1; $index < count($positions); $index++) {
                self::assertTrue($positions[$index - 1] < $positions[$index], sprintf('Unexpected field order for %s.', strip_tags($labels[$index])));
            }
        }

        self::assertStringContainsString('<div class="col-md-3"><label class="form-label">Official Loan Reference</label>', $blade);
        self::assertStringContainsString('<div class="col-md-3"><label class="form-label">Calculator Mode</label>', $blade);
        self::assertStringContainsString('<div class="col-md-3"><label class="form-label">Coverage Type</label>', $blade);
        self::assertStringContainsString('<div class="col-md-3" id="governmentLoanMonthlyGroup">', $blade);
        self::assertStringContainsString("<div class=\"col-md-6\">\n                            <div class=\"fw-semibold mb-2\" id=\"governmentLoanSelectionTitle\">", $blade);
    }

    public function test_admin_processing_and_activation_no_longer_require_browser_agency_fields(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php'));
        $processing = file_get_contents(app_path('Services/GovernmentLoanAdminProcessingService.php'));
        $activation = file_get_contents(app_path('Services/GovernmentLoanActivationService.php'));

        self::assertStringNotContainsString("'agency_status' => ['required'", $controller);
        self::assertStringNotContainsString("'agency_approved_at' => ['required_if", $controller);
        self::assertStringNotContainsString("\$data['agency_status']", $processing);
        self::assertStringNotContainsString("\$data['agency_approved_at']", $processing);
        self::assertStringNotContainsString("\$terms['agency_status'] ?? null", $activation);
        self::assertStringNotContainsString("\$terms['agency_approved_at']", $activation);
        self::assertStringContainsString("'agency_status' => GovernmentLoan::AGENCY_APPROVED", $activation);
        self::assertStringContainsString("'agency_approved_at' => \$loan->agency_approved_at ?? \$asOf", $activation);
    }

    public function test_government_loan_detail_labels_use_persisted_hr_processing_data(): void
    {
        $adminBlade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));
        $employeeJs = file_get_contents(public_path('js/employee_page/filling/government_loan.js'));
        $approverJs = file_get_contents(public_path('js/employee_page/approval/government_loans.js'));

        self::assertStringContainsString('Loan Amount', $adminBlade);
        foreach (['Requested Loan Amount', 'Historical Application Reference', 'Historical Employee Remarks', 'Application Reference', 'Employee Remarks', 'Requested Amount', 'Requested amount'] as $removed) {
            self::assertStringNotContainsString($removed, $adminBlade.$adminJs.$employeeJs.$approverJs);
        }
        foreach (['Department Approver'] as $removed) {
            self::assertStringNotContainsString($removed, $adminJs);
        }
        foreach (['HR / Admin Processed By', 'HR / Admin Processed Date', 'activated_by_user', 'activated_at'] as $replacement) {
            self::assertStringContainsString($replacement, $adminJs);
            self::assertStringContainsString($replacement, $employeeJs);
        }
        self::assertStringContainsString("row.activated_by_user || '-'", $adminJs.$employeeJs);
        self::assertStringContainsString("row.activated_at || '-'", $adminJs.$employeeJs);
        self::assertStringNotContainsString('row.employer_certifier', $adminJs.$employeeJs);
        self::assertStringNotContainsString('row.employer_certified_at', $adminJs.$employeeJs);
        foreach (['Certification Reference', 'Certification Remarks', 'certification_reference', 'certification_remarks'] as $removed) {
            self::assertStringNotContainsString($removed, $adminJs.$employeeJs.$approverJs);
        }
        self::assertStringContainsString('Official Reference', $adminJs);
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
        self::assertStringContainsString('>View</button>', $approverJs);
        self::assertStringContainsString('attachmentRoute', $approverJs);
        self::assertStringContainsString("type === 'government_loan'", $payables);
        self::assertStringContainsString('Official government-agency obligation', $payables);
    }

    public function test_server_preview_and_release_availability_are_authoritative(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php'));
        $activation = file_get_contents(app_path('Services/GovernmentLoanActivationService.php'));
        self::assertStringContainsString('availableStartCutoffs', $controller);
        self::assertStringContainsString('coverage->build', $controller);
        self::assertStringContainsString('resolveNextAvailableForEmployee', file_get_contents(app_path('Services/GovernmentLoanCoverageService.php')));
        self::assertStringContainsString('resolveNextAvailableWeeklyForEmployee', file_get_contents(app_path('Services/GovernmentLoanCoverageService.php')));
        self::assertStringContainsString('CarbonImmutable::now', $activation);
        self::assertStringContainsString('government_loan_id', $controller);
    }

    public function test_employee_application_date_is_validated_and_stored_separately_from_routing_date(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeGovernmentLoanController.php'));
        $filing = file_get_contents(app_path('Services/GovernmentLoanFilingService.php'));

        self::assertStringContainsString("'application_date' => ['required', 'date_format:Y-m-d']", $controller);
        self::assertStringContainsString("'application_date' => \$applicationDate", $filing);
        self::assertStringContainsString("'status' => GovernmentLoan::STATUS_PENDING_ADMIN", $filing);
        self::assertStringContainsString("'department_approver_employee_id' => null", $filing);
        self::assertStringContainsString('Legacy department-approval filing flow intentionally disabled.', $filing);
        self::assertStringContainsString('// private readonly DepartmentApproverResolver $resolver,', $filing);
        self::assertStringContainsString("'filed_at' => now()", $filing);

        $preview = file_get_contents(app_path('Http/Controllers/Approval/DepartmentApproverPreviewController.php'));
        self::assertStringContainsString("if (\$validated['filing_type'] === 'government_loan')", $preview);
        self::assertStringContainsString("now(config('app.timezone', 'Asia/Manila'))->toDateString()", $preview);
    }

    public function test_government_loan_employee_approval_tile_is_commented_for_future_use(): void
    {
        $ribbon = file_get_contents(resource_path('views/shared/ribbon-sub.blade.php'));

        self::assertStringContainsString('Government Loan Requests approval tile retained for future workflow restoration.', $ribbon);
        self::assertStringContainsString("route('employee_page.approval.government_loans.index')", $ribbon);
        self::assertStringContainsString("Government Loan request submitted to HR/Admin for approval.", file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeGovernmentLoanController.php')));
    }

    public function test_admin_pending_filter_accepts_all_agency_statuses_and_dynamic_process_actions(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php'));
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));

        self::assertStringContainsString('$status = $filters[\'status\'] ?? GovernmentLoan::STATUS_PENDING_ADMIN', $controller);
        self::assertStringContainsString("'all',", $controller);
        self::assertStringContainsString("\$agencyStatus = \$filters['agency_status'] ?? null", $controller);
        self::assertStringContainsString('value="all">All Status', $blade);
        self::assertStringContainsString('value="pending">All Pending', $blade);
        self::assertStringContainsString('value="cancelled">Cancelled', $blade);
        self::assertStringContainsString('GovernmentLoanActionDispatch', $adminJs);
        self::assertStringContainsString('async function openProcessModal(id)', $adminJs);
        self::assertStringContainsString('modal.show()', $adminJs);
    }

    public function test_admin_list_omits_all_agency_filter_and_initializes_action_dispatch_before_load(): void
    {
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $dispatch = file_get_contents(public_path('js/transaction/government_loan_action_dispatch.js'));

        self::assertStringContainsString("new URLSearchParams({ status: status?.value || 'all' })", $adminJs);
        self::assertStringContainsString("query.set('search', searchTerm)", $adminJs);
        self::assertStringContainsString('searching: false', $adminJs);
        self::assertStringContainsString('queueListLoad', $adminJs);
        self::assertStringContainsString("agencyStatus.value !== 'all'", $adminJs);
        self::assertStringNotContainsString('event.target.dataset', $adminJs);
        self::assertStringContainsString('data-view="${row.id}"', $adminJs);
        self::assertStringContainsString('data-process="${row.id}"', $adminJs);
        self::assertStringContainsString('data-reject="${row.id}"', $adminJs);
        self::assertStringContainsString('government_loan_action_dispatch.js', $blade);
        self::assertStringContainsString('fromTarget(target, container)', $dispatch);

        $declaration = strpos($adminJs, 'const queuePreview');
        $firstUse = strpos($adminJs, 'addEventListener(\'input\', queuePreview)');
        self::assertNotFalse($declaration);
        self::assertNotFalse($firstUse);
        self::assertLessThan($firstUse, $declaration);
    }

    public function test_admin_list_searches_supported_government_loan_fields_without_replacing_status_filters(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php'));

        self::assertStringContainsString("'search' => ['nullable', 'string', 'max:100']", $controller);
        foreach ([
            "where('application_reference', 'like', \$like)",
            "orWhere('official_loan_reference', 'like', \$like)",
            "orWhere('employee_name_snapshot', 'like', \$like)",
            "where('ecode', 'like', \$like)",
            "where('name', 'like', \$like)",
            "->when(\$agencyStatus !== null",
            "->when(\$status === 'pending'",
        ] as $contract) {
            self::assertStringContainsString($contract, $controller);
        }
    }

    public function test_supporting_document_display_is_labeled_as_an_amortization_file(): void
    {
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));

        self::assertStringContainsString('Supporting Document (Amortization File)', $adminJs);
        self::assertStringNotContainsString('Application attachment', $adminJs);
        self::assertStringContainsString('row.attachments', $adminJs);
    }

    public function test_processing_uses_server_derived_start_period_and_sweetalert_workflow(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $adminJs = file_get_contents(public_path('js/transaction/government_loans.js'));
        $approverJs = file_get_contents(public_path('js/employee_page/approval/government_loans.js'));
        foreach (['coverage_type','selected_periods[]','governmentLoanStartPeriod','governmentLoanPlannedEnd'] as $field) {
            self::assertStringContainsString($field, $blade);
        }
        foreach (['name="start_year"','name="start_cutoff"','name="frequency"'] as $removed) {
            self::assertStringNotContainsString($removed, $blade);
        }
        self::assertStringContainsString('name="start_month"', $blade);
        self::assertStringContainsString('server-authoritative preview', $adminJs);
        self::assertStringContainsString('resolveNextAvailableWeeklyForEmployee', file_get_contents(app_path('Services/GovernmentLoanCoverageService.php')));
        self::assertStringContainsString("title: 'Activate Government Loan?'", $adminJs);
        self::assertStringContainsString("title: 'Approve Government Loan Request?'", $approverJs);
        self::assertStringNotContainsString('confirm(', $adminJs.$approverJs);
        self::assertStringNotContainsString('alert(', $adminJs.$approverJs);
    }

    public function test_planned_end_mode_is_explicit_and_fixed_deadlines_are_server_calculated(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_20_000001_add_government_loan_planned_end_mode.php'));
        $coverage = file_get_contents(app_path('Services/GovernmentLoanCoverageService.php'));
        $calculator = file_get_contents(app_path('Services/GovernmentLoanScheduleCalculator.php'));
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));

        self::assertStringContainsString("string('planned_end_mode', 8)", $migration);
        self::assertStringContainsString("default('auto')", $migration);
        self::assertStringContainsString("planned_end_mode IN ('auto', 'fixed')", $migration);
        self::assertStringContainsString('fromFixedEnd', $coverage);
        self::assertStringContainsString('final selected payroll period is authoritative', $calculator);
        self::assertStringContainsString('name="planned_end_mode"', $blade);
        self::assertStringContainsString('value="fixed">Fixed Deadline', $blade);
        self::assertStringContainsString('Reset to Calculated', $blade);
    }

    public function test_phase_two_migration_and_models_define_canonical_weekly_ownership(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_19_000003_add_government_loan_enhancement.php'));
        $model = file_get_contents(app_path('Models/GovernmentLoanPeriodSelection.php'));
        $calculator = file_get_contents(app_path('Services/GovernmentLoanScheduleCalculator.php'));

        self::assertStringContainsString('government_loan_period_selections', $migration);
        self::assertStringContainsString("['government_loan_id', 'coverage_type', 'payroll_period']", $migration);
        self::assertStringContainsString("IN (4, 5, 6, 7, 8)", $migration);
        self::assertStringContainsString("IN (1, 2)", $migration);
        self::assertStringContainsString('periodSelections', file_get_contents(app_path('Models/GovernmentLoan.php')));
        self::assertStringContainsString('government_loan_id', $model);
        self::assertStringContainsString('COVERAGE_WEEKLY', $calculator);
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
