<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Services\OperationsManagerRetentionApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperationsManagerRetentionApprovalController extends Controller
{
    public function __construct(
        private readonly OperationsManagerRetentionApprovalService $approvalService
    ) {
        $this->middleware('permission:operations manager retention approvals view')->only(['index', 'list', 'show']);
        $this->middleware('permission:operations manager retention approvals approve')->only(['approve']);
        $this->middleware('permission:operations manager retention approvals reject')->only(['reject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.retention_requests.index');
    }

    public function list(Request $request): JsonResponse
    {
        $manager = $this->currentEmployee();
        $validated = $request->validate(['status' => ['nullable', 'string', 'max:30']]);

        $rows = EmployeeRetentionRequest::query()
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->where('operations_manager_employee_id', (int) $manager->id)
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->payload($this->assignedRequest($this->currentEmployee(), $id), true),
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

        return response()->json(['status' => true, 'message' => 'Employee retention request rejected.', 'data' => $this->payload($rejected)]);
    }

    private function assignedRequest(EmployeeModel $manager, int $id): EmployeeRetentionRequest
    {
        return EmployeeRetentionRequest::query()
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->where('operations_manager_employee_id', (int) $manager->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'employee_name' => $request->employee_name_snapshot,
            'deduction_amount' => (float) $request->deduction_amount,
            'retention_type' => $request->retention_type,
            'deduction_start_date' => optional($request->deduction_start_date)->format('Y-m-d'),
            'deduction_end_date' => optional($request->deduction_end_date)->format('Y-m-d'),
            'status' => $request->status,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'can_approve' => $request->status === EmployeeRetentionRequest::STATUS_PENDING,
            'can_reject' => $request->status === EmployeeRetentionRequest::STATUS_PENDING,
        ];

        if ($withDetails) {
            $payload['position'] = $request->position_snapshot;
            $payload['department'] = $request->department_snapshot;
            $payload['purpose'] = $request->purpose;
            $payload['rejection_reason'] = $request->operations_manager_rejection_reason;
        }

        return $payload;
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
