<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanActivationService
{
    public function __construct(
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
    ) {}

    public function activate(int $loanId, array $terms, int $actorUserId): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $terms, $actorUserId) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            if ($loan->status !== GovernmentLoan::STATUS_PENDING_ADMIN) {
                throw ValidationException::withMessages(['government_loan' => 'Only a Department-approved pending Government Loan may be activated.']);
            }
            if (($terms['agency_status'] ?? null) !== GovernmentLoan::AGENCY_APPROVED) {
                throw ValidationException::withMessages(['agency_status' => 'External agency approval is required before activation.']);
            }
            if (blank($terms['certification_reference'] ?? null)) {
                throw ValidationException::withMessages(['certification_reference' => 'Employer certification is required before activation.']);
            }

            try { $start = new PayrollCutoff((int) $terms['start_year'], (int) $terms['start_month'], (int) $terms['start_cutoff']); }
            catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['start_cutoff' => $e->getMessage()]); }
            $mode = $terms['calculator_mode'] ?? 'monthly_amount';
            $schedule = $mode === 'term'
                ? $this->calculator->fromTerm((string) $terms['official_total_payable'], (int) ($terms['term_months'] ?? 0), (string) $terms['frequency'], $start)
                : $this->calculator->fromMonthlyAmount((string) $terms['official_total_payable'], (string) $terms['official_monthly_amortization'], (string) $terms['frequency'], $start);

            $officialReference = trim((string) ($terms['official_loan_reference'] ?? ''));
            if ($officialReference !== '' && GovernmentLoan::query()->where('government_loan_agency_id', $loan->government_loan_agency_id)->where('official_loan_reference', $officialReference)->whereKeyNot($loan->id)->exists()) {
                throw ValidationException::withMessages(['official_loan_reference' => 'This official agency loan reference is already recorded.']);
            }

            // Recheck immediately before persistence so a payroll released
            // after preview cannot receive a back-posted loan schedule.
            $this->cutoffSchedule->assertAvailableForEmployee((int) $loan->employee_id, $start, (string) $terms['frequency']);
            $end = $schedule['planned_end'];
            $loan->update([
                'agency_status' => GovernmentLoan::AGENCY_APPROVED, 'agency_approved_at' => $terms['agency_approved_at'] ?? now(),
                'employer_certified_by_user_id' => $actorUserId, 'employer_certified_at' => now(),
                'certification_reference' => $terms['certification_reference'], 'certification_remarks' => $terms['certification_remarks'] ?? null,
                'official_loan_reference' => $officialReference !== '' ? $officialReference : null,
                'approved_principal' => $terms['approved_principal'], 'interest_rate_percent' => $terms['interest_rate_percent'] ?? null,
                'interest_amount' => $terms['interest_amount'] ?? null, 'fees' => $terms['fees'] ?? 0,
                'penalties' => $terms['penalties'] ?? 0, 'prior_balance' => $terms['prior_balance'] ?? 0,
                'official_total_payable' => $schedule['official_total_payable'],
                'official_monthly_amortization' => $schedule['official_monthly_amortization'], 'frequency' => $terms['frequency'],
                'start_year' => $start->year, 'start_month' => $start->month, 'start_cutoff' => $start->cutoff,
                'planned_end_year' => $end['year'], 'planned_end_month' => $end['month'], 'planned_end_cutoff' => $end['cutoff'],
                'original_month_count' => $schedule['month_count'], 'original_cutoff_count' => $schedule['cutoff_count'],
                'activated_at' => now(), 'status' => GovernmentLoan::STATUS_ACTIVE,
            ]);

            foreach ($schedule['rows'] as $row) { $loan->schedules()->create($row); }
            return $loan->load(['agency', 'loanType', 'schedules', 'attachments']);
        });
    }

    public function cancel(int $loanId, string $reason): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $reason) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            if (! in_array($loan->status, [GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL, GovernmentLoan::STATUS_PENDING_ADMIN], true)) {
                throw ValidationException::withMessages(['government_loan' => 'Active or completed Government Loans cannot be cancelled in Phase 3.']);
            }
            $loan->update(['status' => GovernmentLoan::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            return $loan->refresh();
        });
    }
}
