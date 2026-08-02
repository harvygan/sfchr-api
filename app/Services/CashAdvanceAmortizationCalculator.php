<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class CashAdvanceAmortizationCalculator
{
    public function calculate(float $approvedAmount, string $basis, ?float $deductionPerPayroll, ?int $numberOfPayments): array
    {
        $approvedAmount = round($approvedAmount, 2);
        if ($approvedAmount <= 0) throw ValidationException::withMessages(['approved_amount' => 'Approved amount must be greater than zero.']);
        if ($basis === 'number_of_payments') {
            $numberOfPayments = (int) $numberOfPayments;
            if ($numberOfPayments <= 0) throw ValidationException::withMessages(['number_of_payments' => 'Planned number of payments must be positive.']);
            $deductionPerPayroll = round($approvedAmount / $numberOfPayments, 2);
        } else {
            $deductionPerPayroll = round((float) $deductionPerPayroll, 2);
            if ($deductionPerPayroll <= 0) throw ValidationException::withMessages(['deduction_per_payroll' => 'Base deduction per payroll must be greater than zero.']);
            $numberOfPayments = (int) ceil($approvedAmount / $deductionPerPayroll);
        }
        if ($deductionPerPayroll <= 0 || $numberOfPayments <= 0) throw ValidationException::withMessages(['amortization' => 'Amortization must create at least one payment.']);
        return ['approved_amount' => $approvedAmount, 'deduction_per_payroll' => $deductionPerPayroll, 'number_of_payments' => $numberOfPayments, 'final_payment' => round(max(0, $approvedAmount - ($deductionPerPayroll * max(0, $numberOfPayments - 1))), 2)];
    }
}
