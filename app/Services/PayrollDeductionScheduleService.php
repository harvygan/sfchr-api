<?php

declare(strict_types=1);

namespace App\Services;

use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PayrollDeductionScheduleService
{
    private const FILING_TIMEZONE = 'Asia/Manila';

    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = 'monthly_first_cutoff';
    public const FREQUENCY_MONTHLY_MONTH_END = 'monthly_month_end';
    public const FREQUENCY_WEEKLY = 'weekly';

    public function normalizeFrequency(?string $frequency): string
    {
        $frequency = strtolower(trim((string) $frequency));

        if (!in_array($frequency, [
            self::FREQUENCY_SEMI_MONTHLY,
            self::FREQUENCY_MONTHLY_FIRST_CUTOFF,
            self::FREQUENCY_MONTHLY_MONTH_END,
            self::FREQUENCY_WEEKLY,
        ], true)) {
            throw ValidationException::withMessages(['deduction_frequency' => 'Invalid deduction frequency.']);
        }

        return $frequency;
    }

    public function label(string $frequency): string
    {
        return match ($this->normalizeFrequency($frequency)) {
            self::FREQUENCY_MONTHLY_FIRST_CUTOFF => '15th of the Month',
            self::FREQUENCY_MONTHLY_MONTH_END => '30th of the Month',
            self::FREQUENCY_WEEKLY => 'Every Week',
            default => '15th & 30th of the Month',
        };
    }

    public function permits(string $frequency, int $cutoff): bool
    {
        return match ($this->normalizeFrequency($frequency)) {
            self::FREQUENCY_MONTHLY_FIRST_CUTOFF => $cutoff === 1,
            self::FREQUENCY_MONTHLY_MONTH_END => $cutoff === 2,
            default => in_array($cutoff, [1, 2], true),
        };
    }

    public function assertEndCompatible(string $frequency, PayrollCutoff $end): void
    {
        if (!$this->permits($frequency, $end->cutoff)) {
            $message = $this->normalizeFrequency($frequency) === self::FREQUENCY_MONTHLY_FIRST_CUTOFF
                ? 'The selected frequency requires the End Cut-off to be the 15th Cut-off.'
                : 'The selected frequency requires the End Cut-off to be the 30th Cut-off.';
            throw ValidationException::withMessages(['end_pay_period' => $message]);
        }
    }

    public function nextEligible(PayrollCutoff $from, string $frequency, bool $inclusive = true): PayrollCutoff
    {
        $candidate = $inclusive ? $from : $from->next();
        while (!$this->permits($frequency, $candidate->cutoff)) {
            $candidate = $candidate->next();
        }

        return $candidate;
    }

    /** @return list<PayrollCutoff> */
    public function enumerate(PayrollCutoff $start, PayrollCutoff $end, string $frequency): array
    {
        $frequency = $this->normalizeFrequency($frequency);
        $this->assertEndCompatible($frequency, $end);
        $start = $this->nextEligible($start, $frequency);
        if ($start->compare($end) > 0) {
            throw ValidationException::withMessages(['end_pay_period' => 'The End Month/Cut-off must include at least one available deduction Cut-off.']);
        }

        $rows = [];
        for ($cursor = $start; $cursor->compare($end) <= 0; $cursor = $cursor->next()) {
            if ($this->permits($frequency, $cursor->cutoff)) {
                $rows[] = $cursor;
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['end_pay_period' => 'No eligible payroll Cut-off exists within the selected schedule.']);
        }

        return $rows;
    }

    public function filingWindowCandidate(CarbonInterface|string|null $filingDate = null): PayrollCutoff
    {
        if ($filingDate instanceof CarbonInterface) {
            $date = CarbonImmutable::instance($filingDate)->setTimezone(self::FILING_TIMEZONE);
        } elseif (is_string($filingDate) && trim($filingDate) !== '') {
            $date = CarbonImmutable::parse($filingDate, self::FILING_TIMEZONE)->setTimezone(self::FILING_TIMEZONE);
        } else {
            $date = CarbonImmutable::now(self::FILING_TIMEZONE);
        }

        if ($date->day >= 28) {
            $nextMonth = $date->addMonthNoOverflow()->startOfMonth();

            return new PayrollCutoff($nextMonth->year, $nextMonth->month, 1);
        }

        return new PayrollCutoff($date->year, $date->month, $date->day <= 11 ? 1 : 2);
    }

    public function resolveNextAvailableForEmployee(
        int $employeeId,
        string $frequency,
        CarbonInterface|string|null $asOf = null,
        ?PayrollCutoff $notBefore = null
    ): PayrollCutoff {
        $frequency = $this->normalizeFrequency($frequency);
        $anchor = $this->filingWindowCandidate($asOf);
        if ($notBefore && $notBefore->compare($anchor) > 0) {
            $anchor = $notBefore;
        }

        $candidate = $this->nextEligible($anchor, $frequency);
        while ($this->isReleasedForEmployee($employeeId, $candidate)) {
            $candidate = $this->nextEligible($candidate, $frequency, false);
        }

        return $candidate;
    }

    public function weeklyFilingWindowCandidate(CarbonInterface|string|null $filingDate = null): WeeklyPayrollPeriod
    {
        if ($filingDate instanceof CarbonInterface) {
            $date = CarbonImmutable::instance($filingDate)->setTimezone(self::FILING_TIMEZONE);
        } elseif (is_string($filingDate) && trim($filingDate) !== '') {
            $date = CarbonImmutable::parse($filingDate, self::FILING_TIMEZONE)->setTimezone(self::FILING_TIMEZONE);
        } else {
            $date = CarbonImmutable::now(self::FILING_TIMEZONE);
        }

        if ($date->day > 28) {
            $nextMonth = $date->addMonthNoOverflow()->startOfMonth();

            return new WeeklyPayrollPeriod($nextMonth->year, $nextMonth->month, 1);
        }

        return new WeeklyPayrollPeriod($date->year, $date->month, (int) ceil($date->day / 7));
    }

    public function resolveNextAvailableWeeklyForEmployee(
        int $employeeId,
        CarbonInterface|string|null $asOf = null,
        ?WeeklyPayrollPeriod $notBefore = null,
        ?array $eligibleWeeks = null
    ): WeeklyPayrollPeriod {
        $eligibleWeeks = $this->normalizeWeeklyPeriods($eligibleWeeks);
        $candidate = $this->weeklyFilingWindowCandidate($asOf);
        if ($notBefore && $notBefore->compare($candidate) > 0) {
            $candidate = $notBefore;
        }

        while (! $candidate->hasCanonicalOccurrence()
            || !in_array($candidate->period, $eligibleWeeks, true)
            || $this->isReleasedForEmployee($employeeId, $candidate->period, 'weekly', $candidate->year, $candidate->month)) {
            $candidate = $candidate->next();
        }

        return $candidate;
    }

    public function resolveNextAvailableWholeMonthForEmployee(
        int $employeeId,
        CarbonInterface|string|null $asOf = null,
    ): WholeMonthPayrollPeriod {
        $date = $asOf instanceof CarbonInterface
            ? CarbonImmutable::instance($asOf)->setTimezone(self::FILING_TIMEZONE)
            : ($asOf ? CarbonImmutable::parse((string) $asOf, self::FILING_TIMEZONE) : CarbonImmutable::now(self::FILING_TIMEZONE));
        $candidate = new WholeMonthPayrollPeriod($date->year, $date->month);

        while (
            $this->isReleasedForEmployee($employeeId, 1, 'cutoff', $candidate->year, $candidate->month)
            || $this->isReleasedForEmployee($employeeId, 2, 'cutoff', $candidate->year, $candidate->month)
            || $this->isReleasedForEmployee($employeeId, 3, 'cutoff', $candidate->year, $candidate->month)
        ) {
            $candidate = $candidate->next();
        }

        return $candidate;
    }

    /** @return list<WeeklyPayrollPeriod> */
    public function enumerateWeekly(WeeklyPayrollPeriod $start, WeeklyPayrollPeriod $end): array
    {
        if ($start->compare($end) > 0) {
            throw ValidationException::withMessages(['end_pay_period' => 'The End Month/Week must include at least one available weekly period.']);
        }

        $rows = [];
        for ($cursor = $start; $cursor->compare($end) <= 0; $cursor = $cursor->next()) {
            $rows[] = $cursor;
        }

        return $rows;
    }

    public function matchesPayroll(PayrollCutoff $scheduled, int $year, int $month, int $cutoff, string $coverageType = 'cutoff'): bool
    {
        // Coverage type describes the DTR/payroll preparation window. The
        // canonical deduction identity is always year + month + post period.
        return $scheduled->year === $year
            && $scheduled->month === $month
            && $scheduled->cutoff === $cutoff;
    }

    /** @return list<PayrollCutoff> */
    public function availableCutoffsForEmployee(int $employeeId, int $year, int $month, string $frequency): array
    {
        $frequency = $this->normalizeFrequency($frequency);

        return array_values(array_filter(
            [new PayrollCutoff($year, $month, 1), new PayrollCutoff($year, $month, 2)],
            fn (PayrollCutoff $cutoff) => $this->permits($frequency, $cutoff->cutoff)
                && !$this->isReleasedForEmployee($employeeId, $cutoff),
        ));
    }

    public function assertAvailableForEmployee(int $employeeId, PayrollCutoff $cutoff, string $frequency): void
    {
        $frequency = $this->normalizeFrequency($frequency);
        if (!$this->permits($frequency, $cutoff->cutoff)) {
            throw ValidationException::withMessages([
                'start_cutoff' => sprintf('The selected %s Cut-off is not valid for this deduction frequency.', $cutoff->cutoff === 1 ? '15th' : '30th'),
            ]);
        }

        if (!$this->isReleasedForEmployee($employeeId, $cutoff)) {
            return;
        }

        $bothReleased = $frequency === self::FREQUENCY_SEMI_MONTHLY
            && $this->isReleasedForEmployee($employeeId, new PayrollCutoff($cutoff->year, $cutoff->month, 1))
            && $this->isReleasedForEmployee($employeeId, new PayrollCutoff($cutoff->year, $cutoff->month, 2));
        if ($bothReleased) {
            throw ValidationException::withMessages([
                'start_cutoff' => sprintf('Both payroll Cut-offs for %s have already been released. Select another month.', $this->monthYearLabel($cutoff)),
            ]);
        }

        throw ValidationException::withMessages([
            'start_cutoff' => sprintf('The selected %s Cut-off for %s has already been released. Select another available start Cut-off.', $cutoff->cutoff === 1 ? '15th' : '30th', $this->monthYearLabel($cutoff)),
        ]);
    }

    public function isReleasedForEmployee(
        int $employeeId,
        PayrollCutoff|int $cutoff,
        string $coverageType = 'cutoff',
        ?int $year = null,
        ?int $month = null
    ): bool
    {
        if (!Schema::hasTable('payrelease')) {
            return false;
        }

        $period = $cutoff instanceof PayrollCutoff ? $cutoff->cutoff : $cutoff;
        // Payroll generation stores the selected weekly display week in
        // payrelease.payprd (1 through 5). The deduction schedules and
        // transactions use canonical ownership periods 4 through 8, but the
        // release lock must inspect the payroll run's own period key.
        $year ??= $cutoff instanceof PayrollCutoff ? $cutoff->year : 0;
        $month ??= $cutoff instanceof PayrollCutoff ? $cutoff->month : 0;

        $query = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lyr', $year)
            ->where('lmnth', $month)
            ->where('payprd', $period)
            ->where('payrel', 1);

        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            if ($coverageType === 'cutoff') {
                $query->where(function ($scope) {
                    // Regular payroll ownership is still year + month + cutoff.
                    // Legacy rows are NULL, and custom coverage rows may use the
                    // same payroll cutoff as their ownership period.
                    $scope->whereNull('payroll_coverage_type')
                        ->orWhereIn('payroll_coverage_type', ['cutoff', 'custom']);
                });
            } else {
                $query->where('payroll_coverage_type', $coverageType);
            }
        }

        return $query->exists();
    }

    private function monthYearLabel(PayrollCutoff $cutoff): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) $cutoff->month)?->format('F') ?? (string) $cutoff->month;
        return sprintf('%s %d', $month, $cutoff->year);
    }

    /** @return list<int> Raw weekly periods 1 through 5. */
    private function normalizeWeeklyPeriods(?array $periods): array
    {
        if ($periods === null) {
            return [1, 2, 3, 4, 5];
        }

        $normalized = array_values(array_unique(array_map('intval', $periods)));
        sort($normalized);
        $normalized = array_values(array_filter($normalized, fn (int $period): bool => $period >= 1 && $period <= 5));

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'weekly_periods' => 'Select at least one weekly deduction period.',
            ]);
        }

        return $normalized;
    }
}
