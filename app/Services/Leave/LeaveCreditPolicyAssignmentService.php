<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LeaveCreditPolicyAssignmentService
{
    public function assign(int $employeeId, int $policyId, int $effectiveFromYear, int $actorUserId): EmployeeLeaveCreditPolicyAssignment
    {
        $this->assertYear($effectiveFromYear);

        return DB::transaction(function () use ($employeeId, $policyId, $effectiveFromYear, $actorUserId): EmployeeLeaveCreditPolicyAssignment {
            $policy = $this->eligiblePolicyForUpdate($policyId);
            $employee = EmployeeModel::query()->lockForUpdate()->find($employeeId);
            if ($employee === null) {
                throw ValidationException::withMessages(['employee_id' => ['Select an existing employee.']]);
            }
            if ((int) $employee->emrem !== 1) {
                throw ValidationException::withMessages(['employee_id' => ['Only active employees may receive a new leave-credit policy override.']]);
            }

            if (EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', $employeeId)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['employee_id' => ['This employee already has an override. Edit the existing assignment instead.']]);
            }

            return EmployeeLeaveCreditPolicyAssignment::query()->create([
                'employee_id' => $employee->getKey(),
                'policy_id' => $policy->getKey(),
                'effective_from_year' => $effectiveFromYear,
                'assigned_by' => $actorUserId,
                'assigned_at' => now(),
            ])->fresh(['employee', 'policy', 'assigner']);
        });
    }

    public function reassign(EmployeeLeaveCreditPolicyAssignment $assignment, int $policyId, int $effectiveFromYear, int $actorUserId): EmployeeLeaveCreditPolicyAssignment
    {
        $this->assertYear($effectiveFromYear);

        return DB::transaction(function () use ($assignment, $policyId, $effectiveFromYear, $actorUserId): EmployeeLeaveCreditPolicyAssignment {
            $policy = $this->eligiblePolicyForUpdate($policyId);
            $locked = EmployeeLeaveCreditPolicyAssignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            EmployeeModel::query()->whereKey($locked->employee_id)->lockForUpdate()->firstOrFail();

            $locked->fill([
                'policy_id' => $policy->getKey(),
                'effective_from_year' => $effectiveFromYear,
                'assigned_by' => $actorUserId,
                'assigned_at' => now(),
            ])->save();

            return $locked->fresh(['employee', 'policy', 'assigner']);
        });
    }

    public function clear(EmployeeLeaveCreditPolicyAssignment $assignment): int
    {
        return DB::transaction(function () use ($assignment): int {
            $locked = EmployeeLeaveCreditPolicyAssignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            $employeeId = (int) $locked->employee_id;
            EmployeeModel::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
            $locked->delete();

            return $employeeId;
        });
    }

    private function eligiblePolicyForUpdate(int $policyId): LeaveCreditPolicy
    {
        $policy = LeaveCreditPolicy::query()->whereKey($policyId)->lockForUpdate()->first();
        if ($policy === null) {
            throw ValidationException::withMessages(['policy_id' => ['Select an existing leave-credit policy.']]);
        }
        if (! $policy->is_active || ! in_array($policy->accrual_method, [
            LeaveCreditPolicy::ACCRUAL_MONTHLY,
            LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT,
        ], true)) {
            throw ValidationException::withMessages(['policy_id' => ['Only active Monthly or Annual Upfront policies can be assigned as employee overrides.']]);
        }

        return $policy;
    }

    private function assertYear(int $year): void
    {
        if ($year < (int) now()->year || $year > 2100) {
            throw ValidationException::withMessages([
                'effective_from_year' => ['The effective year must be the current calendar year or a future year through 2100.'],
            ]);
        }
    }
}
