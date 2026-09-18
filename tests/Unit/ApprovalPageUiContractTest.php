<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class ApprovalPageUiContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_leave_and_official_business_view_actions_use_shared_unclipped_sizing(): void
    {
        $root = dirname(__DIR__, 2);
        $leave = file_get_contents($root . '/resources/views/pages/employee_page/approval/leave/index.blade.php');
        $officialBusiness = file_get_contents($root . '/resources/views/pages/employee_page/approval/official_business/index.blade.php');
        $styles = file_get_contents($root . '/public/assets/css/employee_page/approval-actions.css');

        self::assertIsString($leave);
        self::assertIsString($officialBusiness);
        self::assertIsString($styles);
        self::assertStringContainsString('approval-actions.css', $leave);
        self::assertStringContainsString('approval-actions.css', $officialBusiness);
        self::assertStringContainsString('class="btn btn-primary btn-sm la-action-btn btn-view-leave"', $root === '' ? '' : file_get_contents($root . '/public/js/employee_page/approval/leave/leave.js'));
        self::assertStringContainsString('class="btn btn-primary btn-sm oba-action-btn btn-view-ob"', file_get_contents($root . '/public/js/employee_page/approval/official_business/official_business.js'));
        self::assertStringContainsString('min-width: 72px', $styles);
        self::assertStringContainsString('white-space: nowrap', $styles);
    }

    public function test_travel_pass_disapproval_label_preserves_existing_handler_and_route(): void
    {
        $root = dirname(__DIR__, 2);
        $script = file_get_contents($root . '/public/js/employee_page/approval/travel_pass/travel_pass.js');
        $view = file_get_contents($root . '/resources/views/pages/employee_page/approval/travel_order/index.blade.php');

        self::assertIsString($script);
        self::assertIsString($view);
        self::assertStringContainsString('class="btn btn-outline-danger btn-reject"', $script);
        self::assertStringContainsString("confirmButtonText: 'Disapprove'", $script);
        self::assertStringContainsString('> Disapprove</button>', $script);
        self::assertStringContainsString("reject: @json(route('employee_page.approval.travel_pass.reject'", $view);
        self::assertStringContainsString("'.btn-reject'", $script);
    }

    public function test_approval_detail_payloads_use_centralized_position_presentation(): void
    {
        $controllers = [
            'app/Http/Controllers/Employee_Pages/EmployeeLeaveApprovalController.php',
            'app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOfficialBusinessApprovalController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOvertimeRequestApprovalController.php',
            'app/Http/Controllers/Employee_Pages/EmployeeOvertimeClaimApprovalController.php',
        ];

        foreach ($controllers as $controller) {
            $source = $this->read($controller);
            self::assertStringContainsString('displayPositionTitle()', $source, $controller);
            self::assertDoesNotMatchRegularExpression(
                "/['\"]designation['\"]\s*=>\s*\$[^\n]*\?->designation/",
                $source,
                $controller
            );
        }
    }

    public function test_overtime_claim_name_and_position_use_the_same_request_employee(): void
    {
        $source = $this->read('app/Http/Controllers/Employee_Pages/EmployeeOvertimeClaimApprovalController.php');

        self::assertStringContainsString('$requestEmployee = $row->employee ?? $row->employeeByDtr;', $source);
        self::assertStringContainsString("'employee_name'      => \$requestEmployee?->full_name", $source);
        self::assertStringContainsString("'employee_code'      => \$requestEmployee?->ecode", $source);
        self::assertStringContainsString("'designation'        => \$requestEmployee?->displayPositionTitle()", $source);
        self::assertStringNotContainsString("'designation'        => \$row->employee?->designation", $source);
    }

    public function test_known_approval_presentation_files_do_not_expose_reject_vocabulary(): void
    {
        $presentationFiles = [
            'public/js/employee_page/approval/leave/leave.js',
            'public/js/employee_page/approval/official_business/official_business.js',
            'public/js/employee_page/approval/travel_pass/travel_pass.js',
            'public/js/employee_page/approval/travel_order/travel_order.js',
            'public/js/employee_page/approval/overtime_request/overtime_request.js',
            'public/js/employee_page/approval/overtime_claim/overtime_claim.js',
            'public/js/employee_page/approval/service_charge/service_charge.js',
            'public/js/employee_page/retention/retention_approvals.js',
            'public/js/employee_page/approval/retention_requests/retention_requests.js',
            'public/js/employee_page/approval/retention_withdrawals/retention_withdrawals.js',
            'public/js/employee_page/approval/cash_advance_requests/cash_advance_requests.js',
            'public/js/employee_page/approval/government_loans.js',
            'public/js/transaction/cash_advance.js',
            'public/js/transaction/government_loans.js',
            'public/js/transaction/retention_requests.js',
            'public/js/transaction/retention_withdrawals.js',
        ];

        foreach ($presentationFiles as $file) {
            $source = $this->read($file);
            self::assertDoesNotMatchRegularExpression('/>\s*Reject(?:ed|ing)?(?:\s+Request)?\s*</i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/(?:title|inputLabel|confirmButtonText)\s*:\s*[\'\"](?:Reject|Rejection)/i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/Swal\.fire\(\s*[\'\"]Rejected/i', $source, $file);
            self::assertDoesNotMatchRegularExpression('/\b(?:Unable|Failed) to reject\b/i', $source, $file);
        }
    }

    public function test_rejected_filter_values_are_preserved_but_displayed_as_disapproved(): void
    {
        $views = [
            'resources/views/pages/employee_page/filling/cash_advance/index.blade.php',
            'resources/views/pages/employee_page/payables/index.blade.php',
            'resources/views/pages/employee_page/retention/approvals.blade.php',
            'resources/views/pages/transaction/cash_advance.blade.php',
            'resources/views/pages/transaction/employee_account_charges.blade.php',
            'resources/views/pages/transaction/government_loans.blade.php',
            'resources/views/pages/transaction/retention_requests.blade.php',
            'resources/views/pages/transaction/retention_withdrawals.blade.php',
        ];

        foreach ($views as $view) {
            $source = $this->read($view);
            self::assertStringContainsString('value="rejected">Disapproved</option>', $source, $view);
            self::assertStringNotContainsString('value="rejected">Rejected</option>', $source, $view);
        }
    }

    public function test_disapprove_copy_keeps_internal_reject_routes_and_fields(): void
    {
        $travelPassScript = $this->read('public/js/employee_page/approval/travel_pass/travel_pass.js');
        $governmentLoanView = $this->read('resources/views/pages/employee_page/approval/government_loans/index.blade.php');
        $cashAdvanceView = $this->read('resources/views/pages/transaction/cash_advance.blade.php');

        self::assertStringContainsString("title: 'Disapprove Travel Pass?'", $travelPassScript);
        self::assertStringContainsString("inputLabel: 'Disapproval Reason'", $travelPassScript);
        self::assertStringContainsString('C.reject', $travelPassScript);
        self::assertStringContainsString("government_loans.reject", $governmentLoanView);
        self::assertStringContainsString('name="rejection_reason"', $cashAdvanceView);
        self::assertStringContainsString('>Disapprove</button>', $cashAdvanceView);
    }
}
