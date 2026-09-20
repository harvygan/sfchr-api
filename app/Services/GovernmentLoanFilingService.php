<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAgency;
use App\Models\GovernmentLoanType;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

final class GovernmentLoanFilingService
{
    public function __construct(
        private readonly DepartmentApproverResolver $resolver,
        private readonly GovernmentLoanAttachmentService $attachments,
    ) {}

    public function file(EmployeeModel $employee, array $data, ?UploadedFile $attachment, ?int $actorUserId): GovernmentLoan
    {
        $agency = GovernmentLoanAgency::query()->whereKey($data['government_loan_agency_id'])->where('active', true)->first();
        $type = GovernmentLoanType::query()->whereKey($data['government_loan_type_id'])->where('active', true)->first();
        if (! $agency) { throw ValidationException::withMessages(['government_loan_agency_id' => 'The selected agency is inactive or unavailable.']); }
        if (! $type || (int) $type->government_loan_agency_id !== (int) $agency->id) {
            throw ValidationException::withMessages(['government_loan_type_id' => 'The selected loan type is inactive or does not belong to the agency.']);
        }

        $applicationDate = $data['application_date'];
        $routingDate = CarbonImmutable::now(config('app.timezone', 'Asia/Manila'))->toDateString();
        $resolution = $this->resolver->resolve($employee, 'government_loan', $routingDate);
        $approver = $resolution->approver;
        $source = $resolution->approverType;
        if (! $approver) { throw ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver is available.']); }

        return DB::transaction(function () use ($employee, $agency, $type, $data, $attachment, $actorUserId, $approver, $source, $applicationDate) {
            $loan = GovernmentLoan::query()->create([
                'employee_id' => $employee->id, 'government_loan_agency_id' => $agency->id, 'government_loan_type_id' => $type->id,
                'application_reference' => null, 'application_date' => $applicationDate,
                'requested_principal' => $data['requested_principal'], 'employee_remarks' => null,
                'filed_at' => now(), 'status' => GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
                'agency_status' => GovernmentLoan::AGENCY_PENDING, 'department_approver_employee_id' => $approver->id,
                'department_approver_source' => $source, 'employee_name_snapshot' => $employee->full_name,
                'department_snapshot' => $employee->department?->name,
            ]);
            if ($attachment) { $this->attachments->store($loan, $attachment, 'employee_application', $actorUserId); }
            return $loan->load(['agency', 'loanType', 'departmentApprover', 'attachments']);
        });
    }
}
