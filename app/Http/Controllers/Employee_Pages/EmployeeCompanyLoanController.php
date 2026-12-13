<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\CompanyLoanAdditionalDeductionRequest;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\CompanyLoanAttachmentService;
use App\Services\CompanyLoanHistoryService;
use App\Services\CompanyLoanAdditionalDeductionService;
use App\Services\CompanyLoanPrintService;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

final class EmployeeCompanyLoanController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly CompanyLoanAttachmentService $attachmentService,
        private readonly CompanyLoanHistoryService $historyService,
        private readonly CompanyLoanAdditionalDeductionService $additionalDeductionService,
        private readonly CompanyLoanPrintService $printService,
    ) {
        $this->middleware('permission:view employee company loans');
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();
        return view('pages.employee_page.filling.company_loans.index', [
            'canFileCompanyLoan' => $this->isRegularEmployee($employee)
                && (Auth::user()?->can('employee company loan filing') ?? false),
            'canRequestCompanyLoanAdditionalDeduction' => Auth::user()?->can('employee company loan additional deduction request') ?? false,
            'companyLoanEmployeeId' => (int) $employee->id,
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $rows = CompanyLoanRequest::query()
            ->with(['departmentApprover', 'departmentApprovedBy', 'payrollLoan.schedules', 'additionalDeductionRequests'])
            ->where('employee_id', $employee->id)
            ->latest('id')
            ->get()
            ->map(fn (CompanyLoanRequest $loan) => $this->payload($loan));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function additionalDeductionCutoffs(int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()
            ->with(['payrollLoan.schedules'])
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->additionalDeductionService->eligiblePeriods($loan)]);
    }

    public function requestAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'requested_effective_period' => ['required', 'regex:/^\\d{4}-\\d{2}-[124567]$/'],
            'authorization_confirmed' => ['accepted'],
            'employee_reason' => ['required', 'string', 'max:4000'],
        ], ['authorization_confirmed.accepted' => 'Please authorize the additional payroll deduction before submitting.']);
        $loan = CompanyLoanRequest::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);
        $created = $this->additionalDeductionService->request($loan, (int) $loan->employee_id, $validated);

        return response()->json(['status' => true, 'message' => 'Additional Company Loan deduction request submitted to HR.', 'data' => $created], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        if (! $this->isRegularEmployee($employee)) {
            throw ValidationException::withMessages(['employee_status' => 'Only regular employees can file a Company Loan request.']);
        }
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1', 'max:9999999999.99'],
            'requested_term_months' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:4000'],
            'company_loan_letter' => $this->attachmentService->validationRules(),
            'authorization_confirmed' => ['accepted'],
        ], [
            'reason.required' => 'Please explain why you are requesting this Company Loan.',
            'authorization_confirmed.accepted' => 'Please authorize the payroll deduction before submitting this request.',
        ]);

        $reason = trim($validated['reason']);
        $resolution = $this->departmentApproverResolver->resolve($employee, 'company_loan', now()->toDateString());
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver' => 'No eligible Department Approver is configured. Please contact an administrator.']);
        }

        $gateStatus = CompanyLoanRequest::FILING_GATE_ACTIONABLE;
        $employee->loadMissing('branchDetail');
        $branchIdAtFiling = $employee->branchDetail?->getKey();
        $storedPath = null;

        try {
            $loan = DB::transaction(function () use ($employee, $branchIdAtFiling, $validated, $reason, $resolution, $gateStatus, &$storedPath): CompanyLoanRequest {
                $loan = CompanyLoanRequest::query()->create([
                    'employee_id' => (int) $employee->id,
                    'requested_amount' => round((float) $validated['requested_amount'], 2),
                    'requested_term_months' => (int) $validated['requested_term_months'],
                    'purpose' => $reason,
                    'purpose_id' => null,
                    'purpose_name_snapshot' => 'Reason',
                    'purpose_is_priority_snapshot' => false,
                    'purpose_specify' => null,
                    'filing_gate_status' => $gateStatus,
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
                $loanAttributes = [
                    'company_loan_letter_path' => $file['path'],
                    'company_loan_letter_original_name' => $file['original_name'],
                    'company_loan_letter_mime_type' => $file['mime_type'],
                    'company_loan_letter_size_bytes' => $file['size_bytes'],
                    'company_loan_letter_checksum_sha256' => $file['checksum_sha256'],
                ];
                if (Schema::hasColumn('company_loan_requests', 'branch_id_at_filing')) {
                    $loanAttributes['branch_id_at_filing'] = $branchIdAtFiling === null
                        ? null
                        : (int) $branchIdAtFiling;
                }
                $loan->forceFill($loanAttributes)->save();

                $message = 'Submitted Company Loan request to the department approver.';
                $this->historyService->write($loan, 'submitted', $message, null, $loan->toArray(), Auth::id());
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
            'message' => 'Company Loan request submitted to your department approver.',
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
            ->where('employee_id', $this->currentEmployee()->id)
            ->findOrFail($id);

        return view('pages.print.company_loan_request_print', $this->printService->buildPrintablePayload($loan));
    }

    private function payload(CompanyLoanRequest $loan, bool $withDetails = false): array
    {
        $additionalSummary = $this->additionalDeductionService->summary($loan);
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
            'coverage_type' => $loan->coverage_type,
            'selected_periods' => $loan->selected_periods,
            'start_month' => $loan->start_month,
            'rejected_reason' => $loan->rejected_reason,
            'remarks' => $loan->remarks,
            'department_approval_remarks' => $loan->department_approval_remarks,
            'department_approved_by_name' => $loan->departmentApprovedBy?->full_name,
            'emloan_id' => $loan->emloan_id ? (int) $loan->emloan_id : null,
            'remaining_balance' => $additionalSummary['remaining_balance'],
            'base_deduction' => $additionalSummary['base_deduction'],
            'current_additional_deduction' => $additionalSummary['current_additional_deduction'],
            'pending_additional_deduction_request' => $additionalSummary['pending_additional_deduction_request'],
        ];
        if ($withDetails) {
            $data['authorized_for_deduction'] = (bool) $loan->authorized_for_deduction;
            $data['authorized_at'] = optional($loan->authorized_at)->format('M d, Y h:i A');
            $data['approved_at'] = optional($loan->approved_at)->format('M d, Y h:i A');
            $data['rejected_at'] = optional($loan->rejected_at)->format('M d, Y h:i A');
            $data['department_approved_at'] = optional($loan->department_approved_at)->format('M d, Y h:i A');
            $data['approved_by_user_id'] = $loan->approved_by_user_id;
            $requests = $loan->relationLoaded('additionalDeductionRequests')
                ? $loan->additionalDeductionRequests
                : $loan->additionalDeductionRequests()->latest('id')->get();
            $data['additional_deduction_requests'] = $requests->map(fn (CompanyLoanAdditionalDeductionRequest $item) => [
                'id' => (int) $item->id,
                'requested_amount' => (float) $item->requested_amount,
                'requested_effective_period' => $item->requested_effective_period,
                'requested_effective_period_label' => $this->additionalDeductionService->periodLabel($item->requested_effective_period),
                'employee_reason' => $item->employee_reason,
                'status' => $item->status,
                'approved_amount' => $item->approved_amount !== null ? (float) $item->approved_amount : null,
                'approved_effective_period_label' => $this->additionalDeductionService->periodLabel($item->approved_effective_period),
                'rejection_reason' => $item->rejection_reason,
                'reviewer_remarks' => $item->reviewer_remarks,
                'requested_at' => optional($item->created_at)->format('M d, Y h:i A'),
            ])->values();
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
