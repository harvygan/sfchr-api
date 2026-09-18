<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Leave\LeaveCreditBalanceService;
use App\Support\Leave\LeaveCreditActiveLifecycleScope;
use App\Support\Leave\LeaveCreditBucketBalanceCalculator;
use PHPUnit\Framework\TestCase;

final class LeaveCreditPhaseBContractTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function test_primary_leave_surfaces_use_the_authoritative_service(): void
    {
        foreach ([
            'app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php',
            'app/Http/Controllers/Pages/Transactions/Employee/LeaveCreditController.php',
            'app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php',
        ] as $path) {
            self::assertStringContainsString(
                'LeaveCreditBalanceService',
                $this->source($path),
                $path.' must use the shared leave-credit service.'
            );
        }

        self::assertStringNotContainsString(
            '$employee->leaveCreditBalance',
            $this->source('app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php')
        );
    }

    public function test_employee_filing_ui_exposes_authoritative_available_balances_and_three_decimal_inputs(): void
    {
        $view = $this->source('resources/views/pages/employee_page/filling/leave/index.blade.php');
        $script = $this->source('public/js/employee_page/filling/leave/leave.js');

        self::assertStringContainsString('Available to File', $view);
        self::assertStringContainsString('id="available_vl"', $view);
        self::assertStringContainsString('id="available_sl"', $view);
        self::assertStringContainsString('step="0.001"', $view);
        self::assertStringContainsString("$('#leave_vacation').prop('disabled', vlUnavailable)", $script);
        self::assertStringContainsString("$('#leave_forced').prop('disabled', currentLeaveBalance.is_sil_aware ? silUnavailable : vlUnavailable)", $script);
        self::assertStringContainsString("$('#leave_sick').prop('disabled', slUnavailable)", $script);
    }

    public function test_employee_filing_total_is_domain_aware_and_history_reversal_is_user_operable(): void
    {
        $controller = $this->source('app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php');
        $filingScript = $this->source('public/js/employee_page/filling/leave/leave.js');
        $historyController = $this->source('app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditMonetizationHistory.php');
        $historyView = $this->source('resources/views/pages/report/LeaveCredit/monetization_history.blade.php');
        $historyScript = $this->source('public/js/report/LeaveCredit/monetization_history.js');
        $routes = $this->source('routes/web.php');
        $ribbon = $this->source('resources/views/shared/ribbon-sub.blade.php');

        self::assertStringContainsString('$isSilAware', $controller);
        self::assertStringContainsString('available_total_all_buckets', $controller);
        self::assertStringContainsString("'available_total' => round((float) \$availableTotal, 3)", $controller);
        self::assertStringContainsString("'remaining_total' => \$remainingTotal", $controller);
        self::assertStringContainsString('const sil = parseFloat', $filingScript);
        self::assertStringContainsString('total = sl + vl + sil;', $filingScript);
        self::assertStringContainsString('LeaveCreditMonetizationService', $historyController);
        self::assertStringContainsString("'reason' => ['required', 'string', 'max:1000']", $historyController);
        self::assertStringContainsString("permission:adjust leave credits", $routes);
        self::assertStringContainsString('<th>Actions</th>', $historyView);
        self::assertStringContainsString('Reverse monetization event?', $historyScript);
        self::assertStringContainsString("type: 'POST'", $historyScript);
        self::assertStringContainsString('reason }', $historyScript);
        self::assertStringContainsString('/report/LeaveCredit/monetization-history', $ribbon);
    }

    public function test_transaction_balance_table_uses_strategy_neutral_authoritative_labels(): void
    {
        $view = $this->source('resources/views/pages/transaction/employee/leave_credit.blade.php');

        foreach ([
            'Policy / Strategy',
            'Earned<br>VL / SL',
            'Consumed<br>VL / SL',
            'Adjustments<br>VL / SL',
            'Remaining<br>VL / SL',
            'Available<br>VL / SL',
            'Remaining<br>Leave Value',
            'Effectivity',
            'As Of',
        ] as $label) {
            self::assertStringContainsString($label, $view);
        }

        self::assertStringNotContainsString('Projected Year<br>Accrual', $view);
        self::assertStringNotContainsString('Projected Year<br>Entitlement', $view);
    }

    public function test_transaction_rows_mark_policy_snapshots_read_only_and_keep_legacy_editor_scoped(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/Employee/LeaveCreditController.php');
        $script = $this->source('public/js/transaction/employee/leave_credit.js');

        foreach (['source_label', 'policy_name', 'accrual_method_label', 'earned_vl', 'consumed_vl', 'adjustment_vl', 'editable', "'source' => " . '$source'] as $field) {
            self::assertStringContainsString($field, $controller);
        }
        self::assertStringContainsString("'editable' => " . '$source' . " !== 'policy'", $controller);
        self::assertStringContainsString('row.editable !== false', $script);
        self::assertStringContainsString('data-source="${source}"', $script);
        self::assertStringContainsString('data-editable="true"', $script);
        self::assertStringContainsString('.lc-field[data-editable="true"]', $script);
        self::assertStringNotContainsString('updateComputedFields', $script);
    }

    public function test_transaction_balance_table_disables_datatables_processing_indicator(): void
    {
        $script = $this->source('public/js/transaction/employee/leave_credit.js');

        self::assertStringContainsString('processing: false,', $script);
        self::assertStringNotContainsString('setLeaveTableProcessing', $script);
        self::assertStringNotContainsString('leaveDT.processing(', $script);
        self::assertStringContainsString('ajaxRequestCompat({', $script);
        self::assertStringContainsString('url: ROUTES.list,', $script);
        self::assertStringContainsString('const rows = res.data || [];', $script);
        self::assertStringContainsString("setAutoSaveStatus('Failed to load', 'error');", $script);
    }

    public function test_cross_year_credit_leave_and_final_approval_revalidation_are_enforced(): void
    {
        $filing = $this->source('app/Http/Controllers/Employee_Pages/EmployeeLeaveController.php');
        $approval = $this->source('app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php');

        self::assertStringContainsString('must be filed as separate requests for each year', $filing);
        self::assertStringContainsString('assertFinalLeaveCreditAvailability', $approval);
        self::assertStringContainsString('lockForUpdate()', $filing);
        self::assertStringContainsString('lockForUpdate()', $approval);
    }

    public function test_no_phase_b_migration_was_added(): void
    {
        $migrationNames = array_map('basename', glob($this->root.'/database/migrations/*leave*credit*.php') ?: []);

        self::assertSame([], array_values(array_filter(
            $migrationNames,
            static fn (string $name): bool => str_contains($name, 'phase_b')
                || str_contains($name, 'authoritative_leave')
        )));
    }

    public function test_leave_day_precision_is_normalized_to_three_decimals(): void
    {
        $service = new LeaveCreditBalanceService(
            new LeaveCreditBucketBalanceCalculator(),
            new LeaveCreditActiveLifecycleScope(),
        );

        self::assertSame(500, $service->toUnits('0.500'));
        self::assertSame(500, $service->toUnits('.500'));
        self::assertSame(250, $service->toUnits('0.250'));
        self::assertSame(-1250, $service->toUnits('-1.250'));
        self::assertSame(.5, $service->fromUnits(500));
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents($this->root.'/'.$relativePath);
        self::assertNotFalse($source, 'Unable to read '.$relativePath);

        return $source;
    }
}
