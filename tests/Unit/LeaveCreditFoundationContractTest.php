<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Leave\LeaveCreditBucket;
use App\Support\Leave\LeaveCreditDomainVersion;
use App\Support\Leave\LeaveTypeBucketResolver;
use App\Support\Leave\LeaveTypeCatalog;
use InvalidArgumentException;
use Tests\TestCase;

final class LeaveCreditFoundationContractTest extends TestCase
{
    public function test_bucket_catalog_is_exactly_vl_sl_sil_and_has_no_forced_bucket(): void
    {
        self::assertSame(['vl', 'sl', 'sil'], LeaveCreditBucket::all());
        self::assertTrue(LeaveCreditBucket::isValid('VL'));
        self::assertSame('sil', LeaveCreditBucket::normalize(' SIL '));
        self::assertFalse(LeaveCreditBucket::isValid('forced'));
        self::assertNull(LeaveCreditBucket::label('forced'));
    }

    public function test_domain_versions_and_leave_type_codes_are_locked(): void
    {
        self::assertSame(1, LeaveCreditDomainVersion::LEGACY);
        self::assertSame(2, LeaveCreditDomainVersion::SIL_AWARE);
        self::assertSame([1, 2], LeaveCreditDomainVersion::all());
        self::assertSame([1, 2, 3, 4, 5, 6], LeaveTypeCatalog::all());
    }

    public function test_legacy_resolver_preserves_forced_leave_as_vl_and_code_six_is_not_creditable(): void
    {
        self::assertSame('vl', LeaveTypeBucketResolver::resolve(1, LeaveCreditDomainVersion::LEGACY));
        self::assertSame('sl', LeaveTypeBucketResolver::resolve(2, LeaveCreditDomainVersion::LEGACY));
        self::assertSame('vl', LeaveTypeBucketResolver::resolve(4, LeaveCreditDomainVersion::LEGACY));
        self::assertNull(LeaveTypeBucketResolver::resolve(3, LeaveCreditDomainVersion::LEGACY));
        self::assertNull(LeaveTypeBucketResolver::resolve(5, LeaveCreditDomainVersion::LEGACY));
        self::assertNull(LeaveTypeBucketResolver::resolve(6, LeaveCreditDomainVersion::LEGACY));
    }

    public function test_sil_aware_resolver_maps_forced_and_service_incentive_to_one_sil_pool(): void
    {
        self::assertSame('vl', LeaveTypeBucketResolver::resolve(1, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertSame('sl', LeaveTypeBucketResolver::resolve(2, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertSame('sil', LeaveTypeBucketResolver::resolve(4, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertSame('sil', LeaveTypeBucketResolver::resolve(6, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertNull(LeaveTypeBucketResolver::resolve(3, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertNull(LeaveTypeBucketResolver::resolve(5, LeaveCreditDomainVersion::SIL_AWARE));
        self::assertNull(LeaveTypeBucketResolver::resolve(999, LeaveCreditDomainVersion::SIL_AWARE));
    }

    public function test_unsupported_domain_version_fails_explicitly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LeaveTypeBucketResolver::resolve(4, 3);
    }

    public function test_resolver_is_foundation_only_and_not_wired_into_live_filing_controller(): void
    {
        $controller = file_get_contents(base_path('app/Http/Controllers/Pages/Transactions/DtrFilling/LeaveController.php'));
        self::assertIsString($controller);
        self::assertStringNotContainsString('LeaveTypeBucketResolver', $controller);
    }
}
