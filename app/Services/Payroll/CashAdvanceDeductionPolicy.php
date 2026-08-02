<?php

declare(strict_types=1);

namespace App\Services\Payroll;

final class CashAdvanceDeductionPolicy
{
    public const MINIMUM_PROTECTED_TAKE_HOME = 500.00;

    public function skipReason(?float $projectedNetBeforeCashAdvance, ?float $grossEarnings, float $due): ?string
    {
        if ($grossEarnings !== null && round($grossEarnings, 2) <= 0) return 'no_salary';
        if ($projectedNetBeforeCashAdvance !== null && round($projectedNetBeforeCashAdvance - $due, 2) <= self::MINIMUM_PROTECTED_TAKE_HOME) return 'minimum_take_home';
        return null;
    }
}
