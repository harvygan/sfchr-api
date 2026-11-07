<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Models\PayrollDeductionArrear;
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

    public function test_open_fixed_retention_arrear_is_presented_as_deferred_without_becoming_an_actual_deduction(): void
    {
        $setting = $this->setting(910007, 500, 'semi_monthly', 1000);
        $schedule = $setting->schedules->first();
        $schedule->setRelation('arrears', collect([$this->arrear($schedule->id, 500, 'minimum_take_home')]));

        $rows = $this->invoke($this->service(1000000), 'reconcileProjection', [
            $setting,
            $setting->retentionRequest,
            collect(),
        ]);

        self::assertSame('deferred_minimum_take_home', $rows[0]['status']);
        self::assertSame('Deferred - Minimum Take-Home', $rows[0]['status_display']);
        self::assertSame(500.0, $rows[0]['deferred_amount']);
        self::assertNull($rows[0]['actual_amount']);
        self::assertSame(['minimum_take_home'], $rows[0]['arrears_reason']);
        self::assertSame('Scheduled + Carried Forward', $rows[1]['status_display']);
    }

    public function test_open_percentage_arrear_uses_the_frozen_peso_amount(): void
    {
        $setting = $this->setting(910008, 0, 'semi_monthly', 0, 'percentage', 5);
        $schedule = new EmployeeRetentionSchedule([
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 10,
            'payroll_period' => 1, 'deduction_method' => 'percentage', 'scheduled_amount' => null,
            'status' => 'pending',
        ]);
        $schedule->id = 920008;
        $schedule->setRelation('arrears', collect([$this->arrear($schedule->id, 390, 'minimum_take_home')]));
        $setting->setRelation('schedules', collect([$schedule]));

        $detailRows = $this->invoke($this->service(1000000), 'reconcileProjection', [
            $setting,
            $setting->retentionRequest,
            collect(),
        ]);
        $aggregateRows = $this->invoke($this->service(1000000), 'aggregateProjection', [collect([$setting])]);

        self::assertSame('Deferred - Minimum Take-Home', $detailRows[0]['status_display']);
        self::assertSame(390.0, $detailRows[0]['deferred_amount']);
        self::assertSame(390.0, $aggregateRows[0]['projected_total']);
        self::assertSame('5% of Gross Income', $aggregateRows[0]['percentage_display']);
    }

    public function test_higher_priority_block_is_presented_with_its_employee_friendly_wording(): void
    {
        $setting = $this->setting(910009, 500, 'semi_monthly', 500);
        $schedule = $setting->schedules->first();
        $schedule->setRelation('arrears', collect([$this->arrear($schedule->id, 500, 'blocked_by_higher_priority')]));

        $row = $this->invoke($this->service(1000000), 'reconcileProjection', [
            $setting,
            $setting->retentionRequest,
            collect(),
        ])[0];

        self::assertSame('Deferred - Higher Priority Deduction', $row['status_display']);
        self::assertSame(['blocked_by_higher_priority'], $row['arrears_reason']);
    }

    public function test_effective_transaction_has_priority_over_open_arrear_and_displays_deducted(): void
    {
        $setting = $this->setting(910010, 500, 'semi_monthly', 500);
        $schedule = $setting->schedules->first();
        $schedule->setRelation('arrears', collect([$this->arrear($schedule->id, 500, 'minimum_take_home')]));
        $transaction = new EmployeeRetentionTransaction([
            'employee_retention_schedule_id' => $schedule->id,
            'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 1,
            'transaction_type' => EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION,
            'amount' => 500,
        ]);
        $transaction->id = 930010;

        $row = $this->invoke($this->service(1000000), 'reconcileProjection', [
            $setting,
            $setting->retentionRequest,
            collect([$transaction]),
        ])[0];

        self::assertSame('Deducted', $row['status_display']);
        self::assertSame(500.0, $row['actual_amount']);
    }

    public function test_resolved_arrear_does_not_create_a_false_current_deferred_status(): void
    {
        $setting = $this->setting(910011, 500, 'semi_monthly', 500);
        $schedule = $setting->schedules->first();
        $arrear = $this->arrear($schedule->id, 0, 'minimum_take_home');
        $arrear->status = PayrollDeductionArrear::STATUS_RESOLVED;
        $arrear->amount_resolved = '500.00';
        $schedule->setRelation('arrears', collect([$arrear]));

        $row = $this->invoke($this->service(1000000), 'reconcileProjection', [
            $setting,
            $setting->retentionRequest,
            collect(),
        ])[0];

        self::assertSame('Scheduled', $row['status_display']);
        self::assertSame(0.0, $row['deferred_amount']);
    }

    private function setting(
        int $id,
        float $deduction,
        string $frequency,
        float $authorized,
        string $method = 'fixed_amount',
        ?float $percentage = null
    ): EmployeeRetentionSetting
    {
        $request = new EmployeeRetentionRequest([
            'employee_id' => 1000000,
            'total_amount' => $authorized,
            'deduction_amount' => $deduction,
            'deduction_frequency' => $frequency,
            'deduction_method' => $method,
            'deduction_percentage' => $percentage,
        ]);
        $setting = new EmployeeRetentionSetting([
            'id' => $id,
            'employee_id' => 1000000,
            'deduction_amount' => $deduction,
            'deduction_frequency' => $frequency,
            'deduction_method' => $method,
            'deduction_percentage' => $percentage,
            'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
        ]);
        $setting->id = $id;
        $schedules = $authorized <= 0 ? collect() : collect($frequency === 'semi_monthly'
            ? [[1, 8, 1], [2, 8, 2]]
            : [[1, 8, 2], [2, 9, 2]])
            ->map(function (array $row) use ($deduction, $authorized, $method, $id): EmployeeRetentionSchedule {
                $schedule = new EmployeeRetentionSchedule([
                'installment_sequence' => $row[0], 'payroll_year' => 2026,
                'payroll_month' => $row[1], 'payroll_period' => $row[2],
                'deduction_method' => $method, 'scheduled_amount' => min($deduction, $authorized),
                'status' => 'pending',
                ]);
                $schedule->id = ($id * 10) + $row[0];
                $schedule->setRelation('arrears', collect());
                return $schedule;
            });
        return $setting->setRelation('retentionRequest', $request)
            ->setRelation('transactions', new Collection())
            ->setRelation('schedules', $schedules);
    }

    private function arrear(int $scheduleId, float $remaining, string $reason): PayrollDeductionArrear
    {
        return new PayrollDeductionArrear([
            'source_type' => PayrollDeductionArrear::SOURCE_RETENTION,
            'employee_retention_schedule_id' => $scheduleId,
            'amount_deferred' => $remaining,
            'amount_resolved' => 0,
            'remaining_amount' => $remaining,
            'reason_code' => $reason,
            'status' => PayrollDeductionArrear::STATUS_OPEN,
        ]);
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
