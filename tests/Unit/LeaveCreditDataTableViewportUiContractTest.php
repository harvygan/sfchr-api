<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class LeaveCreditDataTableViewportUiContractTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($this->root.'/'.$path);
        self::assertIsString($contents);

        return $contents;
    }

    public function test_shared_helper_sizes_only_the_datatable_body_from_rendered_geometry(): void
    {
        $helper = $this->read('public/js/setup/leave_credit_datatable_viewport.js');

        self::assertStringContainsString("querySelector('.dt-scroll-body')", $helper);
        self::assertStringContainsString("querySelector('.dt-bottom')", $helper);
        self::assertStringContainsString('getBoundingClientRect().top', $helper);
        self::assertStringContainsString('window.innerHeight', $helper);
        self::assertStringContainsString('footerReserve', $helper);
        self::assertStringContainsString('cardReserve', $helper);
        self::assertStringContainsString('measuredRowHeight * 3', $helper);
        self::assertStringContainsString('Math.max(minimum, Math.min(options.maximumHeight, available))', $helper);
        self::assertStringContainsString('settings.oScroll.sY = value', $helper);
        self::assertStringContainsString('scrollBody.style.maxHeight = value', $helper);
        self::assertStringContainsString("scrollBody.style.height = ''", $helper);
        self::assertStringNotContainsString('42vh', $helper);
        self::assertStringNotContainsString("querySelector('.dt-container').style", $helper);
    }

    public function test_resize_and_draw_recalculate_once_without_moving_bottom_controls(): void
    {
        $helper = $this->read('public/js/setup/leave_credit_datatable_viewport.js');

        self::assertStringContainsString("table.on(drawEvent, schedule)", $helper);
        self::assertStringContainsString("window.addEventListener('resize', onResize", $helper);
        self::assertStringContainsString('window.setTimeout(schedule, 120)', $helper);
        self::assertStringContainsString('table.columns.adjust()', $helper);
        self::assertStringContainsString('bindings.get(container)?.destroy()', $helper);
        self::assertStringContainsString("window.removeEventListener('resize', onResize)", $helper);
        self::assertStringNotContainsString('setInterval', $helper);
        self::assertStringNotContainsString('appendChild', $helper);
        self::assertStringNotContainsString('position: sticky', $helper);
    }

    public function test_all_four_pages_load_and_bind_the_shared_helper_while_retaining_datatable_features(): void
    {
        $contracts = [
            ['leave_credit_policies', 'leave_credit_policies.js', 'policyTable'],
            ['leave_credit_policy_overrides', 'leave_credit_policy_overrides.js', 'assignmentTable'],
            ['leave_credit_year_initialization', 'leave_credit_year_initialization.js', 'initializationTable'],
            ['leave_credit_adjustments', 'leave_credit_adjustments.js', 'adjustmentTable'],
        ];

        foreach ($contracts as [$viewDirectory, $scriptName, $tableVariable]) {
            $view = $this->read("resources/views/pages/setup/{$viewDirectory}/index.blade.php");
            $script = $this->read("public/js/setup/{$scriptName}");
            self::assertStringContainsString("asset('js/setup/leave_credit_datatable_viewport.js')", $view);
            self::assertStringContainsString("asset('js/setup/leave_credit_datatable_footer.js')", $view);
            self::assertStringContainsString('dt-bottom-host', $view);
            self::assertStringContainsString('scrollX: true', $script);
            self::assertStringContainsString('scrollCollapse: true', $script);
            self::assertStringContainsString("LeaveCreditDataTableViewport?.bind({$tableVariable})", $script);
            self::assertStringContainsString('bottomStart: null', $script);
            self::assertStringContainsString('bottomEnd: null', $script);
            self::assertStringContainsString('LeaveCreditDataTableFooter?.bind(dataTable)', $script);
        }
    }
}
