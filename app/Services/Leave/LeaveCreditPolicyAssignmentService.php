<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeLeaveCreditPolicyAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Models\LeaveCreditPolicySetting;
use App\Services\Leave\LeaveCreditReconciliationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeaveCreditPolicyAssignmentService
{
    public function assign(int $employeeId, int $policyId, int $effectiveFromYear, int $actorUserId): EmployeeLeaveCreditPolicyAssignment
    {
        $this->assertYear($effectiveFromYear);

        return DB::transaction(function () use ($employeeId, $policyId, $effectiveFromYear, $actorUserId): EmployeeLeaveCreditPolicyAssignment {
            $employee = EmployeeModel::query()->lockForUpdate()->find($employeeId);
            if ($employee === null) {
                throw ValidationException::withMessages(['employee_id' => ['Select an existing employee.']]);
            }
            $policy = $this->eligiblePolicyForUpdate($policyId);
            if ((int) $employee->emrem !== 1) {
                throw ValidationException::withMessages(['employee_id' => ['Only active employees may receive a new leave-credit policy override.']]);
            }

            if (EmployeeLeaveCreditPolicyAssignment::query()->where('employee_id', $employeeId)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['employee_id' => ['This employee already has an override. Edit the existing assignment instead.']]);
            }

            $assignment = EmployeeLeaveCreditPolicyAssignment::query()->create([
                'employee_id' => $employee->getKey(),
                'policy_id' => $policy->getKey(),
                'effective_from_year' => $effectiveFromYear,
                'assigned_by' => $actorUserId,
                'assigned_at' => now(),
            ])->fresh(['employee', 'policy', 'assigner']);
            if ($effectiveFromYear <= (int) now()->year && LeaveCreditReconciliationService::hasSchema()) {
                app(LeaveCreditReconciliationService::class)->applyAssignmentOverride(
                    $employee,
                    (int) now()->year,
                    $policy,
                    $actorUserId,
                    'Current-year employee policy override assigned.',
                );
            }
            $this->history($assignment, 'assign', $actorUserId);

            return $assignment;
        });
    }

    public function reassign(EmployeeLeaveCreditPolicyAssignment $assignment, int $policyId, int $effectiveFromYear, int $actorUserId): EmployeeLeaveCreditPolicyAssignment
    {
        $this->assertYear($effectiveFromYear);

        return DB::transaction(function () use ($assignment, $policyId, $effectiveFromYear, $actorUserId): EmployeeLeaveCreditPolicyAssignment {
            EmployeeModel::query()->whereKey($assignment->employee_id)->lockForUpdate()->firstOrFail();
            $locked = EmployeeLeaveCreditPolicyAssignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            $policy = $this->eligiblePolicyForUpdate($policyId);

            $locked->fill([
                'policy_id' => $policy->getKey(),
                'effective_from_year' => $effectiveFromYear,
                'assigned_by' => $actorUserId,
                'assigned_at' => now(),
            ])->save();

            $updated = $locked->fresh(['employee', 'policy', 'assigner']);
            if ($effectiveFromYear <= (int) now()->year && LeaveCreditReconciliationService::hasSchema()) {
                app(LeaveCreditReconciliationService::class)->applyAssignmentOverride(
                    $updated->employee,
                    (int) now()->year,
                    $policy,
                    $actorUserId,
                    'Current-year employee policy override reassigned.',
                );
            }
            $this->history($updated, 'reassign', $actorUserId);

            return $updated;
        });
    }

    public function clear(EmployeeLeaveCreditPolicyAssignment $assignment, int $actorUserId = 0): int
    {
        return DB::transaction(function () use ($assignment, $actorUserId): int {
            EmployeeModel::query()->whereKey($assignment->employee_id)->lockForUpdate()->firstOrFail();
            $locked = EmployeeLeaveCreditPolicyAssignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
            $employeeId = (int) $locked->employee_id;
            $employee = EmployeeModel::query()->whereKey($employeeId)->firstOrFail();
            $oldPolicyId = (int) $locked->policy_id;
            $oldEffectiveYear = (int) $locked->effective_from_year;
            $locked->delete();
            if ($oldEffectiveYear <= (int) now()->year && LeaveCreditReconciliationService::hasSchema()) {
                $defaultPolicyId = LeaveCreditPolicySetting::query()->whereKey(1)->value('default_policy_id');
                $defaultPolicy = $defaultPolicyId === null ? null : LeaveCreditPolicy::query()->whereKey($defaultPolicyId)->first();
                if ($defaultPolicy !== null) {
                    app(LeaveCreditReconciliationService::class)->applyAssignmentOverride(
                        $employee,
                        (int) now()->year,
                        $defaultPolicy,
                        0,
                        'Current-year employee policy override cleared; company default restored.',
                    );
                }
            }
            $this->history($locked, 'clear', $actorUserId, $oldPolicyId, $oldEffectiveYear);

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

    private function history(
        EmployeeLeaveCreditPolicyAssignment $assignment,
        string $action,
        int $actorUserId,
        ?int $policyId = null,
        ?int $effectiveFromYear = null,
    ): void {
        if (! Schema::hasTable('employee_leave_credit_policy_history')) {
            return;
        }
        $authority = LeaveCreditReconciliationService::hasSchema()
            ? app(LeaveCreditReconciliationService::class)->current((int) $assignment->employee_id, (int) now()->year)
            : null;
        DB::table('employee_leave_credit_policy_history')->insert([
            'assignment_id' => $assignment->id ?? null,
            'employee_id' => (int) $assignment->employee_id,
            'policy_id' => $policyId ?? ($assignment->policy_id ?? null),
            'effective_from_year' => $effectiveFromYear ?? (int) ($assignment->effective_from_year ?? now()->year),
            'action' => $action,
            'authority_revision_id' => $authority?->id,
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
