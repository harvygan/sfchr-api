<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\MoneyCents;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanScheduleCalculator
{
    public const FREQUENCIES = ['semi_monthly', 'monthly_first_cutoff', 'monthly_month_end'];
    public const COVERAGE_CUTOFF = 'cutoff';
    public const COVERAGE_WEEKLY = 'weekly';
    public const COVERAGE_WHOLE_MONTH = 'whole_month';

    public function fromMonthlyAmount(string|int $total, string|int $monthly, string $frequency, PayrollCutoff $start): array
    {
        $selected = match ($frequency) {
            'monthly_first_cutoff' => [1],
            'monthly_month_end' => [2],
            'semi_monthly' => [1, 2],
            default => [],
        };
        if ($selected === []) {
            throw ValidationException::withMessages(['frequency' => 'The selected Government Loan frequency is invalid.']);
        }
        return $this->fromCoverage($total, $monthly, null, self::COVERAGE_CUTOFF, $selected, $start);
    }

    public function fromTerm(string|int $total, int $months, string $frequency, PayrollCutoff $start): array
    {
        $selected = match ($frequency) {
            'monthly_first_cutoff' => [1],
            'monthly_month_end' => [2],
            'semi_monthly' => [1, 2],
            default => [],
        };
        if ($selected === []) {
            throw ValidationException::withMessages(['frequency' => 'The selected Government Loan frequency is invalid.']);
        }
        return $this->fromCoverage($total, null, $months, self::COVERAGE_CUTOFF, $selected, $start);
    }

    public function fromCoverage(
        string|int $total,
        string|int|null $monthly,
        ?int $termMonths,
        string $coverageType,
        array $selectedPeriods,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $start,
    ): array {
        $totalCents = $this->positiveMoney($total, 'official_total_payable');
        $coverageType = strtolower(trim($coverageType));
        $selectedPeriods = $this->normalizePeriods($coverageType, $selectedPeriods);
        $this->validateStart($coverageType, $selectedPeriods, $start);

        if ($monthly !== null && trim((string) $monthly) !== '') {
            $monthlyCents = $this->positiveMoney($monthly, 'official_monthly_amortization');
        } else {
            if ($termMonths === null || $termMonths < 1 || $termMonths > 1200) {
                throw ValidationException::withMessages(['term_months' => 'The term must be between 1 and 1200 months.']);
            }
            $monthlyCents = intdiv($totalCents + $termMonths - 1, $termMonths);
        }

        $rows = [];
        $remaining = $totalCents;
        $monthOffset = 0;
        $year = $start->year;
        $month = $start->month;

        while ($remaining > 0) {
            $monthlyDue = min($monthlyCents, $remaining);
            if ($coverageType === self::COVERAGE_WHOLE_MONTH) {
                $fullMonthOccurrences = [3];
            } else {
                $fullMonthOccurrences = $coverageType === self::COVERAGE_WEEKLY
                    ? $this->weeklyOccurrences($year, $month, $selectedPeriods)
                    : $selectedPeriods;
            }
            $occurrences = $fullMonthOccurrences;

            if ($monthOffset === 0) {
                $startPeriod = $start instanceof PayrollCutoff
                    ? $start->cutoff
                    : ($start instanceof WholeMonthPayrollPeriod ? 3 : $start->period + 3);
                $occurrences = array_values(array_filter($occurrences, static fn (int $period): bool => $period >= $startPeriod));
            }

            if ($fullMonthOccurrences === [] || $occurrences === []) {
                [$year, $month] = $this->nextMonth($year, $month);
                $monthOffset++;
                if ($monthOffset > 1200) {
                    throw ValidationException::withMessages(['official_total_payable' => 'The calculated Government Loan term is too long.']);
                }
                continue;
            }

            $allocations = $this->allocate($monthlyDue, count($fullMonthOccurrences));
            $scheduledThisMonth = 0;
            foreach ($occurrences as $period) {
                $allocationIndex = array_search($period, $fullMonthOccurrences, true);
                if ($allocationIndex === false || $allocations[$allocationIndex] <= 0) {
                    continue;
                }
                $rows[] = [
                    'year' => $year,
                    'month' => $month,
                    'cutoff' => $period,
                    'coverage_type' => $coverageType,
                    'scheduled_amount' => MoneyCents::toDecimal($allocations[$allocationIndex]),
                    'monthly_sequence' => $monthOffset + 1,
                    'cutoff_sequence' => count($rows) + 1,
                    'status' => 'scheduled',
                ];
                $scheduledThisMonth += $allocations[$allocationIndex];
            }

            $remaining -= $scheduledThisMonth;
            [$year, $month] = $this->nextMonth($year, $month);
            $monthOffset++;
            if ($monthOffset > 1200) {
                throw ValidationException::withMessages(['official_total_payable' => 'The calculated Government Loan term is too long.']);
            }
        }

        return $this->result($rows, $totalCents, $monthlyCents, $coverageType);
    }

    /**
     * Build a schedule whose final selected payroll period is authoritative.
     * The endpoint is inclusive and the installment amount is derived from the
     * actual selected atomic periods between start and end.
     *
     * @return array<string, mixed>
     */
    public function fromFixedEnd(
        string|int $total,
        string $coverageType,
        array $selectedPeriods,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $start,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $end,
    ): array {
        $totalCents = $this->positiveMoney($total, 'official_total_payable');
        $coverageType = strtolower(trim($coverageType));
        $selectedPeriods = $this->normalizePeriods($coverageType, $selectedPeriods);
        $this->validateStart($coverageType, $selectedPeriods, $start);
        $this->validateEnd($coverageType, $selectedPeriods, $start, $end);

        if ($coverageType === self::COVERAGE_WHOLE_MONTH) {
            if (! $start instanceof WholeMonthPayrollPeriod || ! $end instanceof WholeMonthPayrollPeriod) {
                throw ValidationException::withMessages(['planned_end' => 'Whole Month Government Loans require Whole Month start and end periods.']);
            }
            if ($end->compare($start) < 0) {
                throw ValidationException::withMessages(['planned_end' => 'The Fixed Planned End cannot be before the calculated Start Period.']);
            }

            $occurrences = [];
            for ($cursor = $start; $cursor->compare($end) <= 0; $cursor = $cursor->next()) {
                $occurrences[] = ['year' => $cursor->year, 'month' => $cursor->month, 'period' => 3];
            }

            $baseCents = intdiv($totalCents, count($occurrences));
            $remainderCents = $totalCents - ($baseCents * count($occurrences));
            $rows = [];
            foreach ($occurrences as $index => $occurrence) {
                $amount = $baseCents + ($index === array_key_last($occurrences) ? $remainderCents : 0);
                $rows[] = [
                    'year' => $occurrence['year'],
                    'month' => $occurrence['month'],
                    'cutoff' => 3,
                    'coverage_type' => self::COVERAGE_WHOLE_MONTH,
                    'scheduled_amount' => MoneyCents::toDecimal($amount),
                    'monthly_sequence' => $index + 1,
                    'cutoff_sequence' => $index + 1,
                    'status' => 'scheduled',
                ];
            }

            return [
                'rows' => $rows,
                'coverage_type' => self::COVERAGE_WHOLE_MONTH,
                'official_total_payable' => MoneyCents::toDecimal($totalCents),
                'official_monthly_amortization' => MoneyCents::toDecimal($baseCents),
                'month_count' => count($occurrences),
                'cutoff_count' => count($occurrences),
                'planned_end' => ['year' => $end->year, 'month' => $end->month, 'cutoff' => 3],
                'final_payment' => $rows[array_key_last($rows)]['scheduled_amount'],
            ];
        }

        $startKey = $this->periodKey($start);
        $endKey = $this->periodKey($end);
        $occurrences = [];
        $year = $start->year;
        $month = $start->month;

        while (($monthKey = ($year * 12) + $month) <= (($end->year * 12) + $end->month)) {
            foreach ($selectedPeriods as $period) {
                $key = ($year * 12 * 10) + ($month * 10) + $period;
                if ($key < $startKey || $key > $endKey) {
                    continue;
                }
                $occurrences[] = ['year' => $year, 'month' => $month, 'period' => $period];
            }

            [$year, $month] = $this->nextMonth($year, $month);
        }

        if ($occurrences === []) {
            throw ValidationException::withMessages([
                'planned_end' => 'The Fixed Planned End must include at least one eligible payroll period.',
            ]);
        }

        $baseCents = intdiv($totalCents, count($occurrences));
        $remainderCents = $totalCents - ($baseCents * count($occurrences));
        $monthSequences = [];
        $rows = [];

        foreach ($occurrences as $index => $occurrence) {
            $monthKey = sprintf('%04d-%02d', $occurrence['year'], $occurrence['month']);
            if (! isset($monthSequences[$monthKey])) {
                $monthSequences[$monthKey] = count($monthSequences) + 1;
            }

            $amount = $baseCents + ($index === array_key_last($occurrences) ? $remainderCents : 0);
            $rows[] = [
                'year' => $occurrence['year'],
                'month' => $occurrence['month'],
                'cutoff' => $occurrence['period'],
                'coverage_type' => $coverageType,
                'scheduled_amount' => MoneyCents::toDecimal($amount),
                'monthly_sequence' => $monthSequences[$monthKey],
                'cutoff_sequence' => $index + 1,
                'status' => 'scheduled',
            ];
        }

        $monthlyCents = $baseCents * count($selectedPeriods);
        $last = $rows[array_key_last($rows)];

        return [
            'rows' => $rows,
            'coverage_type' => $coverageType,
            'official_total_payable' => MoneyCents::toDecimal($totalCents),
            'official_monthly_amortization' => MoneyCents::toDecimal($monthlyCents),
            'month_count' => count($monthSequences),
            'cutoff_count' => count($rows),
            'planned_end' => ['year' => $last['year'], 'month' => $last['month'], 'cutoff' => $last['cutoff']],
            'final_payment' => $last['scheduled_amount'],
        ];
    }

    public function estimate(string|int $principal, string|int $ratePercent, string|int $fees = '0.00'): array
    {
        $principalCents = $this->positiveMoney($principal, 'approved_principal');
        $feesCents = MoneyCents::fromDecimal($fees);
        $rate = (float) $ratePercent;
        if ($rate < 0 || $feesCents < 0) {
            throw ValidationException::withMessages(['interest_rate_percent' => 'Interest and fees cannot be negative.']);
        }
        $interestCents = (int) round($principalCents * ($rate / 100), 0, PHP_ROUND_HALF_UP);
        return [
            'principal' => MoneyCents::toDecimal($principalCents),
            'interest' => MoneyCents::toDecimal($interestCents),
            'fees' => MoneyCents::toDecimal($feesCents),
            'estimated_total' => MoneyCents::toDecimal($principalCents + $interestCents + $feesCents),
        ];
    }

    /** @return list<int> */
    public function normalizePeriods(string $coverageType, array $periods): array
    {
        $coverageType = strtolower(trim($coverageType));
        $allowed = match ($coverageType) {
            self::COVERAGE_CUTOFF => [1, 2],
            self::COVERAGE_WEEKLY => [4, 5, 6, 7],
            self::COVERAGE_WHOLE_MONTH => [],
            default => [],
        };
        if ($allowed === [] && $coverageType !== self::COVERAGE_WHOLE_MONTH) {
            throw ValidationException::withMessages(['coverage_type' => 'The selected Government Loan coverage type is invalid.']);
        }

        $normalized = array_values(array_unique(array_map('intval', $periods)));
        sort($normalized);
        if ($coverageType === self::COVERAGE_WHOLE_MONTH) {
            if ($normalized !== []) {
                throw ValidationException::withMessages(['selected_periods' => 'Whole Month Government Loans do not use atomic payroll period selections.']);
            }

            return [];
        }

        if ($normalized === [] || array_diff($normalized, $allowed) !== []) {
            throw ValidationException::withMessages([
                'selected_periods' => $coverageType === self::COVERAGE_WEEKLY
                    ? 'Select at least one valid weekly deduction period.'
                    : 'Select at least one valid regular deduction Cut-off.',
            ]);
        }
        return $normalized;
    }

    /** @return list<int> */
    private function weeklyOccurrences(int $year, int $month, array $selectedPeriods): array
    {
        return array_values(array_filter($selectedPeriods, static function (int $period) use ($year, $month): bool {
            return (new WeeklyPayrollPeriod($year, $month, $period - 3))->hasCanonicalOccurrence();
        }));
    }

    /** @return list<int> */
    private function allocate(int $amount, int $occurrenceCount): array
    {
        $base = intdiv($amount, $occurrenceCount);
        $allocations = array_fill(0, $occurrenceCount, $base);
        $allocations[$occurrenceCount - 1] += $amount - ($base * $occurrenceCount);
        return $allocations;
    }

    private function validateStart(string $coverageType, array $selectedPeriods, PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $start): void
    {
        if ($coverageType === self::COVERAGE_WHOLE_MONTH) {
            if (! $start instanceof WholeMonthPayrollPeriod) {
                throw ValidationException::withMessages(['start_period' => 'Whole Month Government Loans require a Whole Month start period.']);
            }

            return;
        }
        if ($coverageType === self::COVERAGE_CUTOFF && ! $start instanceof PayrollCutoff) {
            throw ValidationException::withMessages(['start_period' => 'Regular Government Loans require a regular payroll start period.']);
        }
        if ($coverageType === self::COVERAGE_WEEKLY && ! $start instanceof WeeklyPayrollPeriod) {
            throw ValidationException::withMessages(['start_period' => 'Weekly Government Loans require a weekly payroll start period.']);
        }

        $startPeriod = $start instanceof PayrollCutoff ? $start->cutoff : $start->period + 3;
        if (! in_array($startPeriod, $selectedPeriods, true)) {
            throw ValidationException::withMessages(['start_period' => 'The calculated start period is not one of the selected Government Loan periods.']);
        }
    }

    private function validateEnd(
        string $coverageType,
        array $selectedPeriods,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $start,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $end,
    ): void {
        if ($coverageType === self::COVERAGE_WHOLE_MONTH) {
            if (! $end instanceof WholeMonthPayrollPeriod || $end->compare($start instanceof WholeMonthPayrollPeriod ? $start : $end) < 0) {
                throw ValidationException::withMessages(['planned_end' => 'The Fixed Planned End must be on or after the Whole Month Start Period.']);
            }

            return;
        }
        if ($coverageType === self::COVERAGE_CUTOFF && ! $end instanceof PayrollCutoff) {
            throw ValidationException::withMessages(['planned_end' => 'Regular Government Loans require a regular Fixed Planned End.']);
        }
        if ($coverageType === self::COVERAGE_WEEKLY && ! $end instanceof WeeklyPayrollPeriod) {
            throw ValidationException::withMessages(['planned_end' => 'Weekly Government Loans require a weekly Fixed Planned End.']);
        }

        $endPeriod = $end instanceof PayrollCutoff ? $end->cutoff : $end->period + 3;
        if (! in_array($endPeriod, $selectedPeriods, true)) {
            throw ValidationException::withMessages(['planned_end' => 'The Fixed Planned End must use one of the selected payroll periods.']);
        }
        if ($this->periodKey($end) < $this->periodKey($start)) {
            throw ValidationException::withMessages(['planned_end' => 'The Fixed Planned End cannot be before the calculated Start Period.']);
        }
    }

    private function periodKey(PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $period): int
    {
        $payrollPeriod = $period instanceof PayrollCutoff
            ? $period->cutoff
            : ($period instanceof WholeMonthPayrollPeriod ? 3 : $period->period + 3);

        return (($period->year * 12) + $period->month) * 10 + $payrollPeriod;
    }

    private function result(array $rows, int $totalCents, int $monthlyCents, string $coverageType): array
    {
        $sum = array_sum(array_map(fn (array $row) => MoneyCents::fromDecimal($row['scheduled_amount']), $rows));
        if ($sum !== $totalCents || $rows === []) {
            throw new \LogicException('Government Loan schedule does not reconcile to the official total.');
        }
        $last = $rows[array_key_last($rows)];
        return [
            'rows' => $rows,
            'coverage_type' => $coverageType,
            'official_total_payable' => MoneyCents::toDecimal($totalCents),
            'official_monthly_amortization' => MoneyCents::toDecimal($monthlyCents),
            'month_count' => max(array_column($rows, 'monthly_sequence')),
            'cutoff_count' => count($rows),
            'planned_end' => ['year' => $last['year'], 'month' => $last['month'], 'cutoff' => $last['cutoff']],
            'final_payment' => $last['scheduled_amount'],
        ];
    }

    private function positiveMoney(string|int $value, string $field): int
    {
        try {
            $cents = MoneyCents::fromDecimal($value);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
        if ($cents <= 0) {
            throw ValidationException::withMessages([$field => 'The amount must be greater than zero.']);
        }
        return $cents;
    }

    private function nextMonth(int $year, int $month): array
    {
        return $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    }
}
