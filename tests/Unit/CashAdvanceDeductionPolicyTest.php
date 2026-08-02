<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\CashAdvanceDeductionPolicy;
use Tests\TestCase;

class CashAdvanceDeductionPolicyTest extends TestCase
{
    public function test_exactly_five_hundred_is_skipped(): void
    {
        $this->assertSame('minimum_take_home', (new CashAdvanceDeductionPolicy())->skipReason(1000, 1000, 500));
    }

    public function test_more_than_five_hundred_is_applied(): void
    {
        $this->assertNull((new CashAdvanceDeductionPolicy())->skipReason(1000.01, 1000.01, 500));
    }

    public function test_no_earnings_is_skipped(): void
    {
        $this->assertSame('no_salary', (new CashAdvanceDeductionPolicy())->skipReason(0, 0, 100));
    }
}
