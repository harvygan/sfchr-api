<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CashAdvanceScheduleCalculator;
use Tests\TestCase;

class CashAdvanceScheduleCalculatorTest extends TestCase
{
    public function test_every_payroll_schedule_uses_first_and_month_end_cutoffs(): void
    {
        $dates = (new CashAdvanceScheduleCalculator())->dates('2026-08-12', 15, 4);
        $this->assertSame(['2026-08-15', '2026-08-31', '2026-09-15', '2026-09-30'], array_map(fn ($date) => $date->toDateString(), $dates));
    }

    public function test_monthly_schedule_uses_month_end_only(): void
    {
        $dates = (new CashAdvanceScheduleCalculator())->dates('2026-08-12', 30, 4);
        $this->assertSame(['2026-08-31', '2026-09-30', '2026-10-31', '2026-11-30'], array_map(fn ($date) => $date->toDateString(), $dates));
    }

    public function test_start_date_threshold_and_leap_year_month_end_are_safe(): void
    {
        $calculator = new CashAdvanceScheduleCalculator();
        $this->assertSame(['2026-08-31', '2026-09-15', '2026-09-30'], array_map(fn ($date) => $date->toDateString(), $calculator->dates('2026-08-20', 15, 3)));
        $this->assertSame(['2028-02-29', '2028-03-31'], array_map(fn ($date) => $date->toDateString(), $calculator->dates('2028-02-01', 30, 2)));
    }

    public function test_frequency_eligibility_distinguishes_monthly_first_cutoff(): void
    {
        $calculator = new CashAdvanceScheduleCalculator();
        $this->assertTrue($calculator->isEligiblePayroll(CashAdvanceScheduleCalculator::FREQUENCY_SEMI_MONTHLY, 1));
        $this->assertTrue($calculator->isEligiblePayroll(CashAdvanceScheduleCalculator::FREQUENCY_SEMI_MONTHLY, 2));
        $this->assertFalse($calculator->isEligiblePayroll(CashAdvanceScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END, 1));
        $this->assertTrue($calculator->isEligiblePayroll(CashAdvanceScheduleCalculator::FREQUENCY_MONTHLY_MONTH_END, 2));
    }
}
