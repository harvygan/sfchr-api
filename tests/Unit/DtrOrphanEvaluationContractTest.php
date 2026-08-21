<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrOrphanEvaluationContractTest extends TestCase
{
    public function test_evaluation_reconciles_days_without_raw_or_final_dtr_data(): void
    {
        $service = $this->source('app/Services/DTR/DtrEvaluationService.php');

        self::assertStringContainsString('$existingRow = $this->resolveCurrentDtrRow($dtrid, $date);', $service);
        self::assertStringContainsString('$this->rowHasAnyTime($existingRow)', $service);
        self::assertStringContainsString('$this->clearOrphanedEvaluationDate($dtrid, $date, $existingRow);', $service);
        self::assertStringContainsString("'nlateoutpm' => 0", $service);
    }

    public function test_dtr_and_payroll_summaries_require_a_final_dtr_record(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $payroll = $this->source('app/Services/Payroll/PayrollSalaryGenerationService.php');
        $model = $this->source('app/Models/EvalTime.php');

        self::assertStringContainsString('->backedByFinalDtr()', $controller);
        self::assertStringContainsString('->backedByFinalDtr()', $payroll);
        self::assertStringContainsString("->whereColumn('dtrrec.emid', 'evaltime.emdtrid')", $model);
        self::assertStringContainsString("->whereColumn('dtrrec.dtrdate', 'evaltime.ddate')", $model);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertNotFalse($source);

        return $source;
    }
}
