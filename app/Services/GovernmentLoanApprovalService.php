<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanApprovalService
{
    public function __construct(private readonly DepartmentApproverResolver $departmentApproverResolver)
    {
    }

    /** Move an employee filing to the HR/Admin queue after department approval. */
    public function approve(int $loanId, EmployeeModel $approver): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $approver) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            $this->assertOwner($loan, $approver);
            $loan->update(['status' => GovernmentLoan::STATUS_PENDING_ADMIN, 'department_approved_at' => now()]);
            return $loan->refresh();
        });
    }

    public function reject(int $loanId, EmployeeModel $approver, string $reason): GovernmentLoan
    {
        return DB::transaction(function () use ($loanId, $approver, $reason) {
            $loan = GovernmentLoan::query()->lockForUpdate()->findOrFail($loanId);
            $this->assertOwner($loan, $approver);
            $loan->update(['status' => GovernmentLoan::STATUS_REJECTED, 'rejected_at' => now(), 'rejection_reason' => $reason]);
            return $loan->refresh();
        });
    }

    private function assertOwner(GovernmentLoan $loan, EmployeeModel $approver): void
    {
        $isAssignedOwner = (int) $loan->department_approver_employee_id === (int) $approver->id;
        $isConfiguredApprover = $loan->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $approver,
                (int) $loan->employee_id,
                'government_loan'
            );

        if ($loan->status !== GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL || (! $isAssignedOwner && ! $isConfiguredApprover)) {
            throw ValidationException::withMessages(['government_loan' => 'This Government Loan is not pending your approval.']);
        }
    }
}
