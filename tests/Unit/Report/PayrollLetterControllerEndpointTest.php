<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Http\Controllers\Pages\Report\PayrollController;
use App\Services\Report\PayrollLetterReportDataService;
use App\Services\Report\ReportExportSettingsService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Tests\TestCase;

class PayrollLetterControllerEndpointTest extends TestCase
{
    public function test_controller_path_generates_a_two_department_workbook_with_dynamic_borders(): void
    {
        $this->mock(PayrollLetterReportDataService::class, function ($mock): void {
            $mock->shouldReceive('build')->once()->andReturn([
                'rows' => [
                    ['employee_no' => 'A-1', 'employee_name' => 'Employee A', 'department' => 'Accounting Center', 'position' => 'Staff', 'account_no' => '4444 5555 6666 7777', 'amount' => 1000.25],
                    ['employee_no' => 'B-1', 'employee_name' => 'Employee B', 'department' => 'Cabatuan', 'position' => 'Staff', 'account_no' => '8888 9999 0000 1111', 'amount' => 2000.50],
                ],
                'employee_count' => 2,
                'department_count' => 2,
                'total' => 3000.75,
            ]);
        });
        $this->mock(ReportExportSettingsService::class, function ($mock): void {
            $mock->shouldReceive('resolve')->once()->andReturn([
                'company_name' => 'Company', 'show_logo' => false, 'subject' => 'Approval {period}',
                'body' => 'Please approve.', 'bank_payment_label' => 'ATM', 'recipient' => 'Treasury',
            ]);
            $mock->shouldReceive('interpolate')->twice()->andReturnUsing(static fn (string $value): string => $value);
        });

        $request = Request::create('/report/Payroll/download-payroll-letter', 'GET', [
            'branch_id' => '', 'department_id' => '', 'month' => 8, 'year' => 2026, 'period_id' => 1,
            'payroll_coverage_type' => 'cutoff', 'base_date_from' => '2026-08-01', 'base_date_to' => '2026-08-15', 'on_hold' => 0,
        ]);
        $response = app(PayrollController::class)->downloadPayrollLetter($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $workbook = IOFactory::load($response->getFile()->getPathname());
        $sheet = $workbook->getActiveSheet();
        self::assertSame(1, $workbook->getSheetCount());
        self::assertSame('DEPARTMENT: Accounting Center', (string) $sheet->getCell('D18')->getValue());
        self::assertSame('DEPARTMENT: Cabatuan', (string) $sheet->getCell('D20')->getValue());
        foreach (['D' => 4.75, 'E' => 20.0, 'F' => 32.5, 'G' => 24.0, 'H' => 26.0, 'I' => 16.0, 'J' => 7.5] as $column => $width) {
            self::assertEqualsWithDelta($width, $sheet->getColumnDimension($column)->getWidth(), 0.001);
        }
        self::assertSame(32.0, $sheet->getRowDimension(17)->getRowHeight());
        self::assertSame('Tahoma', $sheet->getStyle('D17')->getFont()->getName());
        self::assertSame(12.0, $sheet->getStyle('D17')->getFont()->getSize());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, $sheet->getStyle('D17')->getAlignment()->getHorizontal());
        self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, $sheet->getStyle('D17')->getAlignment()->getVertical());
        self::assertFalse($sheet->getStyle('D17')->getAlignment()->getWrapText());
        self::assertFalse($sheet->getStyle('D17')->getAlignment()->getShrinkToFit());
        self::assertSame(0, $sheet->getStyle('D17')->getAlignment()->getIndent());
        self::assertSame(18.0, $sheet->getRowDimension(21)->getRowHeight());

        foreach ([19, 21] as $row) {
            foreach (range(4, 10) as $columnNumber) {
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($columnNumber) . $row);
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    $expected = (($columnNumber === 9 && $side === 'right') || ($columnNumber === 10 && $side === 'left')) ? Border::BORDER_MEDIUM : Border::BORDER_THIN;
                    self::assertSame($expected, $cell->getStyle()->getBorders()->{'get' . ucfirst($side)}()->getBorderStyle());
                }
            }
        }
        self::assertSame('GRAND TOTAL SALARY', (string) $sheet->getCell('G22')->getValue());
        self::assertSame('TOTAL ATM SALARY', (string) $sheet->getCell('G23')->getValue());
        $this->assertIsolatedTotals($sheet, 22, 23);
    }

    private function assertIsolatedTotals(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $grandRow, int $atmRow): void
    {
        foreach ([$grandRow, $atmRow] as $row) {
            self::assertContains("G{$row}:H{$row}", $sheet->getMergeCells());
            self::assertNotContains("I{$row}:J{$row}", $sheet->getMergeCells());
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
            self::assertSame(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT, $sheet->getStyle('I' . $row)->getAlignment()->getHorizontal());
            self::assertSame(0, $sheet->getStyle('I' . $row)->getAlignment()->getIndent());
            self::assertTrue($sheet->getStyle('I' . $row)->getAlignment()->getShrinkToFit());
        }
    }
}
