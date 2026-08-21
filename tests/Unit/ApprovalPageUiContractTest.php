<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

class ApprovalPageUiContractTest extends TestCase
{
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
}
