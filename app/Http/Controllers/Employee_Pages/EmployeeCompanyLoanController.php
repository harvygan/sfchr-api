<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\CompanyLoanAttachmentService;
use App\Services\CompanyLoanFilingService;
use App\Services\CompanyLoanHistoryService;
use App\Services\CompanyLoanPurposeService;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class EmployeeCompanyLoanController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly CompanyLoanPurposeService $purposeService,
        private readonly CompanyLoanFilingService $filingService,
        private readonly CompanyLoanAttachmentService $attachmentService,
        private readonly CompanyLoanHistoryService $historyService,
    ) {
        $this->middleware('permission:view employee company loans');
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();
        return view('pages.employee_page.filling.company_loans.index', [
            'canFileCompanyLoan' => $this->isRegularEmployee($employee)
                && (Auth::user()?->can('employee company loan filing') ?? false)
                && $this->filingService->employeeFilingIsOpen(),
            'companyLoanPurposes' => $this->purposeService->active(),
            'companyLoanEmployeeFilingStatus' => $this->filingService->employeeFilingStatus(),
            'companyLoanApprovalGateStatus' => $this->filingService->approvalGateStatus(),
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $rows = CompanyLoanRequest::query()
            ->with(['departmentApprover', 'departmentApprovedBy'])
            ->where('employee_id', $employee->id)
            ->latest('id')
            ->get()
            ->map(fn (CompanyLoanRequest $loan) => $this->payload($loan));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        if (! $this->isRegularEmployee($employee)) {
            throw ValidationException::withMessages(['employee_status' => 'Only regular employees can file a Company Loan request.']);
        }
        if (! $this->filingService->employeeFilingIsOpen()) {
            throw ValidationException::withMessages(['filing_status' => 'Company Loan filing is currently closed. Please contact HR/Admin.']);
        }

        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1', 'max:9999999999.99'],
            'requested_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'purpose_id' => ['required', 'integer'],
            'purpose_specify' => ['nullable', 'string', 'max:4000'],
            'company_loan_letter' => $this->attachmentService->validationRules(),
            'authorization_confirmed' => ['accepted'],
        ], [
            'authorization_confirmed.accepted' => 'Please authorize the payroll deduction before submitting this request.',
        ]);

        $purpose = $this->purposeService->resolveForFiling((int) $validated['purpose_id'], $validated['purpose_specify'] ?? null);
        $resolution = $this->departmentApproverResolver->resolve($employee, 'company_loan', now()->toDateString());
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver' => 'No eligible Department Approver is configured. Please contact an administrator.']);
        }

        $gateStatus = $this->filingService->approvalGateIsOpen() || $purpose->is_priority
            ? CompanyLoanRequest::FILING_GATE_ACTIONABLE
            : CompanyLoanRequest::FILING_GATE_HELD;
        $purposeText = $purpose->name;
        if ($purpose->requires_specify) $purposeText .= ': '.trim((string) $validated['purpose_specify']);
        $storedPath = null;

        try {
            $loan = DB::transaction(function () use ($employee, $validated, $purpose, $purposeText, $resolution, $gateStatus, &$storedPath): CompanyLoanRequest {
                $loan = CompanyLoanRequest::query()->create([
                    'employee_id' => (int) $employee->id,
                    'requested_amount' => round((float) $validated['requested_amount'], 2),
                    'requested_term_months' => (int) $validated['requested_term_months'],
                    'purpose' => $purposeText,
                    'purpose_id' => (int) $purpose->id,
                    'purpose_name_snapshot' => $purpose->name,
                    'purpose_is_priority_snapshot' => (bool) $purpose->is_priority,
                    'purpose_specify' => $purpose->requires_specify ? trim((string) ($validated['purpose_specify'] ?? '')) : null,
                    'filing_gate_status' => $gateStatus,
                    'held_at' => $gateStatus === CompanyLoanRequest::FILING_GATE_HELD ? now() : null,
                    'hold_reason' => $gateStatus === CompanyLoanRequest::FILING_GATE_HELD
                        ? 'Company Loan approval queue gate is closed for non-priority purposes.' : null,
                    'authorized_for_deduction' => true,
                    'authorized_at' => now(),
                    'status' => 'pending',
                    'department_approver_employee_id' => (int) $resolution->approver->id,
                    'department_approver_assignment_id' => $resolution->assignment?->id,
                    'department_approver_source' => $resolution->approverType,
                    'department_approval_status' => 'pending',
                ]);

                $file = $this->attachmentService->store($loan, $validated['company_loan_letter']);
                $storedPath = $file['path'];
                $loan->forceFill([
                    'company_loan_letter_path' => $file['path'],
                    'company_loan_letter_original_name' => $file['original_name'],
                    'company_loan_letter_mime_type' => $file['mime_type'],
                    'company_loan_letter_size_bytes' => $file['size_bytes'],
                    'company_loan_letter_checksum_sha256' => $file['checksum_sha256'],
                ])->save();

                $message = $gateStatus === CompanyLoanRequest::FILING_GATE_HELD
                    ? 'Submitted Company Loan request and held it until the department approval queue reopens.'
                    : 'Submitted Company Loan request to the department approver.';
                $this->historyService->write($loan, 'submitted', $message, null, $loan->toArray(), Auth::id());
                if ($gateStatus === CompanyLoanRequest::FILING_GATE_HELD) {
                    $this->historyService->write($loan, 'filing_gate_held', 'This request will be sent to the department approver when the approval queue reopens.', null, ['filing_gate_status' => $gateStatus], Auth::id());
                }
                $this->historyService->write($loan, 'deduction_authorized', 'Employee authorized payroll deduction for the approved Company Loan.', null, ['authorized_for_deduction' => true, 'authorized_at' => $loan->authorized_at], Auth::id());
                $this->activityLogger->write(
                    moduleKey: 'company_loan', actionKey: 'create',
                    activity: sprintf('Submitted Company Loan request %d; employee_id=%d; amount=%s; term_months=%d; queue=%s.', (int) $loan->id, (int) $employee->id, number_format((float) $loan->requested_amount, 2, '.', ''), (int) $loan->requested_term_months, $gateStatus),
                    employeeId: (int) $employee->id,
                );
                return $loan;
            }, 3);
        } catch (Throwable $exception) {
            $this->attachmentService->delete($storedPath);
            throw $exception;
        }

        return response()->json([
            'status' => true,
            'message' => $gateStatus === CompanyLoanRequest::FILING_GATE_HELD
                ? 'Company Loan request submitted and held until the department approval queue reopens.'
                : 'Company Loan request submitted to your department approver.',
            'data' => ['id' => (int) $loan->id],
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()
            ->with(['departmentApprover', 'departmentApprovedBy'])
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);
        return response()->json(['status' => true, 'data' => $this->payload($loan, true)]);
    }

    public function history(int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);
        $rows = $loan->histories()->with('actorUser:id,fullname,username,uname')->orderByDesc('created_at')->get()
            ->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ]);
        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function letter(int $id)
    {
        $loan = CompanyLoanRequest::query()->where('employee_id', $this->currentEmployee()->id)->findOrFail($id);
        return $this->attachmentService->download($loan);
    }

    public function print(int $id): View
    {
        $loan = CompanyLoanRequest::query()
            ->with(['employee.department', 'departmentApprover', 'departmentApprovedBy'])
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);
        return view('pages.print.company_loan_request_print', ['loan' => $loan]);
    }

    private function payload(CompanyLoanRequest $loan, bool $withDetails = false): array
    {
        $data = [
            'id' => (int) $loan->id,
            'requested_amount' => (float) $loan->requested_amount,
            'requested_term_months' => (int) $loan->requested_term_months,
            'purpose' => $loan->purpose,
            'purpose_id' => $loan->purpose_id ? (int) $loan->purpose_id : null,
            'purpose_name_snapshot' => $loan->purpose_name_snapshot,
            'purpose_specify' => $loan->purpose_specify,
            'status' => $loan->status,
            'department_approval_status' => $loan->department_approval_status,
            'department_approver_name' => $loan->departmentApprover?->full_name,
            'filing_gate_status' => $loan->filing_gate_status ?: CompanyLoanRequest::FILING_GATE_ACTIONABLE,
            'filing_gate_label' => $loan->filingGateLabel(),
            'held_at' => optional($loan->held_at)->format('M d, Y h:i A'),
            'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
            'has_letter' => filled($loan->company_loan_letter_path),
            'letter_url' => filled($loan->company_loan_letter_path) ? route('employee_page.filling.company_loans.letter', ['id' => $loan->id]) : null,
            'letter_name' => $loan->company_loan_letter_original_name,
            'print_url' => route('employee_page.filling.company_loans.print', ['id' => $loan->id]),
            'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
            'approved_term_months' => $loan->approved_term_months ? (int) $loan->approved_term_months : null,
            'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
            'start_month' => $loan->start_month,
            'rejected_reason' => $loan->rejected_reason,
            'remarks' => $loan->remarks,
            'department_approval_remarks' => $loan->department_approval_remarks,
            'department_approved_by_name' => $loan->departmentApprovedBy?->full_name,
            'emloan_id' => $loan->emloan_id ? (int) $loan->emloan_id : null,
        ];
        if ($withDetails) {
            $data['authorized_for_deduction'] = (bool) $loan->authorized_for_deduction;
            $data['authorized_at'] = optional($loan->authorized_at)->format('M d, Y h:i A');
            $data['approved_at'] = optional($loan->approved_at)->format('M d, Y h:i A');
            $data['rejected_at'] = optional($loan->rejected_at)->format('M d, Y h:i A');
            $data['approved_by_user_id'] = $loan->approved_by_user_id;
        }
        return $data;
    }

    private function isRegularEmployee(EmployeeModel $employee): bool
    {
        $salary = DB::table('emsalary')->where('emid', (int) $employee->id)->first(['emstat']);
        return $salary !== null && (int) ($salary->emstat ?? 1) === 0;
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);
        if (! empty($user->employee_id) && ($employee = EmployeeModel::query()->find($user->employee_id))) return $employee;
        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            if ($employee = EmployeeModel::query()->where('accname', $accountName)->first()) return $employee;
        }
        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
