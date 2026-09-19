<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class LeaveCreditPolicyP6UiContractTest extends TestCase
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

    public function test_adjustment_page_uses_the_frozen_module_and_datatable_contract(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_adjustments/index.blade.php');
        $script = $this->read('public/js/setup/leave_credit_adjustments.js');

        self::assertStringContainsString("'section' => 'adjustments'", $view);
        self::assertStringContainsString("'searchPlaceholder' => 'Search adjustments...'", $view);
        self::assertStringContainsString('Adjustment History', $view);
        foreach (['Employee', 'Credit Year / Source', 'Adjustment', 'Effective Date / Reason', 'Posted / Status', 'Actions'] as $heading) {
            self::assertStringContainsString($heading, $view);
        }
        self::assertStringContainsString('Add Leave Credit Adjustment', $view);
        self::assertStringContainsString('Reverse Leave Credit Adjustment', $view);
        self::assertStringContainsString('adjustment-snapshot-select2', $view);
        self::assertStringNotContainsString('Edit Adjustment', $view);
        self::assertStringNotContainsString('Delete Adjustment', $view);
        self::assertSame(1, substr_count($view, "asset('js/setup/leave_credit_datatable_viewport.js')"));
        self::assertSame(1, substr_count($view, "asset('js/setup/leave_credit_datatable_footer.js')"));
        self::assertSame(1, substr_count($view, "asset('js/setup/leave_credit_adjustments.js')"));

        self::assertStringContainsString('adjustmentTable = initializeDataTable()', $script);
        self::assertStringContainsString('data: adjustments', $script);
        self::assertStringContainsString('rowId: row => rowId(row.id)', $script);
        self::assertStringContainsString('pageLength: 10', $script);
        self::assertStringContainsString('lengthMenu: [10, 25, 50, 100]', $script);
        self::assertStringContainsString('scrollX: true', $script);
        self::assertStringContainsString('scrollY:', $script);
        self::assertStringContainsString('scrollCollapse: true', $script);
        self::assertStringContainsString('bottomStart: null', $script);
        self::assertStringContainsString('bottomEnd: null', $script);
        self::assertStringContainsString('LeaveCreditDataTableFooter?.bind(dataTable)', $script);
        self::assertStringContainsString("dropdownParent: $('#leaveCreditAdjustmentModal')", $script);
        self::assertStringContainsString("placeholder: 'Search employee/year...'", $script);
        self::assertStringContainsString("select2('destroy')", $script);
        self::assertStringContainsString('targets: 5, orderable: false, searchable: false', $script);
        self::assertStringContainsString('LeaveCreditDataTableViewport?.bind(adjustmentTable)', $script);
    }

    public function test_preview_live_ledger_and_error_interactions_do_not_reload_the_page(): void
    {
        $script = $this->read('public/js/setup/leave_credit_adjustments.js');

        self::assertStringContainsString("adjustmentTable?.row.add(normalized).draw(false)", $script);
        self::assertStringContainsString("row.data(normalized).draw(false)", $script);
        self::assertStringContainsString("closest('.reverse-leave-credit-adjustment')", $script);
        self::assertStringContainsString("adjustmentTable?.search(search.value).draw()", $script);
        self::assertStringContainsString("error?.status === 409", $script);
        self::assertStringContainsString("alert('Saved'", $script);
        self::assertStringContainsString("'Validation Error'", $script);
        self::assertStringContainsString("'Error'", $script);
        self::assertStringContainsString("icon: 'warning'", $script);
        self::assertStringContainsString('prepareAddPreview', $script);
        self::assertStringContainsString('prepareReversePreview', $script);
        self::assertStringNotContainsString('window.location.reload', $script);
        self::assertStringNotContainsString('location.reload', $script);
        self::assertStringNotContainsString('console.log', $script);
    }

    public function test_routes_are_create_and_reverse_only_and_share_the_adjust_permission(): void
    {
        $routes = $this->read('routes/web.php');
        $start = strpos($routes, "Route::prefix('leave-credit-adjustments')");
        self::assertNotFalse($start);
        $end = strpos($routes, "\n    });", $start);
        self::assertNotFalse($end);
        $block = substr($routes, $start, $end - $start + 8);

        self::assertStringContainsString("Route::get('/', [LeaveCreditAdjustmentController::class, 'index'])", $block);
        self::assertStringContainsString("Route::post('/preview'", $block);
        self::assertStringContainsString("Route::post('/'", $block);
        self::assertStringContainsString("Route::post('/{adjustment}/reversal-preview'", $block);
        self::assertStringContainsString("Route::post('/{adjustment}/reverse'", $block);
        self::assertSame(5, substr_count($block, "permission:adjust leave credits"));
        self::assertStringNotContainsString('Route::put(', $block);
        self::assertStringNotContainsString('Route::patch(', $block);
        self::assertStringNotContainsString('Route::delete(', $block);
    }

    public function test_policy_checkbox_state_is_explicitly_serialized_and_hydrated(): void
    {
        $script = $this->read('public/js/setup/leave_credit_policies.js');

        foreach ([
            'monetization_eligible_vl',
            'monetization_eligible_sl',
            'monetization_eligible_sil',
            'dtr_leave_credit_conversion_eligible_vl',
            'dtr_leave_credit_conversion_eligible_sl',
            'dtr_leave_credit_conversion_eligible_sil',
        ] as $field) {
            self::assertStringContainsString("input[type=\"checkbox\"][name=\"{$field}\"]", $script);
        }

        self::assertStringContainsString('body[name] = checkbox?.checked ? 1 : 0', $script);

        self::assertStringContainsString('Boolean(policy?.monetization_eligible_vl)', $script);
        self::assertStringContainsString('Boolean(policy?.dtr_leave_credit_conversion_eligible_vl)', $script);
    }
}
