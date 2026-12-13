<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Support\Leave\LeaveMonetizationClassification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeaveCreditPolicyManagementService
{
    public const CARRYOVER_DISABLED = 'disabled';
    public const CARRYOVER_UNLIMITED = 'unlimited';
    public const CARRYOVER_CAPPED = 'capped';

    /** @param array<string, mixed> $input */
    public function create(array $input, int $actorUserId): LeaveCreditPolicy
    {
        $data = $this->withoutUnsupportedMonetizationFields($this->normalize($input));
        if (! Schema::hasColumn('leave_credit_policies', 'department_category')) unset($data['department_category']);

        return DB::transaction(function () use ($data, $actorUserId): LeaveCreditPolicy {
            if ($data['is_active']) LeaveCreditPolicyCategoryGuard::assertAvailable($data['department_category'] ?? LeaveCreditPolicy::CATEGORY_BOTH);
            return LeaveCreditPolicy::query()->create($data + [
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);
        });
    }

    public function delete(LeaveCreditPolicy $policy, int $actorUserId): void
    {
        DB::transaction(function () use ($policy, $actorUserId): void {
            $locked = LeaveCreditPolicy::query()
                ->whereKey($policy->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $policyId = (int) $locked->getKey();

            if (Schema::hasTable('employee_leave_credit_policy_assignments')
                && DB::table('employee_leave_credit_policy_assignments')
                    ->where('policy_id', $policyId)
                    ->lockForUpdate()
                    ->exists()) {
                throw ValidationException::withMessages([
                    'policy' => ['This leave-credit policy cannot be deleted because one or more employees are assigned to it. Reassign or clear those employee overrides first.'],
                ]);
            }

            if (Schema::hasTable('leave_credit_policy_settings')
                && DB::table('leave_credit_policy_settings')
                    ->where('default_policy_id', $policyId)
                    ->lockForUpdate()
                    ->exists()) {
                throw ValidationException::withMessages([
                    'policy' => ['This leave-credit policy is the company default. Clear or change the default before deleting it.'],
                ]);
            }

            $historicalReferences = [
                ['table' => 'leave_credit_year_snapshots', 'message' => 'This leave-credit policy cannot be deleted because initialized employee history references it.'],
                ['table' => 'employee_leave_credit_authority_revisions', 'message' => 'This leave-credit policy cannot be deleted because employee authority history references it.'],
                ['table' => 'leave_credit_policy_revisions', 'message' => 'This leave-credit policy cannot be deleted because policy revision history references it.'],
                ['table' => 'employee_leave_credit_policy_history', 'message' => 'This leave-credit policy cannot be deleted because employee policy history references it.'],
                ['table' => 'leave_credit_monetizations', 'message' => 'This leave-credit policy cannot be deleted because leave monetization history references it.'],
            ];

            foreach ($historicalReferences as $reference) {
                if (! Schema::hasTable($reference['table']) || ! Schema::hasColumn($reference['table'], 'policy_id')) {
                    continue;
                }
                if (DB::table($reference['table'])->where('policy_id', $policyId)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['policy' => [$reference['message']]]);
                }
            }

            $locked->delete();
        }, 3);
    }

    /** @param array<string, mixed> $input */
    public function update(LeaveCreditPolicy $policy, array $input, int $actorUserId): LeaveCreditPolicy
    {
        $revisionScope = $input['revision_scope'] ?? null;
        $revisionYear = (int) ($input['credit_year'] ?? now()->year);
        $revisionReason = trim((string) ($input['revision_reason'] ?? ''));
        $data = $this->withoutUnsupportedMonetizationFields($this->normalize($input));
        if (! Schema::hasColumn('leave_credit_policies', 'department_category')) unset($data['department_category']);

        return DB::transaction(function () use ($policy, $data, $actorUserId, $revisionScope, $revisionYear, $revisionReason): LeaveCreditPolicy {
            $locked = LeaveCreditPolicy::query()
                ->whereKey($policy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $setting = DB::table('leave_credit_policy_settings')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if ($setting !== null
                && (int) $setting->default_policy_id === (int) $locked->getKey()
                && ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => [
                        'This policy is the company default. Change or clear the company default before deactivating it.',
                    ],
                ]);
            }

            $hasAssignment = DB::table('employee_leave_credit_policy_assignments')
                ->where('policy_id', $locked->getKey())
                ->lockForUpdate()
                ->exists();
            if ($hasAssignment && ! $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => ['Clear or reassign employee overrides before deactivating this policy.'],
                ]);
            }

            $isCurrentDefault = $setting !== null
                && (int) $setting->default_policy_id === (int) $locked->getKey();
            if ($data['is_active']) LeaveCreditPolicyCategoryGuard::assertAvailable($data['department_category'] ?? LeaveCreditPolicy::CATEGORY_BOTH, (int) $locked->getKey());
            $materialChange = $this->hasImmutableEntitlementChange($locked, $data);
            $revisionSchema = LeaveCreditReconciliationService::hasSchema();
            if ($materialChange && $revisionSchema) {
                if (! in_array($revisionScope, ['current_year', 'next_year'], true)) {
                    throw ValidationException::withMessages([
                        'revision_scope' => ['Choose whether this material policy change applies to the current year or the next credit year.'],
                    ]);
                }
                if ($revisionReason === '') {
                    throw ValidationException::withMessages([
                        'revision_reason' => ['A reason is required for a material policy revision.'],
                    ]);
                }
                if ($revisionScope === 'next_year' && $revisionYear <= (int) now()->year) {
                    throw ValidationException::withMessages([
                        'credit_year' => ['Next-year policy revisions must target a future credit year.'],
                    ]);
                }

                // Freeze the old live policy as the current-year baseline
                // before changing the mutable policy row. This prevents a
                // next-year edit from changing current-year resolution.
                app(LeaveCreditReconciliationService::class)->ensurePolicyRevision(
                    $locked,
                    (int) now()->year,
                    $actorUserId,
                    'baseline',
                    null,
                    'Current-year baseline before policy revision.',
                );
            }
            if (($isCurrentDefault || $hasAssignment) && $materialChange && ! $revisionSchema) {
                throw ValidationException::withMessages([
                    'accrual_method' => ['Clear or change the current policy references before changing entitlement authority.'],
                ]);
            }

            $locked->fill($data);
            $locked->updated_by = $actorUserId;
            $locked->save();

            if ($materialChange && $revisionSchema) {
                $targetYear = $revisionScope === 'current_year' ? (int) now()->year : $revisionYear;
                app(LeaveCreditReconciliationService::class)->applyPolicyRevision(
                    $locked->fresh(),
                    $targetYear,
                    $actorUserId,
                    (string) $revisionScope,
                    $revisionReason,
                    null,
                    true,
                );
            }

            return $locked->fresh();
        }, 3);
    }

    public function setCompanyDefault(LeaveCreditPolicy $policy, int $actorUserId): LeaveCreditPolicySetting
    {
        return DB::transaction(function () use ($policy, $actorUserId): LeaveCreditPolicySetting {
            $lockedPolicy = LeaveCreditPolicy::query()
                ->whereKey($policy->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPolicy->is_active) {
                throw ValidationException::withMessages([
                    'default_policy_id' => ['Only active policies may be selected as the company default.'],
                ]);
            }

            if (! in_array($lockedPolicy->accrual_method, [
                LeaveCreditPolicy::ACCRUAL_MONTHLY,
                LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
            ], true)) {
                throw ValidationException::withMessages([
                    'default_policy_id' => ['Only supported Monthly or Annual Upfront policies may be selected as the company default.'],
                ]);
            }

            $setting = DB::table('leave_credit_policy_settings')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();
            $now = now();

            if ($setting === null) {
                DB::table('leave_credit_policy_settings')->insert([
                    'id' => 1,
                    'default_policy_id' => $lockedPolicy->getKey(),
                    'updated_by' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('leave_credit_policy_settings')
                    ->where('id', 1)
                    ->update([
                        'default_policy_id' => $lockedPolicy->getKey(),
                        'updated_by' => $actorUserId,
                        'updated_at' => $now,
                    ]);
            }

            return LeaveCreditPolicySetting::query()->findOrFail(1);
        });
    }

    public function clearCompanyDefault(int $actorUserId): bool
    {
        return DB::transaction(function () use ($actorUserId): bool {
            $setting = DB::table('leave_credit_policy_settings')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if ($setting === null) {
                return false;
            }

            DB::table('leave_credit_policy_settings')
                ->where('id', 1)
                ->update([
                    'default_policy_id' => null,
                    'updated_by' => $actorUserId,
                    'updated_at' => now(),
                ]);

            return true;
        });
    }

    public function defaultPolicyId(): ?int
    {
        $id = DB::table('leave_credit_policy_settings')
            ->where('id', 1)
            ->value('default_policy_id');

        return $id === null ? null : (int) $id;
    }

    public function carryoverMode(LeaveCreditPolicy $policy, string $bucket): string
    {
        $enabled = (bool) $policy->{$bucket.'_carryover_enabled'};
        $limit = $policy->{$bucket.'_carryover_limit'};

        if (! $enabled) {
            return self::CARRYOVER_DISABLED;
        }

        return $limit === null ? self::CARRYOVER_UNLIMITED : self::CARRYOVER_CAPPED;
    }

    /** @param array<string, mixed> $input */
    private function normalize(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        $category = (string) ($input['department_category'] ?? LeaveCreditPolicy::CATEGORY_BOTH);
        if ($name === '') {
            $errors['name'][] = 'The policy name is required.';
        }
        if (! in_array($category, [LeaveCreditPolicy::CATEGORY_BOTH, LeaveCreditPolicy::CATEGORY_ACADEMIC, LeaveCreditPolicy::CATEGORY_NON_ACADEMIC], true)) {
            $errors['department_category'][] = 'Choose Academic, Non-Academic, or Both.';
        }

        $accrualMethod = (string) ($input['accrual_method'] ?? '');
        $effectivityBasis = (string) ($input['effectivity_basis'] ?? '');
        $effectivityMonth = $input['effectivity_month'] ?? null;
        $effectivityMonth = $effectivityMonth === '' || $effectivityMonth === null
            ? null
            : (int) $effectivityMonth;
        $annualProration = $input['annual_proration_method'] ?? null;
        $annualProration = $annualProration === '' || $annualProration === null
            ? null
            : (string) $annualProration;

        if (! in_array($accrualMethod, [
            LeaveCreditPolicy::ACCRUAL_MONTHLY,
            LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
        ], true)) {
            $errors['accrual_method'][] = 'Select a supported accrual strategy.';
        }

        if (! in_array($effectivityBasis, [
            LeaveCreditPolicy::EFFECTIVITY_CALENDAR_YEAR,
            LeaveCreditPolicy::EFFECTIVITY_HIRE_MONTH,
            LeaveCreditPolicy::EFFECTIVITY_CONFIGURED_MONTH,
        ], true)) {
            $errors['effectivity_basis'][] = 'Select a supported effectivity basis.';
        }

        if ($accrualMethod === LeaveCreditPolicy::ACCRUAL_MONTHLY && $annualProration !== null) {
            $errors['annual_proration_method'][] = 'Monthly policies must not define an annual proration method.';
        }
        if ($accrualMethod === LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT
            && ! in_array($annualProration, [LeaveCreditPolicy::PRORATION_FULL_GRANT, LeaveCreditPolicy::PRORATION_REMAINING_MONTHS], true)) {
            $errors['annual_proration_method'][] = 'Annual Upfront policies require a supported proration method.';
        }
        if ($effectivityBasis === LeaveCreditPolicy::EFFECTIVITY_CONFIGURED_MONTH) {
            if ($effectivityMonth === null || $effectivityMonth < 1 || $effectivityMonth > 12) {
                $errors['effectivity_month'][] = 'Configured Month policies require a month from 1 to 12.';
            }
        } elseif ($effectivityMonth !== null) {
            $errors['effectivity_month'][] = 'Calendar Year and Hire Month policies must not define a configured month.';
        }

        foreach (['vl', 'sl', 'sil'] as $bucket) {
            $mode = (string) ($input[$bucket.'_carryover_mode'] ?? '');
            $limit = $input[$bucket.'_carryover_limit'] ?? null;
            $limit = $limit === '' ? null : $limit;

            if (! in_array($mode, [self::CARRYOVER_DISABLED, self::CARRYOVER_UNLIMITED, self::CARRYOVER_CAPPED], true)) {
                $errors[$bucket.'_carryover_mode'][] = 'Select Disabled, Unlimited, or Capped.';
            } elseif ($mode === self::CARRYOVER_CAPPED && $limit === null) {
                $errors[$bucket.'_carryover_limit'][] = 'A capped carryover requires a nonnegative limit.';
            } elseif ($mode !== self::CARRYOVER_CAPPED && $limit !== null) {
                $errors[$bucket.'_carryover_limit'][] = 'A carryover limit is only valid for Capped carryover.';
            }
        }

        $monetizationEnabled = $this->boolean($input['monetization_enabled'] ?? false);
        $cutoffMonth = $input['monetization_cutoff_month'] ?? null;
        $cutoffMonth = $cutoffMonth === '' || $cutoffMonth === null ? null : (int) $cutoffMonth;
        $cutoffDay = $input['monetization_cutoff_day'] ?? null;
        $cutoffDay = $cutoffDay === '' || $cutoffDay === null ? null : (int) $cutoffDay;
        $payrollCutoff = $input['monetization_payroll_cutoff'] ?? null;
        $payrollCutoff = $payrollCutoff === '' || $payrollCutoff === null ? null : (int) $payrollCutoff;
        if ($payrollCutoff === null && in_array($cutoffDay, [15, 30], true)) {
            $payrollCutoff = $cutoffDay === 15 ? 1 : 2;
        }
        if ($monetizationEnabled && $payrollCutoff === null && $cutoffDay !== null) {
            $legacyDateValid = $cutoffMonth !== null
                && $cutoffMonth >= 1
                && $cutoffMonth <= 12
                && $cutoffDay >= 1
                && $cutoffDay <= 31
                && ! ($cutoffMonth === 2 && $cutoffDay === 29)
                && checkdate($cutoffMonth, $cutoffDay, 2024);
            if (! $legacyDateValid) {
                $errors['monetization_cutoff_day'][] = 'Select a valid annual cutoff date; February 29 is not supported.';
            }
        }
        $eligible = [
            'vl' => $this->boolean($input['monetization_eligible_vl'] ?? false),
            'sl' => $this->boolean($input['monetization_eligible_sl'] ?? false),
            'sil' => $this->boolean($input['monetization_eligible_sil'] ?? false),
        ];
        $classification = $input['monetization_classification'] ?? null;
        $classification = $classification === '' || $classification === null ? null : (int) $classification;
        if ($monetizationEnabled) {
            if ($cutoffMonth === null || $cutoffMonth < 1 || $cutoffMonth > 12 || ! in_array($payrollCutoff, [1, 2], true)) {
                $errors['monetization_payroll_cutoff'][] = 'Enabled monetization requires an annual month and a canonical 15th or 30th payroll cutoff.';
            }
            if (! in_array(true, $eligible, true)) {
                $errors['monetization_eligible_vl'][] = 'Enable at least one eligible leave-credit bucket.';
            }
            if ($classification === null || ! LeaveMonetizationClassification::isValid($classification)) {
                $errors['monetization_classification'][] = 'Select one valid payroll classification.';
            }
        }

        $remainingValueEligible = [
            'vl' => $this->boolean($input['remaining_value_eligible_vl'] ?? true),
            'sl' => $this->boolean($input['remaining_value_eligible_sl'] ?? true),
            'sil' => $this->boolean($input['remaining_value_eligible_sil'] ?? true),
        ];
        $dtrConversionEnabled = $this->boolean($input['dtr_leave_credit_conversion_enabled'] ?? false);
        $dtrConversionBucket = $input['dtr_leave_credit_conversion_bucket'] ?? null;
        $dtrConversionBucket = $dtrConversionBucket === '' || $dtrConversionBucket === null
            ? null
            : strtolower((string) $dtrConversionBucket);
        $dtrEligible = [
            'vl' => $this->boolean($input['dtr_leave_credit_conversion_eligible_vl'] ?? false),
            'sl' => $this->boolean($input['dtr_leave_credit_conversion_eligible_sl'] ?? false),
            'sil' => $this->boolean($input['dtr_leave_credit_conversion_eligible_sil'] ?? false),
        ];
        if ($dtrConversionEnabled && ! in_array(true, $dtrEligible, true) && in_array($dtrConversionBucket, ['vl', 'sl', 'sil'], true)) {
            $dtrEligible[$dtrConversionBucket] = true;
        }
        if ($dtrConversionEnabled && ! in_array(true, $dtrEligible, true)) {
            $errors['dtr_leave_credit_conversion_eligible_vl'][] = 'Enabled DTR Leave Credit conversion requires at least one eligible bucket.';
        }
        if (! $dtrConversionEnabled) {
            $dtrConversionBucket = null;
            $dtrEligible = ['vl' => false, 'sl' => false, 'sil' => false];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $name,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'department_category' => $category,
            'accrual_method' => $accrualMethod,
            'vl_credit_amount' => $this->decimal($input['vl_credit_amount'] ?? null, 'vl_credit_amount'),
            'sl_credit_amount' => $this->decimal($input['sl_credit_amount'] ?? null, 'sl_credit_amount'),
            'sil_credit_amount' => $this->decimal($input['sil_credit_amount'] ?? null, 'sil_credit_amount'),
            'effectivity_basis' => $effectivityBasis,
            'effectivity_month' => $effectivityMonth,
            'annual_proration_method' => $annualProration,
            'vl_carryover_enabled' => ($input['vl_carryover_mode'] ?? null) !== self::CARRYOVER_DISABLED,
            'vl_carryover_limit' => $this->carryoverLimit($input, 'vl'),
            'sl_carryover_enabled' => ($input['sl_carryover_mode'] ?? null) !== self::CARRYOVER_DISABLED,
            'sl_carryover_limit' => $this->carryoverLimit($input, 'sl'),
            'sil_carryover_enabled' => ($input['sil_carryover_mode'] ?? null) !== self::CARRYOVER_DISABLED,
            'sil_carryover_limit' => $this->carryoverLimit($input, 'sil'),
            'monetization_enabled' => $monetizationEnabled,
            'monetization_cutoff_month' => $monetizationEnabled ? $cutoffMonth : null,
            'monetization_cutoff_day' => $monetizationEnabled ? ($payrollCutoff === 1 ? 15 : 30) : null,
            'monetization_payroll_cutoff' => $monetizationEnabled ? $payrollCutoff : null,
            'monetization_eligible_vl' => $monetizationEnabled && $eligible['vl'],
            'monetization_eligible_sl' => $monetizationEnabled && $eligible['sl'],
            'monetization_eligible_sil' => $monetizationEnabled && $eligible['sil'],
            'monetization_classification' => $monetizationEnabled ? $classification : null,
            'remaining_value_eligible_vl' => $remainingValueEligible['vl'],
            'remaining_value_eligible_sl' => $remainingValueEligible['sl'],
            'remaining_value_eligible_sil' => $remainingValueEligible['sil'],
            'dtr_leave_credit_conversion_enabled' => $dtrConversionEnabled,
            'dtr_leave_credit_conversion_bucket' => $dtrConversionBucket,
            'dtr_leave_credit_conversion_eligible_vl' => $dtrConversionEnabled && $dtrEligible['vl'],
            'dtr_leave_credit_conversion_eligible_sl' => $dtrConversionEnabled && $dtrEligible['sl'],
            'dtr_leave_credit_conversion_eligible_sil' => $dtrConversionEnabled && $dtrEligible['sil'],
            'is_active' => $this->boolean($input['is_active'] ?? false),
        ];
    }

    /** @param array<string, mixed> $data */
    private function withoutUnsupportedMonetizationFields(array $data): array
    {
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
        ] as $field) {
            if (! Schema::hasColumn('leave_credit_policies', $field)) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    /** @param array<string, mixed> $input */
    private function carryoverLimit(array $input, string $bucket): ?string
    {
        $mode = (string) ($input[$bucket.'_carryover_mode'] ?? '');
        if ($mode !== self::CARRYOVER_CAPPED) {
            return null;
        }

        return $this->decimal($input[$bucket.'_carryover_limit'] ?? null, $bucket.'_carryover_limit');
    }

    private function decimal(mixed $value, string $field): string
    {
        $normalized = trim((string) ($value ?? ''));
        if (preg_match('/^\d{1,8}(?:\.\d{1,3})?$/', $normalized) !== 1) {
            throw ValidationException::withMessages([
                $field => ['Enter a nonnegative amount with no more than 3 decimal places.'],
            ]);
        }

        [$integer, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ltrim($integer, '0') === ''
            ? '0.'.str_pad($fraction, 3, '0')
            : ltrim($integer, '0').'.'.str_pad($fraction, 3, '0');
    }

    private function boolean(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    /** @param array<string, mixed> $data */
    private function hasImmutableEntitlementChange(LeaveCreditPolicy $policy, array $data): bool
    {
        foreach ([
            'accrual_method',
            'vl_credit_amount',
            'sl_credit_amount',
            'sil_credit_amount',
            'effectivity_basis',
            'effectivity_month',
            'annual_proration_method',
            'vl_carryover_enabled',
            'vl_carryover_limit',
            'sl_carryover_enabled',
            'sl_carryover_limit',
            'sil_carryover_enabled',
            'sil_carryover_limit',
        ] as $field) {
            $old = $policy->{$field};
            $new = $data[$field] ?? null;
            if (in_array($field, ['vl_carryover_enabled', 'sl_carryover_enabled', 'sil_carryover_enabled'], true)) {
                if ((bool) $old !== (bool) $new) {
                    return true;
                }
                continue;
            }
            if ((string) ($old ?? '') !== (string) ($new ?? '')) {
                return true;
            }
        }

        return false;
    }

}
