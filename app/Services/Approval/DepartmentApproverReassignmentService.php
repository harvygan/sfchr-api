<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\CashAdvance;
use App\Models\CompanyLoanRequest;
use App\Models\DepartmentApproverReassignment;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeChargeAuthorizationHistory;
use App\Models\GovernmentLoan;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\ServiceChargeFiling;
use App\Models\TravelPass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class DepartmentApproverReassignmentService
{
    public function __construct(private readonly DepartmentApproverResolver $resolver) {}

    public function reassign(string $workflow, int $requestId, int $expectedCurrentApproverEmployeeId, string $reason, ?int $actorUserId): DepartmentApproverReassignment
    {
        return DB::transaction(function () use ($workflow, $requestId, $expectedCurrentApproverEmployeeId, $reason, $actorUserId) {
            [$record, $employee, $ownerField, $filingType] = $this->lockedPendingRecord($workflow, $requestId);
            $previous = (int) $record->{$ownerField};
            $previousApproverSnapshot = $record instanceof EmployeeChargeAuthorizationRequest
                ? $record->department_approver_snapshot
                : null;
            if ($previous <= 0) throw ValidationException::withMessages(['request_id' => 'The request has no snapshotted Department Approver owner.']);
            if ($previous !== $expectedCurrentApproverEmployeeId) {
                throw ValidationException::withMessages([
                    'expected_current_approver_employee_id' => 'This request has already been reassigned or updated. Refresh the list and try again.',
                ])->status(409);
            }

            $resolution = $this->resolver->resolveOrFail($employee, $filingType, [$previous]);
            $new = (int) $resolution->approver->id;
            $updates = [$ownerField => $new, 'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT];
            if ($record instanceof CashAdvance || $record instanceof EmployeeRetentionRequest || $record instanceof EmployeeRetentionWithdrawalRequest) {
                $updates['operations_manager_employee_id'] = $new;
            }
            if ($record instanceof EmployeeRetentionRequest) $updates['operations_manager_snapshot'] = $resolution->approver->full_name;
            if ($record instanceof EmployeeChargeAuthorizationRequest) {
                $updates['department_approver_assignment_id'] = $resolution->assignment?->id;
                $updates['department_approver_snapshot'] = [
                    'employee_id' => (int) $resolution->approver->id,
                    'employee_code' => $resolution->approver->ecode,
                    'name' => $resolution->approver->full_name,
                    'department_id' => (int) ($employee->dept ?? 0),
                    'branch_id' => (int) ($employee->branch ?? 0),
                    'resolved_at' => now()->toIso8601String(),
                    'resolution' => $resolution->toArray(),
                ];
            }
            if ($record instanceof CompanyLoanRequest) {
                $updates['department_approver_assignment_id'] = $resolution->assignment?->id;
            }
            $record->update($updates);

            if ($record instanceof EmployeeChargeAuthorizationRequest) {
                EmployeeChargeAuthorizationHistory::query()->create([
                    'request_id' => (int) $record->id,
                    'employee_id' => (int) $record->employee_id,
                    'event' => 'department_approver_reassigned',
                    'old_status' => (string) $record->status,
                    'new_status' => (string) $record->status,
                    'old_stage' => (string) $record->workflow_stage,
                    'new_stage' => (string) $record->workflow_stage,
                    'remarks' => trim($reason),
                    'metadata' => [
                        'previous_approver_employee_id' => $previous,
                        'new_approver_employee_id' => $new,
                        'previous_snapshot' => $previousApproverSnapshot,
                        'new_assignment_id' => $resolution->assignment?->id,
                    ],
                    'actor_user_id' => $actorUserId,
                    'created_at' => now(),
                ]);
            }

            return DepartmentApproverReassignment::create([
                'workflow_type' => $workflow, 'request_id' => $requestId,
                'branch_id' => (int) $employee->branch, 'department_id' => (int) $employee->dept,
                'previous_approver_employee_id' => $previous, 'new_approver_employee_id' => $new,
                'reason' => trim($reason), 'reassigned_by_user_id' => $actorUserId,
            ]);
        });
    }

    public function pendingRequests(): Collection
    {
        $sets = [
            ['leave', LeaveFile::query()->with(['employee.branchDetail', 'employee.department', 'headApprover'])->where(fn ($q) => $q->whereNull('apprec')->orWhere('apprec', 0))->get(), 'headapp'],
            ['official_business', OBTime::query()->officialBusiness()->with(['employee.branchDetail', 'employee.department', 'notedEmployee'])->whereIn('noteapp', [1, 2])->get(), 'noteid'],
            ['travel_order', OBTime::query()->travelOrder()->with(['employee.branchDetail', 'employee.department', 'notedEmployee'])->where('saplv', 1)->get(), 'noteid'],
            ['travel_pass', TravelPass::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', 'pending')->get(), 'department_approver_employee_id'],
            ['overtime_request', Ovtimereq::query()->with(['employee.branchDetail', 'employee.department', 'notedBy'])->where(fn ($q) => $q->whereNull('appreq')->orWhere('appreq', 0))->where(fn ($q) => $q->whereNull('delclaim')->orWhere('delclaim', 0))->get(), 'notedby'],
            ['retention', EmployeeRetentionRequest::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', 'pending')->where('operations_manager_status', 'pending')->get(), 'department_approver_employee_id'],
            ['retention_withdrawal', EmployeeRetentionWithdrawalRequest::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', 'pending')->where('operations_manager_status', 'pending')->get(), 'department_approver_employee_id'],
            ['cash_advance', CashAdvance::query()->actionable()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', 'pending')->where('operations_manager_status', 'pending')->get(), 'department_approver_employee_id'],
            ['company_loan', CompanyLoanRequest::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', 'pending')->where('department_approval_status', 'pending')->where(fn ($gate) => $gate->where('filing_gate_status', CompanyLoanRequest::FILING_GATE_ACTIONABLE)->orWhereNull('filing_gate_status'))->get(), 'department_approver_employee_id'],
            ['government_loan', GovernmentLoan::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL)->get(), 'department_approver_employee_id'],
            ['service_charge', ServiceChargeFiling::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])->where('status', ServiceChargeFiling::STATUS_PENDING)->where('applied_to_payroll', false)->whereNotNull('department_approver_employee_id')->get(), 'department_approver_employee_id'],
        ];

        if (\Illuminate\Support\Facades\Schema::hasTable('employee_charge_authorization_requests')) {
            $sets[] = ['general_charge', EmployeeChargeAuthorizationRequest::query()->with(['employee.branchDetail', 'employee.department', 'departmentApprover'])
                ->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT)
                ->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL)
                ->where('department_approval_status', 'pending')->get(), 'department_approver_employee_id'];
        }

        return collect($sets)->flatMap(function (array $set) {
            [$workflow, $records, $ownerField] = $set;
            return $records->map(function (Model $record) use ($workflow, $ownerField) {
                $employee = $record->employee;
                $owner = match (true) {
                    $record instanceof LeaveFile => $record->headApprover,
                    $record instanceof OBTime => $record->notedEmployee,
                    $record instanceof Ovtimereq => $record->notedBy,
                    default => $record->departmentApprover,
                };
                return ['workflow_type' => $workflow, 'request_id' => (int) $record->id, 'employee' => $employee?->full_name, 'branch' => $employee?->branchDetail?->name, 'department' => $employee?->department?->name, 'owner_employee_id' => (int) ($record->{$ownerField} ?? 0), 'owner' => $owner?->full_name];
            });
        })->sortBy([['workflow_type', 'asc'], ['request_id', 'desc']])->values();
    }

    private function lockedPendingRecord(string $workflow, int $id): array
    {
        $record = match ($workflow) {
            'leave' => LeaveFile::query()->lockForUpdate()->findOrFail($id),
            'official_business', 'travel_order' => OBTime::query()->lockForUpdate()->findOrFail($id),
            'travel_pass' => TravelPass::query()->lockForUpdate()->findOrFail($id),
            'overtime_request' => Ovtimereq::query()->lockForUpdate()->findOrFail($id),
            'retention' => EmployeeRetentionRequest::query()->lockForUpdate()->findOrFail($id),
            'retention_withdrawal' => EmployeeRetentionWithdrawalRequest::query()->lockForUpdate()->findOrFail($id),
            'cash_advance' => CashAdvance::query()->lockForUpdate()->findOrFail($id),
            'company_loan' => CompanyLoanRequest::query()->lockForUpdate()->findOrFail($id),
            'government_loan' => GovernmentLoan::query()->lockForUpdate()->findOrFail($id),
            'service_charge' => ServiceChargeFiling::query()->lockForUpdate()->findOrFail($id),
            'general_charge' => EmployeeChargeAuthorizationRequest::query()->lockForUpdate()->findOrFail($id),
            default => throw ValidationException::withMessages(['workflow_type' => 'Unsupported Department Approver workflow.']),
        };

        $employee = match (true) {
            $record instanceof LeaveFile, $record instanceof Ovtimereq => EmployeeModel::query()->findOrFail((int) $record->emid),
            $record instanceof OBTime => EmployeeModel::query()->where('dtrid', (int) $record->dtremid)->firstOrFail(),
            default => EmployeeModel::query()->findOrFail((int) $record->employee_id),
        };
        $ownerField = match (true) {
            $record instanceof LeaveFile => 'headapp',
            $record instanceof OBTime => 'noteid',
            $record instanceof Ovtimereq => 'notedby',
            default => 'department_approver_employee_id',
        };
        $filingType = $workflow === 'travel_order' ? 'travel_order' : $workflow;
        if (! $this->isPending($workflow, $record)) throw ValidationException::withMessages(['request_id' => 'Only a pending Department approval request can be reassigned.']);
        return [$record, $employee, $ownerField, $filingType];
    }

    private function isPending(string $workflow, Model $record): bool
    {
        return match ($workflow) {
            'leave' => in_array((int) ($record->apprec ?? 0), [0], true),
            'official_business' => (int) $record->typerec === 1 && in_array((int) $record->noteapp, [1, 2], true),
            'travel_order' => (int) $record->typerec === 3 && (int) $record->saplv === 1,
            'travel_pass' => $record->status === 'pending',
            'overtime_request' => (int) ($record->appreq ?? 0) === 0 && (int) ($record->delclaim ?? 0) === 0,
            'retention', 'retention_withdrawal', 'cash_advance' => $record->status === 'pending' && $record->operations_manager_status === 'pending',
            'company_loan' => $record instanceof CompanyLoanRequest && $record->status === 'pending' && $record->department_approval_status === 'pending' && ($record->filing_gate_status ?: CompanyLoanRequest::FILING_GATE_ACTIONABLE) === CompanyLoanRequest::FILING_GATE_ACTIONABLE,
            'general_charge' => $record instanceof EmployeeChargeAuthorizationRequest && $record->isDepartmentActionable(),
            'government_loan' => $record->status === GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
            'service_charge' => $record->status === ServiceChargeFiling::STATUS_PENDING && !$record->applied_to_payroll,
            default => false,
        };
    }
}
