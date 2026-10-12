<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\EmLoanModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanSchedule;
use App\Models\PayrollDeductionArrear;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\CompanyLoanAdditionalDeductionService;
use App\Services\GovernmentLoanCoverageService;
use App\Services\GovernmentLoanQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeePayablesController extends Controller
{
    public function __construct(
        private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService,
        private readonly CompanyLoanAdditionalDeductionService $companyLoanAdditionalDeductionService,
        private readonly GovernmentLoanCoverageService $governmentLoanCoverage,
        private readonly GovernmentLoanQueryService $governmentLoans,
    )
    {
        $this->middleware('permission:view employee payables');
    }

    public function index(): View
    {
        return view('pages.employee_page.payables.index', [
            'canRequestCompanyLoanAdditionalDeduction' => Auth::user()?->can('employee company loan additional deduction request') ?? false,
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charges = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions.schedule', 'additionalDeductionRequests'])
            ->where('employee_id', $employee->id)
            ->where('source_type', '<>', EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            ->orderByDesc('id')
            ->get();

        $loans = $this->loanPayables($employee);
        $governmentLoans = $this->governmentLoanPayables($employee);
        $rows = collect($charges->map(fn (EmployeeAccountCharge $charge) => $this->chargePayload($charge))->all())
            ->concat($loans)
            ->concat($governmentLoans)
            ->values();

        return response()->json([
            'status' => true,
            'summary' => [
                'total_loan_amount' => round((float) $loans->sum('approved_amount'), 2),
                'total_government_loan_amount' => round((float) $governmentLoans->sum('approved_amount'), 2),
                'total_cash_advance_amount' => round((float) $charges->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)->sum('approved_amount'), 2),
                'total_account_charge_amount' => round((float) $charges->where('source_type', EmployeeAccountCharge::SOURCE_GENERAL_CHARGE)->sum('approved_amount'), 2),
                'total_payable_amount' => round((float) $charges->sum('approved_amount') + (float) $loans->sum('approved_amount') + (float) $governmentLoans->sum('approved_amount'), 2),
                'total_paid' => round((float) $charges->sum('paid_amount') + (float) $loans->sum('paid_amount') + (float) $governmentLoans->sum('paid_amount'), 2),
                'remaining_balance' => round((float) $charges->sum('remaining_balance') + (float) $loans->sum('remaining_balance') + (float) $governmentLoans->sum('remaining_balance'), 2),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charge = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions', 'histories.actorUser', 'additionalDeductionRequests'])
            ->where('employee_id', $employee->id)
            ->whereKey($id)
            ->first();

        if (!$charge) {
            return response()->json([
                'status' => false,
                'message' => 'Payable record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->chargePayload($charge, true),
        ]);
    }

    public function requestAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:0.01'],
            'requested_effective_cutoff' => ['required', 'regex:/^\d{4}-\d{2}-[12]$/'],
            'authorization_confirmed' => ['accepted'],
            'employee_reason' => ['required', 'string', 'max:4000'],
        ]);
        $charge = EmployeeAccountCharge::query()->whereKey($id)->firstOrFail();
        $created = $this->additionalDeductionService->request($charge, (int) $employee->id, $validated);
        return response()->json(['status' => true, 'message' => 'Additional deduction request submitted.', 'data' => $created]);
    }

    public function additionalDeductionCutoffs(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->additionalDeductionService->eligibleCutoffs($charge)]);
    }

    public function showLoan(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $loan = EmLoanModel::query()
            ->with('deductionDetail:id,name')
            ->where('employee', $employee->id)
            ->whereKey($id)
            ->first();

        if (!$loan) {
            return response()->json([
                'status' => false,
                'message' => 'Loan payable record not found.',
            ], 404);
        }

        $companyLoan = CompanyLoanRequest::query()
            ->with(['additionalDeductionRequests', 'payrollLoan'])
            ->where('employee_id', $employee->id)
            ->where('emloan_id', $loan->id)
            ->first();

        return response()->json([
            'status' => true,
            'data' => $this->loanPayload($loan, true, $companyLoan),
        ]);
    }

    public function showGovernmentLoan(int $id): JsonResponse
    {
        $loan = GovernmentLoan::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->whereIn('status', [GovernmentLoan::STATUS_ACTIVE, GovernmentLoan::STATUS_COMPLETED])
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->governmentLoanPayload($loan, true)]);
    }

    private function chargePayload(EmployeeAccountCharge $charge, bool $withDetails = false): array
    {
        $projectedSchedules = $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
            ? $this->additionalDeductionService->projectedScheduleRows($charge)
            : $charge->schedules;
        $openArrearsBySchedule = $this->openAccountChargeArrearsBySchedule($charge);
        $openArrearScheduleIds = $openArrearsBySchedule->keys()->map(fn ($id): int => (int) $id);
        $nextSchedule = $projectedSchedules
            ->whereIn('status', ['pending', 'partial'])
            ->reject(fn (EmployeeAccountChargeSchedule $schedule): bool => $openArrearScheduleIds->contains((int) $schedule->id))
            ->sortBy(fn ($schedule) => $schedule->scheduled_deduction_date?->timestamp ?? PHP_INT_MAX)
            ->first();
        $openArrearAmount = round((float) $openArrearsBySchedule->sum(fn (array $arrear): float => $arrear['amount']), 2);
        $nextDeductionAmount = $nextSchedule
            ? round(min(
                (float) $charge->remaining_balance,
                max(0, (float) $nextSchedule->scheduled_amount - (float) $nextSchedule->deducted_amount)
                    + (float) ($nextSchedule->projected_additional_amount ?? 0)
                    + $openArrearAmount,
            ), 2)
            : (float) $charge->deduction_per_payroll;

        $payload = [
            'id' => (int) $charge->id,
            'record_type' => 'account_charge',
            'source_type' => $charge->source_type,
            'deduction_name' => $charge->deduction?->name ?? '',
            'approved_amount' => (float) $charge->approved_amount,
            'paid_amount' => (float) $charge->paid_amount,
            'remaining_balance' => (float) $charge->remaining_balance,
            'deduction_per_payroll' => $nextDeductionAmount,
            'additional_recurring_deduction' => (float) ($charge->additional_recurring_deduction ?? 0),
            'carryover_amount' => (float) ($charge->carryover_amount ?? 0),
            'deduction_interval_days' => (int) ($charge->deduction_interval_days ?? 0),
            'deduction_frequency' => $charge->resolvedDeductionFrequency(),
            'deduction_frequency_label' => $charge->deductionFrequencyLabel(),
            'start_deduction_date' => optional($charge->start_deduction_date)->format('Y-m-d'),
            'successful_deduction_count' => (int) ($charge->successful_deduction_count ?? 0),
            'skipped_payroll_count' => (int) ($charge->skipped_payroll_count ?? 0),
            'effective_recurring_deduction' => $nextDeductionAmount,
            'additional_deduction_effective_date' => optional($charge->additional_deduction_effective_date)->format('Y-m-d'),
            'additional_deduction_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($charge->additional_deduction_effective_date),
            'projected_remaining_payment_count' => $projectedSchedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->count(),
            'projected_completion_date' => $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
                ? $this->additionalDeductionService->projectedCompletionLabel($charge)
                : ($charge->schedule_mode === 'canonical_cutoff'
                    ? $charge->endCutoffLabel()
                    : optional($charge->schedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->sortByDesc('scheduled_deduction_date')->first()?->scheduled_deduction_date)->format('Y-m-d')),
            'status' => $charge->status,
            'next_deduction_period' => $nextSchedule
                ? ($charge->schedule_mode === 'canonical_cutoff'
                    ? $nextSchedule->payrollCutoffLabel()
                    : ($nextSchedule->scheduled_deduction_date?->format('Y-m-d') ?? ''))
                : '',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $nextScheduleId = (int) ($nextSchedule?->id ?? 0);
        $payload['schedules'] = $projectedSchedules->map(function ($schedule) use ($openArrearsBySchedule, $openArrearAmount, $nextScheduleId, $charge): array {
            $arrear = $openArrearsBySchedule->get((int) $schedule->id);
            $carryoverAmount = (int) $schedule->id === $nextScheduleId ? $openArrearAmount : 0.0;
            $baseAmount = (float) $schedule->scheduled_amount;
            $additionalAmount = (float) ($schedule->projected_additional_amount ?? 0);
            $isDeferred = $arrear !== null;

            return [
                'period' => $schedule->payrollCutoffLabel(),
                'installment_sequence' => $schedule->displayInstallmentSequence(),
                'scheduled_date' => optional($schedule->scheduled_deduction_date)->format('Y-m-d'),
                'payroll_cutoff_label' => $schedule->payrollCutoffLabel(),
                'scheduled_amount' => $baseAmount,
                'base_amount' => $baseAmount,
                'additional_amount' => $additionalAmount,
                'carryover_amount' => $carryoverAmount,
                'projected_total' => round($baseAmount + $additionalAmount + $carryoverAmount, 2),
                'deducted_amount' => (float) $schedule->deducted_amount,
                'remaining_after' => $isDeferred ? (float) $charge->remaining_balance : (float) $schedule->remaining_after,
                'status' => $isDeferred ? 'skipped' : $schedule->status,
                'status_display' => $isDeferred ? $this->deferredScheduleStatusLabel($arrear) : $schedule->employeeStatusDisplay(),
                'due_date' => optional($schedule->due_date)->format('Y-m-d'),
            ];
        })->values();

        $payload['deductions'] = $charge->deductions->map(fn ($deduction) => [
            'period' => $deduction->payroll_period ? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period) : '',
            'scheduled_date' => optional($deduction->schedule?->scheduled_deduction_date)->format('Y-m-d'),
            'coverage' => trim(($deduction->payroll_coverage_from ?? '') . ' to ' . ($deduction->payroll_coverage_to ?? '')),
            'base_due_amount' => (float) ($deduction->base_due_amount ?? 0),
            'additional_due_amount' => (float) ($deduction->additional_due_amount ?? 0),
            'carryover_amount' => (float) ($deduction->carryover_amount ?? 0),
            'attempted_amount' => (float) ($deduction->attempted_amount ?? $deduction->amount),
            'amount' => (float) $deduction->amount,
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
        ])->values();

        $payload['additional_deduction_requests'] = $charge->additionalDeductionRequests->map(fn ($item) => [
            'requested_amount' => (float) $item->requested_amount, 'approved_amount' => $item->approved_amount === null ? null : (float) $item->approved_amount,
            'requested_effective_date' => optional($item->requested_effective_date)->format('Y-m-d'), 'approved_effective_date' => optional($item->approved_effective_date)->format('Y-m-d'),
            'requested_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->requested_effective_date),
            'approved_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->approved_effective_date),
            'status' => $item->status, 'employee_reason' => $item->employee_reason, 'rejection_reason' => $item->rejection_reason, 'reviewer_remarks' => $item->reviewer_remarks,
        ])->values();

        $payload['histories'] = $charge->histories->map(fn ($history) => [
            'action' => $history->action,
            'description' => $history->description,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
        ])->values();

        return $payload;
    }

    /** @return Collection<int, array{amount: float, reason_codes: list<string>}> */
    private function openAccountChargeArrearsBySchedule(EmployeeAccountCharge $charge): Collection
    {
        if (! Schema::hasTable('payroll_deduction_arrears')) {
            return collect();
        }

        $sourceType = match ($charge->source_type) {
            EmployeeAccountCharge::SOURCE_CASH_ADVANCE => PayrollDeductionArrear::SOURCE_CASH_ADVANCE,
            EmployeeAccountCharge::SOURCE_COMPANY_LOAN => PayrollDeductionArrear::SOURCE_COMPANY_LOAN,
            EmployeeAccountCharge::SOURCE_GENERAL_CHARGE => PayrollDeductionArrear::SOURCE_GENERAL_CHARGE,
            default => null,
        };
        if ($sourceType === null) {
            return collect();
        }

        return PayrollDeductionArrear::query()
            ->where('source_type', $sourceType)
            ->where('employee_account_charge_id', (int) $charge->id)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->where('remaining_amount', '>', 0)
            ->whereNotNull('employee_account_charge_schedule_id')
            ->get(['employee_account_charge_schedule_id', 'remaining_amount', 'reason_code'])
            ->groupBy('employee_account_charge_schedule_id')
            ->map(fn (Collection $arrears): array => [
                'amount' => round((float) $arrears->sum(fn (PayrollDeductionArrear $arrear): float => (float) $arrear->remaining_amount), 2),
                'reason_codes' => $arrears->pluck('reason_code')->filter()->unique()->values()->all(),
            ]);
    }

    /** @param array{amount: float, reason_codes: list<string>} $arrear */
    private function deferredScheduleStatusLabel(array $arrear): string
    {
        return in_array('blocked_by_higher_priority', $arrear['reason_codes'] ?? [], true)
            ? 'Skipped — Higher Priority Deduction'
            : 'Skipped — Minimum Take-Home';
    }

    private function loanPayables(EmployeeModel $employee): Collection
    {
        $loans = EmLoanModel::query()
            ->with('deductionDetail:id,name')
            ->where('employee', $employee->id)
            ->orderByDesc('id')
            ->get();
        $companyLoans = CompanyLoanRequest::query()
            ->with(['additionalDeductionRequests', 'payrollLoan'])
            ->where('employee_id', $employee->id)
            ->whereIn('emloan_id', $loans->pluck('id'))
            ->get()
            ->keyBy('emloan_id');

        return $loans->map(fn (EmLoanModel $loan) => $this->loanPayload($loan, false, $companyLoans->get($loan->id)));
    }

    private function governmentLoanPayables(EmployeeModel $employee): Collection
    {
        return GovernmentLoan::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [GovernmentLoan::STATUS_ACTIVE, GovernmentLoan::STATUS_COMPLETED])
            ->latest('id')
            ->get()
            ->map(fn (GovernmentLoan $loan) => $this->governmentLoanPayload($loan));
    }

    private function governmentLoanPayload(GovernmentLoan $loan, bool $withDetails = false): array
    {
        $loan->loadMissing('schedules');
        $detail = $this->governmentLoans->payload($loan, $withDetails);
        $end = $detail['planned_end'];
        $openArrearsBySchedule = Schema::hasTable('payroll_deduction_arrears')
            ? PayrollDeductionArrear::query()
                ->where('source_type', PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN)
                ->where('government_loan_id', (int) $loan->id)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->where('remaining_amount', '>', 0)
                ->whereNotNull('government_loan_schedule_id')
                ->get(['government_loan_schedule_id', 'remaining_amount'])
                ->groupBy('government_loan_schedule_id')
                ->map(fn (Collection $arrears): float => round((float) $arrears->sum(fn (PayrollDeductionArrear $arrear): float => (float) $arrear->remaining_amount), 2))
            : collect();
        $openArrearScheduleIds = $openArrearsBySchedule->keys()->map(fn ($id): int => (int) $id);
        $openArrearAmount = round((float) $openArrearsBySchedule->sum(), 2);
        $nextSchedule = $loan->schedules
            ->filter(fn (GovernmentLoanSchedule $schedule): bool => $schedule->status === GovernmentLoanSchedule::STATUS_SCHEDULED
                && ! $openArrearScheduleIds->contains((int) $schedule->id))
            ->sortBy('cutoff_sequence')
            ->first();
        $nextPeriod = $nextSchedule ? [
            'year' => (int) $nextSchedule->year,
            'month' => (int) $nextSchedule->month,
            'payroll_period' => (int) $nextSchedule->cutoff,
        ] : null;
        $nextCoverageType = $nextSchedule?->coverage_type ?: ($loan->coverage_type ?: 'cutoff');
        $nextDeductionAmount = $nextSchedule
            ? round(min((float) $detail['outstanding_balance'], (float) $nextSchedule->scheduled_amount + $openArrearAmount), 2)
            : 0.0;
        $payload = $detail + [
            'record_type' => 'government_loan',
            'source_type' => 'government_loan',
            'deduction_name' => trim(($detail['agency'] ?? '') . ' — ' . ($detail['loan_type'] ?? ''), ' —'),
            'approved_amount' => (float) ($detail['official_total_payable'] ?? 0),
            'paid_amount' => (float) $detail['amount_paid'],
            'remaining_balance' => (float) $detail['outstanding_balance'],
            'deduction_per_payroll' => $nextDeductionAmount,
            'effective_recurring_deduction' => $nextDeductionAmount,
            'next_deduction_period' => $nextPeriod
                ? str_replace(' - ', ' — ', $this->governmentLoanCoverage->periodLabel($nextPeriod, $nextCoverageType))
                : '',
            'projected_completion_date' => $this->cutoffLabel($end),
        ];
        if ($withDetails) {
            $nextScheduleId = (int) ($nextSchedule?->id ?? 0);
            $payload['schedules'] = collect($detail['schedules'])->map(function (array $row) use ($openArrearsBySchedule, $openArrearAmount, $nextScheduleId, $detail): array {
                $deferredAmount = (float) $openArrearsBySchedule->get((int) ($row['id'] ?? 0), 0);
                $carryoverAmount = (int) ($row['id'] ?? 0) === $nextScheduleId ? $openArrearAmount : 0.0;
                return [
                    'installment_sequence' => $row['cutoff_sequence'],
                    'period' => $row['period'],
                    'base_amount' => $row['scheduled_amount'],
                    'additional_amount' => 0,
                    'deferred_amount' => $deferredAmount,
                    'carryover_amount' => $carryoverAmount,
                    'projected_total' => round((float) $row['scheduled_amount'] + $carryoverAmount, 2),
                    'remaining_after' => $deferredAmount > 0 ? (float) $detail['outstanding_balance'] : $row['remaining_after'],
                    'status_display' => $row['status_display'],
                ];
            })->values();
            $payload['deductions'] = collect($detail['deductions'] ?? [])->values();
            $payload['histories'] = [];
            $payload['additional_deduction_requests'] = [];
        }
        return $payload;
    }

    private function cutoffLabel(?array $cutoff): string
    {
        if (!$cutoff) {
            return '';
        }
        $month = \DateTimeImmutable::createFromFormat('!m', (string) $cutoff['month'])->format('F');
        return sprintf('%s %d — %s Cutoff', $month, $cutoff['year'], (int) $cutoff['cutoff'] === 1 ? '15th' : '30th');
    }

    private function loanPayload(EmLoanModel $loan, bool $withDetails = false, ?CompanyLoanRequest $companyLoan = null): array
    {
        $paidByPeriod = $this->loanPaidByPeriod($loan);
        $companyCharge = $companyLoan ? $this->companyLoanAdditionalDeductionService->accountChargeForRequest($companyLoan) : null;
        if ($companyCharge) $companyCharge->loadMissing(['schedules', 'deductions.schedule']);
        $paidAmount = round((float) ($companyCharge?->paid_amount ?? $paidByPeriod->sum('amount')), 2);
        $loanAmount = round((float) ($loan->loanamt ?? 0), 2);
        $remainingBalance = round((float) ($companyCharge?->remaining_balance ?? max(0, $loanAmount - $paidAmount)), 2);
        $openArrearsBySchedule = $companyCharge && $companyLoan
            ? $this->openAccountChargeArrearsBySchedule($companyCharge)
            : collect();
        $openArrearScheduleIds = $openArrearsBySchedule->keys()->map(fn ($id): int => (int) $id);
        $schedules = $companyCharge && $companyLoan
            ? $this->companyLoanChargeSchedules($companyLoan, $companyCharge, $openArrearsBySchedule)
            : $this->loanSchedules($loan, $paidByPeriod);
        $pendingSchedules = collect($schedules)
            ->first(fn (array $schedule): bool => (float) $schedule['deducted_amount'] < (float) $schedule['scheduled_amount']
                && (empty($schedule['schedule_id']) || ! $openArrearScheduleIds->contains((int) $schedule['schedule_id'])));
        $projectedSchedules = collect($schedules)
            ->filter(fn (array $schedule) => (float) $schedule['deducted_amount'] < (float) $schedule['scheduled_amount'])
            ->values();
        $nextSchedule = $pendingSchedules;
        $firstSchedule = collect($schedules)->first();
        $lastSchedule = $projectedSchedules->last() ?: collect($schedules)->last();
        $recurringDeduction = (float) ($nextSchedule['scheduled_amount'] ?? $firstSchedule['scheduled_amount'] ?? $loan->amortization ?? 0);
        $periodCount = (int) ($companyCharge?->number_of_payments ?? collect($schedules)->pluck('payroll_period')->filter()->unique()->count());
        $frequency = $companyCharge?->resolvedDeductionFrequency() ?? ($periodCount > 2 ? 'weekly' : 'cutoff');
        $companyLoanSummary = $companyLoan
            ? $this->companyLoanAdditionalDeductionService->summary($companyLoan)
            : null;
        $companyLoanAdditionalEligible = $companyLoan !== null
            && $companyLoan->status === 'approved'
            && (float) ($companyLoanSummary['remaining_balance'] ?? 0) > 0
            && ! ($companyLoanSummary['pending_additional_deduction_request'] ?? false);
        $nextDeductionAmount = $nextSchedule
            ? round(min((float) ($companyCharge?->remaining_balance ?? $remainingBalance), (float) ($nextSchedule['projected_total'] ?? $nextSchedule['scheduled_amount'])), 2)
            : round((float) ($companyCharge?->deduction_per_payroll ?? $recurringDeduction) + (float) ($companyLoanSummary['current_additional_deduction'] ?? 0), 2);

        $payload = [
            'id' => (int) $loan->id,
            'record_type' => 'loan',
            'source_type' => $companyLoan ? EmployeeAccountCharge::SOURCE_COMPANY_LOAN : EmployeeAccountCharge::SOURCE_LOAN,
            'deduction_name' => $loan->deductionDetail?->name ?? 'Company Loans',
            'approved_amount' => $loanAmount,
            'paid_amount' => $paidAmount,
            'remaining_balance' => $remainingBalance,
            'deduction_per_payroll' => $nextDeductionAmount,
            'effective_recurring_deduction' => $nextDeductionAmount,
            'monthly_amortization' => (float) ($loan->amortization ?? 0),
            'projected_remaining_payment_count' => $projectedSchedules->count(),
            'projected_completion_date' => $lastSchedule['period'] ?? '',
            'deduction_frequency' => $frequency,
            'deduction_frequency_label' => $companyCharge?->deductionFrequencyLabel() ?? ($frequency === 'weekly' ? 'Weekly' : 'Regular Cut-off'),
            'status' => $remainingBalance <= 0 ? 'fully_paid' : ((int) ($loan->loanstatus ?? 0) === 1 ? 'ongoing' : 'active'),
            'next_deduction_period' => $nextSchedule['period'] ?? '',
            'base_deduction' => (float) ($companyLoanSummary['base_deduction'] ?? $recurringDeduction),
            'current_additional_deduction' => (float) ($companyLoanSummary['current_additional_deduction'] ?? 0),
            'company_loan_request_id' => $companyLoan?->id ? (int) $companyLoan->id : null,
            'company_loan_additional_eligible' => $companyLoanAdditionalEligible,
            'company_loan_pending_additional_deduction_request' => (bool) ($companyLoanSummary['pending_additional_deduction_request'] ?? false),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $schedules;
        $payload['deductions'] = $companyCharge
            ? $this->companyLoanChargeDeductions($companyCharge)
            : $this->loanDeductions($loan);
        $payload['histories'] = [];
        $payload['additional_deduction_requests'] = $companyLoan
            ? $companyLoan->additionalDeductionRequests->map(fn ($item) => [
                'requested_amount' => (float) $item->requested_amount,
                'approved_amount' => $item->approved_amount === null ? null : (float) $item->approved_amount,
                'requested_effective_cutoff_label' => $this->companyLoanAdditionalDeductionService->periodLabel($item->requested_effective_period),
                'approved_effective_cutoff_label' => $this->companyLoanAdditionalDeductionService->periodLabel($item->approved_effective_period),
                'status' => $item->status,
                'employee_reason' => $item->employee_reason,
                'rejection_reason' => $item->rejection_reason,
                'reviewer_remarks' => $item->reviewer_remarks,
            ])->values()
            : [];

        return $payload;
    }

    private function companyLoanChargeSchedules(CompanyLoanRequest $companyLoan, EmployeeAccountCharge $charge, Collection $openArrearsBySchedule): array
    {
        $deductedBySchedule = $charge->deductions
            ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
            ->groupBy('employee_account_charge_schedule_id');

        $orderedSchedules = $charge->schedules->sortBy(fn (EmployeeAccountChargeSchedule $schedule): string => sprintf(
            '%04d-%02d-%02d-%08d',
            (int) $schedule->payroll_year,
            (int) $schedule->payroll_month,
            (int) $schedule->payroll_period,
            (int) $schedule->installment_sequence,
        ))->values();
        $openArrearScheduleIds = $openArrearsBySchedule->keys()->map(fn ($id): int => (int) $id);
        $nextSchedule = $orderedSchedules->first(function (EmployeeAccountChargeSchedule $schedule) use ($deductedBySchedule, $openArrearScheduleIds): bool {
            $deducted = round((float) ($deductedBySchedule->get((int) $schedule->id, collect())->sum('amount')), 2);

            return $deducted < (float) $schedule->scheduled_amount
                && ! $openArrearScheduleIds->contains((int) $schedule->id);
        });
        $nextScheduleId = (int) ($nextSchedule?->id ?? 0);
        $openArrearAmount = round((float) $openArrearsBySchedule->sum(fn (array $arrear): float => $arrear['amount']), 2);

        return $orderedSchedules->map(function (EmployeeAccountChargeSchedule $schedule) use ($companyLoan, $deductedBySchedule, $openArrearsBySchedule, $nextScheduleId, $openArrearAmount, $charge): array {
            $base = round((float) $schedule->scheduled_amount, 2);
            $additional = $this->companyLoanAdditionalDeductionService->additionalAmountForSchedule($companyLoan, $schedule);
            $deducted = round((float) ($deductedBySchedule->get((int) $schedule->id, collect())->sum('amount')), 2);
            $arrear = $openArrearsBySchedule->get((int) $schedule->id);
            $carryover = (int) $schedule->id === $nextScheduleId ? $openArrearAmount : 0.0;
            $total = round($base + $additional + $carryover, 2);
            $isDeferred = $arrear !== null;
            $status = $isDeferred ? 'skipped' : ($deducted <= 0 ? 'pending' : ($deducted >= round($base + $additional, 2) ? 'deducted' : 'partial'));
            return [
                'schedule_id' => (int) $schedule->id,
                'installment_sequence' => (int) ($schedule->installment_sequence ?? 0),
                'period' => $schedule->payrollCutoffLabel(),
                'payroll_period' => (int) $schedule->payroll_period,
                'scheduled_amount' => $base,
                'base_amount' => $base,
                'additional_amount' => $additional,
                'carryover_amount' => $carryover,
                'projected_total' => $total,
                'deducted_amount' => $deducted,
                'remaining_after' => $isDeferred ? (float) $charge->remaining_balance : round((float) $schedule->remaining_after, 2),
                'status' => $status,
                'status_display' => $isDeferred
                    ? $this->deferredScheduleStatusLabel($arrear)
                    : ($status === 'deducted' ? 'Deducted' : ($status === 'partial' ? 'Partial' : 'Pending')),
                'due_date' => optional($schedule->due_date)->format('Y-m-d'),
            ];
        })->values()->all();
    }

    private function companyLoanChargeDeductions(EmployeeAccountCharge $charge): array
    {
        return $charge->deductions->sortBy(fn (EmployeeAccountChargeDeduction $deduction): string => sprintf(
            '%04d-%02d-%02d-%08d',
            (int) $deduction->payroll_year,
            (int) $deduction->payroll_month,
            (int) $deduction->payroll_period,
            (int) $deduction->id,
        ))->map(fn (EmployeeAccountChargeDeduction $deduction): array => [
            'period' => $deduction->schedule?->payrollCutoffLabel() ?? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'scheduled_date' => optional($deduction->schedule?->scheduled_deduction_date)->format('Y-m-d'),
            'coverage' => trim(($deduction->payroll_coverage_from ?? '') . ' to ' . ($deduction->payroll_coverage_to ?? '')),
            'base_due_amount' => (float) ($deduction->base_due_amount ?? 0),
            'additional_due_amount' => (float) ($deduction->additional_due_amount ?? 0),
            'carryover_amount' => (float) ($deduction->carryover_amount ?? 0),
            'attempted_amount' => (float) ($deduction->attempted_amount ?? $deduction->amount),
            'amount' => (float) $deduction->amount,
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
        ])->values()->all();
    }

    private function loanPaidByPeriod(EmLoanModel $loan): Collection
    {
        return DB::table('payrelease')
            ->where('emid', (int) $loan->employee)
            ->where('lnid', (int) $loan->id)
            ->where('payid', (int) $loan->deduction)
            ->where('paytype', 5)
            ->groupBy('lyr', 'lmnth', 'payprd')
            ->get([
                'lyr',
                'lmnth',
                'payprd',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ])
            ->keyBy(fn ($row) => $this->periodKey((int) $row->lyr, (int) $row->lmnth, (int) $row->payprd));
    }

    private function loanSchedules(EmLoanModel $loan, Collection $paidByPeriod): array
    {
        $runningScheduled = 0.0;

        return DB::table('emloansched')
            ->where('emloan', (int) $loan->id)
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->orderBy('lperiod')
            ->get()
            ->map(function ($schedule, $index) use ($loan, $paidByPeriod, &$runningScheduled) {
                $year = (int) $schedule->lyr;
                $month = (int) $schedule->lmnth;
                $period = (int) $schedule->lperiod;
                $scheduledAmount = round((float) ($schedule->amortization ?? 0), 2);
                $deducted = (float) ($paidByPeriod[$this->periodKey($year, $month, $period)]->amount ?? 0);
                $runningScheduled += $scheduledAmount;
                $status = $deducted <= 0 ? 'pending' : ($deducted >= $scheduledAmount ? 'deducted' : 'partial');

                return [
                    'installment_sequence' => $index + 1,
                    'period' => sprintf('%04d-%02d / %d', $year, $month, $period),
                    'payroll_period' => $period,
                    'scheduled_amount' => $scheduledAmount,
                    'base_amount' => $scheduledAmount,
                    'additional_amount' => 0.0,
                    'projected_total' => $scheduledAmount,
                    'deducted_amount' => round($deducted, 2),
                    'remaining_after' => round(max(0, (float) ($loan->loanamt ?? 0) - $runningScheduled), 2),
                    'status' => $status,
                    'status_display' => $status === 'deducted' ? 'Deducted' : ($status === 'partial' ? 'Partial' : 'Pending'),
                    'due_date' => '',
                ];
            })
            ->values()
            ->all();
    }

    private function loanDeductions(EmLoanModel $loan): array
    {
        return DB::table('payrelease')
            ->where('emid', (int) $loan->employee)
            ->where('lnid', (int) $loan->id)
            ->where('payid', (int) $loan->deduction)
            ->where('paytype', 5)
            ->groupBy('lyr', 'lmnth', 'payprd')
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->orderBy('payprd')
            ->get([
                'lyr',
                'lmnth',
                'payprd',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ])
            ->map(fn ($deduction) => [
                'period' => sprintf('%04d-%02d / %d', (int) $deduction->lyr, (int) $deduction->lmnth, (int) $deduction->payprd),
                'amount' => (float) $deduction->amount,
                'status' => 'posted',
                'posted_at' => '',
            ])
            ->values()
            ->all();
    }

    private function periodKey(int $year, int $month, int $period): string
    {
        return sprintf('%04d-%02d-%d', $year, $month, $period);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()->where('accname', $accountName)->first();
            if ($employee) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
