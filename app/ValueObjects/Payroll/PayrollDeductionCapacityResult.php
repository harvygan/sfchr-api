<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

final readonly class PayrollDeductionCapacityResult
{
    /** @param list<ProtectedDeductionDecision> $decisions */
    public function __construct(
        public int $netBeforeProtectedCents,
        public int $minimumTakeHomeCents,
        public int $initialProtectedCapacityCents,
        public int $remainingProtectedCapacityCents,
        public array $decisions,
    ) {
    }

    public function finalTakeHomeCents(): int
    {
        return $this->netBeforeProtectedCents - array_sum(array_map(
            static fn (ProtectedDeductionDecision $decision): int => $decision->approvedCents,
            $this->decisions,
        ));
    }

    public function decisionFor(string $candidateKey): ?ProtectedDeductionDecision
    {
        foreach ($this->decisions as $decision) {
            if ($decision->candidateKey === $candidateKey) {
                return $decision;
            }
        }

        return null;
    }
}
