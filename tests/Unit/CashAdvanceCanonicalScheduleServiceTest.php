<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CashAdvanceCanonicalScheduleService;
use App\Services\PayrollDeductionScheduleService;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashAdvanceCanonicalScheduleServiceTest extends TestCase
{
    private function service(): CashAdvanceCanonicalScheduleService
    {
        return new CashAdvanceCanonicalScheduleService(new PayrollDeductionScheduleService());
    }

    public function test_weekly_display_weeks_are_stored_as_canonical_periods(): void
    {
        $periods = $this->service()->normalizeSelections('weekly', weeklyPeriods: [2, 4]);

        $this->assertSame([5, 7], $periods);
    }

    public function test_regular_period_three_is_not_a_valid_persisted_selection(): void
    {
        $this->expectException(ValidationException::class);

        $this->service()->normalizeSelections('cutoff', canonicalPeriods: [3]);
    }

    public function test_amounts_round_regular_payments_and_make_final_payment_reconcile(): void
    {
        [$regular, $final] = $this->service()->calculateAmounts(1000, 3);

        $this->assertSame(333.33, $regular);
        $this->assertSame(333.34, $final);
        $this->assertSame(1000.0, round(($regular * 2) + $final, 2));
    }

    public function test_week_five_is_skipped_when_a_month_has_no_fifth_week(): void
    {
        $this->assertFalse((new WeeklyPayrollPeriod(2026, 2, 5))->hasCanonicalOccurrence());
        $this->assertNull((new WeeklyPayrollPeriod(2026, 2, 5))->canonicalDate());
        $this->assertSame('2026-02-28', (new WeeklyPayrollPeriod(2026, 2, 4))->canonicalDate());
    }

    public function test_regular_cutoff_dates_are_calendar_anchors(): void
    {
        $this->assertSame('2026-02-15', (new PayrollCutoff(2026, 2, 1))->canonicalDate());
        $this->assertSame('2026-02-28', (new PayrollCutoff(2026, 2, 2))->canonicalDate());
    }

    public function test_weekly_term_continues_after_an_absent_fifth_week(): void
    {
        $service = $this->service();
        $method = new \ReflectionMethod($service, 'weeklyOccurrencesWithinTerm');
        $method->setAccessible(true);
        $occurrences = $method->invoke($service, new WeeklyPayrollPeriod(2026, 1, 2), [5, 7], 4);

        $this->assertCount(8, $occurrences);
        $this->assertSame('2026-01-14', $occurrences[0]->canonicalDate());
        $this->assertSame('2026-04-28', $occurrences[array_key_last($occurrences)]->canonicalDate());
    }

    public function test_manual_regular_start_is_kept_and_subsequent_selected_cutoffs_continue(): void
    {
        $plan = $this->service()->calculate(
            employeeId: 999,
            approvedAmount: 1000,
            coverageType: 'cutoff',
            selectedPeriods: [1, 2],
            termMonths: 4,
            manualStart: new PayrollCutoff(2026, 1, 2),
        );

        $this->assertSame(['year' => 2026, 'month' => 1, 'payroll_period' => 2], array_intersect_key(
            $plan['start'],
            array_flip(['year', 'month', 'payroll_period'])
        ));
        $this->assertSame([2, 1, 2, 1, 2, 1, 2, 1], array_column($plan['occurrences'], 'payroll_period'));
        $this->assertSame(8, $plan['installments']);
        $this->assertSame(125.0, $plan['regular_amortization']);
        $this->assertSame(125.0, $plan['final_amortization']);
    }
}
