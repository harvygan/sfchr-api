<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Http\Controllers\Pages\Report\PayslipController;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class PayslipDataMappingContractTest extends TestCase
{
    public function test_payslip_maps_sss_alias_and_attendance_values_across_all_outputs(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));
        $print = file_get_contents(resource_path('views/pages/report/payslip_print.blade.php'));
        $export = file_get_contents(resource_path('views/pages/report/payslip_export.blade.php'));

        self::assertIsString($controller);
        self::assertIsString($print);
        self::assertIsString($export);

        foreach ([$controller, $print, $export] as $source) {
            self::assertStringContainsString("['sss contribution', 'sss contri']", $source);
            self::assertStringContainsString("['attendance']['days_worked']", $source);
            self::assertStringContainsString("['attendance']['leave_used']", $source);
            self::assertStringContainsString("['attendance']['overtime_per_hour']", $source);
            self::assertStringContainsString("['attendance']['rest_day_overtime_per_hour']", $source);
            self::assertStringContainsString("['attendance']['night_shift_hours']", $source);
            self::assertStringContainsString("['attendance']['night_shift_overtime_hours']", $source);
        }
    }

    public function test_attendance_metrics_use_final_dtr_leave_and_configured_overtime_rates(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));

        self::assertIsString($controller);
        self::assertStringContainsString('->backedByFinalDtr()', $controller);
        self::assertStringContainsString('$this->attendanceCalculator->daysWorked($evaluationRows)', $controller);
        self::assertStringContainsString("->whereBetween('dateeffect', [\$dateFrom, \$dateTo])", $controller);
        self::assertStringContainsString("'overtime_per_hour' => \$this->benefitHourlyRate(\$hourlyRate, ['R-OT'])", $controller);
        self::assertStringContainsString("'rest_day_overtime_per_hour' => \$this->benefitHourlyRate(\$hourlyRate, ['RD-OT'])", $controller);
    }

    public function test_sss_contri_release_label_resolves_to_the_payslip_amount(): void
    {
        $controller = (new ReflectionClass(PayslipController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($controller, 'amountForPayslipLines');

        $amount = $method->invoke($controller, [
            ['label' => 'SSS Contri', 'amount' => 275.00],
        ], ['sss contribution', 'sss contri']);

        self::assertSame(275.0, $amount);
    }
}
