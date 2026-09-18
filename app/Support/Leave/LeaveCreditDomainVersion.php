<?php

declare(strict_types=1);

namespace App\Support\Leave;

final class LeaveCreditDomainVersion
{
    public const LEGACY = 1;
    public const SIL_AWARE = 2;

    /** @return array<int, int> */
    public static function all(): array
    {
        return [self::LEGACY, self::SIL_AWARE];
    }

    public static function isSupported(int $version): bool
    {
        return in_array($version, self::all(), true);
    }
}
