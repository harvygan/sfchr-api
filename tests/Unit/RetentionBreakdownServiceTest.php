<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionSetting;
use App\Services\EmployeeRetentionService;
use App\Services\PayrollDeductionScheduleService;
use App\Services\RetentionBreakdownService;
use App\Services\RetentionScheduleCalculator;
use Illuminate\Support\Collection;
use Tests\TestCase;

class RetentionBreakdownServiceTest extends TestCase
{
    public function test_summary_aggregates_configured_cutoff_totals_across_active_authorizations(): void
    {
        $settings = new Collection([
            $this->setting(910001, 500, 'semi_monthly', 1000),
            $this->setting(910002, 500, 'monthly_month_end', 1000),
        ]);
        $service = $this->service(1000001);

        $summary = $this->invoke($service, 'configuredTotals', [$settings]);

        self::assertSame(500.0, $summary['configured_15th_amount']);
        self::assertSame(1000.0, $summary['configured_month_end_amount']);
    }

    public function test_summary_caps_and_excludes_empty_authorizations(): void
    {
        $settings = new Collection([
            $this->setting(910003, 500, 'semi_monthly', 200),
            $this->setting(910004, 500, 'monthly_month_end', 0),
        ]);
        $service = $this->service(1000002);

        $eligible = $this->invoke($service, 'eligibleSettings', [$settings]);
        $summary = $this->invoke($service, 'configuredTotals', [$eligible]);

        self::assertSame(200.0, $summary['configured_15th_amount']);
        self::assertSame(200.0, $summary['configured_month_end_amount']);
    }

    public function test_aggregate_projection_returns_named_datatable_fields(): void
    {
        $settings = new Collection([
            $this->setting(910005, 500, 'semi_monthly', 1000),
            $this->setting(910006, 500, 'monthly_month_end', 1000),
        ]);
        $service = $this->service(1000003);

        $rows = $this->invoke($service, 'aggregateProjection', [$settings]);

        foreach (['payroll_date', 'cutoff_label', 'semi_monthly_amount', 'monthly_amount', 'projected_total', 'authorization_count', 'status'] as $key) {
            self::assertArrayHasKey($key, $rows[0]);
        }
        self::assertSame(500.0, $rows[0]['semi_monthly_amount']);
        self::assertSame(0.0, $rows[0]['monthly_amount']);
        self::assertSame(500.0, $rows[0]['projected_total']);
        self::assertSame(1000.0, $rows[1]['projected_total']);
    }

    private function setting(int $id, float $deduction, string $frequency, float $authorized): EmployeeRetentionSetting
    {
        $request = new EmployeeRetentionRequest([
            'employee_id' => 1000000,
            'total_amount' => $authorized,
            'deduction_amount' => $deduction,
            'deduction_frequency' => $frequency,
            'deduction_method' => 'fixed_amount',
        ]);
        $setting = new EmployeeRetentionSetting([
            'id' => $id,
            'employee_id' => 1000000,
            'deduction_amount' => $deduction,
            'deduction_frequency' => $frequency,
            'deduction_method' => 'fixed_amount',
            'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
        ]);
        $schedules = $authorized <= 0 ? collect() : collect($frequency === 'semi_monthly'
            ? [[1, 8, 1], [2, 8, 2]]
            : [[1, 8, 2], [2, 9, 2]])
            ->map(fn (array $row) => new EmployeeRetentionSchedule([
                'installment_sequence' => $row[0], 'payroll_year' => 2026,
                'payroll_month' => $row[1], 'payroll_period' => $row[2],
                'deduction_method' => 'fixed_amount', 'scheduled_amount' => min($deduction, $authorized),
                'status' => 'pending',
            ]));
        return $setting->setRelation('retentionRequest', $request)
            ->setRelation('transactions', new Collection())
            ->setRelation('schedules', $schedules);
    }

    private function service(int $employeeId): RetentionBreakdownService
    {
        $retention = $this->createMock(EmployeeRetentionService::class);
        $retention->method('currentBalance')->with($employeeId)->willReturn(1000.0);
        return new RetentionBreakdownService(new RetentionScheduleCalculator(new PayrollDeductionScheduleService()), $retention);
    }

    private function invoke(object $service, string $method, array $arguments): mixed
    {
        $reflection = new \ReflectionMethod($service, $method);
        $reflection->setAccessible(true);
        return $reflection->invokeArgs($service, $arguments);
    }
}
