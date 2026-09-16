<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ObligatoryDeductionPayrollContractTest extends TestCase
{
    public function test_salary_generation_adds_additional_employee_amount_without_changing_employer_share(): void
    {
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');

        self::assertStringContainsString(
            '(COALESCE(ed.{$eeColumn},0) + {$extraSelect}) as eeamt',
            $service
        );
        self::assertStringContainsString(
            '$erSelect = $erColumn ? "COALESCE(ed.{$erColumn},0)" : \'0\';',
            $service
        );
        self::assertStringContainsString("->where('d.obliga', '1')", $service);
    }

    public function test_sss_additional_is_added_to_payroll_once_but_not_saved_as_automatic_share(): void
    {
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');

        self::assertStringContainsString(
            '$sssPayrollEe = round($sssEe + $this->employeeDeductionAdditional($employeeId, $sssId, $schedulePeriod), 2);',
            $service
        );
        self::assertStringContainsString(
            '$this->deductionScheduleRates($sssId, $cutoff, $coverageType)',
            $service
        );
        self::assertStringContainsString(
            '$this->contributionScheduleShareCalculator->allocate(',
            $service
        );
        self::assertStringContainsString(
            '$this->upsertEmployeeDeduction($employeeId, $sssId, $schedulePeriod, $sssEe, $sssEr);',
            $service
        );
        self::assertStringContainsString(
            '$this->addReleaseRow($releaseRows, 4, $sssId, $sssPayrollEe, $sssEr, 0);',
            $service
        );
    }

    public function test_salary_generation_prefers_the_saved_per_cutoff_sss_row(): void
    {
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');

        self::assertStringContainsString('$scheduledSssRow = null;', $service);
        self::assertStringContainsString('$scheduledSssRow = $row;', $service);
        self::assertStringContainsString(
            '$sssEe = round((float) ($scheduledSssRow->eeamt ?? 0), 2);',
            $service
        );
        self::assertStringContainsString(
            '$sssEr = round((float) ($scheduledSssRow->eramt ?? 0), 2);',
            $service
        );
        self::assertStringContainsString(
            '$sssEe = round($sssEe - (float) ($scheduledSssRow->dextra ?? 0), 2);',
            $service
        );
        self::assertStringContainsString(
            '{$extraSelect} as dextra',
            $service
        );
        self::assertStringContainsString('$sssBase = $this->sssMonthlyBase($employeeId, $salaryGrade, $sssId);', $service);
        self::assertStringContainsString('private function sssMonthlyBase(int $employeeId, object $salaryGrade, int $sssId): float', $service);
    }

    public function test_obligatory_page_filters_automatic_and_additional_columns_by_flag(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/Employee/ObligatoryDeductionController.php');

        self::assertGreaterThanOrEqual(4, substr_count($controller, "->where('d.obliga', '1')"));
        self::assertStringContainsString("->where('sgrage2', '>=', \$salaryBase)", $controller);
        self::assertStringContainsString('$salaryBase > max((float) $highestBracket->sgrage1, $highestRangeEnd)', $controller);
    }

    public function test_obligatory_exemption_is_employee_level_and_preserves_additional_amounts(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/Employee/ObligatoryDeductionController.php');
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');
        $script = $this->source('public/js/transaction/employee/obligatory_deduction.js');
        $migration = $this->source('database/migrations/2026_09_09_000001_add_obligatory_deduction_exemption_to_employee_table.php');

        self::assertStringContainsString("'obligatory_deduction_exempt'", $controller);
        self::assertStringContainsString('function exemptionSave', $controller);
        self::assertStringContainsString('$additionalAmount', $controller);
        self::assertStringContainsString('$employeeContribution = 0;', $controller);
        self::assertStringContainsString('bool $obligatoryDeductionExempt = false', $service);
        self::assertStringContainsString('$hasAdditionalSss', $service);
        self::assertStringContainsString('withholdingTaxRows($employeeId, $cutoff, $coverageType, $obligatoryDeductionExempt)', $service);
        self::assertStringContainsString('CASE WHEN COALESCE(d.obliga,0) = 1', $service);
        self::assertStringContainsString('obligatory-exemption', $script);
        self::assertStringContainsString('ROUTES.exemptionSave', $script);
        self::assertStringContainsString("obligatory_deduction_exempt'", $migration);
    }

    public function test_obligatory_exemption_can_be_selected_per_contribution(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/Employee/ObligatoryDeductionController.php');
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');
        $script = $this->source('public/js/transaction/employee/obligatory_deduction.js');
        $migration = $this->source('database/migrations/2026_09_10_000005_add_contribution_exemptions_to_employee_table.php');

        foreach (['sss_exempt', 'philhealth_exempt', 'pagibig_exempt'] as $field) {
            self::assertStringContainsString($field, $controller);
            self::assertStringContainsString($field, $migration);
        }

        self::assertStringContainsString("'contribution'", $controller);
        self::assertStringContainsString('deductionExemptionKey', $controller);
        self::assertStringContainsString('deductionExemptionKey', $service);
        self::assertStringContainsString("contribution: contribution", $script);
        self::assertStringContainsString('function buildExemptionHead', $script);
        self::assertStringContainsString('function loadExemptions', $script);
        self::assertStringContainsString("id=\"exemptionBranch\"", $this->source('resources/views/pages/transaction/employee/obligatory_deduction.blade.php'));
        self::assertStringContainsString("id=\"exemptionDepartment\"", $this->source('resources/views/pages/transaction/employee/obligatory_deduction.blade.php'));
        self::assertStringContainsString("$('#exemptionPeriod').select2", $script);
        self::assertStringContainsString('sourceColumns = columns && columns.length ? columns : currentColumns', $script);
        self::assertStringContainsString("id=\"btnExempt\"", $this->source('resources/views/pages/transaction/employee/obligatory_deduction.blade.php'));
    }

    public function test_saving_additional_amounts_runs_automatic_recalculation_before_reload(): void
    {
        $script = $this->source('public/js/transaction/employee/obligatory_deduction.js');
        $saveFunction = substr($script, strpos($script, 'function saveAdditional()'));

        self::assertStringContainsString('autoUpdateAndLoad();', $saveFunction);
    }

    public function test_combined_period_benefits_are_available_on_each_half_month_payroll(): void
    {
        $service = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');

        self::assertStringContainsString('$schedulePeriods = $coverageType === \'weekly\'', $service);
        self::assertStringContainsString('? [$schedulePeriod]', $service);
        self::assertStringContainsString(': ($cutoff === 3 ? [3] : [$cutoff, 3]);', $service);
        self::assertStringContainsString(
            "->whereIn('bs.schedtype', \$schedulePeriods)",
            $service
        );
        self::assertStringContainsString(
            "->groupBy('payid')",
            $service
        );
    }

    public function test_benefit_setup_exposes_a_half_day_policy_for_per_day_benefits(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Setup/BenefitController.php');
        $view = $this->source('resources/views/pages/setup/benefits/index.blade.php');
        $script = $this->source('public/js/setup/benefits.js');

        self::assertStringContainsString("'per_day_half_day_mode' => 'nullable|in:exclude,half,whole'", $controller);
        self::assertStringContainsString('id="BenefitHalfDayWrapper"', $view);
        self::assertStringContainsString('name="per_day_half_day_mode"', $view);
        self::assertStringContainsString('toggleBenefitHalfDayMode()', $script);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
