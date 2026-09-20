<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Support\MoneyCents;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class RetentionScheduleCalculator
{
    public const FREQUENCY_SEMI_MONTHLY = PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY;
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = PayrollDeductionScheduleService::FREQUENCY_MONTHLY_FIRST_CUTOFF;
    public const FREQUENCY_MONTHLY_MONTH_END = PayrollDeductionScheduleService::FREQUENCY_MONTHLY_MONTH_END;
    public const FREQUENCY_WEEKLY = PayrollDeductionScheduleService::FREQUENCY_WEEKLY;

    public function __construct(private readonly PayrollDeductionScheduleService $cutoffs)
    {
    }

    public function normalize(?string $frequency): string
    {
        return $this->cutoffs->normalizeFrequency($frequency);
    }

    public function label(?string $frequency): string
    {
        $frequency = $frequency ?: self::FREQUENCY_SEMI_MONTHLY;

        return $this->normalize($frequency) === self::FREQUENCY_WEEKLY
            ? 'Weekly'
            : $this->cutoffs->label($frequency);
    }

    public function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'whole_month' => '15th & 30th of the Month',
            default => 'Regular Cut-off',
        };
    }

    /**
     * @param iterable<object> $selections
     * @return list<string>
     */
    public function selectedPeriodLabels(iterable $selections, string $coverageType, ?string $frequency = null): array
    {
        $periods = collect($selections)
            ->map(fn ($selection): int => (int) ($selection->payroll_period ?? 0))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        if ($periods->isEmpty()) {
            if (in_array($coverageType, ['weekly', 'whole_month'], true)) {
                return [];
            }

            return match ($this->normalize($frequency ?: self::FREQUENCY_SEMI_MONTHLY)) {
                self::FREQUENCY_MONTHLY_FIRST_CUTOFF => ['15th of the Month'],
                self::FREQUENCY_MONTHLY_MONTH_END => ['30th of the Month'],
                default => ['15th of the Month', '30th of the Month'],
            };
        }

        return $periods
            ->map(function (int $period) use ($coverageType): ?string {
                if ($coverageType === 'weekly') {
                    return match ($period) {
                        4 => '1st Week',
                        5 => '2nd Week',
                        6 => '3rd Week',
                        7 => '4th Week',
                        8 => '5th Week',
                        default => null,
                    };
                }

                return match ($period) {
                    1 => '15th of the Month',
                    2 => '30th of the Month',
                    default => null,
                };
            })
            ->filter()
            ->values()
            ->all();
    }

    public function periodLabel(int $year, int $month, int $period, ?string $coverageType = 'cutoff'): string
    {
        if ($coverageType === 'whole_month') {
            return (new WholeMonthPayrollPeriod($year, $month))->label();
        }
        if ($coverageType === 'weekly') {
            return (new WeeklyPayrollPeriod($year, $month, max(1, $period - 3)))->label();
        }

        return (new PayrollCutoff($year, $month, $period))->label();
    }

    public function isDue(EmployeeRetentionSetting $setting, int $year, int $month, int $period, ?string $coverageTo = null, ?string $coverageType = 'cutoff'): bool
    {
        $periods = ($coverageType === 'weekly' && $period >= 1 && $period <= 5)
            ? [$period + 3]
            : ($coverageType === 'whole_month' && $period === 3 ? [3]
            : ($coverageType === 'cutoff' && $period === 3 ? [1, 2] : [$period]));

        $query = $setting->schedules()
            ->where('payroll_year', $year)
            ->where('payroll_month', $month)
            ->whereIn('payroll_period', $periods)
            ->whereIn('status', ['pending', 'reversed']);
        if (Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type')) {
            $query->where(function ($scope) use ($coverageType) {
                $scope->where('payroll_coverage_type', $coverageType);
                if ($coverageType === 'cutoff') {
                    $scope->orWhereNull('payroll_coverage_type');
                }
            });
        }

        return $query->exists();
    }

    public function schedule(PayrollCutoff $start, PayrollCutoff $end, string $frequency, ?float $fixedAmount = null): array
    {
        $cutoffs = collect($this->cutoffs->enumerate($start, $end, $frequency))->values();
        $monthlyCounts = $cutoffs
            ->groupBy(fn (PayrollCutoff $cutoff): string => sprintf('%04d-%02d', $cutoff->year, $cutoff->month))
            ->map(fn ($rows): int => $rows->count());
        $monthlyPositions = [];
        $fixedCents = $fixedAmount === null
            ? null
            : MoneyCents::fromDecimal(number_format($fixedAmount, 2, '.', ''));

        return $cutoffs->map(function (PayrollCutoff $cutoff, int $index) use ($frequency, $monthlyCounts, &$monthlyPositions, $fixedCents): array {
            $amount = null;
            if ($fixedCents !== null) {
                $monthKey = sprintf('%04d-%02d', $cutoff->year, $cutoff->month);
                $monthlyPositions[$monthKey] = ($monthlyPositions[$monthKey] ?? 0) + 1;
                $count = (int) $monthlyCounts->get($monthKey, 1);
                $baseCents = $frequency === self::FREQUENCY_SEMI_MONTHLY
                    ? intdiv($fixedCents, $count)
                    : $fixedCents;
                $amountCents = $frequency === self::FREQUENCY_SEMI_MONTHLY && $monthlyPositions[$monthKey] === $count
                    ? $fixedCents - ($baseCents * ($count - 1))
                    : $baseCents;
                $amount = (float) MoneyCents::toDecimal($amountCents);
            }

            return array_merge($cutoff->toArray(), [
                'installment' => $index + 1,
                'amount' => $amount,
                'status' => 'projected',
            ]);
        })->all();
    }

    /** @return list<array<string, mixed>> */
    public function scheduleWholeMonth(WholeMonthPayrollPeriod $start, WholeMonthPayrollPeriod $end, ?float $fixedAmount = null): array
    {
        if ($end->compare($start) < 0) {
            throw ValidationException::withMessages(['end_pay_period' => 'The End Month must be on or after the Whole Month start.']);
        }

        $rows = [];
        for ($cursor = $start; $cursor->compare($end) <= 0; $cursor = $cursor->next()) {
            $rows[] = [
                'year' => $cursor->year,
                'month' => $cursor->month,
                'period' => 3,
                'cutoff' => 3,
                'label' => $cursor->label(),
                'installment' => count($rows) + 1,
                'amount' => $fixedAmount === null ? null : round($fixedAmount, 2),
                'status' => 'projected',
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function scheduleWeekly(
        WeeklyPayrollPeriod $start,
        WeeklyPayrollPeriod $end,
        ?float $fixedAmount = null,
        ?array $selectedWeeks = null
    ): array
    {
        $selectedWeeks = $selectedWeeks === null
            ? [1, 2, 3, 4, 5]
            : array_values(array_filter(
                array_unique(array_map('intval', $selectedWeeks)),
                fn (int $week): bool => $week >= 1 && $week <= 5
            ));
        sort($selectedWeeks);
        if ($selectedWeeks === []) {
            throw ValidationException::withMessages([
                'weekly_periods' => 'Select at least one weekly deduction period.',
            ]);
        }

        return collect($this->cutoffs->enumerateWeekly($start, $end))
            ->filter(fn (WeeklyPayrollPeriod $period): bool => in_array($period->period, $selectedWeeks, true))
            ->values()
            ->map(fn (WeeklyPayrollPeriod $period, int $index) => [
                'year' => $period->year,
                'month' => $period->month,
                // Retention owns canonical weekly periods 4 through 8.
                'period' => $period->period + 3,
                'cutoff' => $period->period + 3,
                'label' => $period->label(),
                'installment' => $index + 1,
                'amount' => $fixedAmount === null ? null : round($fixedAmount, 2),
                'status' => 'projected',
            ])
            ->all();
    }

    public function projected(EmployeeRetentionSetting $setting, ?EmployeeRetentionRequest $request = null, int $limit = 120): array
    {
        $remaining = ($setting->deduction_method ?: $setting->deduction_type) === EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? null
            : round((float) ($request?->total_amount ?? 0), 2);

        $rows = $setting->relationLoaded('schedules')
            ? $setting->schedules->sortBy('installment_sequence')->take($limit)
            : $setting->schedules()->orderBy('installment_sequence')->limit($limit)->get();

        return $rows
            ->map(function ($row) use ($setting, &$remaining): array {
                $coverageType = (string) ($row->payroll_coverage_type ?: 'cutoff');
                $period = (int) $row->payroll_period;
                $cutoff = in_array($coverageType, ['weekly', 'whole_month'], true)
                    ? null
                    : new PayrollCutoff((int) $row->payroll_year, (int) $row->payroll_month, $period);
                $wholeMonth = $coverageType === 'whole_month'
                    ? new WholeMonthPayrollPeriod((int) $row->payroll_year, (int) $row->payroll_month)
                    : null;
                $weekly = $coverageType === 'weekly'
                    ? new WeeklyPayrollPeriod((int) $row->payroll_year, (int) $row->payroll_month, $period - 3)
                    : null;
                if ($remaining !== null) {
                    $remaining = (float) max(0, round($remaining - (float) $row->scheduled_amount, 2));
                }

                return [
                'schedule_id' => $row->id === null ? null : (int) $row->id,
                'installment' => (int) $row->installment_sequence,
                'year' => (int) $row->payroll_year,
                'month' => (int) $row->payroll_month,
                'cutoff' => (int) $row->payroll_period,
                'scheduled_date' => $wholeMonth?->label() ?? $cutoff?->label() ?? $weekly?->label(),
                'payroll_cutoff' => $cutoff
                    ? ($cutoff->cutoff === 1 ? '15th Cut-off' : '30th Cut-off')
                    : ($wholeMonth ? '15th & 30th of the Month' : $weekly?->label()),
                'amount' => $row->scheduled_amount === null ? null : (float) $row->scheduled_amount,
                'deduction_method' => $setting->deduction_method ?: $setting->deduction_type,
                'deduction_percentage' => $setting->deduction_percentage === null ? null : (float) $setting->deduction_percentage,
                'projected_remaining' => $remaining,
                'status' => (string) $row->status,
                ];
            })->all();
    }
}
