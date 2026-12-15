<?php

declare(strict_types=1);

namespace App\Services\Employee;

use App\Models\BackOfficeNotificationRead;
use App\Models\CashAdvance;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeLocatorSlip;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\GovernmentLoan;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use App\Models\ServiceChargeFiling;
use App\Models\TravelPass;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\Schema;

final class FilingNotificationService
{
    public const CATEGORY_LEAVE = 'filing_leave';
    public const CATEGORY_TRAVEL_PASS = 'filing_travel_pass';
    public const CATEGORY_TRAVEL_ORDER = 'filing_travel_order';
    public const CATEGORY_OFFICIAL_BUSINESS = 'filing_official_business';
    public const CATEGORY_LOCATOR_SLIP = 'filing_locator_slip';
    public const CATEGORY_OVERTIME_REQUEST = 'filing_overtime_request';
    public const CATEGORY_OVERTIME_CLAIM = 'filing_overtime_claim';
    public const CATEGORY_CASH_ADVANCE = 'filing_cash_advance';
    public const CATEGORY_COMPANY_LOAN = 'filing_company_loan';
    public const CATEGORY_RETENTION = 'filing_retention';
    public const CATEGORY_GOVERNMENT_LOAN = 'filing_government_loan';
    public const CATEGORY_RETENTION_WITHDRAWAL = 'filing_retention_withdrawal';
    public const CATEGORY_SERVICE_CHARGE = 'filing_service_charge';

    private const READ_KEY_PREFIX = 'employee_filing_';

    /**
     * Return the employee's own filing states and their unread state changes.
     * The item key contains the record ID and workflow fields, so a changed
     * approval state becomes a new unread key without adding a table column.
     */
    public function state(?UserModel $user, bool $includeItemKeys = false): array
    {
        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return $this->emptyState();
        }

        $categories = [];

        foreach ($this->categoryDefinitions() as $category => $definition) {
            if (! $this->canViewCategory($user, $category)) {
                continue;
            }

            $itemKeys = $this->itemKeys($category, $employee);
            $unreadCount = $this->unreadCount($user, $category, $itemKeys);

            $categories[$category] = [
                'label' => $definition['label'],
                'unread_count' => $unreadCount,
                'has_unread' => $unreadCount > 0,
                ...($includeItemKeys ? ['unread_item_keys' => $this->unreadItemKeys($user, $category, $itemKeys)] : []),
            ];
        }

        $hasUnread = collect($categories)->contains(
            fn (array $category): bool => $category['has_unread']
        );

        return [
            'has_unread' => $hasUnread,
            'categories' => $categories,
            'tabs' => ['filling' => $hasUnread],
        ];
    }

    /**
     * Mark all current filing states as read when the employee opens or
     * changes a filing. A later approval/status change creates a new key.
     */
    public function markCategoryRead(?UserModel $user, string $category): void
    {
        if (! $user
            || ! $user->hasValidEmployeeContext()
            || ! isset($this->categoryDefinitions()[$category])
            || ! $this->canViewCategory($user, $category)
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
                'notification_key' => self::READ_KEY_PREFIX . $category,
            ],
            [
                'read_item_keys' => array_values(array_unique($this->itemKeys($category, $employee))),
                'read_at' => now(),
            ]
        );
    }

    private function unreadCount(UserModel $user, string $category, array $itemKeys): int
    {
        if (! Schema::hasTable('backoffice_notification_reads')) {
            return count($itemKeys);
        }

        $notificationKey = self::READ_KEY_PREFIX . $category;
        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', $notificationKey)
            ->first();

        // Establish a baseline for existing filings the first time this
        // feature is seen. New filings and later workflow changes still
        // produce different keys and will be notified normally.
        if (! $read) {
            BackOfficeNotificationRead::query()->updateOrCreate(
                [
                    'user_id' => (int) $user->id,
                    'notification_key' => $notificationKey,
                ],
                [
                    'read_item_keys' => array_values(array_unique($itemKeys)),
                    'read_at' => now(),
                ]
            );

            return 0;
        }

        $readKeys = array_values(array_filter(
            $read->read_item_keys ?? [],
            static fn ($key): bool => is_string($key) && $key !== ''
        ));

        return count(array_diff($itemKeys, $readKeys));
    }

    private function unreadItemKeys(UserModel $user, string $category, array $itemKeys): array
    {
        if (! Schema::hasTable('backoffice_notification_reads')) {
            return array_values($itemKeys);
        }

        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', self::READ_KEY_PREFIX . $category)
            ->first();
        $readKeys = array_values(array_filter(
            $read?->read_item_keys ?? [],
            static fn ($key): bool => is_string($key) && $key !== '',
        ));

        return array_values(array_diff($itemKeys, $readKeys));
    }

    private function categoryDefinitions(): array
    {
        return [
            self::CATEGORY_LEAVE => ['label' => 'Leave'],
            self::CATEGORY_TRAVEL_PASS => ['label' => 'Travel Pass'],
            self::CATEGORY_TRAVEL_ORDER => ['label' => 'Travel Order'],
            self::CATEGORY_OFFICIAL_BUSINESS => ['label' => 'Official Business'],
            self::CATEGORY_LOCATOR_SLIP => ['label' => 'Locator Slip'],
            self::CATEGORY_OVERTIME_REQUEST => ['label' => 'Overtime Request'],
            self::CATEGORY_OVERTIME_CLAIM => ['label' => 'Overtime Claim'],
            self::CATEGORY_CASH_ADVANCE => ['label' => 'Cash Advance'],
            self::CATEGORY_COMPANY_LOAN => ['label' => 'Company Loans'],
            self::CATEGORY_RETENTION => ['label' => 'Retention Filing'],
            self::CATEGORY_GOVERNMENT_LOAN => ['label' => 'Government Loan'],
            self::CATEGORY_RETENTION_WITHDRAWAL => ['label' => 'Retention Withdrawal'],
            self::CATEGORY_SERVICE_CHARGE => ['label' => 'Service Charge Filing'],
        ];
    }

    private function canViewCategory(UserModel $user, string $category): bool
    {
        return match ($category) {
            self::CATEGORY_LEAVE => $user->can('view employee leave'),
            self::CATEGORY_TRAVEL_PASS => $user->can('employee travel pass filing'),
            self::CATEGORY_TRAVEL_ORDER => $user->can('employee filling travel order'),
            self::CATEGORY_OFFICIAL_BUSINESS => $user->can('view employee official business'),
            self::CATEGORY_LOCATOR_SLIP => $user->can('view employee locator slip'),
            self::CATEGORY_OVERTIME_REQUEST => $user->can('view employee overtime request'),
            self::CATEGORY_OVERTIME_CLAIM => $user->can('view employee overtime claim'),
            self::CATEGORY_CASH_ADVANCE => $user->can('view employee cash advance'),
            self::CATEGORY_COMPANY_LOAN => $user->can('view employee company loans'),
            self::CATEGORY_RETENTION => $user->can('employee retention filing'),
            self::CATEGORY_GOVERNMENT_LOAN => $user->can('employee government loan filing')
                || $user->can('employee government loan view'),
            self::CATEGORY_RETENTION_WITHDRAWAL => $user->can('employee retention withdrawal filing'),
            self::CATEGORY_SERVICE_CHARGE => $user->can('employee service charge filing view'),
            default => false,
        };
    }

    private function itemKeys(string $category, EmployeeModel $employee): array
    {
        return match ($category) {
            self::CATEGORY_LEAVE => LeaveFile::query()
                ->where('emid', $employee->id)
                ->get(['id', 'apprec', 'hrrev', 'headapp', 'department_approver_source'])
                ->map(fn (LeaveFile $row): string => $this->key($category, $row->id, $row->apprec, $row->hrrev, $row->headapp, $row->department_approver_source))
                ->all(),

            self::CATEGORY_TRAVEL_PASS => TravelPass::query()
                ->where(function ($query) use ($employee) {
                    $query->where('employee_id', $employee->id)
                        ->orWhereHas('passengers', fn ($passengers) => $passengers->where('employee_id', $employee->id));
                })
                ->get(['id', 'status', 'department_approver_employee_id', 'operations_manager_employee_id'])
                ->map(fn (TravelPass $row): string => $this->key($category, $row->id, $row->status, $row->department_approver_employee_id, $row->operations_manager_employee_id))
                ->all(),

            self::CATEGORY_TRAVEL_ORDER => OBTime::query()
                ->travelOrder()
                ->where('dtremid', $employee->dtrid)
                ->get(['id', 'emreq', 'saplv', 'suppapp', 'approapp'])
                ->map(fn (OBTime $row): string => $this->key($category, $row->id, $row->emreq, $row->saplv, $row->suppapp, $row->approapp))
                ->all(),

            self::CATEGORY_OFFICIAL_BUSINESS => OBTime::query()
                ->officialBusiness()
                ->where('dtremid', $employee->dtrid)
                ->get(['id', 'emreq', 'noteapp', 'suppapp', 'approapp'])
                ->map(fn (OBTime $row): string => $this->key($category, $row->id, $row->emreq, $row->noteapp, $row->suppapp, $row->approapp))
                ->all(),

            self::CATEGORY_LOCATOR_SLIP => EmployeeLocatorSlip::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'department_decided_at'])
                ->map(fn (EmployeeLocatorSlip $row): string => $this->key($category, $row->id, $row->status, $row->department_decided_at?->toIso8601String()))
                ->all(),

            self::CATEGORY_OVERTIME_REQUEST => Ovtimereq::query()
                ->where('emdtrid', $employee->dtrid)
                ->get(['id', 'appnoted', 'apphead', 'appreq', 'hrrec', 'delclaim', 'department_approver_source'])
                ->map(fn (Ovtimereq $row): string => $this->key($category, $row->id, $row->appnoted, $row->apphead, $row->appreq, $row->hrrec, $row->delclaim, $row->department_approver_source))
                ->all(),

            self::CATEGORY_OVERTIME_CLAIM => Ovtimereq::query()
                ->where(function ($query) use ($employee) {
                    $query->where('emid', $employee->id)
                        ->orWhere('emdtrid', $employee->dtrid);
                })
                ->where('appreq', '1')
                ->where('hrrec', '1')
                ->where('delclaim', '0')
                ->get(['id', 'reqclaim', 'appreqclaim', 'hrrecclaim', 'delclaim'])
                ->map(fn (Ovtimereq $row): string => $this->key($category, $row->id, $row->reqclaim, $row->appreqclaim, $row->hrrecclaim, $row->delclaim))
                ->all(),

            self::CATEGORY_CASH_ADVANCE => CashAdvance::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'operations_manager_status', 'approved_amount'])
                ->map(fn (CashAdvance $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status, $row->approved_amount))
                ->all(),

            self::CATEGORY_COMPANY_LOAN => CompanyLoanRequest::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'department_approval_status', 'approved_amount', 'approved_term_months'])
                ->map(fn (CompanyLoanRequest $row): string => $this->key($category, $row->id, $row->status, $row->department_approval_status, $row->approved_amount, $row->approved_term_months))
                ->all(),

            self::CATEGORY_RETENTION => EmployeeRetentionRequest::query()
                ->where('employee_id', $employee->id)
                ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
                ->get(['id', 'status', 'operations_manager_status', 'employee_acknowledgment_status'])
                ->map(fn (EmployeeRetentionRequest $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status, $row->employee_acknowledgment_status))
                ->all(),

            self::CATEGORY_GOVERNMENT_LOAN => GovernmentLoan::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'agency_status', 'department_approver_employee_id'])
                ->map(fn (GovernmentLoan $row): string => $this->key($category, $row->id, $row->status, $row->agency_status, $row->department_approver_employee_id))
                ->all(),

            self::CATEGORY_RETENTION_WITHDRAWAL => EmployeeRetentionWithdrawalRequest::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'operations_manager_status'])
                ->map(fn (EmployeeRetentionWithdrawalRequest $row): string => $this->key($category, $row->id, $row->status, $row->operations_manager_status))
                ->all(),

            self::CATEGORY_SERVICE_CHARGE => ServiceChargeFiling::query()
                ->where('employee_id', $employee->id)
                ->get(['id', 'status', 'applied_to_payroll'])
                ->map(fn (ServiceChargeFiling $row): string => $this->key($category, $row->id, $row->status, $row->applied_to_payroll))
                ->all(),

            default => [],
        };
    }

    private function key(string $category, int|string $id, mixed ...$state): string
    {
        return implode(':', array_merge(
            [self::READ_KEY_PREFIX . $category, (string) $id],
            array_map(static fn ($value): string => $value === null ? 'null' : (string) $value, $state)
        ));
    }

    private function resolveEmployee(?UserModel $user): ?EmployeeModel
    {
        if (! $user || ! $user->hasValidEmployeeContext()) {
            return null;
        }

        if ($user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()->find($user->employee_id);
    }

    private function emptyState(): array
    {
        return [
            'has_unread' => false,
            'categories' => [],
            'tabs' => ['filling' => false],
        ];
    }
}
