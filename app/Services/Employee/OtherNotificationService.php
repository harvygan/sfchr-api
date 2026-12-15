<?php

declare(strict_types=1);

namespace App\Services\Employee;

use App\Models\Announcement;
use App\Models\AnnouncementView;
use App\Models\BackOfficeNotificationRead;
use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\Schema;

final class OtherNotificationService
{
    private const MEMO_NOTIFICATION_KEY = 'employee_memos';

    public function __construct(
        private readonly ApprovalNotificationService $approvalNotificationService
    ) {
    }

    /**
     * Return the employee's unread announcements and memos for the ribbon.
     *
     * Announcements already have item-level seen records. Memos reuse the
     * existing notification-read table so this feature does not add another
     * column to the memos table.
     */
    public function state(?UserModel $user, bool $includeItemKeys = false): array
    {
        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return $this->emptyState();
        }

        $announcementIds = $user->can('view employee announcements')
            ? $this->unseenAnnouncementIds($employee)
            : [];
        $announcementItemCount = count($announcementIds);
        $memoItemKeys = $user->can('view employee memos')
            ? $this->unacknowledgedMemoItemKeys($employee)
            : [];
        $memoUnreadKeys = array_values(array_diff($memoItemKeys, $this->readMemoKeys($user)));
        $memoUnreadCount = count($memoUnreadKeys);
        $atdUnreadCount = $this->approvalNotificationService->pendingAtdAuthorizationCount($user);
        $atdUnreadKeys = $includeItemKeys
            ? $this->approvalNotificationService->pendingNotificationItemKeys($user, 'atd_authorization')
            : [];

        $categories = [
            'announcements' => [
                'label' => 'Announcements',
                'unread_count' => $announcementItemCount,
                'has_unread' => $announcementItemCount > 0,
                ...($includeItemKeys ? ['unread_item_keys' => $announcementIds] : []),
            ],
            'memos' => [
                'label' => 'Memos',
                'unread_count' => $memoUnreadCount,
                'has_unread' => $memoUnreadCount > 0,
                ...($includeItemKeys ? ['unread_item_keys' => $memoUnreadKeys] : []),
            ],
            'atd_authorization' => [
                'label' => 'Authorization to Deduct',
                'unread_count' => $atdUnreadCount,
                'has_unread' => $atdUnreadCount > 0,
                ...($includeItemKeys ? ['unread_item_keys' => $atdUnreadKeys] : []),
            ],
        ];

        return [
            'has_unread' => collect($categories)->contains(fn (array $category): bool => $category['has_unread']),
            'categories' => $categories,
            'tabs' => [
                'employee-others' => collect($categories)->contains(fn (array $category): bool => $category['has_unread']),
            ],
        ];
    }

    /**
     * Mark the currently unacknowledged memos as read when the employee opens
     * the Memos page. A newly assigned memo receives a new item key and will
     * therefore show the dot again automatically.
     */
    public function markMemosRead(?UserModel $user): void
    {
        if (! $user
            || ! $user->hasValidEmployeeContext()
            || ! $user->can('view employee memos')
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
                'notification_key' => self::MEMO_NOTIFICATION_KEY,
            ],
            [
                'read_item_keys' => array_values(array_unique($this->unacknowledgedMemoItemKeys($employee))),
                'read_at' => now(),
            ]
        );
    }

    /**
     * Opening the Announcements page marks the currently visible announcements
     * as seen, matching the page-open behavior used by the other ribbon pages.
     */
    public function markAnnouncementsRead(?UserModel $user): void
    {
        if (! $user
            || ! $user->hasValidEmployeeContext()
            || ! $user->can('view employee announcements')) {
            return;
        }

        $employee = $this->resolveEmployee($user);

        if (! $employee) {
            return;
        }

        $announcementIds = Announcement::query()
            ->where('is_active', true)
            ->visibleToEmployee($employee->id)
            ->pluck('id');

        foreach ($announcementIds as $announcementId) {
            AnnouncementView::query()->updateOrCreate(
                [
                    'announcement_id' => (int) $announcementId,
                    'employee_id' => (int) $employee->id,
                ],
                [
                    'seen_at' => now(),
                ]
            );
        }
    }

    private function unseenAnnouncementIds(EmployeeModel $employee): array
    {
        return Announcement::query()
            ->where('is_active', true)
            ->visibleToEmployee($employee->id)
            ->where(function ($query) use ($employee) {
                $query->whereDoesntHave('views', function ($viewQuery) use ($employee) {
                    $viewQuery->where('employee_id', $employee->id);
                })->orWhereHas('views', function ($viewQuery) use ($employee) {
                    $viewQuery->where('employee_id', $employee->id)
                        ->whereColumn('seen_at', '<', 'announcements.updated_at');
                });
            })
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function unacknowledgedMemoItemKeys(EmployeeModel $employee): array
    {
        return Memo::query()
            ->where('employee_id', $employee->id)
            ->whereNull('acknowledged_at')
            ->whereDoesntHave('responses')
            ->pluck('id')
            ->map(fn ($id): string => self::MEMO_NOTIFICATION_KEY . ':' . (string) $id)
            ->values()
            ->all();
    }

    private function readMemoKeys(?UserModel $user): array
    {
        if (! $user || ! Schema::hasTable('backoffice_notification_reads')) {
            return [];
        }

        $read = BackOfficeNotificationRead::query()
            ->where('user_id', (int) $user->id)
            ->where('notification_key', self::MEMO_NOTIFICATION_KEY)
            ->first();

        return array_values(array_filter(
            $read?->read_item_keys ?? [],
            static fn ($key): bool => is_string($key) && $key !== ''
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
        $categories = [
            'announcements' => [
                'label' => 'Announcements',
                'unread_count' => 0,
                'has_unread' => false,
            ],
            'memos' => [
                'label' => 'Memos',
                'unread_count' => 0,
                'has_unread' => false,
            ],
            'atd_authorization' => [
                'label' => 'Authorization to Deduct',
                'unread_count' => 0,
                'has_unread' => false,
            ],
        ];

        return [
            'has_unread' => false,
            'categories' => $categories,
            'tabs' => ['employee-others' => false],
        ];
    }
}
