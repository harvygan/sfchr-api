<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\ComBranch;
use App\Models\DepartmentApproverAssignment;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DepartmentApproverAssignmentService
{
    public function __construct(private readonly DepartmentApproverResolver $resolver) {}

    public function create(array $data, ?int $actorUserId): DepartmentApproverAssignment
    {
        return DB::transaction(function () use ($data, $actorUserId) {
            $this->lockScopes([[(int) $data['branch_id'], (int) $data['department_id']]]);
            $this->validateEmployee((int) $data['approver_employee_id']);
            $this->assertNoOverlap($data);
            return DepartmentApproverAssignment::create($data + ['created_by_user_id' => $actorUserId, 'updated_by_user_id' => $actorUserId]);
        });
    }

    public function updateScheduled(DepartmentApproverAssignment $assignment, array $data, ?int $actorUserId): DepartmentApproverAssignment
    {
        return DB::transaction(function () use ($assignment, $data, $actorUserId) {
            $this->lockScopes([
                [(int) $assignment->branch_id, (int) $assignment->department_id],
                [(int) $data['branch_id'], (int) $data['department_id']],
            ]);
            $assignment = DepartmentApproverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if (! $assignment->effective_from->isFuture()) {
                throw ValidationException::withMessages(['effective_from' => 'Current or historical assignments are immutable. End/deactivate this assignment and create a new one.']);
            }
            $this->validateEmployee((int) $data['approver_employee_id']);
            $this->assertNoOverlap($data, (int) $assignment->id);
            $assignment->update($data + ['updated_by_user_id' => $actorUserId]);
            return $assignment->fresh(['branch', 'department', 'approver.position']);
        });
    }

    public function end(DepartmentApproverAssignment $assignment, string $effectiveTo, ?int $actorUserId): DepartmentApproverAssignment
    {
        return DB::transaction(function () use ($assignment, $effectiveTo, $actorUserId) {
            $this->lockScopes([[(int) $assignment->branch_id, (int) $assignment->department_id]]);
            $assignment = DepartmentApproverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $end = Carbon::parse($effectiveTo)->startOfDay();
            if ($end->lt($assignment->effective_from)) {
                throw ValidationException::withMessages(['effective_to' => 'End date cannot precede the effective start date.']);
            }
            $this->assertNoOverlap([
                'branch_id' => (int) $assignment->branch_id,
                'department_id' => (int) $assignment->department_id,
                'approver_employee_id' => (int) $assignment->approver_employee_id,
                'priority' => (int) $assignment->priority,
                'effective_from' => $assignment->effective_from->toDateString(),
                'effective_to' => $end->toDateString(),
            ], (int) $assignment->id);
            $assignment->update(['effective_to' => $end->toDateString(), 'updated_by_user_id' => $actorUserId]);
            return $assignment->fresh(['branch', 'department', 'approver.position']);
        });
    }

    public function deactivate(DepartmentApproverAssignment $assignment, ?int $actorUserId): DepartmentApproverAssignment
    {
        return DB::transaction(function () use ($assignment, $actorUserId) {
            $this->lockScopes([[(int) $assignment->branch_id, (int) $assignment->department_id]]);
            $assignment = DepartmentApproverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $assignment->update(['deactivated_at' => now(), 'updated_by_user_id' => $actorUserId]);
            return $assignment->fresh(['branch', 'department', 'approver.position']);
        });
    }

    private function lockScopes(array $scopes): void
    {
        $scopes = collect($scopes)->map(fn (array $scope) => [(int) $scope[0], (int) $scope[1]])->unique(fn (array $scope) => $scope[0].':'.$scope[1])->sortBy(fn (array $scope) => sprintf('%010d:%010d', $scope[0], $scope[1]));
        foreach ($scopes as [$branchId, $departmentId]) {
            ComBranch::query()->lockForUpdate()->findOrFail($branchId);
            DepartmentModel::query()->lockForUpdate()->findOrFail($departmentId);
        }
    }

    private function validateEmployee(int $employeeId): void
    {
        $employee = EmployeeModel::query()->find($employeeId);
        if (! $employee || (int) $employee->emrem !== 1 || $employee->inactive_date !== null) {
            throw ValidationException::withMessages(['approver_employee_id' => 'Select an active employee.']);
        }
        if (! $this->resolver->hasApprovalMenuPermission($employee)) {
            throw ValidationException::withMessages(['approver_employee_id' => 'The employee must have the Approval menu permission before being assigned as a Department Approver.']);
        }
    }

    private function assertNoOverlap(array $data, ?int $exceptId = null): void
    {
        $query = DepartmentApproverAssignment::query()
            ->where('branch_id', (int) $data['branch_id'])->where('department_id', (int) $data['department_id'])
            ->whereNull('deactivated_at')
            ->whereDate('effective_from', '<=', ($data['effective_to'] ?? null) ?: '9999-12-31')
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId));

        if ((clone $query)->where('priority', (int) $data['priority'])->exists()) {
            throw ValidationException::withMessages(['priority' => 'That priority already has an overlapping assignment for this Branch and Department.']);
        }
        $sameApproverAssignments = (clone $query)
            ->where('approver_employee_id', (int) $data['approver_employee_id'])
            ->get(['priority']);
        if ($sameApproverAssignments->isNotEmpty()) {
            $newPriority = (int) $data['priority'];
            $isPrimaryAndBackupPair = $sameApproverAssignments->count() === 1
                && (($newPriority === 1 && (int) $sameApproverAssignments->first()->priority > 1)
                    || ($newPriority > 1 && (int) $sameApproverAssignments->first()->priority === 1));

            if (! $isPrimaryAndBackupPair) {
                throw ValidationException::withMessages(['approver_employee_id' => 'An employee may be assigned as both the Primary and one Backup Approver for the same Branch and Department.']);
            }
        }
    }
}
