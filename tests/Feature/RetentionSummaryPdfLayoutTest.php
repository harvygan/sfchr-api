<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Report\RetentionReportLayoutSpec;
use Tests\TestCase;

class RetentionSummaryPdfLayoutTest extends TestCase
{
    public function test_one_record_pdf_html_keeps_titles_single_line_and_uses_only_one_employee_row(): void
    {
        $html = view('pages.report.exports.retention_summary', [
            'rows' => [['employee_no' => '02-20-26', 'employee_name' => 'Agsalog, Harvy T.', 'retention_type' => 'UNSPECIFIED', 'amount' => 500.00]],
            'total' => 500.00,
            'headers' => ['EMPLOYEE NO.', 'NAME', 'TYPE OF RETENTION', 'RETENTION AMOUNT'],
            'settings' => [
                'company_name' => 'A&D GROUP INCORPORATED',
                'report_title' => 'Retention as of September 1-30, 2026',
                'prepared_label' => 'Prepared by:', 'prepared_name' => 'Prepared Name', 'prepared_position' => 'Prepared Position',
                'checked_label' => 'Checked by:', 'checked_name' => 'Checked Name', 'checked_position' => 'Checked Position',
                'reviewed_label' => 'Reviewed by:', 'reviewed_name' => 'Reviewed Name', 'reviewed_position' => 'Reviewed Position',
                'approved_label' => 'Approved by:', 'approved_name' => 'Approved Name', 'approved_position' => 'Approved Position',
            ],
            'layout' => RetentionReportLayoutSpec::asArray(),
        ])->render();

        self::assertSame(1, substr_count($html, 'class="employee-detail-row"'));
        self::assertStringContainsString('A&amp;D GROUP INCORPORATED', $html);
        self::assertStringContainsString('Retention as of September 1-30, 2026', $html);
        self::assertStringContainsString('TOTAL', $html);
        self::assertStringContainsString('Prepared Name', $html);
        self::assertStringContainsString('Checked Name', $html);
        self::assertStringContainsString('Reviewed Name', $html);
        self::assertStringContainsString('Approved Name', $html);
        self::assertSame(12, substr_count($html, 'class="reserved-detail-row"'));
        self::assertSame(13, RetentionReportLayoutSpec::detailCapacity());
    }
}
