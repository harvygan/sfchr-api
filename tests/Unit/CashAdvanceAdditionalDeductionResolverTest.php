<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\CashAdvanceAdditionalDeductionResolver;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CashAdvanceAdditionalDeductionResolverTest extends TestCase
{
    public function test_canonical_cutoff_keys_dates_and_schedule_identity_are_stable(): void
    {
        $resolver = new CashAdvanceAdditionalDeductionResolver();

        self::assertSame('2026-09-15', $resolver->parseKey('2026-09-1')->canonicalDate());
        self::assertSame('2026-09-30', $resolver->parseKey('2026-09-2')->canonicalDate());
        self::assertSame('September 2026 — 15th Cut-off', $resolver->displayForDate('2026-09-15'));
        self::assertSame('2026-09-1', $resolver->cutoffForSchedule(new EmployeeAccountChargeSchedule([
            'payroll_year' => 2026,
            'payroll_month' => 9,
            'payroll_period' => 1,
        ]))?->key());
    }

    public function test_invalid_browser_cutoff_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        (new CashAdvanceAdditionalDeductionResolver())->parseKey('September 2026 — 15th Cutoff');
    }

    public function test_latest_effective_approved_request_replaces_instead_of_accumulating(): void
    {
        $charge = new EmployeeAccountCharge();
        $charge->setRelation('additionalDeductionRequests', new Collection([
            $this->approvedRequest(1, 166.67, '2026-09-15'),
            $this->approvedRequest(2, 100.00, '2026-10-15'),
        ]));
        $resolver = new CashAdvanceAdditionalDeductionResolver();

        self::assertSame(0.0, $resolver->effectiveAmount($charge, new PayrollCutoff(2026, 8, 2)));
        self::assertSame(166.67, $resolver->effectiveAmount($charge, new PayrollCutoff(2026, 9, 1)));
        self::assertSame(166.67, $resolver->effectiveAmount($charge, new PayrollCutoff(2026, 9, 2)));
        self::assertSame(100.0, $resolver->effectiveAmount($charge, new PayrollCutoff(2026, 10, 1)));
    }

    private function approvedRequest(int $id, float $amount, string $effectiveDate): CashAdvanceAdditionalDeductionRequest
    {
        $request = new CashAdvanceAdditionalDeductionRequest([
            'approved_amount' => $amount,
            'requested_effective_date' => $effectiveDate,
            'approved_effective_date' => $effectiveDate,
            'status' => CashAdvanceAdditionalDeductionRequest::STATUS_APPROVED,
        ]);
        $request->setAttribute('id', $id);

        return $request;
    }
}
