<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\PayrollSalaryGenerationService;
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
}
