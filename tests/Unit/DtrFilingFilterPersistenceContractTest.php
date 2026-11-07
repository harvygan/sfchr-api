<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DtrFilingFilterPersistenceContractTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_shared_filter_state_is_versioned_user_scoped_and_expiring(): void
    {
        $helper = $this->read('public/js/shared/filter_state.js');

        self::assertStringContainsString("'hrmis.filters.v2'", $helper);
        self::assertStringContainsString('userId', $helper);
        self::assertStringContainsString('pageKey', $helper);
        self::assertStringContainsString('90 * 24 * 60 * 60 * 1000', $helper);
        self::assertStringContainsString('localStorage', $helper);
        self::assertStringContainsString('JSON.parse', $helper);
    }

    public function test_phase_one_dtr_pages_have_independent_state_keys_and_reset_controls(): void
    {
        $pages = [
            ['resources/views/pages/transaction/dtr_filling/ob_time.blade.php', 'dtr.ob_time', 'obResetFilters'],
            ['resources/views/pages/transaction/dtr_filling/leave.blade.php', 'dtr.leave', 'leaveResetFilters'],
            ['resources/views/pages/transaction/dtr_filling/overtime_request.blade.php', 'dtr.overtime_request', 'otrResetFilters'],
            ['resources/views/pages/transaction/travel_pass.blade.php', 'dtr.travel_pass', 'tpResetFilters'],
            ['resources/views/pages/transaction/dtr_filling/service_charge.blade.php', 'dtr.service_charge', 'scResetFilters'],
        ];

        foreach ($pages as [$path, $key, $resetId]) {
            $view = $this->read($path);
            self::assertStringContainsString($key, $view);
            self::assertStringContainsString($resetId, $view);
            self::assertStringContainsString('js/shared/filter_state.js', $view);
        }
    }

    public function test_legacy_report_dtr_pages_do_not_share_state_with_transaction_pages(): void
    {
        $reportViews = [
            ['resources/views/pages/report/DTRFilling/leave.blade.php', 'report.dtr.leave', 'dtr.leave'],
            ['resources/views/pages/report/DTRFilling/OverTimeRequest.blade.php', 'report.dtr.overtime_request', 'dtr.overtime_request'],
            ['resources/views/pages/report/travel_pass.blade.php', 'report.dtr.travel_pass', 'dtr.travel_pass'],
        ];

        foreach ($reportViews as [$path, $reportKey, $transactionKey]) {
            $view = $this->read($path);
            self::assertStringContainsString($reportKey, $view);
            self::assertStringNotContainsString("pageKey: '{$transactionKey}'", $view);
        }
    }

    public function test_dtr_backend_contracts_validate_status_dates_and_organization_scope(): void
    {
        $leave = $this->read('app/Http/Controllers/Pages/Report/DtrFilling/DtrFillingLeaveController.php');
        $overtime = $this->read('app/Http/Controllers/Pages/Report/DtrFilling/DtrFillingOvertimeRequestController.php');
        $ob = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/ObTimeController.php');
        $travel = $this->read('app/Http/Controllers/Pages/Transactions/TravelPassController.php');
        $serviceCharge = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/ServiceChargeFilingController.php');

        self::assertStringContainsString("'status'     => ['nullable', 'in:pending,approved,disapproved']", $leave);
        self::assertStringContainsString('leaveStatus', $leave);
        self::assertStringContainsString('department_approver', $overtime);
        self::assertStringContainsString('datefiling', $overtime);
        self::assertStringContainsString('applyStatusFilter', $ob);
        self::assertStringContainsString("whereDate('travel_date'", $travel);
        self::assertStringContainsString("'branch_id' => ['nullable', 'integer', 'exists:combranch,id']", $serviceCharge);
        self::assertStringNotContainsString('does not belong to the selected Branch', $serviceCharge);
        self::assertStringContainsString("where('branch', (int) \$validated['branch_id'])", $serviceCharge);
        self::assertStringContainsString("where('dept', (int) \$validated['department_id'])", $serviceCharge);
    }

    public function test_visible_transaction_dtr_views_render_the_phase_one_filter_contract(): void
    {
        $leave = $this->read('resources/views/pages/transaction/dtr_filling/leave.blade.php');
        $overtime = $this->read('resources/views/pages/transaction/dtr_filling/overtime_request.blade.php');
        $travel = $this->read('resources/views/pages/transaction/travel_pass.blade.php');
        $ob = $this->read('resources/views/pages/transaction/dtr_filling/ob_time.blade.php');
        $serviceCharge = $this->read('resources/views/pages/transaction/dtr_filling/service_charge.blade.php');

        foreach ([$leave, $overtime, $travel, $ob] as $view) {
            foreach (['From', 'To', 'Status', 'Branch', 'Department', 'Reset Filters'] as $label) {
                self::assertStringContainsString($label, $view);
            }
            self::assertStringContainsString('js/shared/filter_state.js', $view);
        }

        self::assertStringContainsString('sc-filter-row', $serviceCharge);
        self::assertStringContainsString('filterScheduleType', $serviceCharge);
        self::assertStringContainsString('filterPeriod', $serviceCharge);
        self::assertStringContainsString('filterStatus', $serviceCharge);
        self::assertStringContainsString('filterBranch', $serviceCharge);
        self::assertStringContainsString('filterDepartment', $serviceCharge);
        self::assertStringContainsString('scResetFilters', $serviceCharge);
    }

    public function test_ob_time_department_filter_is_independent_and_does_not_reenter_select2_opening(): void
    {
        $script = $this->read('public/js/transaction/dtr_filling/ob_time.js');

        self::assertStringNotContainsString('syncObDepartmentOptions', $script);
        self::assertStringNotContainsString("select2:opening.obFilters", $script);
        self::assertStringContainsString("select2:clear.obFilters", $script);
        self::assertStringContainsString("placeholder: 'All Departments'", $script);
    }

    public function test_service_charge_uses_compact_desktop_grid_and_responsive_fallback(): void
    {
        $css = $this->read('public/assets/css/employee_page/service_charge.css');

        self::assertStringContainsString('grid-template-columns:repeat(8, minmax(0, 1fr));', $css);
        self::assertStringContainsString('@media (max-width: 1399.98px)', $css);
        self::assertStringContainsString('@media (max-width: 767.98px)', $css);
    }

    public function test_visible_transaction_dtr_views_no_longer_render_obsolete_status_tabs(): void
    {
        $leave = $this->read('resources/views/pages/transaction/dtr_filling/leave.blade.php');
        $overtime = $this->read('resources/views/pages/transaction/dtr_filling/overtime_request.blade.php');
        $overtimeScript = $this->read('public/js/transaction/dtr_filling/overtime_request.js');

        foreach (['id="tab-pending"', 'id="tab-approved"', 'id="tab-disapproved"', 'leaveTabs', 'data-bs-toggle="tab"'] as $text) {
            self::assertStringNotContainsString($text, $leave);
        }

        foreach (['id="tab-otr-req"', 'id="tab-otr-approved"', 'otReqTabs', 'data-bs-toggle="tab"'] as $text) {
            self::assertStringNotContainsString($text, $overtime);
        }

        self::assertStringContainsString('id="leaveTable"', $leave);
        self::assertStringContainsString('id="otrTableReq"', $overtime);
        self::assertStringContainsString('processing_status', $overtimeScript);
    }

    public function test_visible_transaction_dtr_controllers_apply_filter_validation(): void
    {
        $leave = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php');
        $overtime = $this->read('app/Http/Controllers/Pages/Transactions/DtrFilling/OvertimeRequestController.php');
        $travel = $this->read('app/Http/Controllers/Pages/Transactions/TravelPassController.php');

        self::assertStringContainsString("'status'     => ['nullable', 'in:pending,approved,disapproved']", $leave);
        self::assertStringContainsString('applyUnifiedStatusFilter', $leave);
        self::assertStringNotContainsString('does not belong to the selected Branch', $leave);
        self::assertStringContainsString("'status'     => ['nullable', 'in:department_approver,selected_approver,approved,deleted']", $overtime);
        self::assertStringContainsString('processingStatus', $overtime);
        self::assertStringNotContainsString('does not belong to the selected Branch', $overtime);
        self::assertStringContainsString("'status'=>['nullable','in:pending,approved,rejected']", $travel);
    }
}
