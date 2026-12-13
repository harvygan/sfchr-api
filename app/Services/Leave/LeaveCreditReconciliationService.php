<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Single authority boundary for policy revisions, reset/reinitialization, and
 * historical paid/unpaid reconciliation. Legacy Leave/DTR tables remain
 * factual sources; this service stores only revision and allocation facts.
 */
final class LeaveCreditReconciliationService
{
    public const STATE_INITIALIZED = 'initialized';
    public const STATE_REVISED = 'revised';
    public const STATE_RESET = 'reset';
    public const STATE_REINITIALIZED = 'reinitialized';

    public const TRIGGER_INITIALIZE = 'initialize';
    public const TRIGGER_POLICY_REVISION = 'policy_revision';
    public const TRIGGER_RESET = 'reset';
    public const TRIGGER_REINITIALIZE = 'reinitialize';
    public const TRIGGER_ASSIGNMENT = 'assignment_override';
    public const TRIGGER_CANCELLATION = 'cancellation';
    public const TRIGGER_DTR_REVERSAL = 'dtr_reversal';
    public const TRIGGER_ADJUSTMENT = 'retroactive_adjustment';
    public const TRIGGER_APPROVAL = 'approval';

    private const SCALE = 1000;

    public static function hasSchema(): bool
    {
        return Schema::hasTable('employee_leave_credit_authority_revisions')
            && Schema::hasTable('leave_credit_reconciliation_runs')
            && Schema::hasTable('leave_credit_reconciliation_items');
    }

    public function __construct(
        private readonly LeaveCreditAnnualGrantCalculator $annualGrants,
    ) {
    }

    public function current(int $employeeId, int $creditYear, bool $lock = false): ?object
    {
        if (! Schema::hasTable('employee_leave_credit_authority_revisions')) {
            return null;
        }

        $query = DB::table('employee_leave_credit_authority_revisions')
            ->where('employee_id', $employeeId)
            ->where('credit_year', $creditYear)
            ->where('is_current', true)
            ->orderByDesc('revision_no')
            ->limit(2);
        if ($lock) {
            $query->lockForUpdate();
        }
        $rows = $query->get();
        if ($rows->count() > 1) {
            throw new \DomainException('Multiple active leave-credit authorities exist for the employee and credit year.');
        }

        return $rows->first();
    }

    /** Match the currently adopted, frozen entitlement authority only. */
    private function usesPostedEntitlement(object $candidate, object $authority): bool
    {
        if ((int) ($candidate->authority_revision_id ?? 0) !== (int) $authority->id) return false;
        if (($candidate->state ?? null) === 'testing') return app()->environment('testing');
        if (($candidate->state ?? null) !== 'operational' || empty($candidate->adoption_id)) return false;
        $payload = is_string($authority->payload ?? null)
            ? json_decode($authority->payload, true)
            : ($authority->payload ?? null);
        return is_array($payload) && ($payload['adopted_entitlement'] ?? false) === true
            && (int) ($authority->policy_id ?? 0) === (int) DB::table('leave_credit_policy_adoptions')
                ->where('id', $candidate->adoption_id)->value('policy_id');
    }

    public function policyPayload(LeaveCreditPolicy $policy, EmployeeModel $employee, int $creditYear): array
    {
        $effectivityMonth = match ($policy->effectivity_basis) {
            LeaveCreditPolicy::EFFECTIVITY_CONFIGURED_MONTH => (int) ($policy->effectivity_month ?: 1),
            LeaveCreditPolicy::EFFECTIVITY_HIRE_MONTH => $this->hireMonth($employee),
            default => 1,
        };
        $annual = $policy->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT;
        $grants = $annual
            ? $this->annualGrants->calculateWithSil(
                $policy->vl_credit_amount,
                $policy->sl_credit_amount,
                $policy->sil_credit_amount ?? 0,
                (string) $policy->annual_proration_method,
                $effectivityMonth,
            )
            : null;

        return [
            'source' => 'policy',
            'domain_version' => 2,
            'policy_id' => (int) $policy->id,
            'policy_name_snapshot' => (string) $policy->name,
            'credit_year' => $creditYear,
            'accrual_method' => (string) $policy->accrual_method,
            'vl_credit_amount' => $this->decimal($this->units($policy->vl_credit_amount)),
            'sl_credit_amount' => $this->decimal($this->units($policy->sl_credit_amount)),
            'sil_credit_amount' => $this->decimal($this->units($policy->sil_credit_amount ?? 0)),
            'effectivity_basis' => (string) $policy->effectivity_basis,
            'resolved_effectivity_month' => $effectivityMonth,
            'annual_proration_method' => $policy->annual_proration_method,
            'calculated_annual_grant_vl' => $grants['vl_amount'] ?? null,
            'calculated_annual_grant_sl' => $grants['sl_amount'] ?? null,
            'calculated_annual_grant_sil' => $grants['sil_amount'] ?? null,
            'opening_vl' => '0.000',
            'opening_sl' => '0.000',
            'opening_sil' => '0.000',
            'carryover_vl' => '0.000',
            'carryover_sl' => '0.000',
            'carryover_sil' => '0.000',
            'manual_opening_adjustment_vl' => '0.000',
            'manual_opening_adjustment_sl' => '0.000',
            'manual_opening_adjustment_sil' => '0.000',
            'manual_opening_reason' => null,
            'vl_carryover_enabled' => (bool) $policy->vl_carryover_enabled,
            'vl_carryover_limit' => $policy->vl_carryover_limit,
            'sl_carryover_enabled' => (bool) $policy->sl_carryover_enabled,
            'sl_carryover_limit' => $policy->sl_carryover_limit,
            'sil_carryover_enabled' => (bool) ($policy->sil_carryover_enabled ?? false),
            'sil_carryover_limit' => $policy->sil_carryover_limit ?? null,
            'remaining_value_eligible_vl' => (bool) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (bool) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (bool) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->dtrEligible($policy, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->dtrEligible($policy, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->dtrEligible($policy, 'sil'),
            'override_zero' => false,
        ];
    }

    public function snapshotPayload(object $snapshot): array
    {
        $payload = (array) $snapshot;
        $payload['override_zero'] = false;
        $payload['authority_state'] = self::STATE_INITIALIZED;

        foreach ([
            'vl_credit_amount', 'sl_credit_amount', 'sil_credit_amount',
            'opening_vl', 'opening_sl', 'opening_sil',
            'carryover_vl', 'carryover_sl', 'carryover_sil',
            'manual_opening_adjustment_vl', 'manual_opening_adjustment_sl', 'manual_opening_adjustment_sil',
        ] as $field) {
            if (array_key_exists($field, $payload) && $payload[$field] !== null) {
                $payload[$field] = $this->decimal($this->units($payload[$field]));
            }
        }

        return $payload;
    }

    public function ensurePolicyRevision(
        LeaveCreditPolicy $policy,
        int $creditYear,
        int $actorUserId,
        string $scope = 'baseline',
        ?array $payload = null,
        ?string $reason = null,
        bool $forceNew = false,
    ): ?object {
        if (! Schema::hasTable('leave_credit_policy_revisions')) {
            return null;
        }

        $payload ??= $this->policyModelPayload($policy);
        $payloadHash = $this->hashPayload($payload);
        $existing = DB::table('leave_credit_policy_revisions')
            ->where('policy_id', $policy->id)
            ->where('credit_year', $creditYear)
            ->where('revision_hash', $payloadHash)
            ->first();
        if ($existing && ! $forceNew) {
            return $existing;
        }

        $revisionNo = ((int) DB::table('leave_credit_policy_revisions')
            ->where('policy_id', $policy->id)
            ->where('credit_year', $creditYear)
            ->max('revision_no')) + 1;
        // A deliberate material edit is an auditable revision event even when
        // its resulting policy payload matches an older revision. The frozen
        // schema uniquely indexes the hash, so include the new revision
        // identity only for this explicit compensating/new-revision path.
        $hash = $forceNew
            ? $this->hashPayload($payload + ['__revision_scope' => $scope, '__revision_no' => $revisionNo])
            : $payloadHash;
        $now = now();
        $id = DB::table('leave_credit_policy_revisions')->insertGetId([
            'policy_id' => $policy->id,
            'credit_year' => $creditYear,
            'revision_no' => $revisionNo,
            'scope' => $scope,
            'revision_hash' => $hash,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_by' => $actorUserId > 0 ? $actorUserId : null,
            'reason' => $reason,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('leave_credit_policy_revisions')->where('id', $id)->first();
    }

    /** @return array<string, mixed> */
    public function previewReset(EmployeeModel|int $employee, int $creditYear, ?string $fingerprint = null, bool $lock = false): array
    {
        $employee = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);
        $authority = $this->current((int) $employee->id, $creditYear, $lock);
        if ($authority === null) {
            return ['status' => 'not_initialized', 'fingerprint' => null];
        }

        $asOf = CarbonImmutable::today();
        $balance = $this->balance($employee, $creditYear, $asOf);
        $authorityPayload = $this->payload($authority);
        $policyRevision = $this->policyRevisionForAuthority($authority, $lock);
        $policyRevisionPayload = $policyRevision?->payload;
        if (is_string($policyRevisionPayload)) {
            $policyRevisionPayload = json_decode($policyRevisionPayload, true);
        }
        $policyRevisionPayload = is_array($policyRevisionPayload) ? $policyRevisionPayload : [];
        $events = $this->events($employee, $creditYear, $asOf, true);
        $reservations = $this->reservationMaterial($employee, $creditYear);
        $adjustments = $this->adjustmentMaterial($employee, $creditYear);
        $payroll = $this->payrollMaterial($employee, $creditYear);
        $releasedPayrollImpact = $this->releasedPayrollExists($employee, $creditYear);
        $material = [
            'operation' => 'reset',
            'fingerprint_version' => 3,
            'employee' => [
                'id' => (int) $employee->id,
                'dtrid' => $employee->dtrid === null ? null : (int) $employee->dtrid,
                'entrydate' => (string) ($employee->entrydate ?? ''),
            ],
            'employee_id' => (int) $employee->id,
            'credit_year' => $creditYear,
            'current_authority' => [
                'id' => (int) $authority->id,
                'revision_no' => (int) $authority->revision_no,
                'state' => (string) $authority->state,
                'cycle_key' => (string) $authority->cycle_key,
                'policy_id' => $authority->policy_id === null ? null : (int) $authority->policy_id,
                'policy_revision_id' => $authority->policy_revision_id === null ? null : (int) $authority->policy_revision_id,
                'snapshot_id' => $authority->snapshot_id === null ? null : (int) $authority->snapshot_id,
                'vl_entitlement' => $this->decimal($this->units($authority->vl_entitlement)),
                'sl_entitlement' => $this->decimal($this->units($authority->sl_entitlement)),
                'sil_entitlement' => $this->decimal($this->units($authority->sil_entitlement)),
                'payload' => $authorityPayload,
            ],
            'policy_revision' => $this->rowMaterial($policyRevision),
            'policy_revision_payload' => $policyRevisionPayload,
            'balance' => $this->resetBalanceMaterial($balance),
            'events' => $events,
            'reservations' => $reservations,
            'adjustments' => $adjustments,
            'payroll' => $payroll,
            'released_payroll_impact' => $releasedPayrollImpact,
        ];

        return [
            'status' => $authority->state === self::STATE_RESET ? 'reset' : 'initialized',
            'authority_state' => $authority->state,
            'authority_revision' => (int) $authority->revision_no,
            'authority_id' => (int) $authority->id,
            'credit_year' => $creditYear,
            'employee_id' => (int) $employee->id,
            'policy_id' => $authority->policy_id === null ? null : (int) $authority->policy_id,
            'policy_name' => $authorityPayload['policy_name_snapshot'] ?? ($policyRevisionPayload['name'] ?? null),
            'policy_revision_id' => $authority->policy_revision_id === null ? null : (int) $authority->policy_revision_id,
            'policy_revision' => $policyRevision?->revision_no === null ? null : (int) $policyRevision->revision_no,
            'policy_revision_hash' => $policyRevision?->revision_hash,
            'entitlement_vl' => $this->decimal($this->units($authority->vl_entitlement)),
            'entitlement_sl' => $this->decimal($this->units($authority->sl_entitlement)),
            'entitlement_sil' => $this->decimal($this->units($authority->sil_entitlement)),
            'entitlement' => $this->decimal($this->units($authority->vl_entitlement) + $this->units($authority->sl_entitlement) + $this->units($authority->sil_entitlement)),
            'consumed' => $this->decimal($balance['consumed_total_units']),
            'funded' => $this->decimal($balance['funded_total_units']),
            'unpaid' => $this->decimal($balance['unfunded_total_units']),
            'reserved' => $this->decimal($balance['reserved_total_units']),
            'available' => $this->decimal($balance['available_to_file_units']),
            'released_payroll_impact' => $releasedPayrollImpact,
            'available_vl' => $this->decimal((int) ($balance['available_vl_units'] ?? 0)),
            'available_sl' => $this->decimal((int) ($balance['available_sl_units'] ?? 0)),
            'available_sil' => $this->decimal((int) ($balance['available_sil_units'] ?? 0)),
            'dtr_leave_credit_conversion_enabled' => (bool) ($authorityPayload['dtr_leave_credit_conversion_enabled'] ?? false),
            'dtr_leave_credit_conversion_eligible_vl' => (bool) ($authorityPayload['dtr_leave_credit_conversion_eligible_vl'] ?? false),
            'dtr_leave_credit_conversion_eligible_sl' => (bool) ($authorityPayload['dtr_leave_credit_conversion_eligible_sl'] ?? false),
            'dtr_leave_credit_conversion_eligible_sil' => (bool) ($authorityPayload['dtr_leave_credit_conversion_eligible_sil'] ?? false),
            'impact' => [
                'current_funded_units' => (int) $balance['funded_total_units'],
                'current_unfunded_units' => (int) $balance['unfunded_total_units'],
                'reset_funded_units' => 0,
                'reset_unfunded_units' => (int) $balance['consumed_total_units'],
                'pending_reservation_units' => (int) $balance['reserved_total_units'],
                'released_payroll_impact' => $releasedPayrollImpact,
            ],
            'material' => $material,
            'fingerprint' => $this->fingerprint($material),
        ];
    }

    /**
     * Build the authoritative, reinitialize-only projection. Reset and
     * reinitialize deliberately have different fingerprints: a Reset preview
     * describes the current authority, while this projection describes the
     * authority and financial result that reinitialization would create.
     *
     * @return array<string, mixed>
     */
    public function previewReinitialize(EmployeeModel|int $employee, int $creditYear): array
    {
        $employee = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);
        $authority = $this->current((int) $employee->id, $creditYear);

        if ($authority === null) {
            return ['status' => 'not_initialized', 'fingerprint' => null];
        }
        if ($authority->state !== self::STATE_RESET) {
            return [
                'status' => 'not_reset',
                'authority_state' => $authority->state,
                'authority_revision' => (int) $authority->revision_no,
                'authority_id' => (int) $authority->id,
                'credit_year' => $creditYear,
                'employee_id' => (int) $employee->id,
                'fingerprint' => null,
            ];
        }

        $inputs = $this->resolvePolicyInputs($employee, $creditYear);

        return $this->buildReinitializePreview($employee, $creditYear, $authority, $inputs);
    }

    /** @return array<string, mixed> */
    private function resolvePolicyInputs(EmployeeModel $employee, int $creditYear, bool $lock = false): array
    {
        $assignmentQuery = EmployeeLeaveCreditPolicyAssignment::query()
            ->where('employee_id', $employee->id);
        if ($lock) {
            $assignmentQuery->lockForUpdate();
        }
        $assignment = $assignmentQuery->first();

        $settingQuery = LeaveCreditPolicySetting::query()->whereKey(1);
        if ($lock) {
            $settingQuery->lockForUpdate();
        }
        $setting = $settingQuery->first();

        $policyIds = collect([
            $assignment?->policy_id,
            $setting?->default_policy_id,
            app(LeaveCreditPolicyResolver::class)->categoryPolicyId($employee),
        ])->filter()->map(fn ($id): int => (int) $id)->unique()->sort()->values();
        $policiesQuery = LeaveCreditPolicy::query()->whereIn('id', $policyIds->all())->orderBy('id');
        if ($lock) {
            $policiesQuery->lockForUpdate();
        }
        $policies = $policiesQuery->get()->keyBy('id');

        if ($assignment !== null) {
            $assignment->setRelation('policy', $policies->get((int) $assignment->policy_id));
        }
        if ($setting !== null) {
            $setting->setRelation('defaultPolicy', $policies->get((int) $setting->default_policy_id));
        }

        $resolution = app(LeaveCreditPolicyResolver::class)->resolveLoaded($assignment, $setting, $creditYear, $employee);
        $policy = $resolution['policy'];
        $revision = $policy === null ? null : $this->yearPolicyRevision((int) $policy->id, $creditYear, $lock);
        $payload = $policy === null ? [] : $this->policyPayload($policy, $employee, $creditYear);

        return [
            'resolution' => $resolution,
            'assignment' => $assignment,
            'setting' => $setting,
            'policy' => $policy,
            'policy_revision' => $revision,
            'payload' => $payload,
        ];
    }

    /** @param array<string, mixed> $inputs @return array<string, mixed> */
    private function buildReinitializePreview(EmployeeModel $employee, int $creditYear, object $authority, array $inputs): array
    {
        $policy = $inputs['policy'];
        if (! $policy instanceof LeaveCreditPolicy) {
            return [
                'status' => 'blocked',
                'blocker_code' => 'no_policy',
                'blocker' => 'No current applicable Leave Credit policy is configured.',
                'authority_state' => $authority->state,
                'authority_revision' => (int) $authority->revision_no,
                'authority_id' => (int) $authority->id,
                'credit_year' => $creditYear,
                'employee_id' => (int) $employee->id,
                'fingerprint' => null,
            ];
        }

        $payload = $inputs['payload'];
        $projection = $this->projectReinitializeBalance($employee, $creditYear, $payload);
        $revision = $inputs['policy_revision'];
        $revisionMaterial = $revision === null ? null : $this->rowMaterial($revision);
        $assignment = $inputs['assignment'];
        $setting = $inputs['setting'];
        $events = $this->events($employee, $creditYear, CarbonImmutable::today(), true);
        $reservations = $this->reservationMaterial($employee, $creditYear);
        $adjustments = $this->adjustmentMaterial($employee, $creditYear);
        $payroll = $this->payrollMaterial($employee, $creditYear);
        $earned = [
            'vl' => $projection['earned_vl_units'],
            'sl' => $projection['earned_sl_units'],
            'sil' => $projection['earned_sil_units'],
        ];

        $material = [
            'operation' => self::TRIGGER_REINITIALIZE,
            'fingerprint_version' => 2,
            'employee' => [
                'id' => (int) $employee->id,
                'dtrid' => $employee->dtrid === null ? null : (int) $employee->dtrid,
                'entrydate' => (string) ($employee->entrydate ?? ''),
                'emrem' => (int) ($employee->emrem ?? 0),
            ],
            'credit_year' => $creditYear,
            'current_authority' => [
                'id' => (int) $authority->id,
                'revision_no' => (int) $authority->revision_no,
                'state' => (string) $authority->state,
                'cycle_key' => (string) $authority->cycle_key,
                'policy_id' => $authority->policy_id === null ? null : (int) $authority->policy_id,
                'policy_revision_id' => $authority->policy_revision_id === null ? null : (int) $authority->policy_revision_id,
                'snapshot_id' => $authority->snapshot_id === null ? null : (int) $authority->snapshot_id,
            ],
            'resolution_source' => (string) ($inputs['resolution']['source'] ?? 'none'),
            'assignment' => $this->rowMaterial($assignment),
            'default_setting' => $this->rowMaterial($setting),
            'policy' => $this->rowMaterial($policy),
            'policy_revision' => $revisionMaterial,
            'policy_revision_hash' => $revision?->revision_hash ?? $this->hashPayload($this->policyModelPayload($policy)),
            'payload' => $payload,
            'projection' => $this->balanceMaterial($projection),
            'entitlement' => $earned,
            'events' => array_map(fn (array $event): array => [
                'source_type' => $event['source_type'],
                'source_id' => (string) $event['source_id'],
                'effective_date' => $event['effective_date'],
                'event_timestamp' => (string) $event['event_timestamp'],
                'actual_units' => (int) $event['actual_units'],
                'old_funded_units' => (int) $event['old_funded_units'],
                'old_allocations' => $event['old_allocations'],
                'bucket' => $event['bucket'],
            ], $events),
            'reservations' => $reservations,
            'adjustments' => $adjustments,
            'payroll' => $payroll,
        ];

        $dtrUnits = array_sum(array_map(
            static fn (array $event): int => in_array($event['source_type'], ['dtr', 'dtr_legacy'], true) ? (int) $event['actual_units'] : 0,
            $events,
        ));

        return [
            'status' => 'reset',
            'authority_state' => (string) $authority->state,
            'authority_revision' => (int) $authority->revision_no,
            'authority_id' => (int) $authority->id,
            'authority_cycle_key' => (string) $authority->cycle_key,
            'credit_year' => $creditYear,
            'employee_id' => (int) $employee->id,
            'policy_id' => (int) $policy->id,
            'policy_name' => (string) $policy->name,
            'policy_revision_id' => $revision?->id === null ? null : (int) $revision->id,
            'policy_revision' => $revision?->revision_no === null ? null : (int) $revision->revision_no,
            'policy_revision_hash' => (string) $material['policy_revision_hash'],
            'resolution_source' => (string) ($inputs['resolution']['source'] ?? 'none'),
            'entitlement_vl' => $this->decimal($projection['earned_vl_units']),
            'entitlement_sl' => $this->decimal($projection['earned_sl_units']),
            'entitlement_sil' => $this->decimal($projection['earned_sil_units']),
            'entitlement' => $this->decimal($projection['earned_total_units']),
            'earned' => $this->decimal($projection['earned_total_units']),
            'consumed' => $this->decimal($projection['consumed_total_units']),
            'funded' => $this->decimal($projection['funded_total_units']),
            'unpaid' => $this->decimal($projection['unfunded_total_units']),
            'reserved' => $this->decimal($projection['reserved_total_units']),
            'available' => $this->decimal($projection['available_to_file_units']),
            'historical_consumed' => $this->decimal($projection['consumed_total_units']),
            'projected_funded' => $this->decimal($projection['funded_total_units']),
            'projected_unfunded' => $this->decimal($projection['unfunded_total_units']),
            'projected_available' => $this->decimal($projection['available_to_file_units']),
            'dtr_impact' => $this->decimal($dtrUnits),
            'reservation_impact' => $this->decimal($projection['reserved_total_units']),
            'payroll_impact' => $payroll,
            'released_payroll_impact' => $this->releasedPayrollExists($employee, $creditYear),
            'impact' => [
                'consumed_units' => $projection['consumed_total_units'],
                'funded_units' => $projection['funded_total_units'],
                'unfunded_units' => $projection['unfunded_total_units'],
                'reserved_units' => $projection['reserved_total_units'],
                'available_units' => $projection['available_to_file_units'],
                'dtr_units' => $dtrUnits,
                'payroll' => $payroll,
            ],
            'material' => $material,
            'fingerprint' => $this->fingerprint($material),
        ];
    }

    /** @return array<string, int|float|string|bool|null> */
    private function projectReinitializeBalance(EmployeeModel $employee, int $creditYear, array $payload): array
    {
        $earned = $this->earned($payload, $creditYear, CarbonImmutable::today());
        $events = $this->events($employee, $creditYear, CarbonImmutable::today(), true);
        [$planned, $actual, $funded, $actualTotal] = $this->planEvents($events, $earned, $payload);
        $pending = $this->reservations($employee, $creditYear, CarbonImmutable::today(), null);
        $reserved = $this->repriceReservations($pending, $earned, $funded);
        $fundedTotal = array_sum($funded);
        $earnedTotal = array_sum($earned);
        $reservedTotal = array_sum($reserved);
        $unfunded = max(0, $actualTotal - $fundedTotal);

        return [
            'planned_events' => $planned,
            'earned_vl_units' => $earned['vl'],
            'earned_sl_units' => $earned['sl'],
            'earned_sil_units' => $earned['sil'],
            'earned_total_units' => $earnedTotal,
            'consumed_total_units' => $actualTotal,
            'funded_total_units' => $fundedTotal,
            'unfunded_total_units' => $unfunded,
            'reserved_total_units' => $reservedTotal,
            'available_to_file_units' => max(0, $earnedTotal - $fundedTotal - $reservedTotal),
        ];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, int>, 2: array<string, int>, 3: int} */
    private function planEvents(array $events, array $earned, array $payload): array
    {
        $remainingByBucket = $earned;
        $actual = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $funded = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $actualTotal = 0;
        $planned = [];

        foreach ($events as $event) {
            foreach ($this->allocationBuckets($event['old_allocations'] ?? []) as $bucket => $units) {
                $actual[$bucket] += $units;
            }
            $actualTotal += (int) $event['actual_units'];
            $poolRemaining = array_sum(array_map(static fn (int $units): int => max(0, $units), $remainingByBucket));
            $newFunded = min((int) $event['actual_units'], $poolRemaining);
            $newAllocations = $this->allocate($event, $newFunded, $payload, $remainingByBucket);
            $newFunded = array_sum($newAllocations);
            foreach ($newAllocations as $bucket => $units) {
                $funded[$bucket] += $units;
            }
            $planned[] = [
                'source_type' => $event['source_type'],
                'source_id' => (string) $event['source_id'],
                'actual_units' => (int) $event['actual_units'],
                'new_funded_units' => $newFunded,
                'new_unfunded_units' => max(0, (int) $event['actual_units'] - $newFunded),
                'new_allocations' => $newAllocations,
            ];
        }

        return [$planned, $actual, $funded, $actualTotal];
    }

    /** @return list<array<string, mixed>> */
    private function reservationMaterial(EmployeeModel $employee, int $creditYear): array
    {
        if (! Schema::hasTable('leavefile')) {
            return [];
        }

        return DB::table('leavefile')
            ->where('emid', $employee->id)
            ->whereYear('filingdate', $creditYear)
            ->where(function ($query): void { $query->whereNull('hrrev')->orWhere('hrrev', 0); })
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => $this->rowMaterial($row))
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function adjustmentMaterial(EmployeeModel $employee, int $creditYear): array
    {
        if (! Schema::hasTable('leave_credit_adjustments') || ! Schema::hasTable('leave_credit_year_snapshots')) {
            return [];
        }

        return DB::table('leave_credit_adjustments as a')
            ->join('leave_credit_year_snapshots as s', 's.id', '=', 'a.snapshot_id')
            ->where('s.employee_id', $employee->id)
            ->where('s.credit_year', $creditYear)
            ->orderBy('a.id')
            ->get(['a.*'])
            ->map(fn (object $row): array => $this->rowMaterial($row))
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function payrollMaterial(EmployeeModel $employee, int $creditYear): array
    {
        if (! Schema::hasTable('payrelease')) {
            return [];
        }

        $query = DB::table('payrelease')->where('emid', $employee->id);
        if (Schema::hasColumn('payrelease', 'lyr')) {
            $query->where('lyr', $creditYear);
        }

        $orderColumn = Schema::hasColumn('payrelease', 'id')
            ? 'id'
            : (Schema::hasColumn('payrelease', 'payid') ? 'payid' : null);
        if ($orderColumn !== null) {
            $query->orderBy($orderColumn);
        }

        return $query->get()->map(fn (object $row): array => $this->rowMaterial($row))->all();
    }

    /** Lock all factual inputs that can change the reinitialize projection. */
    private function lockReinitializeInputs(EmployeeModel $employee, int $creditYear): void
    {
        if (Schema::hasTable('leavefile')) {
            DB::table('leavefile')->where('emid', $employee->id)->whereYear('filingdate', $creditYear)->lockForUpdate()->get();
        }
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            DB::table('dtr_leave_credit_conversions')->where('employee_id', $employee->id)->where('credit_year', $creditYear)->lockForUpdate()->get();
        }
        if (Schema::hasTable('leave_credit_adjustments') && Schema::hasTable('leave_credit_year_snapshots')) {
            DB::table('leave_credit_adjustments as a')
                ->join('leave_credit_year_snapshots as s', 's.id', '=', 'a.snapshot_id')
                ->where('s.employee_id', $employee->id)
                ->where('s.credit_year', $creditYear)
                ->lockForUpdate()->get(['a.id']);
        }
        if (Schema::hasTable('payrelease')) {
            $query = DB::table('payrelease')->where('emid', $employee->id);
            if (Schema::hasColumn('payrelease', 'lyr')) {
                $query->where('lyr', $creditYear);
            }
            $query->lockForUpdate()->get();
        }
    }

    /** @return array<string, mixed>|null */
    private function rowMaterial(?object $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $attributes = method_exists($row, 'getAttributes') ? $row->getAttributes() : get_object_vars($row);
        foreach ($attributes as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $attributes[$key] = $value->format('Y-m-d H:i:s.u');
            }
        }
        ksort($attributes);

        return $attributes;
    }

    /** @return array<string, mixed> */
    public function previewPolicyRevision(
        LeaveCreditPolicy $policy,
        int $creditYear,
        string $scope,
        ?array $employeeIds = null,
    ): array {
        if (! self::hasSchema()) {
            return ['status' => 'legacy_schema', 'affected' => 0, 'credit_year' => $creditYear, 'scope' => $scope];
        }
        $query = DB::table('employee_leave_credit_authority_revisions')
            ->where('credit_year', $creditYear)
            ->where('is_current', true)
            ->where('state', '!=', self::STATE_RESET)
            ->where('policy_id', $policy->id);
        if ($employeeIds !== null) {
            $query->whereIn('employee_id', $employeeIds);
        }
        $rows = $query->orderBy('employee_id')->get(['employee_id', 'state', 'revision_no']);
        $consumed = 0;
        $funded = 0;
        $unfunded = 0;
        $reserved = 0;
        $released = 0;
        foreach ($rows as $row) {
            $employee = EmployeeModel::query()->find((int) $row->employee_id);
            if ($employee === null) continue;
            $balance = $this->balance($employee, $creditYear, CarbonImmutable::today());
            $consumed += (int) ($balance['consumed_total_units'] ?? 0);
            $funded += (int) ($balance['funded_total_units'] ?? 0);
            $unfunded += (int) ($balance['unfunded_total_units'] ?? 0);
            $reserved += (int) ($balance['reserved_total_units'] ?? 0);
            $released += $this->releasedPayrollExists($employee, $creditYear) ? 1 : 0;
        }

        return [
            'status' => $scope === 'current_year' ? 'ready_to_apply' : 'scheduled',
            'scope' => $scope,
            'credit_year' => $creditYear,
            'policy_id' => (int) $policy->id,
            'affected' => $rows->count(),
            'reset_skipped' => DB::table('employee_leave_credit_authority_revisions')->where('credit_year', $creditYear)->where('is_current', true)->where('state', self::STATE_RESET)->where('policy_id', $policy->id)->count(),
            'consumed_units' => $consumed,
            'funded_units_before' => $funded,
            'unfunded_units_before' => $unfunded,
            'reserved_units_before' => $reserved,
            'released_payroll_employees' => $released,
            'reconciliation_order' => 'effective_date, event_timestamp, source_type, source_id',
        ];
    }

    /** @return array<string, mixed> */
    public function createInitialAuthority(
        EmployeeModel $employee,
        int $creditYear,
        int $snapshotId,
        int $policyId,
        int $actorUserId,
        ?string $reason = null,
    ): ?object {
        if (! self::hasSchema()) {
            return null;
        }

        EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
        $existing = $this->current((int) $employee->id, $creditYear, true);
        if ($existing !== null) {
            return $existing;
        }

        $snapshot = DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->first();
        if ($snapshot === null) {
            throw new \DomainException('The initialized leave-credit snapshot is unavailable.');
        }
        $policy = LeaveCreditPolicy::query()->find($policyId);
        if ($policy === null) {
            throw new \DomainException('The initialized leave-credit policy is unavailable.');
        }
        $payload = $this->snapshotPayload($snapshot);
        $policyRevision = $this->ensurePolicyRevision($policy, $creditYear, $actorUserId, 'baseline', $this->policyModelPayload($policy), 'Initial authority baseline.');

        $authority = $this->insertAuthority(
            $employee,
            $creditYear,
            self::STATE_INITIALIZED,
            $payload,
            (int) $policy->id,
            $policyRevision?->id,
            $snapshotId,
            null,
            $actorUserId,
            $reason,
        );

        $this->reconcileAuthority($employee, $authority, self::TRIGGER_INITIALIZE, $actorUserId, $reason);

        return $authority;
    }

    /** @return array<string, mixed> */
    public function reset(
        EmployeeModel|int $employee,
        int $creditYear,
        string $reason,
        int $actorUserId,
        ?string $fingerprint = null,
    ): array {
        $this->assertReason($reason);
        $employee = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);

        return DB::transaction(function () use ($employee, $creditYear, $reason, $actorUserId, $fingerprint): array {
            $employee = EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $current = $this->current((int) $employee->id, $creditYear, true);
            if ($current === null) {
                throw new \DomainException('The employee/year is not initialized.');
            }
            if ($current->state === self::STATE_RESET) {
                return $this->previewReset($employee, $creditYear);
            }
            // The employee row is the canonical lock. Re-read the current
            // authority and its policy revision under that lock so a preview
            // cannot be confirmed against an older authority/policy payload.
            $this->assertFingerprint($fingerprint, $this->previewReset($employee, $creditYear, null, true));

            $this->deactivate($current->id);
            $this->bindOldCycleAdjustments((int) $current->id, (int) $employee->id, $creditYear);
            $payload = $this->payload($current);
            $payload['authority_state'] = self::STATE_RESET;
            $payload['override_zero'] = true;
            foreach (['opening_vl', 'opening_sl', 'opening_sil', 'carryover_vl', 'carryover_sl', 'carryover_sil'] as $key) {
                $payload[$key] = '0.000';
            }

            $authority = $this->insertAuthority($employee, $creditYear, self::STATE_RESET, $payload, $current->policy_id, $current->policy_revision_id, $current->snapshot_id, $current->id, $actorUserId, $reason);
            $this->syncCompatibilityProjection($employee, $creditYear, $payload);
            $this->reconcileAuthority($employee, $authority, self::TRIGGER_RESET, $actorUserId, $reason);

            return $this->previewReset($employee, $creditYear);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function reinitialize(
        EmployeeModel|int $employee,
        int $creditYear,
        int $actorUserId,
        string $reason,
        ?string $fingerprint = null,
    ): array {
        $this->assertReason($reason);
        $employee = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);

        return DB::transaction(function () use ($employee, $creditYear, $actorUserId, $reason, $fingerprint): array {
            $employee = EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $current = $this->current((int) $employee->id, $creditYear, true);
            if ($current === null || $current->state !== self::STATE_RESET) {
                throw new \DomainException('Only an employee/year in Reset state may be reinitialized.');
            }
            $this->lockReinitializeInputs($employee, $creditYear);
            $inputs = $this->resolvePolicyInputs($employee, $creditYear, true);
            $preview = $this->buildReinitializePreview($employee, $creditYear, $current, $inputs);
            $this->assertFingerprint($fingerprint, $preview);

            $resolution = $inputs['resolution'];
            if (! $resolution['policy']) {
                throw new \DomainException('No current applicable Leave Credit policy is configured.');
            }
            $policy = $resolution['policy'];
            $policyRevision = $inputs['policy_revision'];
            if ($policyRevision === null) {
                $policyRevision = $this->ensurePolicyRevision(
                    $policy,
                    $creditYear,
                    $actorUserId,
                    'reinitialize',
                    $this->policyModelPayload($policy),
                    $reason,
                );
            }
            $payload = $inputs['payload'];
            $payload['authority_state'] = self::STATE_REINITIALIZED;
            $payload['override_zero'] = false;
            $this->deactivate($current->id);
            $authority = $this->insertAuthority($employee, $creditYear, self::STATE_REINITIALIZED, $payload, (int) $policy->id, $policyRevision?->id, $current->snapshot_id, $current->id, $actorUserId, $reason);
            $this->syncCompatibilityProjection($employee, $creditYear, $payload);
            $this->reconcileAuthority($employee, $authority, self::TRIGGER_REINITIALIZE, $actorUserId, $reason);

            return $this->previewReset($employee, $creditYear);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function reconcileCurrent(
        EmployeeModel|int $employee,
        int $creditYear,
        string $trigger,
        int $actorUserId = 0,
        ?string $reason = null,
    ): array {
        if (! self::hasSchema()) {
            return ['status' => 'legacy_schema'];
        }
        $employee = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);

        return DB::transaction(function () use ($employee, $creditYear, $trigger, $actorUserId, $reason): array {
            $employee = EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $authority = $this->current((int) $employee->id, $creditYear, true);
            if ($authority === null) {
                return ['status' => 'not_initialized', 'employee_id' => (int) $employee->id, 'credit_year' => $creditYear];
            }
            $run = $this->reconcileAuthority($employee, $authority, $trigger, $actorUserId, $reason);
            $balance = $this->balance($employee, $creditYear, CarbonImmutable::today());

            return [
                'status' => 'reconciled',
                'run_id' => (int) $run->id,
                'employee_id' => (int) $employee->id,
                'credit_year' => $creditYear,
                'balance' => $balance,
            ];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function applyAssignmentOverride(
        EmployeeModel $employee,
        int $creditYear,
        ?LeaveCreditPolicy $policy,
        int $actorUserId,
        string $reason = 'Employee policy assignment changed.',
    ): array {
        if (! self::hasSchema() || $policy === null) {
            return ['status' => 'not_applied'];
        }

        return DB::transaction(function () use ($employee, $creditYear, $policy, $actorUserId, $reason): array {
            $employee = EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $current = $this->current((int) $employee->id, $creditYear, true);
            if ($current === null || $current->state === self::STATE_RESET) {
                return ['status' => 'not_applied', 'reason' => $current?->state ?? 'not_initialized'];
            }
            $payload = $this->policyPayload($policy, $employee, $creditYear);
            $oldPayload = $this->payload($current);
            foreach (['opening_vl', 'opening_sl', 'opening_sil', 'carryover_vl', 'carryover_sl', 'carryover_sil', 'manual_opening_adjustment_vl', 'manual_opening_adjustment_sl', 'manual_opening_adjustment_sil', 'manual_opening_reason'] as $key) {
                if (array_key_exists($key, $oldPayload)) {
                    $payload[$key] = $oldPayload[$key];
                }
            }
            $revision = $this->ensurePolicyRevision($policy, $creditYear, $actorUserId, 'assignment_override', $this->policyModelPayload($policy), $reason);
            $this->deactivate($current->id);
            $authority = $this->insertAuthority(
                $employee,
                $creditYear,
                self::STATE_REVISED,
                $payload,
                (int) $policy->id,
                $revision?->id,
                $current->snapshot_id,
                $current->id,
                $actorUserId,
                $reason,
            );
            $this->syncCompatibilityProjection($employee, $creditYear, $payload);
            $run = $this->reconcileAuthority($employee, $authority, self::TRIGGER_ASSIGNMENT, $actorUserId, $reason);

            return ['status' => 'applied', 'authority_revision_id' => (int) $authority->id, 'run_id' => (int) $run->id];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function applyPolicyRevision(
        LeaveCreditPolicy $policy,
        int $creditYear,
        int $actorUserId,
        string $scope,
        string $reason,
        ?array $employeeIds = null,
        bool $forceNewRevision = false,
    ): array {
        if (! in_array($scope, ['current_year', 'next_year'], true)) {
            throw ValidationException::withMessages(['scope' => ['Choose Current Year + Reconcile or Next Credit Year.']]);
        }
        $payload = $this->policyModelPayload($policy);
        $revision = $this->ensurePolicyRevision($policy, $creditYear, $actorUserId, $scope, $payload, $reason, $forceNewRevision);
        if ($scope !== 'current_year') {
            return ['policy_revision_id' => $revision?->id, 'credit_year' => $creditYear, 'affected' => 0, 'state' => 'scheduled'];
        }

        $query = DB::table('employee_leave_credit_authority_revisions')
            ->where('credit_year', $creditYear)
            ->where('is_current', true)
            ->where('state', '!=', self::STATE_RESET)
            ->where('policy_id', $policy->id);
        if ($employeeIds !== null) {
            $query->whereIn('employee_id', $employeeIds);
        }
        // Do not lock authority rows before the canonical employee row. A
        // Reset/Reinitialize/Leave/DTR path always locks employee first; the
        // policy batch must follow the same order to avoid cross-path deadlock.
        $authorities = $query->orderBy('employee_id')->get();
        $affected = 0;
        foreach ($authorities as $current) {
            $employee = EmployeeModel::query()->find((int) $current->employee_id);
            if (! $employee) {
                continue;
            }
            DB::transaction(function () use ($employee, $current, $policy, $revision, $creditYear, $actorUserId, $reason): void {
                EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
                $locked = $this->current((int) $employee->id, $creditYear, true);
                if (!$locked || (int) $locked->id !== (int) $current->id || $locked->state === self::STATE_RESET) {
                    return;
                }
                $payload = $this->policyPayload($policy, $employee, $creditYear);
                $oldPayload = $this->payload($locked);
                foreach (['opening_vl', 'opening_sl', 'opening_sil', 'carryover_vl', 'carryover_sl', 'carryover_sil', 'manual_opening_adjustment_vl', 'manual_opening_adjustment_sl', 'manual_opening_adjustment_sil', 'manual_opening_reason'] as $key) {
                    if (array_key_exists($key, $oldPayload)) {
                        $payload[$key] = $oldPayload[$key];
                    }
                }
                $this->deactivate($locked->id);
                $authority = $this->insertAuthority($employee, $creditYear, self::STATE_REVISED, $payload, (int) $policy->id, $revision?->id, $locked->snapshot_id, $locked->id, $actorUserId, $reason);
                $this->syncCompatibilityProjection($employee, $creditYear, $payload);
                $this->reconcileAuthority($employee, $authority, self::TRIGGER_POLICY_REVISION, $actorUserId, $reason);
            }, 3);
            $affected++;
        }

        return ['policy_revision_id' => $revision?->id, 'credit_year' => $creditYear, 'affected' => $affected, 'state' => 'applied'];
    }

    /** @return array<string, mixed> */
    public function balance(
        EmployeeModel $employee,
        int $creditYear,
        CarbonImmutable|string $asOfDate,
        ?int $excludeLeaveRequestId = null,
        bool $includeReservations = true,
        bool $includeCanonicalFutureFinalizations = true,
    ): array
    {
        $asOf = $asOfDate instanceof CarbonImmutable ? $asOfDate : CarbonImmutable::parse($asOfDate);
        $authority = $this->current((int) $employee->id, $creditYear);
        if ($authority === null) {
            return ['configured' => false, 'credit_year' => $creditYear, 'as_of_date' => $asOf->toDateString(), 'integrity_error' => false, 'integrity_warnings' => ['Leave credits are not configured.']];
        }
        $payload = $this->payload($authority);
        $earned = $this->earned($payload, $creditYear, $asOf);
        $newEntitlement = null;
        if (Schema::hasTable('leave_credit_entitlement_authorities')) {
            $candidate = DB::table('leave_credit_entitlement_authorities')
                ->where('employee_id', $employee->id)->where('credit_year', $creditYear)->first();
            if ($candidate && $this->usesPostedEntitlement($candidate, $authority)) {
                $newEntitlement = $candidate;
            }
        }
        $effectivityMonth = (int) ($payload['resolved_effectivity_month'] ?? 1);
        $earnedMonths = $this->earnedMonths($creditYear, $asOf, $effectivityMonth);
        $opening = [
            'vl' => $this->units($payload['opening_vl'] ?? 0),
            'sl' => $this->units($payload['opening_sl'] ?? 0),
            'sil' => $this->units($payload['opening_sil'] ?? 0),
        ];
        $postedCarryover = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        if ($newEntitlement !== null) {
            $frozen = json_decode((string) $newEntitlement->frozen_rules, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($frozen) || !hash_equals((string) $newEntitlement->rule_fingerprint,
                hash('sha256', json_encode($frozen, JSON_THROW_ON_ERROR)))) {
                throw new \DomainException('Frozen entitlement authority is invalid.');
            }
            $opening = array_replace($opening, array_map(fn ($value): int => $this->units($value),
                array_intersect_key($frozen['opening'] ?? [], $opening)));
            $earned = $opening;
            $awardRows = DB::table('leave_credit_entitlement_events')->where('employee_id', $employee->id)
                ->where('accounting_year', $creditYear)->whereDate('effective_date', '<=', $asOf->toDateString())
                ->get(['bucket', 'amount', 'event_type']);
            foreach ($awardRows as $award) {
                if (array_key_exists((string) $award->bucket, $earned)
                    && !in_array($award->event_type, ['manual_adjustment', 'manual_adj_reversal'], true)) {
                    $earned[$award->bucket] += $this->units($award->amount);
                    if ($award->event_type === 'carryover') $postedCarryover[$award->bucket] += $this->units($award->amount);
                }
            }
        }
        $enrollment = app(AcademicEnrollmentCreditService::class);
        if ($enrollment->available()) {
            foreach ($enrollment->replacedBuckets($employee, $creditYear) as $bucket) {
                if ($newEntitlement === null) {
                    $earned[$bucket] -= ($payload['accrual_method'] ?? 'monthly') === 'annual_upfront'
                        ? ($earnedMonths > 0 ? $this->units($payload['calculated_annual_grant_'.$bucket] ?? 0) : 0)
                        : $this->units($payload[$bucket.'_credit_amount'] ?? 0) * $earnedMonths;
                }
            }
            foreach ($enrollment->postedUnits((int) $employee->id, $creditYear, $asOf) as $bucket => $units) {
                $earned[$bucket] += $units;
            }
        }
        $monthly = ($payload['accrual_method'] ?? 'monthly') === 'monthly'
            ? [
                'vl' => $this->units($payload['vl_credit_amount'] ?? 0),
                'sl' => $this->units($payload['sl_credit_amount'] ?? 0),
                'sil' => $this->units($payload['sil_credit_amount'] ?? 0),
            ]
            : ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $annualGrant = [
            'vl' => ($payload['calculated_annual_grant_vl'] ?? null) === null ? null : $this->units($payload['calculated_annual_grant_vl']),
            'sl' => ($payload['calculated_annual_grant_sl'] ?? null) === null ? null : $this->units($payload['calculated_annual_grant_sl']),
            'sil' => ($payload['calculated_annual_grant_sil'] ?? null) === null ? null : $this->units($payload['calculated_annual_grant_sil']),
        ];
        $projected = ($payload['accrual_method'] ?? 'monthly') === 'annual_upfront'
            ? [
                'vl' => $annualGrant['vl'] ?? 0,
                'sl' => $annualGrant['sl'] ?? 0,
                'sil' => $annualGrant['sil'] ?? 0,
            ]
            : [
                'vl' => $monthly['vl'] * (13 - $effectivityMonth),
                'sl' => $monthly['sl'] * (13 - $effectivityMonth),
                'sil' => $monthly['sil'] * (13 - $effectivityMonth),
            ];
        if ($newEntitlement !== null) {
            foreach (['vl', 'sl', 'sil'] as $bucket) {
                $monthly[$bucket] = ($frozen['buckets'][$bucket]['earning_method'] ?? null) === 'monthly'
                    ? $this->units($frozen['buckets'][$bucket]['credit_amount'] ?? 0) : 0;
                $projected[$bucket] = 0;
            }
            $calculator = app(LeaveCreditEntitlementCalculator::class);
            foreach (['vl', 'sl', 'sil'] as $bucket) {
                $rule = $frozen['buckets'][$bucket] ?? null;
                if (!is_array($rule)) continue;
                if ($bucket === 'sil' && ($rule['amount_basis'] ?? '') === 'service_cumulative') continue;
                $calculated = $calculator->fixed($bucket, $rule,
                    ['hire_date' => $employee->entrydate ? substr((string) $employee->entrydate, 0, 10) : null,
                        'eligible_from' => $frozen['facts']['eligible_from'] ?? null,
                        'eligible_until' => $frozen['facts']['eligible_until'] ?? null,
                        'eligible_intervals' => $frozen['facts']['eligible_intervals'] ?? null],
                    $creditYear, CarbonImmutable::create($creditYear, 12, 31));
                $projected[$bucket] = (int) ($calculated['projected_units'] ?? 0);
            }
        }
        foreach ($enrollment->replacedBuckets($employee, $creditYear) as $bucket) {
            $monthly[$bucket] = 0;
            $projected[$bucket] = 0;
        }
        if ($authority->state === self::STATE_RESET || ($payload['override_zero'] ?? false)) {
            $earned = ['vl' => 0, 'sl' => 0, 'sil' => 0];
            $projected = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        }
        $adjustment = $this->activeAdjustments($employee, $creditYear, $authority, $asOf);
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $earned[$bucket] += $adjustment[$bucket];
        }
        $events = $this->events(
            $employee,
            $creditYear,
            $asOf,
            $includeCanonicalFutureFinalizations,
            $newEntitlement !== null,
        );
        $actual = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $funded = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $actualTotal = 0;
        foreach ($events as $event) {
            $actualTotal += (int) $event['actual_units'];
            foreach ($this->allocationBuckets($event['old_allocations'] ?? []) as $bucket => $units) {
                $actual[$bucket] += $units;
            }
            $fundedAllocations = $this->latestFundingAllocationsForSource(
                $authority,
                $event['source_type'],
                $event['source_id'],
            );
            foreach ($fundedAllocations ?? $this->allocationBuckets($event['old_allocations'] ?? []) as $bucket => $units) {
                $funded[$bucket] += $units;
            }
        }
        $pendingReservations = $includeReservations ? $this->reservations($employee, $creditYear, $asOf, $excludeLeaveRequestId) : ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $fundedTotal = array_sum($funded);
        $reserved = $this->repriceReservations($pendingReservations, $earned, $funded);
        $reservedTotal = array_sum($reserved);
        $earnedTotal = array_sum($earned);
        $available = max(0, $earnedTotal - $fundedTotal - $reservedTotal);
        $unfunded = max(0, $actualTotal - $fundedTotal);

        $result = [
            'configured' => true,
            'integrity_error' => false,
            'credit_year' => $creditYear,
            'as_of_date' => $asOf->toDateString(),
            'authority_state' => $authority->state,
            'authority_revision' => (int) $authority->revision_no,
            'authority_revision_id' => (int) $authority->id,
            'policy_revision_id' => $authority->policy_revision_id === null ? null : (int) $authority->policy_revision_id,
            'current_revision' => (int) $authority->revision_no,
            'snapshot_id' => $authority->snapshot_id === null ? null : (int) $authority->snapshot_id,
            'snapshot_source' => 'authority_revision',
            'policy_id' => $authority->policy_id === null ? null : (int) $authority->policy_id,
            'policy_name_snapshot' => $payload['policy_name_snapshot'] ?? null,
            'authority_cycle_key' => $authority->cycle_key,
            'domain_version' => (int) ($payload['domain_version'] ?? 2),
            'is_sil_aware' => (int) ($payload['domain_version'] ?? 2) === 2,
            'accrual_method' => $payload['accrual_method'] ?? 'monthly',
            'effectivity_month' => $effectivityMonth,
            'stored_effectivity_month' => $effectivityMonth,
            'earned_months' => $earnedMonths,
            'opening_vl' => $this->fromUnits($opening['vl']), 'opening_sl' => $this->fromUnits($opening['sl']), 'opening_sil' => $this->fromUnits($opening['sil']),
            'posted_carryover_vl' => $this->fromUnits($postedCarryover['vl']), 'posted_carryover_sl' => $this->fromUnits($postedCarryover['sl']), 'posted_carryover_sil' => $this->fromUnits($postedCarryover['sil']),
            'monthly_accrual_vl' => $this->fromUnits($monthly['vl']), 'monthly_accrual_sl' => $this->fromUnits($monthly['sl']), 'monthly_accrual_sil' => $this->fromUnits($monthly['sil']),
            'accrued_vl' => $this->fromUnits($earned['vl'] - $opening['vl'] - $adjustment['vl']), 'accrued_sl' => $this->fromUnits($earned['sl'] - $opening['sl'] - $adjustment['sl']), 'accrued_sil' => $this->fromUnits($earned['sil'] - $opening['sil'] - $adjustment['sil']),
            'adjustment_vl' => $this->fromUnits($adjustment['vl']), 'adjustment_sl' => $this->fromUnits($adjustment['sl']), 'adjustment_sil' => $this->fromUnits($adjustment['sil']),
            'annual_grant_vl' => $annualGrant['vl'] === null ? null : $this->fromUnits($annualGrant['vl']), 'annual_grant_sl' => $annualGrant['sl'] === null ? null : $this->fromUnits($annualGrant['sl']), 'annual_grant_sil' => $annualGrant['sil'] === null ? null : $this->fromUnits($annualGrant['sil']),
            'projected_year_vl' => $this->fromUnits($projected['vl']), 'projected_year_sl' => $this->fromUnits($projected['sl']), 'projected_year_sil' => $this->fromUnits($projected['sil']),
            'projected_year_total' => $this->fromUnits($projected['vl'] + $projected['sl']),
            'projected_year_entitlement' => $this->fromUnits($opening['vl'] + $opening['sl'] + $projected['vl'] + $projected['sl']),
            'projected_year_total_all_buckets' => $this->fromUnits($projected['vl'] + $projected['sl'] + $projected['sil']),
            'projected_year_entitlement_all_buckets' => $this->fromUnits($opening['vl'] + $opening['sl'] + $opening['sil'] + $projected['vl'] + $projected['sl'] + $projected['sil']),
            'earned_vl' => $this->fromUnits($earned['vl']), 'earned_sl' => $this->fromUnits($earned['sl']), 'earned_sil' => $this->fromUnits($earned['sil']),
            'consumed_vl' => $this->fromUnits($actual['vl']), 'consumed_sl' => $this->fromUnits($actual['sl']), 'consumed_sil' => $this->fromUnits($actual['sil']),
            'funded_vl' => $this->fromUnits($funded['vl']), 'funded_sl' => $this->fromUnits($funded['sl']), 'funded_sil' => $this->fromUnits($funded['sil']),
            'unfunded_vl' => $this->fromUnits(max(0, $actual['vl'] - $funded['vl'])), 'unfunded_sl' => $this->fromUnits(max(0, $actual['sl'] - $funded['sl'])), 'unfunded_sil' => $this->fromUnits(max(0, $actual['sil'] - $funded['sil'])),
            'reserved_vl' => $this->fromUnits($reserved['vl']), 'reserved_sl' => $this->fromUnits($reserved['sl']), 'reserved_sil' => $this->fromUnits($reserved['sil']),
            'available_vl' => $this->fromUnits(max(0, $earned['vl'] - $funded['vl'] - $reserved['vl'])), 'available_sl' => $this->fromUnits(max(0, $earned['sl'] - $funded['sl'] - $reserved['sl'])), 'available_sil' => $this->fromUnits(max(0, $earned['sil'] - $funded['sil'] - $reserved['sil'])),
            'display_available_vl' => $this->fromUnits(max(0, $earned['vl'] - $funded['vl'] - $reserved['vl'])), 'display_available_sl' => $this->fromUnits(max(0, $earned['sl'] - $funded['sl'] - $reserved['sl'])), 'display_available_sil' => $this->fromUnits(max(0, $earned['sil'] - $funded['sil'] - $reserved['sil'])),
            'remaining_vl' => $this->fromUnits($earned['vl'] - $actual['vl']), 'remaining_sl' => $this->fromUnits($earned['sl'] - $actual['sl']), 'remaining_sil' => $this->fromUnits($earned['sil'] - $actual['sil']),
            'display_remaining_vl' => $this->fromUnits(max(0, $earned['vl'] - $actual['vl'])), 'display_remaining_sl' => $this->fromUnits(max(0, $earned['sl'] - $actual['sl'])), 'display_remaining_sil' => $this->fromUnits(max(0, $earned['sil'] - $actual['sil'])),
            'available_to_file' => $this->fromUnits($available),
            'available_to_file_units' => $available,
            'consumed_total' => $this->fromUnits($actualTotal), 'consumed_total_units' => $actualTotal,
            'funded_total' => $this->fromUnits($fundedTotal), 'funded_total_units' => $fundedTotal,
            'unfunded_total' => $this->fromUnits($unfunded), 'unfunded_total_units' => $unfunded,
            'reserved_total' => $this->fromUnits($reservedTotal), 'reserved_total_units' => $reservedTotal,
            'earned_total' => $this->fromUnits($earnedTotal), 'earned_total_units' => $earnedTotal,
            'remaining_total' => $this->fromUnits($earnedTotal - $actualTotal), 'remaining_total_units' => $earnedTotal - $actualTotal,
            'available_total' => $this->fromUnits($available), 'available_total_units' => $available,
            'available_vl_units' => max(0, $earned['vl'] - $funded['vl'] - $reserved['vl']), 'available_sl_units' => max(0, $earned['sl'] - $funded['sl'] - $reserved['sl']), 'available_sil_units' => max(0, $earned['sil'] - $funded['sil'] - $reserved['sil']),
            'remaining_value_eligible_vl' => (bool) ($payload['remaining_value_eligible_vl'] ?? true), 'remaining_value_eligible_sl' => (bool) ($payload['remaining_value_eligible_sl'] ?? true), 'remaining_value_eligible_sil' => (bool) ($payload['remaining_value_eligible_sil'] ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($payload['dtr_leave_credit_conversion_enabled'] ?? false), 'dtr_leave_credit_conversion_bucket' => $payload['dtr_leave_credit_conversion_bucket'] ?? null,
            'dtr_leave_credit_conversion_eligible_vl' => (bool) ($payload['dtr_leave_credit_conversion_eligible_vl'] ?? false), 'dtr_leave_credit_conversion_eligible_sl' => (bool) ($payload['dtr_leave_credit_conversion_eligible_sl'] ?? false), 'dtr_leave_credit_conversion_eligible_sil' => (bool) ($payload['dtr_leave_credit_conversion_eligible_sil'] ?? false),
            'integrity_warnings' => ($actualTotal > $earnedTotal || $fundedTotal > $earnedTotal) ? ['Current usage exceeds current authority and includes unfunded historical usage.'] : [],
        ];
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $result['consumed_'.$bucket.'_units'] = $actual[$bucket];
            $result['funded_'.$bucket.'_units'] = $funded[$bucket];
            $result['unfunded_'.$bucket.'_units'] = max(0, $actual[$bucket] - $funded[$bucket]);
            $result['reserved_'.$bucket.'_units'] = $reserved[$bucket];
            $result['remaining_'.$bucket.'_units'] = $earned[$bucket] - $actual[$bucket];
        }

        if ($newEntitlement !== null) {
            $birthdayAnchor = $creditYear;
            if (($frozen['birthday']['enabled'] ?? false)
                && ($frozen['birthday']['benefit_period'] ?? null) === 'birthday_year') {
                $birthdayCycle = app(LeaveCreditEntitlementCalculator::class)->birthday(
                    $frozen['birthday'],
                    $frozen['facts']['birth_date_snapshot'] ?? null,
                    $creditYear,
                    $asOf,
                    $frozen['birthday']['feb29_observance'] ?? null,
                    $frozen['facts']['hire_date_snapshot'] ?? null,
                    $frozen['facts']['effective_from'] ?? null,
                );
                if (isset($birthdayCycle['benefit_start']) && $asOf->toDateString() < $birthdayCycle['benefit_start']) {
                    $birthdayAnchor--;
                }
            }
            $birthdayKey = 'birthday:'.$birthdayAnchor;
            $birthdayEvents = DB::table('leave_credit_entitlement_events')
                ->where('employee_id', $employee->id)
                ->where('bucket', 'birthday')
                ->where('benefit_period', (string) $birthdayAnchor)
                ->whereDate('effective_date', '<=', $asOf->toDateString())
                ->get(['amount', 'event_type']);
            $birthdayUnits = (int) $birthdayEvents->sum(fn ($event): int => $this->units($event->amount));
            $birthdayReserved = Schema::hasTable('leave_credit_birthday_reservations')
                ? (int) DB::table('leave_credit_birthday_reservations')
                    ->where('employee_id', $employee->id)->where('grant_key', $birthdayKey)->where('state', 'pending')
                    ->get(['amount'])->sum(fn ($row): int => $this->units($row->amount)) : 0;
            $birthdayConsumed = Schema::hasTable('leave_credit_birthday_reservations')
                ? (int) DB::table('leave_credit_birthday_reservations')
                    ->where('employee_id', $employee->id)->where('grant_key', $birthdayKey)->where('state', 'approved')
                    ->get(['amount'])->sum(fn ($row): int => $this->units($row->amount)) : 0;
            $birthdayGross = (int) $birthdayEvents->where('event_type', 'birthday_grant')
                ->sum(fn ($row): int => $this->units($row->amount));
            $result['earned_birthday'] = $this->fromUnits($birthdayGross);
            $result['opening_birthday'] = $this->fromUnits($this->units($frozen['opening']['birthday'] ?? 0));
            $result['posted_carryover_birthday'] = $this->fromUnits((int) $birthdayEvents
                ->where('event_type', 'carryover')->sum(fn ($row): int => $this->units($row->amount)));
            $result['expired_birthday'] = $this->fromUnits(-(int) $birthdayEvents
                ->where('event_type', 'expiry')->sum(fn ($row): int => $this->units($row->amount)));
            $result['reserved_birthday'] = $this->fromUnits($birthdayReserved);
            $result['consumed_birthday'] = $this->fromUnits($birthdayConsumed);
            $result['remaining_birthday'] = $this->fromUnits($birthdayUnits - $birthdayConsumed);
            $result['remaining_birthday_units'] = $birthdayUnits - $birthdayConsumed;
            $result['available_birthday'] = $this->fromUnits($birthdayUnits - $birthdayConsumed - $birthdayReserved);
            $result['available_birthday_units'] = $birthdayUnits - $birthdayConsumed - $birthdayReserved;
            $result['remaining_value_eligible_birthday'] = (bool) ($frozen['remaining_value_eligible_birthday'] ?? false);
            if (($frozen['birthday']['enabled'] ?? false)) {
                $birthdayWindow = app(LeaveCreditEntitlementCalculator::class)->birthday(
                    $frozen['birthday'],
                    $frozen['facts']['birth_date_snapshot'] ?? null,
                    $birthdayAnchor,
                    $asOf,
                    $frozen['birthday']['feb29_observance'] ?? null,
                    $frozen['facts']['hire_date_snapshot'] ?? null,
                    $frozen['facts']['effective_from'] ?? null,
                );
                $permitted = ($birthdayWindow['blocking_codes'] ?? []) === []
                    && $asOf->toDateString() >= ($birthdayWindow['permitted_start'] ?? '9999-12-31')
                    && $asOf->toDateString() <= ($birthdayWindow['permitted_end'] ?? '0000-01-01');
                $result['birthday_permitted_from'] = $birthdayWindow['permitted_start'] ?? null;
                $result['birthday_permitted_until'] = $birthdayWindow['permitted_end'] ?? null;
                $result['birthday_filing_available'] = $this->fromUnits($permitted
                    ? max(0, $birthdayUnits - $birthdayConsumed - $birthdayReserved) : 0);
                $result['birthday_filing_available_units'] = $permitted
                    ? max(0, $birthdayUnits - $birthdayConsumed - $birthdayReserved) : 0;
            }
        }

        return $result;
    }

    private function reconcileAuthority(EmployeeModel $employee, object $authority, string $trigger, int $actorUserId, ?string $reason): object
    {
        $events = $this->events($employee, (int) $authority->credit_year, CarbonImmutable::today(), true, true);
        $eventMaterial = array_map(static function (array $event): array {
            return [
                'source_type' => $event['source_type'],
                'source_id' => (string) $event['source_id'],
                'effective_date' => $event['effective_date'],
                'actual_units' => (int) $event['actual_units'],
            ];
        }, $events);
        $key = hash('sha256', json_encode([
            'employee_id' => (int) $employee->id,
            'credit_year' => (int) $authority->credit_year,
            'authority_revision_id' => (int) $authority->id,
            'trigger' => $trigger,
            'reason' => $reason ?? '',
            'events' => $eventMaterial,
        ], JSON_THROW_ON_ERROR));
        $existing = DB::table('leave_credit_reconciliation_runs')->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }
        $before = $this->priorBalanceState($employee, (int) $authority->credit_year, (int) $authority->supersedes_id);
        $payload = $this->payload($authority);
        $earned = $authority->state === self::STATE_RESET || ($payload['override_zero'] ?? false)
            ? ['vl' => 0, 'sl' => 0, 'sil' => 0]
            : $this->earned($payload, (int) $authority->credit_year, CarbonImmutable::today());
        $pool = array_sum($earned);
        [$newEvents] = $this->planEvents($events, $earned, $payload);
        foreach ($newEvents as $index => $planned) {
            $newEvents[$index] = array_replace($events[$index], $planned);
        }

        $payrollState = ['released' => false, 'draft' => false, 'ids' => []];
        $runId = DB::table('leave_credit_reconciliation_runs')->insertGetId([
            'employee_id' => $employee->id,
            'credit_year' => $authority->credit_year,
            'authority_revision_id' => $authority->id,
            'trigger' => $trigger,
            'idempotency_key' => $key,
            'status' => 'applying',
            'before_state' => json_encode($before, JSON_THROW_ON_ERROR),
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'reason' => $reason,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($newEvents as $event) {
            DB::table('leave_credit_reconciliation_items')->insert([
                'reconciliation_run_id' => $runId,
                'source_type' => $event['source_type'], 'source_id' => (string) $event['source_id'],
                'effective_date' => $event['effective_date'], 'event_timestamp' => $event['event_timestamp'], 'source_order' => $event['source_order'],
                'actual_units' => $this->decimal($event['actual_units']), 'old_funded_units' => $this->decimal($event['old_funded_units']), 'new_funded_units' => $this->decimal($event['new_funded_units']),
                'old_unfunded_units' => $this->decimal(max(0, $event['actual_units'] - $event['old_funded_units'])), 'new_unfunded_units' => $this->decimal($event['new_unfunded_units']),
                'old_allocations' => json_encode($event['old_allocations'], JSON_THROW_ON_ERROR), 'new_allocations' => json_encode($event['new_allocations'], JSON_THROW_ON_ERROR),
                'metadata' => json_encode($event['metadata'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->applyEvent(
                $employee,
                $authority,
                $event,
                $runId,
                $actorUserId,
                $reason,
                $authority->state !== self::STATE_RESET,
            );
            $this->recordPayrollImpact($employee, $authority, $event, $runId, $actorUserId, $reason, $payrollState);
        }

        $after = $this->balance($employee, (int) $authority->credit_year, CarbonImmutable::today());
        DB::table('leave_credit_reconciliation_runs')->where('id', $runId)->update([
            'status' => 'completed', 'after_state' => json_encode($this->balanceMaterial($after), JSON_THROW_ON_ERROR),
            'payroll_state' => json_encode($payrollState, JSON_THROW_ON_ERROR), 'completed_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('leave_credit_reconciliation_runs')->where('id', $runId)->first();
    }

    /** @return list<array<string, mixed>> */
    private function events(
        EmployeeModel $employee,
        int $year,
        CarbonImmutable $asOf,
        bool $includeCanonicalFutureFinalizations = false,
        bool $includeFutureApprovedLeaves = false,
    ): array
    {
        $events = [];
        $canonicalFinalizedLeaveIds = [];
        if ($includeCanonicalFutureFinalizations && Schema::hasTable('leave_credit_reconciliation_items')) {
            $canonicalFinalizedLeaveIds = DB::table('leave_credit_reconciliation_items as item')
                ->join('leave_credit_reconciliation_runs as run', 'run.id', '=', 'item.reconciliation_run_id')
                ->where('run.employee_id', $employee->id)
                ->where('run.credit_year', $year)
                ->where('run.status', 'completed')
                ->where('item.source_type', 'leave')
                ->pluck('item.source_id')
                ->map(static fn ($id): string => (string) $id)
                ->all();
        }
        if (Schema::hasTable('leavefile')) {
            $rows = DB::table('leavefile')
                ->where('emid', $employee->id)->where('hrrev', 1)
                ->where(function ($query) use ($year): void {
                    $query->whereYear('dincfdate', $year)->orWhereYear('filingdate', $year);
                })->orderBy('id')->get();
            foreach ($rows as $row) {
                $date = (string) ($row->dincfdate ?: $row->filingdate ?: sprintf('%d-01-01', $year));
                if ($date > $asOf->toDateString()
                    && ! ($includeFutureApprovedLeaves || in_array((string) $row->id, $canonicalFinalizedLeaveIds, true))) {
                    continue;
                }
                $total = $this->units($row->noworkday ?? ((float) ($row->appday ?? 0) + (float) ($row->appwpay ?? 0)));
                if ($total <= 0) continue;
                $old = $this->oldLeaveAllocation($row, $total);
                $events[] = [
                    'source_type' => 'leave', 'source_id' => (string) $row->id, 'effective_date' => $date,
                    'event_timestamp' => $row->created_at ?? $date.' 00:00:00', 'source_order' => 10,
                    'actual_units' => $total, 'old_funded_units' => array_sum($old), 'old_allocations' => $old,
                    'bucket' => $this->preferredBucket((int) ($row->modleave ?? 0), $row),
                    'metadata' => ['leave_type' => (int) ($row->modleave ?? 0), 'employee_id' => (int) $employee->id],
                ];
            }
        }
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            DB::table('dtr_leave_credit_conversions')->where('employee_id', $employee->id)->where('credit_year', $year)->where('status', 'active')->orderBy('id')->get()->each(function ($row) use (&$events, $asOf): void {
                $date = (string) $row->source_date;
                if ($date > $asOf->toDateString()) return;
                $units = $this->units($row->leave_units ?? 0);
                if ($units <= 0) return;
                $bucket = in_array($row->bucket, ['vl', 'sl', 'sil'], true) ? $row->bucket : 'vl';
                $events[] = [
                    'source_type' => 'dtr', 'source_id' => (string) $row->id, 'effective_date' => $date,
                    'event_timestamp' => $row->created_at ?? $date.' 00:00:00', 'source_order' => 20,
                    'actual_units' => $units, 'old_funded_units' => $units, 'old_allocations' => [$bucket => $units], 'bucket' => $bucket,
                    'metadata' => ['source_record_id' => (int) $row->source_record_id, 'bucket' => $bucket],
                ];
            });
        }
        if (Schema::hasTable('leavecreditrec') && Schema::hasTable('laterecordpost')
            && $employee->dtrid !== null
            && Schema::hasColumn('leavecreditrec', 'vacrec')
            && Schema::hasColumn('leavecreditrec', 'sickrec')) {
            $normalizedSourceIds = Schema::hasTable('dtr_leave_credit_conversions')
                ? DB::table('dtr_leave_credit_conversions')->where('status', 'active')->pluck('source_record_id')->map(fn ($id): string => (string) $id)->all()
                : [];
            DB::table('leavecreditrec as lc')
                ->join('laterecordpost as lp', 'lp.id', '=', 'lc.recid')
                ->where('lc.emdtrid', $employee->dtrid)
                ->where('lc.yrlv', $year)
                ->where('lc.typerec', 5)
                ->whereNotNull('lp.postdate')
                ->orderBy('lc.id')
                ->get(['lc.id', 'lc.recid', 'lc.vacrec', 'lc.sickrec', 'lp.postdate'])
                ->each(function ($row) use (&$events, $asOf, $normalizedSourceIds): void {
                    if (in_array((string) $row->recid, $normalizedSourceIds, true)) return;
                    $date = (string) $row->postdate;
                    if ($date > $asOf->toDateString()) return;
                    $vl = $this->units($row->vacrec ?? 0);
                    $sl = $this->units($row->sickrec ?? 0);
                    $total = $vl + $sl;
                    if ($total <= 0) return;
                    $events[] = [
                        'source_type' => 'dtr_legacy', 'source_id' => (string) $row->recid, 'effective_date' => $date,
                        'event_timestamp' => $date.' 00:00:00', 'source_order' => 20,
                        'actual_units' => $total, 'old_funded_units' => $total, 'old_allocations' => ['vl' => $vl, 'sl' => $sl, 'sil' => 0], 'bucket' => null,
                        'metadata' => ['source_record_id' => (int) $row->recid, 'legacy_record_id' => (int) $row->id],
                    ];
                });
        }
        if (Schema::hasTable('leave_credit_monetizations')
            && Schema::hasColumn('leave_credit_monetizations', 'employee_id')
            && Schema::hasColumn('leave_credit_monetizations', 'credit_year')
            && Schema::hasColumn('leave_credit_monetizations', 'cutoff_date')
            && Schema::hasColumn('leave_credit_monetizations', 'bucket')
            && Schema::hasColumn('leave_credit_monetizations', 'monetized_units')
            && Schema::hasColumn('leave_credit_monetizations', 'status')) {
            DB::table('leave_credit_monetizations')
                ->where('employee_id', $employee->id)
                ->where('credit_year', $year)
                ->whereIn('status', ['active', 'reversal'])
                ->whereDate('cutoff_date', '<=', $asOf->toDateString())
                ->orderBy('id')
                ->get()
                ->each(function ($row) use (&$events, $asOf): void {
                    $units = $this->units($row->monetized_units ?? 0);
                    $bucket = in_array($row->bucket, ['vl', 'sl', 'sil'], true) ? $row->bucket : null;
                    $date = (string) ($row->cutoff_date ?? $asOf->toDateString());
                    if ($units === 0 || $bucket === null || $date > $asOf->toDateString()) return;
                    $events[] = [
                        'source_type' => 'monetization', 'source_id' => (string) $row->id, 'effective_date' => $date,
                        'event_timestamp' => $row->created_at ?? $date.' 00:00:00', 'source_order' => 30,
                        'actual_units' => $units, 'old_funded_units' => $units, 'old_allocations' => [$bucket => $units],
                        'bucket' => $bucket, 'metadata' => ['bucket' => $bucket, 'status' => (string) $row->status],
                    ];
                });
        }
        usort($events, static function (array $a, array $b): int {
            $aSourceId = is_numeric($a['source_id']) ? (int) $a['source_id'] : (string) $a['source_id'];
            $bSourceId = is_numeric($b['source_id']) ? (int) $b['source_id'] : (string) $b['source_id'];
            return [$a['effective_date'], (string) $a['event_timestamp'], $a['source_order'], $aSourceId]
                <=> [$b['effective_date'], (string) $b['event_timestamp'], $b['source_order'], $bSourceId];
        });
        foreach ($events as $index => &$event) $event['source_order'] = $index + 1;
        unset($event);

        return $events;
    }

    private function applyEvent(EmployeeModel $employee, object $authority, array $event, int $runId, int $actorUserId, ?string $reason, bool $rewriteFactual): void
    {
        if ($event['source_type'] !== 'leave' || ! Schema::hasTable('leavefile')) return;
        $leave = DB::table('leavefile')->where('id', (int) $event['source_id'])->first();
        if (!$leave) return;
        $alloc = array_replace(['vl' => 0, 'sl' => 0, 'sil' => 0], $event['new_allocations']);
        $paid = array_sum($alloc);
        $unpaid = max(0, $event['actual_units'] - $paid);
        if ($rewriteFactual) {
            $update = ['vlnoday' => $this->decimal($alloc['vl']), 'slnoday' => $this->decimal($alloc['sl']), 'appday' => $this->decimal($paid), 'appwpay' => $this->decimal($unpaid), 'leavenoday' => $this->decimal($event['actual_units'])];
            if (Schema::hasColumn('leavefile', 'silnoday')) $update['silnoday'] = $this->decimal($alloc['sil']);
            DB::table('leavefile')->where('id', $leave->id)->update($update);
            if (Schema::hasTable('leaveconsume')) {
                $consume = ['vl' => $this->decimal($alloc['vl']), 'sl' => $this->decimal($alloc['sl'])];
                if (Schema::hasColumn('leaveconsume', 'sil')) $consume['sil'] = $this->decimal($alloc['sil']);
                DB::table('leaveconsume')->where('leavefile', $leave->id)->update($consume);
            }
        }
        if (Schema::hasTable('leave_request_funding_allocations')) {
            DB::table('leave_request_funding_allocations')->where('leavefile_id', $leave->id)->where('stage', 'final')->where('status', 'active')->update(['status' => 'superseded', 'updated_at' => now()]);
            $version = ((int) DB::table('leave_request_funding_allocations')->where('leavefile_id', $leave->id)->where('stage', 'final')->max('version')) + 1;
            foreach ($event['new_allocations'] as $bucket => $units) {
                if ($units <= 0) continue;
                $this->insertFundingLine($leave->id, 'final', $version, 'leave_credit', $bucket, $units, $actorUserId, $reason, $runId);
            }
            if ($unpaid > 0) $this->insertFundingLine($leave->id, 'final', $version, 'unpaid', null, $unpaid, $actorUserId, $reason, $runId);
        }
    }

    private function recordPayrollImpact(EmployeeModel $employee, object $authority, array $event, int $runId, int $actorUserId, ?string $reason, array &$state): void
    {
        if (! Schema::hasTable('payrelease') || ! Schema::hasTable('leave_credit_payroll_impacts')) return;
        if ($event['old_funded_units'] === $event['new_funded_units']) return;

        // Production's legacy payrelease table has no surrogate `id`; its
        // payroll-run identity is `payid`. Disposable authority fixtures and
        // newer installations may expose `id`, so use the first canonical
        // identity available instead of issuing a production-invalid query.
        $payrollIdentityColumn = Schema::hasColumn('payrelease', 'id')
            ? 'id'
            : (Schema::hasColumn('payrelease', 'payid') ? 'payid' : null);
        if ($payrollIdentityColumn === null || ! Schema::hasColumn('payrelease', 'payrel')) return;

        $query = DB::table('payrelease')->where('emid', $employee->id);
        if (Schema::hasColumn('payrelease', 'payroll_coverage_from') && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where(function ($scope) use ($event): void {
                $scope->where(function ($range) use ($event): void { $range->where('payroll_coverage_from', '<=', $event['effective_date'])->where('payroll_coverage_to', '>=', $event['effective_date']); })
                    ->orWhere(function ($legacy): void { $legacy->whereNull('payroll_coverage_from')->whereNull('payroll_coverage_to'); });
            });
        }
        $identityColumns = [$payrollIdentityColumn, 'payrel'];
        foreach (['lmnth', 'lyr', 'payprd', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to'] as $column) {
            if (Schema::hasColumn('payrelease', $column)) {
                $identityColumns[] = $column;
            }
        }

        $rows = $query->get(array_values(array_unique($identityColumns)));
        foreach ($rows as $row) {
            $payrollId = (int) ($row->{$payrollIdentityColumn} ?? 0);
            $released = (int) ($row->payrel ?? 0) === 1;
            $state[$released ? 'released' : 'draft'] = true;
            $state['ids'][] = $payrollId;
            $metadata = [
                'effective_date' => $event['effective_date'],
                'month' => (int) ($row->lmnth ?? 0),
                'year' => (int) ($row->lyr ?? 0),
                'cutoff' => (int) ($row->payprd ?? 0),
                'coverage_type' => strtolower(trim((string) ($row->payroll_coverage_type ?? 'cutoff'))),
            ];
            if (Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
                $metadata['coverage_from'] = $row->payroll_coverage_from ?? null;
            }
            if (Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
                $metadata['coverage_to'] = $row->payroll_coverage_to ?? null;
            }
            DB::table('leave_credit_payroll_impacts')->insertOrIgnore([
                'reconciliation_run_id' => $runId, 'employee_id' => $employee->id, 'credit_year' => $authority->credit_year,
                'source_type' => $event['source_type'], 'source_id' => (string) $event['source_id'], 'payroll_id' => $payrollId,
                'payroll_state' => $released ? 'released' : 'draft', 'old_funded_units' => $this->decimal($event['old_funded_units']), 'new_funded_units' => $this->decimal($event['new_funded_units']),
                'difference_units' => $this->decimal($event['new_funded_units'] - $event['old_funded_units']),
                'direction' => $event['new_funded_units'] < $event['old_funded_units'] ? 'overpaid_recovery' : 'underpaid_credit',
                'status' => $released ? 'correction_required' : 'draft_stale', 'reason' => $reason,
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function insertAuthority(EmployeeModel $employee, int $year, string $state, array $payload, ?int $policyId, ?int $policyRevisionId, ?int $snapshotId, ?int $supersedesId, int $actorUserId, ?string $reason): object
    {
        $revisionNo = ((int) DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $employee->id)->where('credit_year', $year)->max('revision_no')) + 1;
        $id = DB::table('employee_leave_credit_authority_revisions')->insertGetId([
            'employee_id' => $employee->id, 'credit_year' => $year, 'revision_no' => $revisionNo, 'state' => $state,
            'cycle_key' => (string) \Illuminate\Support\Str::uuid(), 'policy_id' => $policyId, 'policy_revision_id' => $policyRevisionId,
            'snapshot_id' => $snapshotId, 'supersedes_id' => $supersedesId,
            'vl_entitlement' => $state === self::STATE_RESET || ($payload['override_zero'] ?? false) ? '0.000' : $this->decimal($this->earned($payload, $year, CarbonImmutable::today())['vl']),
            'sl_entitlement' => $state === self::STATE_RESET || ($payload['override_zero'] ?? false) ? '0.000' : $this->decimal($this->earned($payload, $year, CarbonImmutable::today())['sl']),
            'sil_entitlement' => $state === self::STATE_RESET || ($payload['override_zero'] ?? false) ? '0.000' : $this->decimal($this->earned($payload, $year, CarbonImmutable::today())['sil']),
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_by' => $actorUserId > 0 ? $actorUserId : null,
            'reason' => $reason, 'is_current' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('employee_leave_credit_authority_revisions')->where('id', $id)->first();
    }

    private function deactivate(int $id): void
    {
        DB::table('employee_leave_credit_authority_revisions')->where('id', $id)->update(['is_current' => false, 'updated_at' => now()]);
    }

    private function bindOldCycleAdjustments(int $authorityId, int $employeeId, int $year): void
    {
        if (! Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')) return;
        $snapshotIds = DB::table('leave_credit_year_snapshots')->where('employee_id', $employeeId)->where('credit_year', $year)->pluck('id');
        if ($snapshotIds->isEmpty()) return;
        $values = ['authority_revision_id' => $authorityId];
        if (Schema::hasColumn('leave_credit_adjustments', 'updated_at')) {
            $values['updated_at'] = now();
        }
        DB::table('leave_credit_adjustments')->whereIn('snapshot_id', $snapshotIds)->whereNull('authority_revision_id')->update($values);
    }

    private function payload(object $authority): array
    {
        $value = is_string($authority->payload) ? json_decode($authority->payload, true) : $authority->payload;
        return is_array($value) ? $value : [];
    }

    private function yearPolicyRevision(int $policyId, int $year, bool $lock = false): ?object
    {
        if (! Schema::hasTable('leave_credit_policy_revisions')) return null;
        $query = DB::table('leave_credit_policy_revisions')->where('policy_id', $policyId)->where('credit_year', $year)->orderByDesc('revision_no');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function policyRevisionForAuthority(object $authority, bool $lock = false): ?object
    {
        if (! Schema::hasTable('leave_credit_policy_revisions') || $authority->policy_revision_id === null) {
            return null;
        }

        $query = DB::table('leave_credit_policy_revisions')->where('id', (int) $authority->policy_revision_id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function policyModelPayload(LeaveCreditPolicy $policy): array
    {
        $payload = [];
        foreach ($policy->getAttributes() as $key => $value) {
            if (in_array($key, ['id', 'created_at', 'updated_at'], true)) continue;
            $payload[$key] = $value;
        }
        return $payload;
    }

    private function syncCompatibilityProjection(EmployeeModel $employee, int $year, array $payload): void
    {
        if (! $employee->dtrid || ! Schema::hasTable('emleaverec')) return;
        $values = [
            'vacleave' => $payload['override_zero'] ?? false ? '0.000' : ($payload['vl_credit_amount'] ?? '0.000'),
            'sickleave' => $payload['override_zero'] ?? false ? '0.000' : ($payload['sl_credit_amount'] ?? '0.000'),
            'remvleave' => $payload['override_zero'] ?? false ? '0.000' : ($payload['opening_vl'] ?? '0.000'),
            'remsleave' => $payload['override_zero'] ?? false ? '0.000' : ($payload['opening_sl'] ?? '0.000'),
            'montheffect' => (int) ($payload['resolved_effectivity_month'] ?? 1),
        ];
        if (Schema::hasColumn('emleaverec', 'silleave')) $values['silleave'] = $payload['override_zero'] ?? false ? '0.000' : ($payload['sil_credit_amount'] ?? '0.000');
        if (Schema::hasColumn('emleaverec', 'remsilleave')) $values['remsilleave'] = $payload['override_zero'] ?? false ? '0.000' : ($payload['opening_sil'] ?? '0.000');
        DB::table('emleaverec')->where('emid', $employee->dtrid)->where('yrleave', $year)->update($values);
    }

    private function oldLeaveAllocation(object $row, int $total): array
    {
        $alloc = ['vl' => $this->units($row->vlnoday ?? 0), 'sl' => $this->units($row->slnoday ?? 0), 'sil' => $this->units($row->silnoday ?? 0)];
        if (array_sum($alloc) === 0 && Schema::hasTable('leaveconsume')) {
            $consume = DB::table('leaveconsume')->where('leavefile', $row->id)->first();
            if ($consume) $alloc = ['vl' => $this->units($consume->vl ?? 0), 'sl' => $this->units($consume->sl ?? 0), 'sil' => $this->units($consume->sil ?? 0)];
        }
        $paid = min($total, array_sum($alloc));
        if ($paid < array_sum($alloc)) {
            $ratio = array_sum($alloc) > 0 ? $paid / array_sum($alloc) : 0;
            foreach ($alloc as $bucket => $units) $alloc[$bucket] = (int) round($units * $ratio, 0, PHP_ROUND_HALF_UP);
        }
        return $alloc;
    }

    /** @param array<string, int> $remainingByBucket */
    private function allocate(array $event, int $funded, array $payload, array &$remainingByBucket): array
    {
        $alloc = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        if ($funded <= 0) return $alloc;
        $eligible = $this->eligibleBuckets($event, $payload);
        foreach (array_keys($event['old_allocations']) as $bucket) {
            if (in_array($bucket, $eligible, true) && $funded > 0 && isset($remainingByBucket[$bucket])) {
                $portion = min(
                    $funded,
                    (int) $event['old_allocations'][$bucket],
                    max(0, $remainingByBucket[$bucket]),
                );
                $alloc[$bucket] += $portion;
                $funded -= $portion;
                $remainingByBucket[$bucket] -= $portion;
            }
        }
        foreach ($eligible as $bucket) {
            if ($funded <= 0) break;
            $portion = min($funded, max(0, $remainingByBucket[$bucket] ?? 0));
            $alloc[$bucket] += $portion;
            $funded -= $portion;
            $remainingByBucket[$bucket] -= $portion;
        }
        return $alloc;
    }

    private function eligibleBuckets(array $event, array $payload): array
    {
        if (($payload['override_zero'] ?? false) === true) return [];
        $preferred = $event['bucket'];
        $eligible = ['vl', 'sl'];
        if ((int) ($payload['domain_version'] ?? 1) === 2) $eligible[] = 'sil';
        if ($event['source_type'] === 'dtr') {
            $eligible = in_array($preferred, $eligible, true) ? [$preferred] : [];
        } else {
            $eligible = array_values(array_unique(array_filter(array_merge($preferred ? [$preferred] : [], $eligible), fn ($b) => $b !== 'sil' || in_array('sil', $eligible, true))));
        }
        return $eligible;
    }

    private function preferredBucket(int $leaveType, object $row): ?string
    {
        if (($row->leave_credit_bucket ?? null) !== null && in_array($row->leave_credit_bucket, ['vl', 'sl', 'sil'], true)) return $row->leave_credit_bucket;
        return match ($leaveType) { 2 => 'sl', 6 => 'sil', 1, 4 => 'vl', default => null };
    }

    /** @return array<string, int>|null */
    private function latestFundingAllocationsForSource(object $authority, string $sourceType, string $sourceId): ?array
    {
        if (Schema::hasTable('leave_credit_reconciliation_items')) {
            $row = DB::table('leave_credit_reconciliation_items as item')
                ->join('leave_credit_reconciliation_runs as run', 'run.id', '=', 'item.reconciliation_run_id')
                ->where('run.authority_revision_id', $authority->id)
                ->where('item.source_type', $sourceType)
                ->where('item.source_id', $sourceId)
                ->orderByDesc('item.id')
                ->first(['item.new_allocations']);
            if ($row !== null) {
                $allocations = is_string($row->new_allocations)
                    ? json_decode($row->new_allocations, true)
                    : $row->new_allocations;

                return $this->allocationBuckets(is_array($allocations) ? $allocations : []);
            }
        }

        if ($sourceType === 'leave' && Schema::hasTable('leave_request_funding_allocations')) {
            $rows = DB::table('leave_request_funding_allocations')
                ->where('leavefile_id', (int) $sourceId)
                ->where('stage', 'final')
                ->where('status', 'active')
                ->where('funding_kind', 'leave_credit')
                ->get(['bucket', 'days']);
            if ($rows->isNotEmpty()) {
                $allocations = ['vl' => 0, 'sl' => 0, 'sil' => 0];
                foreach ($rows as $row) {
                    if (array_key_exists($row->bucket, $allocations)) {
                        $allocations[$row->bucket] += $this->units($row->days);
                    }
                }

                return $allocations;
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function allocationBuckets(array $allocations): array
    {
        $result = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        foreach ($result as $bucket => $_) {
            $result[$bucket] = is_int($allocations[$bucket] ?? null)
                ? (int) $allocations[$bucket]
                : $this->units($allocations[$bucket] ?? 0);
        }

        return $result;
    }

    private function reservations(EmployeeModel $employee, int $year, CarbonImmutable $asOf, ?int $excludeLeaveRequestId): array
    {
        $result = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        if (! Schema::hasTable('leavefile')) return $result;
        $query = DB::table('leavefile')->where('emid', $employee->id)->whereYear('filingdate', $year)->where(function ($q): void { $q->whereNull('hrrev')->orWhere('hrrev', 0); });
        if ($excludeLeaveRequestId) $query->where('id', '<>', $excludeLeaveRequestId);
        foreach ($query->get() as $row) {
            $result['vl'] += $this->units($row->vlnoday ?? 0); $result['sl'] += $this->units($row->slnoday ?? 0); $result['sil'] += $this->units($row->silnoday ?? 0);
        }
        return $result;
    }

    /** @param array<string, int> $pending @param array<string, int> $earned @param array<string, int> $funded @return array<string, int> */
    private function repriceReservations(array $pending, array $earned, array $funded): array
    {
        $result = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        $remaining = max(0, array_sum($earned) - array_sum($funded));
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            if ($remaining <= 0) {
                break;
            }
            $portion = min((int) ($pending[$bucket] ?? 0), $remaining);
            $result[$bucket] = $portion;
            $remaining -= $portion;
        }

        return $result;
    }

    private function activeAdjustments(EmployeeModel $employee, int $year, object $authority, CarbonImmutable $asOf): array
    {
        $result = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        if (! Schema::hasTable('leave_credit_adjustments')) return $result;
        $query = DB::table('leave_credit_adjustments as a')->join('leave_credit_year_snapshots as s', 's.id', '=', 'a.snapshot_id')->where('s.employee_id', $employee->id)->where('s.credit_year', $year)->whereDate('a.effective_date', '<=', $asOf->toDateString());
        if (Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')) $query->where('a.authority_revision_id', $authority->id);
        foreach ($query->get(['a.vl_amount', 'a.sl_amount', 'a.sil_amount']) as $row) { $result['vl'] += $this->units($row->vl_amount); $result['sl'] += $this->units($row->sl_amount); $result['sil'] += $this->units($row->sil_amount); }
        // The main SFCHR balance calculator also includes posted manual
        // entitlement adjustments. They are intentionally separate from the
        // legacy adjustment table, so omitting them makes adopted-policy
        // balances appear as zero in the mobile API even when the web balance
        // includes the posted credits.
        if (Schema::hasTable('leave_credit_entitlement_events')) {
            foreach (DB::table('leave_credit_entitlement_events')
                ->where('employee_id', $employee->id)
                ->where('accounting_year', $year)
                ->where('authority_id', $authority->id)
                ->whereIn('event_type', ['manual_adjustment', 'manual_adj_reversal'])
                ->whereDate('effective_date', '<=', $asOf->toDateString())
                ->get(['bucket', 'amount']) as $row) {
                if (isset($result[$row->bucket])) {
                    $result[$row->bucket] += $this->units($row->amount);
                }
            }
        }
        return $result;
    }

    private function earned(array $payload, int $year, CarbonImmutable $asOf): array
    {
        $months = $this->earnedMonths($year, $asOf, (int) ($payload['resolved_effectivity_month'] ?? 1));
        $silAware = (int) ($payload['domain_version'] ?? 1) === 2;
        if (($payload['accrual_method'] ?? 'monthly') === 'annual_upfront') {
            $values = ['vl' => $months > 0 ? $this->units($payload['calculated_annual_grant_vl'] ?? 0) : 0, 'sl' => $months > 0 ? $this->units($payload['calculated_annual_grant_sl'] ?? 0) : 0, 'sil' => $months > 0 ? $this->units($payload['calculated_annual_grant_sil'] ?? 0) : 0];
        } else {
            $values = ['vl' => $this->units($payload['vl_credit_amount'] ?? 0) * $months, 'sl' => $this->units($payload['sl_credit_amount'] ?? 0) * $months, 'sil' => $this->units($payload['sil_credit_amount'] ?? 0) * $months];
        }
        foreach (['vl', 'sl', 'sil'] as $bucket) $values[$bucket] += $this->units($payload['opening_'.$bucket] ?? 0);
        if (! $silAware) $values['sil'] = 0;
        return $values;
    }

    private function earnedMonths(int $year, CarbonImmutable $asOf, int $effectivityMonth): int
    {
        if ($asOf->year < $year) return 0;
        $month = $asOf->year > $year ? 12 : $asOf->month;
        return $month < $effectivityMonth ? 0 : $month - $effectivityMonth + 1;
    }

    private function priorBalanceState(EmployeeModel $employee, int $year, ?int $authorityId): array
    {
        if (!$authorityId) return [];
        $authority = DB::table('employee_leave_credit_authority_revisions')->where('id', $authorityId)->first();
        return $authority ? ['authority_id' => (int) $authority->id, 'state' => $authority->state, 'revision_no' => (int) $authority->revision_no] : [];
    }

    private function balanceMaterial(array $balance): array
    {
        return ['earned_total_units' => (int) ($balance['earned_total_units'] ?? 0), 'consumed_total_units' => (int) ($balance['consumed_total_units'] ?? 0), 'funded_total_units' => (int) ($balance['funded_total_units'] ?? 0), 'unfunded_total_units' => (int) ($balance['unfunded_total_units'] ?? 0), 'reserved_total_units' => (int) ($balance['reserved_total_units'] ?? 0), 'available_to_file_units' => (int) ($balance['available_to_file_units'] ?? 0)];
    }

    private function resetBalanceMaterial(array $balance): array
    {
        $material = $this->balanceMaterial($balance);
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            foreach (['earned', 'consumed', 'funded', 'unfunded', 'reserved', 'available', 'remaining'] as $measure) {
                $key = $measure.'_'.$bucket.'_units';
                $material[$key] = (int) ($balance[$key] ?? 0);
            }
        }
        foreach ([
            'authority_revision_id', 'policy_revision_id',
            'dtr_leave_credit_conversion_enabled',
            'dtr_leave_credit_conversion_eligible_vl',
            'dtr_leave_credit_conversion_eligible_sl',
            'dtr_leave_credit_conversion_eligible_sil',
        ] as $key) {
            if (array_key_exists($key, $balance)) {
                $material[$key] = $balance[$key];
            }
        }
        $material['integrity_warnings'] = array_values($balance['integrity_warnings'] ?? []);

        return $material;
    }

    private function assertFingerprint(?string $fingerprint, array $preview): void
    {
        if ($fingerprint === null || $fingerprint === '' || ! hash_equals((string) ($preview['fingerprint'] ?? ''), $fingerprint)) throw new \DomainException('The authority preview is stale. Refresh and review the current impact before confirming.');
    }

    private function assertReason(string $reason): void
    {
        if (trim($reason) === '') throw ValidationException::withMessages(['reason' => ['A reason is required.']]);
    }

    private function releasedPayrollExists(EmployeeModel $employee, int $year): bool
    {
        if (!Schema::hasTable('payrelease')) return false;
        $query = DB::table('payrelease')->where('emid', $employee->id)->where('payrel', 1);
        if (Schema::hasColumn('payrelease', 'lyr')) {
            $query->where('lyr', $year);
        }
        return $query->exists();
    }

    private function dtrEligible(LeaveCreditPolicy $policy, string $bucket): bool
    {
        $field = 'dtr_leave_credit_conversion_eligible_'.$bucket;
        return $policy->{$field} !== null ? (bool) $policy->{$field} : (bool) ($policy->dtr_leave_credit_conversion_enabled && $policy->dtr_leave_credit_conversion_bucket === $bucket);
    }

    private function hireMonth(EmployeeModel $employee): int
    {
        try { return max(1, min(12, CarbonImmutable::parse($employee->entrydate)->month)); } catch (\Throwable) { return 1; }
    }

    private function hashPayload(array $payload): string { ksort($payload); return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)); }
    private function fingerprint(array $material): string { ksort($material); return hash('sha256', json_encode($material, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)); }
    private function units(mixed $value): int { $normalized = trim((string) ($value ?? '0')); if ($normalized === '' || preg_match('/^(-?)(\d*)(?:\.(\d+))?$/', $normalized, $m) !== 1) return 0; $fraction = str_pad(substr($m[3] ?? '', 0, 4), 4, '0'); $units = ((int) ($m[2] ?: 0) * self::SCALE) + (int) substr($fraction, 0, 3); if ((int) $fraction[3] >= 5) $units++; return ($m[1] ?? '') === '-' ? -$units : $units; }
    private function fromUnits(int $units): float { return round($units / self::SCALE, 3); }
    private function decimal(int|float|string $value): string { $units = is_int($value) ? $value : $this->units($value); $sign = $units < 0 ? '-' : ''; $absolute = abs($units); return sprintf('%s%d.%03d', $sign, intdiv($absolute, self::SCALE), $absolute % self::SCALE); }

    private function insertFundingLine(int $leaveId, string $stage, int $version, string $kind, ?string $bucket, int $units, int $actor, ?string $reason, int $runId): void
    {
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => $leaveId, 'stage' => $stage, 'version' => $version, 'funding_kind' => $kind, 'bucket' => $bucket, 'bucket_key' => $bucket ?? $kind,
            'days' => $this->decimal($units), 'actor_user_id' => $actor > 0 ? $actor : null, 'reason' => $reason, 'status' => 'active',
            'idempotency_key' => hash('sha256', implode('|', [$leaveId, $stage, $version, $bucket ?? $kind, $runId])), 'finalized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
