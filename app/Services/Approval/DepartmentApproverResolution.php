<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\EmployeeModel;

final class DepartmentApproverResolution
{
    public function __construct(
        public readonly string $mode,
        public readonly string $reason,
        public readonly ?int $departmentId,
        public readonly ?EmployeeModel $approver,
        public readonly ?string $approverType,
        public readonly array $fallbackCandidates = [],
    ) {
    }

    public function isAutomatic(): bool
    {
        return in_array($this->mode, [DepartmentApproverResolver::MODE_AUTO_HEAD, DepartmentApproverResolver::MODE_AUTO_SUBSTITUTE], true);
    }

    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'reason' => $this->reason,
            'department_id' => $this->departmentId,
            'automatic_approver' => $this->approver ? [
                'employee_id' => (int) $this->approver->id,
                'name' => $this->approver->full_name,
                'employee_number' => $this->approver->ecode,
                'type' => $this->approverType,
            ] : null,
            'fallback_candidates' => array_values(array_map(static fn (EmployeeModel $employee) => [
                'employee_id' => (int) $employee->id,
                'name' => $employee->full_name,
                'employee_number' => $employee->ecode,
                'position' => $employee->position?->title ?? $employee->designation,
            ], $this->fallbackCandidates)),
        ];
    }
}
