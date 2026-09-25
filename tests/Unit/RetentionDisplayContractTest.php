<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class RetentionDisplayContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(base_path($relativePath));
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_employee_retention_displays_canonical_coverage_and_selected_periods(): void
    {
        $script = $this->read('public/js/employee_page/retention/retention.js');
        $view = $this->read('resources/views/pages/employee_page/filling/retention/index.blade.php');
        $calculator = $this->read('app/Services/RetentionScheduleCalculator.php');

        self::assertStringContainsString('row.coverage_label', $script);
        self::assertStringContainsString('Deduction Weeks', $script);
        self::assertStringContainsString('Month / Cut-off', $script);
        self::assertStringContainsString('Fixed amount per Cut-off', $script);
        self::assertStringContainsString('weekly-period-checkbox', $view);
        self::assertStringContainsString('Start Period', $view);
        self::assertStringContainsString("? 'Weekly'", $calculator);
        self::assertStringNotContainsString('Every Week', $script);
        self::assertStringNotContainsString('Every Week', $view);
    }

    public function test_authorization_details_does_not_render_legacy_frequency_or_cutoff_copy(): void
    {
        $script = $this->read('public/js/employee_page/retention/retention.js');

        self::assertStringContainsString("['Coverage',a.coverage_label]", $script);
        self::assertStringContainsString("['Deduction Weeks',a.deduction_weeks||a.deduction_period_label||'-']", $script);
        self::assertStringNotContainsString("['Frequency',a.deduction_frequency_label]", $script);
        self::assertStringNotContainsString('Month / Cutoff', $script);
        self::assertStringNotContainsString('Start Cutoff', $script);
        self::assertStringNotContainsString('Fixed amount per cutoff', $script);
    }
}
