<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentApproverAssignment;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Services\Approval\DepartmentApproverAssignmentService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentApproverReassignmentService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApproverSetupController extends Controller
{
    public function __construct(
        private readonly DepartmentApproverAssignmentService $assignments,
        private readonly DepartmentApproverResolver $resolver,
        private readonly DepartmentApproverReassignmentService $reassignments,
        private readonly ActivityLogger $logger,
    ) { $this->middleware('auth'); }

    public function index() { return view('pages.setup.approver_setup.index'); }

    public function data(): JsonResponse
    {
        $today = now()->toDateString();
        $assignments = DepartmentApproverAssignment::query()->with(['branch', 'department', 'approver.position'])->orderBy('branch_id')->orderBy('department_id')->orderBy('priority')->orderBy('effective_from')->get();
        return response()->json(['data' => [
            'assignments' => $assignments->map(fn ($item) => $this->present($item, $today)),
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'code', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'code', 'name']),
            'employees' => $this->resolver->departmentSetupCandidates()->map(fn ($employee) => ['id' => (int) $employee->id, 'name' => $employee->full_name, 'ecode' => $employee->ecode, 'position' => $employee->position?->title ?? $employee->designation]),
            'health' => $this->health($today),
            'pending_requests' => $this->reassignments->pendingRequests(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $assignment = $this->assignments->create($this->validated($request), $request->user()?->id);
        $this->log('create', $assignment, 'Created');
        return response()->json(['message' => 'Approver assignment created.', 'data' => $this->present($assignment->fresh(['branch', 'department', 'approver.position']), now()->toDateString())], 201);
    }

    public function update(Request $request, DepartmentApproverAssignment $assignment): JsonResponse
    {
        $assignment = $this->assignments->updateScheduled($assignment, $this->validated($request), $request->user()?->id);
        $this->log('update', $assignment, 'Updated scheduled');
        return response()->json(['message' => 'Scheduled assignment updated.', 'data' => $this->present($assignment, now()->toDateString())]);
    }

    public function end(Request $request, DepartmentApproverAssignment $assignment): JsonResponse
    {
        $data = $request->validate(['effective_to' => ['required', 'date']]);
        $assignment = $this->assignments->end($assignment, $data['effective_to'], $request->user()?->id);
        $this->log('end', $assignment, 'Ended');
        return response()->json(['message' => 'Assignment end date saved.', 'data' => $this->present($assignment, now()->toDateString())]);
    }

    public function deactivate(Request $request, DepartmentApproverAssignment $assignment): JsonResponse
    {
        $assignment = $this->assignments->deactivate($assignment, $request->user()?->id);
        $this->log('deactivate', $assignment, 'Deactivated');
        return response()->json(['message' => 'Assignment deactivated.', 'data' => $this->present($assignment, now()->toDateString())]);
    }

    public function reassign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workflow_type' => ['required', 'string'],
            'request_id' => ['required', 'integer', 'min:1'],
            'expected_current_approver_employee_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $audit = $this->reassignments->reassign(
            $data['workflow_type'],
            (int) $data['request_id'],
            (int) $data['expected_current_approver_employee_id'],
            $data['reason'],
            $request->user()?->id,
        );
        $this->logger->write('approver_setup', 'reassign', sprintf('Reassigned pending %s request id=%d from employee=%d to employee=%d. Reason: %s', $audit->workflow_type, $audit->request_id, $audit->previous_approver_employee_id, $audit->new_approver_employee_id, $audit->reason));
        return response()->json(['message' => 'Pending request reassigned to the next eligible configured Approver.', 'data' => $audit->load(['previousApprover', 'newApprover'])]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'branch_id' => ['required', 'integer', 'exists:combranch,id'],
            'department_id' => ['required', 'integer', 'exists:comoffice,id'],
            'approver_employee_id' => ['required', 'integer', 'exists:employee,id'],
            'priority' => ['required', 'integer', 'min:1', 'max:99'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
    }

    private function present(DepartmentApproverAssignment $item, string $today): array
    {
        $status = $item->deactivated_at ? 'deactivated' : ($item->effective_from->gt($today) ? 'scheduled' : ($item->effective_to && $item->effective_to->lt($today) ? 'expired' : 'current'));
        return ['id' => (int) $item->id, 'branch_id' => (int) $item->branch_id, 'branch' => $item->branch?->name, 'department_id' => (int) $item->department_id, 'department' => $item->department?->name, 'approver_employee_id' => (int) $item->approver_employee_id, 'approver' => $item->approver?->full_name, 'position' => $item->approver?->position?->title ?? $item->approver?->designation, 'priority' => (int) $item->priority, 'role_label' => $item->role_label, 'effective_from' => $item->effective_from?->toDateString(), 'effective_to' => $item->effective_to?->toDateString(), 'status' => $status];
    }

    private function health(string $today): array
    {
        $employeeScopes = EmployeeModel::query()->where('emrem', 1)->whereNotNull('branch')->whereNotNull('dept')
            ->selectRaw('branch, dept, COUNT(*) AS employee_count')->groupBy('branch', 'dept')->get();
        $branches = ComBranch::query()->whereIn('id', $employeeScopes->pluck('branch'))->pluck('name', 'id');
        $departments = DepartmentModel::query()->whereIn('id', $employeeScopes->pluck('dept'))->pluck('name', 'id');
        $scopeKeys = $employeeScopes->map(fn ($scope) => ((int) $scope->branch).':'.((int) $scope->dept));
        $assignmentsByScope = DepartmentApproverAssignment::query()
            ->with(['approver.userAccounts.roles.permissions', 'approver.userAccounts.permissions'])
            ->effectiveAt($today)->orderBy('priority')->orderBy('id')->get()
            ->filter(fn ($assignment) => $scopeKeys->contains(((int) $assignment->branch_id).':'.((int) $assignment->department_id)))
            ->groupBy(fn ($assignment) => ((int) $assignment->branch_id).':'.((int) $assignment->department_id));
        $approverIds = $assignmentsByScope->flatten()->pluck('approver_employee_id')->map(fn ($id) => (int) $id)->unique()->values();
        $unavailableToday = LeaveFile::query()->whereIn('emid', $approverIds)
            ->whereDate('dincfdate', '<=', $today)->whereDate('dinctdate', '>=', $today)
            ->where('apprec', 1)->where('hrrev', 1)
            ->whereHas('hrApprovalRecord', fn ($query) => $query->where('rem', 1))
            ->pluck('emid')->map(fn ($id) => (int) $id)->unique();
        $rows = $employeeScopes->map(function ($scope) use ($today, $branches, $departments, $assignmentsByScope, $unavailableToday) {
            $assignments = $assignmentsByScope->get(((int) $scope->branch).':'.((int) $scope->dept), collect());
            $primary = $assignments->firstWhere('priority', 1);
            $primaryIssue = null;
            if ($primary) {
                if (! $primary->approver || (int) $primary->approver->emrem !== 1 || $primary->approver->inactive_date !== null) $primaryIssue = 'Inactive/Missing employee';
                elseif (! $this->resolver->hasAllWorkflowPermissions($primary->approver)) $primaryIssue = 'Permission problem';
                elseif ($unavailableToday->contains((int) $primary->approver_employee_id)) $primaryIssue = 'On approved Leave today';
            }
            $eligibleBackups = $assignments->where('priority', '>', 1)->filter(fn ($assignment) => $assignment->approver && $this->resolver->hasAllWorkflowPermissions($assignment->approver) && ! $unavailableToday->contains((int) $assignment->approver_employee_id))->count();
            return ['branch_id' => (int) $scope->branch, 'department_id' => (int) $scope->dept, 'branch' => $branches[$scope->branch] ?? ('Branch '.$scope->branch), 'department' => $departments[$scope->dept] ?? ('Department '.$scope->dept), 'employee_count' => (int) $scope->employee_count, 'primary' => $primary?->approver?->full_name, 'backup_count' => $assignments->where('priority', '>', 1)->count(), 'eligible_backup_count' => $eligibleBackups, 'status' => ! $primary ? 'missing_primary' : ($primaryIssue ? 'primary_unavailable' : 'healthy'), 'issue' => $primaryIssue];
        })->values();
        return ['configured_scopes' => $rows->whereNotNull('primary')->count(), 'missing_primary_scopes' => $rows->where('status', 'missing_primary')->count(), 'primary_unavailable_scopes' => $rows->where('status', 'primary_unavailable')->count(), 'scopes' => $rows];
    }

    private function log(string $action, DepartmentApproverAssignment $assignment, string $verb): void
    {
        $this->logger->write('approver_setup', $action, sprintf('%s approver assignment id=%d scope=%d/%d employee=%d priority=%d.', $verb, $assignment->id, $assignment->branch_id, $assignment->department_id, $assignment->approver_employee_id, $assignment->priority));
    }
}
