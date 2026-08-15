<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class RibbonUtilitiesStateContractTest extends TestCase
{
    public function test_utilities_routes_are_server_classified_before_generic_report_routes(): void
    {
        $view = file_get_contents(resource_path('views/shared/ribbon-parent.blade.php'));

        self::assertIsString($view);

        foreach ([
            'report/payroll',
            'report/payslip',
            'report/activitylogs',
            'report/company-issued-items',
            'report/account-charges',
            'report/retention',
            'report/cash-advance',
        ] as $prefix) {
            self::assertStringContainsString("str_starts_with(\$path, '{$prefix}') => 'utilities'", $view);
        }

        self::assertLessThan(
            strpos($view, "str_starts_with(\$path, 'report') => 'reports'"),
            strpos($view, "str_starts_with(\$path, 'report/payroll') => 'utilities'")
        );
    }

    public function test_server_selected_ribbon_is_reapplied_after_compiled_javascript(): void
    {
        $view = file_get_contents(resource_path('views/shared/ribbon-parent.blade.php'));

        self::assertIsString($view);
        self::assertStringContainsString('data-active-ribbon="{{ $activeRibbon }}"', $view);
        self::assertStringContainsString("window.requestAnimationFrame(() => {", $view);
        self::assertStringContainsString("tab.dataset.ribbon === activeRibbon", $view);
        self::assertStringContainsString("page.dataset.ribbonPage === activeRibbon", $view);
    }
}
