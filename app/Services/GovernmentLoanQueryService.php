<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanTransaction;
use App\Models\PayrollDeductionArrear;
use App\Services\GovernmentLoanScheduleCalculator;
use App\Support\MoneyCents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

final class GovernmentLoanQueryService
{
    public function __construct(private readonly GovernmentLoanCoverageService $coverage) {}

    public function payload(GovernmentLoan $loan, bool $details = false): array
    {
        $loan->loadMissing(['employee', 'agency', 'loanType', 'departmentApprover', 'employerCertifier', 'activatedByUser', 'transactions']);
        if ($details && Schema::hasTable('government_loan_period_selections')) {
            $loan->loadMissing('periodSelections');
        }

        $paidCents = $this->effectivePaidCents($loan->transactions);
        $officialTotalCents = $loan->official_total_payable === null ? 0 : MoneyCents::fromDecimal($loan->official_total_payable);
        $coverageType = $loan->coverage_type ?: 'cutoff';
        $data = [
            'id' => (int) $loan->id,
            'employee_id' => (int) $loan->employee_id,
            'employee' => $loan->employee_name_snapshot ?: $loan->employee?->full_name,
            'department' => $loan->department_snapshot ?: $loan->employee?->department?->name,
            'agency' => $loan->agency?->name,
            'agency_code' => $loan->agency?->code,
            'loan_type' => $loan->loanType?->name,
            'application_reference' => $loan->application_reference,
            'application_date' => optional($loan->application_date)->format('Y-m-d'),
            'filed_at' => optional($loan->filed_at)->format('Y-m-d H:i:s'),
            'requested_principal' => (float) $loan->requested_principal,
            'approved_principal' => $loan->approved_principal === null ? null : (float) $loan->approved_principal,
            'status' => $loan->status,
            'agency_status' => $loan->agency_status,
            'department_approver' => $loan->departmentApprover?->full_name,
            'department_approver_source' => $loan->department_approver_source,
            'department_approved_at' => optional($loan->department_approved_at)->format('Y-m-d H:i:s'),
            'coverage_type' => $loan->coverage_type,
            'coverage_label' => match ($coverageType) {
                GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY => 'Weekly',
                GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH => '15th & 30th of the Month',
                default => 'Regular Cut-off',
            },
            'planned_end_mode' => $loan->planned_end_mode ?: 'auto',
            'selected_periods' => $details && $loan->relationLoaded('periodSelections')
                ? $loan->periodSelections->pluck('payroll_period')->map(fn ($period): int => (int) $period)->values()->all()
                : [],
            'selected_period_labels' => $details && $loan->relationLoaded('periodSelections')
                ? $loan->periodSelections->pluck('payroll_period')->map(fn ($period): string => $this->selectionLabel((int) $period, $coverageType))->values()->all()
                : [],
            'official_term_months' => $loan->official_term_months === null ? null : (int) $loan->official_term_months,
            'official_total_payable' => $loan->official_total_payable === null ? null : (float) $loan->official_total_payable,
            'official_monthly_amortization' => $loan->official_monthly_amortization === null ? null : (float) $loan->official_monthly_amortization,
            'amount_paid' => (float) MoneyCents::toDecimal($paidCents),
            'outstanding_balance' => (float) MoneyCents::toDecimal(max(0, $officialTotalCents - $paidCents)),
            'frequency' => $loan->frequency,
            'start' => $loan->start_year ? [
                'year' => $loan->start_year,
                'month' => $loan->start_month,
                'cutoff' => $loan->start_payroll_period ?? $loan->start_cutoff,
                'coverage_type' => $coverageType,
                'label' => $this->coverage->periodLabel([
                    'year' => $loan->start_year,
                    'month' => $loan->start_month,
                    'payroll_period' => $loan->start_payroll_period ?? $loan->start_cutoff,
                ], $coverageType),
            ] : null,
            'planned_end' => $loan->planned_end_year ? [
                'year' => $loan->planned_end_year,
                'month' => $loan->planned_end_month,
                'cutoff' => $loan->planned_end_payroll_period ?? $loan->planned_end_cutoff,
                'coverage_type' => $coverageType,
                'label' => $this->coverage->periodLabel([
                    'year' => $loan->planned_end_year,
                    'month' => $loan->planned_end_month,
                    'payroll_period' => $loan->planned_end_payroll_period ?? $loan->planned_end_cutoff,
                ], $coverageType),
            ] : null,
            'original_month_count' => $loan->original_month_count === null ? null : (int) $loan->original_month_count,
            'original_cutoff_count' => $loan->original_cutoff_count === null ? null : (int) $loan->original_cutoff_count,
        ];

        if (! $details) {
            return $data;
        }

        $relations = ['schedules.transactions.reversals', 'attachments'];
        if (Schema::hasColumn('payroll_deduction_arrears', 'government_loan_schedule_id')) {
            $relations[] = 'schedules.payrollArrears';
        }
        $loan->loadMissing($relations);
        $runningCents = 0;
        $scheduleRows = $loan->schedules->sortBy('cutoff_sequence')->map(function ($row) use (&$runningCents, $officialTotalCents, $coverageType): array {
            $scheduledCents = MoneyCents::fromDecimal($row->scheduled_amount);
            $runningCents += $scheduledCents;
            $effectiveTransactions = $row->transactions
                ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                ->filter(fn (GovernmentLoanTransaction $transaction): bool => $transaction->reversals->isEmpty());
            $deductedCents = $effectiveTransactions
                ->sum(fn (GovernmentLoanTransaction $transaction): int => MoneyCents::fromDecimal((string) $transaction->amount));
            $openArrears = ($row->relationLoaded('payrollArrears') ? $row->payrollArrears : collect())
                ->where('source_type', PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN);
            $statusDisplay = $deductedCents > 0
                ? 'Deducted'
                : ($openArrears->isNotEmpty() ? 'Deferred - Minimum Take-Home' : 'Scheduled');
            $period = (int) $row->cutoff;

            return [
                'id' => (int) $row->id,
                'year' => (int) $row->year,
                'month' => (int) $row->month,
                'cutoff' => $period,
                'payroll_period' => $period,
                'coverage_type' => $row->coverage_type ?: $coverageType,
                'period' => $this->coverage->periodLabel([
                    'year' => (int) $row->year,
                    'month' => (int) $row->month,
                    'payroll_period' => $period,
                ], $row->coverage_type ?: $coverageType),
                'scheduled_amount' => (float) $row->scheduled_amount,
                'monthly_sequence' => (int) $row->monthly_sequence,
                'cutoff_sequence' => (int) $row->cutoff_sequence,
                'status' => $row->status,
                'status_display' => $statusDisplay,
                'deducted_amount' => (float) MoneyCents::toDecimal($deductedCents),
                'deferred_amount' => (float) MoneyCents::toDecimal($openArrears->sum(
                    fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount),
                )),
                'running_total' => (float) MoneyCents::toDecimal($runningCents),
                'remaining_after' => (float) MoneyCents::toDecimal(max(0, $officialTotalCents - $runningCents)),
            ];
        })->values();
        $scheduledCents = $runningCents;

        $data += [
            'employee_remarks' => $loan->employee_remarks,
            'official_loan_reference' => $loan->official_loan_reference,
            'certification_reference' => $loan->certification_reference,
            'certification_remarks' => $loan->certification_remarks,
            'employer_certifier' => $loan->employerCertifier?->fullname ?? $loan->employerCertifier?->username,
            'employer_certified_at' => optional($loan->employer_certified_at)->format('Y-m-d H:i:s'),
            'activated_by_user' => $loan->activatedByUser?->fullname ?? $loan->activatedByUser?->username,
            'agency_approved_at' => optional($loan->agency_approved_at)->format('Y-m-d'),
            'activated_at' => optional($loan->activated_at)->format('Y-m-d H:i:s'),
            'interest_rate_percent' => $loan->interest_rate_percent === null ? null : (float) $loan->interest_rate_percent,
            'interest_amount' => $loan->interest_amount === null ? null : (float) $loan->interest_amount,
            'fees' => (float) ($loan->fees ?? 0),
            'penalties' => (float) ($loan->penalties ?? 0),
            'prior_balance' => (float) ($loan->prior_balance ?? 0),
            'schedules' => $scheduleRows,
            'schedule_summary' => [
                'total_scheduled' => (float) MoneyCents::toDecimal($scheduledCents),
                'official_total' => (float) MoneyCents::toDecimal($officialTotalCents),
                'difference' => (float) MoneyCents::toDecimal($scheduledCents - $officialTotalCents),
            ],
            'deductions' => $loan->transactions
                ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                ->filter(fn (GovernmentLoanTransaction $transaction): bool => ! in_array((int) $transaction->id, $loan->transactions->whereNotNull('reversal_of_id')->pluck('reversal_of_id')->map(fn ($id): int => (int) $id)->all(), true))
                ->sortBy(fn (GovernmentLoanTransaction $transaction): string => sprintf('%04d-%02d-%d-%010d', $transaction->year, $transaction->month, $transaction->cutoff, $transaction->id))
                ->map(fn (GovernmentLoanTransaction $transaction): array => [
                    'period' => sprintf('%04d-%02d / %d', $transaction->year, $transaction->month, $transaction->cutoff),
                    'amount' => (float) $transaction->amount,
                    'status' => 'posted',
                    'payroll_run_key' => $transaction->payroll_run_key,
                    'posted_at' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                ])->values(),
            'attachments' => $loan->attachments->map(fn ($row) => $row->only(['id', 'category', 'original_filename', 'mime_type', 'size_bytes']))->values(),
        ];

        return $data;
    }

    private function effectivePaidCents(Collection $transactions): int
    {
        $reversedIds = $transactions->whereNotNull('reversal_of_id')->pluck('reversal_of_id')->map(fn ($id) => (int) $id)->all();
        return $transactions
            ->where('transaction_type', GovernmentLoanTransaction::TYPE_DEDUCTION)
            ->reject(fn (GovernmentLoanTransaction $transaction) => in_array((int) $transaction->id, $reversedIds, true))
            ->sum(fn (GovernmentLoanTransaction $transaction): int => MoneyCents::fromDecimal($transaction->amount));
    }

    private function selectionLabel(int $period, string $coverageType): string
    {
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
            $week = $period - 3;
            $suffix = match ($week) {
                1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th',
            };
            return $week > 0 ? $week.$suffix.' Week' : 'Unknown Week';
        }

        return match ($period) {
            1 => '15th Cut-off',
            2 => '30th Cut-off',
            default => 'Combined payroll scope',
        };
    }
}
