<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Validation\ValidationException;

final class CashAdvanceScheduleCalculator
{
    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = 'monthly_first_cutoff';
    public const FREQUENCY_MONTHLY_MONTH_END = 'monthly_month_end';
    public const FREQUENCY_WEEKLY = 'weekly';

    public function dates(Carbon|string $startDate, int $intervalDays, int $payments): array
    {
        return $this->payrollDates($startDate, $this->frequencyFromInterval($intervalDays), $payments);
    }

    public function frequencyFromInterval(?int $intervalDays): string
    {
        return match ((int) $intervalDays) {
            7 => self::FREQUENCY_WEEKLY,
            15 => self::FREQUENCY_SEMI_MONTHLY,
            30 => self::FREQUENCY_MONTHLY_MONTH_END,
            default => throw ValidationException::withMessages(['deduction_interval_days' => 'Deduction frequency must be every payroll or monthly month-end.']),
        };
    }

    public function normalizeFrequency(?string $frequency, ?int $intervalDays = null): string
    {
        $frequency = strtolower(trim((string) $frequency));

        if (in_array($frequency, [self::FREQUENCY_SEMI_MONTHLY, self::FREQUENCY_MONTHLY_FIRST_CUTOFF, self::FREQUENCY_MONTHLY_MONTH_END, self::FREQUENCY_WEEKLY], true)) {
            return $frequency;
        }

        return $this->frequencyFromInterval($intervalDays);
    }

    public function intervalFromFrequency(string $frequency): int
    {
        return match ($this->normalizeFrequency($frequency)) {
            self::FREQUENCY_WEEKLY => 7,
            self::FREQUENCY_MONTHLY_MONTH_END => 30,
            default => 15,
        };
    }

    /** @return list<PayrollCutoff> */
    public function canonicalSchedule(PayrollCutoff $start, PayrollCutoff $end, string $frequency): array
    {
        return app(PayrollDeductionScheduleService::class)->enumerate($start, $end, $frequency);
    }

    public function payrollDates(Carbon|string $startDate, string $frequency, int $payments): array
    {
        if ($payments < 1) throw ValidationException::withMessages(['number_of_payments' => 'Planned number of payments must be positive.']);
        $startDate = $startDate instanceof Carbon ? $startDate->copy()->startOfDay() : Carbon::parse($startDate)->startOfDay();
        $frequency = $this->normalizeFrequency($frequency);
        $dates = [];
        $cursor = $startDate->copy()->startOfMonth();

        while (count($dates) < $payments) {
            $candidates = $frequency === self::FREQUENCY_WEEKLY
                ? array_values(array_unique(array_map(
                    fn (int $day) => $cursor->copy()->day(min($day, $cursor->copy()->endOfMonth()->day)),
                    [7, 14, 21, 28, $cursor->copy()->endOfMonth()->day]
                )))
                : ($frequency === self::FREQUENCY_MONTHLY_MONTH_END
                ? [$cursor->copy()->endOfMonth()]
                : [$cursor->copy()->day(15), $cursor->copy()->endOfMonth()]);

            foreach ($candidates as $candidate) {
                if ($candidate->lt($startDate)) continue;
                $dates[] = $candidate->startOfDay();
                if (count($dates) >= $payments) break;
            }

            $cursor->addMonth()->startOfMonth();
        }

        return $dates;
    }

    public function nextPayrollDate(Carbon|string $afterDate, string $frequency): Carbon
    {
        $afterDate = $afterDate instanceof Carbon ? $afterDate->copy()->startOfDay() : Carbon::parse($afterDate)->startOfDay();
        return $this->payrollDates($afterDate->copy()->addDay(), $frequency, 1)[0];
    }

    public function resolvePayrollCutoffSequence(
        int $period,
        string $coverageType = 'cutoff',
        Carbon|string|null $coverageTo = null
    ): ?string {
        if ($coverageType === 'weekly' && $period >= 1 && $period <= 5) {
            return 'week_' . $period;
        }

        if ($coverageType === 'cutoff') {
            return match ($period) {
                1 => 'first_cutoff',
                2 => 'month_end',
                default => null,
            };
        }

        if (!$coverageTo) return null;
        $coverageTo = $coverageTo instanceof Carbon ? $coverageTo->copy() : Carbon::parse($coverageTo);
        if ($coverageTo->isSameDay($coverageTo->copy()->endOfMonth())) return 'month_end';
        if ($coverageTo->day <= 15) return 'first_cutoff';
        return null;
    }

    public function isEligiblePayroll(
        string $frequency,
        int $period,
        string $coverageType = 'cutoff',
        Carbon|string|null $coverageTo = null
    ): bool {
        $sequence = $this->resolvePayrollCutoffSequence($period, $coverageType, $coverageTo);
        $frequency = $this->normalizeFrequency($frequency);

        if ($frequency === self::FREQUENCY_WEEKLY) {
            return $coverageType === 'weekly' && str_starts_with((string) $sequence, 'week_');
        }

        return $sequence === 'month_end'
            ? in_array($frequency, [self::FREQUENCY_SEMI_MONTHLY, self::FREQUENCY_MONTHLY_MONTH_END], true)
            : ($sequence === 'first_cutoff' && in_array($frequency, [self::FREQUENCY_SEMI_MONTHLY, self::FREQUENCY_MONTHLY_FIRST_CUTOFF], true));
    }
}
