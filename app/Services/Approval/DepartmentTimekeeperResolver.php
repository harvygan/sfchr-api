<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentTimekeeperAssignment;
use App\Models\EmployeeModel;
use Illuminate\Validation\ValidationException;

final class DepartmentTimekeeperResolver
{
    public function __construct(private readonly DepartmentApproverResolver $heads) {}

    public function resolve(EmployeeModel $filer, string $date): array
    {
        $filer = EmployeeModel::query()->findOrFail((int) $filer->id);
        $branch = (int) $filer->branch;
        $department = (int) $filer->dept;
        $rows = DepartmentTimekeeperAssignment::query()->with('employee')
            ->where('branch_id', $branch)->where('department_id', $department)
            ->effectiveAt($date)->orderBy('priority')->orderBy('id')->get();
        if (! $rows->contains(fn ($row) => (int) $row->priority === 1)) return ['status' => 'missing_primary', 'assignment' => null, 'employee' => null];
        foreach ($rows as $row) {
            $employee = $row->employee;
            if (! $employee || (int) $employee->id === (int) $filer->id || ! $this->isEligibleForReview($row, $date)) continue;
            return ['status' => (int) $row->priority === 1 ? 'primary' : 'backup', 'assignment' => $row, 'employee' => $employee];
        }
        return ['status' => 'no_eligible_timekeeper', 'assignment' => null, 'employee' => null];
    }

    public function isEligibleForReview(DepartmentTimekeeperAssignment $assignment, string $date): bool
    {
        $employee = $assignment->employee;
        if (! $employee || (int) $employee->emrem !== 1 || $employee->inactive_date !== null) return false;
        if (! $this->heads->hasApprovalGroupPermission($employee)) return false;
        return ! $this->heads->isOnApprovedLeave($employee, \Carbon\Carbon::parse($date), \Carbon\Carbon::parse($date));
    }

    public function resolveOrFail(EmployeeModel $filer, string $date): array
    {
        $result = $this->resolve($filer, $date);
        if (! $result['employee']) throw ValidationException::withMessages(['timekeeper' => 'No Department Timekeeper is available for this department. Complete Approver Setup before processing leave requests that require Timekeeper review.']);
        return $result;
    }
}
