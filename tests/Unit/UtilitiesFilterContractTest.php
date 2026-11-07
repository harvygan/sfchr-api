<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class UtilitiesFilterContractTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_phase_two_views_have_independent_filter_state_keys_and_reset_controls(): void
    {
        $pages = [
            ['resources/views/pages/transaction/government_loans.blade.php', 'utilities.transaction.government_loans', 'governmentLoanResetFilters'],
            ['resources/views/pages/transaction/cash_advance.blade.php', 'utilities.transaction.cash_advance', 'adminCashAdvanceResetFilters'],
            ['resources/views/pages/transaction/retention_requests.blade.php', 'utilities.transaction.retention_requests', 'retentionRequestResetFilters'],
            ['resources/views/pages/transaction/retention_withdrawals.blade.php', 'utilities.transaction.retention_withdrawals', 'retentionResetFilters'],
            ['resources/views/pages/transaction/partials/company_loan_requests.blade.php', 'utilities.transaction.company_loans', 'companyLoanResetFilters'],
            ['resources/views/pages/report/cash_advance.blade.php', 'utilities.employee.cash_advance', 'valeReportResetFilters'],
            ['resources/views/pages/report/company_loans.blade.php', 'utilities.employee.company_loans', 'companyLoanReportResetFilters'],
            ['resources/views/pages/report/retention.blade.php', 'utilities.employee.retention', 'retentionReportResetFilters'],
            ['resources/views/pages/report/account_charges.blade.php', 'utilities.employee.account_charges', 'accountChargeResetFilters'],
            ['resources/views/pages/transaction/company_issued_items_monitoring.blade.php', 'utilities.employee.issued_items', 'issuedMonitoringResetFilters'],
        ];

        $keys = [];
        foreach ($pages as [$path, $key, $resetId]) {
            $view = $this->read($path);
            self::assertStringContainsString($key, $view, $path);
            self::assertStringContainsString($resetId, $view, $path);
            self::assertStringContainsString('js/shared/filter_state.js', $view, $path);
            self::assertStringContainsString('Branch', $view, $path);
            self::assertStringContainsString('Department', $view, $path);
            $keys[] = $key;
        }

        self::assertCount(count($pages), array_unique($keys));
    }

    public function test_phase_two_backend_endpoints_use_independent_organization_predicates(): void
    {
        $controllers = [
            'app/Http/Controllers/Pages/Transactions/GovernmentLoanController.php',
            'app/Http/Controllers/Pages/Transactions/CashAdvanceController.php',
            'app/Http/Controllers/Pages/Transactions/RetentionRequestController.php',
            'app/Http/Controllers/Pages/Transactions/RetentionWithdrawalController.php',
            'app/Http/Controllers/Pages/Transactions/CompanyLoanController.php',
            'app/Http/Controllers/Pages/Report/CashAdvanceReportController.php',
            'app/Http/Controllers/Pages/Report/CompanyLoanReportController.php',
            'app/Http/Controllers/Pages/Report/RetentionReportController.php',
            'app/Http/Controllers/Pages/Transactions/EmployeeAccountChargeController.php',
            'app/Http/Controllers/Pages/Transactions/CompanyIssuedItemTransactionController.php',
        ];

        foreach ($controllers as $path) {
            $source = $this->read($path);
            self::assertStringContainsString('OrganizationFilterOptions', $source, $path);
            self::assertStringNotContainsString('does not belong to the selected Branch', $source, $path);
        }

        $retentionController = $this->read('app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');
        self::assertStringContainsString('public function stopList(Request $request)', $retentionController);
        self::assertStringContainsString('EmployeeRetentionStopRequest::query()', $retentionController);
        self::assertStringContainsString('OrganizationFilterOptions::applyToEmployeeRelation', $retentionController);

        $helper = $this->read('app/Support/OrganizationFilterOptions.php');
        self::assertStringContainsString("where('branch', \$branchId)", $helper);
        self::assertStringContainsString("where('dept', \$departmentId)", $helper);
        self::assertStringNotContainsString("where('combranch'", strtolower($helper));
    }

    public function test_phase_two_scripts_send_organization_filters_and_restore_structured_state(): void
    {
        $scripts = [
            'public/js/transaction/government_loans.js',
            'public/js/transaction/cash_advance.js',
            'public/js/transaction/retention_requests.js',
            'public/js/transaction/retention_withdrawals.js',
            'public/js/transaction/company_loans.js',
            'public/js/report/cash_advance.js',
            'public/js/report/company_loans.js',
            'public/js/report/retention.js',
            'public/js/report/account_charges.js',
            'public/js/transaction/company_issued_items_monitoring.js',
        ];

        foreach ($scripts as $path) {
            $source = $this->read($path);
            self::assertStringContainsString('branch_id', $source, $path);
            self::assertStringContainsString('department_id', $source, $path);
            self::assertStringContainsString('restore', strtolower($source), $path);
            self::assertStringContainsString('ResetFilters', $source, $path);
        }

    }

    public function test_issued_items_monitoring_keeps_permission_on_page_and_ajax_routes(): void
    {
        $routes = $this->read('routes/web.php');
        $monitoring = "Route::get('/monitoring', 'monitoring')->name('monitoring')->middleware('permission:report company issued items')";
        $load = "Route::get('/monitoring/load', 'monitoringLoad')->name('monitoring.load')->middleware('permission:report company issued items')";

        self::assertStringContainsString($monitoring, $routes);
        self::assertStringContainsString($load, $routes);
    }

    public function test_transaction_company_loan_additional_tab_has_independent_organization_filters(): void
    {
        $view = $this->read('resources/views/pages/transaction/partials/company_loan_requests.blade.php');
        $script = $this->read('public/js/transaction/company_loans.js');

        foreach ([
            'companyLoanAdditionalStatus',
            'companyLoanAdditionalBranch',
            'companyLoanAdditionalDepartment',
            'companyLoanAdditionalResetFilters',
        ] as $control) {
            self::assertStringContainsString($control, $view, $control);
        }

        self::assertStringContainsString("branch_id: $('#companyLoanAdditionalBranch').val()", $script);
        self::assertStringContainsString("department_id: $('#companyLoanAdditionalDepartment').val()", $script);
        self::assertStringContainsString('saved.additional', $script);
        self::assertStringContainsString('hrmis-utility-filter-grid--4', $view);

        $styles = $this->read('public/assets/css/employee_page/company-loan-approval.css');
        self::assertStringContainsString('#companyLoansPage .company-loan-filters.d-none', $styles);
        self::assertStringContainsString('display: none !important', $styles);
    }

    public function test_transaction_cash_advance_uses_one_dynamic_status_filter_for_both_tabs(): void
    {
        $view = $this->read('resources/views/pages/transaction/cash_advance.blade.php');
        $script = $this->read('public/js/transaction/cash_advance.js');
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/CashAdvanceController.php');

        self::assertSame(1, substr_count($view, 'id="adminCashAdvanceStatus"'));
        self::assertStringNotContainsString('additionalRequestStatus', $view);
        self::assertStringNotContainsString('additionalDeductionFilters', $view);
        self::assertStringContainsString('CASH_ADVANCE_STATUS_OPTIONS', $script);
        self::assertStringContainsString("additional_deductions: [", $script);
        self::assertStringContainsString('renderStatusOptions(activeCashAdvanceView', $script);
        self::assertStringContainsString('date_from: $(\'#adminCashAdvanceDateFrom\').val()', $script);
        self::assertStringContainsString('date_to: $(\'#adminCashAdvanceDateTo\').val()', $script);
        self::assertStringContainsString("activeCashAdvanceView === 'additional_deductions' ? 'all' : ''", $script);
        self::assertStringNotContainsString('additionalRequestStatus', $script);
        self::assertStringContainsString("'date_from' => ['nullable', 'date']", $controller);
        self::assertStringContainsString("whereDate('created_at', '>=', \$dateFrom)", $controller);
        self::assertStringContainsString("whereDate('created_at', '<=', \$dateTo)", $controller);
    }
}
