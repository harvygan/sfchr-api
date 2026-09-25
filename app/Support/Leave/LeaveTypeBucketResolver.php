<?php

declare(strict_types=1);

namespace App\Support\Leave;

use InvalidArgumentException;

final class LeaveTypeBucketResolver
{
    public static function resolve(int $leaveType, int $domainVersion): ?string
    {
        if (! LeaveCreditDomainVersion::isSupported($domainVersion)) {
            throw new InvalidArgumentException("Unsupported leave-credit domain version [{$domainVersion}].");
        }

        return match ($domainVersion) {
            LeaveCreditDomainVersion::LEGACY => match ($leaveType) {
                LeaveTypeCatalog::VACATION => LeaveCreditBucket::VL,
                LeaveTypeCatalog::SICK => LeaveCreditBucket::SL,
                LeaveTypeCatalog::FORCED => LeaveCreditBucket::VL,
                default => null,
            },
            LeaveCreditDomainVersion::SIL_AWARE => match ($leaveType) {
                LeaveTypeCatalog::VACATION => LeaveCreditBucket::VL,
                LeaveTypeCatalog::SICK => LeaveCreditBucket::SL,
                LeaveTypeCatalog::FORCED, LeaveTypeCatalog::SERVICE_INCENTIVE => LeaveCreditBucket::SIL,
                default => null,
            },
        };
    }
}
