<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class LeaveCreditPolicyP3UiContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__, 2).'/'.$relativePath);
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_policy_page_uses_compact_grouped_table_and_responsive_controls(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policies/index.blade.php');

        self::assertStringContainsString('policy-management-panel', $view);
        self::assertStringContainsString('policy-default-layout', $view);
        self::assertStringContainsString('policy-list-card', $view);
        self::assertStringNotContainsString('policy-toolbar-card', $view);
        self::assertStringNotContainsString('policy-default-card', $view);
        self::assertStringContainsString('Accrual / Credits', $view);
        self::assertStringContainsString('Status / Default', $view);
        self::assertSame(6, substr_count($view, '<th '));
        self::assertStringContainsString('id="leaveCreditPoliciesTable"', $view);
        self::assertStringContainsString('id="leaveCreditPoliciesBody"', $view);
        self::assertStringContainsString("'searchId' => 'leaveCreditPolicySearch'", $view);
        self::assertStringContainsString("'searchPlaceholder' => 'Search policies...'", $view);
        self::assertStringNotContainsString('policy-empty-row', $view);
        self::assertStringContainsString('policy-default-controls', $view);
        self::assertStringContainsString('Employee overrides and year initialization are managed in their dedicated module sections.', $view);
        self::assertStringContainsString('.dt-scroll-body', $view);
        self::assertStringContainsString('overflow-x: auto !important', $view);
        self::assertStringContainsString('overflow-y: auto !important', $view);
        self::assertStringNotContainsString('class="table-responsive policy-table-responsive"', $view);
        self::assertStringContainsString('defaultPolicyId:', $view);
        self::assertStringContainsString('min-width: 1040px', $view);
    }

    public function test_policy_actions_use_sweetalert_feedback_and_update_in_place(): void
    {
        $script = $this->read('public/js/setup/leave_credit_policies.js');

        self::assertStringContainsString('window.Swal.fire', $script);
        self::assertStringContainsString('Policy created successfully.', $script);
        self::assertStringContainsString('Policy updated successfully.', $script);
        self::assertStringContainsString('Company default policy updated successfully.', $script);
        self::assertStringContainsString('Company default policy cleared successfully.', $script);
        self::assertStringContainsString('return window.Swal.fire(title, message, icon);', $script);
        self::assertStringContainsString("showSuccess('Saved'", $script);
        self::assertStringNotContainsString('toast: true', $script);
        self::assertStringNotContainsString("position: 'top-end'", $script);
        self::assertStringNotContainsString('timer: 1600', $script);
        self::assertStringContainsString("error?.status === 422 ? 'Validation Error' : 'Error'", $script);
        self::assertSame(0, substr_count($script, 'window.location.reload'));
        self::assertSame(0, substr_count($script, 'location.reload'));
        self::assertStringContainsString('showCancelButton: true', $script);
        self::assertStringContainsString('Clear company default policy?', $script);
        self::assertStringContainsString('DataTable({', $script);
        self::assertStringContainsString('paging: true', $script);
        self::assertStringContainsString('searching: true', $script);
        self::assertStringContainsString('ordering: true', $script);
        self::assertStringContainsString('pageLength: 10', $script);
        self::assertStringContainsString('lengthMenu: [10, 25, 50, 100]', $script);
        self::assertStringContainsString('scrollX: true', $script);
        self::assertStringContainsString('scrollY: window.LeaveCreditDataTableViewport?.initialHeight', $script);
        self::assertStringContainsString('LeaveCreditDataTableViewport?.bind(policyTable)', $script);
        self::assertStringContainsString('scrollCollapse: true', $script);
        self::assertStringContainsString('emptyTable: \'No leave-credit policies configured yet.\'', $script);
        self::assertStringContainsString('rowId:', $script);
        self::assertStringContainsString('policyTable = initializePolicyDataTable();', $script);
        self::assertStringContainsString('row.add(normalized)', $script);
        self::assertStringContainsString('row.data(normalized)', $script);
        self::assertStringContainsString('updateDefaultState', $script);
        self::assertStringContainsString('syncDefaultSelector', $script);
        self::assertStringContainsString("closest('.edit-leave-credit-policy')", $script);
        self::assertStringContainsString("closest('.delete-leave-credit-policy')", $script);
        self::assertStringContainsString("method: 'DELETE'", $script);
        self::assertStringContainsString('draw(false)', $script);
        self::assertStringContainsString('layout: {', $script);
        self::assertStringContainsString('topStart: null', $script);
        self::assertStringContainsString('topEnd: null', $script);
        self::assertStringNotContainsString("topStart: 'pageLength'", $script);
        self::assertStringNotContainsString("topEnd: 'search'", $script);
        self::assertStringContainsString('layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null }', $script);
        self::assertStringContainsString('LeaveCreditDataTableFooter?.bind(dataTable)', $script);
        self::assertStringContainsString('entries per page', $script);
        self::assertStringNotContainsString('dom:', $script);
        self::assertStringContainsString('policyTable.search(input.value).draw()', $script);
        self::assertStringContainsString('bindPolicySearch', $script);
    }

    public function test_annual_upfront_is_presented_as_operational_policy_configuration(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policies/index.blade.php');
        $script = $this->read('public/js/setup/leave_credit_policies.js');

        self::assertStringContainsString('ACCRUAL_ANNUAL_UPFRONT', $view);
        self::assertStringContainsString('Annual Upfront Default', $view);
        self::assertStringContainsString("['monthly', 'annual_upfront']", $script);
        self::assertStringContainsString("policy.accrual_method === 'annual_upfront'", $script);
        self::assertStringNotContainsString('Configuration only', $script);
    }

    public function test_policy_page_exposes_remaining_value_and_dtr_conversion_controls(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policies/index.blade.php');
        $script = $this->read('public/js/setup/leave_credit_policies.js');

        foreach ([
            'Remaining Leave Value',
            'Select which nonnegative Remaining balances contribute',
            'Vacation Leave (VL)',
            'Sick Leave (SL)',
            'Service Incentive Leave (SIL)',
            'DTR Leave Credit Conversion',
            'eligible Leave Credit buckets are frozen in each employee year snapshot.',
            'One frozen eligible set is copied into each new snapshot.',
            'Each posting still selects exactly one eligible bucket.',
            'Eligible Leave Credit Buckets',
        ] as $label) {
            self::assertStringContainsString($label, $view);
        }
        foreach ([
            'remaining_value_eligible_vl',
            'remaining_value_eligible_sl',
            'remaining_value_eligible_sil',
            'dtr_leave_credit_conversion_enabled',
            'dtr_leave_credit_conversion_bucket',
        ] as $field) {
            self::assertStringContainsString($field, $script);
        }
    }
}
