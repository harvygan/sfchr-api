<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeModel;

class PayrollBasicSalaryCalculator
{
    public function calculate(
        string $salaryBasis,
        float $monthSalary,
        float $halfSalary,
        float $dayRate,
        float $attendanceDays,
        float $scheduledDays,
        int $cutoff,
        string $coverageType = 'cutoff'
    ): float {
        if ($salaryBasis === EmployeeModel::SALARY_BASIS_FIXED) {
            if ($coverageType !== 'cutoff') {
                return round($scheduledDays * $dayRate, 2);
            }

            if ($cutoff === 3) {
                return round($monthSalary, 2);
            }

            return round($halfSalary > 0 ? $halfSalary : ($monthSalary / 2), 2);
        }

        return round($attendanceDays * $dayRate, 2);
    }
}
