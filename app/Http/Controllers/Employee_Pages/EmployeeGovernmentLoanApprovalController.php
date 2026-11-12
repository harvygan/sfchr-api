<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAttachment;
use App\Services\GovernmentLoanApprovalService;
use App\Services\GovernmentLoanAttachmentService;
use App\Services\GovernmentLoanQueryService;
use App\Services\Approval\DepartmentApproverVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EmployeeGovernmentLoanApprovalController extends Controller
{
    public function __construct(private readonly GovernmentLoanApprovalService $approval, private readonly GovernmentLoanQueryService $query, private readonly GovernmentLoanAttachmentService $attachments) {}
    public function index(): View { return view('pages.employee_page.approval.government_loans.index'); }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $status = $request->validate([
            'status' => ['nullable', 'in:pending,all,approved,rejected'],
        ])['status'] ?? 'pending';

        $query = GovernmentLoan::query()
            ->with(['agency', 'loanType', 'employee']);
        DepartmentApproverVisibility::constrain($query, $employee, 'employee_id', 'id', 'COALESCE(government_loans.application_date, government_loans.filed_at)', ['department_approver_employee_id']);
        $rows = $query
            ->when($status === 'pending', fn ($query) => $query->where('status', GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL))
            ->when($status === 'approved', fn ($query) => $query->where('status', GovernmentLoan::STATUS_PENDING_ADMIN))
            ->when($status === 'rejected', fn ($query) => $query->where('status', GovernmentLoan::STATUS_REJECTED))
            ->latest('id')
            ->get();
        return response()->json(['status' => true, 'data' => $rows->map(fn ($loan) => $this->query->payload($loan))->values()]);
    }
    public function show(int $id): JsonResponse { return response()->json(['status' => true, 'data' => $this->query->payload($this->owned($id), true)]); }
    public function attachment(int $loanId, int $attachmentId)
    {
        $loan = $this->owned($loanId);
        $attachment = GovernmentLoanAttachment::query()->where('government_loan_id', $loan->id)->findOrFail($attachmentId);
        return $this->attachments->download($attachment);
    }
    public function approve(int $id): JsonResponse { return response()->json(['status' => true, 'message' => 'Government Loan forwarded to Admin.', 'data' => $this->query->payload($this->approval->approve($id, $this->currentEmployee()))]); }
    public function reject(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']])['rejection_reason'];
        return response()->json(['status' => true, 'message' => 'Government Loan request disapproved.', 'data' => $this->query->payload($this->approval->reject($id, $this->currentEmployee(), $reason))]);
    }
    private function owned(int $id): GovernmentLoan
    {
        $query = GovernmentLoan::query();
        DepartmentApproverVisibility::constrain($query, $this->currentEmployee(), 'employee_id', 'id', 'COALESCE(government_loans.application_date, government_loans.filed_at)', ['department_approver_employee_id']);
        return $query->findOrFail($id);
    }
    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user(); abort_unless($user, 401);
        $employee = $user->employee_id ? EmployeeModel::query()->find($user->employee_id) : null;
        abort_unless($employee, 403); return $employee;
    }
}
