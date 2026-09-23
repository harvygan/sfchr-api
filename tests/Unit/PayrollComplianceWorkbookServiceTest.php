<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Report\PayrollComplianceWorkbookService;
use DOMDocument;
use Tests\TestCase;
use ZipArchive;

class PayrollComplianceWorkbookServiceTest extends TestCase
{
    public function test_it_builds_a_single_sheet_detailed_payroll_register(): void
    {
        $service = new PayrollComplianceWorkbookService();
        $file = $service->create([
            'company_name' => 'A&D GROUP INCORPORATED',
            'register_title' => 'Official Detailed Payroll Register',
            'report_year' => 2027,
            'register_period_label' => 'February 1-15, 2026',
            'coverage_end' => '2026-02-15',
            'pay_out_period' => 'February 17, 2026',
            'show_account_number' => true,
            'show_tagging' => false,
            'show_logo' => true,
            'logo_path' => 'images/company-logo/dgi logo.png',
            'rows' => [[
                'employee_id' => 'AGI-01-004',
                'full_name' => 'DOE, JANE A.',
                'account_no' => '123456',
                'department' => 'Accounting',
                'position' => 'Payroll Officer',
                'tagging' => 'D',
                'monthly_salary' => 22000,
                'semi_monthly_salary' => 11000,
                'daily_rate' => 1000,
                'expected_days' => 11,
                'days_present' => 10,
                'late_minutes' => 5,
                'late_deduction' => 10.42,
                'regular_overtime' => 1250,
                'service_charge' => 500,
                'sss' => 900,
                'philhealth' => 450,
                'pagibig' => 200,
                'vale' => 1000,
                'retention' => 250,
                'allowances' => 300,
            ]],
        ]);

        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($file) === true);

            $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
            $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');

            $this->assertStringContainsString('name="Detailed"', $workbookXml);
            $this->assertSame(1, substr_count($workbookXml, '<sheet '));
            $this->assertStringContainsString('Official Detailed Payroll Register', $sheetXml);
            $this->assertStringContainsString('Earned Leave Credits 2027', $sheetXml);
            $this->assertStringContainsString('view="pageBreakPreview"', $sheetXml);
            $this->assertStringContainsString('xSplit="11"', $sheetXml);
            $this->assertStringContainsString('scale="18"', $sheetXml);
            $this->assertStringContainsString('<col min="4" max="4" width="14.21875" customWidth="1"/>', $sheetXml);
            $this->assertStringContainsString('<col min="7" max="7" width="12.5546875" hidden="1" customWidth="1"/>', $sheetXml);
            $this->assertStringContainsString('<drawing r:id="rId1"/>', $sheetXml);
            $this->assertNotFalse($zip->getFromName('xl/drawings/drawing1.xml'));
            $this->assertNotFalse($zip->getFromName('xl/media/logo.png'));
            $this->assertStringContainsString('<c r="C4"', $sheetXml);
            $this->assertStringContainsString('<c r="D4"', $sheetXml);
            $this->assertStringContainsString('February 1-15, 2026', $sheetXml);
            $this->assertStringContainsString('AGI-01-004', $sheetXml);
            $this->assertStringContainsString('123456', $sheetXml);
            $this->assertStringContainsString('SUM(AU10:BG10)', $sheetXml);
            $this->assertStringContainsString('SUBTOTAL(9,BH10:BH10)', $sheetXml);
            $this->assertStringNotContainsString('Rochelle', $sheetXml);

            $document = new DOMDocument();
            $this->assertTrue($document->loadXML($sheetXml));

            $zip->close();
        } finally {
            @unlink($file);
        }
    }
}
