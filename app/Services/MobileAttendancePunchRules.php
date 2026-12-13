<?php

declare(strict_types=1);

namespace App\Services;

final class MobileAttendancePunchRules
{
    /**
     * Legacy helper retained for compatibility. Mobile attendance routing no
     * longer calls this clock-based helper; schedule eligibility is authoritative.
     */
    public static function fieldAllowedAt(string $field, string $serverTime): bool
    {
        if (preg_match('/\A([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/D', $serverTime) !== 1) {
            return false;
        }

        $hour = (int) substr($serverTime, 0, 2);
        $allowedFields = match (true) {
            $hour < 12 => ['amin', 'amout'],
            $hour < 18 => ['pmin', 'pmout'],
            default => ['otin', 'otout'],
        };

        return in_array($field, $allowedFields, true);
    }

    public static function hasRecordedPunch(mixed $value): bool
    {
        $normalized = trim((string) ($value ?? ''));
        if ($normalized === '') {
            return false;
        }

        return preg_match('/\A(?:0+(?:\.0+)?|0{1,2}:0{2}(?::0{2}(?:\.0+)?)?)\z/D', $normalized) !== 1;
    }

    public static function requiredInField(string $outField): ?string
    {
        return match ($outField) {
            'amout' => 'amin',
            'pmout' => 'pmin',
            'otout' => 'otin',
            default => null,
        };
    }

    public static function matchingOutField(string $inField): ?string
    {
        return match ($inField) {
            'amin' => 'amout',
            'pmin' => 'pmout',
            'otin' => 'otout',
            default => null,
        };
    }

    public static function periodForField(string $field): ?string
    {
        return match ($field) {
            'amin', 'amout' => 'am',
            'pmin', 'pmout' => 'pm',
            'otin', 'otout' => 'ot',
            default => null,
        };
    }

    public static function isTimeInField(string $field): bool
    {
        return in_array($field, ['amin', 'pmin', 'otin'], true);
    }

    /** Return the first unfinished earlier session, if any. */
    public static function earlierOutstandingPeriod(string $field, ?object $row): ?string
    {
        $period = self::periodForField($field);
        if ($period === null || $row === null) {
            return null;
        }

        $sequence = [
            'am' => ['amin', 'amout'],
            'pm' => ['pmin', 'pmout'],
            'ot' => ['otin', 'otout'],
        ];
        $targetIndex = array_search($period, array_keys($sequence), true);
        foreach (array_slice($sequence, 0, (int) $targetIndex, true) as $earlier => [$inField, $outField]) {
            if (self::hasRecordedPunch($row->{$inField} ?? null)
                && ! self::hasRecordedPunch($row->{$outField} ?? null)) {
                return $earlier;
            }
        }

        return null;
    }
}
