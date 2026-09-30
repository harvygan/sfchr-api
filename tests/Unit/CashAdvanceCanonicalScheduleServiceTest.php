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

    public function test_new_term_validation_accepts_one_through_dynamic_limit(): void
    {
        self::assertSame(1, $this->service()->validateTerm(1, 4));
        self::assertSame(4, $this->service()->validateTerm(4, 4));
    }

    public function test_new_term_validation_rejects_payloads_above_dynamic_limit(): void
    {
        $this->expectException(ValidationException::class);

        $this->service()->validateTerm(5, 4);
    }

    public function test_new_term_validation_rejects_terms_above_twelve(): void
    {
        $this->expectException(ValidationException::class);

        $this->service()->validateTerm(13);
    }

    public function test_historical_term_storage_range_remains_separate_from_new_term_validation(): void
    {
        self::assertSame(18, $this->service()->validateHistoricalTerm(18));
        self::assertSame(24, $this->service()->validateHistoricalTerm(24));

        $this->expectException(ValidationException::class);
        $this->service()->validateTerm(18);
    }
}
