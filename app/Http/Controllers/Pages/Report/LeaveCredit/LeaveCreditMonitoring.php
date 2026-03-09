<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;

class LeaveCreditMonitoring extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        return view('pages.report.LeaveCredit.monitoring', compact('branches', 'departments'));
    }

    private function resolveMonthYear(Request $request): array
    {
        $month = str_pad((string) ((int) ($request->month ?: now()->format('m'))), 2, '0', STR_PAD_LEFT);
        $year = (int) ($request->year ?: now()->year);

        return [$month, $year];
    }

    private function monthBounds(string $month, int $year): array
    {
        $month = str_pad((string) ((int) $month), 2, '0', STR_PAD_LEFT);

        $start = Carbon::createFromDate($year, (int) $month, 1)->startOfDay();
        $end = (clone $start)->endOfMonth();
        $prevEnd = (clone $start)->subDay()->endOfDay();
        $yearStart = Carbon::createFromDate($year, 1, 1)->startOfDay();

        return [$yearStart, $start, $end, $prevEnd];
    }

    private function employees(Request $request): Collection
    {
        return EmployeeModel::query()
            ->select('id', 'dtrid', 'fname', 'mname', 'lname', 'branch', 'dept')
            ->when($request->filled('branch_id'), fn($q) => $q->where('branch', $request->branch_id))
            ->when($request->filled('department_id'), fn($q) => $q->where('dept', $request->department_id))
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

    /**
     * IMPORTANT:
     * Old PS logic appears to use emleaverec.emid = employee.dtrid
     * NOT employee.id
     */
    private function loadLeaveSetupMap(Collection $employees, int $year): array
    {
        if (!Schema::hasTable('emleaverec') || $employees->isEmpty()) {
            return [];
        }

        $dtrids = $employees->pluck('dtrid')->filter()->unique()->values();

        return DB::table('emleaverec')
            ->select('emid', 'remvleave', 'remsleave', 'vacleave', 'sickleave', 'montheffect', 'yrleave')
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

        $employeeIds = $employees->pluck('id')->filter()->unique()->values();

        $query = DB::table('leaveconsume')
            ->whereIn('emid', $employeeIds)
            ->whereBetween('dateeffect', [$from->toDateString(), $to->toDateString()]);

        if ($daily) {
            $rows = $query
                ->selectRaw("emid, DATE(dateeffect) as d, COALESCE(SUM(sl),0) as sl, COALESCE(SUM(vl),0) as vl")
                ->groupBy('emid', DB::raw('DATE(dateeffect)'))
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $map[$row->emid][$row->d] = [
                    'sl' => (float) ($row->sl ?? 0),
                    'vl' => (float) ($row->vl ?? 0),
                ];
            }
            return $map;
        }

        $rows = $query
            ->selectRaw("emid, COALESCE(SUM(sl),0) as sl, COALESCE(SUM(vl),0) as vl")
            ->groupBy('emid')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->emid] = [
                'sl' => (float) ($row->sl ?? 0),
                'vl' => (float) ($row->vl ?? 0),
            ];
        }

        return $map;
    }

    private function loadObTimeMap(Collection $employees, Carbon $from, Carbon $to, bool $daily = false): array
    {
        if (!Schema::hasTable('obtime') || $employees->isEmpty()) {
            return [];
        }

        $dtrids = $employees->pluck('dtrid')->filter()->unique()->values();
        if ($dtrids->isEmpty()) {
            return [];
        }

        $useLeaveCreditRec = Schema::hasTable('leavecreditrec');

        if ($useLeaveCreditRec) {
            $query = DB::table('obtime as o')
                ->leftJoin('leavecreditrec as lcr', function ($join) {
                    $join->on('lcr.recid', '=', 'o.id')
                        ->where('lcr.typerec', '=', '1');
                })
                ->whereIn('o.dtremid', $dtrids)
                ->whereBetween('o.dtdate', [$from->toDateString(), $to->toDateString()])
                ->where('o.typerec', '2')
                ->where('o.obtype', '1')
                ->where('o.leavefileapp', '1');

            if ($daily) {
                $rows = $query
                    ->selectRaw("
                        o.dtremid,
                        DATE(o.dtdate) as d,
                        COALESCE(SUM(CASE WHEN lcr.id IS NOT NULL THEN lcr.sickrec ELSE o.slnoday END),0) as sl,
                        COALESCE(SUM(CASE WHEN lcr.id IS NOT NULL THEN lcr.vacrec ELSE o.vlnoday END),0) as vl
                    ")
                    ->groupBy('o.dtremid', DB::raw('DATE(o.dtdate)'))
                    ->get();

                $map = [];
                foreach ($rows as $row) {
                    $map[$row->dtremid][$row->d] = [
                        'sl' => (float) ($row->sl ?? 0),
                        'vl' => (float) ($row->vl ?? 0),
                    ];
                }
                return $map;
            }

            $rows = $query
                ->selectRaw("
                    o.dtremid,
                    COALESCE(SUM(CASE WHEN lcr.id IS NOT NULL THEN lcr.sickrec ELSE o.slnoday END),0) as sl,
                    COALESCE(SUM(CASE WHEN lcr.id IS NOT NULL THEN lcr.vacrec ELSE o.vlnoday END),0) as vl
                ")
                ->groupBy('o.dtremid')
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $map[$row->dtremid] = [
                    'sl' => (float) ($row->sl ?? 0),
                    'vl' => (float) ($row->vl ?? 0),
                ];
            }

            return $map;
        }

        $query = DB::table('obtime')
            ->whereIn('dtremid', $dtrids)
            ->whereBetween('dtdate', [$from->toDateString(), $to->toDateString()])
            ->where('typerec', '2')
            ->where('obtype', '1')
            ->where('leavefileapp', '1');

        if ($daily) {
            $rows = $query
                ->selectRaw("dtremid, DATE(dtdate) as d, COALESCE(SUM(slnoday),0) as sl, COALESCE(SUM(vlnoday),0) as vl")
                ->groupBy('dtremid', DB::raw('DATE(dtdate)'))
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $map[$row->dtremid][$row->d] = [
                    'sl' => (float) ($row->sl ?? 0),
                    'vl' => (float) ($row->vl ?? 0),
                ];
            }
            return $map;
        }

        $rows = $query
            ->selectRaw("dtremid, COALESCE(SUM(slnoday),0) as sl, COALESCE(SUM(vlnoday),0) as vl")
            ->groupBy('dtremid')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->dtremid] = [
                'sl' => (float) ($row->sl ?? 0),
                'vl' => (float) ($row->vl ?? 0),
            ];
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
            foreach ($rows as $row) {
                $map[$row->emid][$row->d] = [
                    'sl' => (float) ($row->sl ?? 0),
                    'vl' => (float) ($row->vl ?? 0),
                ];
            }
            return $map;
        }

        $rows = $query
            ->selectRaw("lp.emid, COALESCE(SUM(lcr.sickrec),0) as sl, COALESCE(SUM(lcr.vacrec),0) as vl")
            ->groupBy('lp.emid')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->emid] = [
                'sl' => (float) ($row->sl ?? 0),
                'vl' => (float) ($row->vl ?? 0),
            ];
        }

        return $map;
    }

    private function addPair(array $a, array $b): array
    {
        return [
            'sl' => round(($a['sl'] ?? 0) + ($b['sl'] ?? 0), 2),
            'vl' => round(($a['vl'] ?? 0) + ($b['vl'] ?? 0), 2),
        ];
    }

    private function getFromNested(array $map, $key1, $key2): array
    {
        return $map[$key1][$key2] ?? ['sl' => 0, 'vl' => 0];
    }

    private function getFromFlat(array $map, $key): array
    {
        return $map[$key] ?? ['sl' => 0, 'vl' => 0];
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
            $effectMonth = max(1, (int) ($setup['montheffect'] ?: 1));
            $monthsEarnedBeforeThisMonth = max($monthNum - $effectMonth, 0);

            $monthlySl = $monthsEarnedBeforeThisMonth > 0 ? (float) $setup['sickleave'] : 0;
            $monthlyVl = $monthsEarnedBeforeThisMonth > 0 ? (float) $setup['vacleave'] : 0;

            $earnedSl = (float) $setup['remsleave'] + ((float) $setup['sickleave'] * $monthsEarnedBeforeThisMonth);
            $earnedVl = (float) $setup['remvleave'] + ((float) $setup['vacleave'] * $monthsEarnedBeforeThisMonth);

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

            $incurredSl = round(($prev['sl'] ?? 0) + ($monthUsed['sl'] ?? 0), 2);
            $incurredVl = round(($prev['vl'] ?? 0) + ($monthUsed['vl'] ?? 0), 2);

            $accumSl = max(round($earnedSl - $incurredSl, 2), 0);
            $accumVl = max(round($earnedVl - $incurredVl, 2), 0);
            $totalAccum = round($accumSl + $accumVl, 2);

            return [
                'employee_name' => $this->employeeName($emp),
                'sl_monthly'    => round($monthlySl, 2),
                'sl_earned'     => round($earnedSl, 2),
                'sl_incurred'   => round($incurredSl, 2),
                'sl_accum'      => round($accumSl, 2),
                'vl_monthly'    => round($monthlyVl, 2),
                'vl_earned'     => round($earnedVl, 2),
                'vl_incurred'   => round($incurredVl, 2),
                'vl_accum'      => round($accumVl, 2),
                'total_accum'   => $totalAccum,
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
                'beg_incurred'  => round($before[$key], 2),
            ];

            $st = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::createFromDate($monthStart->year, $monthStart->month, $d)->toDateString();

                $pair = ['sl' => 0, 'vl' => 0];
                $pair = $this->addPair($pair, $this->getFromNested($dailyLeaveConsume, $emp->id, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyObTime, $emp->dtrid, $date));
                $pair = $this->addPair($pair, $this->getFromNested($dailyLate, $emp->dtrid, $date));

                $val = round($pair[$key], 2);
                $row["day_$d"] = $val > 0 ? $val : '';
                $st += $val;
            }

            $row['st'] = round($st, 2);
            $row['end_incurred'] = round($before[$key] + $st, 2);

            return $row;
        })->values();
    }

    public function summary(Request $request)
    {
        try {
            return response()->json([
                'data' => $this->summaryRows($request)
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function sickLeave(Request $request)
    {
        try {
            return response()->json([
                'data' => $this->dailyRows($request, 'SL')
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function vacationLeave(Request $request)
    {
        try {
            return response()->json([
                'data' => $this->dailyRows($request, 'VL')
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function download(Request $request)
    {
        [$month, $year] = $this->resolveMonthYear($request);

        $tab = $request->tab ?: 'summary';
        $rows = match ($tab) {
            'sl' => $this->dailyRows($request, 'SL'),
            'vl' => $this->dailyRows($request, 'VL'),
            default => $this->summaryRows($request),
        };

        [, , $monthEnd] = $this->monthBounds($month, $year);
        $daysInMonth = $monthEnd->day;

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
                    'Total Accum Leave Credit'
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
}