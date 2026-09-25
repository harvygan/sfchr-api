<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\RetentionScheduleCalculator;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RetentionScheduleCalculatorTest extends TestCase
{
    public function test_fixed_schedule_uses_canonical_cutoffs_and_inclusive_end(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->schedule(
            new PayrollCutoff(2026, 8, 2), new PayrollCutoff(2026, 10, 2), 'semi_monthly', 200
        );

        self::assertSame([2, 1, 2, 1, 2], array_column($rows, 'cutoff'));
        self::assertSame([8, 9, 9, 10, 10], array_column($rows, 'month'));
        self::assertSame([200.0, 200.0, 200.0, 200.0, 200.0], array_column($rows, 'amount'));
    }

    public function test_first_only_and_month_end_only_are_distinct_normalized_frequencies(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        self::assertSame('15th of the Month', $calculator->label('monthly_first_cutoff'));
        self::assertSame('30th of the Month', $calculator->label('monthly_month_end'));
        self::assertSame('15th & 30th of the Month', $calculator->label('semi_monthly'));
    }

    public function test_weekly_display_uses_selected_periods_instead_of_every_week(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);

        self::assertSame('Weekly', $calculator->label('weekly'));
        self::assertSame(['2nd Week', '4th Week'], $calculator->selectedPeriodLabels([
            (object) ['payroll_period' => 5],
            (object) ['payroll_period' => 7],
        ], 'weekly', 'weekly'));
        self::assertSame(['15th of the Month', '30th of the Month'], $calculator->selectedPeriodLabels([], 'cutoff', 'semi_monthly'));
    }

    public function test_percentage_schedule_has_no_fixed_target_amount(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->schedule(
            new PayrollCutoff(2026, 8, 1), new PayrollCutoff(2026, 10, 1), 'monthly_first_cutoff'
        );

        self::assertCount(3, $rows);
        self::assertSame([null, null, null], array_column($rows, 'amount'));
    }

    public function test_regular_both_cutoffs_owns_atomic_periods_one_and_two_only(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->schedule(
            new PayrollCutoff(2026, 9, 1),
            new PayrollCutoff(2026, 9, 2),
            'semi_monthly',
            500
        );

        self::assertSame([1, 2], array_column($rows, 'cutoff'));
        self::assertNotContains(3, array_column($rows, 'cutoff'));
        self::assertSame([500.0, 500.0], array_column($rows, 'amount'));
    }

    public function test_fixed_amount_is_applied_to_each_selected_cutoff(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->schedule(
            new PayrollCutoff(2026, 9, 1),
            new PayrollCutoff(2026, 9, 2),
            'semi_monthly',
            501.01
        );

        self::assertSame([501.01, 501.01], array_column($rows, 'amount'));
        self::assertSame(1002.02, array_sum(array_column($rows, 'amount')));
    }

    public function test_regular_single_cutoff_choices_keep_atomic_ownership(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $first = $calculator->schedule(new PayrollCutoff(2026, 9, 1), new PayrollCutoff(2026, 9, 1), 'monthly_first_cutoff', 500);
        $second = $calculator->schedule(new PayrollCutoff(2026, 9, 2), new PayrollCutoff(2026, 9, 2), 'monthly_month_end', 500);

        self::assertSame([1], array_column($first, 'cutoff'));
        self::assertSame([2], array_column($second, 'cutoff'));
        self::assertNotContains(3, array_merge(array_column($first, 'cutoff'), array_column($second, 'cutoff')));
    }

    public function test_weekly_retention_owns_canonical_periods_four_through_eight(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->scheduleWeekly(
            new WeeklyPayrollPeriod(2026, 9, 1),
            new WeeklyPayrollPeriod(2026, 9, 5),
            250
        );

        self::assertSame([4, 5, 6, 7, 8], array_column($rows, 'cutoff'));
        self::assertNotContains(1, array_column($rows, 'cutoff'));
        self::assertNotContains(2, array_column($rows, 'cutoff'));
    }

    public function test_weekly_retention_persists_only_selected_atomic_periods(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->scheduleWeekly(
            new WeeklyPayrollPeriod(2026, 9, 1),
            new WeeklyPayrollPeriod(2026, 9, 5),
            500,
            [2, 4]
        );

        self::assertSame([5, 7], array_column($rows, 'cutoff'));
        self::assertSame([500.0, 500.0], array_column($rows, 'amount'));
        self::assertNotContains(3, array_column($rows, 'cutoff'));
    }

    public function test_weekly_retention_supports_single_and_all_selected_weeks(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $first = $calculator->scheduleWeekly(new WeeklyPayrollPeriod(2026, 9, 1), new WeeklyPayrollPeriod(2026, 9, 5), null, [1]);
        $all = $calculator->scheduleWeekly(new WeeklyPayrollPeriod(2026, 9, 1), new WeeklyPayrollPeriod(2026, 9, 5), null, [1, 2, 3, 4, 5]);

        self::assertSame([4], array_column($first, 'cutoff'));
        self::assertSame([4, 5, 6, 7, 8], array_column($all, 'cutoff'));
    }

    public function test_weekly_retention_rejects_empty_selection(): void
    {
        $this->expectException(ValidationException::class);

        app(RetentionScheduleCalculator::class)->scheduleWeekly(
            new WeeklyPayrollPeriod(2026, 9, 1),
            new WeeklyPayrollPeriod(2026, 9, 5),
            null,
            []
        );
    }

    public function test_boundary_dates_use_the_same_canonical_period_value_objects_as_payroll(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);

        self::assertSame('2026-09-30', $calculator->periodDate(2026, 9, 2, 'cutoff'));
        self::assertSame('2026-09-07', $calculator->periodDate(2026, 9, 4, 'weekly'));
        self::assertSame('2026-09-01', $calculator->periodDate(2026, 9, 3, 'whole_month'));
    }
}
