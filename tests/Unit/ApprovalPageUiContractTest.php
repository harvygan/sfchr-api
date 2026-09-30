<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class ApprovalPageUiContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_leave_and_official_business_view_actions_use_shared_unclipped_sizing(): void
    {
        $root = dirname(__DIR__, 2);
        $leave = file_get_contents($root . '/resources/views/pages/employee_page/approval/leave/index.blade.php');
        $officialBusiness = file_get_contents($root . '/resources/views/pages/employee_page/approval/official_business/index.blade.php');
        $styles = file_get_contents($root . '/public/assets/css/employee_page/approval-actions.css');

        self::assertIsString($leave);
        self::assertIsString($officialBusiness);
        self::assertIsString($styles);
        self::assertStringContainsString('approval-actions.css', $leave);
        self::assertStringContainsString('approval-actions.css', $officialBusiness);
        self::assertStringContainsString('class="btn btn-primary btn-sm la-action-btn btn-view-leave"', $root === '' ? '' : file_get_contents($root . '/public/js/employee_page/approval/leave/leave.js'));
        self::assertStringContainsString('class="btn btn-primary btn-sm oba-action-btn btn-view-ob"', file_get_contents($root . '/public/js/employee_page/approval/official_business/official_business.js'));
        self::assertStringContainsString('min-width: 72px', $styles);
        self::assertStringContainsString('white-space: nowrap', $styles);
    }

    public function test_travel_pass_disapproval_label_preserves_existing_handler_and_route(): void
    {
        $root = dirname(__DIR__, 2);
        $script = file_get_contents($root . '/public/js/employee_page/approval/travel_pass/travel_pass.js');
        $view = file_get_contents($root . '/resources/views/pages/employee_page/approval/travel_order/index.blade.php');

        self::assertIsString($script);
        self::assertIsString($view);
        self::assertStringContainsString('class="btn btn-outline-danger btn-reject"', $script);
        self::assertStringContainsString("confirmButtonText: 'Disapprove'", $script);
        self::assertStringContainsString('> Disapprove</button>', $script);
        self::assertStringContainsString("reject: @json(route('employee_page.approval.travel_pass.reject'", $view);
        self::assertStringContainsString("'.btn-reject'", $script);
    }

    public function test_approval_detail_payloads_use_centralized_position_presentation(): void
    {
        $controllers = [
            'app/Http/Controllers/Employee_Pages/EmployeeLeaveApprovalController.php',
            'app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOfficialBusinessApprovalController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOvertimeRequestApprovalController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOvertimeClaimApprovalController.php',
        ];

        foreach ($controllers as $controller) {
            $source = $this->read($controller);
            self::assertStringContainsString('displayPositionTitle()', $source, $controller);
            self::assertDoesNotMatchRegularExpression(
                "/['\"]designation['\"]\s*=>\s*\$[^\n]*\?->designation/",
                $source,
                $controller
            );
        }
    }

    public function test_overtime_claim_name_and_position_use_the_same_request_employee(): void
    {
        $source = $this->read('app/Http/Controllers/Employee_Pages/EmployeeOvertimeClaimApprovalController.php');

        self::assertStringContainsString('$requestEmployee = $row->employee ?? $row->employeeByDtr;', $source);
        self::assertStringContainsString("'employee_name'      => \$requestEmployee?->full_name", $source);
        self::assertStringContainsString("'employee_code'      => \$requestEmployee?->ecode", $source);
        self::assertStringContainsString("'designation'        => \$requestEmployee?->displayPositionTitle()", $source);
        self::assertStringNotContainsString("'designation'        => \$row->employee?->designation", $source);
    }

    public function test_known_approval_presentation_files_do_not_expose_reject_vocabulary(): void
    {
        $presentationFiles = [
            'public/js/employee_page/approval/leave/leave.js',
            'public/js/employee_page/approval/official_business/official_business.js',
            'public/js/employee_page/approval/travel_pass/travel_pass.js',
            'public/js/employee_page/approval/travel_order/travel_order.js',
            'public/js/employee_page/approval/overtime_request/overtime_request.js',
            'public/js/employee_page/approval/overtime_claim/overtime_claim.js',
            'public/js/employee_page/approval/service_charge/service_charge.js',
            'public/js/employee_page/retention/retention_approvals.js',
            'public/js/employee_page/approval/retention_requests/retention_requests.js',
            'public/js/employee_page/approval/retention_withdrawals/retention_withdrawals.js',
            'public/js/employee_page/approval/cash_advance_requests/cash_advance_requests.js',
            'public/js/employee_page/approval/government_loans.js',
            'public/js/transaction/cash_advance.js',
            'public/js/transaction/government_loans.js',
            'public/js/transaction/retention_requests.js',
            'public/js/transaction/retention_withdrawals.js',
        ];

        foreach ($presentationFiles as $file) {
            $source = $this->read($file);
            self::assertDoesNotMatchRegularExpression('/>\s*Reject(?:ed|ing)?(?:\s+Request)?\s*</i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/(?:title|inputLabel|confirmButtonText)\s*:\s*[\'\"](?:Reject|Rejection)/i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/Swal\.fire\(\s*[\'\"]Rejected/i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/\b(?:Unable|Failed) to reject\b/i', $source, $file);
        }
    }

    public function test_account_charge_filing_uses_shared_category_source_and_frequency_specific_controls(): void
    {
        $view = $this->read('resources/views/pages/transaction/general_charge_atd_filing.blade.php');
        $script = $this->read('public/js/transaction/general_charge_atd_filing.js');
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/GeneralChargeAuthorizationController.php');
        $routes = $this->read('routes/web.php');

        self::assertStringContainsString('id="gcEmployee"', $view);
        self::assertStringContainsString('id="gcEmployeeCodePreview"', $view);
        self::assertStringContainsString('id="gcEmployeeDepartmentPreview"', $view);
        self::assertStringContainsString('id="gcEmployeePositionPreview"', $view);
        self::assertStringContainsString('id="gcEmployeeDateHiredPreview"', $view);
        self::assertStringContainsString("employees: @json(route('transaction.account_charge.employees'))", $view);
        self::assertStringContainsString("categories: @json(route('transaction.account_charge.categories.list'))", $view);
        self::assertStringContainsString("weeklyPeriods: @json(route('transaction.account_charge.weekly-periods'))", $view);
        self::assertStringContainsString('id="gcCategorySetupTable"', $view);
        self::assertStringContainsString('id="gcCategoryForm" method="post" action="{{ route(\'transaction.account_charge.categories.store\') }}"', $view);
        self::assertStringContainsString('type="submit" id="gcCategorySave"', $view);
        self::assertStringNotContainsString('gcCategoryOrder', $view);
        self::assertStringNotContainsString('>Order</th>', $view);
        self::assertStringContainsString('id="gcRegularFrequencyControls"', $view);
        self::assertStringContainsString('id="gcWeeklyFrequencyControls"', $view);
        self::assertStringContainsString('id="gcAutoStartPeriod"', $view);
        self::assertStringContainsString('id="gcStartMonth"', $view);
        self::assertStringContainsString('id="gcStartPayPeriod"', $view);
        self::assertStringContainsString('id="gcSelectAllWeeklyPeriods"', $view);
        self::assertStringContainsString('data-frequency-panel="weekly"', $view);
        self::assertStringContainsString('id="gcInstallmentCount"', $view);
        self::assertStringContainsString('id="gcSchedulePreview"', $view);
        self::assertStringContainsString('id="gcCalculatedEndPeriod"', $view);
        self::assertStringContainsString('general_charge_atd_filing.js', $view);
        self::assertStringNotContainsString('@foreach($categories as $category)', $view);
        self::assertStringNotContainsString('Deduction Method', $view);
        self::assertStringNotContainsString('Installment Amount', $view);

        self::assertStringContainsString('function setupEmployeeSearch()', $script);
        self::assertStringContainsString('function initializeManagementTable()', $script);
        self::assertStringContainsString('responsive: false', $script);
        self::assertStringContainsString('initializeManagementTable();', $script);
        self::assertStringNotContainsString('ACCOUNT_CHARGE_DIAGNOSTIC', $script);
        self::assertStringNotContainsString('ajaxPrefilter', $script);
        self::assertStringContainsString('processResults: response => {', $script);
        self::assertStringContainsString('employeeOptionsById[String(employee.id)] = employee', $script);
        self::assertStringContainsString('transport: function (params, success, failure)', $script);
        self::assertStringContainsString('success(response);', $script);
        self::assertStringContainsString('failure(xhr);', $script);
        self::assertStringContainsString("on('change.gcAccountCharge', frequencyChanged)", $script);
        self::assertStringContainsString('function syncManualStartFields()', $script);
        self::assertStringContainsString('function syncFrequencyControls(clearOppositeSelection = false)', $script);
        self::assertStringContainsString("$('.gc-regular-frequency:checked')", $script);
        self::assertStringContainsString("$('.gc-weekly-period:checked')", $script);
        self::assertStringContainsString("addEventListener('shown.bs.modal'", $script);
        self::assertStringContainsString("id=\"gcCategoryFeedback\"", $view);
        self::assertStringContainsString("'Category saved.'", $script);
        self::assertStringContainsString("const categoryForm = $('#gcCategoryForm');", $script);
        self::assertStringContainsString("categoryForm.off('submit.gcAccountCharge').on('submit.gcAccountCharge'", $script);
        self::assertStringContainsString('event.preventDefault();', $script);
        self::assertStringContainsString("is_active: $('#gcCategoryActive').is(':checked') ? 1 : 0", $script);
        self::assertStringContainsString('Calculating schedule', $script);
        self::assertStringContainsString('Categories could not be loaded', $script);

        self::assertStringContainsString("Route::get('/weekly-periods', 'weeklyPeriods')", $routes);
        self::assertStringContainsString("Route::get('/categories/list', 'categories')", $routes);
        self::assertStringContainsString('function weeklyPeriods(Request $request)', $controller);
        self::assertStringContainsString('EmployeeChargeCategory::query()', $controller);
    }

    public function test_account_charge_cleanup_keeps_report_payables_and_print_contracts_separate(): void
    {
        $reportView = $this->read('resources/views/pages/report/account_charges.blade.php');
        $reportScript = $this->read('public/js/report/account_charges.js');
        $reportController = $this->read('app/Http/Controllers/Pages/Transactions/EmployeeAccountChargeController.php');
        $payablesView = $this->read('resources/views/pages/employee_page/payables/index.blade.php');
        $payablesController = $this->read('app/Http/Controllers/Employee_Pages/EmployeePayablesController.php');
        $payablesScript = $this->read('public/js/employee_page/payables/payables.js');
        $printView = $this->read('resources/views/pages/report/account_charge_atd_print.blade.php');
        $printService = $this->read('app/Services/GeneralChargeAtdPrintService.php');

        self::assertStringContainsString('@foreach($categories as $category)', $reportView);
        self::assertStringContainsString("category: $('#accountChargeCategory').val()", $reportScript);
        self::assertStringContainsString("where('source_type', EmployeeAccountCharge::SOURCE_GENERAL_CHARGE)", $reportController);
        self::assertStringContainsString("EmployeeChargeCategory::query()", $reportController);
        self::assertStringContainsString('id="sumAccountCharge"', $payablesView);
        self::assertStringContainsString('total_account_charge_amount', $payablesController);
        self::assertStringContainsString("row.source_type === 'general_charge'", $payablesScript);
        self::assertStringContainsString('window.openPrintPreview', $reportScript);
        self::assertStringContainsString('retention-atd.css', $printView);
        self::assertStringContainsString('Purpose:', $printView);
        self::assertStringNotContainsString('Reason / Description:', $printView);
        self::assertStringNotContainsString('Proposed deduction schedule', $printView);
        self::assertStringNotContainsString('Approval / authorization record', $printView);
        self::assertStringNotContainsString('Current Request Status', $printView);
        self::assertStringContainsString("'particulars' => 'Account Charge — '", $printService);
        self::assertStringContainsString("'purpose' => " . '$purpose', $printService);
    }

    public function test_rejected_filter_values_are_preserved_but_displayed_as_disapproved(): void
    {
        $views = [
            'resources/views/pages/employee_page/filling/cash_advance/index.blade.php',
            'resources/views/pages/employee_page/payables/index.blade.php',
            'resources/views/pages/employee_page/retention/approvals.blade.php',
            'resources/views/pages/transaction/cash_advance.blade.php',
            'resources/views/pages/transaction/employee_account_charges.blade.php',
            'resources/views/pages/transaction/government_loans.blade.php',
            'resources/views/pages/transaction/retention_requests.blade.php',
            'resources/views/pages/transaction/retention_withdrawals.blade.php',
        ];

        foreach ($views as $view) {
            $source = $this->read($view);
            self::assertStringContainsString('value="rejected">Disapproved</option>', $source, $view);
            self::assertStringNotContainsString('value="rejected">Rejected</option>', $source, $view);
        }
    }

    public function test_disapprove_copy_keeps_internal_reject_routes_and_fields(): void
    {
        $travelPassScript = $this->read('public/js/employee_page/approval/travel_pass/travel_pass.js');
        $governmentLoanView = $this->read('resources/views/pages/employee_page/approval/government_loans/index.blade.php');
        $cashAdvanceView = $this->read('resources/views/pages/transaction/cash_advance.blade.php');

        self::assertStringContainsString("title: 'Disapprove Travel Pass?'", $travelPassScript);
        self::assertStringContainsString("inputLabel: 'Disapproval Reason'", $travelPassScript);
        self::assertStringContainsString('C.reject', $travelPassScript);
        self::assertStringContainsString("government_loans.reject", $governmentLoanView);
        self::assertStringContainsString('name="rejection_reason"', $cashAdvanceView);
        self::assertStringContainsString('>Disapprove</button>', $cashAdvanceView);
    }
}
