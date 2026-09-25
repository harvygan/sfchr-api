<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Report\LeaveCreditReportDataService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class LeaveCreditReportDataServiceTest extends TestCase
{
    public function test_year_as_of_date_uses_december_for_history_today_for_current_and_rejects_future(): void
    {
        $service = new LeaveCreditReportDataService($this->createMock(LeaveCreditBalanceService::class));
        $today = CarbonImmutable::create(2026, 9, 4, 10, 0, 0);

        self::assertSame('2025-12-31', $service->asOfForYear(2025, $today)?->toDateString());
        self::assertSame('2026-09-04', $service->asOfForYear(2026, $today)?->toDateString());
        self::assertNull($service->asOfForYear(2027, $today));
    }

    public function test_month_as_of_date_is_inclusive_and_current_month_stops_at_today(): void
    {
        $service = new LeaveCreditReportDataService($this->createMock(LeaveCreditBalanceService::class));
        $today = CarbonImmutable::create(2026, 9, 4, 10, 0, 0);

        self::assertSame('2026-08-31', $service->asOfForMonth(2026, 8, $today)?->toDateString());
        self::assertSame('2026-09-04', $service->asOfForMonth(2026, 9, $today)?->toDateString());
        self::assertNull($service->asOfForMonth(2026, 10, $today));
        self::assertNull($service->asOfForMonth(2026, 0, $today));
    }

    public function test_report_consumers_delegate_balance_arithmetic_to_the_authoritative_service(): void
    {
        $root = dirname(__DIR__, 3);
        $balance = file_get_contents($root.'/app/Services/Leave/LeaveCreditBalanceService.php');
        $adapter = file_get_contents($root.'/app/Services/Report/LeaveCreditReportDataService.php');
        $monitoring = file_get_contents($root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditMonitoring.php');

        self::assertIsString($balance);
        self::assertIsString($adapter);
        self::assertIsString($monitoring);
        self::assertStringContainsString('public function calculateMany(', $balance);
        self::assertStringContainsString('$this->balances->calculateMany(', $adapter);
        self::assertStringContainsString('$this->creditReportData->rows(', $monitoring);
        self::assertStringContainsString("where('lc.typerec', 5)", $balance);
        self::assertStringNotContainsString('annualMultiplier', $monitoring);
    }

    public function test_leave_credit_report_filters_use_the_project_department_table(): void
    {
        $root = dirname(__DIR__, 3);

        foreach ([
            $root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditSummary.php',
            $root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditMonitoring.php',
            $root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditMonthly.php',
        ] as $controller) {
            $contents = file_get_contents($controller);

            self::assertIsString($contents);
            self::assertStringContainsString("exists:comoffice,id", $contents);
        }

        $summary = file_get_contents($root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditSummary.php');
        $individual = file_get_contents($root.'/app/Http/Controllers/Pages/Report/LeaveCredit/LeaveCreditIndividual.php');

        self::assertIsString($summary);
        self::assertIsString($individual);
        self::assertStringContainsString("\$row['source_display']", $summary);
        self::assertStringContainsString("\$summary['source_display']", $individual);
    }
}
