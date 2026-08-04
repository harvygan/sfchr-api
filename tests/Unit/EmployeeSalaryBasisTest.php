<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmployeeSalaryBasisTest extends TestCase
{
    #[DataProvider('employeeTypes')]
    public function test_employee_type_determines_salary_basis(?string $employeeType, string $expected): void
    {
        $this->assertSame($expected, EmployeeModel::salaryBasisForEmployeeType($employeeType));
    }

    public static function employeeTypes(): array
    {
        return [
            'regular' => ['regular', EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED],
            'non-regularized' => ['non_regularized', EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED],
            'outsourced' => ['outsourced', EmployeeModel::SALARY_BASIS_FIXED],
            'key personnel' => ['key_personnel', EmployeeModel::SALARY_BASIS_FIXED],
            'legacy empty value' => [null, EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED],
        ];
    }
}
