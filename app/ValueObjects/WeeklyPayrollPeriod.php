<?php

declare(strict_types=1);

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class WeeklyPayrollPeriod
{
    public function __construct(
        public int $year,
        public int $month,
        public int $period
    ) {
        if ($year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Weekly payroll year must be between 2000 and 2100.');
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Weekly payroll month must be between 1 and 12.');
        }
        if ($period < 1 || $period > 5) {
            throw new InvalidArgumentException('Weekly payroll period must be between 1 and 5.');
        }
    }

    public function sequence(): int
    {
        return ($this->year * 60) + (($this->month - 1) * 5) + ($this->period - 1);
    }

    public function compare(self $other): int
    {
        return $this->sequence() <=> $other->sequence();
    }

    public function next(): self
    {
        if ($this->period < 5) {
            return new self($this->year, $this->month, $this->period + 1);
        }

        return $this->month === 12
            ? new self($this->year + 1, 1, 1)
            : new self($this->year, $this->month + 1, 1);
    }

    public function key(): string
    {
        return sprintf('%04d-%02d-%d', $this->year, $this->month, $this->period);
    }

    public function hasCanonicalOccurrence(): bool
    {
        return $this->period < 5 || $this->daysInMonth() >= 29;
    }

    public function canonicalDate(): ?string
    {
        if (! $this->hasCanonicalOccurrence()) {
            return null;
        }

        $days = $this->daysInMonth();
        $day = $this->period === 5 ? $days : min($this->period * 7, $days);

        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $day);
    }

    private function daysInMonth(): int
    {
        return (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $this->year, $this->month)))
            ->format('t');
    }

    public function label(): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) $this->month)?->format('F') ?? (string) $this->month;

        return sprintf('%s %d — %d%s Week', $month, $this->year, $this->period, match ($this->period) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        });
    }

    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'month' => $this->month,
            'period' => $this->period,
            'cutoff' => $this->period,
            'label' => $this->label(),
        ];
    }
}
