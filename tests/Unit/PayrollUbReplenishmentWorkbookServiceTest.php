<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Report\PayrollUbReplenishmentWorkbookService;
use DOMDocument;
use Tests\TestCase;
use ZipArchive;

class PayrollUbReplenishmentWorkbookServiceTest extends TestCase
{
    public function test_it_builds_the_ub_replenishment_register_with_department_totals(): void
    {
        $service = new PayrollUbReplenishmentWorkbookService();
        $file = $service->create([
            'company_name' => 'A&D GROUP INCORPORATED',
            'period_label' => 'August 1-15, 2026',
            'on_hold' => 0,
            'rows' => [
                [
                    'employee_code' => 'AGI-01-001',
                    'employee_name' => 'ALPHA, Ana',
                    'department' => 'Accounting',
                    'acct_no' => '1096 0000 0001',
                    'position' => 'Accountant',
                    'total' => 8802.45,
                ],
                [
                    'employee_code' => 'AGI-01-002',
                    'employee_name' => 'BETA, Ben',
                    'department' => 'Accounting',
                    'acct_no' => '1096 0000 0002',
                    'position' => 'Bookkeeper',
                    'total' => 9317.50,
                ],
                [
                    'employee_code' => 'AGI-02-001',
                    'employee_name' => 'GAMMA, Gia',
                    'department' => 'Operations',
                    'acct_no' => '1096 0000 0003',
                    'position' => 'Operator',
                    'total' => 13200.00,
                ],
            ],
        ]);

        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($file) === true);

            $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
            $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');

            $this->assertStringContainsString('name="UB REPLENISHMENT"', $workbookXml);
            $this->assertSame(1, substr_count($workbookXml, '<sheet '));
            $this->assertStringContainsString('A&amp;D GROUP INCORPORATED', $sheetXml);
            $this->assertStringContainsString('August 1-15, 2026', $sheetXml);
            $this->assertStringContainsString('ACCOUNT NUMBER', $sheetXml);
            $this->assertStringContainsString('TOTAL SALARY AMOUNT', $sheetXml);
            $this->assertStringContainsString('1096 0000 0001', $sheetXml);
            $this->assertStringContainsString('<mergeCell ref="H7:H8"/>', $sheetXml);
            $this->assertStringContainsString('<f>SUM(G7:G8)</f>', $sheetXml);
            $this->assertStringContainsString('<f>SUM(G7:G8)</f><v>18119.95</v>', $sheetXml);
            $this->assertStringContainsString('<f>SUM(G9:G9)</f>', $sheetXml);
            $this->assertStringContainsString('<f>SUM(G7:G9)</f><v>31319.95</v>', $sheetXml);
            $this->assertStringNotContainsString('VLOOKUP', $sheetXml);
            $this->assertStringNotContainsString('Detailed!', $sheetXml);

            $document = new DOMDocument();
            $this->assertTrue($document->loadXML($sheetXml));
            $this->assertNotFalse($zip->getFromName('xl/styles.xml'));
            $zip->close();
        } finally {
            @unlink($file);
        }
    }
}
