<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\RetentionReportWorkbookService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

class RetentionReportWorkbookServiceTest extends TestCase
{
    public function test_retention_workbook_is_single_sheet_and_keeps_numeric_amounts(): void
    {
        $path = (new RetentionReportWorkbookService())->create('Retention Payroll Deduction Summary', ['EMPLOYEE NO.', 'NAME', 'TYPE OF RETENTION', 'RETENTION AMOUNT'], [['E-001', 'Example Employee', 'MANDATORY', 100000000.00]], ['company_name' => 'Test'], 100000000.00);
        $book = IOFactory::load($path);
        $sheet = $book->getActiveSheet();

        self::assertCount(1, $book->getSheetNames());
        self::assertSame('E-001', $sheet->getCell('B6')->getValue());
        self::assertSame(100000000.0, (float) $sheet->getCell('E6')->getValue());
        self::assertSame('#,##0.00', $sheet->getStyle('E19')->getNumberFormat()->getFormatCode());
        self::assertSame('B1:E33', $sheet->getPageSetup()->getPrintArea());
        self::assertSame(1, $sheet->getPageSetup()->getFitToWidth());
        self::assertSame(0, $sheet->getPageSetup()->getFitToHeight());
        self::assertSame(16.21875, $sheet->getColumnDimension('B')->getWidth());
        self::assertSame(29.6640625, $sheet->getColumnDimension('C')->getWidth());
        self::assertSame('Prepared by:', $sheet->getCell('B22')->getValue());
        self::assertSame('Checked by:', $sheet->getCell('D22')->getValue());

        $book->disconnectWorksheets();
        @unlink($path);
    }

    public function test_golden_retention_template_is_clean_and_reference_shaped(): void
    {
        $book = IOFactory::load(dirname(__DIR__, 3) . '/resources/templates/retention_payroll_deduction_summary_template.xlsx');
        self::assertSame(['RETENTION'], $book->getSheetNames());
        $sheet = $book->getSheetByName('RETENTION');
        self::assertSame('EMPLOYEE NO.', $sheet->getCell('B5')->getValue());
        self::assertSame('NAME', $sheet->getCell('C5')->getValue());
        self::assertSame('TYPE OF RETENTION', $sheet->getCell('D5')->getValue());
        self::assertSame('RETENTION AMOUNT', $sheet->getCell('E5')->getValue());
        self::assertSame('B1:E33', $sheet->getPageSetup()->getPrintArea());
        self::assertStringNotContainsString('Detailed!', json_encode($sheet->toArray()));
        $book->disconnectWorksheets();
    }
}
