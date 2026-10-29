<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Leave\LeaveWorkdayCalculator;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Models\LeaveFile;
use PHPUnit\Framework\TestCase;

final class LeaveFilingFundingContractTest extends TestCase
{
    public function test_canonical_filing_defaults_to_available_paid_credit_then_unpaid_remainder(): void
    {
        $service = $this->service();

        $funding = $service->validateRequestedFunding('Vacation Leave', 3.0, [], $this->balance(vl: 1.25));

        self::assertSame(1.25, $funding['vl']);
        self::assertSame(1.75, $funding['sl']);
        self::assertSame(0.0, $funding['sil']);
        self::assertSame(0.0, $funding['unpaid']);
        self::assertSame(3.0, $funding['total']);
    }

    public function test_canonical_filing_falls_back_to_another_pooled_bucket_when_preferred_is_empty(): void
    {
        $funding = $this->service()->validateRequestedFunding(
            'Sick Leave',
            2.0,
            [],
            $this->balance(vl: 2.0, sl: 0.0),
        );

        self::assertSame(2.0, $funding['vl']);
        self::assertSame(0.0, $funding['sl']);
        self::assertSame(0.0, $funding['unpaid']);
    }

    public function test_zero_credit_filing_is_valid_and_is_fully_unpaid(): void
    {
        $funding = $this->service()->validateRequestedFunding(
            'Vacation Leave',
            2.0,
            ['requested_vl' => 0, 'requested_sl' => 0, 'requested_sil' => 0, 'requested_unpaid' => 2.0],
            $this->balance(vl: 0, sl: 0, sil: 0),
        );

        self::assertSame(0.0, $funding['paid_total']);
        self::assertSame(2.0, $funding['unpaid']);
        self::assertSame(2.0, $funding['total']);
    }

    public function test_current_projection_uses_newly_increased_available_credit_before_approval(): void
    {
        $service = $this->service();

        $before = $service->validateRequestedFunding(
            'Vacation Leave',
            2.0,
            [],
            $this->balance(vl: 1.0, sl: 0.0, sil: 0.0),
        );
        $after = $service->validateRequestedFunding(
            'Vacation Leave',
            2.0,
            [],
            $this->balance(vl: 2.0, sl: 0.0, sil: 0.0),
        );

        self::assertSame(1.0, $before['paid_total']);
        self::assertSame(1.0, $before['unpaid']);
        self::assertSame(2.0, $after['paid_total']);
        self::assertSame(0.0, $after['unpaid']);
    }

    public function test_maternity_and_other_leave_types_use_the_pooled_fallback_order(): void
    {
        $maternity = $this->service()->validateRequestedFunding(
            'Maternity/Paternity',
            1.0,
            [],
            $this->balance(vl: 2, sl: 2, sil: 2),
        );

        $others = $this->service()->validateRequestedFunding(
            'Others',
            2.0,
            [],
            $this->balance(vl: 2, sl: 2, sil: 2),
        );

        self::assertSame(1.0, $maternity['paid_total']);
        self::assertSame(0.0, $maternity['unpaid']);
        self::assertSame(1.0, $maternity['vl']);
        self::assertSame(2.0, $others['paid_total']);
        self::assertSame(0.0, $others['unpaid']);
        self::assertSame(2.0, $others['vl']);
    }

    public function test_maternity_with_available_pooled_credit_is_paid_in_the_preview(): void
    {
        $funding = $this->service()->validateRequestedFunding(
            'Maternity/Paternity',
            1.0,
            [],
            $this->balance(vl: 37.341, sl: 0, sil: 0),
        );

        self::assertSame(1.0, $funding['paid_total']);
        self::assertSame(0.0, $funding['unpaid']);
        self::assertSame(1.0, $funding['vl']);
        self::assertSame(1.0, $funding['total']);
    }

    public function test_raw_proposal_funding_contains_paid_total_and_total_for_the_active_browser_contract(): void
    {
        $method = new \ReflectionMethod(LeaveFundingProposalService::class, 'defaultFunding');
        $method->setAccessible(true);

        $funding = $method->invoke($this->service(), 'Vacation Leave', 2.0, $this->balance(vl: 37.341, sl: 0, sil: 0));

        self::assertSame(2.0, $funding['paid_total']);
        self::assertSame(0.0, $funding['unpaid']);
        self::assertSame(2.0, $funding['total']);
        self::assertEqualsWithDelta($funding['paid_total'] + $funding['unpaid'], $funding['total'], 0.0005);

        $large = $method->invoke($this->service(), 'Vacation Leave', 74.0, $this->balance(vl: 37.341, sl: 0, sil: 0));
        self::assertSame(37.341, $large['paid_total']);
        self::assertSame(36.659, $large['unpaid']);
        self::assertSame(74.0, $large['total']);
        self::assertEqualsWithDelta($large['paid_total'] + $large['unpaid'], $large['total'], 0.0005);
    }

    /** @dataProvider universalLeaveTypeProvider */
    public function test_every_normal_leave_type_uses_sufficient_partial_and_zero_pooled_credit(
        string $leaveType,
    ): void {
        $service = $this->service();

        $sufficient = $service->validateRequestedFunding($leaveType, 1.0, [], $this->balance(vl: 5, sl: 0, sil: 0));
        $partial = $service->validateRequestedFunding($leaveType, 2.0, [], $this->balance(vl: 0, sl: 0, sil: 0.5));
        $zero = $service->validateRequestedFunding($leaveType, 1.0, [], $this->balance(vl: 0, sl: 0, sil: 0));

        self::assertSame(1.0, $sufficient['paid_total'], $leaveType);
        self::assertSame(0.0, $sufficient['unpaid'], $leaveType);
        self::assertSame(0.5, $partial['paid_total'], $leaveType);
        self::assertSame(1.5, $partial['unpaid'], $leaveType);
        self::assertSame(0.0, $zero['paid_total'], $leaveType);
        self::assertSame(1.0, $zero['unpaid'], $leaveType);
    }

    /** @return array<string, array{string}> */
    public static function universalLeaveTypeProvider(): array
    {
        return [
            'vacation' => ['Vacation Leave'],
            'sick' => ['Sick Leave'],
            'maternity' => ['Maternity/Paternity'],
            'forced' => ['Forced Leave'],
            'sil' => ['Service Incentive Leave'],
            'others' => ['Others'],
        ];
    }

    public function test_canonical_type_cannot_move_paid_funding_to_another_bucket(): void
    {
        $this->expectException(\DomainException::class);

        $this->service()->validateRequestedFunding(
            'Sick Leave',
            1.0,
            ['requested_sl' => 0, 'requested_vl' => 1.0, 'requested_unpaid' => 0],
            $this->balance(vl: 2, sl: 2),
        );
    }

    public function test_funding_total_mismatch_is_rejected_using_thousandth_precision(): void
    {
        $this->expectException(\DomainException::class);

        $this->service()->validateRequestedFunding(
            'Others',
            1.0,
            ['requested_vl' => .333, 'requested_unpaid' => .666],
            $this->balance(vl: 2),
        );
    }

    public function test_active_workflow_has_no_commutation_or_minute_allocation_side_effect(): void
    {
        $root = dirname(__DIR__, 2);
        $employeeView = file_get_contents($root.'/resources/views/pages/employee_page/filling/leave/index.blade.php');
        $dtrService = file_get_contents($root.'/app/Services/Leave/LeaveDtrEffectService.php');
        $migration = file_get_contents($root.'/database/migrations/2026_09_18_000003_create_leave_request_funding_allocations_table.php');

        self::assertIsString($employeeView);
        self::assertIsString($dtrService);
        self::assertIsString($migration);
        self::assertStringNotContainsString('Commutation', $employeeView);
        self::assertStringContainsString('OBTime', $dtrService);
        self::assertStringNotContainsString("DB::table('dtr_minute_allocations')", $dtrService);
        self::assertStringContainsString('lrf_leave_stage_version_bucket_uq', $migration);
        self::assertStringContainsString('Cannot roll back leave-request funding allocations while allocation history exists.', $migration);
    }

    public function test_leave_dtr_effect_accepts_model_carbon_dates_and_uses_immutable_date_arithmetic(): void
    {
        $service = file_get_contents(dirname(__DIR__, 2).'/app/Services/Leave/LeaveDtrEffectService.php');

        self::assertIsString($service);
        self::assertStringContainsString('CarbonInterface $after', $service);
        self::assertStringContainsString('CarbonImmutable::parse($after->toDateString())', $service);
        self::assertStringNotContainsString('private function nextWorkday(EmployeeModel $employee, string $after)', $service);
    }

    public function test_hr_approval_internal_errors_are_reported_without_raw_exception_details_in_the_ui(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root.'/app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php');
        $script = file_get_contents($root.'/public/js/transaction/dtr_filling/leave.js');

        self::assertIsString($controller);
        self::assertIsString($script);
        self::assertStringContainsString('report($exception);', $controller);
        self::assertStringContainsString('Unable to approve the leave request. Please refresh and try again.', $controller);
        self::assertStringContainsString("status === 403", $script);
        self::assertStringContainsString('Please refresh and try again.', $script);
    }

    public function test_leave_details_layout_and_actions_keep_approved_mode_read_only(): void
    {
        $root = dirname(__DIR__, 2);
        $hrView = file_get_contents($root.'/resources/views/pages/transaction/dtr_filling/leave.blade.php');
        $hrScript = file_get_contents($root.'/public/js/transaction/dtr_filling/leave.js');
        $employeeView = file_get_contents($root.'/resources/views/pages/employee_page/filling/leave/index.blade.php');
        $employeeScript = file_get_contents($root.'/public/js/employee_page/filling/leave/leave.js');
        $employeeController = file_get_contents($root.'/app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php');

        self::assertIsString($hrView);
        self::assertIsString($hrScript);
        self::assertIsString($employeeView);
        self::assertIsString($employeeScript);
        self::assertIsString($employeeController);
        self::assertStringContainsString('hr-final-edit-fields', $hrView);
        self::assertStringContainsString('hr-final-readonly', $hrView);
        self::assertStringContainsString('view_schedule_review_table', $hrView);
        self::assertStringContainsString('Employee Requested Funding', $hrView);
        self::assertStringContainsString('Final Approval Result', $hrView);
        self::assertStringContainsString('Final Total', $hrView);
        foreach (['Approved VL', 'Approved SL', 'Approved SIL', 'Others Text', 'Funding Change Reason'] as $sourceLabel) {
            self::assertStringNotContainsString($sourceLabel, $hrView);
        }
        self::assertStringContainsString("$('.hr-final-readonly').toggle(!isPending);", $hrScript);
        self::assertStringNotContainsString('DTR Applied', $hrScript);
        self::assertStringNotContainsString('DTR Applied', $employeeScript);
        self::assertStringContainsString('$dtrEffectStatus === \'Pending Legacy Recovery\'', $employeeController);
        self::assertStringContainsString('primary_funding', $employeeController);
        self::assertStringContainsString('primary_funding_label', $employeeController);
        self::assertStringContainsString('leaveDetailPrimaryFunding', $employeeView);
        self::assertStringContainsString('leaveDetailHistoricalFunding', $employeeView);
        self::assertStringContainsString('data.primary_funding', $employeeScript);
        self::assertStringContainsString('Final Approved Funding', $employeeController);
    }

    public function test_dedicated_approver_modal_uses_balanced_review_layout_without_hr_controls(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root.'/resources/views/pages/employee_page/approval/leave/index.blade.php');
        $script = file_get_contents($root.'/public/js/employee_page/approval/leave/leave.js');
        $css = file_get_contents($root.'/public/assets/css/employee_page/leaveapproval.css');

        self::assertIsString($view);
        self::assertIsString($script);
        self::assertIsString($css);
        self::assertStringContainsString('Leave Request', $view);
        self::assertStringContainsString('Schedule / DTR Preview', $view);
        self::assertStringContainsString('Funding &amp; Leave Credits', $view);
        self::assertStringContainsString('Recommendation', $view);
        self::assertStringContainsString('Number of Working Days', $view);
        self::assertStringNotContainsString('Commutation', $view);
        foreach (['approved_vl', 'approved_sl', 'approved_sil', 'approved_unpaid', 'approved_other', 'funding_reason', 'hr_remark'] as $hrControl) {
            self::assertStringNotContainsString('id="'.$hrControl.'"', $view);
        }
        self::assertStringContainsString('Approval Remark', $view);
        self::assertStringContainsString('Disapproval Reason', $view);
        self::assertStringContainsString('No ordinary Leave DTR effect is created before final HR approval.', $script);
        self::assertStringContainsString('la-request-highlight', $view);
        self::assertStringContainsString('la-recommendation-grid', $view);
        self::assertStringContainsString('grid-template-columns:repeat(2,minmax(0,1fr))', preg_replace('/\s+/', '', $css));
        self::assertStringContainsString("$('#btnApproveLeave').toggle(actionable);", $script);
        self::assertStringContainsString("$('#btnDisapproveLeave').toggle(actionable);", $script);
        self::assertStringContainsString('Paid', $view);
        self::assertStringContainsString('Unpaid', $view);
        self::assertStringNotContainsString('Paid from Pooled Credit', $view);
        self::assertStringNotContainsString('Unpaid Remainder', $view);
        self::assertStringContainsString('Current Projected Funding', $view);
        self::assertStringContainsString('Available for this request', $view);
        self::assertStringContainsString('Other active reservations', $view);
        self::assertStringNotContainsString('>SL<', $view);
        self::assertStringNotContainsString('>VL<', $view);
        self::assertStringNotContainsString('>SIL<', $view);
        self::assertStringNotContainsString('id="requested_vl"', $view);
        self::assertStringNotContainsString('id="requested_sl"', $view);
        self::assertStringNotContainsString('id="requested_sil"', $view);
    }

    public function test_operational_approval_views_use_current_projection_and_label_filing_values_as_historical(): void
    {
        $root = dirname(__DIR__, 2);
        $hrView = file_get_contents($root.'/resources/views/pages/transaction/dtr_filling/leave.blade.php');
        $hrScript = file_get_contents($root.'/public/js/transaction/dtr_filling/leave.js');
        $departmentView = file_get_contents($root.'/resources/views/pages/employee_page/approval/leave/index.blade.php');
        $departmentScript = file_get_contents($root.'/public/js/employee_page/approval/leave/leave.js');

        self::assertIsString($hrView);
        self::assertIsString($hrScript);
        self::assertIsString($departmentView);
        self::assertIsString($departmentScript);

        foreach ([$hrView, $departmentView] as $view) {
            self::assertStringContainsString('Available for this request', $view);
            self::assertStringContainsString('Other active reservations', $view);
            self::assertStringNotContainsString('Available VL', $view);
            self::assertStringNotContainsString('Available SL', $view);
            self::assertStringNotContainsString('Available SIL', $view);
        }

        self::assertStringContainsString('current_projection', $hrScript);
        self::assertStringContainsString('current_projection', $departmentScript);
        self::assertStringContainsString('Funding at Filing', $hrView);
        self::assertStringContainsString('Funding at Filing', $departmentView);
    }

    public function test_final_approval_locks_current_employee_authority_and_policy_before_repricing(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php');

        self::assertIsString($controller);
        self::assertStringContainsString('->lockForUpdate()', $controller);
        self::assertStringContainsString('current(', $controller);
        self::assertStringContainsString("'leave_credit_policy_revisions'", $controller);
        self::assertStringContainsString("'Final leave approval revalidation.'", $controller);
    }

    public function test_approval_fingerprint_changes_when_current_authority_or_balance_changes(): void
    {
        $leave = $this->createMock(LeaveFile::class);
        $attributes = [
            'id' => 11,
            'emid' => 7,
            'filingdate' => '2026-10-09',
            'noworkday' => '2.000',
        ];
        $leave->method('getAttribute')->willReturnCallback(
            static fn (string $key): mixed => $attributes[$key] ?? null,
        );
        $service = $this->service();

        $before = $this->balance(vl: 2.0, sl: 0.0, sil: 0.0) + [
            'authority_revision_id' => 10,
            'policy_revision_id' => 3,
            'available_vl_units' => 2000,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
            'available_to_file_units' => 2000,
            'reserved_total_units' => 0,
        ];
        $after = $before;
        $after['authority_revision_id'] = 11;
        $after['policy_revision_id'] = 4;
        $after['display_available_vl'] = 1.0;
        $after['available_vl_units'] = 1000;
        $after['available_to_file_units'] = 1000;

        $oldFingerprint = $service->approvalFingerprint($leave, $before, 1);
        $newFingerprint = $service->approvalFingerprint($leave, $after, 1);

        self::assertSame(64, strlen($oldFingerprint));
        self::assertNotSame($oldFingerprint, $newFingerprint);
    }

    public function test_leave_filing_does_not_disable_sil_for_credit_balance_and_guards_stale_proposals(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root.'/resources/views/pages/employee_page/filling/leave/index.blade.php');
        $script = file_get_contents($root.'/public/js/employee_page/filling/leave/leave.js');

        self::assertIsString($view);
        self::assertIsString($script);
        self::assertStringContainsString('id="leave_service_incentive" value="Service Incentive Leave">', $view);
        self::assertStringNotContainsString('value="Service Incentive Leave" disabled', $view);
        self::assertStringContainsString(".prop('disabled', !currentLeaveBalance.is_sil_aware)", $script);
        self::assertStringContainsString('proposalRequestSequence', $script);
        self::assertStringContainsString('requestedKey !== proposalKey()', $script);
        self::assertStringContainsString('Available leave credit is applied automatically.', $view);
        self::assertStringContainsString('>Paid<', $view);
        self::assertStringContainsString('>Unpaid<', $view);
        self::assertStringContainsString('>Total Leave Days<', $view);
        self::assertStringContainsString("$('#requested_paid').text(Number(funding.paid_total ?? 0).toFixed(3));", $script);
        self::assertStringContainsString("$('#requested_unpaid_display').text(Number(funding.unpaid ?? 0).toFixed(3));", $script);
        self::assertStringNotContainsString('Paid from pooled credit', $view);
        self::assertStringNotContainsString('Unpaid remainder', $view);
    }

    public function test_leave_filing_enables_half_day_for_forced_leave_and_others(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2).'/public/js/employee_page/filling/leave/leave.js');

        self::assertIsString($script);
        self::assertMatchesRegularExpression(
            "/const supported = \[\s*'Vacation Leave',\s*'Sick Leave',\s*'Forced Leave',\s*'Service Incentive Leave',\s*'Others'\s*\]\.includes\(type\);/s",
            $script,
        );
    }

    private function service(): LeaveFundingProposalService
    {
        $balance = $this->createMock(LeaveCreditBalanceService::class);
        $balance->method('bucketForFilingType')->willReturnCallback(
            static fn (string $type, array $values): ?string => match ($type) {
                'Vacation Leave' => 'vl',
                'Sick Leave' => 'sl',
                'Forced Leave' => 'vl',
                'Service Incentive Leave' => 'sil',
                default => null,
            }
        );

        return new LeaveFundingProposalService($balance, new LeaveWorkdayCalculator(new EmployeeScheduleResolver()));
    }

    private function balance(float $vl = 10.0, float $sl = 10.0, float $sil = 10.0): array
    {
        return [
            'configured' => true,
            'integrity_error' => false,
            'is_sil_aware' => true,
            'display_available_vl' => $vl,
            'display_available_sl' => $sl,
            'display_available_sil' => $sil,
        ];
    }
}
