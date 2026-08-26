<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSchedule;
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
            'deduction_method' => 'fixed_amount',
        ]);
        $semiMonthly = new EmployeeRetentionSetting([
            'deduction_amount' => 500,
            'deduction_frequency' => 'semi_monthly',
            'deduction_method' => 'fixed_amount',
        ]);
        $monthlyRequest = new EmployeeRetentionRequest([
            'total_amount' => 1000,
            'deduction_amount' => 500,
            'deduction_frequency' => 'monthly_month_end',
            'deduction_method' => 'fixed_amount',
        ]);
        $monthly = new EmployeeRetentionSetting([
            'deduction_amount' => 500,
            'deduction_frequency' => 'monthly_month_end',
            'deduction_method' => 'fixed_amount',
        ]);
        $semiMonthly->setRelation('schedules', collect([
            new EmployeeRetentionSchedule(['installment_sequence'=>1,'payroll_year'=>2026,'payroll_month'=>8,'payroll_period'=>1,'scheduled_amount'=>500,'status'=>'pending']),
            new EmployeeRetentionSchedule(['installment_sequence'=>2,'payroll_year'=>2026,'payroll_month'=>8,'payroll_period'=>2,'scheduled_amount'=>500,'status'=>'pending']),
        ]));
        $monthly->setRelation('schedules', collect([
            new EmployeeRetentionSchedule(['installment_sequence'=>1,'payroll_year'=>2026,'payroll_month'=>8,'payroll_period'=>2,'scheduled_amount'=>500,'status'=>'pending']),
            new EmployeeRetentionSchedule(['installment_sequence'=>2,'payroll_year'=>2026,'payroll_month'=>9,'payroll_period'=>2,'scheduled_amount'=>500,'status'=>'pending']),
        ]));

        self::assertSame([1, 2], array_column($calculator->projected($semiMonthly, $semiMonthlyRequest), 'cutoff'));
        self::assertSame([2, 2], array_column($calculator->projected($monthly, $monthlyRequest), 'cutoff'));
        self::assertSame([8, 8], array_column($calculator->projected($semiMonthly, $semiMonthlyRequest), 'month'));
        self::assertSame([8, 9], array_column($calculator->projected($monthly, $monthlyRequest), 'month'));
        self::assertSame([500.0, 0.0], array_column($calculator->projected($semiMonthly, $semiMonthlyRequest), 'projected_remaining'));
        self::assertSame([500.0, 0.0], array_column($calculator->projected($monthly, $monthlyRequest), 'projected_remaining'));
    }
}
