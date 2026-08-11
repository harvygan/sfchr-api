<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\LeaveTemplateWorkbookService;
use Tests\TestCase;
use ZipArchive;

class LeaveTemplateWorkbookServiceTest extends TestCase
{
    public function test_title_starts_at_b2_for_different_dynamic_widths(): void
    {
        $service = new LeaveTemplateWorkbookService();
        foreach ([
            ['ID-NO.', 'Name', 'YEARS OF SERVICE', 'PAID LEAVE 1', 'LEAVE', 'LEAVE WITH PAY LEFT'],
            ['ID-NO.', 'Name', 'YEARS OF SERVICE', 'PAID LEAVE 1', 'PAID LEAVE 2', 'PAID LEAVE 3', 'PAID LEAVE 4', 'LEAVE', 'LEAVE WITH PAY LEFT'],
        ] as $headers) {
            $file = $service->create(['company_name' => 'Configured Company Name', 'headers' => $headers, 'rows' => []]);
            $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
            $sheet = $zip->getFromName('xl/worksheets/sheet3.xml');
            $lastColumn = chr(65 + count($headers));
            self::assertStringContainsString('<c r="B2"', $sheet);
            self::assertStringContainsString('ref="B2:' . $lastColumn . '2"', $sheet);
            self::assertStringContainsString('<c r="B4"', $sheet);
            $zip->close(); @unlink($file);
        }
    }

    public function test_leave_workbook_is_valid_xml_with_dynamic_columns_and_print_area(): void
    {
        $file = (new LeaveTemplateWorkbookService())->create([
            'company_name' => 'A&D GROUP INCORPORATED',
            'headers' => ['ID-NO.', 'Name', 'YEARS OF SERVICE', 'PAID LEAVE 1', 'PAID LEAVE 2', 'LEAVE', 'LEAVE WITH PAY LEFT'],
            'rows' => [['A&D', 'Smith <Test> & Co.', '5', 'Aug 03, 2026', 'Aug 07, 2026', '5', '2.5']],
        ]);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($file));
        foreach (range(0, $zip->numFiles - 1) as $index) {
            $name = $zip->getNameIndex($index);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $dom = new \DOMDocument();
                self::assertTrue(@$dom->loadXML($zip->getFromIndex($index)), $name . ' is not valid XML');
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet3.xml');
        $workbook = $zip->getFromName('xl/workbook.xml');
        $contentTypes = $zip->getFromName('[Content_Types].xml');
        self::assertSame(1, preg_match_all('/<sheet\s/', $workbook));
        self::assertStringContainsString('name="LEAVES"', $workbook);
        self::assertStringContainsString('activeTab="0"', $workbook);
        self::assertStringNotContainsString('Detailed', $workbook);
        self::assertStringNotContainsString('Payslip', $workbook);
        self::assertStringNotContainsString('LETTER', $workbook);
        self::assertStringNotContainsString('RETENTION', $workbook);
        self::assertStringContainsString('/xl/worksheets/sheet3.xml', $contentTypes);
        self::assertStringNotContainsString('/xl/worksheets/sheet1.xml', $contentTypes);
        self::assertStringContainsString('Target="worksheets/sheet3.xml"', $zip->getFromName('xl/_rels/workbook.xml.rels'));
        self::assertStringContainsString('Target="../printerSettings/printerSettings3.bin"', $zip->getFromName('xl/worksheets/_rels/sheet3.xml.rels'));
        self::assertNotFalse($zip->locateName('xl/styles.xml'));
        self::assertNotFalse($zip->locateName('xl/theme/theme1.xml'));
        self::assertNotFalse($zip->locateName('xl/printerSettings/printerSettings3.bin'));
        self::assertFalse($zip->locateName('xl/worksheets/sheet1.xml') !== false);
        self::assertFalse($zip->locateName('xl/worksheets/sheet2.xml') !== false);
        self::assertStringContainsString('t="n"><v>5</v>', $sheet);
        self::assertStringContainsString('Smith &lt;Test&gt; &amp; Co.', $sheet);
        self::assertStringContainsString('PAID LEAVE 2', $sheet);
        self::assertStringContainsString('r="B2"', $sheet);
        self::assertStringContainsString('ref="B2:H2"', $sheet);
        self::assertMatchesRegularExpression('/<c r="B2" s="(?!342)\d+"/', $sheet);
        preg_match('/<c r="B2" s="(\d+)"/', $sheet, $styleMatch);
        $stylesDom = new \DOMDocument(); $stylesDom->loadXML($zip->getFromName('xl/styles.xml'));
        $stylesXPath = new \DOMXPath($stylesDom); $stylesXPath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $titleStyle = $stylesXPath->query('/x:styleSheet/x:cellXfs/x:xf')->item((int) $styleMatch[1]);
        $alignment = $titleStyle?->getElementsByTagName('alignment')->item(0);
        self::assertSame('left', $alignment?->getAttribute('horizontal'));
        self::assertSame('', $alignment?->getAttribute('indent'));
        self::assertStringContainsString('pageMargins', $sheet);
        self::assertStringContainsString('pageSetup', $sheet);
        self::assertStringContainsString('$H$5', $zip->getFromName('xl/workbook.xml'));
        $zip->close();
        @unlink($file);
    }
}
