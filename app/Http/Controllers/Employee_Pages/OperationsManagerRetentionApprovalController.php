<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Services\OperationsManagerRetentionApprovalService;
use App\Services\RetentionStopService;
use App\Services\RetentionScheduleCalculator;
use App\Services\Approval\DepartmentApproverResolver;
use App\Models\EmployeeRetentionStopRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperationsManagerRetentionApprovalController extends Controller
{
    public function __construct(
        private readonly OperationsManagerRetentionApprovalService $approvalService,
        private readonly RetentionStopService $stopService,
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:operations manager retention approvals view')->only(['index', 'list', 'show']);
        $this->middleware('permission:operations manager retention approvals approve')->only(['approve']);
        $this->middleware('permission:operations manager retention approvals reject')->only(['reject']);
        $this->middleware('permission:operations manager retention stop approvals view')->only(['stopList','stopShow']);
        $this->middleware('permission:operations manager retention stop approvals approve')->only(['stopApprove']);
        $this->middleware('permission:operations manager retention stop approvals reject')->only(['stopReject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.retention_requests.index');
    }

    public function list(Request $request): JsonResponse
    {
        $manager = $this->currentEmployee();
        $validated = $request->validate(['status' => ['nullable', 'string', 'max:30']]);

        // Keep the manager's handled requests visible when “All Status” is
        // selected. Approval changes operations_manager_status from pending
        // to approved, so filtering that column here hides the request right
        // after it has been approved.
        $baseQuery = $this->visibleRequestsQuery($manager);

        $rows = (clone $baseQuery)
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        $pendingCount = (clone $baseQuery)
            ->where('operations_manager_status', 'pending')
            ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
            ->count();

        return response()->json(['status' => true, 'data' => $rows, 'pending_count' => $pendingCount]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->payload($this->assignedRequest($this->currentEmployee(), $id, false), true),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $manager = $this->currentEmployee();
        $approved = $this->approvalService->approve(
            request: $this->assignedRequest($manager, $id),
            operationsManager: $manager,
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Employee retention request approved successfully.', 'data' => $this->payload($approved)]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $manager = $this->currentEmployee();
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);
        $rejected = $this->approvalService->reject(
            request: $this->assignedRequest($manager, $id),
            operationsManager: $manager,
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Employee retention request disapproved.', 'data' => $this->payload($rejected)]);
    }

    public function stopList(): JsonResponse
    {
        $manager = $this->currentEmployee();
        $rows = $this->visibleStopRequestsQuery($manager)
            ->with(['setting.retentionRequest','employee'])
            ->where('status', EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER)
            ->latest('id')
            ->get();
        return response()->json(['status'=>true,'data'=>$rows->map(fn($row)=>$this->stopPayload($row))->values(),'pending_count'=>$rows->count()]);
    }

    public function stopShow(int $id): JsonResponse
    {
        $manager = $this->currentEmployee();
        $row = $this->visibleStopRequestsQuery($manager)
            ->with(['setting.retentionRequest','employee'])
            ->whereKey($id)
            ->firstOrFail();
        return response()->json(['status'=>true,'data'=>$this->stopPayload($row)]);
    }

    public function stopApprove(int $id): JsonResponse
    {
        $manager = $this->currentEmployee();
        $row = $this->visibleStopRequestsQuery($manager)->whereKey($id)->firstOrFail();
        return response()->json(['status'=>true,'message'=>'Stop request approved for HR review.','data'=>$this->stopPayload($this->stopService->managerApprove($row,(int)$manager->id,Auth::id()))]);
    }

    public function stopReject(Request $request, int $id): JsonResponse
    {
        $manager = $this->currentEmployee();
        $validated=$request->validate(['rejection_reason'=>['required','string','max:2000']]);
        $row = $this->visibleStopRequestsQuery($manager)->whereKey($id)->firstOrFail();
        return response()->json(['status'=>true,'message'=>'Stop request disapproved.','data'=>$this->stopPayload($this->stopService->managerReject($row,(int)$manager->id,$validated['rejection_reason'],Auth::id()))]);
    }

    private function visibleStopRequestsQuery(EmployeeModel $approver)
    {
        return EmployeeRetentionStopRequest::query()->where(function ($scope) use ($approver): void {
            $scope->where('operations_manager_employee_id', (int) $approver->id)
                ->orWhereHas('retentionRequest', fn ($request) => $this->departmentApproverResolver->constrainForApprover(
                    $request,
                    $approver,
                    'department_approver_employee_id',
                    'retention'
                ));
        });
    }

    private function stopPayload(EmployeeRetentionStopRequest $row): array
    {
        return ['id'=>(int)$row->id,'reference_no'=>$row->reference_no,'employee'=>$row->employee?->full_name,'retention_reference'=>$row->setting?->retentionRequest?->reference_no,'deduction_amount'=>(float)($row->setting?->deduction_amount ?? 0),'frequency'=>$row->setting?->deduction_frequency,'stop_reason'=>$row->stop_reason,'status'=>$row->status,'requested_at'=>optional($row->created_at)->format('Y-m-d H:i:s')];
    }

    private function assignedRequest(EmployeeModel $manager, int $id, bool $pendingOnly = true): EmployeeRetentionRequest
    {
        return $this->visibleRequestsQuery($manager)
            ->with(['periodSelections', 'approvedSetting.periodSelections', 'departmentApprover', 'operationsManager', 'requestedBy'])
            ->when($pendingOnly, fn ($query) => $query->where('operations_manager_status', 'pending'))
            ->whereKey($id)
            ->firstOrFail();
    }

    private function visibleRequestsQuery(EmployeeModel $approver)
    {
        return EmployeeRetentionRequest::query()->where(function ($scope) use ($approver): void {
            $this->departmentApproverResolver->constrainForApprover(
                $scope,
                $approver,
                'department_approver_employee_id',
                'retention'
            )->orWhere('operations_manager_employee_id', (int) $approver->id);
        });
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'employee_name' => $request->employee_name_snapshot,
            'deduction_amount' => (float) $request->deduction_amount,
            'deduction_percentage' => $request->deduction_percentage,
            'deduction_method' => $request->deduction_method,
            'deduction_display' => $request->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE
                ? rtrim(rtrim(number_format((float) $request->deduction_percentage, 4, '.', ''), '0'), '.').' %'
                : number_format((float) $request->deduction_amount, 2, '.', ''),
            'retention_type' => $request->retention_type,
            'deduction_start_date' => optional($request->deduction_start_date)->format('Y-m-d'),
            'deduction_start_label' => $this->cutoffLabel($request->start_year, $request->start_month, $request->start_pay_period, $request->payroll_coverage_type ?: ($request->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')),
            'deduction_frequency' => $request->deduction_frequency,
            'operations_manager_status' => $request->operations_manager_status,
            'deduction_end_date' => optional($request->deduction_end_date)->format('Y-m-d'),
            'deduction_end_label' => $this->cutoffLabel($request->end_year, $request->end_month, $request->end_pay_period, $request->payroll_coverage_type ?: ($request->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')),
            'status' => $request->status,
            'request_origin' => $request->request_origin,
            'filed_by' => $request->request_origin === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED
                ? ($this->userName($request->requestedBy) ?: 'HR / Admin')
                : ($request->employee_name_snapshot ?: 'Employee'),
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'can_approve' => $request->status === EmployeeRetentionRequest::STATUS_PENDING && $request->operations_manager_status === 'pending',
            'can_reject' => $request->status === EmployeeRetentionRequest::STATUS_PENDING && $request->operations_manager_status === 'pending',
        ];

        if ($withDetails) {
            $payload['position'] = EmployeeModel::displayPositionValue($request->position_snapshot);
            $payload['department'] = $request->department_snapshot;
            $payload['purpose'] = $request->purpose;
            $payload['rejection_reason'] = $request->operations_manager_rejection_reason;
            $payload['department_approver_name'] = $request->departmentApprover?->full_name
                ?? $request->operationsManager?->full_name
                ?? '';

            $coverageType = $request->payroll_coverage_type
                ?: ($request->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff');
            $selections = $request->approvedSetting?->periodSelections?->isNotEmpty()
                ? $request->approvedSetting->periodSelections
                : ($request->relationLoaded('periodSelections') ? $request->periodSelections : collect());
            $selectedLabels = $this->scheduleCalculator->selectedPeriodLabels(
                $selections,
                $coverageType,
                $request->deduction_frequency
            );
            $selectedDisplay = $coverageType === 'weekly'
                ? implode(', ', $selectedLabels)
                : (count($selectedLabels) > 1 ? '15th & 30th of the Month' : ($selectedLabels[0] ?? ''));

            $payload['coverage_type'] = $coverageType;
            $payload['coverage_label'] = $this->scheduleCalculator->coverageLabel($coverageType);
            $payload['deduction_frequency_label'] = $this->scheduleCalculator->label($request->deduction_frequency);
            $payload['selected_period_labels'] = $selectedLabels;
            $payload['deduction_weeks'] = $coverageType === 'weekly' ? $selectedDisplay : '';
            $payload['deduction_period_label'] = $coverageType === 'weekly' ? '' : $selectedDisplay;
        }

        return $payload;
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period, string $coverageType = 'cutoff'): string
    {
        if (!$year || !$month || !$period) {
            return '';
        }

        return $coverageType === 'weekly'
            ? (new \App\ValueObjects\WeeklyPayrollPeriod((int) $year, (int) $month, max(1, (int) $period - 3)))->label()
            : (in_array((int) $period, [1, 2], true)
                ? (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label()
                : '');
    }

    private function userName($user): string
    {
        return trim((string) ($user?->fullname ?? $user?->name ?? $user?->username ?? ''));
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id) && ($employee = EmployeeModel::query()->find($user->employee_id))) {
            return $employee;
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null]) as $accountName) {
            if ($employee = EmployeeModel::query()->where('accname', $accountName)->first()) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
