<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanSchedule;
use App\Models\GovernmentLoanTransaction;
use App\Models\PayrollDeductionArrear;
use App\Support\MoneyCents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

final class GovernmentLoanDeductionService
{
    public const PAYTYPE_GOVERNMENT_LOAN = 5;

    public function __construct(private readonly PayrollDeductionArrearsService $arrearsService) {}

    /** @return array<string, array<string, mixed>> */
    public function groupsForEmployee(int $employeeId, int $year, int $month, int $cutoff): array
    {
        if (! $this->schemaReady()) {
            return [];
        }

        $arrears = $this->arrearsService->openGovernmentLoansForEmployee($employeeId)
            ->groupBy('government_loan_id');
        $loanIdsWithArrears = $arrears->keys()->map(fn ($id): int => (int) $id)->all();

        $loans = GovernmentLoan::query()
            ->with(['agency', 'loanType', 'schedules' => fn ($query) => $query
                ->where('year', $year)
                ->where('month', $month)
                ->where('cutoff', $cutoff)
                ->where('status', GovernmentLoanSchedule::STATUS_SCHEDULED)])
            ->where('employee_id', $employeeId)
            ->where('status', GovernmentLoan::STATUS_ACTIVE)
            ->where(function (Builder $query) use ($year, $month, $cutoff, $loanIdsWithArrears): void {
                $query->whereHas('schedules', fn (Builder $schedule) => $schedule
                    ->where('year', $year)
                    ->where('month', $month)
                    ->where('cutoff', $cutoff)
                    ->where('status', GovernmentLoanSchedule::STATUS_SCHEDULED));
                if ($loanIdsWithArrears !== []) {
                    $query->orWhereIn('id', $loanIdsWithArrears);
                }
            })
            ->orderBy('start_year')
            ->orderBy('start_month')
            ->orderBy('start_cutoff')
            ->orderBy('activated_at')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($loans as $sequence => $loan) {
            $currentRows = $loan->schedules->map(fn (GovernmentLoanSchedule $schedule): object => (object) [
                'government_loan_id' => (int) $loan->id,
                'government_loan_schedule_id' => (int) $schedule->id,
                'amount' => (string) $schedule->scheduled_amount,
                'label' => $this->label($loan),
            ])->values();
            /** @var Collection<int, PayrollDeductionArrear> $loanArrears */
            $loanArrears = $arrears->get((int) $loan->id, collect())->values();

            $groups['government_loan:'.$loan->id] = [
                'type' => \App\ValueObjects\Payroll\ProtectedDeductionCandidate::TYPE_GOVERNMENT_LOAN,
                'source_id' => (int) $loan->id,
                'sequence' => $sequence,
                'label' => $this->label($loan),
                'schedule_key' => 'government_loan_schedule_id',
                'current_rows' => $currentRows,
                'current_cents' => $currentRows->sum(fn (object $row): int => MoneyCents::fromDecimal($row->amount)),
                'arrears' => $loanArrears,
                'arrears_cents' => $loanArrears->sum(fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount)),
            ];
        }

        return $groups;
    }

    public function postDeduction(
        int $loanId,
        int $scheduleId,
        int $employeeId,
        int $year,
        int $month,
        int $cutoff,
        int $amountCents,
        string $payrollRunKey,
        string $coverageType,
        ?string $coverageFrom,
        ?string $coverageTo,
        ?int $arrearResolutionId = null,
    ): GovernmentLoanTransaction {
        if ($amountCents <= 0 || $payrollRunKey === '') {
            throw new \InvalidArgumentException('A positive Government Loan deduction and payroll run key are required.');
        }

        return DB::transaction(function () use ($loanId, $scheduleId, $employeeId, $year, $month, $cutoff, $amountCents, $payrollRunKey, $coverageType, $coverageFrom, $coverageTo, $arrearResolutionId): GovernmentLoanTransaction {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            $schedule = GovernmentLoanSchedule::query()
                ->where('government_loan_id', $loanId)
                ->lockForUpdate()
                ->findOrFail($scheduleId);
            if ((int) $loan->employee_id !== $employeeId || $loan->status !== GovernmentLoan::STATUS_ACTIVE) {
                throw new LogicException('Only the employee\'s active Government Loan may be deducted.');
            }

            $transactionScope = GovernmentLoanTransaction::query()
                ->where('government_loan_id', $loanId)
                ->where('government_loan_schedule_id', $scheduleId)
                ->where('payroll_run_key', $payrollRunKey)
                ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                ->when($arrearResolutionId, fn (Builder $query) => $query->where('payroll_deduction_arrear_resolution_id', $arrearResolutionId))
                ->when(! $arrearResolutionId, fn (Builder $query) => $query->whereNull('payroll_deduction_arrear_resolution_id'));
            $existing = (clone $transactionScope)->whereDoesntHave('reversals')->first();
            if ($existing) {
                return $existing;
            }
            $attempt = (clone $transactionScope)->count();
            $idempotencyKey = hash('sha256', implode('|', [
                'government_loan', $loanId, $scheduleId, $employeeId, $payrollRunKey,
                $arrearResolutionId ?? 'current', 'attempt', $attempt,
            ]));

            $paidBefore = $this->effectivePaidCents($loanId);
            $officialTotal = MoneyCents::fromDecimal((string) $loan->official_total_payable);
            if ($paidBefore + $amountCents > $officialTotal) {
                throw new LogicException('Government Loan deduction would exceed the official outstanding balance.');
            }
            $balanceAfter = $officialTotal - $paidBefore - $amountCents;

            $transaction = GovernmentLoanTransaction::create([
                'government_loan_id' => $loanId,
                'government_loan_schedule_id' => $scheduleId,
                'payroll_deduction_arrear_resolution_id' => $arrearResolutionId,
                'employee_id' => $employeeId,
                'year' => $year,
                'month' => $month,
                'cutoff' => $cutoff,
                'amount' => MoneyCents::toDecimal($amountCents),
                'transaction_type' => GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION,
                'payroll_run_key' => $payrollRunKey,
                'coverage_type' => $coverageType,
                'coverage_from' => $coverageFrom,
                'coverage_to' => $coverageTo,
                'balance_after' => MoneyCents::toDecimal($balanceAfter),
                'idempotency_key' => $idempotencyKey,
            ]);

            $schedule->update(['status' => GovernmentLoanSchedule::STATUS_DEDUCTED]);
            $this->synchronizeCompletion($loan->refresh());

            return $transaction;
        });
    }

    public function reverseForPayrollRun(string $payrollRunKey, int $employeeId): void
    {
        if ($payrollRunKey === '' || ! $this->schemaReady()) {
            return;
        }

        DB::transaction(function () use ($payrollRunKey, $employeeId): void {
            $transactions = GovernmentLoanTransaction::query()
                ->where('employee_id', $employeeId)
                ->where('payroll_run_key', $payrollRunKey)
                ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                ->whereDoesntHave('reversals')
                ->lockForUpdate()
                ->get();
            $loanIds = [];
            $scheduleIds = [];

            foreach ($transactions as $transaction) {
                $loanIds[] = (int) $transaction->government_loan_id;
                $scheduleIds[] = (int) $transaction->government_loan_schedule_id;
                $idempotencyKey = hash('sha256', 'government_loan_reversal|'.$transaction->id);
                GovernmentLoanTransaction::firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'government_loan_id' => $transaction->government_loan_id,
                        'government_loan_schedule_id' => $transaction->government_loan_schedule_id,
                        'payroll_deduction_arrear_resolution_id' => $transaction->payroll_deduction_arrear_resolution_id,
                        'employee_id' => $transaction->employee_id,
                        'year' => $transaction->year,
                        'month' => $transaction->month,
                        'cutoff' => $transaction->cutoff,
                        'amount' => $transaction->amount,
                        'transaction_type' => GovernmentLoanTransaction::TYPE_REVERSAL,
                        'payroll_run_key' => $payrollRunKey,
                        'coverage_type' => $transaction->coverage_type,
                        'coverage_from' => $transaction->coverage_from,
                        'coverage_to' => $transaction->coverage_to,
                        'reversal_of_id' => $transaction->id,
                        'balance_after' => null,
                        'remarks' => 'Draft payroll regeneration reversal.',
                    ],
                );
            }

            foreach (array_unique($scheduleIds) as $scheduleId) {
                $hasEffectivePayment = GovernmentLoanTransaction::query()
                    ->where('government_loan_schedule_id', $scheduleId)
                    ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                    ->whereDoesntHave('reversals')
                    ->exists();
                GovernmentLoanSchedule::query()->whereKey($scheduleId)->update([
                    'status' => $hasEffectivePayment ? GovernmentLoanSchedule::STATUS_DEDUCTED : GovernmentLoanSchedule::STATUS_SCHEDULED,
                ]);
            }

            foreach (array_unique($loanIds) as $loanId) {
                $this->synchronizeCompletion(GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId));
            }
        });
    }

    public function effectivePaidCents(int $loanId): int
    {
        return GovernmentLoanTransaction::query()
            ->where('government_loan_id', $loanId)
            ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
            ->whereDoesntHave('reversals')
            ->get()
            ->sum(fn (GovernmentLoanTransaction $transaction): int => MoneyCents::fromDecimal((string) $transaction->amount));
    }

    public function synchronizeCompletion(GovernmentLoan $loan): void
    {
        $officialTotal = MoneyCents::fromDecimal((string) ($loan->official_total_payable ?? '0'));
        $paid = $this->effectivePaidCents((int) $loan->id);
        $hasArrears = Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id')
            && PayrollDeductionArrear::query()
                ->where('source_type', PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN)
                ->where('government_loan_id', $loan->id)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->exists();

        if ($officialTotal > 0 && $paid === $officialTotal && ! $hasArrears) {
            $loan->update(['status' => GovernmentLoan::STATUS_COMPLETED, 'completed_at' => now()]);
            return;
        }

        if ($loan->status === GovernmentLoan::STATUS_COMPLETED && ($paid < $officialTotal || $hasArrears)) {
            $loan->update(['status' => GovernmentLoan::STATUS_ACTIVE, 'completed_at' => null]);
        }
    }

    private function label(GovernmentLoan $loan): string
    {
        return trim(implode(' ', array_filter([
            $loan->agency?->code,
            $loan->loanType?->name,
        ]))) ?: 'Government Loan';
    }

    private function schemaReady(): bool
    {
        return Schema::hasTable('government_loans')
            && Schema::hasTable('government_loan_schedules')
            && Schema::hasTable('government_loan_transactions')
            && Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id')
            && Schema::hasColumn('payrelease', 'government_loan_transaction_id');
    }
}
