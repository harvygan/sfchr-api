<?php

declare(strict_types=1);

namespace App\ValueObjects;

use InvalidArgumentException;

/**
 * Feature-owned monthly obligation whose payroll execution owner is period 3.
 * This is deliberately separate from PayrollCutoff: period 3 is a payroll
 * generation scope, not an atomic 15th/30th cutoff.
 */
final readonly class WholeMonthPayrollPeriod
{
    public const PAYROLL_PERIOD = 3;

    public function __construct(
        public int $year,
        public int $month,
    ) {
        if ($year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Whole Month payroll year must be between 2000 and 2100.');
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Whole Month payroll month must be between 1 and 12.');
        }
    }

    public function sequence(): int
    {
        return ($this->year * 12) + $this->month;
    }

    public function compare(self $other): int
    {
        return $this->sequence() <=> $other->sequence();
    }

    public function next(): self
    {
        return $this->month === 12
            ? new self($this->year + 1, 1)
            : new self($this->year, $this->month + 1);
    }

    public function canonicalDate(): string
    {
        return sprintf('%04d-%02d-01', $this->year, $this->month);
    }

    public function label(): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) $this->month)?->format('F') ?? (string) $this->month;

        return sprintf('%s %d — 15th & 30th of the Month', $month, $this->year);
    }

    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'month' => $this->month,
            'payroll_period' => self::PAYROLL_PERIOD,
            'cutoff' => self::PAYROLL_PERIOD,
            'label' => $this->label(),
        ];
    }
}
