<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Exceptions\InvalidLeaveCreditPolicyAssignment;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveCreditPolicyResolver
{
    /** @return array{source: string, policy: ?LeaveCreditPolicy, assignment: ?EmployeeLeaveCreditPolicyAssignment} */
    public function resolve(EmployeeModel|int $employee, int $targetYear): array
    {
        $employeeModel = $employee instanceof EmployeeModel ? $employee : EmployeeModel::query()->findOrFail($employee);
        $employeeId = (int) $employeeModel->getKey();
        $assignment = EmployeeLeaveCreditPolicyAssignment::query()
            ->with('policy')
            ->where('employee_id', $employeeId)
            ->first();

        $setting = LeaveCreditPolicySetting::query()->with('defaultPolicy')->find(1);

        return $this->resolveLoaded($assignment, $setting, $targetYear, $employeeModel);
    }

    /**
     * Resolve an already-loaded state. P5 uses this after acquiring its locks so
     * the canonical hierarchy is not duplicated in the initialization service.
     *
     * @return array{source: string, policy: ?LeaveCreditPolicy, assignment: ?EmployeeLeaveCreditPolicyAssignment}
     */
    public function resolveLoaded(
        ?EmployeeLeaveCreditPolicyAssignment $assignment,
        ?LeaveCreditPolicySetting $setting,
        int $targetYear,
        ?EmployeeModel $employee = null
    ): array {
        if ($assignment !== null && $targetYear >= $assignment->effective_from_year) {
            $this->assertOperationalPolicy($assignment->policy, 'employee override');

            return ['source' => 'employee_override', 'policy' => $this->policyForYear($assignment->policy, $targetYear), 'assignment' => $assignment];
        }

        if ($employee !== null && $categoryPolicy = $this->categoryPolicy($employee)) {
            $this->assertOperationalPolicy($categoryPolicy, 'department category');
            return ['source' => 'department_category', 'policy' => $this->policyForYear($categoryPolicy, $targetYear), 'assignment' => $assignment];
        }

        if ($setting?->default_policy_id !== null) {
            $this->assertOperationalPolicy($setting->defaultPolicy, 'company default');

            if ($employee !== null && ! $this->appliesTo($setting->defaultPolicy, $employee)) {
                return ['source' => 'none', 'policy' => null, 'assignment' => $assignment];
            }

            return ['source' => 'company_default', 'policy' => $this->policyForYear($setting->defaultPolicy, $targetYear), 'assignment' => $assignment];
        }

        return ['source' => 'none', 'policy' => null, 'assignment' => $assignment];
    }

    public function categoryPolicyId(EmployeeModel $employee): ?int
    {
        return $this->categoryPolicy($employee)?->id;
    }

    public function appliesTo(LeaveCreditPolicy $policy, EmployeeModel $employee): bool
    {
        $category = (string) ($employee->department?->category ?? '');
        $applicability = (string) ($policy->department_category ?: LeaveCreditPolicy::CATEGORY_BOTH);

        return $applicability === LeaveCreditPolicy::CATEGORY_BOTH || $applicability === $category;
    }

    private function categoryPolicy(EmployeeModel $employee): ?LeaveCreditPolicy
    {
        $category = (string) ($employee->department?->category ?? '');
        if (! in_array($category, [LeaveCreditPolicy::CATEGORY_ACADEMIC, LeaveCreditPolicy::CATEGORY_NON_ACADEMIC], true)
            || ! Schema::hasColumn('leave_credit_policies', 'department_category')) {
            return null;
        }

        $policies = LeaveCreditPolicy::query()->where('department_category', $category)
            ->where('is_active', true)->orderBy('id')->limit(2)->get();
        if ($policies->count() > 1) {
            throw new InvalidLeaveCreditPolicyAssignment("More than one active {$category} leave-credit policy exists. Deactivate the extra policy before initialization.");
        }

        return $policies->first();
    }

    private function assertOperationalPolicy(?LeaveCreditPolicy $policy, string $source): void
    {
        if ($policy === null) {
            throw new InvalidLeaveCreditPolicyAssignment("The configured {$source} references a missing leave-credit policy.");
        }

        if (! $policy->is_active) {
            throw new InvalidLeaveCreditPolicyAssignment("The configured {$source} references an inactive leave-credit policy.");
        }

        if (! in_array($policy->accrual_method, [
            LeaveCreditPolicy::ACCRUAL_MONTHLY,
            LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
        ], true)) {
            throw new InvalidLeaveCreditPolicyAssignment("The configured {$source} uses a leave-credit strategy that is not operationally enabled.");
        }
    }

    private function policyForYear(?LeaveCreditPolicy $policy, int $targetYear): ?LeaveCreditPolicy
    {
        if ($policy === null || ! Schema::hasTable('leave_credit_policy_revisions')) {
            return $policy;
        }

        $revision = DB::table('leave_credit_policy_revisions')
            ->where('policy_id', $policy->getKey())
            ->where('credit_year', $targetYear)
            ->orderByDesc('revision_no')
            ->first();
        if ($revision === null) {
            return $policy;
        }

        $payload = is_string($revision->payload) ? json_decode($revision->payload, true) : $revision->payload;
        if (! is_array($payload)) {
            return $policy;
        }

        $effective = clone $policy;
        $effective->setRawAttributes(array_replace($policy->getAttributes(), $payload), true);
        return $effective;
    }
}
