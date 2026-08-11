<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\DynamicReportWorkbookService;
use App\Services\Report\ReportExportSettingsService;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class DynamicReportWorkbookServiceTest extends TestCase
{
    public function test_workbook_contains_dynamic_rows_and_named_sheet(): void
    {
        $path = (new DynamicReportWorkbookService())->create('Dynamic Leave', ['Employee', 'Amount'], [['A-1', '10.00'], ['A-2', '20.00']]);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path));
        self::assertStringContainsString('Dynamic Leave', $zip->getFromName('xl/workbook.xml'));
        self::assertStringContainsString('A-2', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        @unlink($path);
    }

    public function test_placeholder_interpolation_keeps_unknown_values_visible(): void
    {
        $service = new ReportExportSettingsService();
        self::assertSame('Payroll August 2026 / {unknown}', $service->interpolate('Payroll {month} {year} / {unknown}', ['month' => 'August', 'year' => 2026]));
    }
}
