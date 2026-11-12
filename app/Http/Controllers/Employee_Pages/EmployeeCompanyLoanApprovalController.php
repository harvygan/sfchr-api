<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeModel;
use App\Services\CompanyLoanAttachmentService;
use App\Services\CompanyLoanHistoryService;
use App\Services\System\ActivityLogger;
use App\Services\Approval\DepartmentApproverVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeCompanyLoanApprovalController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly CompanyLoanAttachmentService $attachmentService,
        private readonly CompanyLoanHistoryService $historyService,
    )
    {
        $this->middleware('permission:employee company loan approvals view')->only(['index', 'list']);
        $this->middleware('permission:employee company loan approvals approve')->only(['approve']);
        $this->middleware('permission:employee company loan approvals reject')->only(['reject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.company_loans.index');
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $status = $request->validate(['status' => ['nullable', 'in:all,pending,approved,rejected']])['status'] ?? 'pending';

        $query = CompanyLoanRequest::query()
            ->with(['employee.department']);
        DepartmentApproverVisibility::constrain($query, $employee, 'employee_id', 'id', 'company_loan_requests.created_at', ['department_approver_employee_id']);
        $rows = $query
            ->when($status === 'pending', fn ($query) => $query->where('status', 'pending')->where('department_approval_status', 'pending'))
            ->when($status === 'approved', fn ($query) => $query->where('status', 'pending')->where('department_approval_status', 'approved'))
            ->when($status === 'rejected', fn ($query) => $query->where('status', 'rejected')->where('department_approval_status', 'rejected'))
            ->latest('id')
            ->get()
            ->map(fn (CompanyLoanRequest $loan): array => [
                'id' => (int) $loan->id,
                'employee_name' => $loan->employee?->full_name ?? 'Unknown employee',
                'employee_code' => $loan->employee?->ecode ?? '',
                'department' => $loan->employee?->department?->name ?? '',
                'requested_amount' => (float) $loan->requested_amount,
                'requested_term_months' => (int) $loan->requested_term_months,
                'purpose' => $loan->purpose,
                'authorized_for_deduction' => (bool) $loan->authorized_for_deduction,
                'authorized_at' => optional($loan->authorized_at)->format('M d, Y h:i A'),
                'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
                'status' => $loan->status,
                'request_status' => $loan->status,
                'department_approval_status' => $loan->department_approval_status,
                'department_approval_remarks' => $loan->department_approval_remarks,
                'rejected_reason' => $loan->rejected_reason,
                'filing_gate_status' => CompanyLoanRequest::FILING_GATE_ACTIONABLE,
                'filing_gate_label' => 'Sent to department approver',
                'letter_url' => filled($loan->company_loan_letter_path) ? route('employee_page.approval.company_loans.letter', ['id' => $loan->id]) : null,
                'letter_name' => $loan->company_loan_letter_original_name,
            ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['remarks' => ['nullable', 'string', 'max:4000']]);
        $employee = $this->currentEmployee();

        DB::transaction(function () use ($id, $employee, $validated): void {
            $loan = $this->assignedPendingRequest($id, (int) $employee->id, true);
            $loan->update([
                'department_approval_status' => 'approved',
                'department_approved_by_employee_id' => (int) $employee->id,
                'department_approved_at' => now(),
                'department_approval_remarks' => trim((string) ($validated['remarks'] ?? '')) ?: null,
            ]);
            $this->historyService->write(
                $loan,
                'department_approved',
                'Department approver approved the request and forwarded it to HR.',
                ['department_approval_status' => 'pending'],
                ['department_approval_status' => 'approved', 'department_approval_remarks' => trim((string) ($validated['remarks'] ?? '')) ?: null],
                Auth::id(),
            );

            $this->activityLogger->write(
                moduleKey: 'company_loan',
                actionKey: 'department_approve',
                activity: sprintf('Department approver forwarded Company Loan request %d to HR; employee_id=%d.', (int) $loan->id, (int) $loan->employee_id),
                employeeId: (int) $loan->employee_id,
            );
        }, 3);

        return response()->json(['status' => true, 'message' => 'Company Loan request approved.']);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:4000']]);
        $employee = $this->currentEmployee();

        DB::transaction(function () use ($id, $employee, $validated): void {
            $loan = $this->assignedPendingRequest($id, (int) $employee->id, true);
            $reason = trim($validated['rejection_reason']);
            $loan->update([
                'status' => 'rejected',
                'department_approval_status' => 'rejected',
                'department_approval_remarks' => $reason,
                'rejected_by_user_id' => Auth::id(),
                'rejected_at' => now(),
                'rejected_reason' => $reason,
            ]);
            $this->historyService->write(
                $loan,
                'department_rejected',
                'Department approver disapproved the request: '.$reason,
                ['department_approval_status' => 'pending'],
                ['status' => 'rejected', 'department_approval_status' => 'rejected', 'rejected_reason' => $reason],
                Auth::id(),
            );

            $this->activityLogger->write(
                moduleKey: 'company_loan',
                actionKey: 'department_reject',
                activity: sprintf('Department approver rejected Company Loan request %d; employee_id=%d; reason=%s.', (int) $loan->id, (int) $loan->employee_id, $reason),
                employeeId: (int) $loan->employee_id,
            );
        }, 3);

        return response()->json(['status' => true, 'message' => 'Company Loan request disapproved by the department approver.']);
    }

    private function assignedPendingRequest(int $id, int $approverEmployeeId, bool $lock): CompanyLoanRequest
    {
        $query = CompanyLoanRequest::query()
            ->where('status', 'pending')
            ->where('department_approval_status', 'pending')
            ->whereKey($id);
        DepartmentApproverVisibility::constrain($query, $this->currentEmployee(), 'employee_id', 'id', 'company_loan_requests.created_at', ['department_approver_employee_id']);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    public function letter(int $id)
    {
        $employee = $this->currentEmployee();
        $query = CompanyLoanRequest::query();
        DepartmentApproverVisibility::constrain($query, $employee, 'employee_id', 'id', 'company_loan_requests.created_at', ['department_approver_employee_id']);
        $loan = $query->findOrFail($id);
        return $this->attachmentService->download($loan);
    }

    public function histories(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $query = CompanyLoanRequest::query();
        DepartmentApproverVisibility::constrain($query, $employee, 'employee_id', 'id', 'company_loan_requests.created_at', ['department_approver_employee_id']);
        $loan = $query->findOrFail($id);
        $rows = $loan->histories()->with('actorUser:id,fullname,username,uname')->orderByDesc('created_at')->get()
            ->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ]);
        return response()->json(['status' => true, 'data' => $rows]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (! empty($user->employee_id) && ($employee = EmployeeModel::query()->find($user->employee_id))) {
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
