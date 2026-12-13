<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentTimekeeperResolver;

/** The approval queue and its existing navigation indicator share one authority check. */
final class AdoptedLeaveReviewerScope
{
    public function __construct(
        private readonly DepartmentApproverResolver $heads,
        private readonly DepartmentTimekeeperResolver $timekeepers,
    ) {}

    public function canReview(LeaveFilingSubmission $submission, UserModel $user): bool
    {
        return $this->assignmentIdFor($submission, $user) !== null;
    }

    public function assignmentIdFor(LeaveFilingSubmission $submission, UserModel $user): ?int
    {
        if (!$user->hasValidEmployeeContext() || !$this->heads->accountHasApprovalGroupPermission($user)
            || !in_array($submission->state, ['pending', 'provisional'], true)) return null;

        $actor = EmployeeModel::query()->find((int) $user->employee_id);
        $filer = EmployeeModel::query()->find((int) $submission->employee_id);
        $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id', $submission->leavefile_id)->first();
        if (!$actor || !$filer || !$workflow || (int) $actor->id === (int) $filer->id
            || (int) $workflow->branch_id !== (int) $filer->branch
            || (int) $workflow->department_id !== (int) $filer->dept) return null;

        if ($workflow->state === 'pending_timekeeper') {
            $assignment = $this->timekeepers->resolve($filer, now()->toDateString());
            return $assignment['assignment'] !== null
                && (int) ($assignment['employee']?->id ?? 0) === (int) $actor->id
                ? (int) $assignment['assignment']->id : null;
        }
        if ($workflow->state === 'pending_head') {
            $assignment = $this->heads->resolve($filer,
                (string) ($submission->snapshot['type']['leave_type_name'] ?? ''), now());
            return $assignment->assignment !== null
                && (int) ($assignment->approver?->id ?? 0) === (int) $actor->id
                ? (int) $assignment->assignment->id : null;
        }
        return null;
    }
}
