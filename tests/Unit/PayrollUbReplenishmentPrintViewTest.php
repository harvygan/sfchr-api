<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class PayrollUbReplenishmentPrintViewTest extends TestCase
{
    public function test_print_layout_shows_department_and_grand_totals(): void
    {
        $html = view('pages.report.payroll_ub_replenishment_print', [
            'company_name' => 'A&D GROUP INCORPORATED',
            'period_label' => 'August 1-15, 2026',
            'prepared_by_name' => 'Prepared Person',
            'prepared_by_position' => 'Payroll Lead',
            'released_by_name' => 'Released Person',
            'released_by_position' => 'Treasury Lead',
            'reviewed_by_name' => 'Reviewed Person',
            'reviewed_by_position' => 'Managing Director',
            'approved_by_name' => 'Approved Person',
            'approved_by_position' => 'President',
            'show_hold_salary_row' => false,
            'regular_salary_total' => 18119.95,
            'hold_salary_total' => 0,
            'payroll_total' => 18119.95,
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
            ],
        ])->render();

        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertSame(3, substr_count($html, '18,119.95'));
        $this->assertStringContainsString('Print UB Replenishment', $html);
        $this->assertStringContainsString('window.print()', $html);
        $this->assertStringNotContainsString('ADGI HOLD SALARY', $html);
    }
}
