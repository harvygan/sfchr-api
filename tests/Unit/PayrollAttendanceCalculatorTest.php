<?php

namespace Tests\Unit;

use App\Services\Payroll\PayrollAttendanceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayrollAttendanceCalculatorTest extends TestCase
{
    #[DataProvider('halfDayCases')]
    public function test_it_classifies_worked_and_absent_half_days(int $late, int $undertime, bool $expected): void
    {
        $calculator = new PayrollAttendanceCalculator();

        $this->assertSame($expected, $calculator->halfDayWasWorked($late, $undertime));
    }

    public static function halfDayCases(): array
    {
        return [
            'complete half day' => [0, 0, true],
            'late but worked' => [30, 0, true],
            'undertime but worked' => [0, 90, true],
            'legacy missing half-day marker' => [120, 120, false],
            'fully missing punch marker' => [240, 0, false],
            'more than a half day missing' => [180, 120, false],
        ];
    }

    public function test_it_counts_one_worked_half_and_one_missing_half_as_half_a_day(): void
    {
        $calculator = new PayrollAttendanceCalculator();
        $rows = [
            (object) [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 120,
                'nlateoutpm' => 120,
            ],
        ];

        $this->assertSame(0.5, $calculator->daysWorked($rows));
    }

    public function test_per_day_benefits_can_ignore_or_promote_a_worked_half_day(): void
    {
        $calculator = new PayrollAttendanceCalculator();
        $rows = [
            (object) [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 120,
                'nlateoutpm' => 120,
            ],
        ];

        $this->assertSame(0.5, $calculator->daysWorked($rows, 'half'));
        $this->assertSame(0.0, $calculator->daysWorked($rows, 'exclude'));
        $this->assertSame(1.0, $calculator->daysWorked($rows, 'whole'));
    }
}
