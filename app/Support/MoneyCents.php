<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Small decimal-string to integer-cents helper for payroll policy decisions.
 *
 * This intentionally avoids introducing a general-purpose money framework.
 */
final class MoneyCents
{
    public static function fromDecimal(int|string $value): int
    {
        $value = trim((string) $value);

        if (! preg_match('/\A([+-]?)(\d+)(?:\.(\d{1,2}))?\z/', $value, $matches)) {
            throw new InvalidArgumentException('Money values must have at most two decimal places.');
        }

        $whole = (int) $matches[2];
        $fraction = str_pad($matches[3] ?? '', 2, '0');
        $cents = ($whole * 100) + (int) $fraction;

        return ($matches[1] ?? '') === '-' ? -$cents : $cents;
    }

    public static function toDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($cents, 100), $cents % 100);
    }
}
