<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BackOfficeNotificationRead;
use App\Models\CashAdvance;
use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\CompanyLoanRequest;
use App\Models\CompanyLoanAdditionalDeductionRequest;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\GovernmentLoan;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\ServiceChargeFiling;
use App\Models\TravelPass;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\Schema;

final class BackOfficeNotificationService
{
    private const UTILITY_CATEGORIES = [
        self::CATEGORY_CASH_ADVANCE,
        self::CATEGORY_CASH_ADVANCE_ADDITIONAL,
        self::CATEGORY_COMPANY_LOANS,
        self::CATEGORY_COMPANY_LOAN_ADDITIONAL,
        self::CATEGORY_GOVERNMENT_LOAN,
        self::CATEGORY_RETENTION_REQUESTS,
        self::CATEGORY_RETENTION_WITHDRAWALS,
    ];

    public const CATEGORY_LEAVE = 'leave';
    public const CATEGORY_OFFICIAL_BUSINESS = 'official_business';
    public const CATEGORY_OVERTIME_CLAIM = 'overtime_claim';
    public const CATEGORY_OVERTIME_REQUEST = 'overtime_request';
    public const CATEGORY_TRAVEL_ORDER = 'travel_order';
    public const CATEGORY_TRAVEL_PASS = 'travel_pass';
    public const CATEGORY_SERVICE_CHARGE = 'service_charge';
    public const CATEGORY_CASH_ADVANCE = 'cash_advance';
    public const CATEGORY_CASH_ADVANCE_ADDITIONAL = 'cash_advance_additional';
    public const CATEGORY_COMPANY_LOANS = 'company_loans';
    public const CATEGORY_COMPANY_LOAN_ADDITIONAL = 'company_loan_additional';
    public const CATEGORY_GOVERNMENT_LOAN = 'government_loan';
    public const CATEGORY_RETENTION_REQUESTS = 'retention_requests';
    public const CATEGORY_RETENTION_WITHDRAWALS = 'retention_withdrawals';
    public const CATEGORY_GENERAL_CHARGE_ATD = 'general_charge_atd';

    /**
     * These permissions keep notifications aligned with the pages the user
     * can actually open. The route is also used by the ribbon tile.
     */
    public const CATEGORIES = [
        self::CATEGORY_LEAVE => [
            'label' => 'Leave',
            'permission' => 'transaction leave',
            'path' => 'transaction/dtr_filling/leave',
        ],
        self::CATEGORY_OFFICIAL_BUSINESS => [
            'label' => 'Official Business',
            'permission' => 'transaction official business',
            'path' => 'transaction/dtr_filling/ob_time',
        ],
        self::CATEGORY_OVERTIME_CLAIM => [
            'label' => 'Overtime Claim',
            'permission' => 'transaction overtime claim',
            'path' => 'transaction/dtr_filling/overtime_claim',
        ],
        self::CATEGORY_OVERTIME_REQUEST => [
            'label' => 'Overtime Request',
            'permission' => 'view overtime request transaction',
            'path' => 'transaction/dtr_filling/overtime_request',
        ],
        self::CATEGORY_TRAVEL_ORDER => [
            'label' => 'Travel Order',
            'permission' => 'transaction travel order',
            'path' => 'transaction/dtr_filling/travel_order',
        ],
        self::CATEGORY_TRAVEL_PASS => [
            'label' => 'Travel Pass',
            'permission' => 'transaction travel pass view',
            'path' => 'transaction/dtr_filling/travel_pass',
        ],
        self::CATEGORY_SERVICE_CHARGE => [
            'label' => 'Service Charge',
            'permission' => 'transaction service charge filing view',
            'path' => 'transaction/dtr_filling/service_charge',
        ],
        self::CATEGORY_CASH_ADVANCE => [
            'label' => 'Cash Advance',
            'permission' => 'transaction cash advance',
            'path' => 'transaction/cash-advance',
        ],
        self::CATEGORY_CASH_ADVANCE_ADDITIONAL => [
            'label' => 'Additional Deduction Requests',
            'permission' => 'transaction cash advance',
            'path' => 'transaction/cash-advance',
        ],
        self::CATEGORY_GOVERNMENT_LOAN => [
            'label' => 'Government Loans',
            'permission' => 'transaction government loan manage',
            'path' => 'transaction/government-loans',
        ],
        self::CATEGORY_COMPANY_LOANS => [
            'label' => 'Company Loans',
            'permission' => 'transaction company loans',
            'path' => 'transaction/company-loans',
        ],
        self::CATEGORY_COMPANY_LOAN_ADDITIONAL => [
            'label' => 'Additional Company Loan Deductions',
            'permission' => 'transaction company loans',
            'path' => 'transaction/company-loans',
        ],
        self::CATEGORY_RETENTION_REQUESTS => [
            'label' => 'Retention Requests',
            'permission' => 'transaction retention requests view',
            'path' => 'transaction/retention-requests',
        ],
        self::CATEGORY_RETENTION_WITHDRAWALS => [
            'label' => 'Retention Withdrawals',
            'permission' => 'transaction retention withdrawals',
            'path' => 'transaction/retention-withdrawals',
        ],
        self::CATEGORY_GENERAL_CHARGE_ATD => [
            'label' => 'Account Charge',
            'permission' => 'transaction general charge atd file',
            'path' => 'transaction/account-charge',
        ],
    ];

    /**
     * Return notification metadata for the authenticated back-office user.
     * Item keys include the current workflow state so a newly reached HR
     * stage is treated as a new notification even when the record ID is old.
     */
    public function state(UserModel $user): array
    {
        $categories = [];

        if (!Schema::hasTable('backoffice_notification_reads')) {
            return $this->emptyState();
        }

        foreach (self::CATEGORIES as $key => $definition) {
            if (!$user->can($definition['permission'])) {
                continue;
            }

            $itemKeys = $this->itemKeys($key);
            $readKeys = $this->readKeys($user, $key);
            $unreadCount = count(array_diff($itemKeys, $readKeys));

            $categories[$key] = [
                'label' => $definition['label'],
                'path' => $definition['path'],
                'count' => count($itemKeys),
                'unread_count' => $unreadCount,
                'has_unread' => $unreadCount > 0,
            ];
        }

        return [
            'has_unread' => collect($categories)->contains(fn (array $category): bool => $category['has_unread']),
            'transactions_has_unread' => collect($categories)
                ->except(self::UTILITY_CATEGORIES)
                ->contains(fn (array $category): bool => $category['has_unread']),
            'utilities_has_unread' => collect($categories)
                ->only(self::UTILITY_CATEGORIES)
                ->contains(fn (array $category): bool => $category['has_unread']),
            'categories' => $categories,
        ];
    }

    /**
     * Mark the current items in one notification category as read for this
     * HR account. The list is intentionally replaced so the read state stays
     * small and new records can naturally become unread later.
     */
    public function markRead(UserModel $user, string $category): void
    {
        if (!Schema::hasTable('backoffice_notification_reads')
            || !isset(self::CATEGORIES[$category])
            || !$user->can(self::CATEGORIES[$category]['permission'])) {
            return;
        }

        BackOfficeNotificationRead::query()->updateOrCreate(
            [
                'user_id' => (int) $user->id,
                'notification_key' => $category,
            ],
            [
                'read_item_keys' => array_values(array_unique($this->itemKeys($category))),
                'read_at' => now(),
            ]
        );
    }

    private function readKeys(UserModel $user, string $category): array
    {
        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', $category)
            ->first();

        return array_values(array_filter(
            $read?->read_item_keys ?? [],
            static fn ($key): bool => is_string($key) && $key !== ''
        ));
    }

    private function itemKeys(string $category): array
    {
        return match ($category) {
            self::CATEGORY_LEAVE => LeaveFile::query()
                ->where('apprec', 1)
                ->where(fn ($query) => $query->whereNull('hrrev')->orWhere('hrrev', 0))
                ->get(['id', 'apprec', 'hrrev'])
                ->map(fn (LeaveFile $row): string => $this->key($category, $row->id, $row->apprec, $row->hrrev))
                ->all(),

            self::CATEGORY_OFFICIAL_BUSINESS => OBTime::query()
                ->officialBusiness()
                ->where('emreq', 1)
                // HR receives Official Business after the department
                // approver completes the approval step.
                ->where('noteapp', 0)
                ->where('obtype', 1)
                ->get(['id', 'emreq', 'noteapp', 'obtype', 'suppapp'])
                ->map(fn (OBTime $row): string => $this->key($category, $row->id, $row->emreq, $row->noteapp, $row->obtype, $row->suppapp))
                ->all(),

            self::CATEGORY_OVERTIME_CLAIM => Ovtimereq::query()
                ->where('appnoted', '1')
                ->where('apphead', '1')
                ->where('appreq', '1')
                ->where('reqclaim', '2')
                ->where('appreqclaim', '2')
                ->where('delclaim', '0')
                ->where('hrrec', '1')
                ->where('hrrecclaim', '0')
                ->get(['id', 'hrrecclaim'])
                ->map(fn (Ovtimereq $row): string => $this->key($category, $row->id, $row->hrrecclaim))
                ->all(),

            self::CATEGORY_OVERTIME_REQUEST => Ovtimereq::query()
                ->where('appnoted', '1')
                ->where('apphead', '1')
                ->where('appreq', '1')
                ->where(fn ($query) => $query->whereNull('delclaim')->orWhere('delclaim', '0'))
                ->where(fn ($query) => $query->whereNull('hrrec')->orWhere('hrrec', '0'))
                ->get(['id', 'hrrec'])
                ->map(fn (Ovtimereq $row): string => $this->key($category, $row->id, $row->hrrec))
                ->all(),

            self::CATEGORY_TRAVEL_ORDER => OBTime::query()
                ->travelOrder()
                ->where('emreq', 1)
                ->whereIn('saplv', [1, 2])
                ->get(['id', 'emreq', 'saplv'])
                ->map(fn (OBTime $row): string => $this->key($category, $row->id, $row->emreq, $row->saplv))
                ->all(),

            self::CATEGORY_TRAVEL_PASS => TravelPass::query()
                // HR receives the Travel Pass after Department approval.
                // The approver changes this workflow status from pending to
                // approved, so pending records are not yet HR notifications.
                ->where('status', 'approved')
                ->get(['id', 'status'])
                ->map(fn (TravelPass $row): string => $this->key($category, $row->id, $row->status))
                ->all(),

            self::CATEGORY_SERVICE_CHARGE => ServiceChargeFiling::query()
                ->where('status', ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED)
                ->where(function ($query) {
                    $query->whereNull('applied_to_payroll')->orWhere('applied_to_payroll', false);
                })
                ->get(['id', 'status'])
                ->map(fn (ServiceChargeFiling $row): string => $this->key($category, $row->id, $row->status))
                ->all(),

            self::CATEGORY_CASH_ADVANCE => array_merge(
                CashAdvance::query()
                    ->actionable()
                    ->where('status', CashAdvance::STATUS_PENDING)
                    ->where(function ($query) {
                        $query->whereNull('requires_manager_approval')
                            ->orWhere('requires_manager_approval', false)
                            ->orWhere('operations_manager_status', CashAdvance::MANAGER_STATUS_APPROVED);
                    })
                    ->get(['id', 'status', 'operations_manager_status'])
                    ->map(fn (CashAdvance $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status))
                    ->all()
            ),

            self::CATEGORY_CASH_ADVANCE_ADDITIONAL => CashAdvanceAdditionalDeductionRequest::query()
                ->where('status', CashAdvanceAdditionalDeductionRequest::STATUS_PENDING)
                ->get(['id', 'status'])
                ->map(fn (CashAdvanceAdditionalDeductionRequest $row): string => $this->key($category, $row->id, $row->status))
                ->all(),

            self::CATEGORY_GOVERNMENT_LOAN => GovernmentLoan::query()
                ->where('status', GovernmentLoan::STATUS_PENDING_ADMIN)
                ->get(['id', 'status'])
                ->map(fn (GovernmentLoan $row): string => $this->key($category, $row->id, $row->status))
                ->all(),

            self::CATEGORY_COMPANY_LOANS => CompanyLoanRequest::query()
                ->where('status', 'pending')
                ->where('department_approval_status', 'approved')
                ->get(['id', 'status', 'department_approval_status', 'created_at'])
                ->map(fn (CompanyLoanRequest $row): string => $this->key($category, $row->id, $row->status, $row->department_approval_status, optional($row->created_at)->toDateTimeString()))
                ->all(),

            self::CATEGORY_COMPANY_LOAN_ADDITIONAL => CompanyLoanAdditionalDeductionRequest::query()
                ->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_PENDING)
                ->get(['id', 'status'])
                ->map(fn (CompanyLoanAdditionalDeductionRequest $row): string => $this->key($category, $row->id, $row->status))
                ->all(),

            self::CATEGORY_RETENTION_REQUESTS => array_merge(
                EmployeeRetentionRequest::query()
                    ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
                    ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
                    ->get(['id', 'status', 'operations_manager_status'])
                    ->map(fn (EmployeeRetentionRequest $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status))
                    ->all(),
                EmployeeRetentionStopRequest::query()
                    ->where('status', EmployeeRetentionStopRequest::STATUS_PENDING_HR)
                    ->get(['id', 'status'])
                    ->map(fn (EmployeeRetentionStopRequest $row): string => $this->key($category . '_stop', $row->id, $row->status))
                    ->all()
            ),

            self::CATEGORY_RETENTION_WITHDRAWALS => EmployeeRetentionWithdrawalRequest::query()
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
                ->where(function ($query) {
                    $query->whereNull('operations_manager_employee_id')
                        ->orWhere('operations_manager_status', EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED);
                })
                ->get(['id', 'status', 'operations_manager_status'])
                ->map(fn (EmployeeRetentionWithdrawalRequest $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status))
                ->all(),

            self::CATEGORY_GENERAL_CHARGE_ATD => EmployeeChargeAuthorizationRequest::query()
                ->whereNotNull('employee_decided_at')
                ->whereIn('status', [
                    EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
                    EmployeeChargeAuthorizationRequest::STATUS_DECLINED,
                    EmployeeChargeAuthorizationRequest::STATUS_COMPLETED,
                ])
                ->get(['id', 'status', 'employee_decided_at'])
                ->map(fn (EmployeeChargeAuthorizationRequest $row): string => $this->key($category, $row->id, $row->status, optional($row->employee_decided_at)->toDateTimeString()))
                ->all(),

            default => [],
        };
    }

    private function key(string $category, int|string $id, mixed ...$state): string
    {
        return implode(':', array_merge([$category, (string) $id], array_map(
            static fn ($value): string => $value === null ? 'null' : (string) $value,
            $state
        )));
    }

    private function emptyState(): array
    {
        return [
            'has_unread' => false,
            'transactions_has_unread' => false,
            'utilities_has_unread' => false,
            'categories' => [],
        ];
    }
}
