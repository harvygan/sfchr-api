<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use App\Support\MoneyCents;
use App\ValueObjects\PayrollCutoff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanActivationService
{
    public function __construct(
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly GovernmentLoanCoverageService $coverage,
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

            $structured = filled($terms['coverage_type'] ?? null);
            $approved = $terms['approved_principal'] ?? $loan->approved_principal ?? $loan->requested_principal;
            $total = $terms['official_total_payable'] ?? $approved;
            if ($structured) {
                if (($terms['coverage_type'] ?? null) === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH
                    && $loan->coverage_type !== GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
                    throw ValidationException::withMessages([
                        'coverage_type' => 'The 15th & 30th of the Month frequency is legacy-only and cannot be selected for a new Government Loan configuration.',
                    ]);
                }
                $this->assertAmountRules($loan, $approved, $total);
            }

            $terms['approved_principal'] = $approved;
            $terms['official_total_payable'] = $total;
            $asOf = CarbonImmutable::now(config('app.timezone', 'Asia/Manila'));

            if ($structured) {
                $schedule = $this->coverage->build((int) $loan->employee_id, $terms, $asOf);
                $periods = $schedule['selected_periods'];
                $start = $schedule['start_period'];
                $end = $schedule['planned_end'];
            } else {
                $start = $this->legacyStart($terms, $loan);
                $schedule = ($terms['calculator_mode'] ?? 'monthly_amount') === 'term'
                    ? $this->calculator->fromTerm((string) $terms['official_total_payable'], (int) ($terms['term_months'] ?? 0), (string) ($terms['frequency'] ?? $loan->frequency), $start)
                    : $this->calculator->fromMonthlyAmount((string) $terms['official_total_payable'], (string) ($terms['official_monthly_amortization'] ?? $loan->official_monthly_amortization), (string) ($terms['frequency'] ?? $loan->frequency), $start);
                $periods = $this->coverage->inferLegacySelection((string) ($terms['frequency'] ?? $loan->frequency));
                $end = $schedule['planned_end'];
                $schedule['rows'] = array_map(
                    static fn (array $row): array => array_diff_key($row, ['coverage_type' => true]),
                    $schedule['rows'],
                );
            }

            $this->assertLegacyAvailability($loan, $terms, $start, $structured);
            $officialReference = $loan->official_loan_reference ?: $this->nextOfficialReference((int) $asOf->year, $loan->id);
            $coverageType = $structured ? (string) $terms['coverage_type'] : null;
            $startPeriod = $structured ? (int) $start['payroll_period'] : $start->cutoff;
            $endPeriod = $structured ? (int) $end['payroll_period'] : $end['cutoff'];

            $loan->update([
                'agency_status' => GovernmentLoan::AGENCY_APPROVED,
                'agency_approved_at' => $terms['agency_approved_at'] ?? $loan->agency_approved_at ?? $asOf,
                'official_loan_reference' => $officialReference,
                'approved_principal' => $approved,
                'interest_rate_percent' => $terms['interest_rate_percent'] ?? $loan->interest_rate_percent,
                'interest_amount' => $terms['interest_amount'] ?? $loan->interest_amount,
                'fees' => $terms['fees'] ?? $loan->fees ?? 0,
                'penalties' => $terms['penalties'] ?? $loan->penalties ?? 0,
                'prior_balance' => $terms['prior_balance'] ?? $loan->prior_balance ?? 0,
                'official_total_payable' => $schedule['official_total_payable'],
                'official_monthly_amortization' => $schedule['official_monthly_amortization'],
                'frequency' => $structured ? $schedule['frequency'] : ($terms['frequency'] ?? $loan->frequency),
                'coverage_type' => $coverageType,
                'planned_end_mode' => $structured ? (string) ($terms['planned_end_mode'] ?? 'auto') : 'auto',
                'official_term_months' => $structured ? (int) $schedule['official_term_months'] : null,
                'start_year' => $structured ? $start['year'] : $start->year,
                'start_month' => $structured ? $start['month'] : $start->month,
                'start_cutoff' => $startPeriod,
                'start_payroll_period' => $structured ? $startPeriod : null,
                'planned_end_year' => $end['year'],
                'planned_end_month' => $end['month'],
                'planned_end_cutoff' => $endPeriod,
                'planned_end_payroll_period' => $structured ? $endPeriod : null,
                'original_month_count' => $schedule['month_count'],
                'original_cutoff_count' => $schedule['cutoff_count'],
                'activated_at' => $asOf,
                'activated_by_user_id' => $actorUserId,
                'status' => GovernmentLoan::STATUS_ACTIVE,
            ]);

            foreach ($schedule['rows'] as $row) {
                $loan->schedules()->create($row);
            }
            if ($structured) {
                // Processing saves the normalized selection so previews and
                // reopened actions can reflect the authoritative choice. The
                // activation transaction resynchronizes it before ownership
                // becomes live, avoiding duplicate unique-key inserts.
                $loan->periodSelections()->delete();
                foreach ($periods as $period) {
                    $loan->periodSelections()->create([
                        'coverage_type' => $coverageType,
                        'payroll_period' => $period,
                    ]);
                }
            }

            $relations = ['agency', 'loanType', 'schedules', 'attachments'];
            if (Schema::hasTable('government_loan_period_selections')) {
                $relations[] = 'periodSelections';
            }
            return $loan->load($relations);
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

    private function legacyStart(array $terms, GovernmentLoan $loan): PayrollCutoff
    {
        try {
            return new PayrollCutoff(
                (int) ($terms['start_year'] ?? $loan->start_year),
                (int) ($terms['start_month'] ?? $loan->start_month),
                (int) ($terms['start_cutoff'] ?? $loan->start_cutoff),
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['start_period' => $e->getMessage()]);
        }
    }

    private function assertLegacyAvailability(GovernmentLoan $loan, array $terms, mixed $start, bool $structured): void
    {
        if ($structured) {
            return;
        }
        $frequency = (string) ($terms['frequency'] ?? $loan->frequency);
        $this->cutoffSchedule->assertAvailableForEmployee((int) $loan->employee_id, $start, $frequency);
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

    private function nextOfficialReference(int $year, int $loanId): string
    {
        if (! Schema::hasTable('document_sequences')) {
            throw ValidationException::withMessages(['official_loan_reference' => 'The Government Loan reference sequence is not configured.']);
        }

        DB::table('document_sequences')->insertOrIgnore([
            'document_type' => 'GL',
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sequence = DB::table('document_sequences')
            ->where('document_type', 'GL')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();
        if (! $sequence) {
            throw ValidationException::withMessages(['official_loan_reference' => 'The Government Loan reference sequence could not be locked.']);
        }

        $next = (int) $sequence->last_number + 1;
        DB::table('document_sequences')->where('id', $sequence->id)->update(['last_number' => $next, 'updated_at' => now()]);
        $reference = sprintf('GL-%04d-%06d', $year, $next);
        if (GovernmentLoan::query()->where('official_loan_reference', $reference)->whereKeyNot($loanId)->exists()) {
            return $this->nextOfficialReference($year, $loanId);
        }
        return $reference;
    }
}
