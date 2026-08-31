<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\PayrollDeductionCapacityService;
use App\ValueObjects\Payroll\PayrollDeductionCapacityInput;
use App\ValueObjects\Payroll\ProtectedDeductionCandidate;
use App\ValueObjects\Payroll\ProtectedDeductionDecision;
use InvalidArgumentException;
use Tests\TestCase;

final class PayrollDeductionCapacityServiceTest extends TestCase
{
    private PayrollDeductionCapacityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PayrollDeductionCapacityService();
    }

    public function test_exactly_five_hundred_final_take_home_is_allowed(): void
    {
        $result = $this->evaluate(100000, 50000, [
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('ca')?->status);
        self::assertSame(50000, $result->decisionFor('ca')?->approvedCents);
        self::assertSame(50000, $result->finalTakeHomeCents());
    }

    public function test_cash_advance_deducts_before_retention_until_floor(): void
    {
        $result = $this->evaluate(100000, 50000, [
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
            $this->candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION, 50000),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('ca')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('retention')?->status);
        self::assertSame(50000, $result->finalTakeHomeCents());
    }

    public function test_government_loan_then_cash_advance_then_retention_priority_is_enforced(): void
    {
        $result = $this->evaluate(150000, 50000, [
            $this->candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION, 50000),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 50000),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('loan')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('ca')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('retention')?->status);
        self::assertSame(50000, $result->finalTakeHomeCents());
    }

    public function test_failed_government_loan_blocks_all_later_protected_candidates(): void
    {
        $result = $this->evaluate(100000, 50000, [
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 60000),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
            $this->candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION, 100),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('loan')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY, $result->decisionFor('ca')?->status);
        self::assertSame('loan', $result->decisionFor('ca')?->blockedByCandidateKey);
        self::assertSame(ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY, $result->decisionFor('retention')?->status);
        self::assertSame(100000, $result->finalTakeHomeCents());
    }

    public function test_later_government_loans_are_blocked_after_an_earlier_government_loan_fails(): void
    {
        $result = $this->evaluate(100000, 50000, [
            $this->candidate('loan-a', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 30000, 0),
            $this->candidate('loan-b', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 30000, 1),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 10000),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('loan-a')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('loan-b')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY, $result->decisionFor('ca')?->status);
        self::assertSame(70000, $result->finalTakeHomeCents());
    }

    public function test_all_three_protected_tiers_fit_exactly_at_the_floor(): void
    {
        $result = $this->evaluate(200000, 50000, [
            $this->candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION, 50000),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 50000),
        ]);

        self::assertSame(50000, $result->decisionFor('loan')?->approvedCents);
        self::assertSame(50000, $result->decisionFor('ca')?->approvedCents);
        self::assertSame(50000, $result->decisionFor('retention')?->approvedCents);
        self::assertSame(50000, $result->finalTakeHomeCents());
    }

    public function test_multiple_government_loans_reserve_the_tier_before_cash_advance(): void
    {
        $result = $this->evaluate(200000, 50000, [
            $this->candidate('loan-b', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 70000, 2),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
            $this->candidate('retention', ProtectedDeductionCandidate::TYPE_RETENTION, 20000),
            $this->candidate('loan-a', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 60000, 1),
        ]);

        self::assertSame(60000, $result->decisionFor('loan-a')?->approvedCents);
        self::assertSame(70000, $result->decisionFor('loan-b')?->approvedCents);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('ca')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY, $result->decisionFor('retention')?->status);
        self::assertSame(70000, $result->finalTakeHomeCents());
    }

    public function test_arrears_and_current_due_are_atomic_as_one_candidate(): void
    {
        $candidate = new ProtectedDeductionCandidate(
            key: 'loan',
            type: ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN,
            sourceReference: 1,
            sequence: 1,
            currentDueCents: 50000,
            arrearsDueCents: 50000,
        );
        $result = $this->evaluate(140000, 50000, [$candidate]);

        self::assertSame(100000, $result->decisionFor('loan')?->attemptedCents);
        self::assertSame(0, $result->decisionFor('loan')?->approvedCents);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $result->decisionFor('loan')?->status);
        self::assertSame(140000, $result->finalTakeHomeCents());
    }

    public function test_cents_precision_and_floor_zero_are_safe(): void
    {
        $belowFloor = $this->evaluate(99999, 50000, [
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 50000),
        ]);
        $floorZero = $this->evaluate(99, 0, [
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 99),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME, $belowFloor->decisionFor('loan')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $floorZero->decisionFor('loan')?->status);
        self::assertSame(0, $floorZero->finalTakeHomeCents());
    }

    public function test_zero_due_is_not_due_and_never_blocks_later_candidates(): void
    {
        $result = $this->evaluate(100000, 50000, [
            $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, 0),
            $this->candidate('ca', ProtectedDeductionCandidate::TYPE_CASH_ADVANCE, 50000),
        ]);

        self::assertSame(ProtectedDeductionDecision::STATUS_NOT_DUE, $result->decisionFor('loan')?->status);
        self::assertSame(ProtectedDeductionDecision::STATUS_DEDUCTED, $result->decisionFor('ca')?->status);
    }

    public function test_negative_net_before_protected_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PayrollDeductionCapacityInput(-1, 0, []);
    }

    public function test_negative_floor_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PayrollDeductionCapacityInput(0, -1, []);
    }

    public function test_negative_candidate_due_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->candidate('loan', ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN, -1);
    }

    /** @param list<ProtectedDeductionCandidate> $candidates */
    private function evaluate(int $netBeforeProtectedCents, int $floorCents, array $candidates)
    {
        return $this->service->evaluate(new PayrollDeductionCapacityInput(
            netBeforeProtectedCents: $netBeforeProtectedCents,
            minimumTakeHomeCents: $floorCents,
            candidates: $candidates,
        ));
    }

    private function candidate(string $key, string $type, int $currentDueCents, int $sequence = 0): ProtectedDeductionCandidate
    {
        return new ProtectedDeductionCandidate(
            key: $key,
            type: $type,
            sourceReference: $key,
            sequence: $sequence,
            currentDueCents: $currentDueCents,
            label: $key,
        );
    }
}
