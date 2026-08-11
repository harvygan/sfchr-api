<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use PHPUnit\Framework\TestCase;

class RetentionSummaryPdfViewContractTest extends TestCase
{
    public function test_pdf_blade_reproduces_reserved_detail_rows_and_keeps_signature_grid(): void
    {
        $html = file_get_contents(dirname(__DIR__, 3) . '/resources/views/pages/report/exports/retention_summary.blade.php');
        self::assertStringContainsString('class="employee-detail-row"', $html);
        self::assertStringContainsString('class="reserved-detail-row"', $html);
        self::assertStringContainsString('white-space: nowrap', $html);
        self::assertStringContainsString('class="signature-grid"', $html);
        self::assertStringContainsString('prepared_label', $html);
        self::assertStringContainsString('checked_label', $html);
        self::assertStringContainsString('reviewed_label', $html);
        self::assertStringContainsString('approved_label', $html);
        self::assertStringContainsString('col:nth-child(4)', $html);
    }

    public function test_summary_controller_uses_dompdf_blade_and_not_spreadsheet_pdf_writer(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 3) . '/app/Http/Controllers/Pages/Report/RetentionReportController.php');
        self::assertStringContainsString("Pdf::loadView('pages.report.exports.retention_summary'", $controller);
        self::assertStringNotContainsString('SpreadsheetPdfWriter', $controller);
        self::assertStringNotContainsString('Writer\\Pdf\\Dompdf', $controller);
    }
}
