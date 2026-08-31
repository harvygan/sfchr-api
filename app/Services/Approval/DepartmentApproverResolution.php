<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentApproverAssignment;
use App\Models\EmployeeModel;

final class DepartmentApproverResolution
{
    public function __construct(
        public readonly string $mode,
        public readonly string $reason,
        public readonly ?int $departmentId,
        public readonly ?EmployeeModel $approver,
        public readonly ?string $approverType,
        public readonly ?int $branchId = null,
        public readonly ?DepartmentApproverAssignment $assignment = null,
        public readonly array $skippedCandidates = [],
    ) {}

    public function isAutomatic(): bool { return $this->approver !== null; }

    public function toArray(): array
    {
        return [
            'mode' => $this->mode, 'reason' => $this->reason,
            'branch_id' => $this->branchId, 'department_id' => $this->departmentId,
            'assignment_id' => $this->assignment?->id,
            'automatic_approver' => $this->approver ? [
                'employee_id' => (int) $this->approver->id,
                'name' => $this->approver->full_name,
                'employee_number' => $this->approver->ecode,
                'position' => $this->approver->position?->title ?? $this->approver->designation,
                'type' => $this->approverType,
                'priority' => $this->assignment?->priority,
                'role_label' => $this->assignment?->role_label,
            ] : null,
            'skipped_candidates' => $this->skippedCandidates,
        ];
    }
}
