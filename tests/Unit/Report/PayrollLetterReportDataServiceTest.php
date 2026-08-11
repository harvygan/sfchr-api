<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\PayrollLetterReportDataService;
use Tests\TestCase;

class PayrollLetterReportDataServiceTest extends TestCase
{
    public function test_letter_rows_use_a_stable_bank_credit_contract(): void
    {
        $rows = [(new PayrollLetterReportDataService())->normalizeRow((object) [
            'employee_id' => 1, 'employee_no' => '00123', 'fname' => 'Juan', 'mname' => 'D', 'lname' => 'Cruz',
            'department' => null, 'position' => null, 'account_no' => '000123', 'salary' => 1000, 'benefits' => 200, 'deductions' => 100,
        ])];
        foreach ($rows as $row) {
            self::assertArrayHasKey('employee_no', $row);
            self::assertArrayHasKey('employee_name', $row);
            self::assertArrayHasKey('department', $row);
            self::assertArrayHasKey('position', $row);
            self::assertArrayHasKey('account_no', $row);
            self::assertArrayHasKey('amount', $row);
            self::assertIsString($row['account_no']);
            self::assertIsFloat($row['amount']);
            self::assertGreaterThan(0, $row['amount']);
        }
        self::assertSame(1100.0, round(array_sum(array_column($rows, 'amount')), 2));
    }
}
