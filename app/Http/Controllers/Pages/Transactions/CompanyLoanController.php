<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\DeductionModel;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Services\System\ActivityLogger;
use App\Services\CompanyLoanAttachmentService;
use App\Services\CompanyLoanFilingService;
use App\Services\CompanyLoanHistoryService;
use App\Services\CompanyLoanPurposeService;
use App\Services\CashAdvanceCanonicalScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyLoanController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly CashAdvanceCanonicalScheduleService $canonicalSchedule,
        private readonly CompanyLoanFilingService $filingService,
        private readonly CompanyLoanPurposeService $purposeService,
        private readonly CompanyLoanAttachmentService $attachmentService,
        private readonly CompanyLoanHistoryService $historyService,
    )
    {
    }

    public function index(): RedirectResponse
    {
        return redirect()->route('transaction.loan.index');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
        ]);

        $query = CompanyLoanRequest::query()
            ->with(['employee:id,ecode,fname,mname,lname', 'deduction:id,name', 'departmentApprover'])
            ->when(($validated['status'] ?? 'pending') === 'pending', fn ($query) => $this->whereReadyForHrReview($query))
            ->when(($validated['status'] ?? 'pending') === 'approved', fn ($query) => $query->where('status', 'approved'))
            ->when(($validated['status'] ?? 'pending') === 'rejected', fn ($query) => $query->where('status', 'rejected'));

        if (($validated['status'] ?? 'pending') === 'all') {
            $query->where(function ($all) {
                $all->whereIn('status', ['approved', 'rejected'])
                    ->orWhere(fn ($pending) => $this->whereReadyForHrReview($pending));
            });
        }

        $rows = $query->latest('id')->get()
            ->map(function (CompanyLoanRequest $loan): array {
                $employee = $loan->employee;

                return [
                    'id' => (int) $loan->id,
                    'employee_id' => (int) $loan->employee_id,
                    'employee_code' => $employee?->ecode ?? '',
                    'employee_name' => $employee
                        ? trim($employee->lname . ', ' . $employee->fname . ' ' . ($employee->mname ?? ''))
                        : 'Unknown employee',
                    'requested_amount' => (float) $loan->requested_amount,
                    'requested_term_months' => (int) $loan->requested_term_months,
                    'purpose' => $loan->purpose,
                    'purpose_id' => $loan->purpose_id ? (int) $loan->purpose_id : null,
                    'purpose_name_snapshot' => $loan->purpose_name_snapshot,
                    'purpose_specify' => $loan->purpose_specify,
                    'purpose_is_priority_snapshot' => $loan->purpose_is_priority_snapshot,
                    'filing_gate_status' => $loan->filing_gate_status ?: CompanyLoanRequest::FILING_GATE_ACTIONABLE,
                    'filing_gate_label' => $loan->filingGateLabel(),
                    'held_at' => optional($loan->held_at)->format('M d, Y h:i A'),
                    'letter_url' => filled($loan->company_loan_letter_path) ? route('transaction.company_loans.letter', ['id' => $loan->id]) : null,
                    'letter_name' => $loan->company_loan_letter_original_name,
                    'authorized_for_deduction' => (bool) $loan->authorized_for_deduction,
                    'authorized_at' => optional($loan->authorized_at)->format('M d, Y h:i A'),
                    'department_approval_status' => $loan->department_approval_status,
                    'department_approver_name' => $loan->departmentApprover?->full_name,
                    'department_approval_remarks' => $loan->department_approval_remarks,
                    'status' => $loan->status,
                    'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
                    'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
                    'approved_term_months' => $loan->approved_term_months,
                    'deduction_id' => $loan->deduction_id,
                    'deduction_name' => $loan->deduction?->name,
                    'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
                    'coverage_type' => $loan->coverage_type,
                    'selected_periods' => $loan->selected_periods ?? [],
                    'start_month' => $loan->start_month,
                    'emloan_id' => $loan->emloan_id,
                    'rejected_reason' => $loan->rejected_reason,
                    'remarks' => $loan->remarks,
                ];
            });

        return response()->json(['status' => true, 'data' => $rows]);
    }

    private function whereReadyForHrReview($query)
    {
        return $query->where('status', 'pending')
            ->where(fn ($stage) => $stage->where('department_approval_status', 'approved')->orWhereNull('department_approval_status'));
    }

    public function deductions(): JsonResponse
    {
        $rows = DeductionModel::query()->select('id', 'name')->orderBy('name')->get();
        $default = $rows->first(fn ($row) => strtolower(trim((string) $row->name)) === 'company loans');

        return response()->json([
            'status' => true,
            'default_id' => $default?->id,
            'data' => $rows,
        ]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()->findOrFail($id);
        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'gt:0'],
            'approved_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
            'start_month' => ['required', 'date_format:Y-m'],
        ]);

        if ((float) $validated['approved_amount'] > (float) $loan->requested_amount) {
            return response()->json(['message' => 'Approved amount cannot exceed the amount requested.'], 422);
        }

        $displayPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($displayPeriods);
        $canonicalPeriods = $validated['coverage_type'] === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $displayPeriods)
            : $displayPeriods;
        $manualStart = $this->canonicalSchedule->resolveManualStart(
            $validated['coverage_type'],
            ['start_month' => $validated['start_month'], 'start_pay_period' => $displayPeriods[0]],
            $canonicalPeriods,
        );
        $plan = $this->canonicalSchedule->calculate(
            (int) $loan->employee_id,
            round((float) $validated['approved_amount'], 2),
            $validated['coverage_type'],
            $canonicalPeriods,
            (int) $validated['approved_term_months'],
            now(),
            $manualStart,
            true,
            1200,
        );

        return response()->json(['status' => true, 'data' => [
            'start' => $plan['start'],
            'end' => $plan['end'],
            'installment_count' => $plan['installments'],
            'regular_amortization' => $plan['regular_amortization'],
            'final_amortization' => $plan['final_amortization'],
            'monthly_amortization' => round((float) $validated['approved_amount'] / (int) $validated['approved_term_months'], 2),
            'occurrences' => $plan['occurrences'],
        ]]);
    }

    public function termOptions(Request $request, int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()->findOrFail($id);
        $validated = $request->validate([
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
            'start_month' => ['required', 'date_format:Y-m'],
        ]);
        $displayPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($displayPeriods);
        $canonicalPeriods = $validated['coverage_type'] === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $displayPeriods)
            : $displayPeriods;

        $manualStart = $this->canonicalSchedule->resolveManualStart(
            $validated['coverage_type'],
            ['start_month' => $validated['start_month'], 'start_pay_period' => $displayPeriods[0]],
            $canonicalPeriods,
        );
        try {
            $plan = $this->canonicalSchedule->calculate(
                (int) $loan->employee_id,
                1.00,
                $validated['coverage_type'],
                $canonicalPeriods,
                1,
                now(),
                $manualStart,
                true,
                1200,
            );
            $options = [
                'available' => true,
                'maximum_term_months' => 1200,
                'options' => range(1, 1200),
                'first_eligible_period' => $plan['start'],
                'message' => 'Company Loans can use repayment terms up to 1,200 months. Select a term that matches the approved loan agreement.',
            ];
        } catch (ValidationException $exception) {
            $options = [
                'available' => false,
                'maximum_term_months' => null,
                'options' => [],
                'first_eligible_period' => null,
                'message' => collect($exception->errors())->flatten()->first() ?: 'No eligible payroll deduction period is available for the selected start month.',
            ];
        }

        return response()->json(['status' => true, 'data' => $options]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'approved_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'monthly_amortization' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
            'start_month' => ['required', 'date_format:Y-m'],
            'remarks' => ['nullable', 'string', 'max:4000'],
        ]);

        $selectedPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($selectedPeriods);
        $allowedPeriods = $validated['coverage_type'] === 'weekly' ? [1, 2, 3, 4] : [1, 2];
        if ($selectedPeriods === [] || array_diff($selectedPeriods, $allowedPeriods) !== []) {
            throw ValidationException::withMessages([
                'selected_periods' => $validated['coverage_type'] === 'weekly'
                    ? 'Select one or more weekly deduction periods.'
                    : 'Select the 15th and/or 30th Cut-off.',
            ]);
        }

        $startMonth = Carbon::createFromFormat('Y-m', $validated['start_month'])->startOfMonth();
        if ($startMonth->lt(now()->startOfMonth())) {
            throw ValidationException::withMessages([
                'start_month' => 'The first deduction month cannot be earlier than the current month.',
            ]);
        }

        $approvedAmount = round((float) $validated['approved_amount'], 2);
        $monthlyAmortization = round($approvedAmount / (int) $validated['approved_term_months'], 2);
        $termMonths = (int) $validated['approved_term_months'];

        $coverageType = $validated['coverage_type'];
        $storagePeriods = $coverageType === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $selectedPeriods)
            : $selectedPeriods;
        $loanPeriod = $coverageType === 'weekly'
            ? $storagePeriods[0]
            : (count($selectedPeriods) === 2 ? 3 : $selectedPeriods[0]);
        $manualStart = $this->canonicalSchedule->resolveManualStart(
            $coverageType,
            ['start_month' => $validated['start_month'], 'start_pay_period' => $selectedPeriods[0]],
            $storagePeriods,
        );
        $plan = $this->canonicalSchedule->calculate(
            (int) CompanyLoanRequest::query()->whereKey($id)->value('employee_id'),
            $approvedAmount,
            $coverageType,
            $storagePeriods,
            $termMonths,
            now(),
            $manualStart,
            true,
            1200,
        );
        $start = Carbon::create((int) $plan['start']['year'], (int) $plan['start']['month'], 1);
        $end = Carbon::create((int) $plan['end']['year'], (int) $plan['end']['month'], 1);
        $payrollLoan = DB::transaction(function () use (
            $id,
            $validated,
            $selectedPeriods,
            $storagePeriods,
            $loanPeriod,
            $start,
            $end,
            $termMonths,
            $approvedAmount,
            $monthlyAmortization,
            $coverageType,
            $plan,
        ): EmLoanModel {
            $requestRow = CompanyLoanRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($requestRow->status !== 'pending'
                || ! in_array($requestRow->department_approval_status, ['approved', null], true)
                || $requestRow->emloan_id !== null) {
                throw ValidationException::withMessages(['request' => 'This Company Loan request has already been decided.']);
            }
            if ($approvedAmount > (float) $requestRow->requested_amount) {
                throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot exceed the amount requested.']);
            }
            if (! $requestRow->authorized_for_deduction) {
                throw ValidationException::withMessages(['request' => 'The employee has not authorized payroll deduction for this request.']);
            }

            $loan = EmLoanModel::query()->create([
                'employee' => (int) $requestRow->employee_id,
                'deduction' => (int) $validated['deduction_id'],
                'loanamt' => $approvedAmount,
                'amortization' => $monthlyAmortization,
                'nomnth' => $termMonths,
                'smnth' => $start->format('Y-m'),
                'emnth' => $end->format('Y-m'),
                'ldate' => now()->toDateString(),
                'lperiod' => $loanPeriod,
                'loanstatus' => 1,
            ]);

            foreach ($plan['occurrences'] as $index => $occurrence) {
                $installment = $index === count($plan['occurrences']) - 1
                    ? (float) $plan['final_amortization']
                    : (float) $plan['regular_amortization'];
                EmLoanScheduleModel::query()->create([
                    'emloan' => (int) $loan->id,
                    'lperiod' => (int) ($occurrence['payroll_period'] ?? $occurrence['display_period']),
                    'lmnth' => (int) $occurrence['month'],
                    'lyr' => (int) $occurrence['year'],
                    'amortization' => $installment,
                ]);
            }

            $requestRow->update([
                'status' => 'approved',
                'approved_amount' => $approvedAmount,
                'approved_term_months' => $termMonths,
                'deduction_id' => (int) $validated['deduction_id'],
                'monthly_amortization' => $monthlyAmortization,
                'coverage_type' => $coverageType,
                'selected_periods' => $selectedPeriods,
                'start_month' => $start->format('Y-m'),
                'emloan_id' => (int) $loan->id,
                'approved_by_user_id' => Auth::id(),
                'approved_at' => now(),
                'remarks' => isset($validated['remarks']) ? trim($validated['remarks']) : null,
            ]);

            $this->historyService->write(
                $requestRow,
                'hr_approved',
                'HR approved the Company Loan and created its payroll repayment schedule.',
                ['status' => 'pending'],
                ['status' => 'approved', 'approved_amount' => $approvedAmount, 'approved_term_months' => $termMonths, 'emloan_id' => (int) $loan->id],
                Auth::id(),
            );

            app(ActivityLogger::class)->write(
                moduleKey: 'company_loan',
                actionKey: 'approve',
                activity: sprintf(
                    'Approved company loan request: request_id=%d; payroll_loan_id=%d; employee_id=%d; amount=%s; term_months=%d; deduction_id=%d; monthly_amortization=%s.',
                    (int) $requestRow->id,
                    (int) $loan->id,
                    (int) $requestRow->employee_id,
                    number_format($approvedAmount, 2, '.', ''),
                    $termMonths,
                    (int) $validated['deduction_id'],
                    number_format($monthlyAmortization, 2, '.', ''),
                ),
                employeeId: (int) $requestRow->employee_id,
            );

            return $loan;
        });

        return response()->json([
            'status' => true,
            'message' => 'Company Loan approved and added to the payroll loan schedule.',
            'data' => ['emloan_id' => (int) $payrollLoan->id],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:4000'],
        ]);

        DB::transaction(function () use ($id, $validated): void {
            $requestRow = CompanyLoanRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($requestRow->status !== 'pending'
                || ! in_array($requestRow->department_approval_status, ['approved', null], true)
                || $requestRow->emloan_id !== null) {
                throw ValidationException::withMessages(['request' => 'This Company Loan request has already been decided.']);
            }

            $reason = trim($validated['rejected_reason']);
            $requestRow->update([
                'status' => 'rejected',
                'rejected_by_user_id' => Auth::id(),
                'rejected_at' => now(),
                'rejected_reason' => $reason,
            ]);

            $this->historyService->write(
                $requestRow,
                'hr_rejected',
                'HR disapproved the Company Loan request: '.$reason,
                ['status' => 'pending'],
                ['status' => 'rejected', 'rejected_reason' => $reason],
                Auth::id(),
            );

            $this->activityLogger->write(
                moduleKey: 'company_loan',
                actionKey: 'reject',
                activity: sprintf('Rejected company loan request: request_id=%d; employee_id=%d; reason=%s.', (int) $requestRow->id, (int) $requestRow->employee_id, $reason),
                employeeId: (int) $requestRow->employee_id,
            );
        });

        return response()->json(['status' => true, 'message' => 'Company Loan request disapproved.']);
    }

    public function saveFilingStatus(Request $request): JsonResponse
    {
        $validated = $request->validate(['filing_status' => ['required', 'in:open,closed']]);
        $this->filingService->updateEmployeeFilingStatus($validated['filing_status'], Auth::id());
        return response()->json(['status' => true, 'message' => 'Company Loan employee filing availability updated.']);
    }

    public function saveApprovalGateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate(['approval_gate_status' => ['required', 'in:open,closed']]);
        $released = $this->filingService->updateApprovalGateStatus($validated['approval_gate_status'], Auth::id());
        return response()->json([
            'status' => true,
            'message' => $released > 0
                ? "Company Loan approval queue updated; {$released} held request(s) were released to department approvers."
                : 'Company Loan approval queue gate updated.',
            'released' => $released,
        ]);
    }

    public function savePurpose(Request $request): JsonResponse
    {
        $purposeId = $request->filled('id') ? (int) $request->input('id') : null;
        $validated = $request->validate([
            'id' => ['nullable', 'integer', 'exists:company_loan_purposes,id'],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/', Rule::unique('company_loan_purposes', 'code')->ignore($purposeId)],
            'name' => ['required', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
            'is_priority' => ['nullable', 'boolean'],
            'requires_specify' => ['nullable', 'boolean'],
        ]);
        $id = $validated['id'] ?? null;
        $purpose = $id ? \App\Models\CompanyLoanPurpose::query()->findOrFail($id) : new \App\Models\CompanyLoanPurpose();
        $purpose->fill([
            'code' => strtolower(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => $request->boolean('is_active'),
            'is_priority' => $request->boolean('is_priority'),
            'requires_specify' => $request->boolean('requires_specify'),
            'updated_by_user_id' => Auth::id(),
        ]);
        if (! $purpose->exists) $purpose->created_by_user_id = Auth::id();
        $purpose->save();
        return response()->json(['status' => true, 'message' => 'Company Loan purpose saved.', 'data' => $purpose]);
    }

    public function deletePurpose(int $id): JsonResponse
    {
        $purpose = \App\Models\CompanyLoanPurpose::query()->findOrFail($id);
        $purpose->update(['is_active' => false, 'updated_by_user_id' => Auth::id()]);
        return response()->json(['status' => true, 'message' => 'Company Loan purpose deactivated.']);
    }

    public function letter(int $id)
    {
        $loan = CompanyLoanRequest::query()->findOrFail($id);
        return $this->attachmentService->download($loan);
    }

    public function histories(int $id): JsonResponse
    {
        $rows = CompanyLoanRequest::query()->findOrFail($id)->histories()
            ->with('actorUser:id,fullname,username,uname')
            ->orderByDesc('created_at')->get()
            ->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ]);
        return response()->json(['status' => true, 'data' => $rows]);
    }
}
