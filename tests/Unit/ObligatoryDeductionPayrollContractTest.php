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
            '$sssPayrollEe = round($sssEe + $this->employeeDeductionAdditional($employeeId, $sssId, $cutoff), 2);',
            $service
        );
        self::assertStringContainsString(
            '$this->deductionScheduleRates($sssId, $cutoff)',
            $service
        );
        self::assertStringContainsString(
            '$this->contributionScheduleShareCalculator->allocate(',
            $service
        );
        self::assertStringContainsString(
            '$this->upsertEmployeeDeduction($employeeId, $sssId, $cutoff, $sssEe, $sssEr);',
            $service
        );
        self::assertStringContainsString(
            '$this->addReleaseRow($releaseRows, 4, $sssId, $sssPayrollEe, $sssEr, 0);',
            $service
        );
    }

    public function test_obligatory_page_filters_automatic_and_additional_columns_by_flag(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/Employee/ObligatoryDeductionController.php');

        self::assertGreaterThanOrEqual(4, substr_count($controller, "->where('d.obliga', '1')"));
        self::assertStringContainsString("->where('sgrage2', '>=', \$salaryBase)", $controller);
        self::assertStringContainsString('$salaryBase > max((float) $highestBracket->sgrage1, $highestRangeEnd)', $controller);
    }

    public function test_saving_additional_amounts_runs_automatic_recalculation_before_reload(): void
    {
        $script = $this->source('public/js/transaction/employee/obligatory_deduction.js');
        $saveFunction = substr($script, strpos($script, 'function saveAdditional()'));

        self::assertStringContainsString('autoUpdateAndLoad();', $saveFunction);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
