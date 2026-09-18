<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\LeaveReportDataService;
use App\Services\Report\ReportExportSettingsService;
use App\Http\Controllers\Pages\Report\LeaveCredit\LeaveCreditMonitoring;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LeaveMonitoringControllerEndpointTest extends TestCase
{
    public function test_controller_excel_and_pdf_paths_use_the_spacer_free_column_contract(): void
    {
        $this->mock(LeaveReportDataService::class, function ($mock): void {
            $mock->shouldReceive('rows')->twice()->andReturn([
                [
                    'employee_no' => 'A-1',
                    'employee_name' => 'Employee A',
                    'years_of_service' => 5,
                    'paid_leave' => ['2026-08-03', '2026-08-07'],
                    'leave_entitlement' => 5,
                    'leave_with_pay_left' => 2.5,
                ],
            ]);
            $mock->shouldReceive('normalizePaidLeave')->andReturnUsing(
                static fn (mixed $value): array => is_array($value) ? array_values($value) : []
            );
        });
        $this->mock(ReportExportSettingsService::class, function ($mock): void {
            $mock->shouldReceive('resolve')->atLeast()->once()->andReturn([
                'company_name' => 'A&D GROUP INCORPORATED',
                'report_title' => 'Leave Credit Monitoring',
                'subtitle' => 'August 2026',
            ]);
        });

        $requestData = [
            'date_from' => '2026-08-01',
            'date_to' => '2026-08-31',
        ];

        $controller = app(LeaveCreditMonitoring::class);
        $excel = $controller->reportExcel(Request::create('/LeaveCredit/monitoring/report-excel', 'GET', $requestData));

        self::assertSame(200, $excel->getStatusCode());
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $excel->headers->get('Content-Type'));
        $workbook = IOFactory::load($excel->getFile()->getPathname());
        $sheet = $workbook->getActiveSheet();
        self::assertSame(['ID-NO.', 'Name', 'YEARS OF SERVICE', 'PAID LEAVE 1', 'PAID LEAVE 2', 'EARNED LEAVE CREDITS', 'REMAINING LEAVE CREDITS'], array_map(
            static fn (int $column): string => (string) $sheet->getCell(Coordinate::stringFromColumnIndex($column) . '4')->getValue(),
            range(2, 8)
        ));
        self::assertSame('A-1', (string) $sheet->getCell('B5')->getValue());
        self::assertSame('PAID LEAVE 1', (string) $sheet->getCell('E4')->getValue());
        self::assertSame('EARNED LEAVE CREDITS', (string) $sheet->getCell('G4')->getValue());
        self::assertSame('REMAINING LEAVE CREDITS', (string) $sheet->getCell('H4')->getValue());

        $pdf = $controller->reportPdf(Request::create('/LeaveCredit/monitoring/report-pdf', 'GET', $requestData));
        self::assertSame(200, $pdf->getStatusCode());
        self::assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }
}
