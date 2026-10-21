<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AccountSetupAndBranchFilterContractTest extends TestCase
{
    public function test_account_master_and_seeded_defaults_are_additive(): void
    {
        $migration = $this->source('database/migrations/2026_10_21_000002_create_account_groups_table.php');
        $model = $this->source('app/Models/AccountGroup.php');
        $controller = $this->source('app/Http/Controllers/Pages/Setup/AccountController.php');
        $view = $this->source('resources/views/pages/setup/account/index.blade.php');
        $script = $this->source('public/js/setup/account.js');

        self::assertStringContainsString("Schema::hasTable('account_groups')", $migration);
        foreach (['CYN', 'LPG', 'OXYGEN', 'BILLING'] as $code) {
            self::assertStringContainsString("'{$code}'", $migration);
        }
        self::assertStringContainsString("protected \$table = 'account_groups'", $model);
        self::assertStringContainsString('public function employees()', $model);
        self::assertStringContainsString("AccountGroup::create", $controller);
        self::assertStringContainsString("is_active", $controller);
        self::assertStringContainsString("whereRaw('UPPER(account_group) = ?', [strtoupper(\$oldCode)])", $controller);
        self::assertStringContainsString('Account code cannot be changed while it is assigned', $controller);
        self::assertStringNotContainsString("update(['account_group'", $controller);
        self::assertStringContainsString('employee_assignment_count', $controller);
        self::assertStringContainsString(".prop('readonly', codeIsLocked)", $script);
        self::assertStringContainsString('This code cannot be changed while it is assigned', $script);
        self::assertStringContainsString('Account Name', $view);
        self::assertStringContainsString("whereRaw('UPPER(code) = ?', [strtoupper(\$code)])", $migration);
        self::assertStringContainsString("DB::table('account_groups')->insert", $migration);
        self::assertStringNotContainsString('updateOrInsert', $migration);
    }

    public function test_inactive_accounts_are_preserved_for_existing_employees_but_not_assignable(): void
    {
        $accountModel = $this->source('app/Models/AccountGroup.php');
        $accountScope = $this->source('app/Support/Payroll/AccountFilterScope.php');
        $employeeController = $this->source('app/Http/Controllers/Pages/Setup/EmployeeController.php');
        $employeeView = $this->source('resources/views/pages/setup/employee/employee_tab/employee_information.blade.php');
        $accountController = $this->source('app/Http/Controllers/Pages/Setup/AccountController.php');

        self::assertStringContainsString('scopeActive', $accountModel);
        self::assertStringContainsString('AccountGroup::query()->active()', $accountScope);
        self::assertStringContainsString("whereRaw('UPPER(code) = ?', [strtoupper(\$accountGroup)])", $accountScope);
        self::assertStringContainsString('The selected Account is invalid.', $employeeController);
        self::assertStringContainsString("The selected Account is inactive and cannot be assigned", $employeeController);
        self::assertStringContainsString("strtoupper((string) \$existingAccountGroup) !== strtoupper(\$accountGroup->code)", $employeeController);
        self::assertStringContainsString('@disabled(! $accountGroup->is_active)', $employeeView);
        self::assertStringContainsString("\$account->update(['is_active'", $accountController);
        self::assertStringNotContainsString("where('account_group', \$oldCode)->update", $accountController);
    }

    public function test_branch_account_filter_setting_defaults_off_and_is_persisted(): void
    {
        $migration = $this->source('database/migrations/2026_10_21_000003_add_account_filter_enabled_to_combranch.php');
        $model = $this->source('app/Models/ComBranch.php');
        $controller = $this->source('app/Http/Controllers/Pages/Setup/BranchController.php');
        $view = $this->source('resources/views/pages/setup/branch/index.blade.php');
        $script = $this->source('public/js/setup/branch.js');

        self::assertStringContainsString("account_filter_enabled')->default(false)", $migration);
        self::assertStringContainsString("'account_filter_enabled'", $model);
        self::assertStringContainsString("account_filter_enabled", $controller);
        self::assertStringContainsString('Enable Account Filter', $view);
        self::assertStringContainsString('branchAccountFilterEnabled', $script);
    }

    public function test_account_permissions_are_registered_and_routes_are_protected(): void
    {
        $migration = $this->source('database/migrations/2026_10_21_000004_add_account_setup_permissions.php');
        $seeder = $this->source('database/seeders/EnhancementPermissionSeeder.php');
        $contexts = $this->source('database/seeders/PermissionContextSeeder.php');
        $routeSeeder = $this->source('database/seeders/RoutePermissionsSeeder.php');
        $routes = $this->source('routes/web.php');
        $nav = $this->source('resources/views/shared/ribbon-sub.blade.php');
        $view = $this->source('resources/views/pages/setup/account/index.blade.php');
        $controller = $this->source('app/Http/Controllers/Pages/Setup/AccountController.php');

        foreach (['view account', 'create account', 'update account', 'manage account status'] as $permission) {
            self::assertStringContainsString("'{$permission}'", $migration);
            self::assertStringContainsString("'{$permission}'", $seeder);
            self::assertStringContainsString("'{$permission}'", $contexts);
            self::assertStringContainsString("'{$permission}'", $routeSeeder);
        }
        self::assertStringContainsString("->middleware('permission:view account')", $routes);
        self::assertStringContainsString("auth()->user()?->can('view account')", $controller);
        self::assertStringContainsString("auth()->user()?->can('create account')", $controller);
        self::assertStringContainsString("auth()->user()?->can('update account')", $controller);
        self::assertStringContainsString("auth()->user()?->can('manage account status')", $controller);
        self::assertStringContainsString("@can('view account')", $nav);
        self::assertStringContainsString("@can('manage account status')", $view);
        self::assertStringNotContainsString('syncPermissions', $migration);
        self::assertStringNotContainsString('detach', $migration);
        self::assertStringContainsString("private const ADMINISTRATIVE_ROLES = ['admin', 'administrator', 'super-admin'];", $migration);
        self::assertStringContainsString('whereIn(\'name\', self::ADMINISTRATIVE_ROLES)', $migration);
        self::assertStringNotContainsString("where('name', 'like', '%admin%')", $migration);
        self::assertStringNotContainsString("orWhere('name', 'like', '%super%')", $migration);
    }

    public function test_payroll_pages_use_branch_configuration_for_dynamic_account_visibility(): void
    {
        $scope = $this->source('app/Support/Payroll/AccountFilterScope.php');
        $payrollSheetController = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSheetController.php');
        $salaryController = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSalaryController.php');
        $complianceController = $this->source('app/Http/Controllers/Pages/Report/PayrollComplianceExportController.php');
        $payrollSheet = $this->source('public/js/transaction/payroll/payroll_sheet.js');
        $salary = $this->source('public/js/transaction/payroll/salary.js');
        $compliance = $this->source('public/js/report/payroll_compliance_export.js');

        self::assertStringContainsString("where('account_filter_enabled', true)", $scope);
        foreach ([$payrollSheetController, $salaryController, $complianceController] as $controller) {
            self::assertStringContainsString('AccountFilterScope::normalize', $controller);
            self::assertStringContainsString("where('is_active', true)", $controller);
        }
        self::assertStringContainsString('syncPayrollSheetAccountFilterVisibility', $payrollSheet);
        self::assertStringContainsString('syncSalaryAccountFilterVisibility', $salary);
        self::assertStringContainsString('syncComplianceAccountFilterVisibility', $compliance);
        self::assertStringContainsString("branch_id: \$('#pcBranch').val()", $compliance);
        self::assertStringContainsString("$('#psAccountGroup').val('').trigger('change.select2')", $payrollSheet);
        self::assertStringContainsString("$('#payAccountGroup, #genPayAccountGroup').val('').trigger('change.select2')", $salary);
        self::assertStringContainsString("$('#pcAccountGroup').val('').trigger('change.select2')", $compliance);
    }

    public function test_nonempty_account_scope_is_rejected_and_ajax_loads_return_validation_errors(): void
    {
        $scope = $this->source('app/Support/Payroll/AccountFilterScope.php');
        $payrollSheetController = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSheetController.php');
        $salaryController = $this->source('app/Http/Controllers/Pages/Transactions/Payroll/PayrollSalaryController.php');

        self::assertStringContainsString('use Illuminate\\Validation\\ValidationException;', $scope);
        self::assertStringContainsString("if (\$accountGroup === '')", $scope);
        self::assertStringContainsString("if (\$branchId === null)", $scope);
        self::assertStringContainsString("if (\$branch === null)", $scope);
        self::assertStringContainsString("if (! (bool) \$branch->account_filter_enabled)", $scope);
        self::assertStringContainsString("throw ValidationException::withMessages", $scope);
        self::assertStringContainsString("'account_group' => 'The selected Account is invalid or inactive.'", $scope);
        self::assertStringContainsString('catch (ValidationException $e)', $payrollSheetController);
        self::assertStringContainsString('catch (ValidationException $e)', $salaryController);
        self::assertStringContainsString('], 422);', $payrollSheetController);
        self::assertStringContainsString('], 422);', $salaryController);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        self::assertIsString($source);

        return $source;
    }
}
