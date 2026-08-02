<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Services\RetentionScheduleCalculator;
use Carbon\Carbon;
use Tests\TestCase;

class RetentionScheduleCalculatorTest extends TestCase
{
    public function test_semi_monthly_uses_both_payroll_cutoffs_after_start_date(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $setting = new EmployeeRetentionSetting(['deduction_frequency' => 'semi_monthly', 'deduction_start_date' => '2026-08-12']);

        self::assertTrue($calculator->isDue($setting, 2026, 8, 1, '2026-08-15'));
        self::assertTrue($calculator->isDue($setting, 2026, 8, 2, '2026-08-31'));
        self::assertFalse($calculator->isDue($setting, 2026, 8, 1, '2026-08-10'));
    }

    public function test_monthly_is_not_due_on_first_payroll_and_uses_real_month_end(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $setting = new EmployeeRetentionSetting(['deduction_frequency' => 'monthly_month_end', 'deduction_start_date' => '2026-08-12']);

        self::assertFalse($calculator->isDue($setting, 2026, 8, 1, '2026-08-15'));
        self::assertTrue($calculator->isDue($setting, 2026, 8, 2, '2026-08-31'));
        self::assertTrue($calculator->isDue($setting, 2028, 2, 2, '2028-02-29'));
    }

    public function test_projection_has_separate_cutoff_dates_and_caps_final_amount(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $request = new EmployeeRetentionRequest([
            'total_amount' => 5200,
            'deduction_amount' => 500,
            'deduction_frequency' => 'semi_monthly',
            'deduction_start_date' => '2026-08-12',
        ]);
        $setting = new EmployeeRetentionSetting([
            'deduction_amount' => 500,
            'deduction_frequency' => 'semi_monthly',
            'deduction_start_date' => '2026-08-12',
        ]);

        $rows = $calculator->projected($setting, $request);

        self::assertSame('2026-08-15', $rows[0]['scheduled_date']);
        self::assertSame('2026-08-31', $rows[1]['scheduled_date']);
        self::assertSame(200.0, $rows[count($rows) - 1]['amount']);
        self::assertSame(0.0, $rows[count($rows) - 1]['projected_remaining']);
    }
}
