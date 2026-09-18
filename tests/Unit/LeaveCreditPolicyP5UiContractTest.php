<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class LeaveCreditPolicyP5UiContractTest extends TestCase
{
    public function test_year_initialization_page_has_frozen_p5_structure(): void
    {
        $blade = file_get_contents(dirname(__DIR__, 2).'/resources/views/pages/setup/leave_credit_year_initialization/index.blade.php');
        $js = file_get_contents(dirname(__DIR__, 2).'/public/js/setup/leave_credit_year_initialization.js');
        self::assertStringContainsString('Leave Credit Year Initialization', $blade);
        self::assertStringContainsString('initializationCreditYear', $blade);
        self::assertStringNotContainsString('name="credit_year"', $blade);
        self::assertStringNotContainsString('Initialize All', $blade);
        foreach (['Employee', 'Credit Year', 'Resolved Policy', 'Initialization Status', 'Opening / Carryover', 'Actions'] as $heading) self::assertStringContainsString($heading, $blade);
        self::assertStringContainsString('leaveCreditYearInitializationSearch', $blade);
        self::assertStringContainsString('leaveCreditYearInitializationModal', $blade);
        self::assertStringContainsString('Monthly and Annual Upfront policies are supported.', $blade);
        foreach (['Monthly Rate', 'Annual Grant', 'Current Remaining', 'Remaining Leave Value'] as $label) self::assertStringContainsString($label, $js);
    }

    public function test_javascript_contract_uses_live_datatable_preview_confirmation_and_stale_refresh(): void
    {
        $js = file_get_contents(dirname(__DIR__, 2).'/public/js/setup/leave_credit_year_initialization.js');
        foreach (['DataTable({', 'initializationTable = initializeDataTable()', 'rowId:', 'data: rows', 'pageLength: 10', 'lengthMenu: [10, 25, 50, 100]', 'scrollX: true', 'scrollY: window.LeaveCreditDataTableViewport?.initialHeight', 'scrollCollapse: true', 'LeaveCreditDataTableViewport?.bind(initializationTable)', "topStart: null", "topEnd: null", "bottomEnd: 'paging'", "features: ['info', 'pageLength']", 'preview-year-initialization', 'reset-year-initialization', 'resetLeaveCreditYearInitialization', 'reset_fingerprint', 'addEventListener(\'click\'', 'dataRow.data(normalized).draw(false)', 'title: `Initialize leave credits for ${currentPreview.credit_year}?`', 'title: `Reset leave credits for ${currentPreview.credit_year}?`', 'error.status === 409', 'openPreview(previewButton.dataset.employeeId)', 'confirmReset'] as $contract) self::assertStringContainsString($contract, $js);
        self::assertStringContainsString("window.Swal.fire(title, message, icon)", $js);
        self::assertStringContainsString("strategy === 'annual_upfront' ? 'Annual Upfront'", $js);
        self::assertStringContainsString('Calculated Annual Grant', $js);
        self::assertStringContainsString("modalElement.addEventListener('hidden.bs.modal', resolve, { once: true })", $js);
        self::assertStringContainsString('await hideDetailsModal()', $js);
        self::assertStringContainsString('if (!result.isConfirmed) { reopenDetailsModal(); return; }', $js);
        self::assertStringContainsString("input: 'textarea'", $js);
        self::assertStringNotContainsString('enforceFocus', $js);
        self::assertStringNotContainsString("document.addEventListener('focusin'", $js);
        self::assertStringNotContainsString('window.location.reload', $js);
        self::assertStringNotContainsString('location.reload', $js);
        self::assertStringNotContainsString('Initialize All', $js);
    }
}
