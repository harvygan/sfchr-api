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
        float $unpaidHalfDays = 0.0,
        float $unpaidLeaveDays = 0.0
    ): float {
        $unpaidDays = max(0.0, $unpaidHalfDays) + max(0.0, $unpaidLeaveDays);

        if ($salaryBasis === EmployeeModel::SALARY_BASIS_FIXED) {
            if ($coverageType !== 'cutoff') {
                return round(max(0.0, ($scheduledDays - $unpaidDays) * $dayRate), 2);
            }

            if ($cutoff === 3) {
                return round(max(0.0, $monthSalary - ($unpaidDays * $dayRate)), 2);
            }

            return round(max(0.0, ($halfSalary > 0 ? $halfSalary : ($monthSalary / 2)) - ($unpaidDays * $dayRate)), 2);
        }

        return round($attendanceDays * $dayRate, 2);
    }
}
