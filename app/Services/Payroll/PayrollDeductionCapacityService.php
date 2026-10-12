<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\ValueObjects\Payroll\PayrollDeductionCapacityInput;
use App\ValueObjects\Payroll\PayrollDeductionCapacityResult;
use App\ValueObjects\Payroll\ProtectedDeductionCandidate;
use App\ValueObjects\Payroll\ProtectedDeductionDecision;

/**
 * Pure protected-deduction capacity evaluator.
 *
 * Persistence, schedule mutation, arrears creation, and payroll posting are
 * intentionally owned by later domain integrations.
 */
final class PayrollDeductionCapacityService
{
    public function evaluate(PayrollDeductionCapacityInput $input): PayrollDeductionCapacityResult
    {
        $candidates = $input->candidates;
        usort($candidates, static function (ProtectedDeductionCandidate $left, ProtectedDeductionCandidate $right): int {
            return [$left->priorityTier(), $left->totalDueCents(), $left->sequence, $left->key]
                <=> [$right->priorityTier(), $right->totalDueCents(), $right->sequence, $right->key];
        });

        $remainingCapacity = max(0, $input->netBeforeProtectedCents - $input->minimumTakeHomeCents);
        $initialCapacity = $remainingCapacity;
        $blockedByPriorityTier = null;
        $blockedByCandidateKey = null;
        $decisions = [];

        foreach ($candidates as $candidate) {
            $attempted = $candidate->totalDueCents();

            if ($attempted === 0) {
                $decisions[] = new ProtectedDeductionDecision(
                    candidateKey: $candidate->key,
                    status: ProtectedDeductionDecision::STATUS_NOT_DUE,
                    attemptedCents: 0,
                    approvedCents: 0,
                    deferredCents: 0,
                    remainingCapacityCents: $remainingCapacity,
                );
                continue;
            }

            if ($blockedByPriorityTier !== null && $candidate->priorityTier() > $blockedByPriorityTier) {
                $decisions[] = new ProtectedDeductionDecision(
                    candidateKey: $candidate->key,
                    status: ProtectedDeductionDecision::STATUS_BLOCKED_BY_HIGHER_PRIORITY,
                    attemptedCents: $attempted,
                    approvedCents: 0,
                    deferredCents: $attempted,
                    remainingCapacityCents: $remainingCapacity,
                    reasonCode: 'blocked_by_higher_priority',
                    blockedByCandidateKey: $blockedByCandidateKey,
                );
                continue;
            }

            if ($attempted <= $remainingCapacity) {
                $remainingCapacity -= $attempted;
                $decisions[] = new ProtectedDeductionDecision(
                    candidateKey: $candidate->key,
                    status: ProtectedDeductionDecision::STATUS_DEDUCTED,
                    attemptedCents: $attempted,
                    approvedCents: $attempted,
                    deferredCents: 0,
                    remainingCapacityCents: $remainingCapacity,
                );
                continue;
            }

            // Keep trying candidates at this priority tier. Candidates are
            // ordered by amount, so small charges are collected before larger
            // installments. A missed item still blocks lower-priority tiers.
            if ($blockedByPriorityTier === null) {
                $blockedByPriorityTier = $candidate->priorityTier();
                $blockedByCandidateKey = $candidate->key;
            }
            $decisions[] = new ProtectedDeductionDecision(
                candidateKey: $candidate->key,
                status: ProtectedDeductionDecision::STATUS_DEFERRED_MINIMUM_TAKE_HOME,
                attemptedCents: $attempted,
                approvedCents: 0,
                deferredCents: $attempted,
                remainingCapacityCents: $remainingCapacity,
                reasonCode: 'minimum_take_home',
            );
        }

        return new PayrollDeductionCapacityResult(
            netBeforeProtectedCents: $input->netBeforeProtectedCents,
            minimumTakeHomeCents: $input->minimumTakeHomeCents,
            initialProtectedCapacityCents: $initialCapacity,
            remainingProtectedCapacityCents: $remainingCapacity,
            decisions: $decisions,
        );
    }
}
