<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeModel;
use App\Services\Payroll\PayrollBasicSalaryCalculator;
use PHPUnit\Framework\TestCase;

class PayrollBasicSalaryCalculatorTest extends TestCase
{
    private PayrollBasicSalaryCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new PayrollBasicSalaryCalculator();
    }

    public function test_attendance_based_cutoff_uses_dtr_days_instead_of_half_month_salary(): void
    {
        $salary = $this->calculate(EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED, 2.5, 0.0, 1);

        $this->assertSame(1517.50, $salary);
    }

    public function test_attendance_based_whole_month_still_uses_dtr_days(): void
    {
        $salary = $this->calculate(EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED, 2.5, 0.0, 3);

        $this->assertSame(1517.50, $salary);
    }

    public function test_fixed_first_or_second_cutoff_uses_half_month_salary(): void
    {
        $salary = $this->calculate(EmployeeModel::SALARY_BASIS_FIXED, 0.0, 0.0, 1);

        $this->assertSame(6677.0, $salary);
    }

    public function test_fixed_whole_month_cutoff_uses_month_salary(): void
    {
        $salary = $this->calculate(EmployeeModel::SALARY_BASIS_FIXED, 0.0, 0.0, 3);

        $this->assertSame(13354.0, $salary);
    }

    public function test_fixed_custom_coverage_uses_scheduled_days(): void
    {
        $salary = $this->calculate(EmployeeModel::SALARY_BASIS_FIXED, 0.0, 5.0, 1, 'weekly');

        $this->assertSame(3035.0, $salary);
    }

    public function test_fixed_salary_deducts_exactly_one_half_day_for_unpaid_half_leave(): void
    {
        $salary = $this->calculator->calculate(
            salaryBasis: EmployeeModel::SALARY_BASIS_FIXED,
            monthSalary: 13354.0,
            halfSalary: 6677.0,
            dayRate: 607.0,
            attendanceDays: 0.0,
            scheduledDays: 0.0,
            cutoff: 1,
            coverageType: 'cutoff',
            unpaidHalfDays: 0.5,
        );

        $this->assertSame(6373.5, $salary);
    }

    public function test_probationary_outsourced_employee_uses_dtr_days(): void
    {
        $effectiveBasis = EmployeeModel::effectiveSalaryBasis('outsourced', true);

        $salary = $this->calculate($effectiveBasis, 2.5, 0.0, 1);

        $this->assertSame(1517.50, $salary);
    }

    private function calculate(
        string $salaryBasis,
        float $attendanceDays,
        float $scheduledDays,
        int $cutoff,
        string $coverageType = 'cutoff'
    ): float {
        return $this->calculator->calculate(
            salaryBasis: $salaryBasis,
            monthSalary: 13354.0,
            halfSalary: 6677.0,
            dayRate: 607.0,
            attendanceDays: $attendanceDays,
            scheduledDays: $scheduledDays,
            cutoff: $cutoff,
            coverageType: $coverageType
        );
    }
}
