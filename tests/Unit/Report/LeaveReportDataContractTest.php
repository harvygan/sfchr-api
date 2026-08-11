<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Services\Report\LeaveReportDataService;
use PHPUnit\Framework\TestCase;

class LeaveReportDataContractTest extends TestCase
{
    public function test_paid_leave_contract_normalizes_null_and_structured_legacy_values(): void
    {
        $service = new LeaveReportDataService();
        self::assertSame([], $service->normalizePaidLeave(null));
        self::assertSame(['2026-08-03', '2026-08-07'], $service->normalizePaidLeave([['date' => '2026-08-07'], ['date' => '2026-08-03'], ['date' => '2026-08-03']]));
    }
}
