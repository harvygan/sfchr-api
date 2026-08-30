<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

use InvalidArgumentException;

final readonly class PayrollDeductionArrearRequest
{
    public function __construct(
        public int $employeeId,
        public PayrollDeductionArrearSource $source,
        public int $originalYear,
        public int $originalMonth,
        public int $originalCutoff,
        public int $amountDeferredCents,
        public string $reasonCode,
        public string $payrollRunKey,
    ) {
        if ($employeeId <= 0 || $originalYear <= 0 || ! in_array($originalMonth, range(1, 12), true)
            || ! in_array($originalCutoff, [1, 2], true) || $amountDeferredCents <= 0
            || $reasonCode === '' || $payrollRunKey === '') {
            throw new InvalidArgumentException('A complete positive payroll deduction arrears request is required.');
        }
    }

    public function idempotencyKey(): string
    {
        return hash('sha256', implode('|', [
            $this->source->sourceType,
            $this->source->retentionScheduleId ?? 0,
            $this->source->accountChargeId ?? 0,
            $this->source->accountChargeScheduleId ?? 0,
            $this->source->governmentLoanId ?? 0,
            $this->source->governmentLoanScheduleId ?? 0,
            $this->originalYear,
            $this->originalMonth,
            $this->originalCutoff,
            $this->payrollRunKey,
            $this->reasonCode,
        ]));
    }
}
