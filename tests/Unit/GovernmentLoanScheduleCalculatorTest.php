<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GovernmentLoanScheduleCalculator;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class GovernmentLoanScheduleCalculatorTest extends TestCase
{
    private GovernmentLoanScheduleCalculator $calculator;
    protected function setUp(): void { parent::setUp(); $this->calculator = new GovernmentLoanScheduleCalculator(); }

    #[DataProvider('standardFrequencies')]
    public function test_24000_reconciles_for_every_frequency(string $frequency, int $cutoff, int $rows): void
    {
        $result = $this->calculator->fromMonthlyAmount('24000.00', '1000.00', $frequency, new PayrollCutoff(2026, 10, $cutoff));
        self::assertCount($rows, $result['rows']);
        self::assertSame('24000.00', $result['official_total_payable']);
        self::assertSame(24, $result['month_count']);
        self::assertSame(2400000, array_sum(array_map(fn ($row) => \App\Support\MoneyCents::fromDecimal($row['scheduled_amount']), $result['rows'])));
    }

    public static function standardFrequencies(): array
    {
        return [['semi_monthly', 1, 48], ['monthly_first_cutoff', 1, 24], ['monthly_month_end', 2, 24]];
    }

    public function test_odd_centavo_is_absorbed_by_second_cutoff(): void
    {
        $result = $this->calculator->fromMonthlyAmount('1001.01', '1001.01', 'semi_monthly', new PayrollCutoff(2026, 10, 1));
        self::assertSame('500.50', $result['rows'][0]['scheduled_amount']);
        self::assertSame('500.51', $result['rows'][1]['scheduled_amount']);
    }

    public function test_semi_monthly_starting_on_cutoff_two_keeps_the_monthly_split(): void
    {
        $result = $this->calculator->fromMonthlyAmount('24000.00', '1000.00', 'semi_monthly', new PayrollCutoff(2026, 10, 2));

        self::assertSame(['year' => 2026, 'month' => 10, 'cutoff' => 2], array_intersect_key($result['rows'][0], array_flip(['year', 'month', 'cutoff'])));
        self::assertSame('500.00', $result['rows'][0]['scheduled_amount']);
        self::assertSame('500.00', $result['rows'][1]['scheduled_amount']);
        self::assertSame('500.00', $result['rows'][2]['scheduled_amount']);
        self::assertSame(2400000, array_sum(array_map(fn ($row) => \App\Support\MoneyCents::fromDecimal($row['scheduled_amount']), $result['rows'])));
        self::assertSame('250.00', $result['rows'][array_key_last($result['rows']) - 1]['scheduled_amount']);
        self::assertSame('250.00', $result['rows'][array_key_last($result['rows'])]['scheduled_amount']);
        self::assertSame(['year' => 2028, 'month' => 10, 'cutoff' => 2], $result['planned_end']);
    }

    public function test_final_month_is_reduced_and_year_rollover_is_correct(): void
    {
        $result = $this->calculator->fromMonthlyAmount('2500.25', '1000.00', 'semi_monthly', new PayrollCutoff(2026, 12, 1));
        self::assertSame(['year'=>2027,'month'=>2,'cutoff'=>2], $result['planned_end']);
        self::assertSame('250.13', $result['final_payment']);
        self::assertSame(250025, array_sum(array_map(fn ($row) => \App\Support\MoneyCents::fromDecimal($row['scheduled_amount']), $result['rows'])));
    }

    public function test_term_mode_calculates_monthly_amount_and_exact_total(): void
    {
        $result = $this->calculator->fromTerm('1000.01', 3, 'monthly_first_cutoff', new PayrollCutoff(2026, 10, 1));
        self::assertSame('333.34', $result['official_monthly_amortization']);
        self::assertSame(['333.34','333.34','333.33'], array_column($result['rows'], 'scheduled_amount'));
    }

    public function test_weekly_selected_periods_split_the_total_monthly_obligation(): void
    {
        $result = $this->calculator->fromCoverage(
            total: '4000.00',
            monthly: '4000.00',
            termMonths: null,
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY,
            selectedPeriods: [5, 7],
            start: new WeeklyPayrollPeriod(2026, 10, 2),
        );

        self::assertSame([5, 7], array_column($result['rows'], 'cutoff'));
        self::assertSame(['2000.00', '2000.00'], array_column($result['rows'], 'scheduled_amount'));
        self::assertSame('4000.00', $result['official_total_payable']);
    }

    public function test_weekly_partial_first_month_does_not_redistribute_missed_occurrence(): void
    {
        $result = $this->calculator->fromCoverage(
            total: '6000.00',
            monthly: '4000.00',
            termMonths: null,
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY,
            selectedPeriods: [5, 7],
            start: new WeeklyPayrollPeriod(2026, 10, 4),
        );

        self::assertSame([7, 5, 7], array_column($result['rows'], 'cutoff'));
        self::assertSame(['2000.00', '2000.00', '2000.00'], array_column($result['rows'], 'scheduled_amount'));
        self::assertSame(3, $result['cutoff_count']);
    }

    public function test_new_government_loan_weekly_configuration_rejects_period_eight(): void
    {
        $this->expectException(ValidationException::class);
        $this->calculator->fromCoverage(
            total: '6000.00',
            monthly: '2000.00',
            termMonths: null,
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY,
            selectedPeriods: [8],
            start: new WeeklyPayrollPeriod(2026, 1, 4),
        );
    }

    public function test_fixed_regular_end_reconciles_and_uses_selected_atomic_periods(): void
    {
        $result = $this->calculator->fromFixedEnd(
            total: '100.01',
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_CUTOFF,
            selectedPeriods: [1, 2],
            start: new PayrollCutoff(2026, 10, 1),
            end: new PayrollCutoff(2026, 11, 2),
        );

        self::assertSame([1, 2, 1, 2], array_column($result['rows'], 'cutoff'));
        self::assertSame(['25.00', '25.00', '25.00', '25.01'], array_column($result['rows'], 'scheduled_amount'));
        self::assertSame(2, $result['month_count']);
        self::assertSame('50.00', $result['official_monthly_amortization']);
        self::assertSame('100.01', $result['official_total_payable']);
    }

    public function test_fixed_weekly_end_rejects_unselected_period_and_reconciles_final_cent(): void
    {
        $result = $this->calculator->fromFixedEnd(
            total: '2000.00',
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY,
            selectedPeriods: [5, 7],
            start: new WeeklyPayrollPeriod(2026, 10, 2),
            end: new WeeklyPayrollPeriod(2026, 12, 4),
        );

        self::assertSame([5, 7, 5, 7, 5, 7], array_column($result['rows'], 'cutoff'));
        self::assertSame('333.35', $result['rows'][array_key_last($result['rows'])]['scheduled_amount']);
        self::assertSame('2000.00', $result['official_total_payable']);

        $this->expectException(ValidationException::class);
        $this->calculator->fromFixedEnd(
            total: '2000.00',
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY,
            selectedPeriods: [5, 7],
            start: new WeeklyPayrollPeriod(2026, 10, 2),
            end: new WeeklyPayrollPeriod(2026, 12, 3),
        );
    }

    public function test_period_three_is_not_a_valid_structured_government_loan_period(): void
    {
        $this->expectException(ValidationException::class);
        $this->calculator->fromCoverage(
            total: '1000.00',
            monthly: '1000.00',
            termMonths: null,
            coverageType: GovernmentLoanScheduleCalculator::COVERAGE_CUTOFF,
            selectedPeriods: [3],
            start: new PayrollCutoff(2026, 10, 1),
        );
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_values_are_rejected(string $total, string $monthly, string $frequency, int $cutoff): void
    {
        $this->expectException(ValidationException::class);
        $this->calculator->fromMonthlyAmount($total, $monthly, $frequency, new PayrollCutoff(2026, 10, $cutoff));
    }

    public static function invalidInputs(): array
    {
        return [['0.00','100.00','semi_monthly',1], ['100.00','0.00','semi_monthly',1], ['-1.00','100.00','semi_monthly',1], ['100.00','10.00','weekly',1], ['100.00','10.00','monthly_first_cutoff',2]];
    }

    public function test_estimate_is_advisory_and_cent_safe(): void
    {
        self::assertSame(['principal'=>'1000.00','interest'=>'50.00','fees'=>'10.01','estimated_total'=>'1060.01'], $this->calculator->estimate('1000.00', '5', '10.01'));
    }
}
