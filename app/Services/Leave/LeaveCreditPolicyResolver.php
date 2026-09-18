<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Exceptions\InvalidLeaveCreditPolicyAssignment;
use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;

final class LeaveCreditPolicyResolver
{
    /** @return array{source: string, policy: ?LeaveCreditPolicy, assignment: ?EmployeeLeaveCreditPolicyAssignment} */
    public function resolve(EmployeeModel|int $employee, int $targetYear): array
    {
        $employeeId = $employee instanceof EmployeeModel ? (int) $employee->getKey() : $employee;
        $assignment = EmployeeLeaveCreditPolicyAssignment::query()
            ->with('policy')
            ->where('employee_id', $employeeId)
            ->first();

        $setting = LeaveCreditPolicySetting::query()->with('defaultPolicy')->find(1);

        return $this->resolveLoaded($assignment, $setting, $targetYear);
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
        int $targetYear
    ): array {
        if ($assignment !== null && $targetYear >= $assignment->effective_from_year) {
            $this->assertOperationalPolicy($assignment->policy, 'employee override');

            return ['source' => 'employee_override', 'policy' => $assignment->policy, 'assignment' => $assignment];
        }

        if ($setting?->default_policy_id !== null) {
            $this->assertOperationalPolicy($setting->defaultPolicy, 'company default');

            return ['source' => 'company_default', 'policy' => $setting->defaultPolicy, 'assignment' => $assignment];
        }

        return ['source' => 'none', 'policy' => null, 'assignment' => $assignment];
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
}
