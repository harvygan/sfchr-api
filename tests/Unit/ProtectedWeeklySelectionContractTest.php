<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class ProtectedWeeklySelectionContractTest extends TestCase
{
    public function test_new_government_loan_weekly_selection_stops_at_fourth_week(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/government_loans.blade.php'));
        $calculator = file_get_contents(app_path('Services/GovernmentLoanScheduleCalculator.php'));

        self::assertStringContainsString('value="7"><span class="form-check-label">4th Week', $blade);
        self::assertStringNotContainsString('value="8"><span class="form-check-label">5th Week', $blade);
        self::assertStringContainsString('self::COVERAGE_WEEKLY => [4, 5, 6, 7]', $calculator);
    }

    public function test_new_cash_advance_weekly_selection_stops_at_fourth_week(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/cash_advance.blade.php'));
        $service = file_get_contents(app_path('Services/CashAdvanceCanonicalScheduleService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/CashAdvanceController.php'));

        self::assertStringContainsString("4 => '4th Week'", $blade);
        self::assertStringNotContainsString("5 => '5th Week'", $blade);
        self::assertStringContainsString('$period >= 4 && $period <= 7', $service);
        self::assertStringContainsString("'weekly_periods.*' => ['integer', 'between:1,4']", $controller);
    }

    public function test_new_retention_weekly_selection_stops_at_fourth_week_while_legacy_labels_remain_supported(): void
    {
        $adminBlade = file_get_contents(resource_path('views/pages/transaction/retention_requests.blade.php'));
        $employeeBlade = file_get_contents(resource_path('views/pages/employee_page/filling/retention/index.blade.php'));
        $adminController = file_get_contents(app_path('Http/Controllers/Pages/Transactions/RetentionRequestController.php'));
        $employeeController = file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeRetentionFilingController.php'));
        $legacyFormatter = file_get_contents(app_path('Services/RetentionScheduleCalculator.php'));

        self::assertStringNotContainsString("5 => '5th Week'", $adminBlade);
        self::assertStringNotContainsString("5 => '5th Week'", $employeeBlade);
        self::assertStringContainsString("'weekly_periods.*' => ['integer', 'between:1,4']", $adminController);
        self::assertStringContainsString("'weekly_periods.*' => ['integer', 'between:1,4']", $employeeController);
        self::assertStringContainsString("8 => '5th Week'", $legacyFormatter);
    }
}
