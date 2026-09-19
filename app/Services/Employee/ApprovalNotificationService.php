<?php

namespace App\Services\Employee;

use App\Models\BackOfficeNotificationRead;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\EmployeeRetentionRequest;
use App\Models\CashAdvance;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\TravelPass;
use App\Models\ServiceChargeFiling;
use App\Models\GovernmentLoan;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use Illuminate\Support\Facades\Schema;

class ApprovalNotificationService
{
    private const OVERTIME_REQUEST_NOTIFICATION_KEY = 'employee_approval_overtime_request';

    public function __construct(
        private readonly AccountContextService $accountContext
    ) {
    }

    public function pendingApprovalCounts(?UserModel $user): array
    {
        if (! $user || ! $this->accountContext->isEmployee($user)) {
            return $this->emptyCounts();
        }

        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return $this->emptyCounts();
        }

        $counts = [
            'leave' => $this->pendingLeaveApprovalsCount($user, $employee),
            'travel_pass' => $this->pendingTravelPassApprovalsCount($user, $employee),
            'official_business' => $this->pendingOfficialBusinessApprovalsCount($user, $employee),
            'overtime_request' => $this->pendingOvertimeRequestApprovalsCount($user, $employee),
            'overtime_claim' => $this->pendingOvertimeClaimApprovalsCount($user, $employee),
            'atd_authorization' => $this->pendingAtdAuthorizationCount($user, $employee),
            'employee_retention_requests' => $this->pendingEmployeeRetentionRequestsCount($user, $employee),
            'cash_advance_requests' => $this->pendingCashAdvanceRequestsCount($user, $employee),
            'government_loan_requests' => $this->pendingGovernmentLoanRequestsCount($user, $employee),
            'retention_withdrawal_requests' => $this->pendingRetentionWithdrawalRequestsCount($user, $employee),
            'service_charge' => $this->pendingServiceChargeApprovalsCount($user, $employee),
        ];

        $counts['total'] = array_sum($counts);

        return $counts;
    }

    public function employeeHasPendingApprovals(?UserModel $user): bool
    {
        return ($this->pendingApprovalCounts($user)['total'] ?? 0) > 0;
    }

    public function markOvertimeRequestApprovalsRead(?UserModel $user): void
    {
        if (! $user
            || ! $this->accountContext->isEmployee($user)
            || ! $user->can('employee approval overtime request')
            || ! Schema::hasTable('backoffice_notification_reads')) {
            return;
        }

        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return;
        }

        BackOfficeNotificationRead::query()->updateOrCreate(
            [
                'user_id' => (int) $user->id,
                'notification_key' => self::OVERTIME_REQUEST_NOTIFICATION_KEY,
            ],
            [
                'read_item_keys' => $this->pendingOvertimeRequestItemKeys($employee),
                'read_at' => now(),
            ]
        );
    }

    private function resolveEmployee(UserModel $user): ?EmployeeModel
    {
        if ($user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->find($user->employee_id);
    }

    private function pendingLeaveApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval leave')) {
            return 0;
        }

        return LeaveFile::query()
            ->where('headapp', $employee->id)
            ->get(['apprec'])
            ->filter(fn ($row) => (int) ($row->apprec ?? 0) === 0)
            ->count();
    }

    private function pendingOfficialBusinessApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval official business')) {
            return 0;
        }

        return OBTime::query()
            ->officialBusiness()
            ->where('noteid', $employee->id)
            ->get(['noteapp'])
            ->filter(fn ($row) => in_array((int) ($row->noteapp ?? 0), [1, 2], true))
            ->count();
    }

    private function pendingOvertimeRequestApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval overtime request')) {
            return 0;
        }

        $pendingKeys = $this->pendingOvertimeRequestItemKeys($employee);

        if (! Schema::hasTable('backoffice_notification_reads')) {
            return count($pendingKeys);
        }

        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', self::OVERTIME_REQUEST_NOTIFICATION_KEY)
            ->first();

        $readKeys = is_array($read?->read_item_keys) ? $read->read_item_keys : [];

        return count(array_diff($pendingKeys, $readKeys));
    }

    private function pendingOvertimeRequestItemKeys(EmployeeModel $employee): array
    {
        return Ovtimereq::query()
            ->where(function ($owner) use ($employee) {
                $owner->where(function ($newWorkflow) use ($employee) {
                    $newWorkflow->whereNotNull('department_approver_source')
                        ->where('notedby', (string) $employee->id);
                })->orWhere(function ($legacyWorkflow) use ($employee) {
                    $legacyWorkflow->whereNull('department_approver_source')
                        ->where('appro', (string) $employee->id);
                });
            })
            ->where(function ($query) {
                $query->whereNull('delclaim')->orWhere('delclaim', '0');
            })
            ->where(function ($query) {
                $query->whereNull('appreq')->orWhere('appreq', '0');
            })
            ->pluck('id')
            ->map(fn ($id): string => self::OVERTIME_REQUEST_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingOvertimeClaimApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval overtime claim')) {
            return 0;
        }

        return Ovtimereq::query()
            ->where(function ($owner) use ($employee) {
                $owner->where(function ($newWorkflow) use ($employee) {
                    $newWorkflow->whereNotNull('department_approver_source')
                        ->where('notedby', (string) $employee->id);
                })->orWhere(function ($legacyWorkflow) use ($employee) {
                    $legacyWorkflow->whereNull('department_approver_source')
                        ->where('appro', (string) $employee->id);
                });
            })
            ->get(['notedby', 'hrhead', 'appro', 'delclaim', 'hrrecclaim', 'appnoted', 'apphead', 'appreq', 'reqclaim', 'appreqclaim'])
            ->filter(fn ($row) => $this->overtimeClaimCanApprove($row))
            ->count();
    }

    private function pendingAtdAuthorizationCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee retention approvals view')) {
            return 0;
        }

        return EmployeeRetentionRequest::query()
            ->where('employee_id', $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
            ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
            ->count();
    }

    private function pendingEmployeeRetentionRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager retention approvals view')) {
            return 0;
        }

        return EmployeeRetentionRequest::query()
            ->where('operations_manager_employee_id', $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
            ->count();
    }

    private function emptyCounts(): array
    {
        return [
            'leave' => 0,
            'travel_pass' => 0,
            'official_business' => 0,
            'overtime_request' => 0,
            'overtime_claim' => 0,
            'atd_authorization' => 0,
            'employee_retention_requests' => 0,
            'cash_advance_requests' => 0,
            'government_loan_requests' => 0,
            'retention_withdrawal_requests' => 0,
            'service_charge' => 0,
            'total' => 0,
        ];
    }

    private function pendingCashAdvanceRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager cash advance approvals view')) {
            return 0;
        }

        return CashAdvance::query()
            ->where(function ($query) use ($employee) {
                $query->where(function ($new) use ($employee) {
                    $new->whereIn('workflow_version', [CashAdvance::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1, CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2])
                        ->where('department_approver_employee_id', $employee->id);
                })->orWhere(function ($legacy) use ($employee) {
                    $legacy->whereNull('workflow_version')
                        ->where('requires_manager_approval', true)
                        ->where('operations_manager_employee_id', $employee->id);
                });
            })
            ->where('operations_manager_status', CashAdvance::MANAGER_STATUS_PENDING)
            ->where('status', CashAdvance::STATUS_PENDING)
            ->count();
    }

    private function pendingGovernmentLoanRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee government loan approvals view')) {
            return 0;
        }

        return GovernmentLoan::query()
            ->where('department_approver_employee_id', $employee->id)
            ->where('status', GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL)
            ->count();
    }

    private function pendingTravelPassApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee travel pass approvals view')) {
            return 0;
        }

        return TravelPass::query()
            ->where(function ($owner) use ($employee) {
                $owner->where('department_approver_employee_id', $employee->id)
                    ->orWhere(function ($legacy) use ($employee) {
                        $legacy->whereNull('department_approver_employee_id')
                            ->where('operations_manager_employee_id', $employee->id);
                    });
            })
            ->where('status', 'pending')
            ->count();
    }

    private function pendingServiceChargeApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee service charge approval view')) {
            return 0;
        }

        return ServiceChargeFiling::query()
            ->where('status', ServiceChargeFiling::STATUS_PENDING)
            ->where(function ($query) {
                $query->whereNull('applied_to_payroll')
                    ->orWhere('applied_to_payroll', false)
                    ->orWhere('applied_to_payroll', 0);
            })
            ->where(function ($owner) use ($employee) {
                $owner->where('department_approver_employee_id', $employee->id)
                    ->orWhere(function ($legacy) use ($employee) {
                        $legacy->whereNull('department_approver_employee_id')
                            ->where(function ($approved) use ($employee) {
                                $approved->where('approved_by', $employee->id)
                                    ->orWhereNull('approved_by');
                            });
                    });
            })
            ->count();
    }

    private function pendingRetentionWithdrawalRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager retention withdrawal approvals view')) {
            return 0;
        }

        return EmployeeRetentionWithdrawalRequest::query()
            ->where('operations_manager_employee_id', $employee->id)
            ->where('operations_manager_status', EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING)
            ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
            ->count();
    }

    private function overtimeRequestCanApprove(Ovtimereq $row, EmployeeModel $employee): bool
    {
        if ($this->enumOne($row->delclaim) || $this->enumOne($row->appreq)) {
            return false;
        }

        if ($row->department_approver_source !== null) {
            return (string) ($row->notedby ?? '') === (string) $employee->id
                && $this->enumZero($row->appreq);
        }

        if ((string) ($row->notedby ?? '') === (string) $employee->id && $this->enumZero($row->appnoted)) {
            return true;
        }

        if (
            (string) ($row->hrhead ?? '') === (string) $employee->id
            && $this->enumOne($row->appnoted)
            && $this->enumZero($row->apphead)
        ) {
            return true;
        }

        if (
            (string) ($row->appro ?? '') === (string) $employee->id
            && $this->enumOne($row->appnoted)
            && $this->enumOne($row->apphead)
            && $this->enumZero($row->appreq)
        ) {
            return true;
        }

        return false;
    }

    private function overtimeClaimCanApprove(Ovtimereq $row): bool
    {
        if ($this->enumOne($row->delclaim) || $this->enumOne($row->hrrecclaim)) {
            return false;
        }

        return $this->enumOne($row->appnoted)
            && $this->enumOne($row->apphead)
            && $this->enumOne($row->appreq)
            && (string) ($row->reqclaim ?? '0') === '2'
            && (string) ($row->appreqclaim ?? '0') === '2';
    }

    private function enumZero($value): bool
    {
        return $value === null || $value === '' || (string) $value === '0';
    }

    private function enumOne($value): bool
    {
        return (string) $value === '1';
    }
}
