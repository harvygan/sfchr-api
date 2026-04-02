<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\System\LogHistory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ActivityLogReportService
{
    private const FILTER_KEY_CACHE = 'report_activity_logs_filter_keys';
    private const FILTER_KEY_CACHE_TTL_MINUTES = 15;

    private const MODULE_OPTIONS = [
        'benefit' => 'Benefit',
        'attendance' => 'Attendance',
        'branch' => 'Branch',
        'deduction' => 'Deduction',
        'department' => 'Department',
        'employee' => 'Employee',
        'position' => 'Position',
        'salary_grade' => 'Salary Grade',
        'user_level' => 'User Level',
        'username' => 'Username',
        'holiday' => 'Holiday',
        'loan' => 'Loan',
        'obligatory_deduction' => 'Obligatory Deduction',
        'dtr_monthly_schedule' => 'DTR Monthly Schedule',
        'schedule_of_benefits' => 'Schedule of Benefits',
        'schedule_of_deduction' => 'Schedule of Deduction',
        'other_benefits' => 'Other Benefits',
        'payroll_sheet' => 'Payroll Sheet',
        'payroll_salary' => 'Payroll Salary',
        'adjustment_benefit' => 'Adjustment Benefit',
        'adjustment_deduction' => 'Adjustment Deduction',
        'employee_benefit' => 'Employee Benefit',
        'employee_dtr_schedule' => 'Employee DTR Schedule',
        'employee_obligatory_deduction' => 'Employee Obligatory Deduction',
        'employee_leave_credit' => 'Employee Leave Credit',
        'resign' => 'Resign',
        'employee_salary' => 'Employee Salary',
        'employee_dtr_adjustment' => 'Employee DTR Adjustment',
        'dtr_filling_leave' => 'DTR Filling Leave',
        'dtr_filling_official_business' => 'DTR Filling Official Business',
        'dtr_filling_overtime_claim' => 'DTR Filling Overtime Claim',
        'dtr_filling_overtime_request' => 'DTR Filling Overtime Request',
        'dtr_filling_travel_order' => 'DTR Filling Travel Order',
        'dtr_overtime' => 'DTR Overtime',
        'dtr_late_record' => 'DTR Late Record',
        'dtr_record' => 'DTR Record',
        'loan_individual_report' => 'Loan Individual Report',
        'payslip_report' => 'Payslip Report',
        'payroll_report' => 'Payroll Report',
        'loan_monthly_report' => 'Loan Monthly Report',
        'loan_branch_report' => 'Loan Branch Report',
        'loan_summary_report' => 'Loan Summary Report',
        'leave_credit_individual_report' => 'Leave Credit Individual Report',
        'leave_credit_monitoring_report' => 'Leave Credit Monitoring Report',
        'leave_credit_monthly_report' => 'Leave Credit Monthly Report',
        'leave_credit_summary_report' => 'Leave Credit Summary Report',
        'employee_deduction_leave_report' => 'Employee Deduction Leave Report',
        'birthday_of_the_month' => 'Birthday of the Month',
        'employee_information' => 'Employee Information',
        'dtr_post_deduction_salary_report' => 'DTR Post Deduction Salary Report',
        'dtr_late_summary_report' => 'DTR Late Summary Report',
        'dtr_post_leave_credit_report' => 'DTR Post Leave Credit Report',
        'dtr_post_overtime_salary_report' => 'DTR Post Overtime Salary Report',
        'leave_report' => 'Leave Report',
        'official_business_report' => 'Official Business Report',
        'overtime_claim_report' => 'Overtime Claim Report',
        'overtime_request_report' => 'Overtime Request Report',
        'travel_order_report' => 'Travel Order Report',
        'contribution_summary_report' => 'Contribution Summary Report',
        'contribution_report' => 'Contribution Report',
        'leave_approval' => 'Leave Approval',
        'filling_leave' => 'Filling Leave',
        'employee_my_dtr' => 'Employee My DTR',
        'official_business_approval' => 'Official Business Approval',
        'filling_official_business' => 'Filling Official Business',
        'overtime_claim_approval' => 'Overtime Claim Approval',
        'filling_overtime_claim' => 'Filling Overtime Claim',
        'overtime_request_approval' => 'Overtime Request Approval',
        'filling_overtime_request' => 'Filling Overtime Request',
        'employee_payslip' => 'Employee Payslip',
        'travel_order_approval' => 'Travel Order Approval',
        'filling_travel_order' => 'Filling Travel Order',
        'authentication' => 'Authentication',
        'change_password' => 'Change Password',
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
        return $this->filterOptionsByAvailableKeys(
            self::MODULE_OPTIONS,
            $this->availableFilterKeys()['modules']
        );
    }

    public function actionOptions(): array
    {
        return $this->filterOptionsByAvailableKeys(
            self::ACTION_OPTIONS,
            $this->availableFilterKeys()['actions']
        );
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
            ->leftJoin('muser as u', 'ul.actor_user_id', '=', 'u.id')
            ->leftJoin('employee as e', 'ul.employee_id', '=', 'e.id')
            ->select([
                'ul.logid',
                'ul.activity',
                'ul.logged_at',
                'ul.module_key',
                'ul.action_key',
                'ul.actor_user_id',
                'ul.employee_id',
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
                "COALESCE(NULLIF(TRIM(u.fullname), ''), NULLIF(TRIM(u.username), ''), CAST(ul.actor_user_id AS CHAR)) {$direction}"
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
        $actorUserId = isset($row->actor_user_id) ? (int) $row->actor_user_id : null;

        $userDisplay = trim((string) ($row->user_fullname ?? ''));
        if ($userDisplay === '') {
            $userDisplay = trim((string) ($row->username ?? ''));
        }

        if ($userDisplay === '') {
            $userDisplay = $actorUserId !== null && $actorUserId > 0
                ? 'User #' . $actorUserId
                : 'Unknown User';
        }

        $employeeName = trim((string) ($row->employee_name ?? ''));

        return [
            'row_number' => $rowNumber,
            'logid' => (int) ($row->logid ?? 0),
            'actor_user_id' => $actorUserId,
            'logged_at' => $this->formatLoggedAt($row->logged_at ?? null),
            'user_display' => $userDisplay,
            'username' => $this->cleanValue((string) ($row->username ?? '')),
            'employee_name' => $employeeName !== '' ? $employeeName : 'N/A',
            'employee_code' => trim((string) ($row->employee_code ?? '')),
            'module_key' => $moduleKey !== '' ? $moduleKey : 'system',
            'module_label' => $this->resolveLabel($moduleKey, self::MODULE_OPTIONS, 'System'),
            'action_key' => $actionKey !== '' ? $actionKey : 'other',
            'action_label' => $this->resolveLabel($actionKey, self::ACTION_OPTIONS, 'Other'),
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

    private function availableFilterKeys(): array
    {
        return Cache::remember(
            self::FILTER_KEY_CACHE,
            now()->addMinutes(self::FILTER_KEY_CACHE_TTL_MINUTES),
            function (): array {
                return [
                    'modules' => LogHistory::query()
                        ->from('ulog as ul')
                        ->whereNotNull('ul.module_key')
                        ->where('ul.module_key', '!=', '')
                        ->distinct()
                        ->pluck('ul.module_key')
                        ->map(fn ($value) => trim((string) $value))
                        ->filter(fn (string $key) => isset(self::MODULE_OPTIONS[$key]))
                        ->values()
                        ->all(),
                    'actions' => LogHistory::query()
                        ->from('ulog as ul')
                        ->whereNotNull('ul.action_key')
                        ->where('ul.action_key', '!=', '')
                        ->distinct()
                        ->pluck('ul.action_key')
                        ->map(fn ($value) => trim((string) $value))
                        ->filter(fn (string $key) => isset(self::ACTION_OPTIONS[$key]))
                        ->values()
                        ->all(),
                ];
            }
        );
    }

    private function filterOptionsByAvailableKeys(array $masterOptions, array $availableKeys): array
    {
        if ($availableKeys === []) {
            return [];
        }

        $availableLookup = array_fill_keys($availableKeys, true);

        return array_filter(
            $masterOptions,
            static fn (string $key): bool => isset($availableLookup[$key]),
            ARRAY_FILTER_USE_KEY
        );
    }

    private function formatLoggedAt(mixed $loggedAt): string
    {
        $parsedValue = trim((string) ($loggedAt ?? ''));

        if ($parsedValue !== '') {
            try {
                return Carbon::parse($parsedValue)->format('Y-m-d h:i:s A');
            } catch (\Throwable) {
                return $parsedValue;
            }
        }

        return 'N/A';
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
