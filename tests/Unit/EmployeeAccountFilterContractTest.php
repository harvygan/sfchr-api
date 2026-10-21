<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeModel;
use PHPUnit\Framework\TestCase;

final class EmployeeAccountFilterContractTest extends TestCase
{
    public function test_employee_account_group_contract_is_centralized_and_optional(): void
    {
        self::assertSame(['CYN', 'LPG', 'OXYGEN', 'BILLING'], EmployeeModel::ACCOUNT_GROUPS);

        $migration = $this->source('database/migrations/2026_10_21_000001_add_account_group_to_employee_table.php');
        self::assertStringContainsString("Schema::hasColumn('employee', 'account_group')", $migration);
        self::assertStringContainsString("\$table->string('account_group', 20)", $migration);
        self::assertStringContainsString("->nullable()", $migration);
        self::assertStringContainsString("->index('employee_account_group_idx')", $migration);
    }

    public function test_employee_form_saves_and_restores_the_optional_classification(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Setup/EmployeeController.php');
        $model = $this->source('app/Models/EmployeeModel.php');
        $view = $this->source('resources/views/pages/setup/employee/employee_tab/employee_information.blade.php');
        $script = $this->source('public/js/setup/employee.js');

        self::assertStringContainsString("'account_group' => ['nullable'", $controller);
        self::assertStringContainsString("'account_group' => \$accountGroup", $controller);
        self::assertStringContainsString("'account_group',", $controller);
        self::assertStringContainsString("'account_group',", $model);
        self::assertStringContainsString('name="account_group"', $view);
        self::assertStringContainsString("select[name=\"account_group\"]", $script);
        self::assertStringContainsString("account_group\"]').val('')", $script);
        self::assertStringContainsString("account_group\"]').val(String(emp.account_group", $script);
    }

    public function test_account_scope_is_server_side_on_all_requested_payroll_workflows(): void
    {
        $payrollSheet = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSheetController.php');
        $salaryController = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSalaryController.php');
        $salaryService = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');
        $compliance = $this->source('app/Http/Controllers/Pages/Report/PayrollComplianceExportController.php');

        foreach ([$payrollSheet, $salaryController] as $source) {
            self::assertStringContainsString("Rule::exists('account_groups', 'code')", $source);
            self::assertStringContainsString("'account_group'", $source);
        }

        self::assertStringContainsString("Rule::exists('account_groups', 'code')", $compliance);
        self::assertStringContainsString("'account_group'", $compliance);

        self::assertStringContainsString("where('e.account_group', \$filters['account_group'])", $payrollSheet);
        self::assertStringContainsString("where('e.account_group', \$accountGroup)", $salaryService);
        self::assertStringContainsString("where('e.account_group', \$value)", $compliance);
        self::assertStringContainsString('?string $accountGroup = null', $salaryService);
    }

    public function test_all_three_page_payloads_carry_the_account_filter_and_saved_state(): void
    {
        $payrollSheetJs = $this->source('public/js/transaction/payroll/payroll_sheet.js');
        $salaryJs = $this->source('public/js/transaction/payroll/salary.js');
        $complianceJs = $this->source('public/js/report/payroll_compliance_export.js');

        self::assertStringContainsString('account_group:', $payrollSheetJs);
        self::assertStringContainsString("'#psAccountGroup': saved.account_group", $payrollSheetJs);
        self::assertStringContainsString('account_group:', $salaryJs);
        self::assertStringContainsString("'#payAccountGroup': saved.account_group", $salaryJs);
        self::assertStringContainsString("setSelectValue('#genPayAccountGroup'", $salaryJs);
        self::assertStringContainsString('account_group:', $complianceJs);
        self::assertStringContainsString("'#pcAccountGroup': saved.account_group", $complianceJs);
        self::assertStringContainsString("account_group: $('#pcAccountGroup').val()", $complianceJs);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
