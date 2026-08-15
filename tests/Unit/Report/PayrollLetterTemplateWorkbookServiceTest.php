<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\PayrollLetterTemplateWorkbookService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Tests\TestCase;
use ZipArchive;

class PayrollLetterTemplateWorkbookServiceTest extends TestCase
{
    public function test_letter_workbook_is_single_sheet_and_preserves_logo_package(): void
    {
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => [
                'company_name' => 'A&D & TEST', 'show_logo' => true,
                'show_address' => true, 'address' => 'Office: #11 Purok 1 Buenavista, Santiago City',
                'show_contact_number' => true, 'contact_number' => 'Contact: 0998-995-4423',
                'show_email' => true, 'email' => 'Email: hr.andgroup@gmail.com',
            ],
            'letter_date' => 'August 10, 2026', 'subject' => 'Subject <safe> with a long configured approval description that continues across the reference subject area without being truncated', 'body' => 'Body & text', 'thru' => 'ATM',
            'rows' => [[
                'employee_no' => '00123', 'employee_name' => 'Smith <Test> & Co.', 'department' => 'Finance',
                'position' => 'Accountant', 'account_no' => '000123456789', 'amount' => 1000.25,
            ]], 'total' => 1000.25,
        ]);
        $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
        $workbook = $zip->getFromName('xl/workbook.xml'); $sheet = $this->letterWorksheetXml($zip);
        self::assertSame(1, substr_count($workbook, '<sheet ')); self::assertStringContainsString('name="LETTER"', $workbook);
        self::assertStringContainsString("'LETTER'!\$D\$2:\$J\$58", $workbook);
        self::assertStringContainsString('r="E2"', $sheet);
        self::assertStringContainsString('<mergeCell ref="D7:E7"/>', $sheet);
        self::assertStringContainsString('<mergeCell ref="D18:J18"/>', $sheet);
        self::assertStringContainsString('r="F19"', $sheet);
        self::assertStringContainsString('r="G19"', $sheet);
        self::assertStringContainsString('r="H19"', $sheet);
        self::assertStringContainsString('r="I19"', $sheet);
        self::assertStringContainsString('r="J19"', $sheet);
        $this->assertWorksheetSemantics($sheet);
        $xml = new \DOMDocument(); self::assertTrue($xml->loadXML($sheet));
        $xpath = new \DOMXPath($xml); $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        self::assertNotFalse($zip->locateName('xl/drawings/drawing1.xml'));
        self::assertNotFalse($zip->locateName('xl/drawings/_rels/drawing1.xml.rels'));
        $mediaParts = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            if (str_starts_with($zip->getNameIndex($index), 'xl/media/')) {
                $mediaParts[] = $zip->getNameIndex($index);
            }
        }
        self::assertNotEmpty($mediaParts, 'Expected a packaged Letter logo image.');
        $loaded = IOFactory::load($file);
        self::assertSame(1, $loaded->getSheetCount());
        self::assertSame('LETTER', $loaded->getActiveSheet()->getTitle());
        self::assertSame('August 10, 2026', $loaded->getActiveSheet()->getCell('D7')->getValue());
        self::assertSame(str_repeat(' ', 30) . 'Office: #11 Purok 1 Buenavista, Santiago City', $loaded->getActiveSheet()->getCell('E3')->getValue());
        self::assertSame(str_repeat(' ', 30) . 'Contact: 0998-995-4423   Email: hr.andgroup@gmail.com', $loaded->getActiveSheet()->getCell('E4')->getValue());
        self::assertSame('000123456789', $loaded->getActiveSheet()->getCell('H19')->getValue());
        self::assertIsNumeric($loaded->getActiveSheet()->getCell('I19')->getValue());
        foreach (['D' => 4.75, 'E' => 20.0, 'F' => 32.5, 'G' => 24.0, 'H' => 26.0, 'I' => 16.0, 'J' => 7.5] as $column => $width) {
            self::assertEqualsWithDelta($width, $loaded->getActiveSheet()->getColumnDimension($column)->getWidth(), 0.001);
            self::assertFalse($loaded->getActiveSheet()->getColumnDimension($column)->getAutoSize());
        }
        self::assertSame(32.0, $loaded->getActiveSheet()->getRowDimension(17)->getRowHeight());
        self::assertSame(18.0, $loaded->getActiveSheet()->getRowDimension(19)->getRowHeight());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, $loaded->getActiveSheet()->getStyle('E19')->getAlignment()->getHorizontal());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, $loaded->getActiveSheet()->getStyle('F19')->getAlignment()->getHorizontal());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, $loaded->getActiveSheet()->getStyle('G19')->getAlignment()->getHorizontal());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, $loaded->getActiveSheet()->getStyle('H19')->getAlignment()->getHorizontal());
        self::assertTrue($loaded->getActiveSheet()->getStyle('F19')->getAlignment()->getWrapText());
        self::assertTrue($loaded->getActiveSheet()->getStyle('H19')->getAlignment()->getShrinkToFit());
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            $header = $loaded->getActiveSheet()->getStyle($column . '17');
            self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, $header->getAlignment()->getHorizontal());
            self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, $header->getAlignment()->getVertical());
            self::assertFalse($header->getAlignment()->getWrapText());
            self::assertFalse($header->getAlignment()->getShrinkToFit());
            self::assertSame(0, $header->getAlignment()->getIndent());
            self::assertTrue($header->getFont()->getBold());
            self::assertSame('Tahoma', $header->getFont()->getName());
            self::assertSame(12.0, $header->getFont()->getSize());
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                self::assertSame(Border::BORDER_THIN, $header->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle());
            }
        }
        self::assertSame(['No.', 'Employee ID.', 'Employee Name', 'Position', 'Account Number', 'Amount', 'Thru'], array_map(
            static fn (string $column): string => (string) $loaded->getActiveSheet()->getCell($column . '17')->getValue(),
            ['D', 'E', 'F', 'G', 'H', 'I', 'J']
        ));
        self::assertSame('DEPARTMENT: Finance', $loaded->getActiveSheet()->getCell('D18')->getValue());
        foreach (['E2:J2', 'E3:J3', 'E4:J4', 'D9:J9', 'D10:J10', 'D12:J12', 'D14:J14', 'D50:F50', 'D51:F51', 'D56:F56', 'D57:F57', 'G56:J56', 'G57:J57'] as $range) {
            self::assertContains($range, $loaded->getActiveSheet()->getMergeCells());
        }
        self::assertStringContainsString('Subject <safe>', (string) $loaded->getActiveSheet()->getCell('D9')->getValue());
        self::assertStringContainsString('subject area without being truncated', (string) $loaded->getActiveSheet()->getCell('D10')->getValue());
        self::assertSame('Smith <Test> & Co.', $loaded->getActiveSheet()->getCell('F19')->getValue());
        self::assertSame('GRAND TOTAL SALARY', $loaded->getActiveSheet()->getCell('G20')->getValue());
        self::assertSame('TOTAL ATM SALARY', $loaded->getActiveSheet()->getCell('G21')->getValue());
        self::assertSame('#,##0.00', $loaded->getActiveSheet()->getStyle('I19')->getNumberFormat()->getFormatCode());
        self::assertSame('#,##0.00', $loaded->getActiveSheet()->getStyle('I20')->getNumberFormat()->getFormatCode());
        self::assertSame('#,##0.00', $loaded->getActiveSheet()->getStyle('I21')->getNumberFormat()->getFormatCode());
        $allowedFixedCells = ['E2', 'E3', 'E4', 'D7', 'D9', 'D10', 'D12', 'D14'];
        foreach (range(2, 16) as $row) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
                $cell = $loaded->getActiveSheet()->getCell($column . $row);
                if ($cell->getValue() !== null && $cell->getValue() !== '') {
                    self::assertContains($column . $row, $allowedFixedCells);
                }
            }
        }
        foreach (range(0, $zip->numFiles - 1) as $index) {
            $name = $zip->getNameIndex($index);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $dom = new \DOMDocument(); self::assertTrue(@$dom->loadXML($zip->getFromIndex($index)), $name . ' is invalid XML');
            }
        }
        $zip->close(); @unlink($file);
    }

    public function test_department_rows_and_signature_blocks_follow_template_geometry(): void
    {
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => [
                'company_name' => 'Company', 'show_logo' => false,
                'prepared_by_label' => 'Prepared by:', 'prepared_by_name' => 'Prepared Name', 'prepared_by_position' => 'Prepared Position',
                'reviewed_by_label' => 'Reviewed by:', 'reviewed_by_name' => 'Reviewed Name', 'reviewed_by_position' => 'Reviewed Position',
                'approved_by_label' => 'Approved by:', 'approved_by_name' => 'Approved Name', 'approved_by_position' => 'Approved Position',
            ],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM',
            'rows' => [
                ['employee_no' => '1', 'employee_name' => 'One', 'department' => 'A', 'position' => 'P1', 'account_no' => '1', 'amount' => 1],
                ['employee_no' => '2', 'employee_name' => 'Two', 'department' => 'B', 'position' => 'P2', 'account_no' => '2', 'amount' => 2],
                ['employee_no' => '3', 'employee_name' => 'Three', 'department' => 'C', 'position' => 'P3', 'account_no' => '3', 'amount' => 3],
            ],
            'total' => 6,
        ]);
        $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
        $sheet = $this->letterWorksheetXml($zip);
        $loaded = IOFactory::load($file);
        self::assertSame(3, count(array_filter($loaded->getActiveSheet()->toArray(), static fn (array $row): bool => str_starts_with((string) ($row[3] ?? ''), 'DEPARTMENT:'))));
        self::assertStringContainsString('r="D18"', $sheet);
        self::assertStringContainsString('r="D19"', $sheet);
        self::assertStringContainsString('r="F19"', $sheet);
        self::assertStringContainsString('r="G19"', $sheet);
        self::assertSame('Prepared Name', $loaded->getActiveSheet()->getCell('D50')->getValue());
        self::assertSame('Prepared Position', $loaded->getActiveSheet()->getCell('D51')->getValue());
        self::assertSame('Reviewed Name', $loaded->getActiveSheet()->getCell('D56')->getValue());
        self::assertSame('Approved Name', $loaded->getActiveSheet()->getCell('G56')->getValue());
        self::assertStringContainsString('<mergeCell ref="G24:H24"/>', $sheet);
        self::assertStringContainsString('<mergeCell ref="G25:H25"/>', $sheet);
        $zip->close(); @unlink($file);
    }

    public function test_total_amount_region_preserves_large_numeric_values(): void
    {
        foreach ([1000.00, 21352.20, 999999.99, 1000000.00, 100000000.00, 999999999.99] as $amount) {
            $file = (new PayrollLetterTemplateWorkbookService())->create([
                'settings' => ['company_name' => 'Company', 'show_logo' => false],
                'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM',
                'rows' => [['employee_no' => '1', 'employee_name' => 'One', 'department' => 'A', 'position' => 'P1', 'account_no' => '1', 'amount' => $amount]],
                'total' => $amount,
            ]);
            $sheet = IOFactory::load($file)->getActiveSheet();
            self::assertIsNumeric($sheet->getCell('I20')->getValue());
            self::assertSame($amount, (float) $sheet->getCell('I20')->getValue());
            self::assertSame('#,##0.00', $sheet->getStyle('I20')->getNumberFormat()->getFormatCode());
            self::assertContains('G20:H20', $sheet->getMergeCells());
            self::assertNotContains('I20:J20', $sheet->getMergeCells());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J20')->getBorders()->getRight()->getBorderStyle());
            @unlink($file);
        }
    }

    public function test_overflow_moves_reference_sections_and_print_area_downward(): void
    {
        $rows = [];
        for ($i = 1; $i <= 22; $i++) {
            $rows[] = ['employee_no' => (string) $i, 'employee_name' => 'Employee ' . $i, 'department' => 'Finance', 'position' => 'Staff', 'account_no' => (string) $i, 'amount' => 100];
        }
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => ['company_name' => 'Company', 'show_logo' => false],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM', 'rows' => $rows, 'total' => 2200,
        ]);
        $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $sheet = $this->letterWorksheetXml($zip);
        self::assertStringContainsString("'LETTER'!\$D\$2:\$J\$59", $workbook);
        self::assertStringContainsString('<mergeCell ref="G41:H41"/>', $sheet);
        self::assertStringContainsString('<mergeCell ref="G42:H42"/>', $sheet);
        $loaded = IOFactory::load($file);
        self::assertSame('Thank you.', $loaded->getActiveSheet()->getCell('D47')->getValue());
        self::assertSame('GRAND TOTAL SALARY', $loaded->getActiveSheet()->getCell('G41')->getValue());
        $this->assertEmployeeRowsComplete($loaded->getActiveSheet(), range(19, 40));
        $zip->close(); @unlink($file);
    }

    public function test_large_letter_fits_one_page_wide_without_forcing_one_page_tall(): void
    {
        $rows = [];
        for ($index = 1; $index <= 63; $index++) {
            $rows[] = [
                'employee_no' => (string) $index,
                'employee_name' => 'Employee ' . $index,
                'department' => 'Department A',
                'position' => 'Staff',
                'account_no' => (string) $index,
                'amount' => 100,
            ];
        }
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => ['company_name' => 'Company', 'show_logo' => false],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM',
            'rows' => $rows, 'total' => 6300,
        ]);
        $sheet = IOFactory::load($file)->getActiveSheet();

        self::assertSame('D2:J100', $sheet->getPageSetup()->getPrintArea());
        self::assertTrue($sheet->getPageSetup()->getFitToPage());
        self::assertSame(1, $sheet->getPageSetup()->getFitToWidth());
        self::assertSame(0, $sheet->getPageSetup()->getFitToHeight());
        self::assertSame(100, $sheet->getPageSetup()->getScale());
        self::assertSame([17, 17], $sheet->getPageSetup()->getRowsToRepeatAtTop());
        self::assertSame(['A49' => \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::BREAK_ROW], $sheet->getBreaks());
        self::assertSame('GRAND TOTAL SALARY', $sheet->getCell('G82')->getValue());
        self::assertSame('TOTAL ATM SALARY', $sheet->getCell('G83')->getValue());
        self::assertSame('Thank you.', $sheet->getCell('D88')->getValue());
        self::assertSame('Prepared by:', $sheet->getCell('D90')->getValue());
        self::assertSame('Reviewed by:', $sheet->getCell('D96')->getValue());
        self::assertSame('Approved by:', $sheet->getCell('G96')->getValue());
        foreach (range(79, 81) as $row) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    self::assertSame(Border::BORDER_THIN, $sheet->getStyle($column . $row)->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle());
                }
            }
        }
        $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
        self::assertStringNotContainsString('scale=', $this->letterWorksheetXml($zip));
        $zip->close();
        @unlink($file);
    }

    public function test_reference_capacity_keeps_original_print_area(): void
    {
        $rows = [];
        foreach (['A', 'B', 'C', 'D'] as $groupIndex => $department) {
            for ($i = 0; $i < ($groupIndex === 3 ? 2 : 5); $i++) {
                $rows[] = ['employee_no' => (string) count($rows), 'employee_name' => 'Employee ' . count($rows), 'department' => $department, 'position' => 'Staff', 'account_no' => (string) count($rows), 'amount' => 100];
            }
        }
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => ['company_name' => 'Company', 'show_logo' => false],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM', 'rows' => $rows, 'total' => 1700,
        ]);
        $zip = new ZipArchive(); self::assertSame(true, $zip->open($file));
        self::assertStringContainsString("'LETTER'!\$D\$2:\$J\$58", (string) $zip->getFromName('xl/workbook.xml'));
        $loaded = IOFactory::load($file);
        self::assertSame('Thank you.', $loaded->getActiveSheet()->getCell('D45')->getValue());
        self::assertSame('Prepared by:', $loaded->getActiveSheet()->getCell('D47')->getValue());
        self::assertSame('Reviewed by:', $loaded->getActiveSheet()->getCell('D53')->getValue());
        self::assertSame('Approved by:', $loaded->getActiveSheet()->getCell('G53')->getValue());
        self::assertSame('GRAND TOTAL SALARY', $loaded->getActiveSheet()->getCell('G39')->getValue());
        self::assertSame('TOTAL ATM SALARY', $loaded->getActiveSheet()->getCell('G40')->getValue());
        $zip->close(); @unlink($file);
    }

    public function test_unused_reserved_rows_are_blank_and_borderless_without_moving_footer(): void
    {
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => ['company_name' => 'Company', 'show_logo' => false],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM',
            'rows' => [['employee_no' => '1', 'employee_name' => 'One', 'department' => 'A', 'position' => 'P1', 'account_no' => '1', 'amount' => 1]],
            'total' => 1,
        ]);
        $workbook = IOFactory::load($file);
        $sheet = $workbook->getActiveSheet();
        self::assertSame('D2:J58', $sheet->getPageSetup()->getPrintArea());
        self::assertSame(100, $sheet->getPageSetup()->getScale());
        self::assertTrue($sheet->getPageSetup()->getFitToPage());
        self::assertSame(1, $sheet->getPageSetup()->getFitToWidth());
        self::assertSame(0, $sheet->getPageSetup()->getFitToHeight());
        self::assertSame([17, 17], $sheet->getPageSetup()->getRowsToRepeatAtTop());
        self::assertTrue($sheet->getPageSetup()->getHorizontalCentered());
        self::assertFalse($sheet->getPageSetup()->getVerticalCentered());
        self::assertSame(0.25, $sheet->getPageMargins()->getLeft());
        self::assertSame(0.25, $sheet->getPageMargins()->getRight());
        self::assertSame(0.75, $sheet->getPageMargins()->getTop());
        self::assertSame(0.75, $sheet->getPageMargins()->getBottom());
        self::assertSame('GRAND TOTAL SALARY', $sheet->getCell('G20')->getValue());
        self::assertSame('Thank you.', $sheet->getCell('D45')->getValue());
        self::assertSame('Prepared by:', $sheet->getCell('D47')->getValue());
        self::assertSame(16.8, $sheet->getRowDimension(20)->getRowHeight());

        foreach (range(22, 38) as $row) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
                $cell = $sheet->getCell($column . $row);
                self::assertTrue($cell->getValue() === null || $cell->getValue() === '');
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    self::assertSame(Border::BORDER_NONE, $cell->getStyle()->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle(), $column . $row . ' has a visible ' . $side . ' border');
                }
            }
        }

        foreach ([17, 19] as $row) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    $expected = Border::BORDER_THIN;
                    self::assertSame($expected, $sheet->getStyle($column . $row)->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle(), $column . $row . ' is missing its ' . $side . ' border');
                }
            }
        }
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('D18')->getBorders()->getLeft()->getBorderStyle());
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J18')->getBorders()->getRight()->getBorderStyle());
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('E17')->getBorders()->getRight()->getBorderStyle());
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('F17')->getBorders()->getLeft()->getBorderStyle());
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('E19')->getBorders()->getRight()->getBorderStyle());
        self::assertSame(Border::BORDER_THIN, $sheet->getStyle('F19')->getBorders()->getLeft()->getBorderStyle());
        self::assertSame('FF000000', $sheet->getStyle('E19')->getBorders()->getRight()->getColor()->getARGB());
        @unlink($file);
    }

    public function test_two_department_rows_leave_remaining_capacity_borderless(): void
    {
        $file = (new PayrollLetterTemplateWorkbookService())->create([
            'settings' => ['company_name' => 'Company', 'show_logo' => false],
            'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM',
            'rows' => [
                ['employee_no' => '1', 'employee_name' => 'One', 'department' => 'A', 'position' => 'P1', 'account_no' => '1', 'amount' => 1],
                ['employee_no' => '2', 'employee_name' => 'Two', 'department' => 'B', 'position' => 'P2', 'account_no' => '2', 'amount' => 2],
            ],
            'total' => 3,
        ]);
        $sheet = IOFactory::load($file)->getActiveSheet();
        self::assertSame('DEPARTMENT: A', $sheet->getCell('D18')->getValue());
        self::assertSame('DEPARTMENT: B', $sheet->getCell('D20')->getValue());
        self::assertSame('GRAND TOTAL SALARY', $sheet->getCell('G22')->getValue());
        $this->assertIsolatedTotals($sheet, 22, 23);
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                $expected = Border::BORDER_THIN;
                self::assertSame($expected, $sheet->getStyle($column . '21')->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle(), $column . '21 is missing its ' . $side . ' border');
            }
        }
        foreach (['E', 'F', 'G', 'H', 'I'] as $column) {
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle($column . '21')->getBorders()->getLeft()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle($column . '21')->getBorders()->getRight()->getBorderStyle());
        }
        self::assertSame('#,##0.00', $sheet->getStyle('I22')->getNumberFormat()->getFormatCode());
        self::assertSame('#,##0.00', $sheet->getStyle('I23')->getNumberFormat()->getFormatCode());
        foreach ([22, 23] as $row) {
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('G' . $row)->getBorders()->getLeft()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('H' . $row)->getBorders()->getRight()->getBorderStyle());
            self::assertSame(Border::BORDER_NONE, $sheet->getStyle('I' . $row)->getBorders()->getRight()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J' . $row)->getBorders()->getRight()->getBorderStyle());
        }
        foreach (range(24, 38) as $row) {
            self::assertSame(Border::BORDER_NONE, $sheet->getStyle('D' . $row)->getBorders()->getBottom()->getBorderStyle());
            self::assertSame(Border::BORDER_NONE, $sheet->getStyle('J' . $row)->getBorders()->getRight()->getBorderStyle());
        }
        @unlink($file);
    }

    public function test_same_department_and_five_employee_plans_style_every_employee_row(): void
    {
        $cases = [
            [
                ['A', 2],
                [19, 20],
            ],
            [
                ['A', 2, 'B', 3],
                [19, 20, 22, 23, 24],
            ],
            [
                ['A', 20],
                range(19, 38),
            ],
        ];

        foreach ($cases as [$definition, $employeeRows]) {
            $rows = [];
            for ($index = 0; $index < count($definition); $index += 2) {
                $department = $definition[$index];
                $count = $definition[$index + 1];
                for ($employee = 1; $employee <= $count; $employee++) {
                    $rows[] = ['employee_no' => (string) count($rows), 'employee_name' => 'Employee ' . count($rows), 'department' => $department, 'position' => 'Staff', 'account_no' => (string) count($rows), 'amount' => 100];
                }
            }
            $file = (new PayrollLetterTemplateWorkbookService())->create([
                'settings' => ['company_name' => 'Company', 'show_logo' => false],
                'letter_date' => 'August 10, 2026', 'subject' => 'Approval', 'body' => 'Body', 'thru' => 'ATM', 'rows' => $rows, 'total' => count($rows) * 100,
            ]);
            $sheet = IOFactory::load($file)->getActiveSheet();
            $this->assertEmployeeRowsComplete($sheet, $employeeRows);
            self::assertSame('GRAND TOTAL SALARY', $sheet->getCell('G' . (max($employeeRows) + 1))->getValue());
            @unlink($file);
        }
    }

    private function assertEmployeeRowsComplete(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $row) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    $expected = Border::BORDER_THIN;
                    self::assertSame($expected, $sheet->getStyle($column . $row)->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle(), $column . $row . ' missing ' . $side);
                }
            }
        }
    }

    private function assertIsolatedTotals(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $grandRow, int $atmRow): void
    {
        foreach ([$grandRow, $atmRow] as $row) {
            self::assertSame(["G{$row}:H{$row}"], array_values(array_filter($sheet->getMergeCells(), static fn (string $range): bool => preg_match('/^[D-J]'. $row . ':/', $range) === 1)));
            foreach (['D', 'E', 'F'] as $column) {
                self::assertNull($sheet->getCell($column . $row)->getValue());
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    self::assertSame(Border::BORDER_NONE, $sheet->getStyle($column . $row)->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle());
                }
            }
            self::assertNull($sheet->getCell('J' . $row)->getValue());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('I' . $row)->getBorders()->getTop()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('I' . $row)->getBorders()->getBottom()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('I' . $row)->getBorders()->getLeft()->getBorderStyle());
            self::assertSame(Border::BORDER_NONE, $sheet->getStyle('I' . $row)->getBorders()->getRight()->getBorderStyle());
            self::assertSame(Border::BORDER_NONE, $sheet->getStyle('J' . $row)->getBorders()->getLeft()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J' . $row)->getBorders()->getTop()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J' . $row)->getBorders()->getBottom()->getBorderStyle());
            self::assertSame(Border::BORDER_THIN, $sheet->getStyle('J' . $row)->getBorders()->getRight()->getBorderStyle());
            self::assertSame(Alignment::HORIZONTAL_RIGHT, $sheet->getStyle('I' . $row)->getAlignment()->getHorizontal());
            self::assertSame(0, $sheet->getStyle('I' . $row)->getAlignment()->getIndent());
            self::assertTrue($sheet->getStyle('I' . $row)->getAlignment()->getShrinkToFit());
        }
    }

    private function letterWorksheetXml(ZipArchive $zip): string
    {
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                return (string) $zip->getFromIndex($index);
            }
        }

        self::fail('Generated workbook does not contain a worksheet XML part.');
    }

    private function assertWorksheetSemantics(string $sheet): void
    {
        $xml = new \DOMDocument(); self::assertTrue($xml->loadXML($sheet));
        $xpath = new \DOMXPath($xml); $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $previousRow = 0; $ranges = [];
        foreach ($xpath->query('//m:sheetData/m:row') as $row) {
            $rowNumber = (int) $row->getAttribute('r'); self::assertGreaterThan($previousRow, $rowNumber); $previousRow = $rowNumber;
            $previousColumn = 0; $references = [];
            foreach ($xpath->query('./m:c', $row) as $cell) {
                $reference = $cell->getAttribute('r'); self::assertArrayNotHasKey($reference, $references); $references[$reference] = true;
                preg_match('/^([A-Z]+)/', $reference, $match); $column = 0; foreach (str_split($match[1]) as $letter) $column = ($column * 26) + ord($letter) - 64;
                self::assertGreaterThan($previousColumn, $column); $previousColumn = $column;
                if ($cell->hasAttribute('s')) self::assertLessThan(514, (int) $cell->getAttribute('s'));
                if ($cell->getAttribute('t') === 's') self::assertGreaterThanOrEqual(0, (int) $xpath->query('./m:v', $cell)->item(0)->textContent);
                if ($cell->getAttribute('t') === 'inlineStr') self::assertGreaterThanOrEqual(1, $xpath->query('./m:is//m:t', $cell)->length);
                if ($cell->getAttribute('t') === 'n') self::assertMatchesRegularExpression('/^-?\d+(\.\d+)?$/', trim($xpath->query('./m:v', $cell)->item(0)->textContent));
            }
        }
        foreach ($xpath->query('//m:mergeCells/m:mergeCell') as $merge) {
            preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $merge->getAttribute('ref'), $match);
            $ranges[] = [(int) $match[2], (int) $match[4], $this->columnNumber($match[1]), $this->columnNumber($match[3])];
            $anchor = $match[1] . $match[2];
            foreach ($xpath->query('//m:c', $xml) as $cell) if ($cell->getAttribute('r') !== $anchor && $this->inRange($cell->getAttribute('r'), $ranges[array_key_last($ranges)])) self::assertSame('', trim($cell->textContent));
        }
        for ($i = 0; $i < count($ranges); $i++) for ($j = $i + 1; $j < count($ranges); $j++) self::assertFalse($this->rangesOverlap($ranges[$i], $ranges[$j]));
    }

    private function columnNumber(string $column): int { $number = 0; foreach (str_split($column) as $letter) $number = ($number * 26) + ord($letter) - 64; return $number; }
    private function inRange(string $reference, array $range): bool { preg_match('/^([A-Z]+)(\d+)$/', $reference, $match); $column = $this->columnNumber($match[1]); $row = (int) $match[2]; return $row >= $range[0] && $row <= $range[1] && $column >= $range[2] && $column <= $range[3]; }
    private function rangesOverlap(array $a, array $b): bool { return $a[0] <= $b[1] && $b[0] <= $a[1] && $a[2] <= $b[3] && $b[2] <= $a[3]; }
}
