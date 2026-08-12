<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PayslipPrintSettingsPermissionContractTest extends TestCase
{
    private const PERMISSION = 'permission:report payslip print settings manage';

    public function test_print_settings_routes_require_the_dedicated_permission(): void
    {
        foreach (['report.payslip.settings', 'report.payslip.settings.save'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            self::assertNotNull($route);
            self::assertContains(self::PERMISSION, $route->gatherMiddleware());
        }
    }

    public function test_print_settings_ui_uses_the_dedicated_permission(): void
    {
        $view = file_get_contents(resource_path('views/pages/report/payslip.blade.php'));
        $script = file_get_contents(public_path('js/report/payslip.js'));

        self::assertIsString($view);
        self::assertIsString($script);
        self::assertStringContainsString("@can('report payslip print settings manage')", $view);
        self::assertStringContainsString('managePrintSettings:', $view);
        self::assertStringContainsString('if (!PERMISSIONS.managePrintSettings)', $script);
    }
}
