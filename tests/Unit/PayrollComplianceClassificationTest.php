<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Controllers\Pages\Report\PayrollComplianceExportController;
use App\Services\Report\PayrollComplianceWorkbookService;
use App\Services\System\ActivityLogger;
use ReflectionMethod;
use Tests\TestCase;

class PayrollComplianceClassificationTest extends TestCase
{
    public function test_payroll_components_map_to_detailed_template_columns(): void
    {
        $controller = new PayrollComplianceExportController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(PayrollComplianceWorkbookService::class)
        );

        $earningBucket = new ReflectionMethod($controller, 'earningBucket');
        $deductionBucket = new ReflectionMethod($controller, 'deductionBucket');

        $this->assertSame('regular_overtime', $earningBucket->invoke($controller, 'Regular Days Overtime'));
        $this->assertSame('rest_day_overtime', $earningBucket->invoke($controller, 'Rest Day Overtime'));
        $this->assertSame('regular_holiday_overtime', $earningBucket->invoke($controller, 'Regular Holiday Overtime'));
        $this->assertSame('thirteenth_month', $earningBucket->invoke($controller, '13th Month Pay'));

        $this->assertSame('philhealth', $deductionBucket->invoke($controller, 'Philhealth Contri', '', ''));
        $this->assertSame('sss_salary_loan', $deductionBucket->invoke($controller, 'SSS Multi-Purpose Loan', '', ''));
        $this->assertSame('hdmf_calamity_loan', $deductionBucket->invoke($controller, 'HDMF Calamity Loan', '', ''));
        $this->assertSame('vale', $deductionBucket->invoke($controller, 'Cash Advance/Bale Deduction', '', ''));
        $this->assertSame('charges', $deductionBucket->invoke($controller, '', 'account_charge', ''));
    }

    public function test_custom_coverage_uses_the_exact_selected_dates(): void
    {
        $controller = new PayrollComplianceExportController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(PayrollComplianceWorkbookService::class)
        );

        $resolveCoverageDates = new ReflectionMethod($controller, 'resolveCoverageDates');

        $this->assertSame(
            ['2026-08-03', '2026-08-09'],
            $resolveCoverageDates->invoke($controller, [
                'month' => 8,
                'year' => 2026,
                'period_id' => 1,
                'payroll_coverage_type' => 'custom',
                'base_date_from' => '2026-08-03',
                'base_date_to' => '2026-08-09',
            ])
        );
    }

    public function test_regular_cutoff_still_calculates_dates_from_the_period(): void
    {
        $controller = new PayrollComplianceExportController(
            $this->createMock(ActivityLogger::class),
            $this->createMock(PayrollComplianceWorkbookService::class)
        );

        $resolveCoverageDates = new ReflectionMethod($controller, 'resolveCoverageDates');

        $this->assertSame(
            ['2028-02-16', '2028-02-29'],
            $resolveCoverageDates->invoke($controller, [
                'month' => 2,
                'year' => 2028,
                'period_id' => 2,
                'payroll_coverage_type' => 'cutoff',
                'base_date_from' => null,
                'base_date_to' => null,
            ])
        );
    }
}
