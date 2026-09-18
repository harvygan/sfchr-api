<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanAdminProcessingService
{
    public function update(int $loanId, array $data, int $actorUserId): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $data, $actorUserId) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            if ($loan->status !== GovernmentLoan::STATUS_PENDING_ADMIN) {
                throw ValidationException::withMessages(['government_loan' => 'Only pending Admin Government Loans may be updated.']);
            }
            $certified = filled($data['certification_reference'] ?? null);
            $loan->update([
                'agency_status' => $data['agency_status'],
                'agency_approved_at' => $data['agency_status'] === GovernmentLoan::AGENCY_APPROVED ? ($data['agency_approved_at'] ?? $loan->agency_approved_at ?? now()) : null,
                'employer_certified_by_user_id' => $certified ? $actorUserId : $loan->employer_certified_by_user_id,
                'employer_certified_at' => $certified ? ($loan->employer_certified_at ?? now()) : $loan->employer_certified_at,
                'certification_reference' => $data['certification_reference'] ?? $loan->certification_reference,
                'certification_remarks' => $data['certification_remarks'] ?? $loan->certification_remarks,
                'official_loan_reference' => $data['official_loan_reference'] ?? $loan->official_loan_reference,
                'approved_principal' => $data['approved_principal'] ?? $loan->approved_principal,
                'interest_rate_percent' => $data['interest_rate_percent'] ?? $loan->interest_rate_percent,
                'interest_amount' => $data['interest_amount'] ?? $loan->interest_amount,
                'fees' => $data['fees'] ?? $loan->fees,
                'penalties' => $data['penalties'] ?? $loan->penalties,
                'prior_balance' => $data['prior_balance'] ?? $loan->prior_balance,
                'official_total_payable' => $data['official_total_payable'] ?? $loan->official_total_payable,
                'official_monthly_amortization' => $data['official_monthly_amortization'] ?? $loan->official_monthly_amortization,
                'frequency' => $data['frequency'] ?? $loan->frequency,
                'start_year' => $data['start_year'] ?? $loan->start_year,
                'start_month' => $data['start_month'] ?? $loan->start_month,
                'start_cutoff' => $data['start_cutoff'] ?? $loan->start_cutoff,
            ]);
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
}
