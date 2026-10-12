<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

use InvalidArgumentException;

final readonly class ProtectedDeductionCandidate
{
    public const TYPE_GOVERNMENT_LOAN = 'government_loan';
    public const TYPE_CASH_ADVANCE = 'cash_advance';
    public const TYPE_COMPANY_LOAN = 'company_loan';
    public const TYPE_GENERAL_CHARGE = 'general_charge';
    public const TYPE_RETENTION = 'retention';

    public function __construct(
        public string $key,
        public string $type,
        public string|int $sourceReference,
        public int $sequence,
        public int $currentDueCents,
        public int $arrearsDueCents = 0,
        public string $label = '',
        public array $scheduleReferences = [],
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('A protected deduction candidate key is required.');
        }

        if (! in_array($type, self::types(), true)) {
            throw new InvalidArgumentException('Unsupported protected deduction candidate type.');
        }

        if ($sequence < 0 || $currentDueCents < 0 || $arrearsDueCents < 0) {
            throw new InvalidArgumentException('Protected deduction candidate amounts and sequence must be non-negative.');
        }
    }

    public function priorityTier(): int
    {
        return match ($this->type) {
            self::TYPE_GOVERNMENT_LOAN => 1,
            self::TYPE_CASH_ADVANCE, self::TYPE_COMPANY_LOAN, self::TYPE_GENERAL_CHARGE => 2,
            self::TYPE_RETENTION => 3,
        };
    }

    public function totalDueCents(): int
    {
        return $this->currentDueCents + $this->arrearsDueCents;
    }

    /** @return list<string> */
    public static function types(): array
    {
        return [
            self::TYPE_GOVERNMENT_LOAN,
            self::TYPE_CASH_ADVANCE,
            self::TYPE_COMPANY_LOAN,
            self::TYPE_GENERAL_CHARGE,
            self::TYPE_RETENTION,
        ];
    }
}
