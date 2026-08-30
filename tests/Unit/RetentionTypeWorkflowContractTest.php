<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use PHPUnit\Framework\TestCase;

class RetentionTypeWorkflowContractTest extends TestCase
{
    public function test_hr_filing_exposes_and_requires_the_established_retention_types(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root . '/resources/views/pages/transaction/retention_requests.blade.php');
        $controller = file_get_contents($root . '/app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');
        $service = file_get_contents($root . '/app/Services/RetentionRequestService.php');
        $javascript = file_get_contents($root . '/public/js/transaction/retention_requests.js');

        self::assertStringContainsString('name="retention_type"', $view);
        self::assertStringContainsString('id="retentionType"', $view);
        self::assertStringContainsString('value="mandatory">Mandatory', $view);
        self::assertStringContainsString('value="discretionary">Discretionary', $view);
        self::assertStringContainsString("'retention_type' => ['required', Rule::in([", $controller);
        self::assertStringContainsString('Retention type is required for HR-filed requests.', $service);
        self::assertStringContainsString('Invalid retention type.', $service);
        self::assertContains('retention_type', (new EmployeeRetentionRequest())->getFillable());
        self::assertStringNotContainsString('$approverFallback', $javascript);
        self::assertStringNotContainsString('data-approver-fallback', $view);
        self::assertStringContainsString("\$approverHidden.prop('disabled', mandatory)", $javascript);
    }

    public function test_legacy_nulls_have_an_unspecified_display_fallback(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');
        $authorizationReport = file_get_contents($root . '/app/Services/Report/RetentionAuthorizationReportDataService.php');
        $summaryReport = file_get_contents($root . '/app/Services/Report/RetentionPayrollSummaryReportDataService.php');

        self::assertStringContainsString("default => 'Unspecified'", $controller);
        self::assertStringContainsString(": 'Unspecified'", $authorizationReport);
        self::assertStringContainsString(": 'UNSPECIFIED'", $summaryReport);
    }

    public function test_employee_filing_is_discretionary_only_and_uses_canonical_cutoff_controls(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root.'/resources/views/pages/employee_page/filling/retention/index.blade.php');
        $controller = file_get_contents($root.'/app/Http/Controllers/Employee_Pages/EmployeeRetentionFilingController.php');
        $javascript = file_get_contents($root.'/public/js/employee_page/filling/retention/employee_retention_filing.js');

        self::assertStringContainsString('name="retention_type" value="discretionary"', $view);
        self::assertStringNotContainsString('value="mandatory"', $view);
        self::assertStringContainsString('name="end_month"', $view);
        self::assertStringContainsString('name="end_year"', $view);
        self::assertStringContainsString('name="end_pay_period"', $view);
        self::assertStringNotContainsString('name="deduction_start_date"', $view);
        self::assertStringNotContainsString('name="deduction_end_date"', $view);
        self::assertStringNotContainsString('retentionEmployeePickerModal', $view);
        self::assertStringContainsString("Rule::in([EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY])", $controller);
        self::assertStringNotContainsString('Invalid Operations Manager', $javascript);
    }

    public function test_cash_advance_approval_has_no_percentage_or_date_schedule_input(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root.'/resources/views/pages/transaction/cash_advance.blade.php');

        self::assertStringContainsString('name="end_month"', $view);
        self::assertStringContainsString('name="end_year"', $view);
        self::assertStringContainsString('name="end_pay_period"', $view);
        self::assertStringNotContainsString('name="start_deduction_date"', $view);
        self::assertStringNotContainsString('name="deduction_percentage"', $view);
    }

    public function test_employee_schedule_and_reports_use_business_friendly_percentage_and_status_labels(): void
    {
        $root = dirname(__DIR__, 2);
        $employeeView = file_get_contents($root.'/resources/views/pages/employee_page/retention/index.blade.php');
        $employeeJs = file_get_contents($root.'/public/js/employee_page/retention/retention.js');
        $requestJs = file_get_contents($root.'/public/js/transaction/retention_requests.js');
        $reportJs = file_get_contents($root.'/public/js/report/retention.js');
        $reportPdf = file_get_contents($root.'/resources/views/pages/report/exports/retention_authorization.blade.php');

        self::assertStringContainsString('Deduction Schedule', $employeeView);
        self::assertStringNotContainsString('>Projected Plan<', $employeeView);
        self::assertStringContainsString("posted: 'Deducted'", $employeeJs);
        self::assertStringContainsString("projected: 'Scheduled'", $employeeJs);
        self::assertStringContainsString('Calculated at payroll', $employeeJs);
        self::assertStringContainsString('% of Gross Income', $employeeJs);
        self::assertStringContainsString('deduction_display', $requestJs);
        self::assertStringContainsString('deduction_display', $reportJs);
        self::assertStringContainsString("['deduction_display']", $reportPdf);
    }
}
