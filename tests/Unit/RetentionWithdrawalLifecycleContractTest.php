<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class RetentionWithdrawalLifecycleContractTest extends TestCase
{
    private function read(string $relativePath): string
    {
        $contents = file_get_contents(base_path($relativePath));
        self::assertIsString($contents, "Unable to read {$relativePath}");

        return $contents;
    }

    public function test_already_ended_filing_keeps_both_outcome_controls_visible_but_disabled(): void
    {
        $view = $this->read('resources/views/pages/employee_page/filling/retention_withdrawal/index.blade.php');
        $script = $this->read('public/js/employee_page/filling/retention_withdrawal/retention_withdrawal.js');

        self::assertStringContainsString('value="continue_retention"', $view);
        self::assertStringContainsString('value="end_retention"', $view);
        self::assertStringContainsString('value="balance_only"', $view);
        self::assertStringContainsString('$radios.prop(\'disabled\', !setting || locked)', $script);
        self::assertStringContainsString('$radios.prop(\'checked\', false)', $script);
        self::assertStringContainsString("setting?.explicitly_ended", $script);
        self::assertStringContainsString('can_choose_outcome', $script);
    }

    public function test_completed_source_uses_disabled_unchecked_balance_withdrawal_workflow(): void
    {
        $controller = $this->read('app/Http/Controllers/Employee_Pages/EmployeeRetentionWithdrawalFilingController.php');
        $service = $this->read('app/Services/EmployeeRetentionService.php');
        $script = $this->read('public/js/employee_page/filling/retention_withdrawal/retention_withdrawal.js');
        $view = $this->read('resources/views/pages/employee_page/filling/retention_withdrawal/index.blade.php');

        self::assertStringContainsString('return $setting->isPayrollCollectible();', $service);
        self::assertStringContainsString("'can_choose_outcome' => \$canChooseOutcome", $controller);
        self::assertStringContainsString("'balance_only' => !\$canChooseOutcome", $controller);
        self::assertStringContainsString("status === 'completed'", $script);
        self::assertStringContainsString('$radios.prop(\'checked\', false)', $script);
        self::assertStringContainsString("type === 'balance_only' ? 'Remaining Balance Withdrawal'", $script);
        self::assertStringContainsString('value="continue_retention"', $view);
        self::assertStringContainsString('value="end_retention"', $view);
        self::assertStringContainsString("TYPE_BALANCE_ONLY", $service);
    }

    public function test_natural_completion_print_uses_actual_final_schedule(): void
    {
        $service = $this->read('app/Services/RetentionWithdrawalPrintService.php');

        self::assertStringContainsString('STATUS_COMPLETED', $service);
        self::assertStringContainsString("where('status', 'deducted')->last()", $service);
        self::assertStringContainsString('final actual canonical schedule', $service);
    }

    public function test_print_contract_separates_current_request_checkboxes_from_duration_history(): void
    {
        $view = $this->read('resources/views/pages/print/retention_withdrawal_print.blade.php');
        $service = $this->read('app/Services/RetentionWithdrawalPrintService.php');

        self::assertStringContainsString('DURATION', $view);
        self::assertStringContainsString("withdrawal->withdrawal_type === 'continue_retention'", $view);
        self::assertStringContainsString("withdrawal->withdrawal_type === 'end_retention'", $view);
        self::assertStringContainsString('TYPE_BALANCE_ONLY', $service);
        self::assertStringNotContainsString('RETENTION SOURCE:', $view);
        self::assertStringNotContainsString('BALANCE BEFORE WITHDRAWAL:', $view);
        self::assertStringNotContainsString('EFFECTIVE RETENTION END:', $view);
    }

    public function test_explicit_end_is_distinct_from_natural_completion_and_has_a_neutral_type(): void
    {
        $model = $this->read('app/Models/EmployeeRetentionSetting.php');
        $withdrawal = $this->read('app/Models/EmployeeRetentionWithdrawalRequest.php');
        $service = $this->read('app/Services/EmployeeRetentionService.php');

        self::assertStringContainsString("STATUS_COMPLETED = 'completed'", $model);
        self::assertStringContainsString("STATUS_ENDED = 'ended'", $model);
        self::assertStringContainsString('$this->status === self::STATUS_ENDED', $model);
        self::assertStringContainsString("TYPE_BALANCE_ONLY = 'balance_only'", $withdrawal);
        self::assertStringContainsString('Only a remaining-balance withdrawal is allowed.', $service);
        self::assertStringContainsString('withdrawal_end_retention_released', $service);
    }
}
