<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAttachment;
use App\Services\GovernmentLoanActivationService;
use App\Services\GovernmentLoanAttachmentService;
use App\Services\GovernmentLoanQueryService;
use App\Services\GovernmentLoanScheduleCalculator;
use App\Services\GovernmentLoanAdminProcessingService;
use App\Services\PayrollDeductionScheduleService;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class GovernmentLoanController extends Controller
{
    public function __construct(
        private readonly GovernmentLoanActivationService $activation,
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly GovernmentLoanQueryService $query,
        private readonly GovernmentLoanAttachmentService $attachments,
        private readonly GovernmentLoanAdminProcessingService $processing,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
    ) {}
    public function index(): View { return view('pages.transaction.government_loans'); }
    public function list(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'agency_status' => ['nullable', Rule::in([
                GovernmentLoan::AGENCY_PENDING,
                GovernmentLoan::AGENCY_APPROVED,
                GovernmentLoan::AGENCY_DECLINED,
            ])],
        ]);
        $status = $filters['status'] ?? null;
        $rows = GovernmentLoan::query()->with(['employee', 'agency', 'loanType', 'departmentApprover'])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when(($filters['agency_status'] ?? null) && $filters['agency_status'] !== 'all', fn ($q) => $q->where('agency_status', $filters['agency_status']))
            ->latest('id')->get();
        return response()->json(['status' => true, 'data' => $rows->map(fn ($loan) => $this->query->payload($loan))->values()]);
    }
    public function show(int $id): JsonResponse { return response()->json(['status' => true, 'data' => $this->query->payload(GovernmentLoan::query()->findOrFail($id), true)]); }

    public function preview(Request $request): JsonResponse
    {
        $data = $this->scheduleTerms($request);
        $loanId = $request->validate(['government_loan_id' => ['required', 'integer', 'exists:government_loans,id']])['government_loan_id'];
        $loan = GovernmentLoan::query()->findOrFail($loanId);
        $start = new PayrollCutoff((int) $data['start_year'], (int) $data['start_month'], (int) $data['start_cutoff']);
        $this->cutoffSchedule->assertAvailableForEmployee((int) $loan->employee_id, $start, (string) $data['frequency']);
        $result = $data['calculator_mode'] === 'term'
            ? $this->calculator->fromTerm((string) $data['official_total_payable'], (int) $data['term_months'], $data['frequency'], $start)
            : $this->calculator->fromMonthlyAmount((string) $data['official_total_payable'], (string) $data['official_monthly_amortization'], $data['frequency'], $start);
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function availableStartCutoffs(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'frequency' => ['required', Rule::in(GovernmentLoanScheduleCalculator::FREQUENCIES)],
        ]);
        $loan = GovernmentLoan::query()->findOrFail($id);
        $available = $this->cutoffSchedule->availableCutoffsForEmployee(
            (int) $loan->employee_id, (int) $data['year'], (int) $data['month'], (string) $data['frequency'],
        );
        $released = collect([1, 2])->filter(fn (int $cutoff) => $this->cutoffSchedule->isReleasedForEmployee(
            (int) $loan->employee_id, new PayrollCutoff((int) $data['year'], (int) $data['month'], $cutoff),
        ))->values()->all();

        return response()->json([
            'status' => true,
            'data' => [
                'available_cutoffs' => array_map(fn (PayrollCutoff $cutoff) => ['cutoff' => $cutoff->cutoff, 'label' => $cutoff->cutoff === 1 ? '15th Cutoff' : '30th Cutoff'], $available),
                'released_cutoffs' => $released,
            ],
        ]);
    }

    public function estimate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'approved_principal' => ['required', 'numeric', 'gt:0'],
            'interest_rate_percent' => ['required', 'numeric', 'min:0'],
            'fees' => ['nullable', 'numeric', 'min:0'],
        ]);
        return response()->json(['status' => true, 'data' => $this->calculator->estimate(
            (string) $data['approved_principal'], (string) $data['interest_rate_percent'], (string) ($data['fees'] ?? '0.00')
        )]);
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $data = $this->terms($request);
        return response()->json(['status' => true, 'message' => 'Government Loan activated and canonical schedule created. Payroll deductions remain disabled until Phase 4.', 'data' => $this->query->payload($this->activation->activate($id, $data, (int) Auth::id()), true)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'agency_status' => ['required', Rule::in([GovernmentLoan::AGENCY_PENDING, GovernmentLoan::AGENCY_APPROVED, GovernmentLoan::AGENCY_DECLINED])],
            'agency_approved_at' => ['required_if:agency_status,approved', 'nullable', 'date'], 'certification_reference' => ['nullable', 'string', 'max:100'],
            'certification_remarks' => ['nullable', 'string', 'max:2000'], 'official_loan_reference' => ['nullable', 'string', 'max:100'],
            'approved_principal' => ['nullable', 'numeric', 'gt:0'], 'interest_rate_percent' => ['nullable', 'numeric', 'min:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'], 'fees' => ['nullable', 'numeric', 'min:0'], 'penalties' => ['nullable', 'numeric', 'min:0'],
            'prior_balance' => ['nullable', 'numeric', 'min:0'], 'official_total_payable' => ['nullable', 'numeric', 'gt:0'],
            'official_monthly_amortization' => ['nullable', 'numeric', 'gt:0'], 'frequency' => ['nullable', Rule::in(GovernmentLoanScheduleCalculator::FREQUENCIES)],
            'start_year' => ['nullable', 'integer', 'between:2000,2100'], 'start_month' => ['nullable', 'integer', 'between:1,12'], 'start_cutoff' => ['nullable', 'integer', 'in:1,2'],
        ]);
        $loan = GovernmentLoan::query()->findOrFail($id);
        $this->validateSavedStart($loan, $data);
        return response()->json(['status' => true, 'message' => 'Government Loan processing details saved.', 'data' => $this->query->payload($this->processing->update($id, $data, (int) Auth::id()), true)]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['cancellation_reason' => ['required', 'string', 'max:2000']])['cancellation_reason'];
        return response()->json(['status' => true, 'message' => 'Government Loan cancelled.', 'data' => $this->query->payload($this->activation->cancel($id, $reason))]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']])['rejection_reason'];
        return response()->json(['status' => true, 'message' => 'Government Loan disapproved.', 'data' => $this->query->payload($this->processing->reject($id, $reason))]);
    }

    public function attachment(int $loanId, int $attachmentId)
    {
        GovernmentLoan::query()->findOrFail($loanId);
        return $this->attachments->download(GovernmentLoanAttachment::query()->where('government_loan_id', $loanId)->findOrFail($attachmentId));
    }

    public function uploadAttachment(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['category' => ['required', Rule::in(GovernmentLoanAttachment::CATEGORIES)], 'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);
        $loan = GovernmentLoan::query()->findOrFail($id);
        $attachment = $this->attachments->store($loan, $request->file('attachment'), $data['category'], Auth::id());
        return response()->json(['status' => true, 'message' => 'Government Loan attachment uploaded.', 'data' => $attachment->only(['id','category','original_filename','mime_type','size_bytes'])]);
    }

    private function terms(Request $request): array
    {
        return $request->validate($this->scheduleRules() + [
            'agency_status' => ['required', Rule::in([GovernmentLoan::AGENCY_PENDING, GovernmentLoan::AGENCY_APPROVED, GovernmentLoan::AGENCY_DECLINED])],
            'agency_approved_at' => ['required_if:agency_status,approved', 'nullable', 'date'], 'certification_reference' => ['required', 'string', 'max:100'],
            'certification_remarks' => ['nullable', 'string', 'max:2000'], 'official_loan_reference' => ['nullable', 'string', 'max:100'],
            'approved_principal' => ['required', 'numeric', 'gt:0'], 'interest_rate_percent' => ['nullable', 'numeric', 'min:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'], 'fees' => ['nullable', 'numeric', 'min:0'],
            'penalties' => ['nullable', 'numeric', 'min:0'], 'prior_balance' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function scheduleTerms(Request $request): array
    {
        return $request->validate($this->scheduleRules());
    }

    private function scheduleRules(): array
    {
        return [
            'official_total_payable' => ['required', 'numeric', 'gt:0'],
            'official_monthly_amortization' => ['nullable', 'required_if:calculator_mode,monthly_amount', 'numeric', 'gt:0'],
            'calculator_mode' => ['required', Rule::in(['monthly_amount', 'term'])],
            'term_months' => ['nullable', 'required_if:calculator_mode,term', 'integer', 'between:1,1200'],
            'frequency' => ['required', Rule::in(GovernmentLoanScheduleCalculator::FREQUENCIES)],
            'start_year' => ['required', 'integer', 'between:2000,2100'],
            'start_month' => ['required', 'integer', 'between:1,12'],
            'start_cutoff' => ['required', 'integer', 'in:1,2'],
        ];
    }

    private function validateSavedStart(GovernmentLoan $loan, array $data): void
    {
        $year = $data['start_year'] ?? $loan->start_year;
        $month = $data['start_month'] ?? $loan->start_month;
        $cutoff = $data['start_cutoff'] ?? $loan->start_cutoff;
        $frequency = $data['frequency'] ?? $loan->frequency;
        if ($year === null || $month === null || $cutoff === null || $frequency === null) {
            return;
        }
        $this->cutoffSchedule->assertAvailableForEmployee(
            (int) $loan->employee_id,
            new PayrollCutoff((int) $year, (int) $month, (int) $cutoff),
            (string) $frequency,
        );
    }
}
