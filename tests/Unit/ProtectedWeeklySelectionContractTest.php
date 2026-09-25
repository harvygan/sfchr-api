<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeAccountCharge;
use App\Services\RetentionScheduleCalculator;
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

    public function test_whole_month_protected_frequency_uses_the_combined_user_label(): void
    {
        $charge = new EmployeeAccountCharge(['cash_advance_coverage_type' => 'whole_month']);

        self::assertSame('15th & 30th of the Month', $charge->deductionFrequencyLabel());
        self::assertSame('15th & 30th of the Month', app(RetentionScheduleCalculator::class)->coverageLabel('whole_month'));

        self::assertStringContainsString("value === 'whole_month') return '15th & 30th of the Month'", file_get_contents(public_path('js/employee_page/filling/government_loan.js')));
        self::assertStringContainsString("'whole_month' => '15th & 30th of the Month'", file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeRetentionController.php')));
    }

    public function test_new_regular_forms_have_only_atomic_cutoff_choices_and_retain_legacy_read_support(): void
    {
        foreach ([
            resource_path('views/pages/transaction/government_loans.blade.php'),
            resource_path('views/pages/transaction/cash_advance.blade.php'),
            resource_path('views/pages/transaction/retention_requests.blade.php'),
            resource_path('views/pages/employee_page/filling/retention/index.blade.php'),
        ] as $bladePath) {
            $blade = file_get_contents($bladePath);
            self::assertStringNotContainsString('value="whole_month"', $blade);
            self::assertStringNotContainsString('governmentLoanWholeMonth', $blade);
            self::assertStringNotContainsString('cashAdvanceWholeMonth', $blade);
            self::assertStringNotContainsString('retentionWholeMonth', $blade);
        }

        self::assertStringContainsString("'in:cutoff,weekly'", file_get_contents(app_path('Http/Controllers/Pages/Transactions/RetentionRequestController.php')));
        self::assertStringContainsString("'in:cutoff,weekly'", file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeRetentionFilingController.php')));
        self::assertStringNotContainsString("in:cutoff,weekly,whole_month", file_get_contents(app_path('Http/Controllers/Pages/Transactions/CashAdvanceController.php')));
        self::assertStringContainsString('legacy-only', file_get_contents(app_path('Services/EmployeeAccountChargeService.php')));
        self::assertStringContainsString('legacy-only', file_get_contents(app_path('Http/Controllers/Pages/Transactions/GovernmentLoanController.php')));
        self::assertStringContainsString('!in_array($coverageType, [\'cutoff\', \'weekly\'], true)', file_get_contents(app_path('Services/RetentionRequestService.php')));
        self::assertStringNotContainsString('ProtectedFrequencyUi', file_get_contents(public_path('js/transaction/government_loans.js')));
        self::assertStringNotContainsString('ProtectedFrequencyUi', file_get_contents(public_path('js/transaction/cash_advance.js')));
    }
}
