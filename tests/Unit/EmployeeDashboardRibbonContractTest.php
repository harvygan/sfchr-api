<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class EmployeeDashboardRibbonContractTest extends TestCase
{
    public function test_employee_dashboard_keeps_the_empty_submenu_closed_after_javascript_sync(): void
    {
        $view = file_get_contents(resource_path('views/shared/ribbon-parent.blade.php'));

        self::assertIsString($view);
        self::assertStringContainsString(
            "\$hasRibbonPage = !in_array(\$activeRibbon, [null, 'employee-dashboard'], true);",
            $view
        );
        self::assertStringContainsString('const hasRibbonPage = Boolean(activeRibbonPage);', $view);
        self::assertStringContainsString(
            "ribbonRoot.classList.toggle('rb--menu-closed', !hasRibbonPage);",
            $view
        );
        self::assertStringContainsString(
            "ribbonRoot.querySelector('.rb-ribbon')?.classList.toggle('is-closed', !hasRibbonPage);",
            $view
        );
        self::assertStringNotContainsString("ribbonRoot.classList.remove('rb--menu-closed');", $view);
    }
}
