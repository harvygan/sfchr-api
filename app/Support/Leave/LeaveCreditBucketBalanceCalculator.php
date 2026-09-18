<?php

declare(strict_types=1);

namespace App\Support\Leave;

/**
 * Pure integer-thousandths arithmetic for canonical leave-credit buckets.
 * This class intentionally has no persistence or application-service concerns.
 */
final class LeaveCreditBucketBalanceCalculator
{
    /**
     * @return array{earned: int, remaining: int, available: int}
     */
    public function calculate(
        int $opening,
        int $accrued,
        int $adjustments,
        int $consumed,
        int $reserved
    ): array {
        $earned = $opening + $accrued + $adjustments;
        $remaining = $earned - $consumed;

        return [
            'earned' => $earned,
            'remaining' => $remaining,
            'available' => $remaining - $reserved,
        ];
    }
}
