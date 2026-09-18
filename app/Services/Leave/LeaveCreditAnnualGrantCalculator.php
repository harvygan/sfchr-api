<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveCreditPolicy;
use Illuminate\Validation\ValidationException;

/**
 * Calculates frozen Annual Upfront grants without floating-point arithmetic.
 * Amounts are represented in integer thousandths throughout the calculation.
 */
final class LeaveCreditAnnualGrantCalculator
{
    private const SCALE = 1000;

    /**
     * Preserve the accepted VL/SL API and exact response shape.
     *
     * @return array{vl_units: int, sl_units: int, vl_amount: string, sl_amount: string}
     */
    public function calculate(
        mixed $vlAmount,
        mixed $slAmount,
        string $prorationMethod,
        int $effectivityMonth
    ): array {
        $result = $this->calculateUnits(
            $this->amountUnits($vlAmount, 'vl_credit_amount'),
            $this->amountUnits($slAmount, 'sl_credit_amount'),
            0,
            $prorationMethod,
            $effectivityMonth,
        );

        return [
            'vl_units' => $result['vl_units'],
            'sl_units' => $result['sl_units'],
            'vl_amount' => $result['vl_amount'],
            'sl_amount' => $result['sl_amount'],
        ];
    }

    /**
     * Calculate the same frozen grant formula for all three canonical buckets.
     * The original calculate() method deliberately remains VL/SL-only.
     *
     * @return array{vl_units: int, sl_units: int, sil_units: int, vl_amount: string, sl_amount: string, sil_amount: string}
     */
    public function calculateWithSil(
        mixed $vlAmount,
        mixed $slAmount,
        mixed $silAmount,
        string $prorationMethod,
        int $effectivityMonth
    ): array {
        return $this->calculateUnits(
            $this->amountUnits($vlAmount, 'vl_credit_amount'),
            $this->amountUnits($slAmount, 'sl_credit_amount'),
            $this->amountUnits($silAmount, 'sil_credit_amount'),
            $prorationMethod,
            $effectivityMonth,
        );
    }

    /**
     * @return array{vl_units: int, sl_units: int, sil_units: int, vl_amount: string, sl_amount: string, sil_amount: string}
     */
    private function calculateUnits(
        int $vlAnnualUnits,
        int $slAnnualUnits,
        int $silAnnualUnits,
        string $prorationMethod,
        int $effectivityMonth
    ): array {
        if (! in_array($prorationMethod, [
            LeaveCreditPolicy::PRORATION_FULL_GRANT,
            LeaveCreditPolicy::PRORATION_REMAINING_MONTHS,
        ], true)) {
            throw ValidationException::withMessages([
                'annual_proration_method' => ['Select a supported Annual Upfront proration method.'],
            ]);
        }

        if ($effectivityMonth < 1 || $effectivityMonth > 12) {
            throw ValidationException::withMessages([
                'effectivity_month' => ['Annual Upfront effectivity must resolve to a month from 1 to 12.'],
            ]);
        }

        $months = 13 - $effectivityMonth;
        $vlUnits = $this->grantUnits($vlAnnualUnits, $months, $prorationMethod);
        $slUnits = $this->grantUnits($slAnnualUnits, $months, $prorationMethod);
        $silUnits = $this->grantUnits($silAnnualUnits, $months, $prorationMethod);

        return [
            'vl_units' => $vlUnits,
            'sl_units' => $slUnits,
            'sil_units' => $silUnits,
            'vl_amount' => $this->decimal($vlUnits),
            'sl_amount' => $this->decimal($slUnits),
            'sil_amount' => $this->decimal($silUnits),
        ];
    }

    private function grantUnits(int $annualUnits, int $months, string $prorationMethod): int
    {
        if ($prorationMethod === LeaveCreditPolicy::PRORATION_FULL_GRANT) {
            return $annualUnits;
        }

        return intdiv(($annualUnits * $months) + 6, 12);
    }

    private function amountUnits(mixed $value, string $field): int
    {
        $normalized = trim((string) ($value ?? ''));
        if (preg_match('/^\d{1,8}(?:\.\d{1,3})?$/', $normalized) !== 1) {
            throw ValidationException::withMessages([
                $field => ['Enter a nonnegative amount with no more than 3 decimal places.'],
            ]);
        }

        [$integer, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ((int) $integer * self::SCALE) + (int) str_pad($fraction, 3, '0');
    }

    private function decimal(int $units): string
    {
        return sprintf('%d.%03d', intdiv($units, self::SCALE), $units % self::SCALE);
    }
}
