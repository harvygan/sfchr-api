<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\PayrollSalaryGenerationService;
use App\Services\CashAdvanceScheduleCalculator;
use App\Services\PayrollDeductionScheduleService;
use App\ValueObjects\WeeklyPayrollPeriod;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class PayrollWeeklyPeriodTest extends TestCase
{
    public function test_weekly_post_periods_resolve_to_the_expected_calendar_ranges(): void
    {
        $service = (new ReflectionClass(PayrollSalaryGenerationService::class))
            ->newInstanceWithoutConstructor();

        self::assertSame(
            ['2026-08-01', '2026-08-07'],
            $service->resolveRange(8, 2026, 1, null, null, 'weekly')
        );
        self::assertSame(
            ['2026-08-08', '2026-08-14'],
            $service->resolveRange(8, 2026, 2, null, null, 'weekly')
        );
        self::assertSame(
            ['2026-08-15', '2026-08-21'],
            $service->resolveRange(8, 2026, 3, null, null, 'weekly')
        );
        self::assertSame(
            ['2026-08-22', '2026-08-28'],
            $service->resolveRange(8, 2026, 4, null, null, 'weekly')
        );
        self::assertSame(
            ['2026-08-29', '2026-08-31'],
            $service->resolveRange(8, 2026, 5, null, null, 'weekly')
        );
    }

    public function test_regular_cutoff_ranges_remain_unchanged(): void
    {
        $service = (new ReflectionClass(PayrollSalaryGenerationService::class))
            ->newInstanceWithoutConstructor();

        self::assertSame(
            ['2026-08-01', '2026-08-15'],
            $service->resolveRange(8, 2026, 1)
        );
        self::assertSame(
            ['2026-08-16', '2026-08-31'],
            $service->resolveRange(8, 2026, 2)
        );
        self::assertSame(
            ['2026-08-01', '2026-08-31'],
            $service->resolveRange(8, 2026, 3)
        );
    }

    public function test_weekly_schedule_periods_advance_and_enumerate_separately_from_regular_cutoffs(): void
    {
        $service = new PayrollDeductionScheduleService();
        $start = $service->weeklyFilingWindowCandidate('2026-09-16');
        $end = new WeeklyPayrollPeriod(2026, 10, 2);
        $rows = $service->enumerateWeekly($start, $end);

        self::assertSame('2026-09-3', $start->key());
        self::assertSame('2026-09-3', $rows[0]->key());
        self::assertSame('2026-10-2', $rows[array_key_last($rows)]->key());
        self::assertSame(5, count($rows));
        self::assertSame('September 2026 — 3rd Week', $start->label());
    }

    public function test_cash_advance_weekly_projected_dates_follow_the_same_week_boundaries(): void
    {
        $dates = (new CashAdvanceScheduleCalculator())->payrollDates('2026-09-16', 'weekly', 3);

        self::assertSame(['2026-09-21', '2026-09-28', '2026-09-30'], array_map(
            static fn ($date): string => $date->toDateString(),
            $dates
        ));
    }
}
