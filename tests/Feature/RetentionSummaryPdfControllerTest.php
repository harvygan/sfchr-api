<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Pages\Report\RetentionReportController;
use App\Services\Report\ReportExportSettingsService;
use App\Services\Report\RetentionPayrollSummaryReportDataService;
use Illuminate\Http\Request;
use Tests\TestCase;

class RetentionSummaryPdfControllerTest extends TestCase
{
    public function test_summary_pdf_controller_returns_dompdf_blade_output(): void
    {
        $this->mock(RetentionPayrollSummaryReportDataService::class, function ($mock): void {
            $mock->shouldReceive('build')->once()->andReturn([
                'rows' => [['employee_no' => '02-20-26', 'employee_name' => 'Agsalog, Harvy T.', 'retention_type' => 'UNSPECIFIED', 'amount' => 500.00]],
                'total' => 500.00,
                'coverage_title' => 'Retention as of August 1-15, 2026',
            ]);
        });
        $this->mock(ReportExportSettingsService::class, function ($mock): void {
            $mock->shouldReceive('resolve')->once()->andReturn([
                'company_name' => 'A&D GROUP INCORPORATED',
                'prepared_name' => 'Prepared Name', 'prepared_position' => 'Prepared Position',
                'checked_name' => 'Checked Name', 'checked_position' => 'Checked Position',
                'reviewed_name' => 'Reviewed Name', 'reviewed_position' => 'Reviewed Position',
                'approved_name' => 'Approved Name', 'approved_position' => 'Approved Position',
            ]);
        });

        $response = app(RetentionReportController::class)->payrollSummaryPdf(Request::create('/report/retention/payroll-summary/pdf', 'GET', ['month' => 8, 'year' => 2026, 'period_id' => 1]));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $response->getContent());
    }
}
