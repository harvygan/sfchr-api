<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentApproverAssignment;
use App\Models\DepartmentTimekeeperAssignment;
use App\Models\EmployeeModel;
use App\Models\LeaveApprovalAction;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeaveFile;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Validates and records the assigned department review stages. */
final class LeaveApprovalWorkflowService
{
    public function __construct(
        private readonly LeaveApprovalStageRules $rules,
        private readonly DepartmentApproverResolver $approvers,
        private readonly DepartmentTimekeeperResolver $timekeepers,
    ) {}

    public function initialize(LeaveFile $leave, array $typeSnapshot, ?int $timekeeperAssignmentId, ?int $headAssignmentId): LeaveApprovalWorkflow
    {
        return DB::transaction(function () use ($leave, $typeSnapshot, $timekeeperAssignmentId, $headAssignmentId): LeaveApprovalWorkflow {
            $lockedLeave = LeaveFile::query()->lockForUpdate()->findOrFail($leave->id);
            if (LeaveApprovalWorkflow::query()->where('leavefile_id', $lockedLeave->id)->exists()) throw new \DomainException('The leave approval workflow is already initialized.');
            $profile = $typeSnapshot['rules']['approval_profile'] ?? '';
            $state = $this->rules->initial($profile);
            $filer = EmployeeModel::query()->findOrFail((int) $lockedLeave->emid);
            $filingDate = $lockedLeave->filingdate->toDateString();
            $branch = (int) ($lockedLeave->branch_id_at_filing ?: $filer->branch);
            $department = (int) $filer->dept;
            if ($profile === LeaveApprovalStageRules::TIMEKEEPER_HEAD_HR) {
                $assignment = DepartmentTimekeeperAssignment::query()->find($timekeeperAssignmentId);
                if (! $assignment || (int) $assignment->branch_id !== $branch || (int) $assignment->department_id !== $department
                    || $assignment->deactivated_at || $assignment->effective_from->toDateString() > $filingDate
                    || ($assignment->effective_to && $assignment->effective_to->toDateString() < $filingDate)) {
                    $this->fail('timekeeper', 'Assign an effective Department Timekeeper before preparing this workflow.');
                }
                $assignment->loadMissing('employee.userAccounts.roles.permissions', 'employee.userAccounts.permissions');
                if (! $this->timekeepers->isEligibleForReview($assignment, $filingDate)) {
                    $this->fail('timekeeper', 'The assigned Timekeeper is not eligible to review on the filing date.');
                }
            }
            $head = DepartmentApproverAssignment::query()->find($headAssignmentId);
            if (! $head || (int) $head->branch_id !== $branch || (int) $head->department_id !== $department
                || $head->deactivated_at || $head->effective_from->toDateString() > $filingDate
                || ($head->effective_to && $head->effective_to->toDateString() < $filingDate)) {
                $this->fail('department_head', 'Assign an effective Department Head approver before preparing this workflow.');
            }
            $head->loadMissing('approver.userAccounts.roles.permissions', 'approver.userAccounts.permissions');
            if (! $head->approver || ! $this->approvers->hasApprovalGroupPermission($head->approver)) {
                $this->fail('department_head', 'The assigned Department Head is no longer eligible to review.');
            }
            return LeaveApprovalWorkflow::query()->create([
                'leavefile_id' => $lockedLeave->id, 'profile' => $profile,
                'leave_type_revision_id' => $typeSnapshot['revision_id'] ?? null,
                'branch_id' => $branch, 'department_id' => $department,
                'timekeeper_assignment_id' => $profile === LeaveApprovalStageRules::TIMEKEEPER_HEAD_HR ? $timekeeperAssignmentId : null,
                'head_assignment_id' => $headAssignmentId,
                'state' => $state, 'version' => 1,
            ]);
        });
    }

    public function act(LeaveApprovalWorkflow $workflow, string $action, int $expectedVersion, EmployeeModel $actor, UserModel $user, ?string $reason = null): LeaveApprovalWorkflow
    {
        return DB::transaction(function () use ($workflow, $action, $expectedVersion, $actor, $user, $reason): LeaveApprovalWorkflow {
            $locked = LeaveApprovalWorkflow::query()->lockForUpdate()->findOrFail($workflow->id);
            if ((int) $locked->version !== $expectedVersion) $this->fail('version', 'This approval changed. Reload before continuing.');
            if ($action === 'finalize') throw new \DomainException('Final approval must use the HR leave finalization action.');
            $stage = $this->rules->stage($locked->state);
            $next = $this->rules->next($locked->profile, $locked->state, $action);
            if ($stage === 'hr_final') throw new \DomainException('Final HR actions must use the HR leave review action.');
            if ($action === 'cancel') throw new \DomainException('Use the leave application cancellation action.');
            if ((int) $user->employee_id !== (int) $actor->id || (int) $actor->id === (int) LeaveFile::query()->whereKey($locked->leavefile_id)->value('emid')) $this->fail('actor', 'The applicant cannot review their own leave.');
            if (! $this->approvers->accountHasApprovalGroupPermission($user)) {
                $this->fail('actor', 'You do not have permission for this approval stage.');
            }
            $leave = LeaveFile::query()->findOrFail($locked->leavefile_id);
            $filer = EmployeeModel::query()->findOrFail((int) $leave->emid);
            if ((int) $filer->branch !== (int) $locked->branch_id
                || (int) $filer->dept !== (int) $locked->department_id)
                $this->fail('actor', 'The employee department changed. HR must review the assignment before approval continues.');
            $assignment = $stage === 'timekeeper'
                ? $this->timekeepers->resolve($filer, now()->toDateString())['assignment']
                : $this->approvers->resolve($filer, (string) $leave->modname, now())->assignment;
            $assignedEmployee = $stage === 'timekeeper' ? $assignment?->employee_id : $assignment?->approver_employee_id;
            if (! $assignment || (int) $assignedEmployee !== (int) $actor->id || (int) $assignment->branch_id !== (int) $locked->branch_id || (int) $assignment->department_id !== (int) $locked->department_id) {
                $this->fail('actor', 'This request is assigned to another reviewer.');
            }
            if ($stage === 'timekeeper') {
                $today = now()->toDateString();
                if ($assignment->deactivated_at || $assignment->effective_from->toDateString() > $today
                    || ($assignment->effective_to && $assignment->effective_to->toDateString() < $today)
                    || ! $this->timekeepers->isEligibleForReview($assignment->loadMissing('employee'), $today)) {
                    $this->fail('actor', 'This Timekeeper assignment is no longer eligible for review.');
                }
            }
            $previous = $locked->state;
            $locked->state = $next;
            $locked->version++;
            $locked->save();
            LeaveApprovalAction::query()->create([
                'workflow_id' => $locked->id, 'sequence' => $locked->version - 1,
                'stage' => $stage, 'action' => $action, 'from_state' => $previous, 'to_state' => $next,
                'actor_employee_id' => $actor->id, 'actor_user_id' => $user->id,
                'branch_id' => $locked->branch_id, 'department_id' => $locked->department_id,
                'assignment_id' => $assignment->id, 'reason' => $reason, 'acted_at' => now(),
            ]);
            return $locked->fresh(['actions']);
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
