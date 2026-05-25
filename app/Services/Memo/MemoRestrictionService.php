<?php

namespace App\Services\Memo;

use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\MemoDecision;

class MemoRestrictionService
{
    public function latestActionRequiredMemo(?int $employeeId): ?Memo
    {
        if (! $employeeId) {
            return null;
        }

        return Memo::query()
            ->with(['response', 'decision', 'assignedBy', 'offenseCategory', 'severityLevel'])
            ->where('employee_id', $employeeId)
            ->where(function ($query) {
                $query->whereDoesntHave('response')
                    ->orWhereHas('decision', fn ($decision) => $decision->where('decision_type', 'rejected'));
            })
            ->latest('assigned_at')
            ->latest('id')
            ->first();
    }

    public function activeSuspensionForEmployee(?int $employeeId): ?MemoDecision
    {
        if (! $employeeId) {
            return null;
        }

        return MemoDecision::query()
            ->with([
                'memo.employee',
                'memo.assignedBy',
                'response',
                'decidedBy',
            ])
            ->where('employee_id', $employeeId)
            ->where('decision_type', 'suspended')
            ->latest('decided_at')
            ->latest('id')
            ->first();
    }

    public function latestUnacknowledgedMemo(?int $employeeId): ?Memo
    {
        if (! $employeeId) {
            return null;
        }

        return Memo::query()
            ->with(['response', 'decision', 'assignedBy', 'offenseCategory', 'severityLevel'])
            ->where('employee_id', $employeeId)
            ->whereNull('acknowledged_at')
            ->whereDoesntHave('response')
            ->latest('assigned_at')
            ->latest('id')
            ->first();
    }

    public function employeeIsSuspended(?EmployeeModel $employee): bool
    {
        return (bool) $this->activeSuspensionForEmployee($employee?->id);
    }

    public function employeeHasPendingMemoResponse(?EmployeeModel $employee): bool
    {
        return (bool) $this->latestActionRequiredMemo($employee?->id);
    }

    public function employeeNeedsAttention(?EmployeeModel $employee): bool
    {
        if (! $employee) {
            return false;
        }

        return $this->employeeHasPendingMemoResponse($employee) || 
               (bool) $this->latestUnacknowledgedMemo($employee->id);
    }
}
