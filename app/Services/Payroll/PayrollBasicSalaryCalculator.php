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
        string $coverageType = 'cutoff',
        float $unpaidHalfDays = 0.0
    ): float {
        if ($salaryBasis === EmployeeModel::SALARY_BASIS_FIXED) {
            if ($coverageType !== 'cutoff') {
                return round(max(0.0, ($scheduledDays - $unpaidHalfDays) * $dayRate), 2);
            }

            if ($cutoff === 3) {
                return round(max(0.0, $monthSalary - ($unpaidHalfDays * $dayRate)), 2);
            }

            return round(max(0.0, ($halfSalary > 0 ? $halfSalary : ($monthSalary / 2)) - ($unpaidHalfDays * $dayRate)), 2);
        }

        return round($attendanceDays * $dayRate, 2);
    }
}
