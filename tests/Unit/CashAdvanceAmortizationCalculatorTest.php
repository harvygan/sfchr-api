<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CashAdvanceAmortizationCalculator;
use Tests\TestCase;

class CashAdvanceAmortizationCalculatorTest extends TestCase
{
    public function test_deduction_basis_calculates_planned_payments_and_final_payment(): void
    {
        $result = (new CashAdvanceAmortizationCalculator())->calculate(1000, 'deduction_amount', 500, null);
        $this->assertSame(2, $result['number_of_payments']);
        $this->assertSame(500.0, $result['final_payment']);
    }

    public function test_payment_basis_calculates_safe_rounded_base_amount(): void
    {
        $result = (new CashAdvanceAmortizationCalculator())->calculate(1000, 'number_of_payments', null, 3);
        $this->assertSame(3, $result['number_of_payments']);
        $this->assertSame(333.33, $result['deduction_per_payroll']);
        $this->assertSame(333.34, $result['final_payment']);
    }
}
