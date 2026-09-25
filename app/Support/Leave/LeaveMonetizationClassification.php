<?php

declare(strict_types=1);

namespace App\Support\Leave;

/**
 * The payroll treatment of a monetized leave-credit event is one immutable
 * classification. Taxability and contribution treatment are derived from it
 * so callers cannot persist contradictory independent switches.
 */
final class LeaveMonetizationClassification
{
    public const TAXABLE_CONTRIBUTION_BEARING = 1;
    public const TAXABLE_NON_CONTRIBUTION_BEARING = 2;
    public const NON_TAXABLE_NON_CONTRIBUTION_BEARING = 3;
    public const NON_TAXABLE_CONTRIBUTION_BEARING = 4;

    /** @return array<int, string> */
    public static function labels(): array
    {
        return [
            self::TAXABLE_CONTRIBUTION_BEARING => 'Taxable + contribution-bearing',
            self::TAXABLE_NON_CONTRIBUTION_BEARING => 'Taxable + non-contribution-bearing',
            self::NON_TAXABLE_NON_CONTRIBUTION_BEARING => 'Non-taxable + non-contribution-bearing',
            self::NON_TAXABLE_CONTRIBUTION_BEARING => 'Non-taxable + contribution-bearing',
        ];
    }

    public static function isValid(mixed $value): bool
    {
        return in_array((int) $value, array_keys(self::labels()), true)
            && ((string) $value === (string) ((int) $value));
    }

    public static function isTaxable(int $classification): bool
    {
        return in_array($classification, [
            self::TAXABLE_CONTRIBUTION_BEARING,
            self::TAXABLE_NON_CONTRIBUTION_BEARING,
        ], true);
    }

    public static function isContributionBearing(int $classification): bool
    {
        return in_array($classification, [
            self::TAXABLE_CONTRIBUTION_BEARING,
            self::NON_TAXABLE_CONTRIBUTION_BEARING,
        ], true);
    }

    public static function label(?int $classification): ?string
    {
        return $classification === null ? null : (self::labels()[$classification] ?? null);
    }
}
