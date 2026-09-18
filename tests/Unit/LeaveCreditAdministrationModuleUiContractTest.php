<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class LeaveCreditAdministrationModuleUiContractTest extends TestCase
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

    public function test_shared_module_navigation_is_permission_aware_and_accessible(): void
    {
        $nav = $this->read('resources/views/pages/setup/leave_credit/_module_nav.blade.php');

        self::assertStringContainsString('Leave Credit Administration', $nav);
        self::assertStringContainsString("@can('view leave credit policies')", $nav);
        self::assertStringContainsString("@can('assign leave credit policy')", $nav);
        self::assertStringContainsString("@can('initialize leave credits')", $nav);
        self::assertStringContainsString("@can('adjust leave credits')", $nav);
        self::assertStringContainsString('aria-current="page"', $nav);
        self::assertStringContainsString('aria-label="Leave Credit Administration sections"', $nav);
        self::assertStringContainsString('id="{{ $searchId }}"', $nav);
        self::assertStringContainsString('New Policy', $nav);
        self::assertStringContainsString('Assign Override', $nav);
        self::assertStringContainsString('Adjustments', $nav);
        self::assertStringContainsString('Add Adjustment', $nav);
        self::assertStringNotContainsString('Initialize All', $nav);
    }

    public function test_all_sections_use_one_shared_nav_with_contextual_search_and_action(): void
    {
        $policies = $this->read('resources/views/pages/setup/leave_credit_policies/index.blade.php');
        $overrides = $this->read('resources/views/pages/setup/leave_credit_policy_overrides/index.blade.php');
        $initialization = $this->read('resources/views/pages/setup/leave_credit_year_initialization/index.blade.php');
        $adjustments = $this->read('resources/views/pages/setup/leave_credit_adjustments/index.blade.php');

        foreach ([$policies, $overrides, $initialization, $adjustments] as $view) {
            self::assertSame(1, substr_count($view, "@include('pages.setup.leave_credit._module_nav'"));
        }

        self::assertStringContainsString("'section' => 'policies'", $policies);
        self::assertStringContainsString("'searchPlaceholder' => 'Search policies...'", $policies);
        self::assertStringContainsString("'section' => 'overrides'", $overrides);
        self::assertStringContainsString("'searchPlaceholder' => 'Search overrides...'", $overrides);
        self::assertStringContainsString("'section' => 'initialization'", $initialization);
        self::assertStringContainsString("'searchPlaceholder' => 'Search employees...'", $initialization);
        self::assertStringContainsString("'section' => 'adjustments'", $adjustments);
        self::assertStringContainsString("'searchPlaceholder' => 'Search adjustments...'", $adjustments);
        self::assertStringNotContainsString('newLeaveCreditPolicyButton', $policies);
        self::assertStringNotContainsString('assignLeaveCreditPolicyButton', $overrides);
        self::assertStringNotContainsString('Initialize All', $initialization);
    }

    public function test_setup_ribbon_has_one_permission_aware_leave_credit_entry(): void
    {
        $ribbon = $this->read('resources/views/shared/ribbon-sub.blade.php');
        $setupBlockStart = strpos($ribbon, "@canany(['view leave credit policies', 'assign leave credit policy', 'initialize leave credits', 'adjust leave credits'])");

        self::assertNotFalse($setupBlockStart);
        $setupBlock = substr($ribbon, $setupBlockStart, 900);
        self::assertSame(1, substr_count($setupBlock, '<span>Leave Credit</span>'));
        self::assertStringContainsString("can('view leave credit policies')", $setupBlock);
        self::assertStringContainsString("can('assign leave credit policy')", $setupBlock);
        self::assertStringContainsString("route('setup.leave-credit-year-initialization.index')", $setupBlock);
        self::assertStringContainsString("route('setup.leave-credit-adjustments.index')", $setupBlock);
    }
}
