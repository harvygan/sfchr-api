<?php

declare(strict_types=1);

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class PayrollCutoff
{
    public function __construct(
        public int $year,
        public int $month,
        public int $cutoff
    ) {
        if ($year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Payroll cutoff year must be between 2000 and 2100.');
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Payroll cutoff month must be between 1 and 12.');
        }
        if (!in_array($cutoff, [1, 2], true)) {
            throw new InvalidArgumentException('Payroll cutoff must be 1 or 2.');
        }
    }

    public function sequence(): int
    {
        return ($this->year * 24) + (($this->month - 1) * 2) + ($this->cutoff - 1);
    }

    public function compare(self $other): int
    {
        return $this->sequence() <=> $other->sequence();
    }

    public function next(): self
    {
        if ($this->cutoff === 1) {
            return new self($this->year, $this->month, 2);
        }

        return $this->month === 12
            ? new self($this->year + 1, 1, 1)
            : new self($this->year, $this->month + 1, 1);
    }

    public function key(): string
    {
        return sprintf('%04d-%02d-%d', $this->year, $this->month, $this->cutoff);
    }

    public function canonicalDate(): string
    {
        $date = new \DateTimeImmutable(sprintf('%04d-%02d-01', $this->year, $this->month));

        return $this->cutoff === 1
            ? $date->setDate($this->year, $this->month, 15)->format('Y-m-d')
            : $date->modify('last day of this month')->format('Y-m-d');
    }

    public function label(): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) $this->month)?->format('F') ?? (string) $this->month;

        return sprintf('%s %d — %s Cut-off', $month, $this->year, $this->cutoff === 1 ? '15th' : '30th');
    }

    public function toArray(): array
    {
        return ['year' => $this->year, 'month' => $this->month, 'cutoff' => $this->cutoff, 'label' => $this->label()];
    }
}
