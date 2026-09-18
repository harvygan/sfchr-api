<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class EmployeeLeaveCommutationContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__, 2).'/'.$relativePath);
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_new_filing_keeps_commutation_historical_only_and_separate_from_leave_operations(): void
    {
        $view = $this->read('resources/views/pages/employee_page/filling/leave/index.blade.php');
        $controller = $this->read('app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php');

        self::assertStringNotContainsString('name="commutation"', $view);
        self::assertStringNotContainsString('Commutation', $view);
        self::assertStringContainsString("'commutation'              => \$this->decodeCommutation(\$leave->commu)", $controller);
        self::assertStringContainsString("'Requested'     => 1", $controller);
        self::assertStringContainsString("'Not Requested' => 2", $controller);

        $validationStart = strpos($controller, 'private function validateLeave(');
        $validationEnd = strpos($controller, 'private function mapCommutation(', $validationStart ?: 0);
        self::assertIsInt($validationStart);
        self::assertIsInt($validationEnd);
        $validation = substr($controller, $validationStart, $validationEnd - $validationStart);
        self::assertIsString($validation);
        self::assertStringNotContainsString("'commutation'", $validation);

        foreach ([
            'app/Services/Leave/LeaveCreditBalanceService.php',
            'app/Services/Leave/LeaveCreditMonetizationService.php',
            'app/Services/DTR/DtrLeaveCreditConversionService.php',
            'app/Services/Report/LeaveCreditReportDataService.php',
        ] as $servicePath) {
            self::assertStringNotContainsString('commutation', strtolower($this->read($servicePath)), $servicePath.' must not consume commutation.');
        }
    }
}
