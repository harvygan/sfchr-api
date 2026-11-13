<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\Holiday;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\System\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class EmployeeMyDTRController extends Controller
{
    private const MODULE_KEY = 'employee_my_dtr';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EmployeeScheduleResolver $scheduleResolver
    )
    {
        $this->middleware(['auth', 'permission:employee_page.mydtr.view']);
    }

    public function index(): View
    {
        $employee = $this->resolveEmployee();

        $this->logActivity(
            'view',
            sprintf(
                'Viewed My Daily Time Record page: employee=%s.',
                $this->formatEmployeeReference($employee)
            ),
            $employee?->id
        );

        return view('pages.employee_page.employee_mydtr.index', [
            'pageTitle' => 'My Daily Time Record',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'type' => ['nullable', 'integer', 'in:1,2,3'],
            'base_from' => ['nullable', 'date', 'required_with:base_to'],
            'base_to' => ['nullable', 'date', 'required_with:base_from', 'after_or_equal:base_from'],
        ]);

        $employee = $this->resolveEmployee();

        if (! $employee) {
            return response()->json([
                'message' => 'Employee record not found for the logged-in user.',
            ], 404);
        }

        return response()->json(
            $this->buildPayload(
                $employee,
                (int) $validated['year'],
                (int) $validated['month'],
                (int) ($validated['type'] ?? 3),
                $validated['base_from'] ?? null,
                $validated['base_to'] ?? null
            )
        );
    }

    public function download(Request $request)
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'type' => ['nullable', 'integer', 'in:1,2,3'],
            'base_from' => ['nullable', 'date', 'required_with:base_to'],
            'base_to' => ['nullable', 'date', 'required_with:base_from', 'after_or_equal:base_from'],
        ]);

        $employee = $this->resolveEmployee();

        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $payload = $this->buildPayload(
            $employee,
            (int) $validated['year'],
            (int) $validated['month'],
            (int) ($validated['type'] ?? 3),
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        $filename = 'dtr-' . $employee->dtrid . '-' . $payload['period']['date_from'] . '-' . $payload['period']['date_to'] . '.pdf';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded My Daily Time Record PDF: employee=%s, period=%s, date_from=%s, date_to=%s, file=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($payload['period']['label'] ?? null),
                $this->formatAuditValue($payload['period']['date_from'] ?? null),
                $this->formatAuditValue($payload['period']['date_to'] ?? null),
                $this->formatAuditValue($filename)
            ),
            $employee->id
        );

        return Pdf::loadView('pages.employee_page.employee_mydtr.pdf', [
            'payload' => $payload,
        ])->setPaper('a4', 'portrait')
            ->download($filename);
    }

    private function buildPayload(
        EmployeeModel $employee,
        int $year,
        int $month,
        int $type,
        ?string $baseFrom = null,
        ?string $baseTo = null
    ): array
    {
        [$dateFrom, $dateTo] = $this->resolveCutoffDates($year, $month, $type, $baseFrom, $baseTo);

        $records = DtrRecPrint::query()
            ->where('emid', $employee->dtrid)
            ->whereBetween('dtrdate', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get()
            ->keyBy(fn (DtrRecPrint $record) => Carbon::parse($record->dtrdate)->toDateString());

        $evaluations = EvalTime::query()
            ->backedByFinalDtr()
            ->where('emdtrid', $employee->dtrid)
            ->whereBetween('ddate', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get()
            ->keyBy(fn (EvalTime $evaluation) => Carbon::parse($evaluation->ddate)->toDateString());

        $approvedObMap = $this->approvedObMap($employee->dtrid, $dateFrom, $dateTo);
        $travelPassDates = $this->travelPassDates($employee->dtrid, $dateFrom, $dateTo);
        $holidayDates = $this->holidayDates($employee, $dateFrom, $dateTo);

        $rows = [];
        $currentDate = $dateFrom->copy();

        while ($currentDate->lte($dateTo)) {
            $dateKey = $currentDate->toDateString();

            $record = $records->get($dateKey);
            $evaluation = $evaluations->get($dateKey);
            $schedule = $this->scheduleResolver->resolve($employee, $dateKey);
            $ob = $approvedObMap[$dateKey] ?? null;
            $isTravelPass = isset($travelPassDates[$dateKey]);
            $isHoliday = isset($holidayDates[$dateKey]);

            $lateAm = (int) ($evaluation?->nlateam ?? 0);
            $latePm = (int) ($evaluation?->nlatepm ?? 0);
            $undertimeAm = (int) ($evaluation?->nlateoutam ?? 0);
            $undertimePm = (int) ($evaluation?->nlateoutpm ?? 0);
            $overtimeMinutes = (int) ($evaluation?->otime ?? 0);

            if ($isTravelPass || ($ob['full'] ?? false)) {
                $lateAm = $latePm = $undertimeAm = $undertimePm = 0;
            } elseif ($ob && ($ob['am'] ?? false)) {
                $lateAm = $undertimeAm = 0;
            } elseif ($ob && ($ob['pm'] ?? false)) {
                $latePm = $undertimePm = 0;
            }

            $amIn = $this->formatTimeCell($record?->amin);
            $amOut = $this->formatTimeCell($record?->amout);
            $pmIn = $this->formatTimeCell($record?->pmin);
            $pmOut = $this->formatTimeCell($record?->pmout);
            $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];

            if ($isTravelPass) {
                $amIn = $amOut = $pmIn = $pmOut = 'TP';
            } elseif ($ob && ($ob['full'] ?? false)) {
                $amIn = $amOut = $pmIn = $pmOut = 'OB';
            } elseif ($ob && ($ob['am'] ?? false)) {
                $amIn = $amOut = 'OB';
                if (! $this->isActualDtrPair($pmIn, $pmOut)) {
                    if (! $this->isActualDtrPunch($pmIn, $specialLabels) && ! $this->isActualDtrPunch($pmOut, $specialLabels)) {
                        $pmIn = $pmOut = 'Half Day';
                    } else {
                        [, , $pmIn, $pmOut] = $this->applyMissingDtrHalfDayLabels('', '', $pmIn, $pmOut, $schedule);
                    }
                }
            } elseif ($ob && ($ob['pm'] ?? false)) {
                $pmIn = $pmOut = 'OB';
                if (! $this->isActualDtrPair($amIn, $amOut)) {
                    if (! $this->isActualDtrPunch($amIn, $specialLabels) && ! $this->isActualDtrPunch($amOut, $specialLabels)) {
                        $amIn = $amOut = 'Half Day';
                    } else {
                        [$amIn, $amOut, , ] = $this->applyMissingDtrHalfDayLabels($amIn, $amOut, '', '', $schedule);
                    }
                }
            } elseif ($isHoliday) {
                $amIn = $amIn !== '' ? $amIn : 'Holiday';
                $amOut = $amOut !== '' ? $amOut : 'Holiday';
                $pmIn = $pmIn !== '' ? $pmIn : 'Holiday';
                $pmOut = $pmOut !== '' ? $pmOut : 'Holiday';
            } else {
                [$amIn, $amOut, $pmIn, $pmOut] = $this->applyMissingDtrHalfDayLabels(
                    $amIn,
                    $amOut,
                    $pmIn,
                    $pmOut,
                    $schedule,
                    $record !== null
                );
            }

            $lateTotal = $lateAm + $latePm;
            $undertimeTotal = $undertimeAm + $undertimePm;
            $overtimeMinutes = max(0, $overtimeMinutes);
            $dateLabel = $currentDate->format('j-M');
            $isRestDay = (bool) ($schedule['is_rest_day'] ?? false);
            $lateAmDisplay = $this->formatDtrRowDuration($lateAm);
            $latePmDisplay = $this->formatDtrRowDuration($latePm);

            $rows[] = [
                'date' => $dateKey,
                'date_label' => $dateLabel,
                'weekday' => $currentDate->format('D'),
                'day_number' => $currentDate->day,
                'is_rest_day' => $isRestDay,
                'amin_is_biometric' => $this->isActualDtrPunch($amIn, $specialLabels),
                'amout_is_biometric' => $this->isActualDtrPunch($amOut, $specialLabels),
                'pmin_is_biometric' => $this->isActualDtrPunch($pmIn, $specialLabels),
                'pmout_is_biometric' => $this->isActualDtrPunch($pmOut, $specialLabels),
                'amin_display' => $amIn,
                'amout_display' => $amOut,
                'pmin_display' => $pmIn,
                'pmout_display' => $pmOut,
                'late_am' => $lateAm,
                'late_pm' => $latePm,
                'late_am_display' => $lateAmDisplay,
                'late_pm_display' => $latePmDisplay,
                'late_total' => $lateTotal,
                'late_total_display' => $this->formatDtrRowDuration($lateTotal),
                'undertime_am' => $undertimeAm,
                'undertime_pm' => $undertimePm,
                'undertime_total' => $undertimeTotal,
                'undertime_am_display' => $this->formatDtrRowDuration($undertimeAm),
                'undertime_pm_display' => $this->formatDtrRowDuration($undertimePm),
                'undertime_total_display' => $this->formatDtrRowDuration($undertimeTotal),
                'overtime_minutes' => $overtimeMinutes,
                'overtime_display' => $this->formatDtrOvertimeDuration($overtimeMinutes),
            ];

            $currentDate->addDay();
        }

        return [
            'employee' => [
                'id' => $employee->id,
                'dtrid' => $employee->dtrid,
                'name' => $this->formatEmployeeName($employee),
                'branch' => $employee->branchDetail?->name,
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
            ],
            'period' => [
                'month' => $month,
                'year' => $year,
                'type' => $type,
                'label' => $this->periodLabel($dateFrom, $dateTo),
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
            ],
            'summary' => [
                'total_late_minutes' => collect($rows)->sum('late_total'),
                'total_undertime_minutes' => collect($rows)->sum('undertime_total'),
                'total_overtime_minutes' => collect($rows)->sum('overtime_minutes'),
                'total_late_am_display' => $this->formatDtrTotalDuration((int) collect($rows)->sum('late_am')),
                'total_late_pm_display' => $this->formatDtrTotalDuration((int) collect($rows)->sum('late_pm')),
                'total_late_display' => $this->formatDtrTotalDuration((int) collect($rows)->sum('late_total')),
                'total_undertime_display' => $this->formatDtrTotalDuration((int) collect($rows)->sum('undertime_total')),
                'total_overtime_display' => $this->formatDtrOvertimeDuration((int) collect($rows)->sum('overtime_minutes')),
            ],
            'rows' => $rows,
        ];
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if (isset($user->employee) && $user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? $user->email ?? '')
            ->first();
    }

    private function resolveCutoffDates(
        int $year,
        int $month,
        int $type,
        ?string $baseFrom = null,
        ?string $baseTo = null
    ): array
    {
        if ($baseFrom !== null && $baseTo !== null) {
            return [Carbon::parse($baseFrom)->startOfDay(), Carbon::parse($baseTo)->startOfDay()];
        }

        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        if ($type === 1) {
            $start = $startOfMonth->copy()->subMonth()->day(26);

            return [$start, $start->copy()->addDays(15)];
        }

        if ($type === 2) {
            $start = $startOfMonth->copy()->day(11);

            return [$start, $start->copy()->addDays(15)];
        }

        return [$startOfMonth, $endOfMonth];
    }

    private function periodLabel(Carbon $dateFrom, Carbon $dateTo): string
    {
        if ($dateFrom->isSameDay($dateTo)) {
            return $dateFrom->format('F j, Y');
        }

        if ($dateFrom->format('Y-m') === $dateTo->format('Y-m')) {
            return sprintf('%s %s-%s, %s', $dateFrom->format('F'), $dateFrom->format('j'), $dateTo->format('j'), $dateFrom->format('Y'));
        }

        return $dateFrom->format('F j, Y') . ' to ' . $dateTo->format('F j, Y');
    }

    private function formatEmployeeName(EmployeeModel $employee): string
    {
        $last = strtoupper((string) $employee->lname);
        $first = strtoupper((string) $employee->fname);
        $middle = strtoupper((string) $employee->mname);

        $given = trim(implode(' ', array_filter([$first, $middle])));

        return trim(implode(', ', array_filter([$last, $given])));
    }

    private function formatTimeCell(mixed $value): string
    {
        $value = trim((string) $value);

        if (in_array(strtoupper($value), ['', '0', '00:00:00'], true)) {
            return '';
        }

        $specialLabels = [
            'OB' => 'OB',
            'LEAVE' => 'Leave',
            'TO' => 'TO',
            'TP' => 'TP',
            'HOLIDAY' => 'Holiday',
            'HALF DAY' => 'Half Day',
        ];
        $normalized = strtoupper($value);
        if (isset($specialLabels[$normalized])) {
            return $specialLabels[$normalized];
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? $value : date('h:i', $timestamp);
    }

    private function approvedObMap(int|string $dtrId, Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('obtimerec')) {
            return [];
        }

        $query = DB::table('obtimerec as obr')
            ->where('obr.emdtrid', $dtrId)
            ->where('obr.typerec', 1)
            ->whereBetween('obr.ddate', [$from->toDateString(), $to->toDateString()]);

        if (Schema::hasTable('obtime')) {
            $query->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
                ->where(function ($builder) {
                    $builder->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
                });
        } else {
            $query->where('obr.obtype', 1);
        }

        $map = [];
        foreach ($query->get(['obr.ddate', 'obr.tinam', 'obr.toutam', 'obr.tinpm', 'obr.toutpm']) as $row) {
            $date = Carbon::parse($row->ddate)->toDateString();
            $hasAm = $this->hasOfficialBusinessTimePair($row->tinam, $row->toutam);
            $hasPm = $this->hasOfficialBusinessTimePair($row->tinpm, $row->toutpm);
            $current = $map[$date] ?? ['full' => false, 'am' => false, 'pm' => false];

            if (! $hasAm && ! $hasPm) {
                $current['full'] = true;
            } else {
                $current['am'] = $current['am'] || $hasAm;
                $current['pm'] = $current['pm'] || $hasPm;
                $current['full'] = $current['full'] || ($current['am'] && $current['pm']);
            }

            if ($current['full']) {
                $current['am'] = false;
                $current['pm'] = false;
            }
            $map[$date] = $current;
        }

        return $map;
    }

    private function travelPassDates(int|string $dtrId, Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('obtimerec') || ! Schema::hasTable('obtime') || ! Schema::hasColumn('obtime', 'travel_pass_id')) {
            return [];
        }

        return DB::table('obtimerec as obr')
            ->join('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
            ->where('obr.emdtrid', $dtrId)
            ->where(function ($query) {
                $query->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
            })
            ->whereNotNull('ob.travel_pass_id')
            ->whereBetween('obr.ddate', [$from->toDateString(), $to->toDateString()])
            ->get(['obr.ddate'])
            ->mapWithKeys(fn ($row) => [Carbon::parse($row->ddate)->toDateString() => true])
            ->all();
    }

    private function holidayDates(EmployeeModel $employee, Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('holiday')) {
            return [];
        }

        return Holiday::query()
            ->whereBetween('ddate', [$from->toDateString(), $to->toDateString()])
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->get(['ddate'])
            ->mapWithKeys(fn (Holiday $holiday) => [Carbon::parse($holiday->ddate)->toDateString() => true])
            ->all();
    }

    private function hasOfficialBusinessTimePair(mixed $in, mixed $out): bool
    {
        return $this->normalizeNullableTime($in) !== null
            && $this->normalizeNullableTime($out) !== null;
    }

    private function normalizeNullableTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if (in_array(strtoupper($value), ['', '0', '00:00', '00:00:00'], true)) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('H:i:s', $timestamp);
    }

    private function applyMissingDtrHalfDayLabels(
        string $amIn,
        string $amOut,
        string $pmIn,
        string $pmOut,
        array $schedule,
        bool $hasDtrRecord = true
    ): array {
        if (! $hasDtrRecord) {
            return [$amIn, $amOut, $pmIn, $pmOut];
        }

        $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];
        $hasAmIn = $this->isActualDtrPunch($amIn, $specialLabels);
        $hasAmOut = $this->isActualDtrPunch($amOut, $specialLabels);
        $hasPmIn = $this->isActualDtrPunch($pmIn, $specialLabels);
        $hasPmOut = $this->isActualDtrPunch($pmOut, $specialLabels);
        $amScheduled = $this->hasScheduledTime($schedule['am_in'] ?? null)
            || $this->hasScheduledTime($schedule['am_out'] ?? null);
        $pmScheduled = $this->hasScheduledTime($schedule['pm_in'] ?? null)
            || $this->hasScheduledTime($schedule['pm_out'] ?? null);

        // AM IN plus PM OUT is a complete day. Any old half-day marker in the
        // missing middle slots is stale and should not appear in the print.
        if ($hasAmIn && $hasPmOut) {
            if (strtoupper(trim($amOut)) === 'HALF DAY') {
                $amOut = '';
            }
            if (strtoupper(trim($pmIn)) === 'HALF DAY') {
                $pmIn = '';
            }

            return [$amIn, $amOut, $pmIn, $pmOut];
        }

        // Mark only a scheduled half with no biometric punches. A missing
        // partner punch in an attended half stays blank.
        if ($amScheduled && ! $hasAmIn && ! $hasAmOut && trim($amIn) === '' && trim($amOut) === '') {
            $amIn = 'Half Day';
        }

        if ($pmScheduled && ! $hasPmIn && ! $hasPmOut && trim($pmIn) === '' && trim($pmOut) === '') {
            $pmIn = 'Half Day';
        }

        return [$amIn, $amOut, $pmIn, $pmOut];
    }

    private function isActualDtrPair(string $in, string $out): bool
    {
        $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];

        return $this->isActualDtrPunch($in, $specialLabels)
            && $this->isActualDtrPunch($out, $specialLabels);
    }

    private function hasScheduledTime(mixed $value): bool
    {
        return $this->normalizeNullableTime($value) !== null;
    }

    private function isActualDtrPunch(string $value, array $specialLabels): bool
    {
        $normalized = strtoupper(trim($value));

        return $normalized !== '' && $normalized !== '0' && ! in_array($normalized, $specialLabels, true);
    }

    private function formatDtrRowDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}hr {$mins}min";
        }

        if ($hours > 0) {
            return "{$hours}hr";
        }

        return "{$mins}min";
    }

    private function formatDtrTotalDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0';
        }

        $days = intdiv($minutes, 480);
        $hours = intdiv($minutes - ($days * 480), 60);
        $mins = $minutes - ($days * 480) - ($hours * 60);

        if ($days > 0) {
            return "{$days}d {$hours}h {$mins}m";
        }

        if ($hours > 0) {
            return "{$hours}h {$mins}m";
        }

        return "{$mins}m";
    }

    private function formatDtrOvertimeDuration(int $minutes): string
    {
        return $minutes > 0 ? intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm' : '0';
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=null, dtrid=null, name=Unknown';
        }

        return sprintf(
            'id=%d, dtrid=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->dtrid ?? null),
            $this->formatAuditValue($this->formatEmployeeName($employee))
        );
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // do not break employee page flow if logging fails
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
