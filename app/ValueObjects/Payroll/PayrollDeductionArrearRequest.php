<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

use InvalidArgumentException;

final readonly class PayrollDeductionArrearRequest
{
    /** @var list<int> Canonical Retention/protected payroll periods. */
    public const ALLOWED_PAYROLL_PERIODS = [1, 2, 4, 5, 6, 7, 8];

    public function __construct(
        public int $employeeId,
        public PayrollDeductionArrearSource $source,
        public int $originalYear,
        public int $originalMonth,
        public int $originalCutoff,
        public int $amountDeferredCents,
        public string $reasonCode,
        public string $payrollRunKey,
        public bool $allowWholeMonthPeriod3 = false,
    ) {
        if ($employeeId <= 0 || $originalYear <= 0 || ! in_array($originalMonth, range(1, 12), true)
            || (! in_array($originalCutoff, self::ALLOWED_PAYROLL_PERIODS, true)
                && ! ($originalCutoff === 3 && $allowWholeMonthPeriod3)) || $amountDeferredCents <= 0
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
