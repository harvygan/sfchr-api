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

    public function test_null_bucket_preserves_all_persisted_source_usage(): void
    {
        $service = new LeaveReportDataService();

        self::assertSame(
            ['sl' => 2.0, 'vl' => 2.0, 'sil' => 2.0],
            $service->sourceUsageBuckets((object) ['sl' => '2.000', 'vl' => '2.000', 'sil' => '2.000', 'leave_credit_bucket' => null], true),
        );
        self::assertSame(
            ['sl' => 0.0, 'vl' => 2.0, 'sil' => 0.0],
            $service->sourceUsageBuckets((object) ['sl' => '2.000', 'vl' => '2.000', 'sil' => '2.000', 'leave_credit_bucket' => 'vl'], true),
        );
    }
}
