<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmLoanModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\GovernmentLoanQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeePayablesController extends Controller
{
    public function __construct(private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService, private readonly GovernmentLoanQueryService $governmentLoans)
    {
        $this->middleware('permission:view employee payables');
    }

    public function index(): View
    {
        return view('pages.employee_page.payables.index');
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charges = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions.schedule', 'additionalDeductionRequests'])
            ->where('employee_id', $employee->id)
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

        return response()->json([
            'status' => true,
            'data' => $this->loanPayload($loan, true),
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
        $nextSchedule = $projectedSchedules
            ->whereIn('status', ['pending', 'partial'])
            ->sortBy(fn ($schedule) => $schedule->scheduled_deduction_date?->timestamp ?? PHP_INT_MAX)
            ->first();

        $payload = [
            'id' => (int) $charge->id,
            'record_type' => 'account_charge',
            'source_type' => $charge->source_type,
            'deduction_name' => $charge->deduction?->name ?? '',
            'approved_amount' => (float) $charge->approved_amount,
            'paid_amount' => (float) $charge->paid_amount,
            'remaining_balance' => (float) $charge->remaining_balance,
            'deduction_per_payroll' => (float) $charge->deduction_per_payroll,
            'additional_recurring_deduction' => (float) ($charge->additional_recurring_deduction ?? 0),
            'carryover_amount' => (float) ($charge->carryover_amount ?? 0),
            'deduction_interval_days' => (int) ($charge->deduction_interval_days ?? 0),
            'deduction_frequency' => $charge->resolvedDeductionFrequency(),
            'deduction_frequency_label' => $charge->deductionFrequencyLabel(),
            'start_deduction_date' => optional($charge->start_deduction_date)->format('Y-m-d'),
            'successful_deduction_count' => (int) ($charge->successful_deduction_count ?? 0),
            'skipped_payroll_count' => (int) ($charge->skipped_payroll_count ?? 0),
            'effective_recurring_deduction' => round((float) $charge->deduction_per_payroll + (float) ($charge->additional_recurring_deduction ?? 0), 2),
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

        $payload['schedules'] = $projectedSchedules->map(fn ($schedule) => [
            'period' => $schedule->payrollCutoffLabel(),
            'installment_sequence' => $schedule->displayInstallmentSequence(),
            'scheduled_date' => optional($schedule->scheduled_deduction_date)->format('Y-m-d'),
            'payroll_cutoff_label' => $schedule->payrollCutoffLabel(),
            'scheduled_amount' => (float) $schedule->scheduled_amount,
            'base_amount' => (float) $schedule->scheduled_amount,
            'additional_amount' => (float) ($schedule->projected_additional_amount ?? 0),
            'projected_total' => (float) (($schedule->projected_total_amount ?? 0) ?: ((float) $schedule->scheduled_amount + (float) ($schedule->projected_additional_amount ?? 0))),
            'deducted_amount' => (float) $schedule->deducted_amount,
            'remaining_after' => (float) $schedule->remaining_after,
            'status' => $schedule->status,
            'status_display' => $schedule->employeeStatusDisplay(),
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values();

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

    private function loanPayables(EmployeeModel $employee): Collection
    {
        return EmLoanModel::query()
            ->with('deductionDetail:id,name')
            ->where('employee', $employee->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmLoanModel $loan) => $this->loanPayload($loan));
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
        $start = $detail['start'];
        $end = $detail['planned_end'];
        $payload = $detail + [
            'record_type' => 'government_loan',
            'source_type' => 'government_loan',
            'deduction_name' => trim(($detail['agency'] ?? '') . ' — ' . ($detail['loan_type'] ?? ''), ' —'),
            'approved_amount' => (float) ($detail['official_total_payable'] ?? 0),
            'paid_amount' => (float) $detail['amount_paid'],
            'remaining_balance' => (float) $detail['outstanding_balance'],
            'deduction_per_payroll' => (float) ($loan->schedules->sortBy('cutoff_sequence')->first()?->scheduled_amount ?? 0),
            'next_deduction_period' => $this->cutoffLabel($start),
            'projected_completion_date' => $this->cutoffLabel($end),
        ];
        if ($withDetails) {
            $payload['schedules'] = collect($detail['schedules'])->map(fn (array $row) => [
                'installment_sequence' => $row['cutoff_sequence'], 'period' => $row['period'],
                'base_amount' => $row['scheduled_amount'], 'additional_amount' => 0,
                'projected_total' => $row['scheduled_amount'], 'remaining_after' => $row['remaining_after'],
                'status_display' => $row['status_display'],
            ])->values();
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

    private function loanPayload(EmLoanModel $loan, bool $withDetails = false): array
    {
        $paidByPeriod = $this->loanPaidByPeriod($loan);
        $paidAmount = round((float) $paidByPeriod->sum('amount'), 2);
        $loanAmount = round((float) ($loan->loanamt ?? 0), 2);
        $remainingBalance = round(max(0, $loanAmount - $paidAmount), 2);
        $schedules = $this->loanSchedules($loan, $paidByPeriod);
        $nextSchedule = collect($schedules)
            ->first(fn (array $schedule) => (float) $schedule['deducted_amount'] < (float) $schedule['scheduled_amount']);

        $payload = [
            'id' => (int) $loan->id,
            'record_type' => 'loan',
            'source_type' => EmployeeAccountCharge::SOURCE_LOAN,
            'deduction_name' => $loan->deductionDetail?->name ?? 'Loan',
            'approved_amount' => $loanAmount,
            'paid_amount' => $paidAmount,
            'remaining_balance' => $remainingBalance,
            'deduction_per_payroll' => (float) ($loan->amortization ?? 0),
            'status' => $remainingBalance <= 0 ? 'fully_paid' : ((int) ($loan->loanstatus ?? 0) === 1 ? 'ongoing' : 'active'),
            'next_deduction_period' => $nextSchedule['period'] ?? '',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $schedules;
        $payload['deductions'] = $this->loanDeductions($loan);
        $payload['histories'] = [];

        return $payload;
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
        $runningPaid = 0.0;

        return DB::table('emloansched')
            ->where('emloan', (int) $loan->id)
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->orderBy('lperiod')
            ->get()
            ->map(function ($schedule) use ($loan, $paidByPeriod, &$runningPaid) {
                $year = (int) $schedule->lyr;
                $month = (int) $schedule->lmnth;
                $period = (int) $schedule->lperiod;
                $deducted = (float) ($paidByPeriod[$this->periodKey($year, $month, $period)]->amount ?? 0);
                $runningPaid += $deducted;

                return [
                    'period' => sprintf('%04d-%02d / %d', $year, $month, $period),
                    'scheduled_amount' => (float) ($schedule->amortization ?? 0),
                    'deducted_amount' => round($deducted, 2),
                    'remaining_after' => round(max(0, (float) ($loan->loanamt ?? 0) - $runningPaid), 2),
                    'status' => $deducted <= 0 ? 'pending' : ($deducted >= (float) ($schedule->amortization ?? 0) ? 'deducted' : 'partial'),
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
