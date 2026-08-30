<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use PHPUnit\Framework\TestCase;

class RetentionReportViewContractTest extends TestCase
{
    public function test_retention_page_has_tabbed_report_workspace_and_shared_download_toolbar(): void
    {
        $html = file_get_contents(dirname(__DIR__, 3) . '/resources/views/pages/report/retention.blade.php');
        self::assertSame(1, substr_count($html, 'id="retentionReportTabs"'));
        self::assertSame(1, substr_count($html, 'data-retention-mode="authorization"'));
        self::assertSame(1, substr_count($html, 'data-retention-mode="summary"'));
        self::assertSame(1, substr_count($html, 'id="btnRetentionExportExcel"'));
        self::assertSame(1, substr_count($html, 'id="btnRetentionExportPdf"'));
        self::assertSame(1, substr_count($html, 'id="retentionAuthorizationPanel"'));
        self::assertSame(1, substr_count($html, 'id="retentionPayrollSummaryPanel"'));
        self::assertSame(1, substr_count($html, 'class="card border-0 shadow-sm"'));
        self::assertStringNotContainsString('id="retentionReportToolbar"', $html);
        self::assertStringNotContainsString('id="btnRetentionSummaryExcel"', $html);
        self::assertStringNotContainsString('id="btnRetentionSummaryPdf"', $html);
        self::assertStringNotContainsString('retentionSummaryRunKey', $html);
        self::assertStringNotContainsString('id="retentionReportMode"', $html);
    }
}
