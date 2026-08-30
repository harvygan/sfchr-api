<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\CashAdvanceDeductionPolicy;
use Tests\TestCase;

class CashAdvanceDeductionPolicyTest extends TestCase
{
    public function test_legacy_policy_no_longer_makes_a_minimum_take_home_decision(): void
    {
        $this->assertNull((new CashAdvanceDeductionPolicy())->skipReason(1000, 1000, 500));
    }

    public function test_legacy_policy_does_not_compete_with_shared_engine(): void
    {
        $this->assertNull((new CashAdvanceDeductionPolicy())->skipReason(1000.01, 1000.01, 500));
    }

    public function test_no_earnings_decision_is_owned_by_shared_capacity_engine(): void
    {
        $this->assertNull((new CashAdvanceDeductionPolicy())->skipReason(0, 0, 100));
    }
}
