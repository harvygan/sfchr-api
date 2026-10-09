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

    public const MAX_NEW_TERM_MONTHS = 12;

    public const NO_ELIGIBLE_TERM_MESSAGE = 'No eligible payroll period remains for this Cash Advance within the current year.';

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

    public function validateTerm(mixed $termMonths, ?int $maximumTermMonths = null): int
    {
        $termMonths = (int) $termMonths;
        $maximumTermMonths = $maximumTermMonths === null
            ? self::MAX_NEW_TERM_MONTHS
            : min(self::MAX_NEW_TERM_MONTHS, max(1, $maximumTermMonths));

        if ($termMonths < 1 || $termMonths > $maximumTermMonths) {
            throw ValidationException::withMessages([
                'payable_term_months' => sprintf(
                    'Payable Term must be between 1 and %d month%s for the remaining eligible payroll months of the current year.',
                    $maximumTermMonths,
                    $maximumTermMonths === 1 ? '' : 's',
                ),
            ]);
        }

        return $termMonths;
    }

    /**
     * Return the server-authoritative term choices for a new Cash Advance.
     *
     * The first period is resolved through the existing payroll release-aware
     * schedule service. The resulting term is a calendar-month window ending
     * in December of the filing year, never a count of payroll deductions.
     *
     * @return array<string, mixed>
     */
    public function payableTermOptions(
        int $employeeId,
        string $coverageType,
        array $selectedPeriods,
        CarbonInterface|string|null $asOf = null,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod|null $manualStart = null,
    ): array {
        $coverageType = $this->normalizeCoverageType($coverageType);
        $selectedPeriods = $this->normalizeSelections($coverageType, canonicalPeriods: $selectedPeriods);
        $context = $this->termContext($employeeId, $coverageType, $selectedPeriods, $asOf, $manualStart);

        if ($context['start'] === null) {
            return [
                'available' => false,
                'first_eligible_period' => null,
                'first_usable_month' => null,
                'maximum_term_months' => null,
                'options' => [],
                'coverage_type' => $coverageType,
                'selected_periods' => $selectedPeriods,
                'message' => self::NO_ELIGIBLE_TERM_MESSAGE,
            ];
        }

        /** @var PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $start */
        $start = $context['start'];
        $maximum = min(self::MAX_NEW_TERM_MONTHS, 13 - $start->month);

        return [
            'available' => true,
            'first_eligible_period' => $this->occurrenceArray($start),
            'first_usable_month' => $start->month,
            'maximum_term_months' => $maximum,
            'options' => range(1, $maximum),
            'coverage_type' => $coverageType,
            'selected_periods' => $selectedPeriods,
            'message' => null,
        ];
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
        bool $allowHistoricalTerm = false,
        ?int $maximumTermMonths = null,
    ): array {
        if ($approvedAmount <= 0) {
            throw ValidationException::withMessages([
                'approved_amount' => 'Approved Amount must be greater than zero.',
            ]);
        }

        $coverageType = $this->normalizeCoverageType($coverageType);
        $selectedPeriods = $this->normalizeSelections($coverageType, canonicalPeriods: $selectedPeriods);
        $frequency = $this->frequencyFor($coverageType, $selectedPeriods);

        $context = $this->termContext($employeeId, $coverageType, $selectedPeriods, $asOf, $manualStart, $allowHistoricalTerm);
        if ($context['start'] === null) {
            throw ValidationException::withMessages([
                'payable_term_months' => self::NO_ELIGIBLE_TERM_MESSAGE,
            ]);
        }

        /** @var PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $resolvedStart */
        $resolvedStart = $context['start'];
        $termMonths = $maximumTermMonths !== null
            ? $this->validateTermRange($termMonths, $maximumTermMonths)
            : ($allowHistoricalTerm
                ? $this->validateHistoricalTerm($termMonths)
                : $this->validateTerm($termMonths, $context['maximum_term_months']));

        if ($coverageType === 'whole_month') {
            $start = $resolvedStart;
            $occurrences = [];
            $cursor = $start;
            for ($index = 0; $index < $termMonths; $index++, $cursor = $cursor->next()) {
                $occurrences[] = $cursor;
            }
        } elseif ($coverageType === 'weekly') {
            /** @var WeeklyPayrollPeriod $start */
            $start = $resolvedStart;
            $occurrences = $this->weeklyOccurrencesWithinTerm($employeeId, $start, $selectedPeriods, $termMonths);
        } else {
            /** @var PayrollCutoff $start */
            $start = $resolvedStart;
            $occurrences = $this->regularOccurrencesWithinTerm($employeeId, $start, $selectedPeriods, $termMonths);
        }

        if ($occurrences === []) {
            throw ValidationException::withMessages([
                'payable_term_months' => 'No eligible payroll period exists within the selected term.',
            ]);
        }

        if (! $allowHistoricalTerm) {
            $this->assertScheduleWithinYear($occurrences, $resolvedStart->year);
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

    /**
     * @return array{start: PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod|null, maximum_term_months: int|null}
     */
    private function termContext(
        int $employeeId,
        string $coverageType,
        array $selectedPeriods,
        CarbonInterface|string|null $asOf,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod|null $manualStart,
        bool $allowHistoricalTerm = false,
    ): array {
        $asOfDate = $this->asOfDate($asOf);
        $frequency = $this->frequencyFor($coverageType, $selectedPeriods);

        if ($coverageType === 'whole_month') {
            $start = $this->payrollScheduleService->resolveNextAvailableWholeMonthForEmployee($employeeId, $asOfDate);
        } elseif ($coverageType === 'weekly') {
            $notBefore = $manualStart instanceof WeeklyPayrollPeriod ? $manualStart : null;
            $weeks = array_map(static fn (int $period): int => $period - 3, $selectedPeriods);
            $start = $this->payrollScheduleService->resolveNextAvailableWeeklyForEmployee(
                $employeeId,
                $asOfDate,
                $notBefore,
                $weeks,
            );
        } else {
            $notBefore = $manualStart instanceof PayrollCutoff ? $manualStart : null;
            $start = $this->payrollScheduleService->resolveNextAvailableForEmployee(
                $employeeId,
                $frequency,
                $asOfDate,
                $notBefore,
            );
        }

        if (! $allowHistoricalTerm && ($start->year !== $asOfDate->year || $start->month > 12)) {
            return ['start' => null, 'maximum_term_months' => null];
        }

        return [
            'start' => $start,
            'maximum_term_months' => $allowHistoricalTerm
                ? null
                : min(self::MAX_NEW_TERM_MONTHS, 13 - $start->month),
        ];
    }

    private function asOfDate(CarbonInterface|string|null $asOf): CarbonImmutable
    {
        if ($asOf instanceof CarbonInterface) {
            return CarbonImmutable::instance($asOf)->setTimezone(self::TIMEZONE);
        }

        return $asOf !== null && trim((string) $asOf) !== ''
            ? CarbonImmutable::parse((string) $asOf, self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE);
    }

    public function validateHistoricalTerm(mixed $termMonths): int
    {
        $termMonths = (int) $termMonths;
        if ($termMonths < 1 || $termMonths > 24) {
            throw ValidationException::withMessages([
                'payable_term_months' => 'Payable Term must be between 1 and 24 months.',
            ]);
        }

        return $termMonths;
    }

    private function validateTermRange(mixed $termMonths, int $maximumTermMonths): int
    {
        $termMonths = (int) $termMonths;
        if ($termMonths < 1 || $termMonths > max(1, $maximumTermMonths)) {
            throw ValidationException::withMessages([
                'approved_term_months' => sprintf('Repayment term must be between 1 and %d months.', max(1, $maximumTermMonths)),
            ]);
        }
        return $termMonths;
    }

    /** @param list<PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod> $occurrences */
    private function assertScheduleWithinYear(array $occurrences, int $year): void
    {
        foreach ($occurrences as $occurrence) {
            if ($occurrence->year !== $year || $occurrence->month > 12) {
                throw ValidationException::withMessages([
                    'payable_term_months' => 'The Cash Advance schedule must finish within the same calendar year.',
                ]);
            }
        }
    }

    /** @return list<PayrollCutoff> */
    private function regularOccurrencesWithinTerm(int $employeeId, PayrollCutoff $start, array $selectedPeriods, int $termMonths): array
    {
        $boundary = $this->boundary($start->canonicalDate(), $termMonths);
        $occurrences = [];

        for ($cursor = $start; $cursor->canonicalDate() < $boundary; $cursor = $cursor->next()) {
            if (in_array($cursor->cutoff, $selectedPeriods, true)
                && ! $this->payrollScheduleService->isReleasedForEmployee($employeeId, $cursor)) {
                $occurrences[] = $cursor;
            }
        }

        return $occurrences;
    }

    /** @return list<WeeklyPayrollPeriod> */
    private function weeklyOccurrencesWithinTerm(int $employeeId, WeeklyPayrollPeriod $start, array $selectedPeriods, int $termMonths): array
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

            if ($cursorDate !== null
                && in_array($cursor->period, $selectedWeeks, true)
                && ! $this->payrollScheduleService->isReleasedForEmployee(
                    $employeeId,
                    $cursor->period,
                    'weekly',
                    $cursor->year,
                    $cursor->month,
                )) {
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
