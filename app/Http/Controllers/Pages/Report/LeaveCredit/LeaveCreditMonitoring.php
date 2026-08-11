<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Report\LeaveReportDataService;
use App\Services\Report\LeaveTemplateWorkbookService;
use App\Services\Report\ReportExportSettingsService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;

class LeaveCreditMonitoring extends Controller
{
    private const MODULE_KEY = 'leave_credit_monitoring_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveReportDataService $leaveReportData,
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
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'month'         => ['required', 'numeric', 'between:1,12'],
            'year'          => ['required', 'integer', 'digits:4'],
            'tab'           => ['nullable', 'string', 'in:summary,sl,vl'],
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
        return EmployeeModel::query()
            ->select('id', 'dtrid', 'fname', 'mname', 'lname', 'branch', 'dept')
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

    private function emptySetup(): array
    {
        return [
            'remvleave'   => 0,
            'remsleave'   => 0,
            'vacleave'    => 0,
            'sickleave'   => 0,
            'montheffect' => 1,
        ];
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

    private function loadLeaveSetupMap(Collection $employees, int $year): array
    {
        if (!Schema::hasTable('emleaverec') || $employees->isEmpty()) {
            return [];
        }

        $dtrids = $employees->pluck('dtrid')->filter()->unique()->values();

        return DB::table('emleaverec')
            ->select('emid', 'remvleave', 'remsleave', 'vacleave', 'sickleave', 'montheffect')
            ->whereIn('emid', $dtrids)
            ->where('yrleave', $year)
            ->get()
            ->keyBy('emid')
            ->map(function ($row) {
                return [
                    'remvleave'   => (float) ($row->remvleave ?? 0),
                    'remsleave'   => (float) ($row->remsleave ?? 0),
                    'vacleave'    => (float) ($row->vacleave ?? 0),
                    'sickleave'   => (float) ($row->sickleave ?? 0),
                    'montheffect' => (int) ($row->montheffect ?? 1),
                ];
            })
            ->toArray();
    }

    private function loadLeaveConsumeMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (!Schema::hasTable('leaveconsume') || $employees->isEmpty()) {
            return [];
        }

        $ids = $employees->pluck('id')->filter()->unique()->values();

        $query = DB::table('leaveconsume')
            ->whereIn('emid', $ids)
            ->whereBetween('dateeffect', [$from->toDateString(), $to->toDateString()]);

        if ($daily) {
            $rows = $query
                ->selectRaw("emid, DATE(dateeffect) as d, COALESCE(SUM(sl),0) as sl, COALESCE(SUM(vl),0) as vl")
                ->groupBy('emid', DB::raw('DATE(dateeffect)'))
                ->get();

            $map = [];
            foreach ($rows as $r) {
                $map[$r->emid][$r->d] = [
                    'sl' => (float) ($r->sl ?? 0),
                    'vl' => (float) ($r->vl ?? 0),
                ];
            }

            return $map;
        }

        $rows = $query
            ->selectRaw("emid, COALESCE(SUM(sl),0) as sl, COALESCE(SUM(vl),0) as vl")
            ->groupBy('emid')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->emid] = [
                'sl' => (float) ($r->sl ?? 0),
                'vl' => (float) ($r->vl ?? 0),
            ];
        }

        return $map;
    }

    private function loadObTimeMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (!Schema::hasTable('obtime') || !Schema::hasTable('leavecreditrec') || $employees->isEmpty()) {
            return [];
        }

        $dtrids = $employees->pluck('dtrid')->filter()->unique()->values();
        if ($dtrids->isEmpty()) {
            return [];
        }

        $rows = DB::table('obtime as o')
            ->leftJoin('leavecreditrec as lcr', function ($join) {
                $join->on('lcr.recid', '=', 'o.id')
                    ->where('lcr.typerec', '=', '1');
            })
            ->whereIn('o.dtremid', $dtrids)
            ->whereBetween('o.dtdate', [$from->toDateString(), $to->toDateString()])
            ->where('o.typerec', '2')
            ->where('o.obtype', '1')
            ->where('o.leavefileapp', '1')
            ->select(
                'o.dtremid',
                DB::raw('DATE(o.dtdate) as d'),
                'o.aplv',
                'lcr.sickrec',
                'lcr.vacrec',
                'lcr.sickrecnot',
                'lcr.vacrecnot'
            )
            ->get();

        $map = [];

        foreach ($rows as $r) {
            $sl = 0;
            $vl = 0;

            if ((int) $r->aplv <= 1) {
                $sl = (float) ($r->sickrec ?? 0);
                $vl = (float) ($r->vacrec ?? 0);
            } elseif ((int) $r->aplv === 2) {
                $sl = (float) ($r->sickrecnot ?? 0);
                $vl = (float) ($r->vacrecnot ?? 0);
            }

            if ($daily) {
                $date = $r->d;

                if (!isset($map[$r->dtremid][$date])) {
                    $map[$r->dtremid][$date] = ['sl' => 0, 'vl' => 0];
                }

                $map[$r->dtremid][$date]['sl'] += $sl;
                $map[$r->dtremid][$date]['vl'] += $vl;
            } else {
                if (!isset($map[$r->dtremid])) {
                    $map[$r->dtremid] = ['sl' => 0, 'vl' => 0];
                }

                $map[$r->dtremid]['sl'] += $sl;
                $map[$r->dtremid]['vl'] += $vl;
            }
        }

        if ($daily) {
            foreach ($map as $empId => $dates) {
                foreach ($dates as $date => $pair) {
                    $map[$empId][$date] = [
                        'sl' => $this->trunc((float) $pair['sl'], 3),
                        'vl' => $this->trunc((float) $pair['vl'], 3),
                    ];
                }
            }
        } else {
            foreach ($map as $empId => $pair) {
                $map[$empId] = [
                    'sl' => $this->trunc((float) $pair['sl'], 3),
                    'vl' => $this->trunc((float) $pair['vl'], 3),
                ];
            }
        }

        return $map;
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

        $query = DB::table('laterecordpost as lp')
            ->join('leavecreditrec as lcr', function ($join) {
                $join->on('lcr.recid', '=', 'lp.id')
                    ->where('lcr.typerec', '=', '5');
            })
            ->whereIn('lp.emid', $dtrids)
            ->whereBetween('lp.postdate', [$from->toDateString(), $to->toDateString()])
            ->where('lp.crtype', '2');

        if ($daily) {
            $rows = $query
                ->selectRaw("lp.emid, DATE(lp.postdate) as d, COALESCE(SUM(lcr.sickrec),0) as sl, COALESCE(SUM(lcr.vacrec),0) as vl")
                ->groupBy('lp.emid', DB::raw('DATE(lp.postdate)'))
                ->get();

            $map = [];
            foreach ($rows as $r) {
                $map[$r->emid][$r->d] = [
                    'sl' => (float) ($r->sl ?? 0),
                    'vl' => (float) ($r->vl ?? 0),
                ];
            }

            return $map;
        }

        $rows = $query
            ->selectRaw("lp.emid, COALESCE(SUM(lcr.sickrec),0) as sl, COALESCE(SUM(lcr.vacrec),0) as vl")
            ->groupBy('lp.emid')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->emid] = [
                'sl' => (float) ($r->sl ?? 0),
                'vl' => (float) ($r->vl ?? 0),
            ];
        }

        return $map;
    }

    private function addPair(array $a, array $b): array
    {
        return [
            'sl' => ($a['sl'] ?? 0) + ($b['sl'] ?? 0),
            'vl' => ($a['vl'] ?? 0) + ($b['vl'] ?? 0),
        ];
    }

    private function getFromFlat(array $map, $key): array
    {
        return $map[$key] ?? ['sl' => 0, 'vl' => 0];
    }

    private function getFromNested(array $map, $k1, $k2): array
    {
        return $map[$k1][$k2] ?? ['sl' => 0, 'vl' => 0];
    }

    private function summaryRows(Request $request): Collection
    {
        [$month, $year] = $this->resolveMonthYear($request);
        [$yearStart, $monthStart, $monthEnd, $prevEnd] = $this->monthBounds($month, $year);

        $employees = $this->employees($request);

        if ($employees->isEmpty()) {
            return collect();
        }

        $setupMap = $this->loadLeaveSetupMap($employees, $year);

        $prevLeaveConsume = ((int) $month === 1) ? [] : $this->loadLeaveConsumeMap($employees, $yearStart, $prevEnd, false);
        $prevObTime       = ((int) $month === 1) ? [] : $this->loadObTimeMap($employees, $yearStart, $prevEnd, false);
        $prevLate         = ((int) $month === 1) ? [] : $this->loadLatePostMap($employees, $yearStart, $prevEnd, false);

        $monthLeaveConsume = $this->loadLeaveConsumeMap($employees, $monthStart, $monthEnd, false);
        $monthObTime       = $this->loadObTimeMap($employees, $monthStart, $monthEnd, false);
        $monthLate         = $this->loadLatePostMap($employees, $monthStart, $monthEnd, false);

        return $employees->map(function ($emp) use (
            $month,
            $setupMap,
            $prevLeaveConsume,
            $prevObTime,
            $prevLate,
            $monthLeaveConsume,
            $monthObTime,
            $monthLate
        ) {
            $setup = $setupMap[$emp->dtrid] ?? $this->emptySetup();

            $monthNum = (int) $month;
            $effect = max(1, (int) ($setup['montheffect'] ?? 1));
            $earnedMonths = max($monthNum - $effect, 0);

            $monthlySl = $earnedMonths > 0 ? (float) $setup['sickleave'] : 0;
            $monthlyVl = $earnedMonths > 0 ? (float) $setup['vacleave'] : 0;

            $earnedSl = (float) $setup['remsleave'] + ((float) $setup['sickleave'] * $earnedMonths);
            $earnedVl = (float) $setup['remvleave'] + ((float) $setup['vacleave'] * $earnedMonths);

            $prev = ['sl' => 0, 'vl' => 0];
            if ($monthNum !== 1) {
                $prev = $this->addPair($prev, $this->getFromFlat($prevLeaveConsume, $emp->id));
                $prev = $this->addPair($prev, $this->getFromFlat($prevObTime, $emp->dtrid));
                $prev = $this->addPair($prev, $this->getFromFlat($prevLate, $emp->dtrid));
            }

            $monthUsed = ['sl' => 0, 'vl' => 0];
            $monthUsed = $this->addPair($monthUsed, $this->getFromFlat($monthLeaveConsume, $emp->id));
            $monthUsed = $this->addPair($monthUsed, $this->getFromFlat($monthObTime, $emp->dtrid));
            $monthUsed = $this->addPair($monthUsed, $this->getFromFlat($monthLate, $emp->dtrid));

            $incurredSl = ($prev['sl'] ?? 0) + ($monthUsed['sl'] ?? 0);
            $incurredVl = ($prev['vl'] ?? 0) + ($monthUsed['vl'] ?? 0);

            $accumSl = max($earnedSl - $incurredSl, 0);
            $accumVl = max($earnedVl - $incurredVl, 0);

            return [
                'employee_name' => $this->employeeName($emp),
                'sl_monthly'    => $this->trunc($monthlySl, 3),
                'sl_earned'     => $this->trunc($earnedSl, 3),
                'sl_incurred'   => $this->trunc($incurredSl, 3),
                'sl_accum'      => $this->trunc($accumSl, 3),
                'vl_monthly'    => $this->trunc($monthlyVl, 3),
                'vl_earned'     => $this->trunc($earnedVl, 3),
                'vl_incurred'   => $this->trunc($incurredVl, 3),
                'vl_accum'      => $this->trunc($accumVl, 3),
                'total_accum'   => $this->trunc($accumSl + $accumVl, 3),
            ];
        })->values();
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
        $key = $type === 'SL' ? 'sl' : 'vl';

        $prevLeaveConsume = ((int) $month === 1) ? [] : $this->loadLeaveConsumeMap($employees, $yearStart, $prevEnd, false);
        $prevObTime       = ((int) $month === 1) ? [] : $this->loadObTimeMap($employees, $yearStart, $prevEnd, false);
        $prevLate         = ((int) $month === 1) ? [] : $this->loadLatePostMap($employees, $yearStart, $prevEnd, false);

        $dailyLeaveConsume = $this->loadLeaveConsumeMap($employees, $monthStart, $monthEnd, true);
        $dailyObTime       = $this->loadObTimeMap($employees, $monthStart, $monthEnd, true);
        $dailyLate         = $this->loadLatePostMap($employees, $monthStart, $monthEnd, true);

        return $employees->map(function ($emp) use (
            $monthStart,
            $daysInMonth,
            $key,
            $month,
            $prevLeaveConsume,
            $prevObTime,
            $prevLate,
            $dailyLeaveConsume,
            $dailyObTime,
            $dailyLate
        ) {
            $before = ['sl' => 0, 'vl' => 0];

            if ((int) $month !== 1) {
                $before = $this->addPair($before, $this->getFromFlat($prevLeaveConsume, $emp->id));
                $before = $this->addPair($before, $this->getFromFlat($prevObTime, $emp->dtrid));
                $before = $this->addPair($before, $this->getFromFlat($prevLate, $emp->dtrid));
            }

            $row = [
                'employee_name' => $this->employeeName($emp),
                'beg_incurred'  => $this->trunc($before[$key], 3),
            ];

            $st = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::createFromDate($monthStart->year, $monthStart->month, $d)->toDateString();

                $pair = ['sl' => 0, 'vl' => 0];
                $pair = $this->addPair($pair, $this->getFromNested($dailyLeaveConsume, $emp->id, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyObTime, $emp->dtrid, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyLate, $emp->dtrid, $date));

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
        $headers[] = 'LEAVE';
        $headers[] = 'LEAVE WITH PAY LEFT';
        $tableRows = $rows->map(function (array $row) use ($maxPaid): array {
            $dates = $this->leaveReportData->normalizePaidLeave($row['paid_leave'] ?? null);
            $dates = array_pad($dates, $maxPaid, '');
            return array_merge([$row['employee_no'], $row['employee_name'], $row['years_of_service'] ?? ''], array_slice($dates, 0, $maxPaid), [$this->formatLeaveAmount($row['leave_entitlement']), $this->formatLeaveAmount($row['leave_with_pay_left'])]);
        })->values()->all();
        return ['company_name' => (string) ($this->reportSettings->resolve(ReportExportSettingsService::LEAVE, !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null)['company_name'] ?? 'A&D GROUP INCORPORATED - CORPORATE HEAD OFFICE'), 'headers' => $headers, 'rows' => $tableRows, 'date_from' => $validated['date_from'], 'date_to' => $validated['date_to'], 'settings' => $this->reportSettings->resolve(ReportExportSettingsService::LEAVE, !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null)];
    }

    private function formatLeaveAmount(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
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
                    'Accum SLC',
                    'Monthly VL',
                    'Earned VL',
                    'Incurred VL',
                    'Accum VLC',
                    'Total Accum Leave Credit',
                ]);

                foreach ($rows as $i => $r) {
                    fputcsv($file, [
                        $i + 1,
                        $r['employee_name'] ?? '',
                        $r['sl_monthly'] ?? 0,
                        $r['sl_earned'] ?? 0,
                        $r['sl_incurred'] ?? 0,
                        $r['sl_accum'] ?? 0,
                        $r['vl_monthly'] ?? 0,
                        $r['vl_earned'] ?? 0,
                        $r['vl_incurred'] ?? 0,
                        $r['vl_accum'] ?? 0,
                        $r['total_accum'] ?? 0,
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
