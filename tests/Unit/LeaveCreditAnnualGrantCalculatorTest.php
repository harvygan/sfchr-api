<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Leave\LeaveCreditAnnualGrantCalculator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LeaveCreditAnnualGrantCalculatorTest extends TestCase
{
    public function test_full_grant_preserves_configured_annual_amounts_exactly(): void
    {
        $result = (new LeaveCreditAnnualGrantCalculator())->calculate('15.125', '5.500', 'full_grant', 9);

        self::assertSame(['vl_units', 'sl_units', 'vl_amount', 'sl_amount'], array_keys($result));
        self::assertSame(15125, $result['vl_units']);
        self::assertSame(5500, $result['sl_units']);
        self::assertSame('15.125', $result['vl_amount']);
        self::assertSame('5.500', $result['sl_amount']);
    }

    public function test_sil_aware_entry_point_reuses_the_same_integer_grant_formula(): void
    {
        $calculator = new LeaveCreditAnnualGrantCalculator();

        $result = $calculator->calculateWithSil('15.125', '5.500', '2.500', 'remaining_months', 9);

        self::assertSame(5042, $result['vl_units']);
        self::assertSame(1833, $result['sl_units']);
        self::assertSame(833, $result['sil_units']);
        self::assertSame('5.042', $result['vl_amount']);
        self::assertSame('1.833', $result['sl_amount']);
        self::assertSame('0.833', $result['sil_amount']);
    }

    public function test_remaining_months_uses_inclusive_months_and_half_up_thousandths(): void
    {
        $result = (new LeaveCreditAnnualGrantCalculator())->calculate('15.000', '5.000', 'remaining_months', 9);

        self::assertSame(5000, $result['vl_units']);
        self::assertSame(1667, $result['sl_units']);
        self::assertSame('5.000', $result['vl_amount']);
        self::assertSame('1.667', $result['sl_amount']);
    }

    public function test_invalid_strategy_month_and_amount_are_rejected(): void
    {
        $calculator = new LeaveCreditAnnualGrantCalculator();

        try {
            $calculator->calculate('1.000', '1.000', 'unsupported', 1);
            self::fail('Expected invalid strategy to fail.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('annual_proration_method', $exception->errors());
        }

        try {
            $calculator->calculate('1.000', '1.000', 'full_grant', 13);
            self::fail('Expected invalid effectivity month to fail.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('effectivity_month', $exception->errors());
        }

        $this->expectException(ValidationException::class);
        $calculator->calculate('-1.000', '1.000', 'full_grant', 1);
    }
}
