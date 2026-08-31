<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use Tests\TestCase;

final class CashAdvanceRelationshipTest extends TestCase
{
    public function test_cash_advance_belongs_to_relation_does_not_query_source_type_on_cash_advances(): void
    {
        $sql = (new EmployeeAccountCharge())->cashAdvance()->toSql();

        self::assertStringNotContainsString('source_type', $sql);
        self::assertStringContainsString('cash_advances', $sql);
    }

    public function test_employee_schedule_status_explains_minimum_take_home_deferral(): void
    {
        foreach (['minimum_take_home', 'blocked_by_higher_priority'] as $reason) {
            $schedule = new EmployeeAccountChargeSchedule([
                'status' => EmployeeAccountChargeSchedule::STATUS_SKIPPED,
                'skip_reason' => $reason,
            ]);

            self::assertSame('Deferred — Minimum Take-Home', $schedule->employeeStatusDisplay());
        }

        self::assertSame('Scheduled', (new EmployeeAccountChargeSchedule([
            'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
        ]))->employeeStatusDisplay());
        self::assertSame('Deducted', (new EmployeeAccountChargeSchedule([
            'status' => EmployeeAccountChargeSchedule::STATUS_DEDUCTED,
        ]))->employeeStatusDisplay());
    }
}
