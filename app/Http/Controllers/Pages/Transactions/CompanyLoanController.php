<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\CompanyLoanAdditionalDeductionRequest;
use App\Models\DeductionModel;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\System\ActivityLogger;
use App\Services\CompanyLoanAttachmentService;
use App\Services\CompanyLoanHistoryService;
use App\Services\CompanyLoanAdditionalDeductionService;
use App\Support\OrganizationFilterOptions;
use App\Services\CashAdvanceCanonicalScheduleService;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyLoanController extends Controller
{
    // PayrollCutoff and WeeklyPayrollPeriod support schedule years through 2100.
    // This is the calendar boundary, not a Company Loan term policy limit.
    private const MAX_SUPPORTED_SCHEDULE_YEAR = 2100;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly CashAdvanceCanonicalScheduleService $canonicalSchedule,
        private readonly CompanyLoanAttachmentService $attachmentService,
        private readonly CompanyLoanHistoryService $historyService,
        private readonly CompanyLoanAdditionalDeductionService $additionalDeductionService,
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
            ...OrganizationFilterOptions::rules(),
        ]);
        $status = $validated['status'] ?? 'all';

        $query = OrganizationFilterOptions::applyToEmployeeRelation(CompanyLoanRequest::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,dept,branch',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'deduction:id,name',
                'departmentApprover',
                'departmentApprovedBy',
                'payrollLoan',
                'additionalDeductionRequests',
            ])
            ->when($status === 'pending', fn ($query) => $this->whereReadyForHrReview($query))
            ->when($status === 'approved', fn ($query) => $query->where('status', 'approved'))
            ->when($status === 'rejected', fn ($query) => $query->where('status', 'rejected')), $validated);

        $rows = $query->latest('id')->get()
            ->map(function (CompanyLoanRequest $loan): array {
                $employee = $loan->employee;
                $balance = $this->additionalDeductionService->summary($loan);

                return [
                    'id' => (int) $loan->id,
                    'employee_id' => (int) $loan->employee_id,
                    'employee_code' => $employee?->ecode ?? '',
                    'employee_name' => $employee
                        ? trim($employee->lname . ', ' . $employee->fname . ' ' . ($employee->mname ?? ''))
                        : 'Unknown employee',
                    'department' => $employee?->department?->name ?? '',
                    'branch' => $employee?->branchDetail?->name ?? '',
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
                    'department_approved_by_name' => $loan->departmentApprovedBy?->full_name,
                    'department_approved_at' => optional($loan->department_approved_at)->format('M d, Y h:i A'),
                    'department_approval_remarks' => $loan->department_approval_remarks,
                    'status' => $loan->status,
                    'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
                    'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
                    'approved_term_months' => $loan->approved_term_months,
                    'approved_at' => optional($loan->approved_at)->format('M d, Y h:i A'),
                    'deduction_id' => $loan->deduction_id,
                    'deduction_name' => $loan->deduction?->name,
                    'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
                    'paid_amount' => $balance['paid_amount'],
                    'remaining_balance' => $balance['remaining_balance'],
                    'base_deduction_per_payroll' => $balance['base_deduction'],
                    'additional_recurring_deduction' => $balance['current_additional_deduction'],
                    'effective_recurring_deduction' => $balance['effective_deduction'],
                    'successful_deduction_count' => $balance['successful_deduction_count'],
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
            ->where('department_approval_status', 'approved');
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
            'approved_term_months' => ['required', 'integer', 'min:1'],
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
            $this->maximumSupportedTermMonths($this->firstEligibleStart($loan, $validated['coverage_type'], $canonicalPeriods, $manualStart)),
        );

        return response()->json(['status' => true, 'data' => [
            'start' => $plan['start'],
            'end' => $plan['end'],
            'installment_count' => $plan['installments'],
            'regular_amortization' => $plan['regular_amortization'],
            'final_amortization' => $plan['final_amortization'],
            'monthly_amortization' => round((float) $validated['approved_amount'] / (int) $validated['approved_term_months'], 2),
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
                1,
            );
            $options = [
                'available' => true,
                'maximum_term_months' => $this->maximumSupportedTermMonths($plan['start']),
                'first_eligible_period' => $plan['start'],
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
            'approved_term_months' => ['required', 'integer', 'min:1'],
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
            $this->maximumSupportedTermMonths($this->firstEligibleStart(
                CompanyLoanRequest::query()->findOrFail($id),
                $validated['coverage_type'],
                $storagePeriods,
                $manualStart,
            )),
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
                || $requestRow->department_approval_status !== 'approved'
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

            $scheduleRows = [];
            foreach ($plan['occurrences'] as $index => $occurrence) {
                $installment = $index === count($plan['occurrences']) - 1
                    ? (float) $plan['final_amortization']
                    : (float) $plan['regular_amortization'];
                $scheduleRows[] = [
                    'emloan' => (int) $loan->id,
                    'lperiod' => (int) ($occurrence['payroll_period'] ?? $occurrence['display_period']),
                    'lmnth' => (int) $occurrence['month'],
                    'lyr' => (int) $occurrence['year'],
                    'amortization' => $installment,
                    'base_amortization' => $installment,
                ];
            }
            foreach (array_chunk($scheduleRows, 1000) as $scheduleChunk) {
                EmLoanScheduleModel::query()->insert($scheduleChunk);
            }

            $frequency = (string) $plan['deduction_frequency'];
            $charge = EmployeeAccountCharge::query()->create([
                'employee_id' => (int) $requestRow->employee_id,
                'source_type' => EmployeeAccountCharge::SOURCE_COMPANY_LOAN,
                'source_id' => (int) $requestRow->id,
                'deduction_id' => (int) $validated['deduction_id'],
                'original_amount' => (float) $requestRow->requested_amount,
                'approved_amount' => $approvedAmount,
                'paid_amount' => 0,
                'remaining_balance' => $approvedAmount,
                'deduction_per_payroll' => (float) $plan['regular_amortization'],
                'amortization_basis' => 'canonical_term',
                'number_of_payments' => (int) $plan['installments'],
                'successful_deduction_count' => 0,
                'skipped_payroll_count' => 0,
                'additional_recurring_deduction' => 0,
                'carryover_amount' => 0,
                'deduction_interval_days' => $frequency === EmployeeAccountCharge::FREQUENCY_WEEKLY ? 7 : 15,
                'deduction_frequency' => $frequency,
                'schedule_mode' => 'canonical_cutoff',
                'start_month' => (int) $plan['start']['month'],
                'start_year' => (int) $plan['start']['year'],
                'start_pay_period' => (int) $plan['start']['display_period'],
                'end_month' => (int) $plan['end']['month'],
                'end_year' => (int) $plan['end']['year'],
                'end_pay_period' => (int) $plan['end']['display_period'],
                'status' => EmployeeAccountCharge::STATUS_APPROVED,
                'authorized_for_deduction' => true,
                'authorized_at' => $requestRow->authorized_at,
                'authorized_by_user_id' => $requestRow->authorized_by_user_id,
                'approved_by_user_id' => Auth::id(),
                'approved_at' => now(),
                'remarks' => isset($validated['remarks']) ? trim($validated['remarks']) : null,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            $chargeScheduleRows = [];
            $chargeRemaining = $approvedAmount;
            foreach ($plan['occurrences'] as $index => $occurrence) {
                $installment = $index === count($plan['occurrences']) - 1
                    ? (float) $plan['final_amortization']
                    : (float) $plan['regular_amortization'];
                $chargeRemaining = round(max(0, $chargeRemaining - $installment), 2);
                $chargeScheduleRows[] = [
                    'employee_account_charge_id' => (int) $charge->id,
                    'payroll_month' => (int) $occurrence['month'],
                    'payroll_year' => (int) $occurrence['year'],
                    'payroll_period' => (int) $occurrence['payroll_period'],
                    'installment_sequence' => $index + 1,
                    'scheduled_deduction_date' => $occurrence['canonical_date'],
                    'payroll_coverage_type' => $coverageType,
                    'scheduled_amount' => $installment,
                    'normal_amount' => $installment,
                    'projected_additional_amount' => 0,
                    'projected_total_amount' => $installment,
                    'carryover_before' => 0,
                    'deducted_amount' => 0,
                    'remaining_after' => $chargeRemaining,
                    'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                    'due_date' => $occurrence['canonical_date'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            foreach (array_chunk($chargeScheduleRows, 1000) as $scheduleChunk) {
                EmployeeAccountChargeSchedule::query()->insert($scheduleChunk);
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
                || $requestRow->department_approval_status !== 'approved'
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

    public function additionalDeductionRequests(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
            ...OrganizationFilterOptions::rules(),
        ]);
        $items = CompanyLoanAdditionalDeductionRequest::query()
            ->with(['employee:id,ecode,fname,mname,lname', 'companyLoan.additionalDeductionRequests', 'companyLoan.payrollLoan'])
            ->when(($filters['status'] ?? 'pending') !== 'all', fn ($query) => $query->where('status', $filters['status'] ?? 'pending'))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->whereHas('employee', fn ($employee) => $employee->where('branch', (int) $branchId)))
            ->when($filters['department_id'] ?? null, fn ($query, $departmentId) => $query->whereHas('employee', fn ($employee) => $employee->where('dept', (int) $departmentId)))
            ->latest('id')->limit(1000)->get()
            ->map(function (CompanyLoanAdditionalDeductionRequest $item): array {
                $loan = $item->companyLoan;
                $summary = $loan ? $this->additionalDeductionService->summary($loan) : [];
                $employee = $item->employee;

                return [
                    'id' => (int) $item->id,
                    'company_loan_request_id' => (int) $item->company_loan_request_id,
                    'emloan_id' => (int) $item->emloan_id,
                    'employee_id' => (int) $item->employee_id,
                    'employee_code' => $employee?->ecode ?? '',
                    'employee_name' => $employee ? trim($employee->lname.', '.$employee->fname.' '.($employee->mname ?? '')) : 'Unknown employee',
                    'approved_loan_amount' => (float) ($loan?->approved_amount ?? 0),
                    'remaining_balance' => (float) ($summary['remaining_balance'] ?? 0),
                    'base_deduction' => (float) ($summary['base_deduction'] ?? 0),
                    'current_additional_deduction' => (float) ($summary['current_additional_deduction'] ?? 0),
                    'requested_amount' => (float) $item->requested_amount,
                    'requested_effective_period' => $item->requested_effective_period,
                    'requested_effective_period_label' => $this->additionalDeductionService->periodLabel($item->requested_effective_period),
                    'requested_at' => optional($item->created_at)->format('Y-m-d H:i:s'),
                    'employee_reason' => $item->employee_reason,
                    'status' => $item->status,
                    'approved_amount' => $item->approved_amount !== null ? (float) $item->approved_amount : null,
                    'approved_effective_period_label' => $this->additionalDeductionService->periodLabel($item->approved_effective_period),
                    'rejection_reason' => $item->rejection_reason,
                    'reviewer_remarks' => $item->reviewer_remarks,
                ];
            });

        return response()->json(['status' => true, 'data' => $items]);
    }

    public function additionalDeductionCutoffs(int $id): JsonResponse
    {
        $item = CompanyLoanAdditionalDeductionRequest::query()->with('companyLoan')->findOrFail($id);
        $periods = $item->companyLoan ? $this->additionalDeductionService->eligiblePeriods($item->companyLoan) : [];

        return response()->json([
            'status' => true,
            'data' => $periods,
            'requested_period' => $item->requested_effective_period,
            'requested_period_label' => $this->additionalDeductionService->periodLabel($item->requested_effective_period),
            'employee_reason' => $item->employee_reason,
        ]);
    }

    public function approveAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'gt:0'],
            'approved_effective_period' => ['required', 'regex:/^\\d{4}-\\d{2}-[124567]$/'],
            'reviewer_remarks' => ['nullable', 'string', 'max:4000'],
        ]);
        $item = $this->additionalDeductionService->hrReview(
            CompanyLoanAdditionalDeductionRequest::findOrFail($id), true,
            isset($data['approved_amount']) ? (float) $data['approved_amount'] : null,
            $data['approved_effective_period'], null, $data['reviewer_remarks'] ?? null,
        );

        return response()->json(['status' => true, 'message' => 'Additional Company Loan deduction approved.', 'data' => $item]);
    }

    public function rejectAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:4000'],
            'reviewer_remarks' => ['nullable', 'string', 'max:4000'],
        ]);
        $item = $this->additionalDeductionService->hrReview(
            CompanyLoanAdditionalDeductionRequest::findOrFail($id), false, null, null,
            $data['rejection_reason'], $data['reviewer_remarks'] ?? null,
        );

        return response()->json(['status' => true, 'message' => 'Additional Company Loan deduction disapproved.', 'data' => $item]);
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

    public function projectedAmortization(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $companyLoan = CompanyLoanRequest::query()->with('payrollLoan')->findOrFail($id);
        $payrollLoan = $companyLoan->payrollLoan;
        if ($companyLoan->status !== 'approved' || ! $payrollLoan) {
            return response()->json(['status' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 0, 'last_page' => 1]]);
        }

        if ($this->additionalDeductionService->accountChargeForRequest($companyLoan)) {
            $projection = $this->additionalDeductionService->projectedAccountChargeRows($companyLoan);
            $perPage = 50;
            $totalRows = count($projection);
            $lastPage = max(1, (int) ceil($totalRows / $perPage));
            $page = min((int) ($validated['page'] ?? 1), $lastPage);
            return response()->json(['status' => true, 'data' => array_slice($projection, ($page - 1) * $perPage, $perPage), 'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $totalRows,
                'last_page' => $lastPage,
            ]]);
        }

        $today = Carbon::now('Asia/Manila')->startOfDay();
        $scheduled = EmLoanScheduleModel::query()
            ->where('emloan', (int) $payrollLoan->id)
            ->whereIn('lperiod', [1, 2, 4, 5, 6, 7])
            ->where(function ($query) use ($today): void {
                $query->where('lyr', '>', $today->year)
                    ->orWhere(fn ($sameYear) => $sameYear->where('lyr', $today->year)->where('lmnth', '>=', $today->month));
            })
            ->orderBy('lyr')->orderBy('lmnth')->orderBy('lperiod')
            ->get(['id', 'amortization', 'base_amortization', 'lmnth', 'lyr', 'lperiod']);
        $releasedPeriodKeys = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('payrelease')) {
            $releasedQuery = DB::table('payrelease')
                ->where('emid', (int) $payrollLoan->employee)
                ->where('lnid', (int) $payrollLoan->id)
                ->where('payid', (int) $payrollLoan->deduction)
                ->where('paytype', 5);
            if (\Illuminate\Support\Facades\Schema::hasColumn('payrelease', 'payrel')) {
                $releasedQuery->where('payrel', 1);
            }
            $releasedPeriodKeys = $releasedQuery->get(['lyr', 'lmnth', 'payprd'])
                ->map(fn ($row): string => sprintf('%04d-%02d-%d', (int) $row->lyr, (int) $row->lmnth, (int) $row->payprd))
                ->flip();
        }
        $future = $scheduled->map(function (EmLoanScheduleModel $schedule) use ($today, $releasedPeriodKeys): ?array {
            $year = (int) $schedule->lyr;
            $month = (int) $schedule->lmnth;
            $period = (int) $schedule->lperiod;
            $releasePeriod = $period >= 4 && $period <= 7 ? $period - 3 : $period;
            if ($releasedPeriodKeys->has(sprintf('%04d-%02d-%d', $year, $month, $releasePeriod))) return null;
            if (in_array($period, [1, 2], true)) {
                $payrollPeriod = new PayrollCutoff($year, $month, $period);
            } elseif ($period >= 4 && $period <= 7) {
                $payrollPeriod = new WeeklyPayrollPeriod($year, $month, $period - 3);
            } else {
                return null;
            }
            $date = $payrollPeriod->canonicalDate();
            if (! $date || Carbon::parse($date, 'Asia/Manila')->startOfDay()->lt($today)) return null;

            return ['schedule' => $schedule, 'label' => $payrollPeriod->label()];
        })->filter()->values();
        $remaining = $this->additionalDeductionService->remainingBalance($payrollLoan);
        $projection = [];
        foreach ($future as $period) {
            if ($remaining <= 0) break;
            $schedule = $period['schedule'];
            $total = round(min($remaining, max(0, (float) $schedule->amortization)), 2);
            if ($total <= 0) continue;
            $base = round(min($total, max(0, (float) ($schedule->base_amortization ?? $schedule->amortization))), 2);
            $additional = round(max(0, $total - $base), 2);
            $remaining = round(max(0, $remaining - $total), 2);
            $projection[] = [
                'payroll_cutoff_label' => $period['label'],
                'base_amount' => $base,
                'additional_amount' => $additional,
                'projected_total' => $total,
                'remaining_after' => $remaining,
                'status' => 'projected',
            ];
        }

        $perPage = 50;
        $totalRows = count($projection);
        $lastPage = max(1, (int) ceil($totalRows / $perPage));
        $page = min((int) ($validated['page'] ?? 1), $lastPage);
        $rows = array_slice($projection, ($page - 1) * $perPage, $perPage);

        return response()->json(['status' => true, 'data' => $rows, 'meta' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $totalRows,
            'last_page' => $lastPage,
        ]]);
    }

    private function firstEligibleStart(
        CompanyLoanRequest $loan,
        string $coverageType,
        array $selectedPeriods,
        PayrollCutoff|WeeklyPayrollPeriod $manualStart,
    ): array
    {
        $first = $this->canonicalSchedule->calculate(
            (int) $loan->employee_id,
            1.00,
            $coverageType,
            $selectedPeriods,
            1,
            now(),
            $manualStart,
            true,
            1,
        );

        return $first['start'];
    }

    private function maximumSupportedTermMonths(array $start): int
    {
        // Payroll schedules are stored as year/month periods. Let Company Loans
        // run for the full representable calendar range instead of imposing the
        // shorter Cash Advance term window or an arbitrary month-count ceiling.
        return max(1, ((self::MAX_SUPPORTED_SCHEDULE_YEAR - (int) $start['year'] + 1) * 12) + (1 - (int) $start['month']));
    }
}
