<?php

namespace App\Services\Employee;

use App\Models\BackOfficeNotificationRead;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\CashAdvance;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\TravelPass;
use App\Models\ServiceChargeFiling;
use App\Models\GovernmentLoan;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\Schema;

class ApprovalNotificationService
{
    private const LEAVE_APPROVAL_NOTIFICATION_KEY = 'employee_approval_leave';
    private const TRAVEL_PASS_APPROVAL_NOTIFICATION_KEY = 'employee_approval_travel_pass';
    private const OFFICIAL_BUSINESS_APPROVAL_NOTIFICATION_KEY = 'employee_approval_official_business';
    private const TRAVEL_ORDER_APPROVAL_NOTIFICATION_KEY = 'employee_approval_travel_order';
    private const OVERTIME_REQUEST_NOTIFICATION_KEY = 'employee_approval_overtime_request';
    private const OVERTIME_CLAIM_APPROVAL_NOTIFICATION_KEY = 'employee_approval_overtime_claim';
    private const ATD_AUTHORIZATION_NOTIFICATION_KEY = 'employee_approval_atd_authorization';
    private const EMPLOYEE_RETENTION_REQUESTS_NOTIFICATION_KEY = 'employee_approval_employee_retention_requests';
    private const GENERAL_CHARGE_REQUESTS_NOTIFICATION_KEY = 'employee_approval_general_charge_requests';
    private const CASH_ADVANCE_REQUESTS_NOTIFICATION_KEY = 'employee_approval_cash_advance_requests';
    private const COMPANY_LOAN_REQUESTS_NOTIFICATION_KEY = 'employee_approval_company_loan_requests';
    private const GOVERNMENT_LOAN_REQUESTS_NOTIFICATION_KEY = 'employee_approval_government_loan_requests';
    private const RETENTION_WITHDRAWAL_REQUESTS_NOTIFICATION_KEY = 'employee_approval_retention_withdrawal_requests';
    private const SERVICE_CHARGE_APPROVAL_NOTIFICATION_KEY = 'employee_approval_service_charge';

    public function __construct(
        private readonly AccountContextService $accountContext,
        private readonly DepartmentApproverResolver $departmentApproverResolver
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
            'travel_order' => $this->pendingTravelOrderApprovalsCount($user, $employee),
            'official_business' => $this->pendingOfficialBusinessApprovalsCount($user, $employee),
            'overtime_request' => $this->pendingOvertimeRequestApprovalsCount($user, $employee),
            'overtime_claim' => $this->pendingOvertimeClaimApprovalsCount($user, $employee),
            'atd_authorization' => $this->pendingAtdAuthorizationCount($user),
            'employee_retention_requests' => $this->pendingEmployeeRetentionRequestsCount($user, $employee),
            'general_charge_requests' => $this->pendingGeneralChargeRequestsCount($user, $employee),
            'cash_advance_requests' => $this->pendingCashAdvanceRequestsCount($user, $employee),
            'company_loan_requests' => $this->pendingCompanyLoanRequestsCount($user, $employee),
            'government_loan_requests' => $this->pendingGovernmentLoanRequestsCount($user, $employee),
            'retention_withdrawal_requests' => $this->pendingRetentionWithdrawalRequestsCount($user, $employee),
            'service_charge' => $this->pendingServiceChargeApprovalsCount($user, $employee),
        ];

        $counts['total'] = collect($counts)
            ->except('atd_authorization')
            ->sum();

        return $counts;
    }

    public function employeeHasPendingApprovals(?UserModel $user): bool
    {
        return ($this->pendingApprovalCounts($user)['total'] ?? 0) > 0;
    }

    public function markApprovalCategoryRead(?UserModel $user, string $category): void
    {
        $definition = $this->approvalCategoryDefinition($category);

        if (! $definition || ! $user || ! $this->accountContext->isEmployee($user)) {
            return;
        }

        if (($definition['permission'] ?? null) !== null && ! $user->can($definition['permission'])) {
            return;
        }

        if (! Schema::hasTable('backoffice_notification_reads')) {
            return;
        }

        $employee = $this->resolveEmployee($user);
        if (! $employee) {
            return;
        }

        BackOfficeNotificationRead::query()->updateOrCreate(
            [
                'user_id' => (int) $user->id,
                'notification_key' => $definition['notification_key'],
            ],
            [
                'read_item_keys' => ($definition['item_keys'])($employee),
                'read_at' => now(),
            ]
        );
    }

    private function approvalCategoryDefinition(string $category): ?array
    {
        return match ($category) {
            'leave' => ['permission' => 'employee approval leave', 'notification_key' => self::LEAVE_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingLeaveApprovalItemKeys($employee)],
            'travel_pass' => ['permission' => 'employee travel pass approvals view', 'notification_key' => self::TRAVEL_PASS_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingTravelPassApprovalItemKeys($employee)],
            'travel_order' => ['permission' => 'employee approval travel order', 'notification_key' => self::TRAVEL_ORDER_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingTravelOrderApprovalItemKeys($employee)],
            'official_business' => ['permission' => 'employee approval official business', 'notification_key' => self::OFFICIAL_BUSINESS_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingOfficialBusinessApprovalItemKeys($employee)],
            'overtime_request' => ['permission' => 'employee approval overtime request', 'notification_key' => self::OVERTIME_REQUEST_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingOvertimeRequestItemKeys($employee)],
            'overtime_claim' => ['permission' => 'employee approval overtime claim', 'notification_key' => self::OVERTIME_CLAIM_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingOvertimeClaimApprovalItemKeys($employee)],
            'atd_authorization' => ['permission' => null, 'notification_key' => self::ATD_AUTHORIZATION_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingAtdAuthorizationItemKeys($employee)],
            'employee_retention_requests' => ['permission' => 'operations manager retention approvals view', 'notification_key' => self::EMPLOYEE_RETENTION_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingEmployeeRetentionRequestItemKeys($employee)],
            'general_charge_requests' => ['permission' => 'employee general charge approvals view', 'notification_key' => self::GENERAL_CHARGE_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingGeneralChargeRequestItemKeys($employee)],
            'cash_advance_requests' => ['permission' => 'operations manager cash advance approvals view', 'notification_key' => self::CASH_ADVANCE_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingCashAdvanceRequestItemKeys($employee)],
            'company_loan_requests' => ['permission' => 'employee company loan approvals view', 'notification_key' => self::COMPANY_LOAN_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingCompanyLoanRequestItemKeys($employee)],
            'government_loan_requests' => ['permission' => 'employee government loan approvals view', 'notification_key' => self::GOVERNMENT_LOAN_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingGovernmentLoanRequestItemKeys($employee)],
            'retention_withdrawal_requests' => ['permission' => 'operations manager retention withdrawal approvals view', 'notification_key' => self::RETENTION_WITHDRAWAL_REQUESTS_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingRetentionWithdrawalRequestItemKeys($employee)],
            'service_charge' => ['permission' => 'employee service charge approval view', 'notification_key' => self::SERVICE_CHARGE_APPROVAL_NOTIFICATION_KEY, 'item_keys' => fn (EmployeeModel $employee): array => $this->pendingServiceChargeApprovalItemKeys($employee)],
            default => null,
        };
    }

    private function unreadApprovalItemCount(UserModel $user, string $notificationKey, array $pendingKeys): int
    {
        if (! Schema::hasTable('backoffice_notification_reads') || $pendingKeys === []) {
            return count($pendingKeys);
        }

        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', $notificationKey)
            ->first();
        $readKeys = $read?->read_item_keys ?? [];

        return count(array_diff($pendingKeys, is_array($readKeys) ? $readKeys : []));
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

        return $this->unreadApprovalItemCount($user, self::LEAVE_APPROVAL_NOTIFICATION_KEY, $this->pendingLeaveApprovalItemKeys($employee));
    }

    private function pendingLeaveApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = LeaveFile::query();
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'headapp', 'leave');

        return $query
            ->where(function ($query) {
                $query->whereNull('apprec')->orWhere('apprec', 0)->orWhere('apprec', '0');
            })
            ->pluck('id')
            ->map(fn ($id): string => self::LEAVE_APPROVAL_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingOfficialBusinessApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval official business')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::OFFICIAL_BUSINESS_APPROVAL_NOTIFICATION_KEY, $this->pendingOfficialBusinessApprovalItemKeys($employee));
    }

    private function pendingOfficialBusinessApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = OBTime::query()
            ->officialBusiness();
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'noteid', 'official_business');

        return $query->get(['id', 'noteapp'])
            ->filter(fn ($row) => in_array((int) ($row->noteapp ?? 0), [1, 2], true))
            ->map(fn ($row): string => self::OFFICIAL_BUSINESS_APPROVAL_NOTIFICATION_KEY . ':' . (string) $row->id)
            ->values()
            ->all();
    }

    private function pendingOvertimeRequestApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval overtime request')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::OVERTIME_REQUEST_NOTIFICATION_KEY, $this->pendingOvertimeRequestItemKeys($employee));
    }

    private function pendingOvertimeRequestItemKeys(EmployeeModel $employee): array
    {
        $query = Ovtimereq::query()
            ->where(function ($owner) use ($employee) {
                $owner->where(function ($newWorkflow) use ($employee) {
                    $newWorkflow->whereNotNull('department_approver_source');
                    $this->departmentApproverResolver->constrainForApprover(
                        $newWorkflow,
                        $employee,
                        'notedby',
                        'overtime_request'
                    );
                })->orWhere(function ($legacyWorkflow) use ($employee) {
                    $legacyWorkflow->whereNull('department_approver_source')
                        ->where('appro', (string) $employee->id);
                });
            });

        return $query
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

        return $this->unreadApprovalItemCount($user, self::OVERTIME_CLAIM_APPROVAL_NOTIFICATION_KEY, $this->pendingOvertimeClaimApprovalItemKeys($employee));
    }

    private function pendingOvertimeClaimApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = Ovtimereq::query()
            ->where(function ($owner) use ($employee) {
                $owner->where(function ($newWorkflow) use ($employee) {
                    $newWorkflow->whereNotNull('department_approver_source');
                    $this->departmentApproverResolver->constrainForApprover(
                        $newWorkflow,
                        $employee,
                        'notedby',
                        'overtime_request'
                    );
                })->orWhere(function ($legacyWorkflow) use ($employee) {
                    $legacyWorkflow->whereNull('department_approver_source')
                        ->where('appro', (string) $employee->id);
                });
            });

        return $query
            ->get(['id', 'notedby', 'hrhead', 'appro', 'delclaim', 'hrrecclaim', 'appnoted', 'apphead', 'appreq', 'reqclaim', 'appreqclaim', 'department_approver_source'])
            ->filter(fn ($row) => $this->overtimeClaimCanApprove($row))
            ->map(fn ($row): string => self::OVERTIME_CLAIM_APPROVAL_NOTIFICATION_KEY . ':' . (string) $row->id)
            ->values()
            ->all();
    }

    public function pendingAtdAuthorizationCount(?UserModel $user): int
    {
        if (! $user || ! $this->accountContext->isEmployee($user)) {
            return 0;
        }

        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::ATD_AUTHORIZATION_NOTIFICATION_KEY, $this->pendingAtdAuthorizationItemKeys($employee));
    }

    private function pendingAtdAuthorizationItemKeys(EmployeeModel $employee): array
    {
        $retentionKeys = EmployeeRetentionRequest::query()
            ->employeeActionable((int) $employee->id)
            ->pluck('id')
            ->map(fn ($id): string => self::ATD_AUTHORIZATION_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();

        $generalChargeKeys = [];
        if (Schema::hasTable('employee_charge_authorization_requests')) {
            $generalChargeKeys = EmployeeChargeAuthorizationRequest::query()
                ->where('employee_id', (int) $employee->id)
                ->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING)
                ->whereNull('employee_decision')
                ->where(function ($stage): void {
                    $stage->where(function ($v2): void {
                        $v2->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION)
                            ->where(fn ($department) => $department->whereNull('department_approval_status')->orWhere('department_approval_status', 'approved'));
                    })->orWhere(fn ($v1) => $v1->where('workflow_stage', EmployeeChargeAuthorizationRequest::STATUS_PENDING)->whereNull('department_approval_status'));
                })
                ->pluck('id')
                ->map(fn ($id): string => self::ATD_AUTHORIZATION_NOTIFICATION_KEY . ':general_charge:' . (string) $id)
                ->values()
                ->all();
        }

        return [...$retentionKeys, ...$generalChargeKeys];
    }

    private function pendingEmployeeRetentionRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager retention approvals view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::EMPLOYEE_RETENTION_REQUESTS_NOTIFICATION_KEY, $this->pendingEmployeeRetentionRequestItemKeys($employee));
    }

    private function pendingGeneralChargeRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee general charge approvals view') || ! Schema::hasTable('employee_charge_authorization_requests')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::GENERAL_CHARGE_REQUESTS_NOTIFICATION_KEY, $this->pendingGeneralChargeRequestItemKeys($employee));
    }

    private function pendingGeneralChargeRequestItemKeys(EmployeeModel $employee): array
    {
        if (! Schema::hasTable('employee_charge_authorization_requests')) return [];

        $query = EmployeeChargeAuthorizationRequest::query();
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'department_approver_employee_id', 'general_charge');

        return $query
            ->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT)
            ->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL)
            ->where('department_approval_status', 'pending')
            ->pluck('id')
            ->map(fn ($id): string => self::GENERAL_CHARGE_REQUESTS_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingEmployeeRetentionRequestItemKeys(EmployeeModel $employee): array
    {
        $query = EmployeeRetentionRequest::query()
            ->where(function ($query) {
                $query
                    ->where(function ($employeeFiled) {
                        $employeeFiled->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
                            // Older employee-filed rows may not have the stage
                            // snapshot populated, but are still actionable.
                            ->where(function ($stage) {
                                $stage->where('operations_manager_status', 'pending')
                                    ->orWhereNull('operations_manager_status');
                            });
                    })
                    ->orWhere(function ($adminCreated) {
                        $adminCreated
                            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
                            ->where('retention_type', EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY)
                            ->where('operations_manager_status', 'pending');
                    });
            });
        $query->where(function ($scope) use ($employee): void {
            $this->departmentApproverResolver->constrainForApprover(
                $scope,
                $employee,
                'department_approver_employee_id',
                'retention'
            )->orWhere('operations_manager_employee_id', (int) $employee->id);
        });

        $retentionRequestKeys = $query
            ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
            ->pluck('id')
            ->map(fn ($id): string => self::EMPLOYEE_RETENTION_REQUESTS_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();

        $stopRequestQuery = EmployeeRetentionStopRequest::query()
            ->where('status', EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER)
            ->where(function ($scope) use ($employee): void {
                $scope->where('operations_manager_employee_id', (int) $employee->id)
                    ->orWhereHas('retentionRequest', fn ($request) => $this->departmentApproverResolver->constrainForApprover(
                        $request,
                        $employee,
                        'department_approver_employee_id',
                        'retention'
                    ));
            });

        $stopRequestKeys = $stopRequestQuery
            ->pluck('id')
            ->map(fn ($id): string => self::EMPLOYEE_RETENTION_REQUESTS_NOTIFICATION_KEY . ':stop:' . (string) $id)
            ->values()
            ->all();

        return [...$retentionRequestKeys, ...$stopRequestKeys];
    }

    private function emptyCounts(): array
    {
        return [
            'leave' => 0,
            'travel_pass' => 0,
            'travel_order' => 0,
            'official_business' => 0,
            'overtime_request' => 0,
            'overtime_claim' => 0,
            'atd_authorization' => 0,
            'employee_retention_requests' => 0,
            'general_charge_requests' => 0,
            'cash_advance_requests' => 0,
            'company_loan_requests' => 0,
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

        return $this->unreadApprovalItemCount($user, self::CASH_ADVANCE_REQUESTS_NOTIFICATION_KEY, $this->pendingCashAdvanceRequestItemKeys($employee));
    }

    private function pendingCashAdvanceRequestItemKeys(EmployeeModel $employee): array
    {
        $query = CashAdvance::query()
            ->actionable()
            ->where(function ($query) use ($employee) {
                $query->where(function ($new) use ($employee) {
                    $new->whereIn('workflow_version', [CashAdvance::WORKFLOW_DEPARTMENT_HEAD_SUBSTITUTE_V1, CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2]);
                    $this->departmentApproverResolver->constrainForApprover(
                        $new,
                        $employee,
                        'department_approver_employee_id',
                        'cash_advance'
                    );
                })->orWhere(function ($legacy) use ($employee) {
                    $legacy->whereNull('workflow_version')
                        ->where('requires_manager_approval', true)
                        ->where('operations_manager_employee_id', $employee->id);
                });
            });

        return $query
            ->where('operations_manager_status', CashAdvance::MANAGER_STATUS_PENDING)
            ->where('status', CashAdvance::STATUS_PENDING)
            ->pluck('id')
            ->map(fn ($id): string => self::CASH_ADVANCE_REQUESTS_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingCompanyLoanRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee company loan approvals view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::COMPANY_LOAN_REQUESTS_NOTIFICATION_KEY, $this->pendingCompanyLoanRequestItemKeys($employee));
    }

    private function pendingCompanyLoanRequestItemKeys(EmployeeModel $employee): array
    {
        $query = CompanyLoanRequest::query()
            ->where('status', 'pending')
            ->where('department_approval_status', 'pending');
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'department_approver_employee_id', 'company_loan');

        return $query->get(['id', 'department_approver_employee_id', 'department_approval_status'])
            ->map(fn (CompanyLoanRequest $row): string => self::COMPANY_LOAN_REQUESTS_NOTIFICATION_KEY . ':' . (string) $row->id . ':' . (string) $row->department_approver_employee_id . ':' . (string) $row->department_approval_status)
            ->values()
            ->all();
    }

    private function pendingGovernmentLoanRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee government loan approvals view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::GOVERNMENT_LOAN_REQUESTS_NOTIFICATION_KEY, $this->pendingGovernmentLoanRequestItemKeys($employee));
    }

    private function pendingGovernmentLoanRequestItemKeys(EmployeeModel $employee): array
    {
        $query = GovernmentLoan::query()
            ->where('status', GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL);
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'department_approver_employee_id', 'government_loan');

        return $query
            ->pluck('id')
            ->map(fn ($id): string => self::GOVERNMENT_LOAN_REQUESTS_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingTravelPassApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee travel pass approvals view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::TRAVEL_PASS_APPROVAL_NOTIFICATION_KEY, $this->pendingTravelPassApprovalItemKeys($employee));
    }

    private function pendingTravelPassApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = TravelPass::query()
            ->where('status', 'pending')
            ->where(function ($owner) use ($employee) {
                $this->departmentApproverResolver->constrainForApprover(
                    $owner,
                    $employee,
                    'department_approver_employee_id',
                    'travel_pass'
                )->orWhere(function ($legacy) use ($employee) {
                        $legacy->whereNull('department_approver_employee_id')
                            ->where('operations_manager_employee_id', $employee->id);
                    });
            });

        return $query
            ->pluck('id')
            ->map(fn ($id): string => self::TRAVEL_PASS_APPROVAL_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingTravelOrderApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee approval travel order')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::TRAVEL_ORDER_APPROVAL_NOTIFICATION_KEY, $this->pendingTravelOrderApprovalItemKeys($employee));
    }

    private function pendingTravelOrderApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = OBTime::query()
            ->travelOrder()
            ->where('emreq', 1)
            ->where('saplv', 1);
        $this->departmentApproverResolver->constrainForApprover($query, $employee, 'noteid', 'travel_order');

        return $query->pluck('id')
            ->map(fn ($id): string => self::TRAVEL_ORDER_APPROVAL_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingServiceChargeApprovalsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('employee service charge approval view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::SERVICE_CHARGE_APPROVAL_NOTIFICATION_KEY, $this->pendingServiceChargeApprovalItemKeys($employee));
    }

    private function pendingServiceChargeApprovalItemKeys(EmployeeModel $employee): array
    {
        $query = ServiceChargeFiling::query()
            ->where('status', ServiceChargeFiling::STATUS_PENDING)
            ->where(function ($query) {
                $query->whereNull('applied_to_payroll')
                    ->orWhere('applied_to_payroll', false)
                    ->orWhere('applied_to_payroll', 0);
            });
        $query->where(function ($owner) use ($employee): void {
                $this->departmentApproverResolver->constrainForApprover(
                    $owner,
                    $employee,
                    'department_approver_employee_id',
                    'service_charge'
                )->orWhere(function ($legacy) use ($employee) {
                        $legacy->whereNull('department_approver_employee_id')
                            ->where(function ($approved) use ($employee) {
                                $approved->where('approved_by', $employee->id)
                                    ->orWhereNull('approved_by');
                            });
                    });
            });

        return $query
            ->pluck('id')
            ->map(fn ($id): string => self::SERVICE_CHARGE_APPROVAL_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function pendingRetentionWithdrawalRequestsCount(UserModel $user, EmployeeModel $employee): int
    {
        if (! $user->can('operations manager retention withdrawal approvals view')) {
            return 0;
        }

        return $this->unreadApprovalItemCount($user, self::RETENTION_WITHDRAWAL_REQUESTS_NOTIFICATION_KEY, $this->pendingRetentionWithdrawalRequestItemKeys($employee));
    }

    private function pendingRetentionWithdrawalRequestItemKeys(EmployeeModel $employee): array
    {
        $query = EmployeeRetentionWithdrawalRequest::query()
            ->where('operations_manager_status', EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING)
            ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING);
        $query->where(function ($scope) use ($employee): void {
            $this->departmentApproverResolver->constrainForApprover(
                $scope,
                $employee,
                'department_approver_employee_id',
                'retention_withdrawal'
            )->orWhere('operations_manager_employee_id', (int) $employee->id);
        });

        return $query
            ->pluck('id')
            ->map(fn ($id): string => self::RETENTION_WITHDRAWAL_REQUESTS_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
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
