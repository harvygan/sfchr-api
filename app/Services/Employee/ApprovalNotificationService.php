<?php

namespace App\Services\Employee;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\EmployeeRetentionRequest;
use App\Models\CashAdvance;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\TravelPass;
use App\Models\UserManagement\UserModel;

class ApprovalNotificationService
{
    public function pendingApprovalCounts(?UserModel $user): array
    {
        if (! $user || ! $user->hasRole('employee')) {
            return $this->emptyCounts();
        }

        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return $this->emptyCounts();
        }

        $counts = [
            'leave' => $this->pendingLeaveApprovalsCount($user, $employee),
            'travel_order' => $this->pendingTravelOrderApprovalsCount($user, $employee),
            'travel_pass' => $this->pendingTravelPassApprovalsCount($user, $employee),
            'official_business' => $this->pendingOfficialBusinessApprovalsCount($user, $employee),
            'overtime_request' => $this->pendingOvertimeRequestApprovalsCount($user, $employee),
            'overtime_claim' => $this->pendingOvertimeClaimApprovalsCount($user, $employee),
            'atd_authorization' => $this->pendingAtdAuthorizationCount($user, $employee),
            'employee_retention_requests' => $this->pendingEmployeeRetentionRequestsCount($user, $employee),
            'cash_advance_requests' => $this->pendingCashAdvanceRequestsCount($user, $employee),
            'retention_withdrawal_requests' => $this->pendingRetentionWithdrawalRequestsCount($user, $employee),
        ];

        $counts['total'] = array_sum($counts);

        return $counts;
    }

    public function employeeHasPendingApprovals(?UserModel $user): bool
    {
        return ($this->pendingApprovalCounts($user)['total'] ?? 0) > 0;
    }

    private function resolveEmployee(UserModel $user): ?EmployeeModel
    {
        if ($user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? '')
            ->orWhere('accname', $user->uname ?? '')
            ->first();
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

    private function pendingTravelOrderApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval travel order')) {
            return 0;
        }

        return OBTime::query()
            ->travelOrder()
            ->where(function ($query) use ($employee) {
                $query->where('noteid', $employee->id)
                    ->orWhere('approvid', $employee->id);
            })
            ->get(['saplv', 'noteid', 'approvid'])
            ->filter(fn ($row) => $this->travelOrderCanApprove($row, $employee))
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

        return Ovtimereq::query()
            ->where(function ($query) use ($employee) {
                $query->where('notedby', (string) $employee->id)
                    ->orWhere('hrhead', (string) $employee->id)
                    ->orWhere('appro', (string) $employee->id);
            })
            ->get(['notedby', 'hrhead', 'appro', 'delclaim', 'appnoted', 'apphead', 'appreq'])
            ->filter(fn ($row) => $this->overtimeRequestCanApprove($row, $employee))
            ->count();
    }

    private function pendingOvertimeClaimApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval overtime claim')) {
            return 0;
        }

        return Ovtimereq::query()
            ->where(function ($query) use ($employee) {
                $query->where('notedby', (string) $employee->id)
                    ->orWhere('hrhead', (string) $employee->id)
                    ->orWhere('appro', (string) $employee->id);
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
            'travel_order' => 0,
            'travel_pass' => 0,
            'official_business' => 0,
            'overtime_request' => 0,
            'overtime_claim' => 0,
            'atd_authorization' => 0,
            'employee_retention_requests' => 0,
            'cash_advance_requests' => 0,
            'retention_withdrawal_requests' => 0,
            'total' => 0,
        ];
    }

    private function pendingCashAdvanceRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager cash advance approvals view')) {
            return 0;
        }

        return CashAdvance::query()
            ->where('requires_manager_approval', true)
            ->where('operations_manager_employee_id', $employee->id)
            ->where('operations_manager_status', CashAdvance::MANAGER_STATUS_PENDING)
            ->where('status', CashAdvance::STATUS_PENDING)
            ->count();
    }

    private function pendingTravelPassApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee travel pass approvals view')) {
            return 0;
        }

        return TravelPass::query()
            ->where('operations_manager_employee_id', $employee->id)
            ->where('status', 'pending')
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

    private function travelOrderCanApprove(OBTime $row, EmployeeModel $employee): bool
    {
        $saplv = (int) ($row->saplv ?? 0);

        return ($saplv === 1 && (int) ($row->noteid ?? 0) === (int) $employee->id)
            || ($saplv === 2 && (int) ($row->approvid ?? 0) === (int) $employee->id);
    }

    private function overtimeRequestCanApprove(Ovtimereq $row, EmployeeModel $employee): bool
    {
        if ($this->enumOne($row->delclaim) || $this->enumOne($row->appreq)) {
            return false;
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
