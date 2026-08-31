<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

use InvalidArgumentException;

final readonly class PayrollDeductionCapacityInput
{
    /** @param list<ProtectedDeductionCandidate> $candidates */
    public function __construct(
        public int $netBeforeProtectedCents,
        public int $minimumTakeHomeCents,
        public array $candidates,
        public array $context = [],
    ) {
        if ($netBeforeProtectedCents < 0 || $minimumTakeHomeCents < 0) {
            throw new InvalidArgumentException('Net before protected deductions and the minimum take-home must be non-negative.');
        }

        foreach ($candidates as $candidate) {
            if (! $candidate instanceof ProtectedDeductionCandidate) {
                throw new InvalidArgumentException('Capacity candidates must be ProtectedDeductionCandidate instances.');
            }
        }
    }
}
