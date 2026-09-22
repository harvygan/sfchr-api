<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ManualPayrollStartPeriodResolver;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ManualPayrollStartPeriodResolverTest extends TestCase
{
    public function test_manual_month_and_cutoff_resolve_to_regular_payroll_cutoff(): void
    {
        $period = (new ManualPayrollStartPeriodResolver())->resolve('cutoff', '2025-02', 2);

        self::assertInstanceOf(PayrollCutoff::class, $period);
        self::assertSame([2025, 2, 2], [$period->year, $period->month, $period->cutoff]);
    }

    public function test_manual_weekly_start_uses_display_week_number(): void
    {
        $period = (new ManualPayrollStartPeriodResolver())->resolve('weekly', '2025-02', 3);

        self::assertInstanceOf(WeeklyPayrollPeriod::class, $period);
        self::assertSame([2025, 2, 3], [$period->year, $period->month, $period->period]);
    }

    public function test_manual_start_must_be_one_of_selected_periods(): void
    {
        $resolver = new ManualPayrollStartPeriodResolver();
        $period = $resolver->resolve('cutoff', '2025-02', 2);

        $this->expectException(ValidationException::class);
        $resolver->assertSelected('cutoff', $period, [1]);
    }

    public function test_whole_month_does_not_require_an_atomic_cutoff(): void
    {
        $period = (new ManualPayrollStartPeriodResolver())->resolve('whole_month', '2025-02');

        self::assertInstanceOf(WholeMonthPayrollPeriod::class, $period);
        self::assertSame([2025, 2], [$period->year, $period->month]);
    }
}
