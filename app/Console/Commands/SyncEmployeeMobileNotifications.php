<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UserManagement\UserModel;
use App\Services\Employee\ApprovalNotificationService;
use App\Services\Employee\FilingNotificationService;
use App\Services\Employee\OtherNotificationService;
use App\Services\MobileEmployeeNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SyncEmployeeMobileNotifications extends Command
{
    protected $signature = 'mobile:notifications:sync';
    protected $description = 'Send FCM updates for employee filings, approvals, and announcements.';

    /** @var array<string, array{table:string, owner:string, dates:list<string>, times:list<string>, places:list<string>, title?:string}> */
    private const DETAIL_SOURCES = [
        'leave' => ['table' => 'leavefile', 'owner' => 'emid', 'dates' => ['dincfdate', 'dinctdate'], 'times' => [], 'places' => []],
        'travel-pass' => ['table' => 'travel_passes', 'owner' => 'employee_id', 'dates' => ['travel_date'], 'times' => ['time_of_travel'], 'places' => ['destination']],
        'official-business' => ['table' => 'obtime', 'owner' => 'dtremid', 'dates' => ['dfdate', 'dtdate'], 'times' => ['tinam', 'toutam', 'tinpm', 'toutpm'], 'places' => ['placevisit']],
        'travel-order' => ['table' => 'obtime', 'owner' => 'dtremid', 'dates' => ['dfdate', 'dtdate'], 'times' => ['tinam', 'toutam', 'tinpm', 'toutpm'], 'places' => ['placevisit']],
        'locator-slip' => ['table' => 'employee_locator_slips', 'owner' => 'employee_id', 'dates' => ['slip_date'], 'times' => ['time_from', 'time_to'], 'places' => []],
        'overtime-request' => ['table' => 'ovtimereq', 'owner' => 'emid', 'dates' => ['ot_start_at', 'ot_end_at'], 'times' => ['ot_start_at', 'ot_end_at'], 'places' => []],
        'overtime-claim' => ['table' => 'ovtimereq', 'owner' => 'emid', 'dates' => ['ot_start_at', 'ot_end_at'], 'times' => ['ot_start_at', 'ot_end_at'], 'places' => []],
        'cash-advance' => ['table' => 'cash_advances', 'owner' => 'employee_id', 'dates' => ['requested_at'], 'times' => [], 'places' => []],
        'company-loan' => ['table' => 'company_loan_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'government-loan' => ['table' => 'government_loans', 'owner' => 'employee_id', 'dates' => ['application_date'], 'times' => [], 'places' => []],
        'government-loans' => ['table' => 'government_loans', 'owner' => 'employee_id', 'dates' => ['application_date'], 'times' => [], 'places' => []],
        'retention-filing' => ['table' => 'employee_retention_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'retention-requests' => ['table' => 'employee_retention_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'retention' => ['table' => 'employee_retention_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'retention-withdrawal' => ['table' => 'employee_retention_withdrawal_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'retention-withdrawals' => ['table' => 'employee_retention_withdrawal_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'retention-stop' => ['table' => 'employee_retention_stop_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => []],
        'account-charge' => ['table' => 'employee_charge_authorization_requests', 'owner' => 'employee_id', 'dates' => ['incident_date'], 'times' => [], 'places' => []],
        'authorization-to-deduct' => ['table' => 'employee_charge_authorization_requests', 'owner' => 'employee_id', 'dates' => ['incident_date'], 'times' => [], 'places' => []],
        'service-charge' => ['table' => 'service_charge_filings', 'owner' => 'employee_id', 'dates' => ['filing_date'], 'times' => [], 'places' => []],
        'benefit-advance' => ['table' => 'benefit_advance_requests', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => [], 'title' => 'payroll period'],
        'monetization' => ['table' => 'leave_monetization_applications', 'owner' => 'employee_id', 'dates' => ['created_at'], 'times' => [], 'places' => [], 'title' => 'claim_year'],
        'announcement' => ['table' => 'announcements', 'owner' => '', 'dates' => ['posted_at'], 'times' => [], 'places' => []],
        'announcements' => ['table' => 'announcements', 'owner' => '', 'dates' => ['posted_at'], 'times' => [], 'places' => []],
        'memos' => ['table' => 'memos', 'owner' => 'employee_id', 'dates' => ['assigned_at'], 'times' => [], 'places' => []],
    ];

    private const APPROVALS = [
        'leave' => ['Leave approval needed', 'leave'],
        'travel_pass' => ['Travel Pass approval needed', 'travel-pass'],
        'official_business' => ['Official Business approval needed', 'official-business'],
        'locator_slip' => ['Locator Slip approval needed', 'locator-slip'],
        'travel_order' => ['Travel Order approval needed', 'travel-order'],
        'overtime_request' => ['Overtime Request needs approval', 'overtime-request'],
        'overtime_claim' => ['Overtime claim approval needed', 'overtime-claim'],
        'employee_retention_requests' => ['Retention request approval needed', 'retention-requests'],
        'general_charge_requests' => ['Account charge approval needed', 'account-charge'],
        'cash_advance_requests' => ['Cash advance approval needed', 'cash-advance'],
        'company_loan_requests' => ['Company loan approval needed', 'company-loan'],
        'benefit_advance' => ['13th month advance approval needed', 'benefit-advance'],
        'government_loan_requests' => ['Government loan approval needed', 'government-loans'],
        'retention_withdrawal_requests' => ['Retention withdrawal approval needed', 'retention-withdrawals'],
        'service_charge' => ['Service charge approval needed', 'service-charge'],
        'monetization' => ['Leave monetization approval needed', 'monetization'],
    ];

    private const FILINGS = [
        FilingNotificationService::CATEGORY_LEAVE => ['Leave request updated', 'leave'],
        FilingNotificationService::CATEGORY_TRAVEL_PASS => ['Travel Pass updated', 'travel-pass'],
        FilingNotificationService::CATEGORY_TRAVEL_ORDER => ['Travel Order updated', 'travel-order'],
        FilingNotificationService::CATEGORY_OFFICIAL_BUSINESS => ['Official Business updated', 'official-business'],
        FilingNotificationService::CATEGORY_LOCATOR_SLIP => ['Locator Slip updated', 'locator-slip'],
        FilingNotificationService::CATEGORY_OVERTIME_REQUEST => ['Overtime request updated', 'overtime-request'],
        FilingNotificationService::CATEGORY_OVERTIME_CLAIM => ['Overtime claim updated', 'overtime-claim'],
        FilingNotificationService::CATEGORY_CASH_ADVANCE => ['Cash advance updated', 'cash-advance'],
        FilingNotificationService::CATEGORY_COMPANY_LOAN => ['Company loan updated', 'company-loan'],
        FilingNotificationService::CATEGORY_RETENTION => ['Retention request updated', 'retention-filing'],
        FilingNotificationService::CATEGORY_GOVERNMENT_LOAN => ['Government loan updated', 'government-loan'],
        FilingNotificationService::CATEGORY_RETENTION_WITHDRAWAL => ['Retention withdrawal updated', 'retention-withdrawal'],
        FilingNotificationService::CATEGORY_SERVICE_CHARGE => ['Service charge updated', 'service-charge'],
    ];

    public function handle(MobileEmployeeNotificationService $notifications): int
    {
        if (! Schema::hasTable('empdev') || ! Schema::hasTable('mobile_notifications')) {
            return self::SUCCESS;
        }

        $employeeIds = DB::table('empdev')->whereNotNull('fcm_token')->where('fcm_token', '<>', '')
            ->distinct()->pluck('emid')->map(static fn ($id): int => (int) $id)->all();
        if ($employeeIds === []) return self::SUCCESS;

        $users = UserModel::query()->whereIn('employee_id', $employeeIds)->get();
        $auth = Auth::guard();
        $previous = $auth->user();
        try {
            foreach ($users as $user) {
                if (! $user->hasValidEmployeeContext()) continue;
                $auth->setUser($user);
                try {
                    $this->syncEmployee($user, $notifications);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        } finally {
            if ($previous) $auth->setUser($previous);
            elseif (method_exists($auth, 'forgetUser')) $auth->forgetUser();
        }

        return self::SUCCESS;
    }

    private function syncEmployee(UserModel $user, MobileEmployeeNotificationService $notifications): void
    {
        $employeeId = (int) $user->employee_id;
        $stateCacheKey = 'mobile-notification-state:employee:'.$employeeId;
        $previous = Cache::get($stateCacheKey);
        $current = [];

        $approvalNotifications = app(ApprovalNotificationService::class);
        $approvals = $approvalNotifications->pendingApprovalCounts($user);
        foreach (self::APPROVALS as $key => [$title, $module]) {
            $count = max(0, (int) ($approvals[$key] ?? 0));
            $itemKeys = $approvalNotifications->pendingNotificationItemKeys($user, $key);
            if ($itemKeys === [] && $count > 0) $itemKeys = ['count:'.$count];
            $snapshotKey = 'approval:'.$key;
            $current[$snapshotKey] = array_values($itemKeys);
            $this->notifyAddedItems($previous, $snapshotKey, $itemKeys, $employeeId, $notifications, $title, 'approval', [
                'screen' => 'approval', 'module' => $module,
            ]);
        }

        $filingNotifications = app(FilingNotificationService::class);
        $filings = $filingNotifications->state($user, true)['categories'] ?? [];
        foreach (self::FILINGS as $key => [$title, $service]) {
            $itemKeys = $filings[$key]['unread_item_keys'] ?? [];
            $snapshotKey = 'filing:'.$key;
            $current[$snapshotKey] = array_values($itemKeys);
            $this->notifyAddedItems($previous, $snapshotKey, $itemKeys, $employeeId, $notifications, $title, 'filing_status', [
                'screen' => 'filing', 'module' => $service,
            ]);
        }

        $other = app(OtherNotificationService::class)->state($user, true)['categories'] ?? [];
        foreach ([
            'announcements' => ['New announcement', 'announcement', null, null],
            'memos' => ['Memo update', 'memos', null, null],
            'atd_authorization' => ['Authorization to Deduct needs your review', 'service', 'authorization-to-deduct', 'authorization'],
        ] as $key => [$title, $screen, $service, $type]) {
            $type ??= $key;
            $itemKeys = $other[$key]['unread_item_keys'] ?? [];
            $snapshotKey = 'other:'.$key;
            $current[$snapshotKey] = array_values($itemKeys);
            $this->notifyAddedItems($previous, $snapshotKey, $itemKeys, $employeeId, $notifications, $title, $type, [
                'screen' => $screen,
                ...($service === null ? [] : ['service' => $service]),
            ]);
        }

        Cache::put($stateCacheKey, $current, now()->addYears(5));
    }

    private function notifyAddedItems(mixed $previous, string $key, array $itemKeys, int $employeeId, MobileEmployeeNotificationService $notifications, string $title, string $type, array $target): void
    {
        $hasPriorSnapshot = is_array($previous) && is_array($previous[$key] ?? null);
        $priorKeys = $hasPriorSnapshot ? $previous[$key] : [];
        $added = array_values(array_diff($itemKeys, $priorKeys));
        foreach ($added as $itemKey) {
            $entityId = $this->entityIdFromItemKey($itemKey);
            $itemTarget = $target;
            if ($entityId !== null) $itemTarget['entity_id'] = $entityId;
            if ($type === 'authorization') {
                $itemTarget['source_type'] = str_contains((string) $itemKey, ':general_charge:')
                    ? 'general_charge'
                    : 'retention';
            }
            if ($type === 'approval' && str_contains((string) $itemKey, ':stop:')) {
                $itemTarget['source_type'] = 'retention_stop';
            }
            [$notificationTitle, $body] = $this->notificationCopy(
                $type,
                $title,
                $itemTarget,
                $entityId,
                $employeeId,
            );
            $notifications->send($employeeId, $type, $notificationTitle, $body, $itemTarget, $hasPriorSnapshot);
        }
    }

    /** Build useful push copy from the actual request, while keeping sensitive reasons out of lock-screen text. */
    private function notificationCopy(string $type, string $fallbackTitle, array $target, ?string $entityId, int $recipientEmployeeId): array
    {
        $source = (string) ($target['service'] ?? $target['module'] ?? $target['screen'] ?? '');
        if ($type === 'authorization' && isset($target['source_type'])) {
            $source = $target['source_type'] === 'general_charge' ? 'account-charge' : 'retention';
        } elseif ($type === 'approval' && ($target['source_type'] ?? null) === 'retention_stop') {
            $source = 'retention-stop';
        }
        $definition = self::DETAIL_SOURCES[$source] ?? null;
        $record = null;

        if ($definition && $entityId !== null && Schema::hasTable($definition['table'])) {
            $record = DB::table($definition['table'])->where('id', (int) $entityId)->first();
        }

        $notificationTitle = $fallbackTitle;
        if ($source === 'retention-stop') {
            $notificationTitle = 'Retention stop request approval needed';
        } elseif ($record && in_array($source, ['announcement', 'announcements'], true)) {
            $subject = trim((string) ($record->title ?? ''));
            if ($subject !== '') $notificationTitle = 'Announcement: '.$subject;
        }

        $parts = [];
        if (in_array($type, ['approval', 'filing_status', 'authorization'], true)) {
            $employeeName = $this->requestEmployeeName($record, $definition, $type, $recipientEmployeeId);
            if ($employeeName !== '') $parts[] = $employeeName;
        }

        if ($record && $definition) {
            $date = $this->recordDateLabel($record, $definition['dates']);
            if ($date !== '') $parts[] = $date;

            $time = $this->recordTimeLabel($record, $definition['times']);
            if ($time !== '') $parts[] = $time;

            foreach ($definition['places'] as $placeField) {
                $place = trim((string) ($record->{$placeField} ?? ''));
                if ($place !== '') {
                    $parts[] = $place;
                    break;
                }
            }

            if (($definition['title'] ?? null) === 'payroll period') {
                $period = trim((string) ($record->payroll_year ?? ''));
                if ($period !== '') $parts[] = 'Payroll year '.$period;
            }
            if (($definition['title'] ?? null) === 'claim_year') {
                $period = trim((string) ($record->claim_year ?? ''));
                if ($period !== '') $parts[] = 'Leave credit year '.$period;
            }

            if (in_array($source, ['announcement', 'announcements'], true)) {
                $description = trim(preg_replace('/\s+/', ' ', (string) ($record->description ?? '')) ?? '');
                if ($description !== '') $parts[] = mb_strimwidth($description, 0, 110, '...');
            }

            if ($type === 'memos') $parts[] = 'Open SFCHR to review';
        }

        if ($parts === []) {
            $parts[] = match ($type) {
                'approval' => 'A request is waiting for your review',
                'filing_status' => 'Your filing has a status update',
                'announcements' => 'A new or updated announcement is available',
                'memos' => 'A memo is available for review',
                'authorization' => 'An authorization needs your review',
                default => 'There is a new SFCHR update',
            };
        }

        return [$notificationTitle, implode(' | ', $parts)];
    }

    private function requestEmployeeName(?object $record, ?array $definition, string $type, int $recipientEmployeeId): string
    {
        $employeeId = null;
        if ($record && $definition) {
            $ownerField = $definition['owner'];
            if ($ownerField !== '' && isset($record->{$ownerField})) {
                if ($ownerField === 'dtremid') {
                    $employeeId = DB::table('employee')->where('dtrid', $record->{$ownerField})->value('id');
                } else {
                    $employeeId = $record->{$ownerField};
                }
            }
            $snapshot = trim((string) ($record->employee_name_snapshot ?? ''));
            if ($snapshot !== '') return $snapshot;
        }

        // Filing notifications are delivered to the employee who owns the filing.
        if ($employeeId === null && $type === 'filing_status') $employeeId = $recipientEmployeeId;
        if ($employeeId === null || ! Schema::hasTable('employee')) return '';

        $employee = DB::table('employee')->where('id', (int) $employeeId)->first(['fname', 'mname', 'lname']);
        if (! $employee) return '';

        return trim(implode(' ', array_filter([
            trim((string) ($employee->fname ?? '')),
            trim((string) ($employee->mname ?? '')),
            trim((string) ($employee->lname ?? '')),
        ], static fn (string $part): bool => $part !== '')));
    }

    private function recordDateLabel(object $record, array $fields): string
    {
        $values = [];
        foreach ($fields as $field) {
            $value = trim((string) ($record->{$field} ?? ''));
            if ($value === '') continue;
            $date = $this->formatNotificationDate($value);
            if ($date !== '' && ! in_array($date, $values, true)) $values[] = $date;
            if (count($values) === 2) break;
        }

        return match (count($values)) {
            0 => '',
            1 => $values[0],
            2 => $values[0] === $values[1] ? $values[0] : $values[0].' - '.$values[1],
            default => '',
        };
    }

    private function recordTimeLabel(object $record, array $fields): string
    {
        $values = [];
        foreach ($fields as $field) {
            $value = trim((string) ($record->{$field} ?? ''));
            if ($value === '') continue;
            $time = $this->formatNotificationTime($value);
            if ($time !== '' && ! in_array($time, $values, true)) $values[] = $time;
        }
        if ($values === []) return '';

        if (count($values) >= 4) {
            $am = array_slice($values, 0, 2);
            $pm = array_slice($values, 2, 2);
            return implode(' - ', $am).(count($pm) === 2 ? ', '.implode(' - ', $pm) : '');
        }

        return count($values) === 2 ? implode(' - ', $values) : $values[0];
    }

    private function formatNotificationDate(string $value): string
    {
        try {
            return Carbon::parse($value)->format('M j, Y');
        } catch (\Throwable) {
            return '';
        }
    }

    private function formatNotificationTime(string $value): string
    {
        try {
            return Carbon::parse($value)->format('g:i A');
        } catch (\Throwable) {
            return '';
        }
    }

    private function entityIdFromItemKey(mixed $itemKey): ?string
    {
        if ((is_int($itemKey) || (is_string($itemKey) && ctype_digit($itemKey))) && (int) $itemKey > 0) {
            return (string) (int) $itemKey;
        }
        if (str_starts_with((string) $itemKey, 'count:')) return null;
        $segments = explode(':', (string) $itemKey);
        foreach (array_slice($segments, 1) as $segment) {
            if ($segment !== '' && ctype_digit($segment) && (int) $segment > 0) {
                return (string) (int) $segment;
            }
        }

        return null;
    }
}
