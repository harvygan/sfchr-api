<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\EmployeeModel;
use App\Services\CashAdvanceAttachmentService;
use App\Services\OperationsManagerCashAdvanceApprovalService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperationsManagerCashAdvanceApprovalController extends Controller
{
    public function __construct(
        private readonly OperationsManagerCashAdvanceApprovalService $approvalService,
        private readonly CashAdvanceAttachmentService $attachmentService,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
    ) {
        $this->middleware('permission:operations manager cash advance approvals view')->only(['index', 'list', 'show', 'letter']);
        $this->middleware('permission:operations manager cash advance approvals approve')->only(['approve']);
        $this->middleware('permission:operations manager cash advance approvals reject')->only(['reject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.cash_advance_requests.index');
    }

    public function list(Request $request): JsonResponse
    {
        $manager = $this->currentEmployee();
        $validated = $request->validate(['status' => ['nullable', 'string', 'max:30']]);

        $rows = CashAdvance::query()
            ->actionable()
            ->with(['employee', 'operationsManager', 'approvedByEmployee', 'departmentApprover'])
            ->where(function ($query) use ($manager) {
                $query->where(function ($new) use ($manager) {
                    $new->whereIn('workflow_version', [CashAdvance::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1, CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2]);
                    $this->departmentApproverResolver->constrainForApprover(
                        $new,
                        $manager,
                        'department_approver_employee_id',
                        'cash_advance'
                    );
                })->orWhere(function ($legacy) use ($manager) {
                    $legacy->whereNull('workflow_version')
                        ->where('requires_manager_approval', true)
                        ->where('operations_manager_employee_id', (int) $manager->id);
                });
            })
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('operations_manager_status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (CashAdvance $cashAdvance) => $this->payload($cashAdvance));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->payload($this->assignedRequest($id), true)]);
    }

    public function letter(int $id)
    {
        return $this->attachmentService->download($this->assignedRequest($id));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $approved = $this->approvalService->approve(
            cashAdvance: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Vale request approved and forwarded to HR/Payroll.', 'data' => $this->payload($approved)]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);
        $rejected = $this->approvalService->reject(
            cashAdvance: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Vale request disapproved.', 'data' => $this->payload($rejected)]);
    }

    private function assignedRequest(int $id): CashAdvance
    {
        return CashAdvance::query()
            ->actionable()
            ->with(['employee', 'operationsManager', 'approvedByEmployee', 'departmentApprover'])
            ->where(function ($query) {
                $query->where(function ($new) {
                    $new->whereIn('workflow_version', [CashAdvance::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1, CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2]);
                    $this->departmentApproverResolver->constrainForApprover(
                        $new,
                        $this->currentEmployee(),
                        'department_approver_employee_id',
                        'cash_advance'
                    );
                })->orWhere(function ($legacy) {
                    $legacy->whereNull('workflow_version')
                        ->where('requires_manager_approval', true)
                        ->where('operations_manager_employee_id', (int) $this->currentEmployee()->id);
                });
            })
            ->whereKey($id)
            ->firstOrFail();
    }

    private function payload(CashAdvance $cashAdvance, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $cashAdvance->id,
            'employee_name' => $cashAdvance->employee?->full_name ?? '',
            'requested_amount' => (float) $cashAdvance->requested_amount,
            'purpose' => $cashAdvance->purpose,
            'purpose_name_snapshot' => $cashAdvance->purpose_name_snapshot,
            'purpose_specify' => $cashAdvance->purpose_specify,
            'purpose_is_priority_snapshot' => $cashAdvance->purpose_is_priority_snapshot === null ? null : (bool) $cashAdvance->purpose_is_priority_snapshot,
            'payable_term_months' => $cashAdvance->payable_term_months ? (int) $cashAdvance->payable_term_months : null,
            'filing_gate_status' => $cashAdvance->filing_gate_status ?: CashAdvance::FILING_GATE_ACTIONABLE,
            'preferred_terms' => $cashAdvance->preferred_terms,
            'authorized_for_deduction' => (bool) $cashAdvance->authorized_for_deduction,
            'signature_provided' => filled($cashAdvance->employee_signature_path),
            'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
            'has_cash_advance_letter' => filled($cashAdvance->cash_advance_letter_path),
            'cash_advance_letter_original_name' => filled($cashAdvance->cash_advance_letter_path)
                ? $cashAdvance->cash_advance_letter_original_name
                : null,
            'cash_advance_letter_url' => filled($cashAdvance->cash_advance_letter_path)
                ? route('employee_page.approval.cash_advance_requests.letter', ['id' => $cashAdvance->id])
                : null,
            'operations_manager_status' => $cashAdvance->operations_manager_status,
            'checked_by_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'department_approver_name' => $cashAdvance->departmentApprover?->full_name ?? $cashAdvance->operationsManager?->full_name ?? '',
            'approved_by_employee_name' => $cashAdvance->approvedByEmployee?->full_name ?? '',
            'can_approve' => $cashAdvance->status === CashAdvance::STATUS_PENDING && $cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_PENDING,
            'can_reject' => $cashAdvance->status === CashAdvance::STATUS_PENDING && $cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_PENDING,
        ];

        if ($withDetails) {
            $payload['authorized_at'] = optional($cashAdvance->authorized_at)->format('Y-m-d H:i:s');
            $payload['rejection_reason'] = $cashAdvance->operations_manager_rejection_reason;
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
