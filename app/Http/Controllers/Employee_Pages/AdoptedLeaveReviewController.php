<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentTimekeeperResolver;
use App\Services\Leave\AdoptedLeaveApprovalService;
use App\Services\Leave\AdoptedLeaveFormService;
use App\Services\Leave\AdoptedLeaveReviewerScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AdoptedLeaveReviewController extends Controller
{
    public function __construct(
        private readonly DepartmentApproverResolver $heads,
        private readonly DepartmentTimekeeperResolver $timekeepers,
        private readonly AdoptedLeaveApprovalService $approval,
        private readonly AdoptedLeaveReviewerScope $reviewerScope,
    ) {}

    public function queue(): JsonResponse
    {
        $actor = $this->assertReviewer();
        $rows = LeaveFilingSubmission::query()->with('leave.employee')->orderByDesc('id')->limit(300)->get()
            ->filter(fn ($submission): bool => $this->canReview($submission, $actor)
                || $this->reviewedBy($submission, $actor))
            ->map(function ($submission) use ($actor): array {
                return $this->row($submission) + ['can_act' => $this->canReview($submission, $actor)];
            })->values();
        return response()->json(['count' => $rows->where('can_act', true)->count(), 'requests' => $rows]);
    }

    public function show(LeaveFilingSubmission $submission): JsonResponse
    {
        $actor = $this->assertReviewer();
        abort_unless($this->canReview($submission, $actor) || $this->reviewedBy($submission, $actor), 403);
        return response()->json(['request' => $this->row($submission, true)
            + ['can_act' => $this->canReview($submission, $actor)]]);
    }

    public function act(Request $request, LeaveFilingSubmission $submission): JsonResponse
    {
        $this->assertReviewer();
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'action' => ['required', 'in:review,approve,reject'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $result = $this->approval->review($submission, (int) $data['version'], auth()->user(),
            $data['action'], $data['reason'] ?? null);
        return response()->json(['message' => $data['action'] === 'reject'
            ? 'Leave request rejected. Its pending reservation was released.'
            : 'Review recorded and the request moved to the next stage.', 'state' => $result->state]);
    }

    public function printForm(LeaveFilingSubmission $submission, AdoptedLeaveFormService $forms)
    {
        $actor = $this->assertReviewer();
        abort_unless($this->canReview($submission, $actor) || $this->reviewedBy($submission, $actor), 403);
        return view($forms->view($submission), $forms->data($submission));
    }

    private function assertReviewer(): EmployeeModel
    {
        $user = auth()->user();
        abort_unless($user?->hasValidEmployeeContext() && $this->heads->accountHasApprovalGroupPermission($user), 403);
        return EmployeeModel::query()->findOrFail((int) $user->employee_id);
    }

    private function canReview(LeaveFilingSubmission $submission, EmployeeModel $actor): bool
    {
        return $this->reviewerScope->canReview($submission, auth()->user());
    }

    private function reviewedBy(LeaveFilingSubmission $submission, EmployeeModel $actor): bool
    {
        return DB::table('leave_approval_actions')
            ->join('leave_approval_workflows', 'leave_approval_workflows.id', '=', 'leave_approval_actions.workflow_id')
            ->where('leave_approval_workflows.leavefile_id', $submission->leavefile_id)
            ->where('leave_approval_actions.actor_employee_id', $actor->id)->exists();
    }

    private function row(LeaveFilingSubmission $submission, bool $details = false): array
    {
        $submission->loadMissing('leave.employee.department', 'leave.employee.position', 'leave.employee.branchDetail');
        $workflow = LeaveApprovalWorkflow::query()->where('leavefile_id', $submission->leavefile_id)->first();
        $snapshot = $submission->snapshot;
        $row = [
            'id' => $submission->id, 'version' => $workflow?->version,
            'employee' => $submission->leave?->employee?->full_name,
            'employee_code' => $submission->leave?->employee?->ecode,
            'department' => $submission->leave?->employee?->department?->name,
            'designation' => $submission->leave?->employee?->displayPositionTitle(),
            'branch' => $submission->leave?->branchAtFiling?->name ?? $submission->leave?->employee?->branchDetail?->name,
            'leave_type' => $snapshot['type']['leave_type_name'] ?? null,
            'from' => $snapshot['from'] ?? null, 'to' => $snapshot['to'] ?? null,
            'days' => $snapshot['days'] ?? null, 'state' => $submission->state,
            'duration_type' => $snapshot['duration_type'] ?? null,
            'stage' => $workflow?->state, 'funding' => $submission->funding,
            'filing_date' => $submission->created_at?->format('Y-m-d'),
            'branch_id' => $workflow?->branch_id, 'department_id' => $workflow?->department_id,
        ];
        if ($details) {
            $row['reason'] = $snapshot['reason'] ?? null;
            $row['filing_requirements'] = $snapshot['filing_requirements'] ?? [];
            $row['approval_deadline'] = $snapshot['approval_deadline'] ?? null;
            $row['claimed_return_date'] = $snapshot['claimed_return_date'] ?? null;
            $row['emergency'] = $snapshot['emergency'] ?? false;
            $row['documents'] = DB::table('leave_filing_documents')->where('submission_id', $submission->id)
                ->get(['kind', 'created_at'])->all();
            $actions = $workflow?->actions()->orderBy('sequence')->get([
                'stage', 'action', 'actor_employee_id', 'actor_user_id', 'reason', 'acted_at',
            ]) ?? collect();
            $names = EmployeeModel::query()->whereIn('id', $actions->pluck('actor_employee_id')->unique())
                ->get()->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name]);
            $row['actions'] = $actions->map(fn ($action): array => [
                'stage' => $action->stage, 'action' => $action->action,
                'actor_name' => $names->get($action->actor_employee_id) ?? 'Account '.$action->actor_user_id,
                'reason' => $action->reason, 'acted_at' => $action->acted_at,
                'acted_at_display' => $action->acted_at?->timezone(config('app.timezone'))->format('F j, Y g:i A'),
            ])->all();
        }
        return $row;
    }
}
