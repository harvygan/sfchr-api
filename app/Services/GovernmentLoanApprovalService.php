<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Services\Approval\DepartmentApproverVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanApprovalService
{
    /**
     * Legacy department-approval handler retained for historical records and
     * future restoration. New employee filings bypass this service and enter
     * the HR/Admin queue directly as pending_admin.
     */
    public function approve(int $loanId, EmployeeModel $approver): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $approver) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            $this->assertOwner($loan, $approver);
            $loan->update([
                'status' => GovernmentLoan::STATUS_PENDING_ADMIN,
                'department_approved_at' => now(),
                'department_approver_employee_id' => (int) $approver->id,
            ]);
            return $loan->refresh();
        });
    }

    public function reject(int $loanId, EmployeeModel $approver, string $reason): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $approver, $reason) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            $this->assertOwner($loan, $approver);
            $loan->update([
                'status' => GovernmentLoan::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                'department_approver_employee_id' => (int) $approver->id,
            ]);
            return $loan->refresh();
        });
    }

    private function assertOwner(GovernmentLoan $loan, EmployeeModel $approver): void
    {
        $visible = DepartmentApproverVisibility::constrain(
            GovernmentLoan::query()->whereKey($loan->getKey()),
            $approver,
            'employee_id',
            'id',
            'COALESCE(government_loans.application_date, government_loans.filed_at)',
            ['department_approver_employee_id'],
        )->exists();
        if ($loan->status !== GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL || ! $visible) {
            throw ValidationException::withMessages(['government_loan' => 'This Government Loan is not pending your approval.']);
        }
    }
}
