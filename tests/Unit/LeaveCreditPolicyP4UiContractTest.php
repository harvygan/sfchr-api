<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class LeaveCreditPolicyP4UiContractTest extends TestCase
{
    private function read(string $path): string
    {
        $contents = file_get_contents(dirname(__DIR__, 2).'/'.$path);
        self::assertIsString($contents);

        return $contents;
    }

    public function test_override_page_uses_the_accepted_datatable_and_modal_contract(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policy_overrides/index.blade.php');
        self::assertStringContainsString('Employee Policy Overrides', $view);
        self::assertStringContainsString('Search overrides...', $view);
        self::assertStringNotContainsString('Company fallback', $view);
        self::assertStringNotContainsString('override-note', $view);
        self::assertStringContainsString('leaveCreditPolicyOverridesTable', $view);
        self::assertSame(6, substr_count($view, '<th class='));
        self::assertStringContainsString('.dt-scroll-body', $view);
        self::assertStringContainsString('dt-bottom-host', $view);
        self::assertStringNotContainsString('table-responsive override-table-shell', $view);
    }

    public function test_override_actions_update_one_live_datatable_instance_without_reload(): void
    {
        $script = $this->read('public/js/setup/leave_credit_policy_overrides.js');
        self::assertStringContainsString('assignmentTable = initializeDataTable();', $script);
        self::assertStringContainsString('data: assignments', $script);
        self::assertStringContainsString('rowId:', $script);
        self::assertStringContainsString('row.add(normalized).draw(false)', $script);
        self::assertStringContainsString('row.data(normalized).draw(false)', $script);
        self::assertStringContainsString('row.remove().draw(false)', $script);
        self::assertStringContainsString("closest('.edit-policy-override')", $script);
        self::assertStringContainsString('search(search.value).draw()', $script);
        self::assertStringContainsString('paging: true', $script);
        self::assertStringContainsString('pageLength: 10', $script);
        self::assertStringContainsString('lengthMenu: [10, 25, 50, 100]', $script);
        self::assertStringContainsString('scrollX: true', $script);
        self::assertStringContainsString('scrollY:', $script);
        self::assertStringContainsString('scrollCollapse: true', $script);
        self::assertStringContainsString('LeaveCreditDataTableViewport?.bind(assignmentTable)', $script);
        self::assertStringContainsString('topStart: null', $script);
        self::assertStringContainsString('bottomStart: null', $script);
        self::assertStringContainsString('bottomEnd: null', $script);
        self::assertStringContainsString('LeaveCreditDataTableFooter?.bind(dataTable)', $script);
        self::assertStringContainsString("alert(wasEditing ? 'Updated' : 'Saved'", $script);
        self::assertStringContainsString("title: 'Clear employee policy override?'", $script);
        self::assertStringNotContainsString('window.location.reload', $script);
        self::assertStringNotContainsString('location.reload', $script);
        self::assertStringNotContainsString('toast: true', $script);
    }

    public function test_override_ui_accepts_active_monthly_or_annual_policies(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policy_overrides/index.blade.php');
        $script = $this->read('public/js/setup/leave_credit_policy_overrides.js');

        self::assertStringContainsString('active Monthly or Annual', $view);
        self::assertStringContainsString("policy.accrual_method === 'annual_upfront'", $script);
        self::assertStringContainsString('Annual Upfront', $script);
    }

    public function test_employee_override_picker_is_searchable_and_preserves_the_editing_employee(): void
    {
        $view = $this->read('resources/views/pages/setup/leave_credit_policy_overrides/index.blade.php');
        $script = $this->read('public/js/setup/leave_credit_policy_overrides.js');

        self::assertStringContainsString('id="overrideEmployee"', $view);
        self::assertStringContainsString('syncEmployeeOptions(selectedId)', $script);
        self::assertStringContainsString("placeholder: 'Search employee...'", $script);
        self::assertStringContainsString('dropdownParent:', $script);
        self::assertStringContainsString('Number(employee.id) === Number(selectedId)', $script);
        self::assertStringContainsString('Only active employees without an override are available for new assignments.', $script);
        self::assertStringNotContainsString('.sort((left, right) => String(left.name).localeCompare(String(right.name)))', $script);
    }

    public function test_override_controller_formats_employee_names_last_name_first(): void
    {
        $controller = $this->read('app/Http/Controllers/Pages/Setup/LeaveCreditPolicyOverrideController.php');

        self::assertStringContainsString("'name' => \$lastName !== ''", $controller);
        self::assertStringContainsString("trim(\$lastName . (\$givenNames !== '' ? ', '.\$givenNames : ''))", $controller);
    }
}
