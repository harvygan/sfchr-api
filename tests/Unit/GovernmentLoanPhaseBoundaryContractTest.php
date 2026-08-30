<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class GovernmentLoanPhaseBoundaryContractTest extends TestCase
{
    public function test_phase_four_integrates_only_the_new_government_loan_domain_with_protected_payroll(): void
    {
        $payroll = file_get_contents(app_path('Services/Payroll/PayrollSalaryGenerationService.php'));
        $orchestrator = file_get_contents(app_path('Services/Payroll/PayrollProtectedDeductionOrchestrator.php'));
        $phaseOneMigration = file_get_contents(database_path('migrations/2026_08_27_000002_create_payroll_deduction_arrears_tables.php'));
        $phaseFourMigration = file_get_contents(database_path('migrations/2026_08_30_000001_add_government_loans_to_protected_payroll.php'));

        self::assertStringContainsString('governmentLoanId', $payroll);
        self::assertStringContainsString('governmentLoanDeductions', $orchestrator);
        self::assertStringNotContainsString('government_loan_id', $phaseOneMigration);
        self::assertStringContainsString('government_loan_id', $phaseFourMigration);
        self::assertStringNotContainsString('EmLoanModel', $orchestrator);
    }

    public function test_legacy_loan_domain_remains_unchanged_and_separate(): void
    {
        self::assertSame('emloan', (new \App\Models\EmLoanModel())->getTable());
        self::assertSame('emloansched', (new \App\Models\EmLoanScheduleModel())->getTable());
        self::assertFileExists(app_path('Http/Controllers/Pages/Transactions/LoanController.php'));
        self::assertFileExists(resource_path('views/pages/transaction/loan.blade.php'));
    }
}
