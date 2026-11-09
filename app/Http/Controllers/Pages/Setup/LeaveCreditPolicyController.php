<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\LeaveCreditPolicy;
use App\Services\Leave\LeaveCreditOperationalSettingsAmendmentService;
use App\Services\Leave\LeaveCreditPolicyManagementService;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Support\Leave\LeaveMonetizationClassification;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LeaveCreditPolicyController extends Controller
{
    public function __construct(
        private readonly LeaveCreditPolicyManagementService $management,
        private readonly LeaveCreditOperationalSettingsAmendmentService $operationalSettings,
        private readonly ActivityLogger $logger,
    ) {
        $this->middleware(['auth', 'backoffice.context']);
    }

    public function index()
    {
        $policies = LeaveCreditPolicy::query()->orderBy('name')->get();
        $defaultPolicyId = $this->management->defaultPolicyId();

        return view('pages.setup.leave_credit_policies.index', [
            'policies' => $policies->map(fn (LeaveCreditPolicy $policy): array => $this->present($policy, $defaultPolicyId))->values(),
            'defaultPolicyId' => $defaultPolicyId,
            'defaultPolicy' => $defaultPolicyId === null
                ? null
                : $policies->firstWhere('id', $defaultPolicyId),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $policy = $this->management->create($data, $this->actorId($request));
        $this->logger->write('leave_credit_policy', 'create', sprintf('Created leave-credit policy id=%d.', $policy->id), null, $this->actorId($request));

        return response()->json([
            'message' => 'Leave-credit policy created.',
            'data' => $this->present($policy->fresh(), $this->management->defaultPolicyId()),
        ], 201);
    }

    public function update(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $data = $this->validated($request, $policy);
        $updated = $this->management->update($policy, $data, $this->actorId($request));
        $this->logger->write('leave_credit_policy', 'update', sprintf('Updated leave-credit policy id=%d.', $updated->id), null, $this->actorId($request));

        return response()->json([
            'message' => 'Leave-credit policy updated.',
            'data' => $this->present($updated, $this->management->defaultPolicyId()),
        ]);
    }

    public function destroy(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $actorId = $this->actorId($request);
        $this->management->delete($policy, $actorId);
        $this->logger->write('leave_credit_policy', 'delete', sprintf('Deleted leave-credit policy id=%d.', $policy->id), null, $actorId);

        return response()->json([
            'message' => 'Leave-credit policy deleted.',
        ]);
    }

    public function previewRevision(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['current_year', 'next_year'])],
            'credit_year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        return response()->json([
            'message' => 'Leave-credit policy revision impact preview prepared.',
            'data' => app(LeaveCreditReconciliationService::class)->previewPolicyRevision(
                $policy,
                (int) $data['credit_year'],
                (string) $data['scope'],
            ),
        ]);
    }

    public function previewOperationalSettings(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $data = $request->validate([
            'credit_year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        return response()->json([
            'message' => 'Operational settings preview prepared.',
            'data' => $this->operationalSettings->preview($policy, (int) $data['credit_year']),
        ]);
    }

    public function applyOperationalSettings(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $data = $request->validate([
            'credit_year' => ['required', 'integer', 'between:2000,2100'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $result = $this->operationalSettings->apply(
            $policy,
            (int) $data['credit_year'],
            (string) $data['reason'],
            $this->actorId($request),
        );

        return response()->json([
            'message' => 'Operational settings amendment applied to eligible initialized snapshots.',
            'data' => $result,
        ]);
    }

    public function setDefault(Request $request, LeaveCreditPolicy $policy): JsonResponse
    {
        $setting = $this->management->setCompanyDefault($policy, $this->actorId($request));
        $this->logger->write('leave_credit_policy', 'set_default', sprintf('Set company default leave-credit policy id=%d.', $policy->id), null, $this->actorId($request));

        return response()->json([
            'message' => 'Company default policy saved.',
            'data' => ['default_policy_id' => $setting->default_policy_id],
        ]);
    }

    public function clearDefault(Request $request): JsonResponse
    {
        $cleared = $this->management->clearCompanyDefault($this->actorId($request));
        if ($cleared) {
            $this->logger->write('leave_credit_policy', 'clear_default', 'Cleared the company default leave-credit policy.', null, $this->actorId($request));
        }

        return response()->json([
            'message' => $cleared ? 'Company default policy cleared.' : 'No company default policy was configured.',
            'data' => ['default_policy_id' => null],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?LeaveCreditPolicy $policy = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('leave_credit_policies', 'name')->ignore($policy?->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'accrual_method' => ['required', Rule::in([
                LeaveCreditPolicy::ACCRUAL_MONTHLY,
                LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
            ])],
            'vl_credit_amount' => ['required', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            'sl_credit_amount' => ['required', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            'sil_credit_amount' => ['required', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            'effectivity_basis' => ['required', Rule::in([
                LeaveCreditPolicy::EFFECTIVITY_CALENDAR_YEAR,
                LeaveCreditPolicy::EFFECTIVITY_HIRE_MONTH,
                LeaveCreditPolicy::EFFECTIVITY_CONFIGURED_MONTH,
            ])],
            'effectivity_month' => ['nullable', 'integer', 'between:1,12'],
            'annual_proration_method' => ['nullable', Rule::in([
                LeaveCreditPolicy::PRORATION_FULL_GRANT,
                LeaveCreditPolicy::PRORATION_REMAINING_MONTHS,
            ])],
            'vl_carryover_mode' => ['required', Rule::in([
                LeaveCreditPolicyManagementService::CARRYOVER_DISABLED,
                LeaveCreditPolicyManagementService::CARRYOVER_UNLIMITED,
                LeaveCreditPolicyManagementService::CARRYOVER_CAPPED,
            ])],
            'vl_carryover_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            'sl_carryover_mode' => ['required', Rule::in([
                LeaveCreditPolicyManagementService::CARRYOVER_DISABLED,
                LeaveCreditPolicyManagementService::CARRYOVER_UNLIMITED,
                LeaveCreditPolicyManagementService::CARRYOVER_CAPPED,
            ])],
            'sl_carryover_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            'sil_carryover_mode' => ['required', Rule::in([
                LeaveCreditPolicyManagementService::CARRYOVER_DISABLED,
                LeaveCreditPolicyManagementService::CARRYOVER_UNLIMITED,
                LeaveCreditPolicyManagementService::CARRYOVER_CAPPED,
            ])],
            'sil_carryover_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999.999', 'decimal:0,3'],
            // Older callers predate monetization. The service treats an
            // omitted value as the disabled/default configuration while the
            // current UI still submits the explicit boolean.
            'monetization_enabled' => ['sometimes', 'boolean'],
            'monetization_cutoff_month' => ['nullable', 'integer', 'between:1,12'],
            'monetization_cutoff_day' => ['nullable', 'integer', 'between:1,31'],
            'monetization_payroll_cutoff' => ['nullable', Rule::in([1, 2])],
            'monetization_eligible_vl' => ['nullable', 'boolean'],
            'monetization_eligible_sl' => ['nullable', 'boolean'],
            'monetization_eligible_sil' => ['nullable', 'boolean'],
            'monetization_classification' => ['nullable', Rule::in(array_keys(LeaveMonetizationClassification::labels()))],
            'remaining_value_eligible_vl' => ['sometimes', 'boolean'],
            'remaining_value_eligible_sl' => ['sometimes', 'boolean'],
            'remaining_value_eligible_sil' => ['sometimes', 'boolean'],
            'dtr_leave_credit_conversion_enabled' => ['sometimes', 'boolean'],
            'dtr_leave_credit_conversion_bucket' => ['nullable', Rule::in(['vl', 'sl', 'sil'])],
            'dtr_leave_credit_conversion_eligible_vl' => ['sometimes', 'boolean'],
            'dtr_leave_credit_conversion_eligible_sl' => ['sometimes', 'boolean'],
            'dtr_leave_credit_conversion_eligible_sil' => ['sometimes', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'revision_scope' => ['nullable', Rule::in(['current_year', 'next_year'])],
            'credit_year' => ['nullable', 'integer', 'between:2000,2100'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(LeaveCreditPolicy $policy, ?int $defaultPolicyId): array
    {
        return [
            'id' => (int) $policy->id,
            'name' => $policy->name,
            'description' => $policy->description,
            'accrual_method' => $policy->accrual_method,
            'vl_credit_amount' => (string) $policy->vl_credit_amount,
            'sl_credit_amount' => (string) $policy->sl_credit_amount,
            'sil_credit_amount' => (string) $policy->sil_credit_amount,
            'effectivity_basis' => $policy->effectivity_basis,
            'effectivity_month' => $policy->effectivity_month,
            'annual_proration_method' => $policy->annual_proration_method,
            'vl_carryover_mode' => $this->management->carryoverMode($policy, 'vl'),
            'vl_carryover_limit' => $policy->vl_carryover_limit === null ? null : (string) $policy->vl_carryover_limit,
            'sl_carryover_mode' => $this->management->carryoverMode($policy, 'sl'),
            'sl_carryover_limit' => $policy->sl_carryover_limit === null ? null : (string) $policy->sl_carryover_limit,
            'sil_carryover_mode' => $this->management->carryoverMode($policy, 'sil'),
            'sil_carryover_limit' => $policy->sil_carryover_limit === null ? null : (string) $policy->sil_carryover_limit,
            'monetization_enabled' => (bool) $policy->monetization_enabled,
            'monetization_cutoff_month' => $policy->monetization_cutoff_month,
            'monetization_cutoff_day' => $policy->monetization_cutoff_day,
            'monetization_payroll_cutoff' => $policy->monetization_payroll_cutoff
                ?? (($policy->monetization_cutoff_day ?? null) === 15 ? 1 : (($policy->monetization_cutoff_day ?? null) === 30 ? 2 : null)),
            'monetization_eligible_vl' => (bool) $policy->monetization_eligible_vl,
            'monetization_eligible_sl' => (bool) $policy->monetization_eligible_sl,
            'monetization_eligible_sil' => (bool) $policy->monetization_eligible_sil,
            'monetization_classification' => $policy->monetization_classification,
            'monetization_classification_label' => LeaveMonetizationClassification::label($policy->monetization_classification === null ? null : (int) $policy->monetization_classification),
            'remaining_value_eligible_vl' => (bool) ($policy->remaining_value_eligible_vl ?? true),
            'remaining_value_eligible_sl' => (bool) ($policy->remaining_value_eligible_sl ?? true),
            'remaining_value_eligible_sil' => (bool) ($policy->remaining_value_eligible_sil ?? true),
            'dtr_leave_credit_conversion_enabled' => (bool) ($policy->dtr_leave_credit_conversion_enabled ?? false),
            'dtr_leave_credit_conversion_bucket' => $policy->dtr_leave_credit_conversion_bucket,
            'dtr_leave_credit_conversion_eligible_vl' => $this->dtrEligible($policy, 'vl'),
            'dtr_leave_credit_conversion_eligible_sl' => $this->dtrEligible($policy, 'sl'),
            'dtr_leave_credit_conversion_eligible_sil' => $this->dtrEligible($policy, 'sil'),
            'is_active' => (bool) $policy->is_active,
            'is_default' => $defaultPolicyId !== null && (int) $policy->id === $defaultPolicyId,
        ];
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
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
}
