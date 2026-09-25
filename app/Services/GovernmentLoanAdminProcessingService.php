<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanPeriodSelection;
use App\Support\MoneyCents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanAdminProcessingService
{
    public function __construct(
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly GovernmentLoanCoverageService $coverage,
    ) {}

    public function update(int $loanId, array $data, int $actorUserId): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $data) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            if ($loan->status !== GovernmentLoan::STATUS_PENDING_ADMIN) {
                throw ValidationException::withMessages(['government_loan' => 'Only pending Admin Government Loans may be updated.']);
            }

            $structured = filled($data['coverage_type'] ?? null);
            $approved = $data['approved_principal'] ?? $loan->approved_principal ?? $loan->requested_principal;
            $total = $data['official_total_payable'] ?? $loan->official_total_payable ?? $approved;
            $payload = [
                'agency_status' => $data['agency_status'],
                'agency_approved_at' => $data['agency_status'] === GovernmentLoan::AGENCY_APPROVED
                    ? ($data['agency_approved_at'] ?? $loan->agency_approved_at ?? now())
                    : null,
                'approved_principal' => $approved,
                'interest_rate_percent' => $data['interest_rate_percent'] ?? $loan->interest_rate_percent,
                'interest_amount' => $data['interest_amount'] ?? $loan->interest_amount,
                'fees' => $data['fees'] ?? $loan->fees,
                'penalties' => $data['penalties'] ?? $loan->penalties,
                'prior_balance' => $data['prior_balance'] ?? $loan->prior_balance,
                'official_total_payable' => $total,
                'official_monthly_amortization' => $data['official_monthly_amortization'] ?? $loan->official_monthly_amortization,
            ];

            if ($structured) {
                if (($data['coverage_type'] ?? null) === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH
                    && $loan->coverage_type !== GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
                    throw ValidationException::withMessages([
                        'coverage_type' => 'The 15th & 30th of the Month frequency is legacy-only and cannot be selected for a new Government Loan configuration.',
                    ]);
                }
                $this->assertAmountRules($loan, $approved, $total);
                $schedule = $this->coverage->build((int) $loan->employee_id, $data + [
                    'approved_principal' => $approved,
                    'official_total_payable' => $total,
                    'planned_end_mode' => $data['planned_end_mode'] ?? 'auto',
                ], now(config('app.timezone', 'Asia/Manila')));
                $periods = $schedule['selected_periods'];
                $start = $schedule['start_period'];
                $end = $schedule['planned_end'];
                $payload['coverage_type'] = $data['coverage_type'];
                $payload['frequency'] = $schedule['frequency'];
                $payload['official_total_payable'] = $schedule['official_total_payable'];
                $payload['official_monthly_amortization'] = $schedule['official_monthly_amortization'];
                $payload['official_term_months'] = $schedule['official_term_months'];
                $payload['planned_end_mode'] = $schedule['planned_end_mode'];
                $payload['start_year'] = $start['year'];
                $payload['start_month'] = $start['month'];
                $payload['start_cutoff'] = $start['payroll_period'];
                $payload['start_payroll_period'] = $start['payroll_period'];
                $payload['planned_end_year'] = $end['year'];
                $payload['planned_end_month'] = $end['month'];
                $payload['planned_end_cutoff'] = $end['payroll_period'];
                $payload['planned_end_payroll_period'] = $end['payroll_period'];
                $payload['original_month_count'] = $schedule['month_count'];
                $payload['original_cutoff_count'] = $schedule['cutoff_count'];
                $loan->update($payload);
                $loan->periodSelections()->delete();
                foreach ($periods as $period) {
                    GovernmentLoanPeriodSelection::query()->create([
                        'government_loan_id' => $loan->id,
                        'coverage_type' => $data['coverage_type'],
                        'payroll_period' => $period,
                    ]);
                }
            } else {
                $payload['frequency'] = $data['frequency'] ?? $loan->frequency;
                $payload['start_year'] = $data['start_year'] ?? $loan->start_year;
                $payload['start_month'] = $data['start_month'] ?? $loan->start_month;
                $payload['start_cutoff'] = $data['start_cutoff'] ?? $loan->start_cutoff;
                $loan->update($payload);
            }

            return $loan->refresh();
        });
    }

    public function reject(int $loanId, string $reason): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $reason) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            if ($loan->status !== GovernmentLoan::STATUS_PENDING_ADMIN) {
                throw ValidationException::withMessages(['government_loan' => 'Only pending Admin Government Loans may be disapproved.']);
            }
            $loan->update(['status' => GovernmentLoan::STATUS_REJECTED, 'rejected_at' => now(), 'rejection_reason' => $reason]);
            return $loan->refresh();
        });
    }

    private function assertAmountRules(GovernmentLoan $loan, mixed $approved, mixed $total): void
    {
        try {
            $approvedCents = MoneyCents::fromDecimal($approved);
            $requestedCents = MoneyCents::fromDecimal($loan->requested_principal);
            $totalCents = MoneyCents::fromDecimal($total);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['approved_principal' => $e->getMessage()]);
        }
        if ($approvedCents <= 0 || $approvedCents > $requestedCents) {
            throw ValidationException::withMessages(['approved_principal' => 'Approved Loan Amount must be greater than zero and no more than the Requested Loan Amount.']);
        }
        if ($totalCents < $approvedCents) {
            throw ValidationException::withMessages(['official_total_payable' => 'Total Loan Amount with Interest must be at least the Approved Loan Amount.']);
        }
    }
}
