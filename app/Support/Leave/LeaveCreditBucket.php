<?php

declare(strict_types=1);

namespace App\Support\Leave;

final class LeaveCreditBucket
{
    public const VL = 'vl';
    public const SL = 'sl';
    public const SIL = 'sil';

    /** @return array<int, string> */
    public static function all(): array
    {
        return [self::VL, self::SL, self::SIL];
    }

    public static function isValid(mixed $bucket): bool
    {
        return self::normalize($bucket) !== null;
    }

    public static function normalize(mixed $bucket): ?string
    {
        if (! is_string($bucket)) {
            return null;
        }

        $normalized = strtolower(trim($bucket));

        return in_array($normalized, self::all(), true) ? $normalized : null;
    }

    public static function label(mixed $bucket): ?string
    {
        return match (self::normalize($bucket)) {
            self::VL => 'Vacation Leave',
            self::SL => 'Sick Leave',
            self::SIL => 'Service Incentive Leave',
            default => null,
        };
    }
}
