<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

final readonly class ProtectedDeductionDecision
{
    public const STATUS_DEDUCTED = 'deducted';
    public const STATUS_DEFERRED_MINIMUM_TAKE_HOME = 'deferred_minimum_take_home';
    public const STATUS_BLOCKED_BY_HIGHER_PRIORITY = 'blocked_by_higher_priority';
    public const STATUS_NOT_DUE = 'not_due';

    public function __construct(
        public string $candidateKey,
        public string $status,
        public int $attemptedCents,
        public int $approvedCents,
        public int $deferredCents,
        public int $remainingCapacityCents,
        public ?string $reasonCode = null,
        public ?string $blockedByCandidateKey = null,
    ) {
    }
}
