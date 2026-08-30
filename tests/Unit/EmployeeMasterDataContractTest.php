<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class EmployeeMasterDataContractTest extends TestCase
{
    public function test_employee_and_username_forms_use_authoritative_master_data_sources(): void
    {
        $employeeController = file_get_contents(app_path('Http/Controllers/Pages/Setup/EmployeeController.php'));
        $departmentController = file_get_contents(app_path('Http/Controllers/Pages/Setup/DepartmentController.php'));
        $employeeJs = file_get_contents(public_path('js/setup/employee.js'));
        $usernameController = file_get_contents(app_path('Http/Controllers/Pages/Setup/UsernameController.php'));
        $usernameBlade = file_get_contents(resource_path('views/pages/setup/username/index.blade.php'));
        $usernameJs = file_get_contents(public_path('js/setup/username.js'));

        self::assertStringContainsString("PositionModel::orderBy('title')->get()", $employeeController);
        self::assertStringContainsString("EmployeeRemarkModel::orderBy('title')->get()", $employeeController);
        self::assertStringContainsString("TaxTableNameModel::orderBy('taxtitle')->get()", $employeeController);
        self::assertStringContainsString("DepartmentModel::with(['head'])->get()", $departmentController);
        self::assertStringNotContainsString("'departmentHead'", $departmentController);
        self::assertStringNotContainsString("'substituteHead'", $departmentController);
        self::assertStringContainsString('EMPLOYEE_ROUTES.loadBranch', $employeeJs);
        self::assertStringContainsString('EMPLOYEE_ROUTES.loadDepartment', $employeeJs);
        self::assertStringNotContainsString("localStorage.getItem('branches')", $employeeJs);
        self::assertStringNotContainsString("localStorage.getItem('departments')", $employeeJs);

        self::assertStringContainsString("Rule::exists('emposition', 'id')", $usernameController);
        self::assertStringContainsString("PositionModel::query()->orderBy('title')->get(['id', 'title'])", $usernameController);
        self::assertStringContainsString('name="position_id"', $usernameBlade);
        self::assertStringNotContainsString('name="position"', $usernameBlade);
        self::assertStringContainsString('USER_POSITIONS', $usernameJs);
        self::assertStringContainsString('u_position_id', $usernameJs);
    }
}
