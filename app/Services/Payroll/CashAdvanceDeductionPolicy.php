<?php

declare(strict_types=1);

namespace App\Services\Payroll;

final class CashAdvanceDeductionPolicy
{
    /**
     * @deprecated Phase 2 routes protected Cash Advance decisions through
     * PayrollDeductionCapacityService. This compatibility shim deliberately
     * makes no independent floor decision.
     */
    public function skipReason(?float $projectedNetBeforeCashAdvance, ?float $grossEarnings, float $due): ?string
    {
        return null;
    }
}
