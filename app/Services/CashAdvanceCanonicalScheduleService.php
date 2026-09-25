<?php

declare(strict_types=1);

namespace App\Services;

use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class CashAdvanceCanonicalScheduleService
{
    private const TIMEZONE = 'Asia/Manila';

    public function __construct(
        private readonly PayrollDeductionScheduleService $payrollScheduleService,
        private readonly ?ManualPayrollStartPeriodResolver $manualStartPeriodResolver = null,
    ) {
    }

    /**
     * Convert approval-form selections into the canonical values persisted by
     * cash_advance_period_selections. Regular values are 1/2; weekly values
     * are 4/5/6/7 and never the display week numbers 1..4.
     */
    public function normalizeSelections(
        string $coverageType,
        ?array $regularPeriods = null,
        ?array $weeklyPeriods = null,
        ?array $canonicalPeriods = null,
    ): array {
        $coverageType = $this->normalizeCoverageType($coverageType);

        if ($canonicalPeriods !== null) {
            $periods = array_values(array_unique(array_map('intval', $canonicalPeriods)));
        } elseif ($coverageType === 'weekly') {
            $periods = array_values(array_unique(array_map(
                static fn (mixed $period): int => (int) $period + 3,
                $weeklyPeriods ?? [],
            )));
        } else {
            $periods = array_values(array_unique(array_map('intval', $regularPeriods ?? [])));
        }

        sort($periods);

        $valid = $coverageType === 'weekly'
            ? static fn (int $period): bool => $period >= 4 && $period <= 7
            : static fn (int $period): bool => in_array($period, [1, 2], true);

        if ($coverageType === 'whole_month') {
            if ($periods !== []) {
                throw ValidationException::withMessages([
                    'regular_periods' => '15th & 30th of the Month uses one monthly obligation and no atomic period selections.',
                ]);
            }

            return [];
        }

        if (array_filter($periods, fn (int $period): bool => ! $valid($period)) !== []) {
            throw ValidationException::withMessages([
                'payroll_period' => $coverageType === 'weekly'
                    ? 'Weekly Cash Advance periods must use canonical periods 4 through 7.'
                    : 'Regular Cash Advance periods must use only periods 1 or 2.',
            ]);
        }

        if ($periods === []) {
            throw ValidationException::withMessages([
                $coverageType === 'weekly' ? 'weekly_periods' : 'regular_periods'
                    => 'Select at least one payroll period.',
            ]);
        }

        return $periods;
    }

    public function normalizeCoverageType(string $coverageType): string
    {
        $coverageType = strtolower(trim($coverageType));
        if (! in_array($coverageType, ['cutoff', 'weekly', 'whole_month'], true)) {
            throw ValidationException::withMessages([
                'coverage_type' => 'Select Regular Cut-off, Weekly, or 15th & 30th of the Month coverage.',
            ]);
        }

        return $coverageType;
    }

    public function validateTerm(mixed $termMonths): int
    {
        $termMonths = (int) $termMonths;
        if ($termMonths < 4 || $termMonths > 24) {
            throw ValidationException::withMessages([
                'payable_term_months' => 'Payable Term must be between 4 and 24 months.',
            ]);
        }

        return $termMonths;
    }

    /**
     * Return the complete authoritative schedule used by both preview and
     * final approval. The term boundary is exclusive: first occurrence date
     * plus N calendar months, with only eligible occurrences before it.
     *
     * @return array<string, mixed>
     */
    public function calculate(
        int $employeeId,
        float $approvedAmount,
        string $coverageType,
        array $selectedPeriods,
        int $termMonths,
        CarbonInterface|string|null $asOf = null,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod|null $manualStart = null,
    ): array {
        if ($approvedAmount <= 0) {
            throw ValidationException::withMessages([
                'approved_amount' => 'Approved Amount must be greater than zero.',
            ]);
        }

        $coverageType = $this->normalizeCoverageType($coverageType);
        $selectedPeriods = $this->normalizeSelections($coverageType, canonicalPeriods: $selectedPeriods);
        $termMonths = $this->validateTerm($termMonths);
        $frequency = $this->frequencyFor($coverageType, $selectedPeriods);

        if ($coverageType === 'whole_month') {
            $start = $manualStart ?? $this->payrollScheduleService->resolveNextAvailableWholeMonthForEmployee($employeeId, $asOf);
            $occurrences = [];
            $cursor = $start;
            for ($index = 0; $index < $termMonths; $index++, $cursor = $cursor->next()) {
                $occurrences[] = $cursor;
            }
        } elseif ($coverageType === 'weekly') {
            $start = $manualStart ?? $this->resolveWeeklyStart($employeeId, $selectedPeriods, $asOf);
            $occurrences = $this->weeklyOccurrencesWithinTerm($start, $selectedPeriods, $termMonths);
        } else {
            $start = $manualStart ?? $this->payrollScheduleService->resolveNextAvailableForEmployee(
                $employeeId,
                $frequency,
                $asOf,
            );
            $occurrences = $this->regularOccurrencesWithinTerm($start, $selectedPeriods, $termMonths);
        }

        if ($occurrences === []) {
            throw ValidationException::withMessages([
                'payable_term_months' => 'No eligible payroll period exists within the selected term.',
            ]);
        }

        [$regularAmortization, $finalAmortization] = $this->calculateAmounts($approvedAmount, count($occurrences));
        $first = $occurrences[0];
        $last = $occurrences[count($occurrences) - 1];

        return [
            'coverage_type' => $coverageType,
            'selected_periods' => $selectedPeriods,
            'payable_term_months' => $termMonths,
            'deduction_frequency' => $frequency,
            'start' => $this->occurrenceArray($first),
            'end' => $this->occurrenceArray($last),
            'installments' => count($occurrences),
            'regular_amortization' => $regularAmortization,
            'final_amortization' => $finalAmortization,
            'occurrences' => array_map(fn (array|PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $occurrence): array => $this->occurrenceArray($occurrence), $occurrences),
        ];
    }

    public function resolveManualStart(string $coverageType, array $data, array $selectedPeriods): PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod
    {
        $resolver = $this->manualStartPeriodResolver ?? new ManualPayrollStartPeriodResolver();
        $start = $resolver->resolve(
            $coverageType,
            $data['start_month'] ?? null,
            $data['start_pay_period'] ?? null,
        );
        $resolver->assertSelected($coverageType, $start, $selectedPeriods);

        return $start;
    }

    /** @return array{0: float, 1: float} */
    public function calculateAmounts(float $approvedAmount, int $installments): array
    {
        if ($installments < 1) {
            throw ValidationException::withMessages(['installments' => 'At least one installment is required.']);
        }

        $regular = round($approvedAmount / $installments, 2, PHP_ROUND_HALF_UP);
        $final = round($approvedAmount - ($regular * ($installments - 1)), 2, PHP_ROUND_HALF_UP);

        return [$regular, $final];
    }

    private function frequencyFor(string $coverageType, array $selectedPeriods): string
    {
        if ($coverageType === 'whole_month') {
            return PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY;
        }
        if ($coverageType === 'weekly') {
            return PayrollDeductionScheduleService::FREQUENCY_WEEKLY;
        }

        return match ($selectedPeriods) {
            [1] => PayrollDeductionScheduleService::FREQUENCY_MONTHLY_FIRST_CUTOFF,
            [2] => PayrollDeductionScheduleService::FREQUENCY_MONTHLY_MONTH_END,
            default => PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY,
        };
    }

    private function resolveWeeklyStart(
        int $employeeId,
        array $selectedPeriods,
        CarbonInterface|string|null $asOf,
    ): WeeklyPayrollPeriod {
        $weeks = array_map(static fn (int $period): int => $period - 3, $selectedPeriods);
        $candidate = $this->payrollScheduleService->resolveNextAvailableWeeklyForEmployee(
            $employeeId,
            $asOf,
            null,
            $weeks,
        );

        while (
            ! $candidate->hasCanonicalOccurrence()
            || $this->payrollScheduleService->isReleasedForEmployee(
                $employeeId,
                $candidate->period,
                'weekly',
                $candidate->year,
                $candidate->month,
            )
        ) {
            do {
                $candidate = $candidate->next();
            } while (! in_array($candidate->period, $weeks, true));
        }

        return $candidate;
    }

    /** @return list<PayrollCutoff> */
    private function regularOccurrencesWithinTerm(PayrollCutoff $start, array $selectedPeriods, int $termMonths): array
    {
        $boundary = $this->boundary($start->canonicalDate(), $termMonths);
        $occurrences = [];

        for ($cursor = $start; $cursor->canonicalDate() < $boundary; $cursor = $cursor->next()) {
            if (in_array($cursor->cutoff, $selectedPeriods, true)) {
                $occurrences[] = $cursor;
            }
        }

        return $occurrences;
    }

    /** @return list<WeeklyPayrollPeriod> */
    private function weeklyOccurrencesWithinTerm(WeeklyPayrollPeriod $start, array $selectedPeriods, int $termMonths): array
    {
        $startDate = $start->canonicalDate();
        if ($startDate === null) {
            return [];
        }

        $boundary = $this->boundary($startDate, $termMonths);
        $selectedWeeks = array_map(static fn (int $period): int => $period - 3, $selectedPeriods);
        $occurrences = [];

        for ($cursor = $start; ; $cursor = $cursor->next()) {
            $cursorDate = $cursor->canonicalDate();
            $comparisonDate = $cursorDate ?? CarbonImmutable::create(
                $cursor->year,
                $cursor->month,
                1,
                0,
                0,
                0,
                self::TIMEZONE,
            )->endOfMonth()->format('Y-m-d');

            if ($comparisonDate >= $boundary) {
                break;
            }

            if ($cursorDate !== null && in_array($cursor->period, $selectedWeeks, true)) {
                $occurrences[] = $cursor;
            }
        }

        return $occurrences;
    }

    private function boundary(string $startDate, int $termMonths): string
    {
        return CarbonImmutable::parse($startDate, self::TIMEZONE)
            ->addMonthsNoOverflow($termMonths)
            ->format('Y-m-d');
    }

    private function occurrenceArray(PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod|array $occurrence): array
    {
        if (is_array($occurrence)) {
            return $occurrence;
        }

        if ($occurrence instanceof PayrollCutoff) {
            return [
                'year' => $occurrence->year,
                'month' => $occurrence->month,
                'payroll_period' => $occurrence->cutoff,
                'display_period' => $occurrence->cutoff,
                'canonical_date' => $occurrence->canonicalDate(),
                'label' => str_replace('Cutoff', 'Cut-off', $occurrence->label()),
            ];
        }

        if ($occurrence instanceof WholeMonthPayrollPeriod) {
            return [
                'year' => $occurrence->year,
                'month' => $occurrence->month,
                'payroll_period' => 3,
                'display_period' => 3,
                'canonical_date' => $occurrence->canonicalDate(),
                'label' => $occurrence->label(),
            ];
        }

        return [
            'year' => $occurrence->year,
            'month' => $occurrence->month,
            'payroll_period' => $occurrence->period + 3,
            'display_period' => $occurrence->period,
            'canonical_date' => $occurrence->canonicalDate(),
            'label' => $occurrence->label(),
        ];
    }
}
