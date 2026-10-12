<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveCreditPolicy;
use App\Services\System\ActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Applies an explicit, audited amendment to future operational settings only.
 *
 * Entitlement/history columns on leave_credit_year_snapshots remain immutable.
 * This service is the sole controlled bypass for the snapshot model's normal
 * Eloquent immutability guard and updates only the allow-listed fields below.
 */
final class LeaveCreditOperationalSettingsAmendmentService
{
    private const RLV_FIELDS = [
        'remaining_value_eligible_vl',
        'remaining_value_eligible_sl',
        'remaining_value_eligible_sil',
    ];

    private const DTR_FIELDS = [
        'dtr_leave_credit_conversion_enabled',
        'dtr_leave_credit_conversion_bucket',
        'dtr_leave_credit_conversion_eligible_vl',
        'dtr_leave_credit_conversion_eligible_sl',
        'dtr_leave_credit_conversion_eligible_sil',
    ];

    private const MONETIZATION_FIELDS = [
        'monetization_enabled',
        'monetization_cutoff_month',
        'monetization_cutoff_day',
        'monetization_payroll_cutoff',
        'monetization_eligible_vl',
        'monetization_eligible_sl',
        'monetization_eligible_sil',
        'monetization_classification',
    ];

    private const INTEGER_FIELDS = [
        'monetization_cutoff_month',
        'monetization_cutoff_day',
        'monetization_payroll_cutoff',
        'monetization_classification',
    ];

    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /** @return array<string, mixed> */
    public function preview(LeaveCreditPolicy|int $policy, int $creditYear): array
    {
        $policy = $this->policy($policy);
        $details = [];

        foreach ($this->snapshots($policy, $creditYear) as $snapshot) {
            $classification = $this->classifySnapshot($snapshot, $policy, $creditYear);
            if ($classification['skip_reason'] !== null) {
                $details[] = $this->detail($snapshot, $classification['skip_reason'], false, false, 0);
                continue;
            }

            $events = $this->monetizationEvents((int) $snapshot->id);
            $changes = $this->changesFor($policy, $events->isEmpty());
            $before = $this->values($snapshot, array_keys($changes));
            $after = array_merge($before, $changes);
            $differenceFields = $this->differenceFields($before, $after);
            $details[] = $this->detail(
                $snapshot,
                null,
                $differenceFields !== [],
                $events->isNotEmpty(),
                count($differenceFields),
                false,
                $events->isEmpty() ? null : $this->monetizationLockReason($events),
                $differenceFields,
                $before,
                $after,
            );
        }

        return $this->summary($policy, $creditYear, $details);
    }

    /** @return array<string, mixed> */
    public function apply(LeaveCreditPolicy|int $policy, int $creditYear, string $reason, int $actorUserId): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => ['An Apply Reason is required.']]);
        }
        if (mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => ['Apply Reason must not exceed 1,000 characters.']]);
        }

        return DB::transaction(function () use ($policy, $creditYear, $reason, $actorUserId): array {
            $policy = $this->policy($policy, true);
            $details = [];

            foreach ($this->snapshots($policy, $creditYear, true) as $snapshot) {
                $classification = $this->classifySnapshot($snapshot, $policy, $creditYear);
                if ($classification['skip_reason'] !== null) {
                    $details[] = $this->detail($snapshot, $classification['skip_reason'], false, false, 0);
                    continue;
                }

                $events = $this->monetizationEvents((int) $snapshot->id, true);
                $changes = $this->changesFor($policy, $events->isEmpty());
                $before = $this->values($snapshot, array_keys($changes));
                $after = array_merge($before, $changes);
                $differenceFields = $this->differenceFields($before, $after);

                if ($differenceFields !== []) {
                    DB::table('leave_credit_year_snapshots')
                        ->where('id', (int) $snapshot->id)
                        ->update($changes + ['updated_at' => now()]);

                    $this->logger->write(
                        'leave_credit_operational_settings',
                        'apply',
                        json_encode([
                            'snapshot_id' => (int) $snapshot->id,
                            'employee_id' => (int) $snapshot->employee_id,
                            'credit_year' => (int) $snapshot->credit_year,
                            'policy_id' => (int) $policy->id,
                            'policy_source' => $classification['source'],
                            'before' => $before,
                            'after' => $after,
                            'monetization_locked' => $events->isNotEmpty(),
                            'reason' => $reason,
                        ], JSON_THROW_ON_ERROR),
                        (int) $snapshot->employee_id,
                        $actorUserId,
                    );
                }

                $updated = $differenceFields !== [];
                $details[] = $this->detail(
                    $snapshot,
                    null,
                    $updated,
                    $events->isNotEmpty(),
                    count($differenceFields),
                    $updated,
                    $events->isEmpty() ? null : $this->monetizationLockReason($events),
                    $differenceFields,
                    $before,
                    $after,
                );
            }

            return $this->summary($policy, $creditYear, $details, $reason);
        }, 3);
    }

    private function policy(LeaveCreditPolicy|int $policy, bool $lock = false): LeaveCreditPolicy
    {
        $query = LeaveCreditPolicy::query()->whereKey($policy instanceof LeaveCreditPolicy ? $policy->getKey() : $policy);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function snapshots(LeaveCreditPolicy $policy, int $creditYear, bool $lock = false): Collection
    {
        $query = DB::table('leave_credit_year_snapshots')
            ->where('source', 'policy')
            ->where('policy_id', (int) $policy->id)
            ->where('credit_year', $creditYear)
            ->whereNotNull('initialized_at')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /** @return array{source: string|null, skip_reason: string|null} */
    private function classifySnapshot(object $snapshot, LeaveCreditPolicy $policy, int $creditYear): array
    {
        $assignment = DB::table('employee_leave_credit_policy_assignments')
            ->where('employee_id', (int) $snapshot->employee_id)
            ->first(['policy_id', 'effective_from_year']);

        if ($assignment !== null && $creditYear >= (int) $assignment->effective_from_year) {
            return (int) $assignment->policy_id === (int) $policy->id
                ? ['source' => 'employee_override', 'skip_reason' => null]
                : ['source' => null, 'skip_reason' => 'Skipped — current employee override resolves to a different policy.'];
        }

        $defaultPolicyId = DB::table('leave_credit_policy_settings')
            ->where('id', 1)
            ->value('default_policy_id');

        return (int) $defaultPolicyId === (int) $policy->id
            ? ['source' => 'company_default', 'skip_reason' => null]
            : ['source' => null, 'skip_reason' => 'Skipped — current company-default authority does not match this policy.'];
    }

    private function monetizationEvents(int $snapshotId, bool $lock = false): Collection
    {
        if (! Schema::hasTable('leave_credit_monetizations')) {
            return collect();
        }

        $query = DB::table('leave_credit_monetizations')
            ->where('snapshot_id', $snapshotId)
            ->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /** @return array<string, mixed> */
    private function changesFor(LeaveCreditPolicy $policy, bool $includeMonetization): array
    {
        $dtrEligible = [];
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $field = 'dtr_leave_credit_conversion_eligible_'.$bucket;
            $dtrEligible[$bucket] = $policy->{$field} !== null
                ? (bool) $policy->{$field}
                : (bool) ($policy->dtr_leave_credit_conversion_enabled
                    && $policy->dtr_leave_credit_conversion_bucket === $bucket);
        }
        $selectedDtrBuckets = array_keys(array_filter($dtrEligible));
        $compatibilityBucket = $policy->dtr_leave_credit_conversion_bucket;
        if (! (bool) $policy->dtr_leave_credit_conversion_enabled) {
            $compatibilityBucket = null;
        } elseif (! in_array($compatibilityBucket, ['vl', 'sl', 'sil'], true)) {
            $compatibilityBucket = count($selectedDtrBuckets) === 1 ? $selectedDtrBuckets[0] : null;
        }

        $changes = [
            'remaining_value_eligible_vl' => (int) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (int) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (int) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (int) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $compatibilityBucket,
            'dtr_leave_credit_conversion_eligible_vl' => (int) $dtrEligible['vl'],
            'dtr_leave_credit_conversion_eligible_sl' => (int) $dtrEligible['sl'],
            'dtr_leave_credit_conversion_eligible_sil' => (int) $dtrEligible['sil'],
        ];

        if ($includeMonetization) {
            foreach (self::MONETIZATION_FIELDS as $field) {
                $value = $policy->{$field};
                $changes[$field] = is_bool($value) ? (int) $value : $value;
            }
        }

        return $changes;
    }

    /** @param array<int, string> $fields @return array<string, mixed> */
    private function values(object $snapshot, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $snapshot->{$field} ?? null;
            $values[$field] = in_array($field, array_merge(self::RLV_FIELDS, [
                'dtr_leave_credit_conversion_enabled',
                'dtr_leave_credit_conversion_eligible_vl',
                'dtr_leave_credit_conversion_eligible_sl',
                'dtr_leave_credit_conversion_eligible_sil',
            ], self::INTEGER_FIELDS, [
                'monetization_enabled', 'monetization_eligible_vl', 'monetization_eligible_sl', 'monetization_eligible_sil',
            ]), true) ? (int) $value : $value;
        }

        return $values;
    }

    private function monetizationLockReason(Collection $events): string
    {
        if (Schema::hasTable('payrelease') && Schema::hasColumn('payrelease', 'leave_credit_monetization_id')) {
            $links = DB::table('payrelease')
                ->whereIn('leave_credit_monetization_id', $events->pluck('id')->map(static fn ($id): int => (int) $id)->all())
                ->get(['payrel']);

            if ($links->contains(static fn (object $row): bool => (int) ($row->payrel ?? 0) === 1)) {
                return 'LOCKED / SKIPPED — monetization history is linked to finalized payroll.';
            }
            if ($links->isNotEmpty()) {
                return 'LOCKED / SKIPPED — monetization history is linked to draft payroll.';
            }
        }

        return 'LOCKED / SKIPPED — immutable monetization evaluation already exists.';
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @return array<int, string> */
    private function differenceFields(array $before, array $after): array
    {
        $fields = [];
        foreach ($before as $field => $value) {
            $next = $after[$field] ?? null;
            $left = $value === '' ? null : $value;
            $right = $next === '' ? null : $next;
            if ($left === null || $right === null) {
                if ($left !== $right) {
                    $fields[] = $field;
                }
                continue;
            }
            if ((string) $left !== (string) $right) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** @param array<int, array<string, mixed>> $details @return array<string, mixed> */
    private function summary(LeaveCreditPolicy $policy, int $creditYear, array $details, ?string $reason = null): array
    {
        $eligible = count(array_filter($details, static fn (array $detail): bool => $detail['skip_reason'] === null));
        $willUpdate = count(array_filter($details, static fn (array $detail): bool => $detail['will_update'] === true));

        return [
            'policy_id' => (int) $policy->id,
            'credit_year' => $creditYear,
            'eligible_snapshots' => $eligible,
            'will_update' => $willUpdate,
            'updated' => count(array_filter($details, static fn (array $detail): bool => $detail['updated'] === true)),
            'locked_monetization' => count(array_filter($details, static fn (array $detail): bool => $detail['monetization_locked'] === true)),
            'skipped' => count(array_filter($details, static fn (array $detail): bool => $detail['skip_reason'] !== null)),
            'no_op_reason' => $willUpdate === 0
                ? ($eligible > 0
                    ? 'No operational settings changed. Grant/entitlement changes must be applied through Current-Year Policy Revision or Next-Year Policy Revision.'
                    : 'No eligible initialized snapshots are available for operational settings in this credit year.')
                : null,
            'reason' => $reason,
            'details' => $details,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(object $snapshot, ?string $skipReason, bool $willUpdate, bool $monetizationLocked, int $changeCount, bool $updated = false, ?string $monetizationLockReason = null, array $differenceFields = [], ?array $before = null, ?array $after = null): array
    {
        return [
            'snapshot_id' => (int) $snapshot->id,
            'employee_id' => (int) $snapshot->employee_id,
            'credit_year' => (int) $snapshot->credit_year,
            'skip_reason' => $skipReason,
            'will_update' => $willUpdate,
            'updated' => $updated,
            'monetization_locked' => $monetizationLocked,
            'monetization_lock_reason' => $monetizationLockReason,
            'change_count' => $changeCount,
            'difference_fields' => $differenceFields,
            'before' => $before,
            'after' => $after,
        ];
    }
}
