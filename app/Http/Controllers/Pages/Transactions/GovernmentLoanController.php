<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAttachment;
use App\Services\GovernmentLoanActivationService;
use App\Services\GovernmentLoanAttachmentService;
use App\Services\GovernmentLoanCoverageService;
use App\Services\GovernmentLoanQueryService;
use App\Services\GovernmentLoanScheduleCalculator;
use App\Services\GovernmentLoanAdminProcessingService;
use App\Services\PayrollDeductionScheduleService;
use App\Support\MoneyCents;
use App\Support\OrganizationFilterOptions;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanController extends Controller
{
    public function __construct(
        private readonly GovernmentLoanActivationService $activation,
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly GovernmentLoanCoverageService $coverage,
        private readonly GovernmentLoanQueryService $query,
        private readonly GovernmentLoanAttachmentService $attachments,
        private readonly GovernmentLoanAdminProcessingService $processing,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
    ) {}

    public function index(): View
    {
        return view('pages.transaction.government_loans', OrganizationFilterOptions::viewData());
    }

    public function list(Request $request): JsonResponse
    {
        foreach (['status', 'agency_status', 'search'] as $filter) {
            $value = $request->input($filter);
            if (is_string($value) && trim($value) === '') {
                $request->merge([$filter => null]);
            }
        }

        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                'all',
                'pending',
                GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
                GovernmentLoan::STATUS_PENDING_ADMIN,
                GovernmentLoan::STATUS_ACTIVE,
                GovernmentLoan::STATUS_COMPLETED,
                GovernmentLoan::STATUS_REJECTED,
                GovernmentLoan::STATUS_CANCELLED,
            ])],
            'agency_status' => ['nullable', Rule::in([
                'all',
                GovernmentLoan::AGENCY_PENDING,
                GovernmentLoan::AGENCY_APPROVED,
                GovernmentLoan::AGENCY_DECLINED,
            ])],
            'search' => ['nullable', 'string', 'max:100'],
            ...OrganizationFilterOptions::rules(),
        ]);
        $status = $filters['status'] ?? GovernmentLoan::STATUS_PENDING_ADMIN;
        $agencyStatus = $filters['agency_status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));
        if ($agencyStatus === 'all') {
            $agencyStatus = null;
        }
        $rows = OrganizationFilterOptions::applyToEmployeeRelation(
            GovernmentLoan::query()->with(['employee', 'agency', 'loanType', 'departmentApprover']),
            $filters,
        )
            ->when($status === 'pending', fn ($q) => $q->whereIn('status', [
                GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
                GovernmentLoan::STATUS_PENDING_ADMIN,
            ]))
            ->when($status && ! in_array($status, ['all', 'pending'], true), fn ($q) => $q->where('status', $status))
            ->when($agencyStatus !== null, fn ($q) => $q->where('agency_status', $agencyStatus))
            ->when($search !== '', function ($q) use ($search): void {
                $like = "%{$search}%";
                $q->where(function ($query) use ($like): void {
                    $query->where('application_reference', 'like', $like)
                        ->orWhere('official_loan_reference', 'like', $like)
                        ->orWhere('employee_name_snapshot', 'like', $like)
                        ->orWhereHas('employee', function ($employeeQuery) use ($like): void {
                            $employeeQuery->where(function ($query) use ($like): void {
                                $query->where('ecode', 'like', $like)
                                    ->orWhere('fname', 'like', $like)
                                    ->orWhere('mname', 'like', $like)
                                    ->orWhere('lname', 'like', $like);
                            });
                        })
                        ->orWhereHas('agency', function ($agencyQuery) use ($like): void {
                            $agencyQuery->where(function ($query) use ($like): void {
                                $query->where('name', 'like', $like)
                                    ->orWhere('code', 'like', $like);
                            });
                        })
                        ->orWhereHas('loanType', function ($loanTypeQuery) use ($like): void {
                            $loanTypeQuery->where(function ($query) use ($like): void {
                                $query->where('name', 'like', $like)
                                    ->orWhere('code', 'like', $like);
                            });
                        });
                });
            })
            ->latest('id')->get();
        return response()->json(['status' => true, 'data' => $rows->map(fn ($loan) => $this->query->payload($loan))->values()]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->query->payload(GovernmentLoan::query()->findOrFail($id), true)]);
    }

    public function preview(Request $request): JsonResponse
    {
        $loanId = $request->validate(['government_loan_id' => ['required', 'integer', 'exists:government_loans,id']])['government_loan_id'];
        $data = $this->scheduleTerms($request);
        $loan = GovernmentLoan::query()->findOrFail($loanId);
        $this->assertStructuredAmountRules($loan, $data);
        $result = $this->coverage->build((int) $loan->employee_id, $data, now(config('app.timezone', 'Asia/Manila')));
        return response()->json(['status' => true, 'data' => $result]);
    }

    /** Legacy endpoint retained for clients that still request manual regular periods. */
    public function availableStartCutoffs(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'frequency' => ['required', Rule::in(GovernmentLoanScheduleCalculator::FREQUENCIES)],
        ]);
        $loan = GovernmentLoan::query()->findOrFail($id);
        $available = $this->cutoffSchedule->availableCutoffsForEmployee(
            (int) $loan->employee_id,
            (int) $data['year'],
            (int) $data['month'],
            (string) $data['frequency'],
        );
        $released = collect([1, 2])->filter(fn (int $cutoff) => $this->cutoffSchedule->isReleasedForEmployee(
            (int) $loan->employee_id,
            new PayrollCutoff((int) $data['year'], (int) $data['month'], $cutoff),
        ))->values()->all();

        return response()->json([
            'status' => true,
            'data' => [
                'available_cutoffs' => array_map(fn (PayrollCutoff $cutoff) => [
                    'cutoff' => $cutoff->cutoff,
                    'label' => $cutoff->cutoff === 1 ? '15th Cut-off' : '30th Cut-off',
                ], $available),
                'released_cutoffs' => $released,
            ],
        ]);
    }

    public function estimate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'government_loan_id' => ['nullable', 'integer', 'exists:government_loans,id'],
            'approved_principal' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'interest_rate_percent' => ['required', 'numeric', 'min:0'],
            'fees' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
        if (! empty($data['government_loan_id'])) {
            $loan = GovernmentLoan::query()->findOrFail((int) $data['government_loan_id']);
            $this->assertApprovedAmount($loan, $data['approved_principal']);
        }
        return response()->json(['status' => true, 'data' => $this->calculator->estimate(
            (string) $data['approved_principal'],
            (string) $data['interest_rate_percent'],
            (string) ($data['fees'] ?? '0.00'),
        )]);
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $data = $this->terms($request);
        return response()->json([
            'status' => true,
            'message' => 'Government Loan activated and canonical schedule created.',
            'data' => $this->query->payload($this->activation->activate($id, $data, (int) Auth::id()), true),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $this->terms($request);
        return response()->json([
            'status' => true,
            'message' => 'Government Loan processing details saved.',
            'data' => $this->query->payload($this->processing->update($id, $data, (int) Auth::id()), true),
        ]);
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
        $data = $request->validate([
            'category' => ['required', Rule::in(GovernmentLoanAttachment::CATEGORIES)],
            'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $loan = GovernmentLoan::query()->findOrFail($id);
        $attachment = $this->attachments->store($loan, $request->file('attachment'), $data['category'], Auth::id());
        return response()->json(['status' => true, 'message' => 'Government Loan attachment uploaded.', 'data' => $attachment->only(['id', 'category', 'original_filename', 'mime_type', 'size_bytes'])]);
    }

    private function terms(Request $request): array
    {
        return $this->scheduleTerms($request) + $request->validate([
            'interest_rate_percent' => ['nullable', 'numeric', 'min:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'fees' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'penalties' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'prior_balance' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
    }

    private function scheduleTerms(Request $request): array
    {
        $data = $request->validate($this->scheduleRules());
        $loan = GovernmentLoan::query()->findOrFail((int) $data['government_loan_id']);
        if ($data['coverage_type'] === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH
            && $loan->coverage_type !== GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
            throw ValidationException::withMessages([
                'coverage_type' => 'The 15th & 30th of the Month frequency is legacy-only and cannot be selected for a new Government Loan configuration.',
            ]);
        }
        $this->assertStructuredAmountRules($loan, $data);
        $this->calculator->normalizePeriods((string) $data['coverage_type'], (array) ($data['selected_periods'] ?? []));
        if ($data['coverage_type'] === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH && ! empty($data['selected_periods'])) {
            throw ValidationException::withMessages(['selected_periods' => 'The 15th & 30th of the Month option does not use atomic period selections.']);
        }
        $data['planned_end_mode'] = $data['planned_end_mode'] ?? 'auto';
        if ($data['planned_end_mode'] === 'auto') {
            if ($data['calculator_mode'] === 'monthly_amount' && blank($data['official_monthly_amortization'] ?? null)) {
                throw ValidationException::withMessages(['official_monthly_amortization' => 'Monthly Amortization is required when Calculated End is selected.']);
            }
            if ($data['calculator_mode'] === 'term' && blank($data['term_months'] ?? null)) {
                throw ValidationException::withMessages(['term_months' => 'Term is required when Calculated End is selected.']);
            }
        }
        return $data;
    }

    private function scheduleRules(): array
    {
        return [
            'government_loan_id' => ['required', 'integer', 'exists:government_loans,id'],
            'approved_principal' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'official_total_payable' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'calculator_mode' => ['required', Rule::in(['monthly_amount', 'term'])],
            'official_monthly_amortization' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'term_months' => ['nullable', 'integer', 'between:1,1200'],
            'coverage_type' => ['required', Rule::in([GovernmentLoanScheduleCalculator::COVERAGE_CUTOFF, GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY, GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH])],
            'selected_periods' => ['nullable', 'array'],
            'selected_periods.*' => ['integer'],
            'auto_start_period' => ['sometimes', 'boolean'],
            'start_month' => ['nullable', 'date_format:Y-m', 'required_if:auto_start_period,0'],
            'start_pay_period' => ['nullable', 'integer', 'between:1,4', 'required_if:auto_start_period,0'],
            'planned_end_mode' => ['nullable', Rule::in(['auto', 'fixed'])],
            'planned_end_year' => ['nullable', 'required_if:planned_end_mode,fixed', 'integer', 'between:2000,2100'],
            'planned_end_month' => ['nullable', 'required_if:planned_end_mode,fixed', 'integer', 'between:1,12'],
            'planned_end_payroll_period' => ['nullable', 'integer', 'between:1,8'],
        ];
    }

    private function assertStructuredAmountRules(GovernmentLoan $loan, array $data): void
    {
        $this->assertApprovedAmount($loan, $data['approved_principal'] ?? null);
        try {
            $totalCents = MoneyCents::fromDecimal($data['official_total_payable'] ?? '0');
            $approvedCents = MoneyCents::fromDecimal($data['approved_principal'] ?? '0');
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['official_total_payable' => $e->getMessage()]);
        }
        if ($totalCents < $approvedCents) {
            throw ValidationException::withMessages(['official_total_payable' => 'Total Loan Amount with Interest must be at least the Approved Loan Amount.']);
        }
    }

    private function assertApprovedAmount(GovernmentLoan $loan, mixed $approved): void
    {
        try {
            $approvedCents = MoneyCents::fromDecimal($approved ?? '0');
            $requestedCents = MoneyCents::fromDecimal($loan->requested_principal);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['approved_principal' => $e->getMessage()]);
        }
        if ($approvedCents <= 0 || $approvedCents > $requestedCents) {
            throw ValidationException::withMessages(['approved_principal' => 'Approved Loan Amount must be greater than zero and no more than the Requested Loan Amount.']);
        }
    }
}
