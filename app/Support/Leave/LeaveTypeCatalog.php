<?php

declare(strict_types=1);

namespace App\Support\Leave;

final class LeaveTypeCatalog
{
    public const VACATION = 1;
    public const SICK = 2;
    public const MATERNITY_PATERNITY = 3;
    public const FORCED = 4;
    public const OTHERS = 5;
    public const SERVICE_INCENTIVE = 6;

    /** @return array<int, int> */
    public static function all(): array
    {
        return [
            self::VACATION,
            self::SICK,
            self::MATERNITY_PATERNITY,
            self::FORCED,
            self::OTHERS,
            self::SERVICE_INCENTIVE,
        ];
    }

    public static function isValid(int $leaveType): bool
    {
        return in_array($leaveType, self::all(), true);
    }
}
