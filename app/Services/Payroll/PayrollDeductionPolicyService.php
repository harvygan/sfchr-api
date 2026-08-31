<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\PayrollDeductionPolicy;
use App\Support\MoneyCents;
use Illuminate\Support\Facades\Schema;

final class PayrollDeductionPolicyService
{
    public const DEFAULT_MINIMUM_TAKE_HOME_CENTS = 50000;

    public function minimumTakeHomeCents(): int
    {
        if (! Schema::hasTable('payroll_deduction_policies')) {
            return self::DEFAULT_MINIMUM_TAKE_HOME_CENTS;
        }

        $policy = PayrollDeductionPolicy::query()
            ->where('policy_key', PayrollDeductionPolicy::KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS)
            ->where('enabled', true)
            ->latest('id')
            ->first();

        if (! $policy) {
            return self::DEFAULT_MINIMUM_TAKE_HOME_CENTS;
        }

        $cents = MoneyCents::fromDecimal((string) $policy->minimum_take_home);

        if ($cents < 0) {
            throw new \LogicException('Configured minimum take-home policy cannot be negative.');
        }

        return $cents;
    }
}
