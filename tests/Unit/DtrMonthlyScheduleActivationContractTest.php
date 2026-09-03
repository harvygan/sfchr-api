<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrMonthlyScheduleActivationContractTest extends TestCase
{
    private function projectPath(string $path): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    public function test_resolver_uses_only_active_monthly_schedules(): void
    {
        $source = file_get_contents($this->projectPath('app/Services/DTR/EmployeeScheduleResolver.php'));

        $this->assertStringContainsString('$monthly->is_active', $source);
        $this->assertStringContainsString('return $this->resolveWeekly($employee, $date);', $source);
    }

    public function test_monthly_evaluation_modal_exposes_period_status_and_revert_action(): void
    {
        $view = file_get_contents($this->projectPath('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php'));
        $script = file_get_contents($this->projectPath('public/js/transaction/daily_time_record/dtr_record.js'));

        $this->assertStringContainsString('id="monthlyPeriodMonth"', $view);
        $this->assertStringContainsString('id="monthlyPeriodYear"', $view);
        $this->assertStringContainsString('revertMonthlyOne', $view);
        $this->assertStringContainsString('function revertMonthlyOne', $script);
        $this->assertStringContainsString('loadMonthlyScheduleList()', $script);
    }

    public function test_monthly_actions_use_dedicated_activation_and_revert_endpoints(): void
    {
        $routes = file_get_contents($this->projectPath('routes/web.php'));
        $controller = file_get_contents($this->projectPath('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php'));

        $this->assertStringContainsString("'/evaluate-monthly-one'", $routes);
        $this->assertStringContainsString("'/revert-monthly-one'", $routes);
        $this->assertStringContainsString('$schedule->update([\'is_active\' => $activate]);', $controller);
        $this->assertStringContainsString('$this->dtrEvaluationService->evaluateEmployee($dtrid, $from, $to);', $controller);
    }
}
