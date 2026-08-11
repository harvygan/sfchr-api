<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class PayrollLetterGoldenTemplateTest extends TestCase
{
    public function test_golden_template_is_a_clean_single_letter_sheet_with_reference_geometry(): void
    {
        $path = resource_path('templates/payroll_approval_letter_template.xlsx');
        self::assertFileExists($path);

        $workbook = IOFactory::load($path);
        self::assertSame(1, $workbook->getSheetCount());
        self::assertSame('LETTER', $workbook->getActiveSheet()->getTitle());
        self::assertSame('D2:J58', $workbook->getActiveSheet()->getPageSetup()->getPrintArea());

        $sheet = $workbook->getActiveSheet();
        self::assertSame(['No.', 'Employee ID.', 'Employee Name', 'Position', 'Account Number', 'Amount', 'Thru'], array_map(
            static fn (string $column): string => (string) $sheet->getCell($column . '17')->getValue(),
            ['D', 'E', 'F', 'G', 'H', 'I', 'J']
        ));
        self::assertEqualsWithDelta(4.109375, $sheet->getColumnDimension('D')->getWidth(), 0.001);
        self::assertEqualsWithDelta(18.5546875, $sheet->getColumnDimension('E')->getWidth(), 0.001);
        self::assertEqualsWithDelta(31.44140625, $sheet->getColumnDimension('F')->getWidth(), 0.001);
        self::assertEqualsWithDelta(26.5546875, $sheet->getColumnDimension('G')->getWidth(), 0.001);
        self::assertEqualsWithDelta(24.44140625, $sheet->getColumnDimension('H')->getWidth(), 0.001);
        self::assertEqualsWithDelta(18.109375, $sheet->getColumnDimension('I')->getWidth(), 0.001);
        self::assertSame('{{COMPANY_NAME}}', trim((string) $sheet->getCell('E2')->getValue()));
        self::assertSame('{{LETTER_DATE}}', (string) $sheet->getCell('D7')->getValue());
        self::assertStringContainsString('{{SUBJECT}}', (string) $sheet->getCell('D9')->getValue());
        self::assertSame('{{PREPARED_NAME}}', (string) $sheet->getCell('D50')->getValue());
        self::assertSame('{{REVIEWED_NAME}}', (string) $sheet->getCell('D56')->getValue());
        self::assertSame('{{APPROVED_NAME}}', (string) $sheet->getCell('G56')->getValue());
        self::assertGreaterThan(0, $sheet->getDrawingCollection()->count());

        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            self::assertFalse($sheet->getCell($coordinate)->isFormula(), $coordinate . ' unexpectedly contains a formula');
            self::assertStringNotContainsString('Detailed!', (string) $sheet->getCell($coordinate)->getValue());
            self::assertStringNotContainsString('VLOOKUP', strtoupper((string) $sheet->getCell($coordinate)->getValue()));
        }

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path));
        self::assertSame(1, substr_count((string) $zip->getFromName('xl/workbook.xml'), '<sheet '));
        self::assertNotFalse($zip->locateName('xl/drawings/drawing1.xml'));
        self::assertNotFalse($zip->locateName('xl/drawings/_rels/drawing1.xml.rels'));
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $dom = new \DOMDocument();
                self::assertTrue(@$dom->loadXML((string) $zip->getFromIndex($index)), $name . ' is invalid XML');
            }
        }
        $zip->close();
    }
}
