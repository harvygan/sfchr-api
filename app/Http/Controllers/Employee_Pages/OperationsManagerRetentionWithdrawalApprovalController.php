<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\OperationsManagerRetentionWithdrawalApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperationsManagerRetentionWithdrawalApprovalController extends Controller
{
    public function __construct(
        private readonly OperationsManagerRetentionWithdrawalApprovalService $approvalService
    ) {
        $this->middleware('permission:operations manager retention withdrawal approvals view')->only(['index', 'list', 'show']);
        $this->middleware('permission:operations manager retention withdrawal approvals approve')->only(['approve']);
        $this->middleware('permission:operations manager retention withdrawal approvals reject')->only(['reject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.retention_withdrawals.index');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => ['nullable', 'string', 'max:30']]);
        $rows = EmployeeRetentionWithdrawalRequest::query()
            ->with('employee')
            ->where('operations_manager_employee_id', (int) $this->currentEmployee()->id)
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('operations_manager_status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionWithdrawalRequest $withdrawal) => $this->payload($withdrawal));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->payload($this->assignedRequest($id), true)]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $approved = $this->approvalService->approve(
            withdrawal: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Retention withdrawal forwarded to HR/Payroll.', 'data' => $this->payload($approved)]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);
        $rejected = $this->approvalService->reject(
            withdrawal: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Retention withdrawal request disapproved.', 'data' => $this->payload($rejected)]);
    }

    private function assignedRequest(int $id): EmployeeRetentionWithdrawalRequest
    {
        return EmployeeRetentionWithdrawalRequest::query()
            ->with('employee')
            ->where('operations_manager_employee_id', (int) $this->currentEmployee()->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function payload(EmployeeRetentionWithdrawalRequest $withdrawal, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $withdrawal->id,
            'employee_name' => $withdrawal->employee?->full_name ?? '',
            'requested_amount' => (float) $withdrawal->requested_amount,
            'withdrawal_type' => $withdrawal->withdrawal_type,
            'created_at' => optional($withdrawal->created_at)->format('Y-m-d H:i:s'),
            'operations_manager_status' => $withdrawal->operations_manager_status,
            'can_approve' => $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING
                && $withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING,
            'can_reject' => $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING
                && $withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING,
        ];

        if ($withDetails) {
            $payload['request_reason'] = $withdrawal->request_reason;
            $payload['deduction_start_date'] = optional($withdrawal->snapshot_deduction_start_date)->format('Y-m-d');
            $payload['deduction_end_date'] = optional($withdrawal->snapshot_deduction_end_date)->format('Y-m-d');
            $payload['deduction_start_label'] = $this->cutoffLabel($withdrawal->snapshot_start_year, $withdrawal->snapshot_start_month, $withdrawal->snapshot_start_pay_period);
            $payload['deduction_end_label'] = $this->cutoffLabel($withdrawal->snapshot_end_year, $withdrawal->snapshot_end_month, $withdrawal->snapshot_end_pay_period);
            $payload['effective_retention_end_date'] = optional($withdrawal->effective_retention_end_date)->format('Y-m-d');
        }

        return $payload;
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period): string
    {
        return $year && $month && in_array((int) $period, [1, 2], true)
            ? (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label()
            : '';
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
