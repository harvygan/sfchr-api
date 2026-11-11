<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\AttendanceSetting;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrMonitoringController extends Controller
{
    private ?int $undertimeGraceMinutesCache = null;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly ?DepartmentApproverResolver $departmentApproverResolver = null
    )
    {
        $this->middleware('permission:transdtr monitoring view')->only(['index', 'load']);
        $this->middleware('permission:transdtr monitoring decide')->only(['decide']);
    }

    public function index(): View
    {
        $branches = ComBranch::query()->select('id', 'name')->orderBy('name')->get();
        $departments = DepartmentModel::query()->select('id', 'name')->orderBy('name')->get();

        $this->activityLogger->write('dtr_monitoring', 'view', 'Viewed DTR monitoring page for missing clock-in/out review.');

        return view('pages.transaction.daily_time_record.monitoring', compact('branches', 'departments'));
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'string', 'in:all,pending,approved'],
        ]);

        $from = ! empty($validated['date_from']) ? Carbon::parse($validated['date_from'])->toDateString() : null;
        $to = ! empty($validated['date_to']) ? Carbon::parse($validated['date_to'])->toDateString() : null;
        $status = (string) ($validated['status'] ?? 'pending');

        $employees = EmployeeModel::query()
            ->select(['id', 'ecode', 'dtrid', 'lname', 'fname', 'mname', 'branch', 'dept', 'emrem'])
            ->where('emrem', 1)
            ->when($request->filled('branch'), fn ($query) => $query->where('branch', (int) $request->branch))
            ->when($request->filled('department'), fn ($query) => $query->where('dept', (int) $request->department))
            ->orderBy('lname')
            ->orderBy('fname')
            ->get();

        $dtrIds = $employees->pluck('dtrid')->filter()->map(fn ($id) => (string) $id)->values();
        $dates = $this->monitoringDates($dtrIds, $from, $to);
        $dtrRows = $this->loadDtrRows($dtrIds, $from, $to, $dates);
        $rawRows = $this->loadRawRows($dtrIds, $from, $to, $dates);
        $decisions = $this->loadDecisionRows($dtrIds, $from, $to, $dates);
        $otMap = $this->loadApprovedOtMap($dtrIds, $from, $to);

        $rows = [];
        foreach ($employees as $employee) {
            $dtrid = (string) ($employee->dtrid ?? '');
            if ($dtrid === '') {
                continue;
            }

            foreach ($dates as $date) {
                $key = $dtrid . '|' . $date;
                $dtr = $dtrRows[$key] ?? null;
                $raw = $rawRows[$key] ?? collect();

                $ot = $otMap[$key] ?? ['status' => 'none', 'label' => 'No approved OT'];

                foreach ($this->detectIssues($dtr, $raw) as $issue) {
                    $decisionKey = $key . '|' . $issue['issue_type'];
                    $decision = $decisions[$decisionKey] ?? null;
                    $autoApproved = ! $decision && $this->issueResolvedByApprovedOt($issue['issue_type'], $ot, $dtr);
                    $decisionStatus = $decision->status ?? ($autoApproved ? 'approved' : 'pending');

                    if ($status !== 'all' && $decisionStatus !== $status) {
                        continue;
                    }

                    $rows[] = [
                        'employee_id' => (int) $employee->id,
                        'dtrid' => $dtrid,
                        'employee_code' => (string) ($employee->ecode ?? ''),
                        'employee_name' => $this->employeeName($employee),
                        'date' => $date,
                        'issue_type' => $issue['issue_type'],
                        'issue_label' => $issue['label'],
                        'am_in' => $dtr->amin ?? '',
                        'am_out' => $dtr->amout ?? '',
                        'pm_in' => $dtr->pmin ?? '',
                        'pm_out' => $dtr->pmout ?? '',
                        'last_raw_time' => $raw->last()->dtime ?? '',
                        'last_raw_type' => $this->rawTypeLabel($raw->last()->dtype ?? null),
                        'approved_ot' => $ot['label'],
                        'approved_ot_status' => $ot['status'],
                        'status' => $decisionStatus,
                        'remarks' => $decision->remarks ?? ($autoApproved ? 'Covered by approved OT and filled DTR OUT.' : ''),
                        'actual_out' => $decision->actual_out ?? ($autoApproved ? ($dtr->pmout ?? '') : ''),
                    ];
                }
            }
        }

        return response()->json(['data' => ['list' => array_values($rows)]]);
    }

    public function decide(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'date' => ['required', 'date'],
            'issue_type' => ['required', 'string', 'max:50'],
            'status' => ['required', 'string', 'in:approved'],
            'actual_out' => ['nullable', 'date_format:H:i'],
            'am_in' => ['nullable', 'date_format:H:i'],
            'am_out' => ['nullable', 'date_format:H:i'],
            'pm_in' => ['nullable', 'date_format:H:i'],
            'pm_out' => ['nullable', 'date_format:H:i'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! Schema::hasTable('dtr_monitoring_actions')) {
            return response()->json([
                'status' => false,
                'message' => 'DTR monitoring action table is not migrated yet.',
            ], 422);
        }

        $dtrid = (string) $validated['dtrid'];
        $date = Carbon::parse($validated['date'])->toDateString();
        $issueType = (string) $validated['issue_type'];
        $status = (string) $validated['status'];
        $remarks = trim((string) ($validated['remarks'] ?? ''));
        $punches = [
            'amin' => $this->requestTime($validated['am_in'] ?? null),
            'amout' => $this->requestTime($validated['am_out'] ?? null),
            'pmin' => $this->requestTime($validated['pm_in'] ?? null),
            'pmout' => $this->requestTime($validated['pm_out'] ?? null),
        ];
        $missingField = in_array($issueType, ['missing_am_out', 'raw_last_am_in'], true) ? 'amout' : 'pmout';
        $current = $this->currentDtrTimes($dtrid, $date);
        $actualOut = $punches[$missingField]
            ?: $this->requestTime($validated['actual_out'] ?? null)
            ?: ($current[$missingField] ?? null);

        if (! $actualOut) {
            return response()->json(['status' => false, 'message' => strtoupper($missingField) . ' time is required.'], 422);
        }

        $punches[$missingField] = $actualOut;

        DB::transaction(function () use ($dtrid, $date, $issueType, $status, $remarks, $actualOut, $punches) {
            $this->applyDecisionToDtr($dtrid, $date, $punches);

            $values = [
                'status' => $status,
                'remarks' => $remarks !== '' ? $remarks : null,
                'decided_by' => auth()->id(),
                'decided_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ];

            if (Schema::hasColumn('dtr_monitoring_actions', 'actual_out')) {
                $values['actual_out'] = $actualOut;
            }

            DB::table('dtr_monitoring_actions')->updateOrInsert(
                [
                    'dtrid' => $dtrid,
                    'dtrdate' => $date,
                    'issue_type' => $issueType,
                ],
                $values
            );
        });

        $this->activityLogger->write(
            'dtr_monitoring',
            $status,
            sprintf(
                'DTR monitoring decision: employee=%s, date=%s, issue=%s, actual_out=%s, remarks=%s.',
                $dtrid,
                $date,
                $issueType,
                $actualOut,
                $remarks !== '' ? $remarks : 'N/A'
            )
        );

        return response()->json(['status' => true, 'message' => 'Monitoring decision saved.']);
    }

    private function loadDtrRows($dtrIds, ?string $from, ?string $to, array $dates): array
    {
        if ($dtrIds->isEmpty() || ! Schema::hasTable('dtrrec')) {
            return [];
        }

        $query = DB::table('dtrrec')
            ->whereIn('emid', $dtrIds)
            ->when($from && $to, fn ($query) => $query->whereBetween('dtrdate', [$from, $to]))
            ->when(! ($from && $to), fn ($query) => $query->whereIn('dtrdate', $dates));

        return $query->get(['emid', 'dtrdate', 'amin', 'amout', 'pmin', 'pmout'])
            ->keyBy(fn ($row) => (string) $row->emid . '|' . (string) $row->dtrdate)
            ->all();
    }

    private function loadRawRows($dtrIds, ?string $from, ?string $to, array $dates): array
    {
        if ($dtrIds->isEmpty() || ! Schema::hasTable('dtrmac')) {
            return [];
        }

        $query = DB::table('dtrmac')
            ->whereIn('emid', $dtrIds)
            ->when($from && $to, fn ($query) => $query->whereBetween('ddate', [$from, $to]))
            ->when(! ($from && $to), fn ($query) => $query->whereIn('ddate', $dates))
            ->orderBy('ddate')
            ->orderBy('dtime');

        return $query->get(['emid', 'ddate', 'dtime', 'dtype'])
            ->groupBy(fn ($row) => (string) $row->emid . '|' . (string) $row->ddate)
            ->all();
    }

    private function loadDecisionRows($dtrIds, ?string $from, ?string $to, array $dates): array
    {
        if ($dtrIds->isEmpty() || ! Schema::hasTable('dtr_monitoring_actions')) {
            return [];
        }

        $query = DB::table('dtr_monitoring_actions')
            ->whereIn('dtrid', $dtrIds)
            ->when($from && $to, fn ($query) => $query->whereBetween('dtrdate', [$from, $to]))
            ->when(! ($from && $to) && $dates !== [], fn ($query) => $query->whereIn('dtrdate', $dates));

        return $query->get()
            ->keyBy(fn ($row) => (string) $row->dtrid . '|' . (string) $row->dtrdate . '|' . (string) $row->issue_type)
            ->all();
    }

    private function monitoringDates($dtrIds, ?string $from, ?string $to): array
    {
        if ($dtrIds->isEmpty()) {
            return [];
        }

        $dates = collect();

        if (Schema::hasTable('dtrrec')) {
            $query = DB::table('dtrrec')
                ->whereIn('emid', $dtrIds)
                ->where(function ($query) {
                    $query->where(function ($subQuery) {
                        $subQuery->whereNotNull('amin')
                            ->where(function ($blankQuery) {
                                $blankQuery->whereNull('amout')->orWhere('amout', '');
                            });
                    })
                        ->orWhere(function ($subQuery) {
                            $subQuery->whereNotNull('pmin')
                                ->where(function ($blankQuery) {
                                    $blankQuery->whereNull('pmout')->orWhere('pmout', '');
                                });
                        });
                })
                ->when($from && $to, fn ($query) => $query->whereBetween('dtrdate', [$from, $to]));

            $dates = $dates->merge($query->distinct()->pluck('dtrdate'));
        }

        if (Schema::hasTable('dtrmac')) {
            $latestRaw = DB::table('dtrmac')
                ->select('emid', 'ddate', DB::raw('MAX(dtime) as dtime'))
                ->whereIn('emid', $dtrIds)
                ->when($from && $to, fn ($query) => $query->whereBetween('ddate', [$from, $to]))
                ->groupBy('emid', 'ddate');

            $query = DB::table('dtrmac as dm')
                ->joinSub($latestRaw, 'latest_raw', function ($join) {
                    $join->on('dm.emid', '=', 'latest_raw.emid')
                        ->on('dm.ddate', '=', 'latest_raw.ddate')
                        ->on('dm.dtime', '=', 'latest_raw.dtime');
                })
                ->where('dm.dtype', '1');

            $dates = $dates->merge($query->distinct()->pluck('dm.ddate'));
        }

        return $dates
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function detectIssues($dtr, $raw): array
    {
        $issues = [];

        if ($dtr && ! $this->isBlankPunch($dtr->amin ?? null) && $this->isBlankPunch($dtr->amout ?? null)) {
            $issues[] = ['issue_type' => 'missing_am_out', 'label' => 'Missing AM OUT'];
        }

        if ($dtr && ! $this->isBlankPunch($dtr->pmin ?? null) && $this->isBlankPunch($dtr->pmout ?? null)) {
            $issues[] = ['issue_type' => 'missing_pm_out', 'label' => 'Missing PM OUT'];
        }

        if ($issues !== []) {
            return $issues;
        }

        $last = $raw instanceof \Illuminate\Support\Collection ? $raw->last() : null;
        if ($last && (string) ($last->dtype ?? '') === '1') {
            $isPmPunch = $this->minutesOfDay($last->dtime ?? null) >= 720;
            $targetOut = $isPmPunch ? ($dtr->pmout ?? null) : ($dtr->amout ?? null);

            if (! $this->isBlankPunch($targetOut)) {
                return $issues;
            }

            $issueType = $isPmPunch ? 'raw_last_pm_in' : 'raw_last_am_in';
            if (! collect($issues)->contains('issue_type', $issueType)) {
                $issues[] = [
                    'issue_type' => $issueType,
                    'label' => $isPmPunch ? 'Last raw punch is PM IN' : 'Last raw punch is AM IN',
                ];
            }
        }

        return $issues;
    }

    private function issueIsCoveredByApprovedOt(string $issueType, array $ot): bool
    {
        if (($ot['status'] ?? 'none') !== 'approved') {
            return false;
        }

        return in_array($issueType, ['missing_pm_out', 'raw_last_pm_in'], true);
    }

    private function issueResolvedByApprovedOt(string $issueType, array $ot, $dtr): bool
    {
        if (! $this->issueIsCoveredByApprovedOt($issueType, $ot)) {
            return false;
        }

        return ! $this->isBlankPunch($dtr->pmout ?? null);
    }

    private function applyDecisionToDtr(string $dtrid, string $date, array $punches): void
    {
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (! $employee) {
            return;
        }

        $schedule = $this->scheduleForDate((int) $employee->id, $date);
        $current = $this->currentDtrTimes($dtrid, $date);
        $payload = array_filter(
            $punches,
            fn ($time, $column) => ! empty($time) && $this->isBlankPunch($current[$column] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        $merged = array_merge($current, $payload);

        foreach (['dtrrec', 'dtrrecprint'] as $table) {
            if (! Schema::hasTable($table) || $payload === []) {
                continue;
            }

            $tablePayload = array_filter(
                $payload,
                fn ($value, $column) => Schema::hasColumn($table, $column),
                ARRAY_FILTER_USE_BOTH
            );

            if ($tablePayload === []) {
                continue;
            }

            DB::table($table)->updateOrInsert(
                ['emid' => $dtrid, 'dtrdate' => $date],
                $tablePayload
            );
        }

        if (! Schema::hasTable('evaltime')) {
            return;
        }

        [$lateAm, $latePm] = $this->lateMinutesForDay($employee, $merged, $schedule);
        [$undertimeAm, $undertimePm] = $this->undertimeMinutesForDay($employee, $merged, $schedule);

        $evalPayload = [
            'nlateam' => $lateAm,
            'nlateoutam' => $undertimeAm,
            'nlatepm' => $latePm,
            'nlateoutpm' => $undertimePm,
            'nday' => date('D', strtotime($date)),
        ];

        $evalPayload = array_filter(
            $evalPayload,
            fn ($value, $column) => $column === 'nday' || Schema::hasColumn('evaltime', $column),
            ARRAY_FILTER_USE_BOTH
        );

        if ($evalPayload !== []) {
            DB::table('evaltime')->updateOrInsert(
                ['emdtrid' => $dtrid, 'ddate' => $date],
                $evalPayload
            );
        }
    }

    private function scheduleForDate(int $employeeId, string $date): array
    {
        $map = [
            'Mon' => 1,
            'Tue' => 2,
            'Wed' => 3,
            'Thu' => 4,
            'Fri' => 5,
            'Sat' => 6,
            'Sun' => 7,
        ];

        $weekday = date('D', strtotime($date));
        $sday = $map[$weekday] ?? null;

        if (! Schema::hasTable('emsched') || $sday === null) {
            return [
                'am_in' => '00:00:00',
                'am_out' => '00:00:00',
                'pm_in' => '00:00:00',
                'pm_out' => '00:00:00',
            ];
        }

        $row = \App\Models\EmSched::effectiveWeeklySchedule($employeeId, $date)->firstWhere('sday', $sday);

        return [
            'am_in' => $this->normalizeTime($row->sinam ?? null) ?: '00:00:00',
            'am_out' => $this->normalizeTime($row->soutam ?? null) ?: '00:00:00',
            'pm_in' => $this->normalizeTime($row->sinpm ?? null) ?: '00:00:00',
            'pm_out' => $this->normalizeTime($row->soutpm ?? null) ?: '00:00:00',
        ];
    }

    private function currentDtrTimes(string $dtrid, string $date): array
    {
        if (! Schema::hasTable('dtrrec')) {
            return ['amin' => null, 'amout' => null, 'pmin' => null, 'pmout' => null];
        }

        $row = DB::table('dtrrec')
            ->where('emid', $dtrid)
            ->where('dtrdate', $date)
            ->first(['amin', 'amout', 'pmin', 'pmout']);

        return [
            'amin' => $this->normalizeTime($row->amin ?? null),
            'amout' => $this->normalizeTime($row->amout ?? null),
            'pmin' => $this->normalizeTime($row->pmin ?? null),
            'pmout' => $this->normalizeTime($row->pmout ?? null),
        ];
    }

    private function requestTime($time): ?string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return null;
        }

        return $this->normalizeTime($time);
    }

    private function isBlankPunch($time): bool
    {
        $time = $this->normalizeTime($time);

        return $time === null || $time === '00:00:00';
    }

    private function lateFromIn(?string $actualIn, ?string $scheduledIn): int
    {
        $rawLateMinutes = $this->rawLateMinutesFromIn($actualIn, $scheduledIn);
        if ($rawLateMinutes === null) {
            return 240;
        }

        return max(0, $rawLateMinutes - $this->lateGraceMinutes());
    }

    private function lateMinutesForDay(EmployeeModel $employee, array $punches, array $schedule): array
    {
        $hasAmIn = ! $this->isBlankPunch($punches['amin'] ?? null);
        $hasPmIn = ! $this->isBlankPunch($punches['pmin'] ?? null);
        $hasFullDayEndpoints = ! $this->isBlankPunch($punches['amin'] ?? null)
            && ! $this->isBlankPunch($punches['pmout'] ?? null);

        $resolver = $this->departmentApproverResolver ?? app(DepartmentApproverResolver::class);
        if (! $resolver->isApprover($employee)) {
            return [
                $hasAmIn
                    ? $this->lateFromIn($punches['amin'] ?? null, $schedule['am_in'] ?? null)
                    : 0,
                ! $hasFullDayEndpoints && $hasPmIn
                    ? $this->lateFromIn($punches['pmin'] ?? null, $schedule['pm_in'] ?? null)
                    : 0,
            ];
        }

        $amRaw = $hasAmIn
            ? $this->rawLateMinutesFromIn($punches['amin'] ?? null, $schedule['am_in'] ?? null)
            : 0;
        $pmRaw = $hasPmIn && ! $hasFullDayEndpoints
            ? $this->rawLateMinutesFromIn($punches['pmin'] ?? null, $schedule['pm_in'] ?? null)
            : 0;
        $grace = Schema::hasTable('attendance_settings')
            ? max(0, min(120, AttendanceSetting::getInt('dtr_approver_late_grace_minutes', 30)))
            : 30;
        $amLate = max(0, (int) ($amRaw ?? 0) - $grace);
        $remainingGrace = max(0, $grace - (int) ($amRaw ?? 0));
        $pmLate = max(0, (int) ($pmRaw ?? 0) - $remainingGrace);

        return [$amLate, $pmLate];
    }

    private function rawLateMinutesFromIn(?string $actualIn, ?string $scheduledIn): ?int
    {
        $actualIn = $this->normalizeTime($actualIn);
        $scheduledIn = $this->normalizeTime($scheduledIn);

        if (! $scheduledIn || $scheduledIn === '00:00:00') {
            return 0;
        }

        if (! $actualIn) {
            return null;
        }

        $actualTs = strtotime($actualIn);
        $scheduledTs = strtotime($scheduledIn);
        if ($actualTs === false || $scheduledTs === false || $actualTs <= $scheduledTs) {
            return 0;
        }

        return (int) floor(($actualTs - $scheduledTs) / 60);
    }

    private function lateGraceMinutes(): int
    {
        if (! Schema::hasTable('attendance_settings')) {
            return 0;
        }

        return max(0, min(120, AttendanceSetting::getInt('dtr_late_grace_minutes', 0)));
    }

    private function undertimeMinutes(?string $actualOut, ?string $scheduledOut): int
    {
        $minutes = $this->rawUndertimeMinutes($actualOut, $scheduledOut);

        return $minutes > $this->undertimeGraceMinutes() ? $minutes : 0;
    }

    private function undertimeMinutesForDay(EmployeeModel $employee, array $punches, array $schedule): array
    {
        $hasAmBiometric = ! $this->isBlankPunch($punches['amin'] ?? null)
            || ! $this->isBlankPunch($punches['amout'] ?? null);
        $hasPmBiometric = ! $this->isBlankPunch($punches['pmin'] ?? null)
            || ! $this->isBlankPunch($punches['pmout'] ?? null);
        $hasAnyBiometric = $hasAmBiometric || $hasPmBiometric;
        $hasAmOut = ! $this->isBlankPunch($punches['amout'] ?? null);
        $hasPmOut = ! $this->isBlankPunch($punches['pmout'] ?? null);
        $hasFullDayEndpoints = ! $this->isBlankPunch($punches['amin'] ?? null)
            && ! $this->isBlankPunch($punches['pmout'] ?? null);
        $amAbsentMinutes = $hasAnyBiometric && !$hasAmBiometric
            ? $this->scheduledHalfMinutes($schedule['am_in'] ?? null, $schedule['am_out'] ?? null)
            : 0;
        $pmAbsentMinutes = $hasAnyBiometric && !$hasPmBiometric
            ? $this->scheduledHalfMinutes($schedule['pm_in'] ?? null, $schedule['pm_out'] ?? null)
            : 0;

        $resolver = $this->departmentApproverResolver ?? app(DepartmentApproverResolver::class);
        if (! $resolver->isApprover($employee)) {
            $amMinutes = ! $hasFullDayEndpoints && $hasAmOut
                    ? $this->undertimeMinutes($punches['amout'] ?? null, $schedule['am_out'] ?? null)
                    : 0;
            $pmMinutes = $hasPmOut
                    ? $this->undertimeMinutes($punches['pmout'] ?? null, $schedule['pm_out'] ?? null)
                    : 0;

            return [$amMinutes + $amAbsentMinutes, $pmMinutes + $pmAbsentMinutes];
        }

        $amMinutes = ($hasAmOut && ! $hasFullDayEndpoints
            ? $this->rawUndertimeMinutes($punches['amout'] ?? null, $schedule['am_out'] ?? null)
            : 0) + $amAbsentMinutes;
        $pmMinutes = ($hasPmOut
            ? $this->rawUndertimeMinutes($punches['pmout'] ?? null, $schedule['pm_out'] ?? null)
            : 0) + $pmAbsentMinutes;
        $grace = Schema::hasTable('attendance_settings')
            ? max(0, min(120, AttendanceSetting::getInt('dtr_approver_undertime_grace_minutes', 3)))
            : 3;

        return [
            $amMinutes > $grace ? $amMinutes : 0,
            $pmMinutes > max(0, $grace - $amMinutes) ? $pmMinutes : 0,
        ];
    }

    private function scheduledHalfMinutes(mixed $start, mixed $end): int
    {
        $start = $this->normalizeTime($start);
        $end = $this->normalizeTime($end);
        if (!$start || !$end || $start === '00:00:00' || $end === '00:00:00') {
            return 0;
        }

        $startTimestamp = strtotime($start);
        $endTimestamp = strtotime($end);
        if ($startTimestamp === false || $endTimestamp === false) {
            return 0;
        }
        if ($endTimestamp <= $startTimestamp) {
            $endTimestamp += 86400;
        }

        return max(0, (int) floor(($endTimestamp - $startTimestamp) / 60));
    }

    private function rawUndertimeMinutes(?string $actualOut, ?string $scheduledOut): int
    {
        $actualOut = $this->normalizeTime($actualOut);
        $scheduledOut = $this->normalizeTime($scheduledOut);

        if (! $actualOut || ! $scheduledOut || $scheduledOut === '00:00:00') {
            return 0;
        }

        $actual = strtotime($actualOut);
        $scheduled = strtotime($scheduledOut);

        if ($actual === false || $scheduled === false) {
            return 0;
        }

        $minutes = max(0, (int) floor(($scheduled - $actual) / 60));

        return $minutes;
    }

    private function undertimeGraceMinutes(): int
    {
        if ($this->undertimeGraceMinutesCache !== null) {
            return $this->undertimeGraceMinutesCache;
        }

        if (! Schema::hasTable('attendance_settings')) {
            return $this->undertimeGraceMinutesCache = 0;
        }

        return $this->undertimeGraceMinutesCache = max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0)));
    }

    private function loadApprovedOtMap($dtrIds, ?string $from, ?string $to): array
    {
        $map = [];

        if ($dtrIds->isEmpty() || ! Schema::hasTable('ovtimereq')) {
            return $map;
        }

        $query = DB::table('ovtimereq')
            ->select(['emdtrid', 'approved_payable_start_at', 'approved_payable_end_at', 'ot_start_at', 'ot_end_at', 'dincfdate', 'dinctdate'])
            ->whereIn('emdtrid', $dtrIds)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->orderByDesc('id');

        if ($from && $to) {
            $query->where(function ($query) use ($from, $to) {
                $query->where(function ($inclusiveQuery) use ($from, $to) {
                    $inclusiveQuery->whereDate('dincfdate', '<=', $to)
                        ->whereDate('dinctdate', '>=', $from);
                })
                    ->orWhere(function ($payableQuery) use ($from, $to) {
                        $payableQuery->whereNotNull('approved_payable_start_at')
                            ->whereNotNull('approved_payable_end_at')
                            ->whereDate('approved_payable_start_at', '<=', $to)
                            ->whereDate('approved_payable_end_at', '>=', $from);
                    })
                    ->orWhere(function ($otQuery) use ($from, $to) {
                        $otQuery->whereNotNull('ot_start_at')
                            ->whereNotNull('ot_end_at')
                            ->whereDate('ot_start_at', '<=', $to)
                            ->whereDate('ot_end_at', '>=', $from);
                    });
            });
        }

        $rows = $query->get();

        foreach ($rows as $row) {
            $dtrid = (string) $row->emdtrid;
            $start = $row->approved_payable_start_at ?: $row->ot_start_at;
            $end = $row->approved_payable_end_at ?: $row->ot_end_at;

            if (empty($start) || empty($end)) {
                continue;
            }

            $startDate = date('Y-m-d', strtotime((string) $start));
            $endDate = date('Y-m-d', strtotime((string) $end));

            $cursor = Carbon::parse($from && $from > $startDate ? $from : $startDate);
            $rangeEnd = Carbon::parse($to && $to < $endDate ? $to : $endDate);

            while ($cursor->lte($rangeEnd)) {
                $date = $cursor->toDateString();
                $key = $dtrid . '|' . $date;
                if (! isset($map[$key])) {
                    $map[$key] = [
                        'status' => 'approved',
                        'label' => trim(date('H:i', strtotime((string) $start)) . ' - ' . date('H:i', strtotime((string) $end))),
                    ];
                }
                $cursor->addDay();
            }
        }

        return $map;
    }

    private function approvedOtForDate(string $dtrid, string $date): array
    {
        $request = null;

        if (Schema::hasTable('ovtimereq')) {
            $request = DB::table('ovtimereq')
                ->where('emdtrid', $dtrid)
                ->where('appnoted', '1')
                ->where('apphead', '1')
                ->where('appreq', '1')
                ->where(function ($query) {
                    $query->whereNull('delclaim')
                        ->orWhere('delclaim', '0');
                })
                ->where(function ($query) use ($date) {
                    $query->where(function ($inclusiveQuery) use ($date) {
                        $inclusiveQuery->whereDate('dincfdate', '<=', $date)
                            ->whereDate('dinctdate', '>=', $date);
                    })
                        ->orWhere(function ($payableQuery) use ($date) {
                            $payableQuery->whereNotNull('approved_payable_start_at')
                                ->whereNotNull('approved_payable_end_at')
                                ->whereDate('approved_payable_start_at', '<=', $date)
                                ->whereDate('approved_payable_end_at', '>=', $date);
                        })
                        ->orWhere(function ($otQuery) use ($date) {
                            $otQuery->whereNotNull('ot_start_at')
                                ->whereNotNull('ot_end_at')
                                ->whereDate('ot_start_at', '<=', $date)
                                ->whereDate('ot_end_at', '>=', $date);
                        });
                })
                ->orderByDesc('id')
                ->first();
        }

        if (! $request) {
            return ['status' => 'none', 'label' => 'No approved OT'];
        }

        $start = $request->approved_payable_start_at ?: $request->ot_start_at;
        $end = $request->approved_payable_end_at ?: $request->ot_end_at;

        return [
            'status' => 'approved',
            'label' => trim(date('H:i', strtotime((string) $start)) . ' - ' . date('H:i', strtotime((string) $end))),
        ];
    }

    private function dateRange(string $from, string $to): array
    {
        $dates = [];
        $cursor = Carbon::parse($from);
        $end = Carbon::parse($to);

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    private function employeeName(EmployeeModel $employee): string
    {
        return trim(implode(', ', array_filter([
            trim((string) $employee->lname),
            trim(implode(' ', array_filter([(string) $employee->fname, (string) $employee->mname]))),
        ])));
    }

    private function rawTypeLabel($value): string
    {
        return (string) $value === '0' ? 'OUT' : ((string) $value === '1' ? 'IN' : '');
    }

    private function minutesOfDay($time): int
    {
        $time = trim((string) $time);
        if ($time === '') {
            return 0;
        }

        $ts = strtotime($time);
        if ($ts === false) {
            return 0;
        }

        return ((int) date('H', $ts) * 60) + (int) date('i', $ts);
    }

    private function normalizeTime($time): ?string
    {
        $time = trim((string) $time);
        if ($time === '' || $time === '0' || $time === '00:00' || $time === '00:00:00') {
            return $time === '' ? null : '00:00:00';
        }

        $ts = strtotime($time);
        if ($ts === false) {
            return null;
        }

        return date('H:i:s', $ts);
    }
}
