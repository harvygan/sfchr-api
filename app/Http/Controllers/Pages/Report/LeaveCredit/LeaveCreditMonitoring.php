<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Report\LeaveReportDataService;
use App\Services\Report\LeaveCreditReportDataService;
use App\Services\Report\LeaveTemplateWorkbookService;
use App\Services\Report\ReportExportSettingsService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;

class LeaveCreditMonitoring extends Controller
{
    private const MODULE_KEY = 'leave_credit_monitoring_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveReportDataService $leaveReportData,
        private readonly LeaveCreditReportDataService $creditReportData,
        private readonly LeaveTemplateWorkbookService $leaveWorkbook,
        private readonly ReportExportSettingsService $reportSettings
    )
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report leave credit monitoring'), 403);

        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        $this->writeActivityLog(
            activity: 'Viewed leave credit monitoring report page for summary, sick leave, and vacation leave balances.'
        );

        return view('pages.report.LeaveCredit.monitoring', compact('branches', 'departments'));
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'month'         => ['required', 'numeric', 'between:1,12'],
            'year'          => ['required', 'integer', 'digits:4'],
            'tab'           => ['nullable', 'string', 'in:summary,sl,vl,sil'],
        ]);
    }

    private function resolveMonthYear(Request $request): array
    {
        $month = (int) ($request->month ?: now()->month);
        $month = max(1, min(12, $month));
        $month = str_pad((string) $month, 2, '0', STR_PAD_LEFT);

        $year = (int) ($request->year ?: now()->year);

        return [$month, $year];
    }

    private function monthBounds(string $month, int $year): array
    {
        $monthInt = max(1, min(12, (int) $month));

        $start = Carbon::createFromDate($year, $monthInt, 1)->startOfDay();
        $end = (clone $start)->endOfMonth();
        $prevEnd = (clone $start)->subDay()->endOfDay();
        $yearStart = Carbon::createFromDate($year, 1, 1)->startOfDay();

        return [$yearStart, $start, $end, $prevEnd];
    }

    private function employees(Request $request): Collection
    {
        $columns = ['id', 'dtrid', 'fname', 'mname', 'lname'];
        foreach (['branch', 'dept'] as $column) {
            $columns[] = Schema::hasColumn('employee', $column)
                ? $column
                : DB::raw('NULL as '.$column);
        }

        return EmployeeModel::query()
            ->select($columns)
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch', $request->branch_id))
            ->when($request->filled('department_id'), fn ($q) => $q->where('dept', $request->department_id))
            ->orderBy('lname')
            ->orderBy('fname')
            ->get();
    }

    private function employeeName($emp): string
    {
        return trim(
            ($emp->lname ?? '') . ', ' .
            ($emp->fname ?? '') .
            (!empty($emp->mname) ? ', ' . $emp->mname : '')
        );
    }

    private function trunc(float|int|string|null $value, int $precision = 3): float
    {
        $num = (float) ($value ?? 0);
        $factor = 10 ** $precision;

        if ($num >= 0) {
            return floor($num * $factor) / $factor;
        }

        return ceil($num * $factor) / $factor;
    }

    private function loadLeaveConsumeMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (!Schema::hasTable('leaveconsume') || $employees->isEmpty()) {
            return [];
        }

        $ids = $employees->pluck('id')->filter()->unique()->values();
        $hasBucket = Schema::hasColumn('leavefile', 'leave_credit_bucket');
        $hasSil = Schema::hasColumn('leaveconsume', 'sil');
        $columns = ['lc.emid', 'lc.dateeffect', 'lc.sl', 'lc.vl'];
        if ($hasSil) {
            $columns[] = 'lc.sil';
        }
        if ($hasBucket) {
            $columns[] = 'lf.leave_credit_bucket';
        }

        $map = [];
        $rows = DB::table('leaveconsume as lc')
            ->leftJoin('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->whereIn('lc.emid', $ids)
            ->whereBetween('lc.dateeffect', [$from->toDateString(), $to->toDateString()])
            ->get($columns);

        foreach ($rows as $row) {
            $buckets = $this->leaveReportData->sourceUsageBuckets($row, $hasBucket);
            $employeeKey = (string) $row->emid;
            $dateKey = Carbon::parse($row->dateeffect)->toDateString();
            $key = $daily ? $employeeKey . '|' . $dateKey : $employeeKey;

            if (! isset($map[$key])) {
                $map[$key] = $this->emptyBuckets();
            }

            foreach (array_keys($map[$key]) as $bucket) {
                $map[$key][$bucket] += $buckets[$bucket];
            }
        }

        if (! $daily) {
            return collect($map)->mapWithKeys(function (array $values, string $employeeId): array {
                return [$employeeId => $values];
            })->all();
        }

        $nested = [];
        foreach ($map as $key => $values) {
            [$employeeId, $date] = explode('|', $key, 2);
            $nested[$employeeId][$date] = $values;
        }

        return $nested;
    }

    private function loadLatePostMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (!Schema::hasTable('laterecordpost') || !Schema::hasTable('leavecreditrec') || $employees->isEmpty()) {
            return [];
        }

        $dtrids = $employees->pluck('dtrid')->filter()->unique()->values();
        if ($dtrids->isEmpty()) {
            return [];
        }

        $normalizedSourceIds = Schema::hasTable('dtr_leave_credit_conversions')
            ? DB::table('dtr_leave_credit_conversions')
                ->where('status', 'active')
                ->pluck('source_record_id')
                ->filter()
                ->map(fn ($id): string => (string) $id)
                ->all()
            : [];

        $rows = DB::table('laterecordpost as lp')
            ->join('leavecreditrec as lcr', function ($join) {
                $join->on('lcr.recid', '=', 'lp.id')
                    ->where('lcr.typerec', '=', '5');
            })
            ->whereIn('lp.emid', $dtrids)
            ->whereBetween('lp.postdate', [$from->toDateString(), $to->toDateString()])
            ->where('lp.crtype', '2')
            ->when($normalizedSourceIds !== [], fn ($q) => $q->whereNotIn('lp.id', $normalizedSourceIds))
            ->get(['lp.emid', 'lp.id as source_id', 'lp.postdate', 'lcr.sickrec', 'lcr.vacrec'])
            ->unique(fn ($row): string => (string) $row->emid . '|' . (string) $row->source_id);

        $map = [];
        foreach ($rows as $r) {
            $sl = (float) ($r->sickrec ?? 0);
            $vl = (float) ($r->vacrec ?? 0);
            if ($daily) {
                $date = Carbon::parse($r->postdate)->toDateString();
                $map[$r->emid][$date] ??= $this->emptyBuckets();
                $map[$r->emid][$date]['sl'] += $sl;
                $map[$r->emid][$date]['vl'] += $vl;
            } else {
                $map[$r->emid] ??= $this->emptyBuckets();
                $map[$r->emid]['sl'] += $sl;
                $map[$r->emid]['vl'] += $vl;
            }
        }

        foreach ($map as $employeeId => $values) {
            if ($daily) {
                foreach ($values as $date => $pair) {
                    $map[$employeeId][$date] = [
                        'sl' => $this->trunc($pair['sl'], 3),
                        'vl' => $this->trunc($pair['vl'], 3),
                        'sil' => 0.0,
                    ];
                }
            } else {
                $map[$employeeId] = [
                    'sl' => $this->trunc($values['sl'], 3),
                    'vl' => $this->trunc($values['vl'], 3),
                    'sil' => 0.0,
                ];
            }
        }

        return $map;
    }

    private function loadNormalizedConversionMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (! Schema::hasTable('dtr_leave_credit_conversions') || $employees->isEmpty()) {
            return [];
        }

        $hasPostingMode = Schema::hasColumn('dtr_leave_credit_conversions', 'posting_mode');
        $rows = DB::table('dtr_leave_credit_conversions')
            ->whereIn('employee_id', $employees->pluck('id')->filter()->unique()->values())
            ->whereBetween('source_date', [$from->toDateString(), $to->toDateString()])
            ->where('status', 'active')
            ->when($hasPostingMode, fn ($q) => $q->where('posting_mode', 'leave_credit'))
            ->get(['employee_id', 'source_date', 'bucket', 'leave_units']);

        $map = [];
        foreach ($rows as $row) {
            $bucket = strtolower((string) ($row->bucket ?? ''));
            if (! in_array($bucket, ['vl', 'sl', 'sil'], true)) {
                continue;
            }

            $employeeKey = (string) $row->employee_id;
            $dateKey = Carbon::parse($row->source_date)->toDateString();
            $key = $daily ? $employeeKey . '|' . $dateKey : $employeeKey;
            $map[$key] ??= $this->emptyBuckets();
            $map[$key][$bucket] += (float) ($row->leave_units ?? 0);
        }

        if (! $daily) {
            foreach ($map as $employeeId => $values) {
                $map[$employeeId] = array_map(
                    fn (float|int $value): float => $this->trunc($value, 3),
                    $values
                );
            }

            return $map;
        }

        $nested = [];
        foreach ($map as $key => $values) {
            [$employeeId, $date] = explode('|', $key, 2);
            $nested[$employeeId][$date] = array_map(
                fn (float|int $value): float => $this->trunc($value, 3),
                $values
            );
        }

        return $nested;
    }

    /** @return array{sl: float, vl: float, sil: float} */
    private function emptyBuckets(): array
    {
        return ['sl' => 0.0, 'vl' => 0.0, 'sil' => 0.0];
    }

    private function addPair(array $a, array $b): array
    {
        return [
            'sl' => ($a['sl'] ?? 0) + ($b['sl'] ?? 0),
            'vl' => ($a['vl'] ?? 0) + ($b['vl'] ?? 0),
            'sil' => ($a['sil'] ?? 0) + ($b['sil'] ?? 0),
        ];
    }

    private function getFromFlat(array $map, $key): array
    {
        return $map[$key] ?? $this->emptyBuckets();
    }

    private function getFromNested(array $map, $k1, $k2): array
    {
        return $map[$k1][$k2] ?? $this->emptyBuckets();
    }

    private function summaryRows(Request $request): Collection
    {
        [$month, $year] = $this->resolveMonthYear($request);
        $employees = $this->employees($request);

        if ($employees->isEmpty()) {
            return collect();
        }

        $asOf = $this->creditReportData->asOfForMonth($year, (int) $month);
        if ($asOf === null) {
            throw ValidationException::withMessages([
                'month' => 'Future leave-credit months are not available for monitoring.',
            ]);
        }

        // Summary incurred values must be the same month-scoped source usage
        // shown by the SL/VL/SIL tabs. Remaining/available/value stay sourced
        // from the authoritative Leave Credit balance below.
        [$yearStart, $monthStart, $monthEnd] = $this->monthBounds($month, $year);
        $usageEnd = $asOf->lessThan($monthEnd) ? Carbon::instance($asOf) : $monthEnd;
        $usage = [];
        $usageMaps = [
            $this->loadLeaveConsumeMap($employees, $monthStart, $usageEnd, false),
            $this->loadLatePostMap($employees, $monthStart, $usageEnd, false),
            $this->loadNormalizedConversionMap($employees, $monthStart, $usageEnd, false),
        ];
        foreach ($employees as $employee) {
            $employeeId = (int) $employee->id;
            $usage[$employeeId] = $this->emptyBuckets();
            foreach ($usageMaps as $map) {
                $usage[$employeeId] = $this->addPair($usage[$employeeId], $map[$employeeId] ?? $this->emptyBuckets());
            }
            foreach ($usage[$employeeId] as $bucket => $value) {
                $usage[$employeeId][$bucket] = $this->trunc($value, 3);
            }
        }

        return collect($this->creditReportData->rows($employees, $year, $asOf))
            ->values()
            ->map(function (array $row) use ($usage): array {
                $configured = (bool) ($row['configured'] ?? false);
                $sourceUsage = $usage[(int) ($row['employee_id'] ?? 0)] ?? $this->emptyBuckets();

                return [
                    'employee_name' => $row['employee_name'],
                    'status' => $row['status'],
                    'source_label' => $row['source_label'],
                    'source_display' => $row['source_display'],
                    'domain_version' => $row['domain_version'],
                    'is_sil_aware' => $row['is_sil_aware'],
                    'policy_name_snapshot' => $row['policy_name_snapshot'],
                    'as_of_date' => $row['as_of_date'],
                    'sl_monthly' => $configured ? $row['monthly_accrual_sl'] : null,
                    'sl_earned' => $configured ? $row['earned_sl'] : null,
                    'sl_incurred' => $configured ? $sourceUsage['sl'] : null,
                    'sl_accum' => $configured ? $row['remaining_sl'] : null,
                    'sl_available' => $configured ? $row['available_sl'] : null,
                    'vl_monthly' => $configured ? $row['monthly_accrual_vl'] : null,
                    'vl_earned' => $configured ? $row['earned_vl'] : null,
                    'vl_incurred' => $configured ? $sourceUsage['vl'] : null,
                    'vl_accum' => $configured ? $row['remaining_vl'] : null,
                    'vl_available' => $configured ? $row['available_vl'] : null,
                    'sil_monthly' => $configured ? $row['monthly_accrual_sil'] : null,
                    'sil_earned' => $configured ? $row['earned_sil'] : null,
                    'sil_incurred' => $configured ? $sourceUsage['sil'] : null,
                    'sil_monetized' => $configured ? $row['monetized_sil'] : null,
                    'sil_accum' => $configured ? $row['remaining_sil'] : null,
                    'sil_available' => $configured ? $row['available_sil'] : null,
                    'total_accum' => $configured ? ($row['remaining_total'] ?? null) : null,
                    'total_available' => $configured ? ($row['available'] ?? null) : null,
                    'entitlement' => $configured ? ($row['entitlement'] ?? null) : null,
                    'consumed' => $configured ? ($row['consumed'] ?? null) : null,
                    'funded' => $configured ? ($row['funded'] ?? null) : null,
                    'unfunded' => $configured ? ($row['unfunded'] ?? null) : null,
                    'reserved' => $configured ? ($row['reserved'] ?? null) : null,
                    'remaining_leave_value' => $configured ? ($row['remaining_leave_value'] ?? 0) : null,
                    'integrity_error' => $row['integrity_error'],
                    'integrity_warnings' => $row['integrity_warnings'],
                ];
            });
    }

    private function dailyRows(Request $request, string $type): Collection
    {
        [$month, $year] = $this->resolveMonthYear($request);
        [$yearStart, $monthStart, $monthEnd, $prevEnd] = $this->monthBounds($month, $year);

        $employees = $this->employees($request);

        if ($employees->isEmpty()) {
            return collect();
        }

        $daysInMonth = $monthEnd->day;
        $key = strtolower($type);

        $asOf = $this->creditReportData->asOfForMonth($year, (int) $month);
        if ($asOf === null) {
            throw ValidationException::withMessages([
                'month' => 'Future leave-credit months are not available for monitoring.',
            ]);
        }

        $prevLeaveConsume = ((int) $month === 1) ? [] : $this->loadLeaveConsumeMap($employees, $yearStart, $prevEnd, false);
        $prevLate         = ((int) $month === 1) ? [] : $this->loadLatePostMap($employees, $yearStart, $prevEnd, false);
        $prevNormalized   = ((int) $month === 1) ? [] : $this->loadNormalizedConversionMap($employees, $yearStart, $prevEnd, false);

        $usageEnd = $asOf->lessThan($monthEnd) ? Carbon::instance($asOf) : $monthEnd;
        $dailyLeaveConsume = $this->loadLeaveConsumeMap($employees, $monthStart, $usageEnd, true);
        $dailyLate         = $this->loadLatePostMap($employees, $monthStart, $usageEnd, true);
        $dailyNormalized   = $this->loadNormalizedConversionMap($employees, $monthStart, $usageEnd, true);

        return $employees->map(function ($emp) use (
            $monthStart,
            $daysInMonth,
            $key,
            $month,
            $prevLeaveConsume,
            $prevLate,
            $prevNormalized,
            $dailyLeaveConsume,
            $dailyLate,
            $dailyNormalized
        ) {
            $before = $this->emptyBuckets();

            if ((int) $month !== 1) {
                $before = $this->addPair($before, $this->getFromFlat($prevLeaveConsume, $emp->id));
                $before = $this->addPair($before, $this->getFromFlat($prevLate, $emp->dtrid));
                $before = $this->addPair($before, $this->getFromFlat($prevNormalized, $emp->id));
            }

            $row = [
                'employee_name' => $this->employeeName($emp),
                'beg_incurred'  => $this->trunc($before[$key], 3),
            ];

            $st = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::createFromDate($monthStart->year, $monthStart->month, $d)->toDateString();

                $pair = $this->emptyBuckets();
                $pair = $this->addPair($pair, $this->getFromNested($dailyLeaveConsume, $emp->id, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyLate, $emp->dtrid, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyNormalized, $emp->id, $date));

                $val = $this->trunc($pair[$key], 3);

                $row["day_$d"] = $val > 0 ? $val : '';
                $st += $val;
            }

            $row['st'] = $this->trunc($st, 3);
            $row['end_incurred'] = $this->trunc(($before[$key] ?? 0) + $st, 3);

            return $row;
        })->values();
    }

    public function summary(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit monitoring'), 403);

        $this->validateFilters($request);

        return response()->json([
            'data' => $this->summaryRows($request),
        ]);
    }

    public function sickLeave(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit monitoring'), 403);

        $this->validateFilters($request);

        return response()->json([
            'data' => $this->dailyRows($request, 'SL'),
        ]);
    }

    public function vacationLeave(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit monitoring'), 403);

        $this->validateFilters($request);

        return response()->json([
            'data' => $this->dailyRows($request, 'VL'),
        ]);
    }

    public function silLeave(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit monitoring'), 403);

        $this->validateFilters($request);

        return response()->json([
            'data' => $this->dailyRows($request, 'SIL'),
        ]);
    }

    public function reportExcel(Request $request)
    {
        $payload = $this->exportPayload($request);
        $file = $this->leaveWorkbook->create($payload);
        return response()->download($file, 'leave_credit_monitoring.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    public function reportPdf(Request $request)
    {
        $payload = $this->exportPayload($request);
        return Pdf::loadView('pages.report.exports.leave', $payload)->setPaper([0, 0, 936, 612], 'landscape')->download('leave_credit_monitoring.pdf');
    }

    private function exportPayload(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => ['required', 'date'], 'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer', 'exists:combranch,id'], 'department_id' => ['nullable', 'integer'], 'employee' => ['nullable', 'string', 'max:100'],
        ]);
        $rows = collect($this->leaveReportData->rows($validated));
        $maxPaid = max(1, (int) $rows->max(function (array $row): int {
            return count($this->leaveReportData->normalizePaidLeave($row['paid_leave'] ?? null));
        }));
        $headers = ['ID-NO.', 'Name', 'YEARS OF SERVICE'];
        for ($i = 1; $i <= $maxPaid; $i++) $headers[] = 'PAID LEAVE ' . $i;
        $headers[] = 'EARNED LEAVE CREDITS';
        $headers[] = 'REMAINING LEAVE CREDITS';
        $tableRows = $rows->map(function (array $row) use ($maxPaid): array {
            $dates = $this->leaveReportData->normalizePaidLeave($row['paid_leave'] ?? null);
            $dates = array_pad($dates, $maxPaid, '');
            return array_merge([$row['employee_no'], $row['employee_name'], $row['years_of_service'] ?? ''], array_slice($dates, 0, $maxPaid), [$this->formatLeaveAmount($row['leave_entitlement']), $this->formatLeaveAmount($row['leave_with_pay_left'])]);
        })->values()->all();
        return ['company_name' => (string) ($this->reportSettings->resolve(ReportExportSettingsService::LEAVE, !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null)['company_name'] ?? 'A&D GROUP INCORPORATED - CORPORATE HEAD OFFICE'), 'headers' => $headers, 'rows' => $tableRows, 'date_from' => $validated['date_from'], 'date_to' => $validated['date_to'], 'settings' => $this->reportSettings->resolve(ReportExportSettingsService::LEAVE, !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null)];
    }

    private function formatLeaveAmount(?float $amount): string
    {
        return $amount === null ? 'Not Initialized' : number_format($amount, 3, '.', '');
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download leave credit monitoring'), 403);

        $filters = $this->validateFilters($request);

        [$month, $year] = $this->resolveMonthYear($request);

        $tab = (string) ($filters['tab'] ?? 'summary');

        $rows = match ($tab) {
            'sl' => $this->dailyRows($request, 'SL'),
            'vl' => $this->dailyRows($request, 'VL'),
            'sil' => $this->dailyRows($request, 'SIL'),
            default => $this->summaryRows($request),
        };

        [, , $monthEnd] = $this->monthBounds($month, $year);
        $daysInMonth = $monthEnd->day;
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $departmentId = !empty($filters['department_id']) ? (int) $filters['department_id'] : null;

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded leave credit monitoring report: '
            . $this->buildFilterSummary($branchId, $departmentId, (int) $month, (int) $year, $tab, $rows->count())
            . '.'
        );

        $filename = 'leave_credit_monitoring_' . $tab . '_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $tab, $daysInMonth) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if ($tab === 'summary') {
                fputcsv($file, [
                    'No.',
                    'Name',
                    'Monthly SL',
                    'Earned SL',
                    'Incurred SL',
                    'Remaining SL',
                    'Monthly VL',
                    'Earned VL',
                    'Incurred VL',
                    'Remaining VL',
                    'Monthly SIL',
                    'Earned SIL',
                    'Incurred SIL',
                    'Remaining SIL',
                    'Total Remaining Leave Credit',
                    'Remaining Leave Value',
                ]);

                foreach ($rows as $i => $r) {
                    fputcsv($file, [
                        $i + 1,
                        $r['employee_name'] ?? '',
                        $this->formatLeaveAmount($r['sl_monthly'] ?? null),
                        $this->formatLeaveAmount($r['sl_earned'] ?? null),
                        $this->formatLeaveAmount($r['sl_incurred'] ?? null),
                        $this->formatLeaveAmount($r['sl_accum'] ?? null),
                        $this->formatLeaveAmount($r['vl_monthly'] ?? null),
                        $this->formatLeaveAmount($r['vl_earned'] ?? null),
                        $this->formatLeaveAmount($r['vl_incurred'] ?? null),
                        $this->formatLeaveAmount($r['vl_accum'] ?? null),
                        $this->formatLeaveAmount($r['sil_monthly'] ?? null),
                        $this->formatLeaveAmount($r['sil_earned'] ?? null),
                        $this->formatLeaveAmount($r['sil_incurred'] ?? null),
                        $this->formatLeaveAmount($r['sil_accum'] ?? null),
                        $this->formatLeaveAmount($r['total_accum'] ?? null),
                        $r['remaining_leave_value'] ?? null,
                    ]);
                }
            } else {
                $head = ['No.', 'Name', 'Beg. Incurred'];

                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $head[] = $d;
                }

                $head[] = 'ST';
                $head[] = 'End Incurred';

                fputcsv($file, $head);

                foreach ($rows as $i => $r) {
                    $line = [
                        $i + 1,
                        $r['employee_name'] ?? '',
                        $r['beg_incurred'] ?? 0,
                    ];

                    for ($d = 1; $d <= $daysInMonth; $d++) {
                        $line[] = $r["day_$d"] ?? '';
                    }

                    $line[] = $r['st'] ?? 0;
                    $line[] = $r['end_incurred'] ?? 0;

                    fputcsv($file, $line);
                }
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildFilterSummary(
        ?int $branchId,
        ?int $departmentId,
        int $month,
        int $year,
        string $tab,
        int $rowCount
    ): string {
        return 'tab=' . $this->tabLabel($tab)
            . ', month=' . $this->monthLabel($month)
            . ', year=' . $year
            . ', ' . $this->formatBranchReference($branchId)
            . ', ' . $this->formatDepartmentReference($departmentId)
            . ', rows=' . $rowCount;
    }

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'branch=All';
        }

        $branchName = ComBranch::query()
            ->where('id', $branchId)
            ->value('name');

        return 'branch=id=' . $branchId . ', name=' . (filled($branchName) ? trim((string) $branchName) : 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'department=All';
        }

        $departmentName = DepartmentModel::query()
            ->where('id', $departmentId)
            ->value('name');

        return 'department=id=' . $departmentId . ', name=' . (filled($departmentName) ? trim((string) $departmentName) : 'Unknown');
    }

    private function tabLabel(string $tab): string
    {
        return match ($tab) {
            'sl' => 'Sick Leave',
            'vl' => 'Vacation Leave',
            'sil' => 'Service Incentive Leave',
            default => 'Summary',
        };
    }

    private function monthLabel(int $month): string
    {
        return match ($month) {
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
            default => '',
        };
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep audit logging non-blocking for existing report behavior.
        }
    }
}
