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

        self::assertStringContainsString('name="retention_type"', $view);
        self::assertStringContainsString('id="retentionType"', $view);
        self::assertStringContainsString('value="mandatory">Mandatory', $view);
        self::assertStringContainsString('value="discretionary">Discretionary', $view);
        self::assertStringContainsString("'retention_type' => ['required', Rule::in([", $controller);
        self::assertStringContainsString('Retention type is required for HR-filed requests.', $service);
        self::assertStringContainsString('Invalid retention type.', $service);
        self::assertContains('retention_type', (new EmployeeRetentionRequest())->getFillable());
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
}
