<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\System\LogHistory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ActivityLogReportService
{
    private const MODULE_OPTIONS = [
        'authentication' => 'Authentication',
        'attendance' => 'Attendance',
        'contribution' => 'Contribution',
        'dtr' => 'DTR',
        'employee' => 'Employee',
        'leave' => 'Leave',
        'loan' => 'Loan',
        'official_business' => 'Official Business',
        'overtime' => 'Overtime',
        'payroll' => 'Payroll',
        'setup' => 'Setup',
        'system' => 'System',
        'travel_order' => 'Travel Order',
        'user_management' => 'User Management',
    ];

    private const ACTION_OPTIONS = [
        'view' => 'View',
        'create' => 'Create',
        'update' => 'Update',
        'delete' => 'Delete',
        'approve' => 'Approve',
        'disapprove' => 'Disapprove',
        'download' => 'Download',
        'print' => 'Print',
        'login' => 'Login',
        'logout' => 'Logout',
        'other' => 'Other',
    ];

    public function moduleOptions(): array
    {
        return self::MODULE_OPTIONS;
    }

    public function actionOptions(): array
    {
        return self::ACTION_OPTIONS;
    }

    public function datatable(Request $request): array
    {
        $draw = max(0, (int) $request->integer('draw'));
        $start = max(0, (int) $request->integer('start'));
        $length = (int) $request->input('length', 25);

        if (! in_array($length, [10, 25, 50, 100], true)) {
            $length = 25;
        }

        $datasetQuery = $this->baseQuery();
        $this->applyScopedFilters($datasetQuery, $request);

        $recordsTotal = (clone $datasetQuery)->count('ul.logid');

        $filteredQuery = clone $datasetQuery;
        $this->applySearch($filteredQuery, trim((string) $request->input('search.value')));

        $recordsFiltered = (clone $filteredQuery)->count('ul.logid');

        $this->applyOrdering($filteredQuery, $request);

        $rows = $filteredQuery
            ->skip($start)
            ->take($length)
            ->get();

        $data = $rows->values()->map(function ($row, int $index) use ($start) {
            return $this->mapRow($row, $start + $index + 1);
        })->all();

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }

    private function baseQuery(): Builder
    {
        return LogHistory::query()
            ->from('ulog as ul')
            ->where('ul.log_version', 2)
            ->leftJoin('muser as u', 'ul.actor_user_id', '=', 'u.id')
            ->leftJoin('employee as e', 'ul.employee_id', '=', 'e.id')
            ->select([
                'ul.logid',
                'ul.uid',
                'ul.activity',
                'ul.logdate',
                'ul.actionType',
                'ul.logged_at',
                'ul.module_key',
                'ul.action_key',
                'ul.actor_user_id',
                'ul.employee_id',
                'ul.log_version',
                'u.id as user_id',
                'u.fullname as user_fullname',
                'u.username as username',
                'e.ecode as employee_code',
            ])
            ->selectRaw($this->employeeNameExpression() . ' as employee_name');
    }

    private function applyScopedFilters(Builder $query, Request $request): void
    {
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $module = trim((string) $request->input('module', ''));
        $action = trim((string) $request->input('action', ''));

        if ($dateFrom !== '') {
            $query->where('ul.logged_at', '>=', Carbon::parse($dateFrom)->startOfDay());
        }

        if ($dateTo !== '') {
            $query->where('ul.logged_at', '<=', Carbon::parse($dateTo)->endOfDay());
        }

        if ($module !== '' && array_key_exists($module, self::MODULE_OPTIONS)) {
            $query->where('ul.module_key', $module);
        }

        if ($action !== '' && array_key_exists($action, self::ACTION_OPTIONS)) {
            $query->where('ul.action_key', $action);
        }
    }

    private function applySearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $query->where(function (Builder $nested) use ($search) {
            $nested->whereRaw(
                $this->filterableTextExpression() . ' like ?',
                ['%' . mb_strtolower($search) . '%']
            );

            if (ctype_digit($search)) {
                $numericSearch = (int) $search;

                $nested
                    ->orWhere('ul.logid', $numericSearch)
                    ->orWhere('ul.actor_user_id', $numericSearch)
                    ->orWhere('ul.employee_id', $numericSearch);
            }
        });
    }

    private function applyOrdering(Builder $query, Request $request): void
    {
        $columnIndex = (int) $request->input('order.0.column', 1);
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        match ($columnIndex) {
            1 => $query->orderBy('ul.logged_at', $direction)->orderBy('ul.logid', $direction),
            2 => $query->orderByRaw(
                "COALESCE(NULLIF(TRIM(u.fullname), ''), NULLIF(TRIM(u.username), ''), CAST(ul.actor_user_id AS CHAR), ul.uid) {$direction}"
            ),
            3 => $query->orderByRaw($this->employeeNameExpression() . ' ' . $direction),
            6 => $query->orderBy('ul.activity', $direction),
            default => $query->orderBy('ul.logged_at', 'desc')->orderBy('ul.logid', 'desc'),
        };
    }

    private function mapRow(object $row, int $rowNumber): array
    {
        $moduleKey = trim((string) ($row->module_key ?? ''));
        $actionKey = trim((string) ($row->action_key ?? ''));
        $legacyUid = trim((string) ($row->uid ?? ''));
        $actorUserId = isset($row->actor_user_id) ? (int) $row->actor_user_id : null;

        $userDisplay = trim((string) ($row->user_fullname ?? ''));
        if ($userDisplay === '') {
            $userDisplay = trim((string) ($row->username ?? ''));
        }

        if ($userDisplay === '') {
            $userDisplay = $actorUserId !== null && $actorUserId > 0
                ? 'User #' . $actorUserId
                : ($legacyUid !== '' ? 'User #' . $legacyUid : 'Unknown User');
        }

        $employeeName = trim((string) ($row->employee_name ?? ''));

        return [
            'row_number' => $rowNumber,
            'logid' => (int) ($row->logid ?? 0),
            'uid' => $legacyUid,
            'actor_user_id' => $actorUserId,
            'logged_at' => $this->formatLoggedAt($row->logged_at ?? null, $row->logdate ?? null),
            'user_display' => $userDisplay,
            'username' => $this->cleanValue((string) ($row->username ?? '')),
            'employee_name' => $employeeName !== '' ? $employeeName : 'N/A',
            'employee_code' => trim((string) ($row->employee_code ?? '')),
            'module_key' => $moduleKey !== '' ? $moduleKey : 'system',
            'module_label' => $this->resolveLabel($moduleKey, self::MODULE_OPTIONS, 'System'),
            'action_key' => $actionKey !== '' ? $actionKey : 'other',
            'action_label' => $this->resolveLabel($actionKey, self::ACTION_OPTIONS, 'Other'),
            'stored_action_type' => $this->cleanValue((string) ($row->actionType ?? '')),
            'activity' => $this->cleanValue((string) ($row->activity ?? '')),
            'activity_preview' => $this->preview((string) ($row->activity ?? '')),
        ];
    }

    private function resolveLabel(string $key, array $options, string $default): string
    {
        $normalizedKey = trim($key);

        if ($normalizedKey === '') {
            return $default;
        }

        if (isset($options[$normalizedKey])) {
            return $options[$normalizedKey];
        }

        return Str::headline(str_replace('_', ' ', $normalizedKey));
    }

    private function formatLoggedAt(mixed $loggedAt, mixed $rawLogDate): string
    {
        $parsedValue = trim((string) ($loggedAt ?? ''));

        if ($parsedValue !== '') {
            try {
                return Carbon::parse($parsedValue)->format('Y-m-d h:i:s A');
            } catch (\Throwable) {
                // Fall back to the raw value below.
            }
        }

        $rawValue = trim((string) ($rawLogDate ?? ''));

        return $rawValue !== '' ? $rawValue : 'N/A';
    }

    private function preview(string $value): string
    {
        $text = preg_replace('/\s+/', ' ', trim($value)) ?? '';

        return Str::limit($text, 120);
    }

    private function cleanValue(string $value): string
    {
        $text = trim($value);

        return $text !== '' ? $text : 'N/A';
    }

    private function employeeNameExpression(): string
    {
        return "TRIM(CONCAT_WS(' ', NULLIF(e.fname, ''), NULLIF(e.mname, ''), NULLIF(e.lname, '')))";
    }

    private function filterableTextExpression(): string
    {
        return "LOWER(CONCAT_WS(' ',
            COALESCE(ul.activity, ''),
            COALESCE(ul.actionType, ''),
            COALESCE(ul.module_key, ''),
            COALESCE(ul.action_key, ''),
            COALESCE(CAST(ul.logid AS CHAR), ''),
            COALESCE(CAST(ul.actor_user_id AS CHAR), ''),
            COALESCE(CAST(ul.employee_id AS CHAR), ''),
            COALESCE(u.fullname, ''),
            COALESCE(u.username, ''),
            COALESCE(e.ecode, ''),
            COALESCE(e.fname, ''),
            COALESCE(e.mname, ''),
            COALESCE(e.lname, '')
        ))";
    }
}
