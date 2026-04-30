<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmLoanModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeModel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeePayablesController extends Controller
{
    public function __construct()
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
            ->with(['deduction', 'schedules', 'deductions'])
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->get();

        $loans = $this->loanPayables($employee);
        $rows = $charges
            ->map(fn (EmployeeAccountCharge $charge) => $this->chargePayload($charge))
            ->merge($loans)
            ->values();

        return response()->json([
            'status' => true,
            'summary' => [
                'total_loan_amount' => round((float) $loans->sum('approved_amount'), 2),
                'total_cash_advance_amount' => round((float) $charges->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)->sum('approved_amount'), 2),
                'total_payable_amount' => round((float) $charges->sum('approved_amount') + (float) $loans->sum('approved_amount'), 2),
                'total_paid' => round((float) $charges->sum('paid_amount') + (float) $loans->sum('paid_amount'), 2),
                'remaining_balance' => round((float) $charges->sum('remaining_balance') + (float) $loans->sum('remaining_balance'), 2),
                'retention_amount' => round((float) $charges->sum('retention_amount'), 2),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charge = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions', 'histories.actorUser'])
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

    private function chargePayload(EmployeeAccountCharge $charge, bool $withDetails = false): array
    {
        $nextSchedule = $charge->schedules
            ->whereIn('status', ['pending', 'partial'])
            ->sortBy(fn ($schedule) => sprintf('%04d%02d%d', $schedule->payroll_year, $schedule->payroll_month, $schedule->payroll_period))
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
            'retention_amount' => (float) $charge->retention_amount,
            'status' => $charge->status,
            'next_deduction_period' => $nextSchedule
                ? sprintf('%04d-%02d / %d', (int) $nextSchedule->payroll_year, (int) $nextSchedule->payroll_month, (int) $nextSchedule->payroll_period)
                : '',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $charge->schedules->map(fn ($schedule) => [
            'period' => sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period),
            'scheduled_amount' => (float) $schedule->scheduled_amount,
            'deducted_amount' => (float) $schedule->deducted_amount,
            'remaining_after' => (float) $schedule->remaining_after,
            'status' => $schedule->status,
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values();

        $payload['deductions'] = $charge->deductions->map(fn ($deduction) => [
            'period' => sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'amount' => (float) $deduction->amount,
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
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
            'retention_amount' => 0,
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
