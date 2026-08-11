<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\LeaveReportDataService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LeaveReportDataYearsTest extends TestCase
{
    private LeaveReportDataService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LeaveReportDataService();
    }

    public function test_completed_years_uses_calendar_anniversaries(): void
    {
        $asOf = Carbon::parse('2026-08-31');
        self::assertSame(0, $this->service->completedYears('2026-08-01', $asOf));
        self::assertSame(1, $this->service->completedYears('2025-08-01', $asOf));
        self::assertSame(5, $this->service->completedYears('2021-03-01', $asOf));
        self::assertSame(4, $this->service->completedYears('2021-08-15', '2026-08-14'));
        self::assertSame(5, $this->service->completedYears('2021-08-15', '2026-08-15'));
    }

    public function test_null_and_future_entry_dates_are_safe(): void
    {
        self::assertNull($this->service->completedYears(null, '2026-08-31'));
        self::assertSame(0, $this->service->completedYears('2027-01-01', '2026-08-31'));
    }
}
