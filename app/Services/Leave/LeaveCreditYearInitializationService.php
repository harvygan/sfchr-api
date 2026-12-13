<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Exceptions\InvalidLeaveCreditPolicyAssignment;
use App\Exceptions\LeaveCreditYearInitializationException;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use App\Services\System\ActivityLogger;
use App\Support\Leave\LeaveCreditActiveLifecycleScope;
use App\Support\Leave\LeaveCreditBucketBalanceCalculator;
use App\Support\Leave\LeaveCreditDomainVersion;
use App\Support\Leave\LeaveMonetizationClassification;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveCreditYearInitializationService
{
    private const STALE_MESSAGE = 'Leave-credit initialization details changed after preview. Review the updated values before confirming again.';
    private const PRIOR_HISTORY_MESSAGE = "Prior-year leave-credit history is required to calculate carryover. Review the employee's entry date and prior-year credit record before initialization.";

    public function __construct(
        private readonly LeaveCreditPolicyResolver $resolver,
        private readonly LeaveCreditBalanceService $balances,
        private readonly LeaveCreditAnnualGrantCalculator $annualGrants,
        private readonly LeaveCreditBucketBalanceCalculator $bucketBalances,
        private readonly LeaveCreditActiveLifecycleScope $activeLifecycle,
        private readonly ActivityLogger $logger,
    ) {
    }

    /** @return array<string, mixed> */
    public function preview(EmployeeModel|int $employee, ?array $currentBalance = null, array $manualOpening = []): array
    {
        $model = $employee instanceof EmployeeModel
            ? $employee
            : EmployeeModel::query()->find($employee);
        if ($model === null) {
            throw new LeaveCreditYearInitializationException('employee_missing', 'Select an existing employee.');
        }

        $year = (int) now()->year;
        $preview = $this->publicPreview($this->buildPreview($model, $year, null, null, $currentBalance, $manualOpening));

        if (LeaveCreditReconciliationService::hasSchema()) {
            $preview = $this->applyAuthorityPreview($model, $year, $preview);
        }

        return $preview;
    }

    /** @return array<string, mixed> */
    public function initialize(int $employeeId, string $fingerprint, int $actorUserId, array $manualOpening = []): array
    {
        if ($fingerprint === '') {
            throw new LeaveCreditYearInitializationException('fingerprint_missing', 'Review the current initialization preview before confirming.');
        }

        $expectedHash = $this->decryptFingerprint($fingerprint);
        $targetYear = (int) now()->year;

        return DB::transaction(function () use ($employeeId, $expectedHash, $targetYear, $actorUserId, $manualOpening): array {
            $hint = $this->resolutionHint($employeeId, $targetYear);
            $employee = EmployeeModel::query()->whereKey($employeeId)->lockForUpdate()->first();
            if ($employee === null) {
                throw new LeaveCreditYearInitializationException('employee_missing', 'Select an existing employee.');
            }

            // Employee is the canonical first lock for every authority
            // mutation. Assignment/default/policy rows follow it.
            $assignment = EmployeeLeaveCreditPolicyAssignment::query()
                ->where('employee_id', $employeeId)->lockForUpdate()->first();
            $setting = LeaveCreditPolicySetting::query()->whereKey(1)->lockForUpdate()->first();
            $policyIds = collect([$assignment?->policy_id, $setting?->default_policy_id, $hint['policy_id']])
                ->filter()->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $lockedPolicies = LeaveCreditPolicy::query()
                ->whereIn('id', $policyIds->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($assignment !== null) {
                $assignment->setRelation('policy', $lockedPolicies->get((int) $assignment->policy_id));
            }
            if ($setting !== null) {
                $setting->setRelation('defaultPolicy', $lockedPolicies->get((int) $setting->default_policy_id));
            }
            $lockedPolicy = $hint['policy_id'] === null ? null : $lockedPolicies->get((int) $hint['policy_id']);
            if (LeaveCreditReconciliationService::hasSchema()) {
                $authority = app(LeaveCreditReconciliationService::class)->current($employeeId, $targetYear, true);
                if ($authority !== null) {
                    if ($authority->state === LeaveCreditReconciliationService::STATE_RESET) {
                        throw new LeaveCreditYearInitializationException('requires_reinitialize', 'This employee/year is in Reset state. Reinitialize it before creating another initial authority.', 409);
                    }
                    throw new LeaveCreditYearInitializationException('already_initialized', 'Leave credits are already initialized for this employee and year.', 409);
                }
            }
            $actualPolicyId = $this->resolvedPolicyId($employee, $assignment, $setting, $targetYear);
            if ($actualPolicyId !== $hint['policy_id'] || ($actualPolicyId !== null && $lockedPolicy === null)) {
                throw $this->stale();
            }
            if ($assignment !== null) {
                $assignment->setRelation('policy', $actualPolicyId === (int) $assignment->policy_id ? $lockedPolicy : null);
            }
            if ($setting !== null) {
                $setting->setRelation('defaultPolicy', $actualPolicyId === (int) $setting->default_policy_id ? $lockedPolicy : null);
            }

            $this->lockBalanceInputs($employee, $targetYear);
            $preview = $this->buildPreview($employee, $targetYear, $assignment, $setting, null, $manualOpening);
            $integrity = $this->targetIntegrity($employee, $targetYear);
            if ($preview['status'] === 'initialized') {
                throw new LeaveCreditYearInitializationException('already_initialized', 'Leave credits are already initialized for this employee and year.', 409);
            }
            if ($preview['status'] !== 'ready') {
                throw new LeaveCreditYearInitializationException($preview['blocker_code'] ?? 'blocked', $preview['blocker'] ?? 'Leave credits cannot be initialized.');
            }
            if (! in_array($integrity['status'], ['empty', 'recoverable_partial'], true)) {
                throw new LeaveCreditYearInitializationException(
                    $integrity['code'] ?? 'partial_state',
                    $integrity['message'] ?? 'The leave-credit records changed and require administrative review.',
                    409,
                );
            }
            if (! hash_equals($expectedHash, $this->materialHash($preview['material']))) {
                throw $this->stale();
            }

            $now = now();
            $credit = $integrity['credit'] ?? null;
            $creditValues = [
                'emid' => (int) $employee->dtrid,
                'yrleave' => $targetYear,
                'vacleave' => $preview['accrual_method'] === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT ? '0.000' : $preview['vl_credit_amount'],
                'sickleave' => $preview['accrual_method'] === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT ? '0.000' : $preview['sl_credit_amount'],
                'silleave' => $preview['accrual_method'] === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT ? '0.000' : $preview['sil_credit_amount'],
                'remvleave' => $preview['opening_vl'],
                'remsleave' => $preview['opening_sl'],
                'remsilleave' => $preview['opening_sil'],
                'montheffect' => $preview['resolved_effectivity_month'],
            ];
            $emleaverecId = $credit === null
                ? (int) DB::table('emleaverec')->insertGetId($creditValues)
                : (int) $credit->id;
            if ($credit !== null) {
                // A single legacy credit row without a snapshot is the only
                // partial state that can be safely completed here. Reuse its
                // identity and refresh the compatibility projection from the
                // current policy. Leave facts and leaveconsume remain factual
                // inputs to the authority reconciliation below.
                DB::table('emleaverec')->where('id', $emleaverecId)->update($creditValues);
            }

            $snapshotAttributes = [
                'emleaverec_id' => $emleaverecId,
                'employee_id' => (int) $employee->id,
                'employee_dtr_id_snapshot' => (int) $employee->dtrid,
                'employee_code_snapshot' => $employee->ecode,
                'credit_year' => $targetYear,
                'policy_id' => $preview['policy']['id'],
                'policy_name_snapshot' => $preview['policy']['name'],
                'source' => 'policy',
                'domain_version' => 2,
                'accrual_method' => $preview['accrual_method'],
                'vl_credit_amount' => $preview['vl_credit_amount'],
                'sl_credit_amount' => $preview['sl_credit_amount'],
                'sil_credit_amount' => $preview['sil_credit_amount'],
                'effectivity_basis' => $preview['effectivity_basis'],
                'resolved_effectivity_month' => $preview['resolved_effectivity_month'],
                'annual_proration_method' => $preview['annual_proration_method'],
                'calculated_annual_grant_vl' => $preview['calculated_annual_grant_vl'],
                'calculated_annual_grant_sl' => $preview['calculated_annual_grant_sl'],
                'calculated_annual_grant_sil' => $preview['calculated_annual_grant_sil'],
                'vl_carryover_enabled' => $preview['vl_carryover']['enabled'],
                'vl_carryover_limit' => $preview['vl_carryover']['limit'],
                'sl_carryover_enabled' => $preview['sl_carryover']['enabled'],
                'sl_carryover_limit' => $preview['sl_carryover']['limit'],
                'sil_carryover_enabled' => $preview['sil_carryover']['enabled'],
                'sil_carryover_limit' => $preview['sil_carryover']['limit'],
                'monetization_enabled' => $preview['monetization_enabled'],
                'monetization_cutoff_month' => $preview['monetization_cutoff_month'],
                'monetization_cutoff_day' => $preview['monetization_cutoff_day'],
                'monetization_payroll_cutoff' => $preview['monetization_payroll_cutoff'],
                'monetization_eligible_vl' => $preview['monetization_eligible_vl'],
                'monetization_eligible_sl' => $preview['monetization_eligible_sl'],
                'monetization_eligible_sil' => $preview['monetization_eligible_sil'],
                'monetization_classification' => $preview['monetization_classification'],
                'remaining_value_eligible_vl' => $preview['remaining_value_eligible_vl'],
                'remaining_value_eligible_sl' => $preview['remaining_value_eligible_sl'],
                'remaining_value_eligible_sil' => $preview['remaining_value_eligible_sil'],
                'dtr_leave_credit_conversion_enabled' => $preview['dtr_leave_credit_conversion_enabled'],
                'dtr_leave_credit_conversion_bucket' => $preview['dtr_leave_credit_conversion_bucket'],
                'dtr_leave_credit_conversion_eligible_vl' => $preview['dtr_leave_credit_conversion_eligible_vl'],
                'dtr_leave_credit_conversion_eligible_sl' => $preview['dtr_leave_credit_conversion_eligible_sl'],
                'dtr_leave_credit_conversion_eligible_sil' => $preview['dtr_leave_credit_conversion_eligible_sil'],
                'opening_vl' => $preview['opening_vl'],
                'opening_sl' => $preview['opening_sl'],
                'opening_sil' => $preview['opening_sil'],
                'carryover_vl' => $preview['carryover_vl'],
                'carryover_sl' => $preview['carryover_sl'],
                'carryover_sil' => $preview['carryover_sil'],
                'manual_opening_adjustment_vl' => $preview['manual_opening_vl'],
                'manual_opening_adjustment_sl' => $preview['manual_opening_sl'],
                'manual_opening_adjustment_sil' => $preview['manual_opening_sil'],
                'manual_opening_reason' => $preview['manual_opening_reason'],
                'initialized_by' => $actorUserId,
                'initialized_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Monetization is an additive post-2C schema capability. Older
            // guarded compatibility fixtures intentionally stop at the
            // frozen 2A schema, so do not make their legacy/v2 initialization
            // path fail merely because the optional monetization columns are
            // not present yet. A partially applied monetization migration is
            // handled the same way until all of its columns are available.
            foreach ([
                'monetization_enabled',
                'monetization_cutoff_month',
                'monetization_cutoff_day',
                'monetization_payroll_cutoff',
                'monetization_eligible_vl',
                'monetization_eligible_sl',
                'monetization_eligible_sil',
                'monetization_classification',
                'remaining_value_eligible_vl',
                'remaining_value_eligible_sl',
                'remaining_value_eligible_sil',
                'dtr_leave_credit_conversion_enabled',
                'dtr_leave_credit_conversion_bucket',
                'dtr_leave_credit_conversion_eligible_vl',
                'dtr_leave_credit_conversion_eligible_sl',
                'dtr_leave_credit_conversion_eligible_sil',
                'manual_opening_adjustment_vl',
                'manual_opening_adjustment_sl',
                'manual_opening_adjustment_sil',
                'manual_opening_reason',
            ] as $column) {
                if (! Schema::hasColumn('leave_credit_year_snapshots', $column)) {
                    unset($snapshotAttributes[$column]);
                }
            }

            $snapshotId = (int) DB::table('leave_credit_year_snapshots')->insertGetId($snapshotAttributes);

            if (LeaveCreditReconciliationService::hasSchema()) {
                app(LeaveCreditReconciliationService::class)->createInitialAuthority(
                    $employee,
                    $targetYear,
                    $snapshotId,
                    (int) $preview['policy']['id'],
                    $actorUserId,
                    'Initial authority baseline.',
                );
            }

            $this->logger->write(
                'leave_credit_year_initialization',
                'initialize',
                sprintf(
                    'Initialized leave-credit year employee_id=%d credit_year=%d resolved_source=%s policy_id=%d emleaverec_id=%d snapshot_id=%d carryover_vl=%s carryover_sl=%s manual_opening_vl=%s manual_opening_sl=%s manual_opening_sil=%s manual_opening_reason=%s.',
                    $employee->id, $targetYear, $preview['resolution_source'], $preview['policy']['id'],
                    $emleaverecId, $snapshotId, $preview['carryover_vl'], $preview['carryover_sl'],
                    $preview['manual_opening_vl'], $preview['manual_opening_sl'], $preview['manual_opening_sil'],
                    $this->formatAuditValue($preview['manual_opening_reason'])
                ),
                (int) $employee->id,
                $actorUserId,
            );

            return $this->preview($employee);
        }, 3);
    }

    /**
     * Void a supported pristine current-year initialization so the year can be
     * previewed and initialized again using the current policy resolution.
     *
     * The snapshot remains immutable: this operation removes the complete,
     * unused initialization pair only after a locked recheck of every known
     * operational dependency.
     *
     * @return array<string, mixed>
     */
    public function reset(int $employeeId, string $fingerprint, string $reason, int $actorUserId): array
    {
        if ($fingerprint === '') {
            throw new LeaveCreditYearInitializationException('fingerprint_missing', 'Review the current initialization before confirming the reset.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new LeaveCreditYearInitializationException('reason_required', 'A reason is required to reset a leave-credit initialization.');
        }

        $expectedHash = $this->decryptFingerprint($fingerprint);
        $targetYear = (int) now()->year;

        if (LeaveCreditReconciliationService::hasSchema()
            && app(LeaveCreditReconciliationService::class)->current($employeeId, $targetYear) !== null) {
            app(LeaveCreditReconciliationService::class)->reset(
                $employeeId,
                $targetYear,
                $reason,
                $actorUserId,
                $expectedHash,
            );

            return $this->preview($employeeId);
        }

        return DB::transaction(function () use ($employeeId, $expectedHash, $targetYear, $reason, $actorUserId): array {
            $employee = EmployeeModel::query()->whereKey($employeeId)->lockForUpdate()->first();
            if ($employee === null) {
                throw new LeaveCreditYearInitializationException('employee_missing', 'Select an existing employee.');
            }

            $this->lockResetInputs($employee, $targetYear);
            $preview = $this->buildPreview($employee, $targetYear);

            if ($preview['status'] !== 'initialized') {
                throw new LeaveCreditYearInitializationException('not_initialized', 'The employee and year are no longer initialized. Review the current status before continuing.', 409);
            }
            $resetFingerprint = $preview['reset_fingerprint'] ?? null;
            if (! is_string($resetFingerprint) || ! hash_equals($expectedHash, $this->decryptFingerprint($resetFingerprint))) {
                throw $this->stale();
            }
            if (($preview['reset_eligible'] ?? false) !== true) {
                throw new LeaveCreditYearInitializationException(
                    $preview['reset_blocker_code'] ?? 'reset_not_allowed',
                    $preview['reset_blocker'] ?? 'This initialized year has operational activity and cannot be reset.'
                );
            }

            $integrity = $this->targetIntegrity($employee, $targetYear);
            $snapshot = $integrity['snapshot'] ?? null;
            $credit = $integrity['credit'] ?? null;
            if ($snapshot === null || $credit === null) {
                throw new LeaveCreditYearInitializationException('partial_state', 'The initialized leave-credit pair changed and requires administrative review.', 409);
            }

            $this->logger->write(
                'leave_credit_year_initialization',
                'reset',
                sprintf(
                    'Reset pristine leave-credit year employee_id=%d employee_dtr_id=%d credit_year=%d snapshot_id=%d emleaverec_id=%d source=%s policy_id=%s policy_name=%s accrual_method=%s vl_credit_amount=%s sl_credit_amount=%s calculated_annual_grant_vl=%s calculated_annual_grant_sl=%s opening_vl=%s opening_sl=%s carryover_vl=%s carryover_sl=%s manual_opening_adjustment_vl=%s manual_opening_adjustment_sl=%s effectivity_month=%d actor_user_id=%d reason=%s.',
                    (int) $employee->id,
                    (int) $employee->dtrid,
                    $targetYear,
                    (int) $snapshot->id,
                    (int) $credit->id,
                    (string) $snapshot->source,
                    $snapshot->policy_id === null ? 'null' : (string) $snapshot->policy_id,
                    $this->formatAuditValue($snapshot->policy_name_snapshot),
                    (string) $snapshot->accrual_method,
                    (string) $snapshot->vl_credit_amount,
                    (string) $snapshot->sl_credit_amount,
                    $this->formatAuditValue($snapshot->calculated_annual_grant_vl),
                    $this->formatAuditValue($snapshot->calculated_annual_grant_sl),
                    (string) $snapshot->opening_vl,
                    (string) $snapshot->opening_sl,
                    $this->formatAuditValue($snapshot->carryover_vl),
                    $this->formatAuditValue($snapshot->carryover_sl),
                    $this->formatAuditValue($snapshot->manual_opening_adjustment_vl),
                    $this->formatAuditValue($snapshot->manual_opening_adjustment_sl),
                    (int) $snapshot->resolved_effectivity_month,
                    $actorUserId,
                    $this->formatAuditValue($reason),
                ),
                (int) $employee->id,
                $actorUserId,
            );

            // The FK from the snapshot to emleaverec is RESTRICT. Deleting
            // the snapshot first preserves that schema contract. The model's
            // normal delete guard remains intact; this is the dedicated,
            // invariant-checked reset boundary.
            DB::table('leave_credit_year_snapshots')->where('id', $snapshot->id)->delete();
            DB::table('emleaverec')->where('id', $credit->id)->delete();

            return $this->publicPreview($this->buildPreview($employee, $targetYear));
        }, 3);
    }

    /** @return array<string, mixed> */
    public function reinitialize(int $employeeId, string $fingerprint, string $reason, int $actorUserId): array
    {
        if ($fingerprint === '') {
            throw new LeaveCreditYearInitializationException('fingerprint_missing', 'Review the current Reset state before confirming reinitialization.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new LeaveCreditYearInitializationException('reason_required', 'A reason is required to reinitialize leave credits.');
        }
        if (! LeaveCreditReconciliationService::hasSchema()) {
            throw new LeaveCreditYearInitializationException('revision_schema_missing', 'The leave-credit authority schema is not available.');
        }

        return app(LeaveCreditReconciliationService::class)->reinitialize(
            $employeeId,
            (int) now()->year,
            $actorUserId,
            $reason,
            $this->decryptFingerprint($fingerprint),
        );
    }

    /** @return array<string, mixed> */
    private function buildPreview(
        EmployeeModel $employee,
        int $targetYear,
        ?EmployeeLeaveCreditPolicyAssignment $assignment = null,
        ?LeaveCreditPolicySetting $setting = null,
        ?array $currentBalance = null,
        array $manualOpeningInput = [],
    ): array {
        $base = [
            'employee' => [
                'id' => (int) $employee->id,
                'name' => trim(
                    ($employee->lname ? $employee->lname . ', ' : '') .
                    collect([$employee->fname, $employee->mname])->filter()->implode(' ')
                ),
                'code' => $employee->ecode,
                'dtr_id' => $employee->dtrid === null ? null : (int) $employee->dtrid,
                'branch_id' => $employee->branch === null ? null : (int) $employee->branch,
                'department_id' => $employee->dept === null ? null : (int) $employee->dept,
            ],
            'credit_year' => $targetYear,
        ];

        $integrity = $this->targetIntegrity($employee, $targetYear);
        if ($integrity['status'] === 'initialized') {
            return array_merge($base, $this->initializedPresentation($employee, $targetYear, $integrity['snapshot'], $integrity['credit'], $currentBalance));
        }
        if ($integrity['status'] === 'blocked') {
            return array_merge($base, $this->blocked($integrity['code'], $integrity['message']));
        }
        $recoverablePartial = $integrity['status'] === 'recoverable_partial';

        if ($employee->dtrid === null || (int) $employee->dtrid <= 0) {
            return array_merge($base, $this->blocked('missing_dtr_identity', 'A valid employee DTR identity is required for leave-credit year initialization.'));
        }
        if (EmployeeModel::query()->where('dtrid', $employee->dtrid)->limit(2)->count() !== 1) {
            return array_merge($base, $this->blocked('ambiguous_dtr_identity', 'The employee DTR identity is ambiguous and must be corrected before initialization.'));
        }

        try {
            $resolved = $this->resolver->resolveLoaded($assignment, $setting, $targetYear, $employee);
        } catch (InvalidLeaveCreditPolicyAssignment $exception) {
            $annualUpfront = str_contains($exception->getMessage(), 'strategy');
            return array_merge($base, $this->blocked(
                $annualUpfront ? 'annual_upfront' : 'invalid_policy_resolution',
                $this->safeResolutionMessage($exception)
            ));
        }

        /** @var LeaveCreditPolicy|null $policy */
        $policy = $resolved['policy'];
        if ($policy === null) {
            return array_merge($base, $this->blocked('no_policy', 'Assign an employee override or activate a policy for this Department Category, or configure an applicable company default.'));
        }
        try {
            $effectivityMonth = $this->effectivityMonth($policy, $employee, $targetYear);
            $carryover = $this->carryover($policy, $employee, $targetYear);
        } catch (LeaveCreditYearInitializationException $exception) {
            return array_merge($base, $this->blocked($exception->category, $exception->getMessage()), [
                'resolution_source' => $resolved['source'],
                'resolution_source_label' => $this->sourceLabel($resolved['source'], $employee),
                'policy' => $this->policyPresentation($policy),
            ]);
        }

        $vlAmount = $this->decimal($this->balances->toUnits($policy->vl_credit_amount));
        $slAmount = $this->decimal($this->balances->toUnits($policy->sl_credit_amount));
        $silAmount = $this->decimal($this->balances->toUnits($policy->sil_credit_amount));
        $annualGrant = $policy->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            ? $this->annualGrants->calculateWithSil($vlAmount, $slAmount, $silAmount, (string) $policy->annual_proration_method, $effectivityMonth)
            : null;
        $vlRate = $vlAmount;
        $slRate = $slAmount;
        $silRate = $silAmount;
        $annualGrantVl = $annualGrant === null ? null : $annualGrant['vl_amount'];
        $annualGrantSl = $annualGrant === null ? null : $annualGrant['sl_amount'];
        $annualGrantSil = $annualGrant === null ? null : $annualGrant['sil_amount'];
        $manualOpening = $this->normalizeManualOpening($manualOpeningInput);
        $earnedMonths = $this->earnedMonths($targetYear, now()->toImmutable(), $effectivityMonth);
        $openingVl = $this->decimal($carryover['vl_units']);
        $openingSl = $this->decimal($carryover['sl_units']);
        $openingSil = $this->decimal($carryover['sil_units']);
        $openingVl = $this->decimal($this->balances->toUnits($openingVl) + $this->balances->toUnits($manualOpening['vl']));
        $openingSl = $this->decimal($this->balances->toUnits($openingSl) + $this->balances->toUnits($manualOpening['sl']));
        $openingSil = $this->decimal($this->balances->toUnits($openingSil) + $this->balances->toUnits($manualOpening['sil']));
        $earnedVl = $policy->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            ? ($earnedMonths > 0 ? $annualGrantVl : '0.000')
            : $this->decimal($this->balances->toUnits($vlAmount) * $earnedMonths);
        $earnedSl = $policy->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            ? ($earnedMonths > 0 ? $annualGrantSl : '0.000')
            : $this->decimal($this->balances->toUnits($slAmount) * $earnedMonths);
        $earnedSil = $policy->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            ? ($earnedMonths > 0 ? $annualGrantSil : '0.000')
            : $this->decimal($this->balances->toUnits($silAmount) * $earnedMonths);
        $material = [
            'employee_id' => (int) $employee->id,
            'employee_dtr_id' => (int) $employee->dtrid,
            'employee_code' => (string) ($employee->ecode ?? ''),
            'entrydate' => (string) ($employee->entrydate ?? ''),
            'credit_year' => $targetYear,
            'resolution_source' => $resolved['source'],
            'assignment_id' => $resolved['assignment']?->id,
            'assignment_updated_at' => $resolved['assignment']?->updated_at?->format('Y-m-d H:i:s.u'),
            'setting_updated_at' => $setting?->updated_at?->format('Y-m-d H:i:s.u')
                ?? LeaveCreditPolicySetting::query()->find(1)?->updated_at?->format('Y-m-d H:i:s.u'),
            'policy_id' => (int) $policy->id,
            'policy_updated_at' => $policy->updated_at?->format('Y-m-d H:i:s.u'),
            'policy_name' => $policy->name,
            'accrual_method' => $policy->accrual_method,
            'vl_rate' => $vlRate,
            'sl_rate' => $slRate,
            'sil_rate' => $silRate,
            'annual_proration_method' => $policy->annual_proration_method,
            'calculated_annual_grant_vl' => $annualGrantVl,
            'calculated_annual_grant_sl' => $annualGrantSl,
            'calculated_annual_grant_sil' => $annualGrantSil,
            'effectivity_basis' => $policy->effectivity_basis,
            'effectivity_month' => $effectivityMonth,
            'vl_carryover_enabled' => (bool) $policy->vl_carryover_enabled,
            'vl_carryover_limit' => $policy->vl_carryover_limit,
            'sl_carryover_enabled' => (bool) $policy->sl_carryover_enabled,
            'sl_carryover_limit' => $policy->sl_carryover_limit,
            'sil_carryover_enabled' => (bool) $policy->sil_carryover_enabled,
            'sil_carryover_limit' => $policy->sil_carryover_limit,
            'monetization_enabled' => (bool) $policy->monetization_enabled,
            'monetization_cutoff_month' => $policy->monetization_cutoff_month === null ? null : (int) $policy->monetization_cutoff_month,
            'monetization_cutoff_day' => $policy->monetization_cutoff_day === null ? null : (int) $policy->monetization_cutoff_day,
            'monetization_eligible_vl' => (bool) $policy->monetization_eligible_vl,
            'monetization_eligible_sl' => (bool) $policy->monetization_eligible_sl,
            'monetization_eligible_sil' => (bool) $policy->monetization_eligible_sil,
            'monetization_classification' => $policy->monetization_classification === null ? null : (int) $policy->monetization_classification,
            'remaining_value_eligible_vl' => (bool) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (bool) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (bool) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->dtrEligible($policy, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->dtrEligible($policy, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->dtrEligible($policy, 'sil'),
            'monetization_payroll_cutoff' => $this->monetizationPayrollCutoff($policy),
            'manual_opening_vl' => $manualOpening['vl'],
            'manual_opening_sl' => $manualOpening['sl'],
            'manual_opening_sil' => $manualOpening['sil'],
            'manual_opening_reason' => $manualOpening['reason'],
            'prior_remaining_vl_units' => $carryover['prior_remaining_vl_units'],
            'prior_remaining_sl_units' => $carryover['prior_remaining_sl_units'],
            'prior_reserved_vl_units' => $carryover['prior_reserved_vl_units'],
            'prior_reserved_sl_units' => $carryover['prior_reserved_sl_units'],
            'prior_remaining_sil_units' => $carryover['prior_remaining_sil_units'],
            'prior_reserved_sil_units' => $carryover['prior_reserved_sil_units'],
            'carryover_vl_units' => $carryover['vl_units'],
            'carryover_sl_units' => $carryover['sl_units'],
            'carryover_sil_units' => $carryover['sil_units'],
        ];
        if ($recoverablePartial) {
            $material['recovery_mode'] = 'partial_state';
        }

        return array_merge($base, [
            'status' => 'ready',
            'status_label' => 'Ready',
            'blocker_code' => null,
            'blocker' => null,
            'recovery_mode' => $recoverablePartial ? 'partial_state' : null,
            'recovery_message' => $recoverablePartial
                ? 'An existing legacy credit row will be completed under the current applicable policy; historical leave consumption will be reconciled.'
                : null,
            'resolution_source' => $resolved['source'],
            'resolution_source_label' => $this->sourceLabel($resolved['source'], $employee),
            'policy' => $this->policyPresentation($policy),
            'accrual_method' => $policy->accrual_method,
            'vl_credit_amount' => $vlRate,
            'sl_credit_amount' => $slRate,
            'sil_credit_amount' => $silRate,
            'annual_proration_method' => $policy->annual_proration_method,
            'calculated_annual_grant_vl' => $annualGrantVl,
            'calculated_annual_grant_sl' => $annualGrantSl,
            'calculated_annual_grant_sil' => $annualGrantSil,
            'effectivity_basis' => $policy->effectivity_basis,
            'effectivity_label' => $this->effectivityLabel($policy->effectivity_basis),
            'resolved_effectivity_month' => $effectivityMonth,
            'resolved_effectivity_month_label' => CarbonImmutable::create(2000, $effectivityMonth, 1)->format('F'),
            'prior_year' => $targetYear - 1,
            'prior_remaining_vl' => $this->decimal($carryover['prior_remaining_vl_units']),
            'prior_remaining_sl' => $this->decimal($carryover['prior_remaining_sl_units']),
            'prior_reserved_vl' => $this->decimal($carryover['prior_reserved_vl_units']),
            'prior_reserved_sl' => $this->decimal($carryover['prior_reserved_sl_units']),
            'prior_remaining_sil' => $this->decimal($carryover['prior_remaining_sil_units']),
            'prior_reserved_sil' => $this->decimal($carryover['prior_reserved_sil_units']),
            'has_pending_prior_reservations' => false,
            'vl_carryover' => $this->carryoverPresentation((bool) $policy->vl_carryover_enabled, $policy->vl_carryover_limit, $carryover['vl_units']),
            'sl_carryover' => $this->carryoverPresentation((bool) $policy->sl_carryover_enabled, $policy->sl_carryover_limit, $carryover['sl_units']),
            'sil_carryover' => $this->carryoverPresentation((bool) $policy->sil_carryover_enabled, $policy->sil_carryover_limit, $carryover['sil_units']),
            'monetization_enabled' => (bool) $policy->monetization_enabled,
            'monetization_cutoff_month' => $policy->monetization_cutoff_month === null ? null : (int) $policy->monetization_cutoff_month,
            'monetization_cutoff_day' => $policy->monetization_cutoff_day === null ? null : (int) $policy->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $this->monetizationPayrollCutoff($policy),
            'monetization_eligible_vl' => (bool) $policy->monetization_eligible_vl,
            'monetization_eligible_sl' => (bool) $policy->monetization_eligible_sl,
            'monetization_eligible_sil' => (bool) $policy->monetization_eligible_sil,
            'monetization_classification' => $policy->monetization_classification === null ? null : (int) $policy->monetization_classification,
            'monetization_classification_label' => LeaveMonetizationClassification::label($policy->monetization_classification === null ? null : (int) $policy->monetization_classification),
            'remaining_value_eligible_vl' => (bool) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (bool) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (bool) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->dtrEligible($policy, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->dtrEligible($policy, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->dtrEligible($policy, 'sil'),
            'carryover_vl' => $this->decimal($carryover['vl_units']),
            'carryover_sl' => $this->decimal($carryover['sl_units']),
            'carryover_sil' => $this->decimal($carryover['sil_units']),
            'manual_opening_vl' => $manualOpening['vl'],
            'manual_opening_sl' => $manualOpening['sl'],
            'manual_opening_sil' => $manualOpening['sil'],
            'manual_opening_reason' => $manualOpening['reason'],
            'opening_vl' => $openingVl,
            'opening_sl' => $openingSl,
            'opening_sil' => $openingSil,
            'projected_current_remaining_vl' => $this->decimal($this->balances->toUnits($openingVl) + $this->balances->toUnits($earnedVl)),
            'projected_current_remaining_sl' => $this->decimal($this->balances->toUnits($openingSl) + $this->balances->toUnits($earnedSl)),
            'projected_current_remaining_sil' => $this->decimal($this->balances->toUnits($openingSil) + $this->balances->toUnits($earnedSil)),
            'domain_version' => 2,
            'material' => $material,
            'fingerprint' => Crypt::encryptString($this->materialHash($material)),
        ]);
    }

    /** @return array{status: string, code?: string, message?: string, snapshot?: object} */
    private function targetIntegrity(EmployeeModel $employee, int $year): array
    {
        $credits = $employee->dtrid === null ? collect() : DB::table('emleaverec')->where('emid', $employee->dtrid)->where('yrleave', $year)->orderBy('id')->get();
        $snapshots = DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->where('credit_year', $year)->orderBy('id')->get();

        if ($credits->count() > 1) return ['status' => 'blocked', 'code' => 'duplicate_credit', 'message' => 'Multiple leave-credit records exist for this employee and year.'];
        if ($snapshots->count() > 1) return ['status' => 'blocked', 'code' => 'duplicate_snapshot', 'message' => 'Multiple leave-credit snapshots exist for this employee and year.'];
        if ($credits->isEmpty() && $snapshots->isEmpty()) return ['status' => 'empty'];
        if ($credits->isEmpty() || $snapshots->isEmpty()) {
            $credit = $credits->first();
            $hasRevisionSchema = LeaveCreditReconciliationService::hasSchema();
            $hasAuthority = $hasRevisionSchema
                && DB::table('employee_leave_credit_authority_revisions')
                    ->where('employee_id', $employee->id)
                    ->where('credit_year', $year)
                    ->exists();

            // A lone legacy credit row can be completed through the normal
            // policy initialization and reconciliation path. Any authority,
            // snapshot-only, or otherwise ambiguous partial state remains a
            // hard stop because its opening balance cannot be reconstructed
            // safely by this workflow.
            if ($credit !== null && $snapshots->isEmpty() && $hasRevisionSchema && ! $hasAuthority) {
                return [
                    'status' => 'recoverable_partial',
                    'code' => 'partial_state',
                    'message' => 'A legacy leave-credit row is missing its policy snapshot and will be completed under the current applicable policy.',
                    'credit' => $credit,
                ];
            }

            return ['status' => 'blocked', 'code' => 'partial_state', 'message' => 'A partial leave-credit year exists and requires administrative review before initialization.'];
        }

        $credit = $credits->first();
        $snapshot = $snapshots->first();
        if ((int) $snapshot->emleaverec_id !== (int) $credit->id
            || (int) $snapshot->employee_id !== (int) $employee->id
            || (int) $snapshot->credit_year !== $year
            || (int) ($snapshot->employee_dtr_id_snapshot ?? 0) !== (int) $employee->dtrid
            || (int) $credit->emid !== (int) $employee->dtrid
            || (int) $credit->yrleave !== $year) {
            return ['status' => 'blocked', 'code' => 'identity_mismatch', 'message' => 'The leave-credit record and snapshot identity do not match. Administrative review is required.'];
        }

        return ['status' => 'initialized', 'snapshot' => $snapshot, 'credit' => $credit];
    }

    /** @return array{vl_units: int, sl_units: int, sil_units: int, prior_remaining_vl_units: int, prior_remaining_sl_units: int, prior_remaining_sil_units: int, prior_reserved_vl_units: int, prior_reserved_sl_units: int, prior_reserved_sil_units: int} */
    private function carryover(LeaveCreditPolicy $policy, EmployeeModel $employee, int $targetYear): array
    {
        $vlEnabled = (bool) $policy->vl_carryover_enabled;
        $slEnabled = (bool) $policy->sl_carryover_enabled;
        $silEnabled = (bool) $policy->sil_carryover_enabled;
        $zero = [
            'vl_units' => 0,
            'sl_units' => 0,
            'sil_units' => 0,
            'prior_remaining_vl_units' => 0,
            'prior_remaining_sl_units' => 0,
            'prior_remaining_sil_units' => 0,
            'prior_reserved_vl_units' => 0,
            'prior_reserved_sl_units' => 0,
            'prior_reserved_sil_units' => 0,
        ];
        if (! $vlEnabled && ! $slEnabled && ! $silEnabled) return $zero;

        $entryDate = $this->strictEntryDate($employee->entrydate);
        if ($entryDate !== null && $entryDate->year === $targetYear) return $zero;
        if ($entryDate === null) throw new LeaveCreditYearInitializationException('prior_history_unproven', self::PRIOR_HISTORY_MESSAGE);
        if ($entryDate->year > $targetYear) throw new LeaveCreditYearInitializationException('before_hire_year', 'The leave-credit year cannot be initialized before the employee hire year.');

        $priorYear = $targetYear - 1;
        $balance = null;
        if ($vlEnabled || $slEnabled) {
            $balance = $this->balances->calculate($employee, $priorYear, CarbonImmutable::create($priorYear, 12, 31));
            if (! $balance['configured'] || $balance['integrity_error']) {
                throw new LeaveCreditYearInitializationException('prior_history_missing', self::PRIOR_HISTORY_MESSAGE);
            }
        }
        $sil = $silEnabled ? $this->priorSilBalance($employee, $priorYear) : [
            'remaining_units' => 0,
            'reserved_units' => 0,
        ];
        if (($balance !== null && ((int) $balance['reserved_vl_units'] !== 0 || (int) $balance['reserved_sl_units'] !== 0))
            || (int) $sil['reserved_units'] !== 0) {
            throw new LeaveCreditYearInitializationException('pending_prior_reservations', 'Resolve pending prior-year leave requests before initializing the new credit year.');
        }

        $remainingVl = $balance === null ? 0 : (int) $balance['remaining_vl_units'];
        $remainingSl = $balance === null ? 0 : (int) $balance['remaining_sl_units'];
        $remainingSil = (int) $sil['remaining_units'];
        return [
            'vl_units' => $this->applyCarryover($vlEnabled, $policy->vl_carryover_limit, $remainingVl),
            'sl_units' => $this->applyCarryover($slEnabled, $policy->sl_carryover_limit, $remainingSl),
            'sil_units' => $this->applyCarryover($silEnabled, $policy->sil_carryover_limit, $remainingSil),
            'prior_remaining_vl_units' => $remainingVl,
            'prior_remaining_sl_units' => $remainingSl,
            'prior_remaining_sil_units' => $remainingSil,
            'prior_reserved_vl_units' => $balance === null ? 0 : (int) $balance['reserved_vl_units'],
            'prior_reserved_sl_units' => $balance === null ? 0 : (int) $balance['reserved_sl_units'],
            'prior_reserved_sil_units' => (int) $sil['reserved_units'],
        ];
    }

    /** @return array{remaining_units: int, reserved_units: int} */
    private function priorSilBalance(EmployeeModel $employee, int $priorYear): array
    {
        $snapshot = DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)
            ->where('credit_year', $priorYear)
            ->orderByDesc('id')
            ->first();

        if ($snapshot === null || (int) ($snapshot->domain_version ?? LeaveCreditDomainVersion::LEGACY) === LeaveCreditDomainVersion::LEGACY) {
            return ['remaining_units' => 0, 'reserved_units' => 0];
        }
        if ((int) $snapshot->domain_version !== LeaveCreditDomainVersion::SIL_AWARE) {
            throw new LeaveCreditYearInitializationException('prior_history_missing', self::PRIOR_HISTORY_MESSAGE);
        }

        $asOf = CarbonImmutable::create($priorYear, 12, 31);
        $effectivityMonth = (int) $snapshot->resolved_effectivity_month;
        $earnedMonths = $this->earnedMonths($priorYear, $asOf, $effectivityMonth);
        $accrued = (string) $snapshot->accrual_method === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            ? ($earnedMonths > 0 ? $this->balances->toUnits($snapshot->calculated_annual_grant_sil ?? 0) : 0)
            : $this->balances->toUnits($snapshot->sil_credit_amount ?? 0) * $earnedMonths;

        $adjustments = 0;
        if (Schema::hasTable('leave_credit_adjustments')) {
            $adjustments = $this->balances->toUnits(DB::table('leave_credit_adjustments')
                ->where('snapshot_id', $snapshot->id)
                ->whereDate('effective_date', '<=', $asOf->toDateString())
                ->sum('sil_amount'));
        }

        $consumed = 0;
        if (Schema::hasTable('leaveconsume') && Schema::hasColumn('leaveconsume', 'sil')) {
            $consumed = $this->balances->toUnits(DB::table('leaveconsume')
                ->where('emid', $employee->id)
                ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $priorYear))
                ->whereDate('dateeffect', '<=', $asOf->toDateString())
                ->sum('sil'));
        }
        if (Schema::hasTable('leave_credit_monetizations')) {
            $consumed += $this->balances->toUnits(DB::table('leave_credit_monetizations')
                ->where('employee_id', $employee->id)
                ->where('credit_year', $priorYear)
                ->whereIn('status', ['active', 'reversal'])
                ->whereDate('cutoff_date', '<=', $asOf->toDateString())
                ->where('bucket', 'sil')
                ->sum('monetized_units'));
        }

        $reserved = $this->priorSilReservationUnits((int) $employee->id, $priorYear, $asOf);
        $result = $this->bucketBalances->calculate(
            $this->balances->toUnits($snapshot->opening_sil ?? 0),
            $accrued,
            $adjustments,
            $consumed,
            0,
        );

        return ['remaining_units' => $result['remaining'], 'reserved_units' => $reserved];
    }

    private function priorSilReservationUnits(int $employeeId, int $priorYear, CarbonImmutable $asOf): int
    {
        if (! Schema::hasTable('leavefile') || ! Schema::hasColumn('leavefile', 'leave_credit_bucket') || ! Schema::hasColumn('leavefile', 'silnoday')) {
            return 0;
        }

        $query = DB::table('leavefile')
            ->where('emid', $employeeId)
            ->whereYear('filingdate', $priorYear)
            ->where('leave_credit_bucket', 'sil');

        if (Schema::hasTable('leaveconsume')) {
            $query->whereNotExists(function ($finalized) use ($asOf): void {
                $finalized->selectRaw('1')
                    ->from('leaveconsume')
                    ->whereColumn('leaveconsume.leavefile', 'leavefile.id')
                    ->whereDate('leaveconsume.dateeffect', '<=', $asOf->toDateString());
            });
        }

        $this->activeLifecycle->apply($query, $asOf, 'leavefile');

        return $this->balances->toUnits($query->sum('silnoday'));
    }

    private function earnedMonths(int $creditYear, CarbonImmutable $asOf, int $effectivityMonth): int
    {
        if ($asOf->year < $creditYear) return 0;
        $asOfMonth = $asOf->year > $creditYear ? 12 : $asOf->month;
        return $asOfMonth < $effectivityMonth ? 0 : $asOfMonth - $effectivityMonth + 1;
    }

    private function effectivityMonth(LeaveCreditPolicy $policy, EmployeeModel $employee, int $targetYear): int
    {
        if ($policy->effectivity_basis === LeaveCreditPolicy::EFFECTIVITY_CALENDAR_YEAR) return 1;
        if ($policy->effectivity_basis === LeaveCreditPolicy::EFFECTIVITY_CONFIGURED_MONTH) {
            $month = (int) $policy->effectivity_month;
            if ($month < 1 || $month > 12) throw new LeaveCreditYearInitializationException('invalid_effectivity', 'The configured policy effectivity month is invalid.');
            return $month;
        }
        if ($policy->effectivity_basis !== LeaveCreditPolicy::EFFECTIVITY_HIRE_MONTH) {
            throw new LeaveCreditYearInitializationException('invalid_effectivity', 'The configured policy effectivity basis is invalid.');
        }

        $entryDate = $this->strictEntryDate($employee->entrydate);
        if ($entryDate === null) throw new LeaveCreditYearInitializationException('invalid_entrydate', 'A valid employee entry date (YYYY-MM-DD) is required for Hire Month initialization.');
        if ($targetYear < $entryDate->year) throw new LeaveCreditYearInitializationException('before_hire_year', 'The leave-credit year cannot be initialized before the employee hire year.');
        return $targetYear === $entryDate->year ? $entryDate->month : 1;
    }

    private function strictEntryDate(mixed $value): ?CarbonImmutable
    {
        $raw = trim((string) ($value ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) return null;
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $raw);
        } catch (InvalidFormatException) {
            return null;
        }
        return $date !== false && $date->format('Y-m-d') === $raw ? $date : null;
    }

    private function applyCarryover(bool $enabled, mixed $limit, int $remaining): int
    {
        if (! $enabled) return 0;
        $available = max(0, $remaining);
        return $limit === null ? $available : min($available, max(0, $this->balances->toUnits($limit)));
    }

    /** @return array{policy_id: ?int, assignment_id: ?int} */
    private function resolutionHint(int $employeeId, int $year): array
    {
        $employee = EmployeeModel::query()->find($employeeId);
        if ($employee === null) return ['policy_id' => null, 'assignment_id' => null];
        $assignment = EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', $employeeId)->first();
        $setting = LeaveCreditPolicySetting::query()->with('defaultPolicy')->find(1);
        return ['policy_id' => $this->resolvedPolicyId($employee, $assignment, $setting, $year), 'assignment_id' => $assignment?->id];
    }

    private function resolvedPolicyId(EmployeeModel $employee, ?EmployeeLeaveCreditPolicyAssignment $assignment, ?LeaveCreditPolicySetting $setting, int $year): ?int
    {
        if ($assignment !== null && $year >= (int) $assignment->effective_from_year) return (int) $assignment->policy_id;
        $categoryId = $this->resolver->categoryPolicyId($employee);
        if ($categoryId !== null) return $categoryId;
        if ($setting?->defaultPolicy === null || ! $this->resolver->appliesTo($setting->defaultPolicy, $employee)) return null;
        return (int) $setting->default_policy_id;
    }

    private function lockBalanceInputs(EmployeeModel $employee, int $targetYear): void
    {
        $years = [$targetYear - 1, $targetYear];
        DB::table('emleaverec')->where('emid', $employee->dtrid)->whereIn('yrleave', $years)->orderBy('id')->lockForUpdate()->get();
        $snapshots = DB::table('leave_credit_year_snapshots')->where('employee_id', $employee->id)->whereIn('credit_year', $years)->orderBy('id')->lockForUpdate()->get();
        $snapshotIds = $snapshots->pluck('id');
        if ($snapshotIds->isNotEmpty()) DB::table('leave_credit_adjustments')->whereIn('snapshot_id', $snapshotIds)->orderBy('id')->lockForUpdate()->get();
        $priorLeaveIds = DB::table('leavefile')->where('emid', $employee->id)->whereYear('filingdate', $targetYear - 1)->orderBy('id')->lockForUpdate()->pluck('id');
        DB::table('leaveconsume')->where('emid', $employee->id)->whereYear('dateeffect', $targetYear - 1)
            ->when($priorLeaveIds->isNotEmpty(), fn ($query) => $query->orWhereIn('leavefile', $priorLeaveIds))
            ->orderBy('int')->lockForUpdate()->get();
        if (Schema::hasTable('leave_credit_monetizations')) {
            DB::table('leave_credit_monetizations')
                ->where('employee_id', $employee->id)
                ->where('credit_year', $targetYear - 1)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }
        if (Schema::hasTable('leavecreditrec') && Schema::hasTable('laterecordpost')) {
            $lateSourceIds = DB::table('leavecreditrec')
                ->where('emdtrid', $employee->dtrid)
                ->where('yrlv', $targetYear - 1)
                ->where('typerec', 5)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('recid');
            if ($lateSourceIds->isNotEmpty()) {
                DB::table('laterecordpost')->whereIn('id', $lateSourceIds)->orderBy('id')->lockForUpdate()->get();
            }
        }
    }

    /**
     * Lock the complete current-year reset dependency set before evaluating
     * the pristine predicate again. Writers for P5/P6 use the employee lock
     * as their serialization boundary as well.
     */
    private function lockResetInputs(EmployeeModel $employee, int $targetYear): void
    {
        if ($employee->dtrid !== null) {
            DB::table('emleaverec')
                ->where('emid', $employee->dtrid)
                ->where('yrleave', $targetYear)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        $snapshots = DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)
            ->where('credit_year', $targetYear)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        if (Schema::hasTable('leave_credit_adjustments') && $snapshots->isNotEmpty()) {
            DB::table('leave_credit_adjustments')
                ->whereIn('snapshot_id', $snapshots->pluck('id')->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        if (Schema::hasTable('leaveconsume')) {
            DB::table('leaveconsume')
                ->where('emid', $employee->id)
                ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $targetYear))
                ->whereDate('dateeffect', '<=', sprintf('%d-12-31', $targetYear))
                ->orderBy('int')
                ->lockForUpdate()
                ->get();
        }

        if (Schema::hasTable('leave_credit_monetizations')) {
            DB::table('leave_credit_monetizations')
                ->where('employee_id', $employee->id)
                ->where('credit_year', $targetYear)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        if (Schema::hasTable('leavefile')) {
            $targetLeaveIds = DB::table('leavefile')
                ->where('emid', $employee->id)
                ->whereYear('filingdate', $targetYear)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            if (Schema::hasTable('leavehrapp') && $targetLeaveIds->isNotEmpty()) {
                DB::table('leavehrapp')
                    ->whereIn('leavefile', $targetLeaveIds->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }
        }

        if ($employee->dtrid !== null && Schema::hasTable('leavecreditrec')) {
            $lateRecords = DB::table('leavecreditrec')
                ->where('emdtrid', $employee->dtrid)
                ->where(function ($query) use ($targetYear): void {
                    $query->where('yrlv', $targetYear)->orWhereNull('yrlv');
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'recid']);

            if (Schema::hasTable('laterecordpost') && $lateRecords->isNotEmpty()) {
                DB::table('laterecordpost')
                    ->whereIn('id', $lateRecords->pluck('recid')->filter()->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }
        }

        if (Schema::hasTable('laterecordpost') && Schema::hasColumn('laterecordpost', 'recyr')) {
            DB::table('laterecordpost')
                ->where('emid', (string) $employee->dtrid)
                ->where('recyr', $targetYear)
                ->where('crtype', 2)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }
    }

    /** @return array{eligible: bool, blocker_code: ?string, blocker: ?string, material: array<string, mixed>} */
    private function resetState(EmployeeModel $employee, int $targetYear, object $snapshot, object $credit): array
    {
        $material = [
            'employee_id' => (int) $employee->id,
            'employee_dtr_id' => (int) $employee->dtrid,
            'credit_year' => $targetYear,
            'snapshot_id' => (int) $snapshot->id,
            'emleaverec_id' => (int) $credit->id,
            'source' => (string) $snapshot->source,
            'policy_id' => $snapshot->policy_id === null ? null : (int) $snapshot->policy_id,
            'policy_name_snapshot' => (string) $snapshot->policy_name_snapshot,
            'accrual_method' => (string) $snapshot->accrual_method,
            'domain_version' => (int) ($snapshot->domain_version ?? LeaveCreditDomainVersion::LEGACY),
            'vl_credit_amount' => (string) $snapshot->vl_credit_amount,
            'sl_credit_amount' => (string) $snapshot->sl_credit_amount,
            'sil_credit_amount' => (string) ($snapshot->sil_credit_amount ?? '0.000'),
            'effectivity_basis' => (string) $snapshot->effectivity_basis,
            'resolved_effectivity_month' => (int) $snapshot->resolved_effectivity_month,
            'annual_proration_method' => $snapshot->annual_proration_method,
            'calculated_annual_grant_vl' => $snapshot->calculated_annual_grant_vl,
            'calculated_annual_grant_sl' => $snapshot->calculated_annual_grant_sl,
            'calculated_annual_grant_sil' => $snapshot->calculated_annual_grant_sil ?? null,
            'opening_vl' => (string) $snapshot->opening_vl,
            'opening_sl' => (string) $snapshot->opening_sl,
            'opening_sil' => (string) ($snapshot->opening_sil ?? '0.000'),
            'carryover_vl' => $snapshot->carryover_vl,
            'carryover_sl' => $snapshot->carryover_sl,
            'carryover_sil' => $snapshot->carryover_sil ?? null,
            'manual_opening_adjustment_vl' => $snapshot->manual_opening_adjustment_vl,
            'manual_opening_adjustment_sl' => $snapshot->manual_opening_adjustment_sl,
            'manual_opening_adjustment_sil' => $snapshot->manual_opening_adjustment_sil ?? null,
            'manual_opening_reason' => $snapshot->manual_opening_reason ?? null,
            'monetization_enabled' => (bool) ($snapshot->monetization_enabled ?? false),
            'monetization_cutoff_month' => ($snapshot->monetization_cutoff_month ?? null) === null ? null : (int) $snapshot->monetization_cutoff_month,
            'monetization_cutoff_day' => ($snapshot->monetization_cutoff_day ?? null) === null ? null : (int) $snapshot->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $this->snapshotMonetizationPayrollCutoff($snapshot),
            'monetization_eligible_vl' => (bool) ($snapshot->monetization_eligible_vl ?? false),
            'monetization_eligible_sl' => (bool) ($snapshot->monetization_eligible_sl ?? false),
            'monetization_eligible_sil' => (bool) ($snapshot->monetization_eligible_sil ?? false),
            'monetization_classification' => ($snapshot->monetization_classification ?? null) === null ? null : (int) $snapshot->monetization_classification,
            'dtr_leave_credit_conversion_eligible_vl' => $this->snapshotDtrEligible($snapshot, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->snapshotDtrEligible($snapshot, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->snapshotDtrEligible($snapshot, 'sil'),
            'credit_vacleave' => (string) $credit->vacleave,
            'credit_sickleave' => (string) $credit->sickleave,
            'credit_silleave' => (string) ($credit->silleave ?? '0.000'),
            'credit_remvleave' => (string) $credit->remvleave,
            'credit_remsleave' => (string) $credit->remsleave,
            'credit_remsilleave' => (string) ($credit->remsilleave ?? '0.000'),
            'credit_montheffect' => $credit->montheffect === null ? null : (int) $credit->montheffect,
        ];

        $blockerCode = null;
        $blocker = null;
        $setBlocker = static function (string $code, string $message) use (&$blockerCode, &$blocker): void {
            if ($blockerCode === null) {
                $blockerCode = $code;
                $blocker = $message;
            }
        };

        if ($targetYear !== (int) now()->year) {
            $setBlocker('not_current_year', 'Only the current calendar year may be reset.');
        }
        if (! in_array((string) $snapshot->source, ['policy', 'legacy'], true)) {
            $setBlocker('unsupported_snapshot_source', 'This snapshot source cannot be reset from the initialization workflow.');
        }
        if ($snapshot->source === 'policy' && $snapshot->policy_id === null) {
            $setBlocker('policy_snapshot_missing_policy', 'This policy snapshot is missing its policy reference and requires administrative review.');
        }
        if ($snapshot->source === 'legacy' && $snapshot->policy_id !== null) {
            $setBlocker('legacy_snapshot_has_policy', 'This Legacy Monthly snapshot has an unexpected policy reference and requires administrative review.');
        }

        $adjustmentCount = Schema::hasTable('leave_credit_adjustments')
            ? DB::table('leave_credit_adjustments')->where('snapshot_id', $snapshot->id)->count()
            : 0;
        $consumptionCount = Schema::hasTable('leaveconsume')
            ? DB::table('leaveconsume')
                ->where('emid', $employee->id)
                ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $targetYear))
                ->whereDate('dateeffect', '<=', sprintf('%d-12-31', $targetYear))
                ->count()
            : 0;
        $reservationCount = Schema::hasTable('leavefile')
            ? $this->activeReservationCount((int) $employee->id, $targetYear)
            : 0;
        $silTransactionCount = $this->silTransactionCount((int) $employee->id, $targetYear);
        $monetizationCount = Schema::hasTable('leave_credit_monetizations')
            ? DB::table('leave_credit_monetizations')
                ->where('employee_id', $employee->id)
                ->where('credit_year', $targetYear)
                ->count()
            : 0;
        $lateCount = 0;
        $unknownLeaveCreditCount = 0;
        if ($employee->dtrid !== null && Schema::hasTable('leavecreditrec')) {
            $lateQuery = DB::table('leavecreditrec as lc')
                ->where('lc.emdtrid', $employee->dtrid)
                ->where('lc.typerec', 5)
                ->where('lc.yrlv', $targetYear);
            if (Schema::hasTable('laterecordpost')) {
                $lateQuery->join('laterecordpost as lp', 'lp.id', '=', 'lc.recid')->whereNotNull('lp.postdate');
            }
            $lateCount = $lateQuery->count();
            $unknownLeaveCreditCount = DB::table('leavecreditrec')
                ->where('emdtrid', $employee->dtrid)
                ->where('yrlv', $targetYear)
                ->where(function ($query): void {
                    $query->whereNull('typerec')->orWhere('typerec', '!=', 5);
                })
                ->count();
        }
        $latePostCount = 0;
        if (Schema::hasTable('laterecordpost') && Schema::hasColumn('laterecordpost', 'recyr')) {
            $latePostCount = DB::table('laterecordpost')
                ->where('emid', (string) $employee->dtrid)
                ->where('recyr', $targetYear)
                ->where('crtype', 2)
                ->count();
        }

        $material['dependency_counts'] = [
            'adjustments' => $adjustmentCount,
            'consumption' => $consumptionCount,
            'monetization' => $monetizationCount,
            'reservations' => $reservationCount,
            'sil_transaction_identity' => $silTransactionCount,
            'late_conversions' => $lateCount,
            'unknown_leave_credit_records' => $unknownLeaveCreditCount,
            'late_posts' => $latePostCount,
        ];

        if ($adjustmentCount > 0) {
            $setBlocker('adjustments_exist', 'This initialization has adjustments and cannot be reset.');
        }
        if ($consumptionCount > 0) {
            $setBlocker('consumption_exists', 'This initialization has finalized leave consumption and cannot be reset.');
        }
        if ($monetizationCount > 0) {
            $setBlocker('monetization_exists', 'This initialization has monetization history and cannot be reset.');
        }
        if ($reservationCount > 0) {
            $setBlocker('reservations_exist', 'Resolve active leave reservations before resetting this initialization.');
        }
        if ($silTransactionCount > 0) {
            $setBlocker('sil_transaction_activity_exists', 'SIL transaction identity or data exists for this year and blocks reset.');
        }
        if ($lateCount > 0 || $latePostCount > 0) {
            $setBlocker('late_consumption_exists', 'This initialization has DTR Leave Credit consumption and cannot be reset.');
        }
        if ($unknownLeaveCreditCount > 0) {
            $setBlocker('other_consumption_exists', 'Other Leave Credit consumption exists for this year and blocks reset.');
        }

        return [
            'eligible' => $blockerCode === null,
            'blocker_code' => $blockerCode,
            'blocker' => $blocker,
            'material' => $material,
        ];
    }

    private function silTransactionCount(int $employeeId, int $targetYear): int
    {
        if (! Schema::hasTable('leavefile')) {
            return 0;
        }

        $hasBucket = Schema::hasColumn('leavefile', 'leave_credit_bucket');
        $hasSilNoDay = Schema::hasColumn('leavefile', 'silnoday');
        $hasRemSilNoDay = Schema::hasColumn('leavefile', 'remsilnoday');
        $hasSilRequested = $hasSilNoDay || $hasRemSilNoDay;
        $hasSilApproval = Schema::hasTable('leavehrapp') && Schema::hasColumn('leavehrapp', 'silapp');
        $hasSilConsumption = Schema::hasTable('leaveconsume') && Schema::hasColumn('leaveconsume', 'sil');
        if (! $hasBucket && ! $hasSilRequested && ! $hasSilApproval && ! $hasSilConsumption) {
            return 0;
        }

        $query = DB::table('leavefile')
            ->where('emid', $employeeId)
            ->whereYear('filingdate', $targetYear);

        $query->where(function ($identity) use (
            $hasBucket,
            $hasSilNoDay,
            $hasRemSilNoDay,
            $hasSilApproval,
            $hasSilConsumption,
            $employeeId,
            $targetYear,
        ): void {
            $hasPredicate = false;
            if ($hasBucket) {
                $identity->whereNotNull('leave_credit_bucket');
                $hasPredicate = true;
            }
            if ($hasSilNoDay) {
                $hasPredicate ? $identity->orWhereRaw('COALESCE(silnoday, 0) <> 0') : $identity->whereRaw('COALESCE(silnoday, 0) <> 0');
                $hasPredicate = true;
            }
            if ($hasRemSilNoDay) {
                $hasPredicate ? $identity->orWhereRaw('COALESCE(remsilnoday, 0) <> 0') : $identity->whereRaw('COALESCE(remsilnoday, 0) <> 0');
                $hasPredicate = true;
            }
            if ($hasSilApproval) {
                $approval = static function ($query) use ($employeeId, $targetYear): void {
                    $query->selectRaw('1')
                        ->from('leavehrapp')
                        ->join('leavefile as lf', 'lf.id', '=', 'leavehrapp.leavefile')
                        ->whereColumn('lf.id', 'leavefile.id')
                        ->where('lf.emid', $employeeId)
                        ->whereYear('lf.filingdate', $targetYear)
                        ->whereRaw('COALESCE(leavehrapp.silapp, 0) <> 0');
                };
                $hasPredicate ? $identity->orWhereExists($approval) : $identity->whereExists($approval);
                $hasPredicate = true;
            }
            if ($hasSilConsumption) {
                $consumption = static function ($query) use ($employeeId, $targetYear): void {
                    $query->selectRaw('1')
                        ->from('leaveconsume')
                        ->join('leavefile as lf2', 'lf2.id', '=', 'leaveconsume.leavefile')
                        ->whereColumn('lf2.id', 'leavefile.id')
                        ->where('lf2.emid', $employeeId)
                        ->whereYear('lf2.filingdate', $targetYear)
                        ->whereRaw('COALESCE(leaveconsume.sil, 0) <> 0');
                };
                $hasPredicate ? $identity->orWhereExists($consumption) : $identity->whereExists($consumption);
            }
        });

        // Explicit bucket identity is meaningful only while the filing is in
        // the same active lifecycle state that protects legacy reset safety.
        // Finalized consumption remains covered by the established
        // leaveconsume blocker in resetState().
        $this->activeLifecycle->apply($query, now(), 'leavefile');

        return (int) $query->count();
    }

    private function activeReservationCount(int $employeeId, int $targetYear): int
    {
        $today = now()->toDateString();

        $query = DB::table('leavefile')
            ->where('emid', $employeeId)
            ->whereYear('filingdate', $targetYear);

        if (Schema::hasTable('leaveconsume')) {
            $query->whereNotExists(function ($finalized) use ($today): void {
                $finalized->selectRaw('1')
                    ->from('leaveconsume')
                    ->whereColumn('leaveconsume.leavefile', 'leavefile.id')
                    ->whereDate('leaveconsume.dateeffect', '<=', $today);
            });
        }

        return (int) $this->activeLifecycle->apply($query, $today, 'leavefile')->count();
    }

    private function decryptFingerprint(string $fingerprint): string
    {
        try {
            $hash = Crypt::decryptString($fingerprint);
        } catch (DecryptException) {
            throw $this->stale();
        }
        if (! preg_match('/^[a-f0-9]{64}$/', $hash)) throw $this->stale();
        return $hash;
    }

    /** @param array<string, mixed> $material */
    private function materialHash(array $material): string
    {
        ksort($material);
        return hash('sha256', json_encode($material, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function stale(): LeaveCreditYearInitializationException
    {
        return new LeaveCreditYearInitializationException('stale_preview', self::STALE_MESSAGE, 409);
    }

    /** @return array<string, mixed> */
    private function blocked(string $code, string $message): array
    {
        return ['status' => 'blocked', 'status_label' => 'Blocked', 'blocker_code' => $code, 'blocker' => $message, 'fingerprint' => null];
    }

    /** @return array<string, mixed> */
    private function initializedPresentation(
        EmployeeModel $employee,
        int $targetYear,
        object $snapshot,
        object $credit,
        ?array $currentBalance = null,
    ): array
    {
        $resetState = $this->resetState($employee, $targetYear, $snapshot, $credit);
        $domainVersion = (int) ($snapshot->domain_version ?? LeaveCreditDomainVersion::LEGACY);
        $silAware = $domainVersion === LeaveCreditDomainVersion::SIL_AWARE;
        $currentBalance ??= $this->balances->calculate($employee, $targetYear, now()->toDateString());
        $remainingValueEligibleVl = $silAware ? (bool) ($snapshot->remaining_value_eligible_vl ?? true) : true;
        $remainingValueEligibleSl = $silAware ? (bool) ($snapshot->remaining_value_eligible_sl ?? true) : true;
        $remainingValueEligibleSil = $silAware ? (bool) ($snapshot->remaining_value_eligible_sil ?? true) : false;
        $dtrConversionEnabled = $silAware && (bool) ($snapshot->dtr_leave_credit_conversion_enabled ?? false);
        $dtrConversionBucket = $dtrConversionEnabled ? ($snapshot->dtr_leave_credit_conversion_bucket ?? null) : null;

        return [
            'status' => 'initialized', 'status_label' => 'Initialized', 'blocker_code' => null, 'blocker' => null,
            'resolution_source' => $snapshot->source, 'resolution_source_label' => $snapshot->source === 'legacy' ? 'Legacy Monthly' : 'Policy',
            'domain_version' => $domainVersion,
            'domain_label' => $silAware ? 'SIL-aware' : 'Legacy',
            'monetization_enabled' => $silAware && (bool) ($snapshot->monetization_enabled ?? false),
            'monetization_cutoff_month' => ($snapshot->monetization_cutoff_month ?? null) === null ? null : (int) $snapshot->monetization_cutoff_month,
            'monetization_cutoff_day' => ($snapshot->monetization_cutoff_day ?? null) === null ? null : (int) $snapshot->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $this->snapshotMonetizationPayrollCutoff($snapshot),
            'monetization_eligible_vl' => $silAware && (bool) ($snapshot->monetization_eligible_vl ?? false),
            'monetization_eligible_sl' => $silAware && (bool) ($snapshot->monetization_eligible_sl ?? false),
            'monetization_eligible_sil' => $silAware && (bool) ($snapshot->monetization_eligible_sil ?? false),
            'monetization_classification' => $silAware && ($snapshot->monetization_classification ?? null) !== null ? (int) $snapshot->monetization_classification : null,
            'monetization_classification_label' => $silAware ? LeaveMonetizationClassification::label(($snapshot->monetization_classification ?? null) === null ? null : (int) $snapshot->monetization_classification) : null,
            'remaining_value_eligible_vl' => $remainingValueEligibleVl,
            'remaining_value_eligible_sl' => $remainingValueEligibleSl,
            'remaining_value_eligible_sil' => $remainingValueEligibleSil,
            'dtr_leave_credit_conversion_enabled' => $dtrConversionEnabled,
            'dtr_leave_credit_conversion_bucket' => $dtrConversionBucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->snapshotDtrEligible($snapshot, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->snapshotDtrEligible($snapshot, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->snapshotDtrEligible($snapshot, 'sil'),
            'policy' => ['id' => $snapshot->policy_id, 'name' => $snapshot->policy_name_snapshot, 'accrual_method' => $snapshot->accrual_method],
            'accrual_method' => $snapshot->accrual_method,
            'vl_credit_amount' => $this->decimal($this->balances->toUnits($snapshot->vl_credit_amount)),
            'sl_credit_amount' => $this->decimal($this->balances->toUnits($snapshot->sl_credit_amount)),
            'sil_credit_amount' => $silAware ? $this->decimal($this->balances->toUnits($snapshot->sil_credit_amount ?? 0)) : '0.000',
            'annual_proration_method' => $snapshot->annual_proration_method,
            'calculated_annual_grant_vl' => $snapshot->calculated_annual_grant_vl === null ? null : $this->decimal($this->balances->toUnits($snapshot->calculated_annual_grant_vl)),
            'calculated_annual_grant_sl' => $snapshot->calculated_annual_grant_sl === null ? null : $this->decimal($this->balances->toUnits($snapshot->calculated_annual_grant_sl)),
            'calculated_annual_grant_sil' => $silAware && $snapshot->calculated_annual_grant_sil !== null ? $this->decimal($this->balances->toUnits($snapshot->calculated_annual_grant_sil)) : null,
            'effectivity_basis' => $snapshot->effectivity_basis,
            'effectivity_label' => $this->effectivityLabel($snapshot->effectivity_basis),
            'resolved_effectivity_month' => (int) $snapshot->resolved_effectivity_month,
            'resolved_effectivity_month_label' => CarbonImmutable::create(2000, (int) $snapshot->resolved_effectivity_month, 1)->format('F'),
            'carryover_vl' => $snapshot->carryover_vl === null ? null : $this->decimal($this->balances->toUnits($snapshot->carryover_vl)),
            'carryover_sl' => $snapshot->carryover_sl === null ? null : $this->decimal($this->balances->toUnits($snapshot->carryover_sl)),
            'carryover_sil' => $silAware && $snapshot->carryover_sil !== null ? $this->decimal($this->balances->toUnits($snapshot->carryover_sil)) : '0.000',
            'opening_vl' => $this->decimal($this->balances->toUnits($snapshot->opening_vl)),
            'opening_sl' => $this->decimal($this->balances->toUnits($snapshot->opening_sl)),
            'opening_sil' => $silAware ? $this->decimal($this->balances->toUnits($snapshot->opening_sil ?? 0)) : '0.000',
            'manual_opening_vl' => $this->decimal($this->balances->toUnits($snapshot->manual_opening_adjustment_vl ?? 0)),
            'manual_opening_sl' => $this->decimal($this->balances->toUnits($snapshot->manual_opening_adjustment_sl ?? 0)),
            'manual_opening_sil' => $silAware ? $this->decimal($this->balances->toUnits($snapshot->manual_opening_adjustment_sil ?? 0)) : '0.000',
            'manual_opening_reason' => $snapshot->manual_opening_reason ?? null,
            'current_remaining_vl' => (float) ($currentBalance['remaining_vl'] ?? 0),
            'current_remaining_sl' => (float) ($currentBalance['remaining_sl'] ?? 0),
            'current_remaining_sil' => $silAware ? (float) ($currentBalance['remaining_sil'] ?? 0) : 0.0,
            'current_available_vl' => (float) ($currentBalance['available_vl'] ?? 0),
            'current_available_sl' => (float) ($currentBalance['available_sl'] ?? 0),
            'current_available_sil' => $silAware ? (float) ($currentBalance['available_sil'] ?? 0) : 0.0,
            'current_remaining_leave_value' => (float) ($currentBalance['remaining_leave_value'] ?? 0),
            'fingerprint' => null,
            'reset_eligible' => $resetState['eligible'],
            'reset_blocker_code' => $resetState['blocker_code'],
            'reset_blocker' => $resetState['blocker'],
            'reset_fingerprint' => (($snapshot->source === 'policy' && $snapshot->policy_id !== null) || $resetState['eligible'])
                ? Crypt::encryptString($this->materialHash($resetState['material']))
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private function policyPresentation(LeaveCreditPolicy $policy): array
    {
        return [
            'id' => (int) $policy->id,
            'name' => $policy->name,
            'accrual_method' => $policy->accrual_method,
            'sil_credit_amount' => (string) $policy->sil_credit_amount,
            'sil_carryover_mode' => $this->carryoverMode($policy, 'sil'),
            'sil_carryover_limit' => $policy->sil_carryover_limit === null ? null : (string) $policy->sil_carryover_limit,
            'monetization_enabled' => (bool) ($policy->monetization_enabled ?? false),
            'monetization_cutoff_month' => $policy->monetization_cutoff_month === null ? null : (int) $policy->monetization_cutoff_month,
            'monetization_cutoff_day' => $policy->monetization_cutoff_day === null ? null : (int) $policy->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $this->monetizationPayrollCutoff($policy),
            'monetization_eligible_vl' => (bool) ($policy->monetization_eligible_vl ?? false),
            'monetization_eligible_sl' => (bool) ($policy->monetization_eligible_sl ?? false),
            'monetization_eligible_sil' => (bool) ($policy->monetization_eligible_sil ?? false),
            'monetization_classification' => $policy->monetization_classification === null ? null : (int) $policy->monetization_classification,
            'remaining_value_eligible_vl' => (bool) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (bool) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (bool) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->dtrEligible($policy, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->dtrEligible($policy, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->dtrEligible($policy, 'sil'),
        ];
    }

    private function snapshotDtrEligible(object $snapshot, string $bucket): bool
    {
        $field = 'dtr_leave_credit_conversion_eligible_'.$bucket;
        $explicit = $snapshot->{$field} ?? null;
        if ($explicit !== null) {
            return (bool) $explicit;
        }

        return (bool) (($snapshot->dtr_leave_credit_conversion_enabled ?? false)
            && ($snapshot->dtr_leave_credit_conversion_bucket ?? null) === $bucket);
    }

    private function snapshotMonetizationPayrollCutoff(object $snapshot): ?int
    {
        $value = $snapshot->monetization_payroll_cutoff ?? null;
        if (in_array((int) $value, [1, 2], true)) {
            return (int) $value;
        }

        return match ((int) ($snapshot->monetization_cutoff_day ?? 0)) {
            15 => 1,
            30 => 2,
            default => null,
        };
    }

    private function carryoverMode(LeaveCreditPolicy $policy, string $bucket): string
    {
        if (! (bool) $policy->{$bucket.'_carryover_enabled'}) return 'disabled';
        return $policy->{$bucket.'_carryover_limit'} === null ? 'unlimited' : 'capped';
    }

    /** @return array<string, mixed> */
    private function carryoverPresentation(bool $enabled, mixed $limit, int $resultUnits): array
    {
        return [
            'enabled' => $enabled,
            'mode' => ! $enabled ? 'disabled' : ($limit === null ? 'unlimited' : 'capped'),
            'limit' => $limit === null ? null : $this->decimal($this->balances->toUnits($limit)),
            'result' => $this->decimal($resultUnits),
        ];
    }

    private function decimal(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $absolute = abs($units);
        return sprintf('%s%d.%03d', $sign, intdiv($absolute, 1000), $absolute % 1000);
    }

    /** @return array{vl: string, sl: string, sil: string, reason: ?string} */
    private function normalizeManualOpening(array $input): array
    {
        $values = [];
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $raw = $input['manual_opening_'.$bucket] ?? '';
            $raw = trim((string) $raw);
            if ($raw === '') {
                $values[$bucket] = '0.000';
                continue;
            }
            if (preg_match('/^\d{1,8}(?:\.\d{1,3})?$/', $raw) !== 1) {
                throw new LeaveCreditYearInitializationException(
                    'manual_opening_invalid',
                    sprintf('Manual Opening %s must be a nonnegative amount with no more than 3 decimal places.', strtoupper($bucket))
                );
            }
            $units = $this->balances->toUnits($raw);
            if ($units < 0) {
                throw new LeaveCreditYearInitializationException('manual_opening_invalid', 'Manual Opening cannot be negative.');
            }
            $values[$bucket] = $this->decimal($units);
        }

        $reason = trim((string) ($input['manual_opening_reason'] ?? ''));

        return [
            'vl' => $values['vl'],
            'sl' => $values['sl'],
            'sil' => $values['sil'],
            'reason' => $reason === '' ? null : mb_substr($reason, 0, 1000),
        ];
    }

    private function dtrEligible(LeaveCreditPolicy $policy, string $bucket): bool
    {
        $field = 'dtr_leave_credit_conversion_eligible_'.$bucket;
        if ($policy->{$field} !== null) {
            return (bool) $policy->{$field};
        }

        return (bool) ($policy->dtr_leave_credit_conversion_enabled
            && $policy->dtr_leave_credit_conversion_bucket === $bucket);
    }

    private function monetizationPayrollCutoff(LeaveCreditPolicy $policy): ?int
    {
        $value = $policy->monetization_payroll_cutoff ?? null;
        if (in_array((int) $value, [1, 2], true)) {
            return (int) $value;
        }

        return match ((int) ($policy->monetization_cutoff_day ?? 0)) {
            15 => 1,
            30 => 2,
            default => null,
        };
    }

    private function formatAuditValue(mixed $value): string
    {
        return str_replace(["\r", "\n"], ' ', trim((string) ($value ?? '')));
    }

    private function sourceLabel(string $source, ?EmployeeModel $employee = null): string
    {
        return match ($source) {
            'employee_override' => 'Employee Override',
            'department_category' => match ((string) ($employee?->department?->category ?? '')) {
                LeaveCreditPolicy::CATEGORY_ACADEMIC => 'Academic Default',
                LeaveCreditPolicy::CATEGORY_NON_ACADEMIC => 'Non-Academic Default',
                default => 'Department Category',
            },
            default => 'Fallback Default',
        };
    }

    private function effectivityLabel(string $basis): string
    {
        return match ($basis) {
            LeaveCreditPolicy::EFFECTIVITY_CALENDAR_YEAR => 'Calendar Year',
            LeaveCreditPolicy::EFFECTIVITY_HIRE_MONTH => 'Hire Month',
            default => 'Configured Month',
        };
    }

    private function safeResolutionMessage(InvalidLeaveCreditPolicyAssignment $exception): string
    {
        return $exception->getMessage();
    }

    /** @param array<string, mixed> $preview @return array<string, mixed> */
    private function publicPreview(array $preview): array
    {
        unset($preview['material']);
        return $preview;
    }

    /** @return array<string, mixed> */
    private function applyAuthorityPreview(EmployeeModel $employee, int $year, array $preview): array
    {
        $authority = app(LeaveCreditReconciliationService::class)->current((int) $employee->id, $year);
        if ($authority === null) {
            return $preview;
        }

        $state = app(LeaveCreditReconciliationService::class)->previewReset($employee, $year);
        $isReset = $authority->state === LeaveCreditReconciliationService::STATE_RESET;
        $reinitialize = $isReset
            ? app(LeaveCreditReconciliationService::class)->previewReinitialize($employee, $year)
            : null;
        $balance = app(LeaveCreditReconciliationService::class)->balance($employee, $year, CarbonImmutable::today());
        $authorityPayload = is_string($authority->payload)
            ? json_decode($authority->payload, true)
            : $authority->payload;
        $authorityPayload = is_array($authorityPayload) ? $authorityPayload : [];
        $policyRevision = null;
        $policyRevisionPayload = [];
        if (Schema::hasTable('leave_credit_policy_revisions') && $authority->policy_revision_id !== null) {
            $policyRevision = DB::table('leave_credit_policy_revisions')
                ->where('id', (int) $authority->policy_revision_id)
                ->first();
            $policyRevisionPayload = is_string($policyRevision?->payload ?? null)
                ? json_decode($policyRevision->payload, true)
                : ($policyRevision?->payload ?? []);
            $policyRevisionPayload = is_array($policyRevisionPayload) ? $policyRevisionPayload : [];
        }
        $currentPolicyName = (string) ($authorityPayload['policy_name_snapshot']
            ?? $policyRevisionPayload['name']
            ?? $preview['policy']['name']
            ?? 'No Policy Configured');
        $currentDomainVersion = (int) ($authorityPayload['domain_version'] ?? $preview['domain_version'] ?? LeaveCreditDomainVersion::LEGACY);
        $currentSilAware = $currentDomainVersion === LeaveCreditDomainVersion::SIL_AWARE;
        $currentAmount = fn (string $key, mixed $fallback = null): string => array_key_exists($key, $authorityPayload) && $authorityPayload[$key] !== null
            ? $this->decimal($this->balances->toUnits($authorityPayload[$key]))
            : (string) ($fallback ?? '0.000');
        $currentNullableAmount = fn (string $key, mixed $fallback = null): ?string => ($authorityPayload[$key] ?? $fallback) === null
            ? null
            : $this->decimal($this->balances->toUnits($authorityPayload[$key] ?? $fallback));
        $preview['status'] = $isReset ? 'reset' : 'initialized';
        $preview['status_label'] = $isReset ? 'Reset' : 'Initialized';
        $preview['blocker_code'] = null;
        $preview['blocker'] = null;
        $preview['authority_state'] = $authority->state;
        $preview['authority_revision'] = (int) $authority->revision_no;
        $preview['authority_revision_id'] = (int) $authority->id;
        $preview['policy_revision_id'] = $authority->policy_revision_id === null ? null : (int) $authority->policy_revision_id;
        $preview['policy_revision'] = $policyRevision?->revision_no === null ? null : (int) $policyRevision->revision_no;
        $preview['policy_revision_hash'] = $policyRevision?->revision_hash;
        $preview['resolution_source'] = $authorityPayload['source'] ?? $preview['resolution_source'];
        $preview['resolution_source_label'] = ($preview['resolution_source'] ?? null) === 'legacy' ? 'Legacy Monthly' : 'Current Authority';
        $preview['domain_version'] = $currentDomainVersion;
        $preview['domain_label'] = $currentSilAware ? 'SIL-aware' : 'Legacy';
        $preview['policy'] = [
            'id' => $authority->policy_id === null ? null : (int) $authority->policy_id,
            'name' => $currentPolicyName,
            'accrual_method' => $authorityPayload['accrual_method'] ?? $preview['accrual_method'],
        ];
        $preview['accrual_method'] = $authorityPayload['accrual_method'] ?? $preview['accrual_method'];
        $preview['vl_credit_amount'] = $currentAmount('vl_credit_amount', $preview['vl_credit_amount']);
        $preview['sl_credit_amount'] = $currentAmount('sl_credit_amount', $preview['sl_credit_amount']);
        $preview['sil_credit_amount'] = $currentSilAware ? $currentAmount('sil_credit_amount', $preview['sil_credit_amount']) : '0.000';
        $preview['annual_proration_method'] = $authorityPayload['annual_proration_method'] ?? $preview['annual_proration_method'];
        $preview['calculated_annual_grant_vl'] = $currentNullableAmount('calculated_annual_grant_vl', $preview['calculated_annual_grant_vl']);
        $preview['calculated_annual_grant_sl'] = $currentNullableAmount('calculated_annual_grant_sl', $preview['calculated_annual_grant_sl']);
        $preview['calculated_annual_grant_sil'] = $currentSilAware ? $currentNullableAmount('calculated_annual_grant_sil', $preview['calculated_annual_grant_sil']) : null;
        $preview['effectivity_basis'] = $authorityPayload['effectivity_basis'] ?? $preview['effectivity_basis'];
        $preview['effectivity_label'] = $this->effectivityLabel((string) $preview['effectivity_basis']);
        $preview['resolved_effectivity_month'] = (int) ($authorityPayload['resolved_effectivity_month'] ?? $preview['resolved_effectivity_month']);
        $preview['resolved_effectivity_month_label'] = CarbonImmutable::create(2000, $preview['resolved_effectivity_month'], 1)->format('F');
        foreach (['carryover_vl', 'carryover_sl', 'carryover_sil', 'opening_vl', 'opening_sl', 'opening_sil', 'manual_opening_vl', 'manual_opening_sl', 'manual_opening_sil'] as $key) {
            $payloadKey = $key === 'manual_opening_vl' ? 'manual_opening_adjustment_vl' : ($key === 'manual_opening_sl' ? 'manual_opening_adjustment_sl' : ($key === 'manual_opening_sil' ? 'manual_opening_adjustment_sil' : $key));
            if (array_key_exists($payloadKey, $authorityPayload)) {
                $preview[$key] = $this->decimal($this->balances->toUnits($authorityPayload[$payloadKey]));
            }
        }
        $preview['manual_opening_reason'] = $authorityPayload['manual_opening_reason'] ?? $preview['manual_opening_reason'];
        foreach ([
            'monetization_enabled', 'monetization_eligible_vl', 'monetization_eligible_sl', 'monetization_eligible_sil',
            'remaining_value_eligible_vl', 'remaining_value_eligible_sl', 'remaining_value_eligible_sil',
            'dtr_leave_credit_conversion_enabled', 'dtr_leave_credit_conversion_eligible_vl',
            'dtr_leave_credit_conversion_eligible_sl', 'dtr_leave_credit_conversion_eligible_sil',
        ] as $key) {
            if (array_key_exists($key, $authorityPayload)) {
                $preview[$key] = (bool) $authorityPayload[$key];
            }
        }
        foreach (['monetization_cutoff_month', 'monetization_cutoff_day', 'monetization_payroll_cutoff', 'monetization_classification'] as $key) {
            if (array_key_exists($key, $authorityPayload)) {
                $preview[$key] = $authorityPayload[$key] === null ? null : (int) $authorityPayload[$key];
            }
        }
        $preview['current_entitlement_vl'] = (float) ($balance['earned_vl'] ?? 0);
        $preview['current_entitlement_sl'] = (float) ($balance['earned_sl'] ?? 0);
        $preview['current_entitlement_sil'] = (float) ($balance['earned_sil'] ?? 0);
        $preview['current_entitlement_total'] = (float) ($balance['earned_total'] ?? 0);
        $preview['current_authority_credits'] = [
            'vl' => $preview['vl_credit_amount'],
            'sl' => $preview['sl_credit_amount'],
            'sil' => $preview['sil_credit_amount'],
            'entitlement_vl' => $this->decimal((int) round(((float) ($balance['earned_vl'] ?? 0)) * 1000)),
            'entitlement_sl' => $this->decimal((int) round(((float) ($balance['earned_sl'] ?? 0)) * 1000)),
            'entitlement_sil' => $this->decimal((int) round(((float) ($balance['earned_sil'] ?? 0)) * 1000)),
            'entitlement_total' => $this->decimal((int) round(((float) ($balance['earned_total'] ?? 0)) * 1000)),
        ];
        $preview['current_remaining_vl'] = (float) ($balance['remaining_vl'] ?? 0);
        $preview['current_remaining_sl'] = (float) ($balance['remaining_sl'] ?? 0);
        $preview['current_remaining_sil'] = (float) ($balance['remaining_sil'] ?? 0);
        $preview['current_available_vl'] = (float) ($balance['available_vl'] ?? 0);
        $preview['current_available_sl'] = (float) ($balance['available_sl'] ?? 0);
        $preview['current_available_sil'] = (float) ($balance['available_sil'] ?? 0);
        $preview['consumed_total'] = $state['consumed'];
        $preview['funded_total'] = $state['funded'];
        $preview['unpaid_total'] = $state['unpaid'];
        $preview['reserved_total'] = $state['reserved'];
        $preview['available_to_file'] = $state['available'];
        $preview['reset_eligible'] = ! $isReset;
        $preview['reset_blocker_code'] = $isReset ? 'already_reset' : null;
        $preview['reset_blocker'] = $isReset ? 'This employee/year is already in Reset state.' : null;
        $preview['reset_fingerprint'] = ! $isReset && is_string($state['fingerprint'] ?? null)
            ? Crypt::encryptString($state['fingerprint'])
            : null;
        $preview['reset_preview'] = ! $isReset ? [
            'title' => 'Projected Reset Result',
            'entitlement' => '0.000',
            'consumed' => $state['consumed'],
            'funded' => '0.000',
            'unfunded' => $state['consumed'],
            'reserved' => '0.000',
            'available' => '0.000',
            'released_payroll_impact' => $state['released_payroll_impact'] ?? false,
        ] : null;
        $preview['reinitialize_eligible'] = $isReset;
        $preview['reinitialize_fingerprint'] = $isReset && is_string($reinitialize['fingerprint'] ?? null)
            ? Crypt::encryptString($reinitialize['fingerprint'])
            : null;
        if ($isReset && is_array($reinitialize)) {
            $preview['reinitialize_preview'] = [
                'title' => 'Reinitialize Impact Preview',
                'authority_state' => $reinitialize['authority_state'] ?? null,
                'authority_revision' => $reinitialize['authority_revision'] ?? null,
                'authority_cycle_key' => $reinitialize['authority_cycle_key'] ?? null,
                'policy_id' => $reinitialize['policy_id'] ?? null,
                'policy_name' => $reinitialize['policy_name'] ?? null,
                'policy_revision_id' => $reinitialize['policy_revision_id'] ?? null,
                'policy_revision' => $reinitialize['policy_revision'] ?? null,
                'policy_revision_hash' => $reinitialize['policy_revision_hash'] ?? null,
                'entitlement' => $reinitialize['entitlement'] ?? '0.000',
                'consumed' => $reinitialize['consumed'] ?? '0.000',
                'funded' => $reinitialize['funded'] ?? '0.000',
                'unfunded' => $reinitialize['unpaid'] ?? '0.000',
                'reserved' => $reinitialize['reserved'] ?? '0.000',
                'available' => $reinitialize['available'] ?? '0.000',
                'dtr_impact' => $reinitialize['dtr_impact'] ?? '0.000',
                'reservation_impact' => $reinitialize['reservation_impact'] ?? '0.000',
                'payroll_impact' => $reinitialize['payroll_impact'] ?? [],
                'released_payroll_impact' => $reinitialize['released_payroll_impact'] ?? false,
            ];
        }

        return $preview;
    }
}
