<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MobileAttendancePunchRules;
use PHPUnit\Framework\TestCase;

final class MobileAttendancePunchRulesTest extends TestCase
{
    public function test_only_the_current_time_period_fields_are_allowed(): void
    {
        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('amin', '11:59:59'));
        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('amout', '11:59:59'));
        self::assertFalse(MobileAttendancePunchRules::fieldAllowedAt('pmin', '11:59:59'));

        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('pmin', '12:00:00'));
        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('pmout', '17:59:59'));
        self::assertFalse(MobileAttendancePunchRules::fieldAllowedAt('amin', '12:00:00'));

        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('otin', '18:00:00'));
        self::assertTrue(MobileAttendancePunchRules::fieldAllowedAt('otout', '23:59:59'));
        self::assertFalse(MobileAttendancePunchRules::fieldAllowedAt('pmout', '18:00:00'));
        self::assertFalse(MobileAttendancePunchRules::fieldAllowedAt('amin', 'invalid'));
    }

    public function test_legacy_zero_values_are_treated_as_unrecorded_punches(): void
    {
        foreach (['', '0', '00:00', '00:00:00', '00:00:00.000000'] as $emptyValue) {
            self::assertFalse(MobileAttendancePunchRules::hasRecordedPunch($emptyValue));
        }

        self::assertTrue(MobileAttendancePunchRules::hasRecordedPunch('08:01:00'));
        self::assertSame('pmin', MobileAttendancePunchRules::requiredInField('pmout'));
        self::assertSame('amout', MobileAttendancePunchRules::matchingOutField('amin'));
    }
}
