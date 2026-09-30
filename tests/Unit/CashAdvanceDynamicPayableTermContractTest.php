<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class CashAdvanceDynamicPayableTermContractTest extends TestCase
{
    public function test_employee_filing_consumes_server_authoritative_dynamic_terms(): void
    {
        $blade = file_get_contents(resource_path('views/pages/employee_page/filling/cash_advance/index.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Employee_Pages/EmployeeCashAdvanceController.php'));
        $javascript = file_get_contents(public_path('js/employee_page/filling/cash_advance/cash_advance.js'));

        self::assertStringContainsString("termOptions: @json(route('employee_page.filling.cash_advance.term_options'))", $blade);
        self::assertStringContainsString('id="payableTermMessage"', $blade);
        self::assertStringNotContainsString('$months = 4', $blade);
        self::assertStringContainsString("'payable_term_months' => ['required', 'integer', 'min:1', 'max:12']", $controller);
        self::assertStringContainsString('CashAdvanceCanonicalScheduleService::NO_ELIGIBLE_TERM_MESSAGE', $controller);
        self::assertStringContainsString('ROUTES.termOptions', $javascript);
        self::assertStringContainsString('Maximum term is limited to the remaining eligible payroll months of the current year.', $javascript);
    }

    public function test_transaction_approval_uses_the_same_dynamic_term_contract(): void
    {
        $blade = file_get_contents(resource_path('views/pages/transaction/cash_advance.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/CashAdvanceController.php'));
        $javascript = file_get_contents(public_path('js/transaction/cash_advance.js'));
        $routes = file_get_contents(base_path('routes/web.php'));

        self::assertStringContainsString('id="cashAdvanceTermOptionsMessage"', $blade);
        self::assertStringNotContainsString('$months = 4', $blade);
        self::assertStringContainsString('public function payableTermOptions(Request $request, int $id)', $controller);
        self::assertStringContainsString("'payable_term_months' => ['required', 'integer', 'min:1', 'max:24']", $controller);
        self::assertStringContainsString('ROUTES.termOptions.replace', $javascript);
        self::assertStringContainsString("Route::post('/{id}/term-options', 'payableTermOptions')", $routes);
    }

    public function test_canonical_service_exposes_same_year_limit_and_clear_empty_state(): void
    {
        $service = file_get_contents(app_path('Services/CashAdvanceCanonicalScheduleService.php'));

        self::assertStringContainsString('public const MAX_NEW_TERM_MONTHS = 12;', $service);
        self::assertStringContainsString('public const NO_ELIGIBLE_TERM_MESSAGE', $service);
        self::assertStringContainsString('public function payableTermOptions(', $service);
        self::assertStringContainsString('private function assertScheduleWithinYear(', $service);
        self::assertStringContainsString('The Cash Advance schedule must finish within the same calendar year.', $service);
    }

    public function test_forward_migration_widens_storage_without_editing_the_applied_migration(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_28_000003_expand_cash_advance_term_storage_range.php'));
        $appliedMigration = file_get_contents(database_path('migrations/2026_09_19_000002_add_cash_advance_enhancement.php'));

        self::assertStringContainsString('BETWEEN %d AND %d', $migration);
        self::assertStringContainsString("replaceTermConstraint('cash_advances', 'payable_term_months', 'ca_request_term_check')", $migration);
        self::assertStringContainsString("replaceTermConstraint('employee_account_charges', 'cash_advance_payable_term_months', 'eac_cash_advance_term_check')", $migration);
        self::assertStringContainsString('Cannot roll back Cash Advance term storage constraints', $migration);
        self::assertStringContainsString('BETWEEN 4 AND 24', $appliedMigration);
    }
}
