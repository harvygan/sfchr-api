<?php

declare(strict_types=1);

namespace App\Services\Leave;

/** Resolves restrictions only; it neither awards nor reserves credits. */
final class LeaveTypeFundingRules
{
    public function resolve(array $type, array $approvedPolicy): array
    {
        $primary = $type['primary_bucket'];
        if ($primary === 'benefit') {
            // The frozen policy has no independent-benefit switch. Require consistent
            // unpaid permission across its configured credit buckets before allowing
            // an independent benefit's unpaid remainder.
            $bucketRules = array_values(array_filter($approvedPolicy['buckets'] ?? [], 'is_array'));
            $policyAllowsUnpaid = !$bucketRules || collect($bucketRules)->every(
                static fn(array $rule): bool => ($rule['insufficient_credit'] ?? null) !== 'reject');
            $typeAllowsUnpaid = ($type['benefit_policy']['excess'] ?? 'reject') === 'unpaid';
            return ['status' => 'ready', 'sources' => ['benefit'],
                'insufficient_credit' => $typeAllowsUnpaid && $policyAllowsUnpaid ? 'unpaid' : 'reject',
                'policy_unpaid_allowed' => $policyAllowsUnpaid];
        }
        if ($primary === 'none') return ['status' => 'unpaid', 'sources' => [], 'insufficient_credit' => 'unpaid', 'policy_unpaid_allowed' => true];
        if ($primary === 'birthday') return ['status' => 'ready', 'sources' => ['birthday'], 'insufficient_credit' => 'reject', 'policy_unpaid_allowed' => false];

        $policyRule = $approvedPolicy['buckets'][$primary] ?? null;
        if (! is_array($policyRule)) return ['status' => 'blocked', 'reason' => 'Primary credit is unavailable under the approved policy.', 'sources' => []];
        $allowed = $policyRule['funding_sources'] ?? [];
        if (! is_array($allowed) || ! in_array($primary, $allowed, true)) return ['status' => 'blocked', 'reason' => 'The approved policy does not permit the primary credit.', 'sources' => []];

        $sources = [$primary];
        if ($type['fallback_enabled']) {
            foreach ($type['fallback_sources'] as $candidate) {
                if (in_array($candidate, $allowed, true) && isset($approvedPolicy['buckets'][$candidate])) $sources[] = $candidate;
            }
        }
        $policyInsufficient = $policyRule['insufficient_credit'] ?? 'reject';
        $typeInsufficient = $type['insufficient_credit'];
        $insufficient = $typeInsufficient === 'reject' || $policyInsufficient === 'reject' ? 'reject' : 'unpaid';

        return ['status' => 'ready', 'sources' => $sources, 'insufficient_credit' => $insufficient,
            'policy_unpaid_allowed' => $policyInsufficient !== 'reject'];
    }
}
