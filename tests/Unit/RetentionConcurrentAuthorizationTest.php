<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Services\RetentionScheduleCalculator;
use Tests\TestCase;

class RetentionConcurrentAuthorizationTest extends TestCase
{
    public function test_two_authorizations_keep_independent_payroll_frequency_projections(): void
    {
        $calculator = app(RetentionScheduleCalculator::class);
        $semiMonthlyRequest = new EmployeeRetentionRequest([
            'total_amount' => 1000,
            'deduction_amount' => 500,
            'deduction_frequency' => 'semi_monthly',
            'deduction_start_date' => '2026-08-12',
        ]);
        $semiMonthly = new EmployeeRetentionSetting([
            'deduction_amount' => 500,
            'deduction_frequency' => 'semi_monthly',
            'deduction_start_date' => '2026-08-12',
        ]);
        $monthlyRequest = new EmployeeRetentionRequest([
            'total_amount' => 1000,
            'deduction_amount' => 500,
            'deduction_frequency' => 'monthly_month_end',
            'deduction_start_date' => '2026-08-12',
        ]);
        $monthly = new EmployeeRetentionSetting([
            'deduction_amount' => 500,
            'deduction_frequency' => 'monthly_month_end',
            'deduction_start_date' => '2026-08-12',
        ]);

        self::assertTrue($calculator->isDue($semiMonthly, 2026, 8, 1, '2026-08-15'));
        self::assertFalse($calculator->isDue($monthly, 2026, 8, 1, '2026-08-15'));
        self::assertTrue($calculator->isDue($semiMonthly, 2026, 8, 2, '2026-08-31'));
        self::assertTrue($calculator->isDue($monthly, 2026, 8, 2, '2026-08-31'));

        self::assertSame('2026-08-15', $calculator->projected($semiMonthly, $semiMonthlyRequest)[0]['scheduled_date']);
        self::assertSame('2026-08-31', $calculator->projected($semiMonthly, $semiMonthlyRequest)[1]['scheduled_date']);
        self::assertSame('2026-08-31', $calculator->projected($monthly, $monthlyRequest)[0]['scheduled_date']);
        self::assertSame('2026-09-30', $calculator->projected($monthly, $monthlyRequest)[1]['scheduled_date']);
    }
}
