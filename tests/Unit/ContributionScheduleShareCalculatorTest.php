<?php

namespace Tests\Unit;

use App\Services\Payroll\ContributionScheduleShareCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContributionScheduleShareCalculatorTest extends TestCase
{
    #[DataProvider('shareCases')]
    public function test_it_applies_employee_and_employer_schedule_rates_independently(
        float $employeeAmount,
        float $employerAmount,
        int $employeePercent,
        int $employerPercent,
        array $expected
    ): void {
        $calculator = new ContributionScheduleShareCalculator();

        $this->assertSame(
            $expected,
            $calculator->allocate($employeeAmount, $employerAmount, $employeePercent, $employerPercent)
        );
    }

    public static function shareCases(): array
    {
        return [
            'full contribution' => [650.0, 1310.0, 100, 100, [650.0, 1310.0]],
            'split equally' => [650.0, 1310.0, 50, 50, [325.0, 655.0]],
            'employee only' => [650.0, 1310.0, 100, 0, [650.0, 0.0]],
            'unsupported percentages are safe' => [650.0, 1310.0, 25, 75, [0.0, 0.0]],
        ];
    }
}
