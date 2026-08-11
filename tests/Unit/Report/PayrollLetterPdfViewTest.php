<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use Tests\TestCase;

class PayrollLetterPdfViewTest extends TestCase
{
    public function test_letter_pdf_view_contains_reference_structure_and_embedded_logo(): void
    {
        $html = view('pages.report.exports.payroll_letter', [
            'settings' => [
                'company_name' => 'Configured Company',
                'logo_data_uri' => 'data:image/png;base64,ZmFrZQ==',
                'show_address' => true,
                'address' => 'Head Office',
                'show_contact_number' => true,
                'contact_number' => '09170000000',
                'show_email' => true,
                'email' => 'hr@example.test',
                'recipient' => 'Treasury & Finance',
                'closing' => 'Thank you.',
                'prepared_by_label' => 'Prepared by:', 'prepared_by_name' => 'A', 'prepared_by_position' => 'HR',
                'reviewed_by_label' => 'Reviewed by:', 'reviewed_by_name' => 'B', 'reviewed_by_position' => 'Manager',
                'approved_by_label' => 'Approved by:', 'approved_by_name' => 'C', 'approved_by_position' => 'Director',
            ],
            'letter_date' => 'August 10, 2026',
            'subject' => 'Approval to credit salary through Union Bank ATM Payroll for the selected employees and the current payroll coverage period without truncation',
            'body' => 'Please approve.',
            'thru' => 'ATM',
            'rows' => [[
                'employee_no' => '001', 'employee_name' => 'Employee', 'department' => 'Finance',
                'position' => 'Accountant', 'account_no' => '000123', 'amount' => 500,
            ], [
                'employee_no' => '002', 'employee_name' => 'Second Employee', 'department' => 'HR',
                'position' => 'Officer', 'account_no' => '000456', 'amount' => 600.5,
            ]],
            'total' => 1100.5,
        ])->render();

        self::assertStringContainsString('data:image/png;base64,ZmFrZQ==', $html);
        self::assertStringContainsString('DEPARTMENT: Finance', $html);
        self::assertStringContainsString('DEPARTMENT: HR', $html);
        self::assertStringContainsString('Second Employee', $html);
        self::assertStringContainsString('GRAND TOTAL SALARY', $html);
        self::assertStringContainsString('TOTAL ATM SALARY', $html);
        self::assertStringContainsString('Approval to credit salary through Union Bank ATM Payroll', $html);
        self::assertStringContainsString('without truncation', $html);
        self::assertStringContainsString('Prepared by:', $html);
        self::assertStringContainsString('Configured Company', $html);
        self::assertStringNotContainsString('template-space', $html);
        self::assertStringContainsString('border-collapse: collapse', $html);
        self::assertStringContainsString('.letter-table th, .letter-table td { border: 1px solid #000;', $html);
        self::assertStringContainsString('.meta td { padding: 1px 0;', $html);
        self::assertSame(7, substr_count($html, '<th>'));
        foreach (['No.', 'Employee ID.', 'Employee Name', 'Position', 'Account Number', 'Amount', 'Thru'] as $header) self::assertSame(1, substr_count($html, '>' . $header . '<'));
    }
}
