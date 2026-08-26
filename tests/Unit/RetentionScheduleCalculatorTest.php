<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\RetentionScheduleCalculator;
use App\ValueObjects\PayrollCutoff;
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
        self::assertSame('Every 15th Cutoff Only', $calculator->label('monthly_first_cutoff'));
        self::assertSame('Every 30th Cutoff Only', $calculator->label('monthly_month_end'));
        self::assertSame('Every 15th and 30th Cutoff', $calculator->label('semi_monthly'));
    }

    public function test_percentage_schedule_has_no_fixed_target_amount(): void
    {
        $rows = app(RetentionScheduleCalculator::class)->schedule(
            new PayrollCutoff(2026, 8, 1), new PayrollCutoff(2026, 10, 1), 'monthly_first_cutoff'
        );

        self::assertCount(3, $rows);
        self::assertSame([null, null, null], array_column($rows, 'amount'));
    }
}
