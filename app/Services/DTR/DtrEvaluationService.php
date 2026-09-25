<?php

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\AttendanceSetting;
use App\Models\Ovtimerec;
use App\Models\Ovtimereq;
use App\Models\Ovtimeset;
<<<<<<< HEAD
use App\Models\SchedSpecial;
use DateTime;
=======
>>>>>>> e0cb7b3ec70944227fe87a7d0a646ab9569778c5
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrEvaluationService
{
    private ?int $lateGraceMinutes = null;
    private ?bool $lateGracePerPunch = null;
    private int $lateGraceUsedMinutes = 0;
    private ?int $undertimeGraceMinutes = null;
    private ?bool $undertimeGracePerPunch = null;
    private int $undertimeGraceUsedMinutes = 0;

    public function __construct(
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService,
        private readonly EmployeeScheduleResolver $scheduleResolver
    ) {
    }

    public function evaluate(array $params): void
    {
        $employees = collect($params['employees'] ?? []);
        $from = (string) ($params['from'] ?? '');
        $to = (string) ($params['to'] ?? '');
        //dd($from ."/". $to);
        foreach ($employees as $employee) {
            $dtrid = (string) ($employee->dtrid ?? $employee->id ?? '');
            if ($dtrid === '') {
                continue;
            }
            //dd($employee->dtrid ."/". $employee->id);
            $this->evaluateEmployee($dtrid, $from, $to);
        }
    }

    public function evaluateEmployee(string $dtrid, string $from, string $to): void
    {
        if (!Schema::hasTable('dtrrec') || !Schema::hasTable('dtrrecprint') || !Schema::hasTable('evaltime')) {
            throw new \RuntimeException('DTR output tables not found.');
        }

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return;
        }
<<<<<<< HEAD
dd($employee->id."/". $dtrid."/". $from ."/". $to);
=======

        // A shared late-grace allowance is scoped to this employee's selected
        // evaluation period (normally one payroll cutoff).
        $this->lateGraceUsedMinutes = 0;
        $this->undertimeGraceUsedMinutes = 0;

>>>>>>> a9644f59675184247f7f11f93c7c095f698d13bb
        foreach ($this->dateRange($from, $to) as $date) {
            $schedule = $this->scheduleResolver->resolve($employee, $date);
            $special = $this->resolveApprovedSpecialRecord($dtrid, $date);

            if ($special !== null) {
                if ((int) ($special['typerec'] ?? 0) === 1 && ($special['ob_half'] ?? null) !== null) {
                    $this->persistPartialOfficialBusinessRow($employee, $dtrid, $date, $special);
                } else {
                    $this->persistSpecialRow($dtrid, $date, $special);
                }
                $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
                $eval = $this->buildEvalPayload(
                    $employee,
                    $date,
                    $dtrRow,
                    $schedule,
                    (int) $special['typerec'],
                    $special['duration_type'] ?? null,
                    $special['ob_half'] ?? null,
                    (float) ($special['unpaid_leave_days'] ?? 0),
                );
                $this->persistEvalRow($dtrid, $date, $eval);
                continue;
            }
<<<<<<< HEAD
            $logs = $this->resolveMachineLogsForDate($dtrid, $date);

=======

<<<<<<< HEAD
            $logs = $this->resolveMachineLogsForDate($dtrid, $date, $schedule);
>>>>>>> 35b9e8a2bd70ba649d5dd1e778d9d6337931050d
=======
            $logs = $this->resolveMachineLogsForDate($employee, $date, $schedule);
>>>>>>> e0cb7b3ec70944227fe87a7d0a646ab9569778c5
            if ($logs->isEmpty()) {
                $existingRow = $this->resolveCurrentDtrRow($dtrid, $date);

                if ($existingRow && $this->rowHasAnyTime($existingRow) && (int) ($existingRow->olev ?? 0) !== 1) {
                    $eval = $this->buildEvalPayload($employee, $date, $existingRow, $schedule, null);
                    $this->persistEvalRow($dtrid, $date, $eval);
                } else {
                    $this->clearOrphanedEvaluationDate($dtrid, $date, $existingRow);
                }

                continue;
            }
<<<<<<< HEAD
            dd($schedule);
            $row = $this->buildRegularRowFromLogs($logs, $schedule);
<<<<<<< HEAD
            //dd($row);
=======
            $row = $this->applyApprovedOtFallbackToRow($employee, $date, $row);
>>>>>>> ac9e6eb2f2407348568f8c431267d5074f66173a
=======

            $rawRow = $this->buildRegularRowFromLogs($logs, $schedule);
            // An approved request is still pending until HR creates an OT
            // record. Keep the employee's actual PM OUT and suppress the OT
            // split while the request has not yet been processed.
            $approvedOtWindows = $this->hasProcessedOtRecord($employee, $date)
                ? $this->approvedOtWindowsForDate($employee, $date)
                : [];
            $row = $this->normalizeRegularAndOtPunches($rawRow, $schedule, $approvedOtWindows);
>>>>>>> 1875a5428b19e9225816014b4ef8f67f5b45d3e5
            $this->persistRegularRow($dtrid, $date, $row);
            //dd($row);
            $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
            $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, null);
<<<<<<< HEAD

=======
            $eval['otime'] = $this->computeApprovedOtMinutes(
                $employee,
                $date,
                $this->dtrRowFromArray($rawRow),
                false
            );
>>>>>>> 1875a5428b19e9225816014b4ef8f67f5b45d3e5
            $this->persistEvalRow($dtrid, $date, $eval);
        }
    }

    /**
     * Recalculate evaluation values from the already saved DTR row without
     * rebuilding that row from raw machine logs. This keeps a manual
     * correction intact while clearing stale missing-punch penalties in the
     * other evaluation columns.
     */
    public function reevaluateStoredDay(string $dtrid, string $date): void
    {
        if (!Schema::hasTable('dtrrec') || !Schema::hasTable('evaltime')) {
            throw new \RuntimeException('DTR evaluation tables not found.');
        }

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return;
        }

        $this->lateGraceUsedMinutes = 0;
        $this->undertimeGraceUsedMinutes = 0;

        $row = $this->resolveCurrentDtrRow($dtrid, $date);
        if (!$row) {
            return;
        }

        $schedule = $this->scheduleResolver->resolve($employee, $date);
        $special = $this->resolveApprovedSpecialRecord($dtrid, $date);
        $specialType = $special !== null ? (int) ($special['typerec'] ?? 0) : null;
        $payload = $this->buildEvalPayload(
            $employee,
            $date,
            $row,
            $schedule,
            $specialType,
            $special['duration_type'] ?? null,
            $special['ob_half'] ?? null,
            (float) ($special['unpaid_leave_days'] ?? 0),
        );

        $this->persistEvalRow($dtrid, $date, $payload);
    }

    private function resolveApprovedSpecialRecord(string $dtrid, string $date): ?array
    {
        if (!Schema::hasTable('obtimerec')) {
            return null;
        }

        $query = DB::table('obtimerec as obr')
            ->where('obr.emdtrid', $dtrid)
            ->where('obr.ddate', $date);

        $hasObtimeLink = Schema::hasTable('obtime');
        $hasTravelPassLink = $hasObtimeLink && Schema::hasColumn('obtime', 'travel_pass_id');
        $hasLeaveLink = $hasObtimeLink
            && Schema::hasTable('leavefile')
            && Schema::hasColumn('obtime', 'leavefile');
        $hasLeaveDuration = $hasLeaveLink && Schema::hasColumn('leavefile', 'duration_type');
        if ($hasObtimeLink) {
            $query->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid');
            if ($hasLeaveLink) {
                $query->leftJoin('leavefile as lf', 'lf.id', '=', 'ob.leavefile');
            }
            $query->where(function ($subQuery) {
                $subQuery->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
            });
        } else {
            $query->where('obr.obtype', 1);
        }

        $selects = [
            'obr.typerec',
            'obr.tinam',
            'obr.toutam',
            'obr.tinpm',
            'obr.toutpm',
        ];
        if ($hasTravelPassLink) {
            $selects[] = 'ob.travel_pass_id';
        }
        if ($hasLeaveLink) {
            $selects[] = 'ob.id as leave_obtime_id';
            foreach (['appday', 'appwpay', 'appother', 'noworkday'] as $column) {
                if (Schema::hasColumn('leavefile', $column)) {
                    $selects[] = 'lf.' . $column . ' as leave_' . $column;
                }
            }
        }
        if ($hasLeaveDuration) {
            $selects[] = 'lf.duration_type';
        }

        $row = $query
            ->orderBy('obr.id')
            ->first($selects);

        if (!$row) {
            return null;
        }

        $unpaidLeaveDays = (int) ($row->typerec ?? 0) === 2
            ? $this->approvedUnpaidLeaveDaysForDate($row, $date)
            : 0.0;

        return [
            'typerec' => (int) ($row->typerec ?? 0),
            'label' => !empty($row->travel_pass_id) ? 'TP' : null,
            'tinam' => $this->normalizeNullableTime($row->tinam ?? null),
            'toutam' => $this->normalizeNullableTime($row->toutam ?? null),
            'tinpm' => $this->normalizeNullableTime($row->tinpm ?? null),
            'toutpm' => $this->normalizeNullableTime($row->toutpm ?? null),
            'duration_type' => $row->duration_type ?? null,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'ob_half' => (int) ($row->typerec ?? 0) === 1
                ? $this->resolveOfficialBusinessHalf(
                    $this->normalizeNullableTime($row->tinam ?? null),
                    $this->normalizeNullableTime($row->toutam ?? null),
                    $this->normalizeNullableTime($row->tinpm ?? null),
                    $this->normalizeNullableTime($row->toutpm ?? null),
                )
                : null,
        ];
    }

    private function approvedUnpaidLeaveDaysForDate(object $leaveRow, string $date): float
    {
        $unpaidRemaining = max(0.0, (float) ($leaveRow->leave_appwpay ?? 0))
            + max(0.0, (float) ($leaveRow->leave_appother ?? 0));
        if ($unpaidRemaining <= 0) {
            return 0.0;
        }

        $obtimeId = (int) ($leaveRow->leave_obtime_id ?? 0);
        if ($obtimeId <= 0) {
            return round($unpaidRemaining, 3);
        }

        $leaveDates = DB::table('obtimerec')
            ->where('obtimeid', $obtimeId)
            ->where('typerec', 2)
            ->orderBy('ddate')
            ->pluck('ddate')
            ->map(fn ($leaveDate): string => date('Y-m-d', strtotime((string) $leaveDate)))
            ->values();
        if ($leaveDates->isEmpty()) {
            return round($unpaidRemaining, 3);
        }

        $durationType = (string) ($leaveRow->duration_type ?? 'whole_day');
        $fixedHalf = in_array($durationType, ['first_half', 'second_half'], true);
        $requestedDays = max(0.0, (float) ($leaveRow->leave_noworkday ?? 0));
        $capacityPerDate = $fixedHalf
            ? 0.5
            : ($requestedDays > 0 ? $requestedDays / $leaveDates->count() : 1.0);
        $paidRemaining = max(0.0, (float) ($leaveRow->leave_appday ?? 0));

        foreach ($leaveDates as $leaveDate) {
            $capacity = min(1.0, $capacityPerDate);
            $paidForDate = min($capacity, $paidRemaining);
            $paidRemaining = max(0.0, $paidRemaining - $paidForDate);
            $unpaidForDate = min(max(0.0, $capacity - $paidForDate), $unpaidRemaining);
            $unpaidRemaining = max(0.0, $unpaidRemaining - $unpaidForDate);

            if ($leaveDate === $date) {
                return round($unpaidForDate, 3);
            }
        }

        return 0.0;
    }

    private function resolveOfficialBusinessHalf(?string $amIn, ?string $amOut, ?string $pmIn, ?string $pmOut): ?string
    {
        $hasAm = $amIn !== null && $amOut !== null;
        $hasPm = $pmIn !== null && $pmOut !== null;

        if ($hasAm xor $hasPm) {
            return $hasAm ? 'am' : 'pm';
        }

        return null;
    }

    private function persistPartialOfficialBusinessRow(
        EmployeeModel $employee,
        string $dtrid,
        string $date,
        array $special
    ): void {
        $existing = $this->resolveCurrentDtrRow($dtrid, $date);
        $attendance = $this->resolvePartialObAttendance($employee, $date, $existing);
        $obHalf = $special['ob_half'];

        $dtr = $existing ?? new DtrRec(['emid' => $dtrid, 'dtrdate' => $date]);
        if ($obHalf === 'am') {
            $dtr->amin = $special['tinam'];
            $dtr->amout = $special['toutam'];
            $dtr->pmin = $attendance['pmin'] ?? null;
            $dtr->pmout = $attendance['pmout'] ?? null;
        } else {
            $dtr->amin = $attendance['amin'] ?? null;
            $dtr->amout = $attendance['amout'] ?? null;
            $dtr->pmin = $special['tinpm'];
            $dtr->pmout = $special['toutpm'];
        }
        $dtr->otin = null;
        $dtr->otout = null;
        $dtr->olev = 0;
        $dtr->cntprob = 1;
        $dtr->otdtr = 0;
        $dtr->save();

        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        if ($obHalf === 'am') {
            $print->amin = 'OB';
            $print->amout = 'OB';
            $print->pmin = $attendance['pmin'] ?? 'Half Day';
            $print->pmout = $attendance['pmout'] ?? 'Half Day';
        } else {
            $print->amin = $attendance['amin'] ?? 'Half Day';
            $print->amout = $attendance['amout'] ?? 'Half Day';
            $print->pmin = 'OB';
            $print->pmout = 'OB';
        }
        $print->otin = '0';
        $print->otout = '0';
        $print->olev = 0;
        $print->cntprob = 1;
        $print->save();
    }

    private function resolvePartialObAttendance(
        EmployeeModel $employee,
        string $date,
        ?DtrRec $existing
    ): array {
        $existingPrint = DtrRecPrint::query()
            ->where('emid', $employee->dtrid)
            ->where('dtrdate', $date)
            ->first();
        $attendance = [
            'amin' => $this->isUsableExistingDtrPunch($existing?->amin ?? null, $existingPrint?->amin ?? null)
                ? $this->normalizeNullableTime($existing?->amin) : null,
            'amout' => $this->isUsableExistingDtrPunch($existing?->amout ?? null, $existingPrint?->amout ?? null)
                ? $this->normalizeNullableTime($existing?->amout) : null,
            'pmin' => $this->isUsableExistingDtrPunch($existing?->pmin ?? null, $existingPrint?->pmin ?? null)
                ? $this->normalizeNullableTime($existing?->pmin) : null,
            'pmout' => $this->isUsableExistingDtrPunch($existing?->pmout ?? null, $existingPrint?->pmout ?? null)
                ? $this->normalizeNullableTime($existing?->pmout) : null,
        ];

        $schedule = $this->scheduleResolver->resolve($employee, $date);
        $logs = $this->resolveMachineLogsForDate($employee, $date, $schedule);
        if ($logs->isNotEmpty()) {
            $machineRow = $this->buildRegularRowFromLogs($logs, $schedule);
            foreach (array_keys($attendance) as $field) {
                if ($attendance[$field] === null && $this->isActualPunch($machineRow[$field] ?? null)) {
                    $attendance[$field] = $this->normalizeNullableTime($machineRow[$field]);
                }
            }
        }

        return $attendance;
    }

    private function isUsableExistingDtrPunch(mixed $dtrValue, mixed $printValue): bool
    {
        if (!$this->isActualPunch($dtrValue)) {
            return false;
        }

        $print = strtoupper(trim((string) $printValue));

        return !in_array($print, ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY', '0', '00:00', '00:00:00'], true);
    }

    private function persistSpecialRow(string $dtrid, string $date, array $special): void
    {
        $cntProb = (int) ($special['typerec'] === 2 ? 0 : 1);

        $dtr = DtrRec::query()->where([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ])->first() ?? new DtrRec(['emid' => $dtrid, 'dtrdate' => $date]);
        $priorLeaveRow = (int) ($dtr->olev ?? 0) === 1;
        $existing = $priorLeaveRow ? null : $dtr;
        $oppositeAttendance = $existing ?? ($priorLeaveRow ? $dtr : null);
        $durationType = $special['duration_type'] ?? null;
        if ((int) $special['typerec'] === 2 && in_array($durationType, ['first_half', 'second_half'], true)) {
            if ($durationType === 'first_half') {
                $dtr->amin = $special['tinam'];
                $dtr->amout = $special['toutam'];
                $dtr->pmin = $oppositeAttendance?->pmin;
                $dtr->pmout = $oppositeAttendance?->pmout;
            } else {
                $dtr->amin = $oppositeAttendance?->amin;
                $dtr->amout = $oppositeAttendance?->amout;
                $dtr->pmin = $special['tinpm'];
                $dtr->pmout = $special['toutpm'];
            }
        } else {
            $dtr->amin = $special['tinam'];
            $dtr->amout = $special['toutam'];
            $dtr->pmin = $special['tinpm'];
            $dtr->pmout = $special['toutpm'];
        }
        $dtr->otin = null;
        $dtr->otout = null;
        $dtr->olev = $special['typerec'] === 2 ? 1 : 0;
        $dtr->cntprob = $cntProb;
        $dtr->otdtr = 0;
        $dtr->save();

        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);

        if ((int) $special['typerec'] === 4) {
            $print->amin = $special['tinam'] ?: '0';
            $print->amout = $special['toutam'] ?: '0';
            $print->pmin = $special['tinpm'] ?: '0';
            $print->pmout = $special['toutpm'] ?: '0';
        } elseif ((int) $special['typerec'] === 2 && in_array($durationType, ['first_half', 'second_half'], true)) {
            $unpaidLeave = (float) ($special['unpaid_leave_days'] ?? 0) > 0;
            if ($durationType === 'first_half') {
                $oppositeAbsent = ! $this->isActualPunch($oppositeAttendance?->pmin ?? null)
                    && ! $this->isActualPunch($oppositeAttendance?->pmout ?? null);
                $otherHalfMarker = $unpaidLeave && $oppositeAbsent ? 'Half Day' : '0';
                $print->amin = 'Leave';
                $print->amout = 'Leave';
                $print->pmin = $this->isActualPunch($oppositeAttendance?->pmin ?? null)
                    ? $oppositeAttendance->pmin : $otherHalfMarker;
                $print->pmout = $this->isActualPunch($oppositeAttendance?->pmout ?? null)
                    ? $oppositeAttendance->pmout : $otherHalfMarker;
            } else {
                $oppositeAbsent = ! $this->isActualPunch($oppositeAttendance?->amin ?? null)
                    && ! $this->isActualPunch($oppositeAttendance?->amout ?? null);
                $otherHalfMarker = $unpaidLeave && $oppositeAbsent ? 'Half Day' : '0';
                $print->amin = $this->isActualPunch($oppositeAttendance?->amin ?? null)
                    ? $oppositeAttendance->amin : $otherHalfMarker;
                $print->amout = $this->isActualPunch($oppositeAttendance?->amout ?? null)
                    ? $oppositeAttendance->amout : $otherHalfMarker;
                $print->pmin = 'Leave';
                $print->pmout = 'Leave';
            }
        } else {
            $label = $special['label'] ?? match ((int) $special['typerec']) {
                1 => 'OB',
                2 => 'Leave',
                3 => 'TO',
                default => '0',
            };
            $print->amin = $label;
            $print->amout = $label;
            $print->pmin = $label;
            $print->pmout = $label;
        }

        $print->otin = '0';
        $print->otout = '0';
        $print->olev = $special['typerec'] === 2 ? 1 : 0;
        $print->cntprob = $cntProb;
        $print->save();
    }

    private function resolveMachineLogsForDate(EmployeeModel $employee, string $date, array $schedule = []): Collection
    {
        if (!Schema::hasTable('dtrmac')) {
            return collect();
        }

        $dates = [$date];
        $overnightEnd = $this->overnightScheduleEnd($schedule);
        if ($overnightEnd !== null) {
            $dates[] = date('Y-m-d', strtotime($date . ' +1 day'));
        }

        $previousDate = date('Y-m-d', strtotime($date . ' -1 day'));
        $previousOvernightEnd = $this->overnightScheduleEnd($this->scheduleResolver->resolve($employee, $previousDate));

        return DB::table('dtrmac')
            ->where('emid', (string) $employee->dtrid)
            ->whereIn('ddate', $dates)
            ->orderBy('ddate')
            ->orderBy('dtime')
<<<<<<< HEAD
<<<<<<< HEAD
            ->get();

=======
            ->get(['dtime', 'dtype'])
            ->map(function ($row) {
=======
            ->get(['ddate', 'dtime', 'dtype'])
            ->map(function ($row) use ($date, $overnightEnd, $previousOvernightEnd) {
                $time = $this->normalizeNullableTime($row->dtime ?? null);
                $rowDate = date('Y-m-d', strtotime((string) ($row->ddate ?? $date)));

>>>>>>> 35b9e8a2bd70ba649d5dd1e778d9d6337931050d
                return [
                    'time' => $time,
                    'type' => $this->normalizePunchType($row->dtype ?? null),
                    'occurred_at' => $rowDate . ' ' . ($time ?? '00:00:00'),
                    'is_overnight_continuation' => $rowDate !== $date,
                    'overnight_end' => $overnightEnd,
                    'previous_overnight_end' => $previousOvernightEnd,
                ];
            })
            ->filter(function ($row) {
                if (empty($row['time'])) {
                    return false;
                }

                if (!$row['is_overnight_continuation']) {
                    return $row['previous_overnight_end'] === null
                        || $this->minutesOfDay($row['time']) > $this->minutesOfDay($row['previous_overnight_end']);
                }

                return $row['overnight_end'] !== null
                    && $this->minutesOfDay($row['time']) <= $this->minutesOfDay($row['overnight_end']);
            })
            ->sortBy('occurred_at')
            ->values();
>>>>>>> ac9e6eb2f2407348568f8c431267d5074f66173a
    }

    private function overnightScheduleEnd(array $schedule): ?string
    {
        foreach ([['am_in', 'am_out'], ['pm_in', 'pm_out']] as [$in, $out]) {
            $start = $this->normalizeNullableTime($schedule[$in] ?? null);
            $end = $this->normalizeNullableTime($schedule[$out] ?? null);

            if ($start !== null && $end !== null && $this->minutesOfDay($end) < $this->minutesOfDay($start)) {
                return $end;
            }
        }

        return null;
    }

<<<<<<< HEAD
    private function resolveScheduleForDate(int $employeeId, string $dtrid, string $date): array
    {

        $special = SchedSpecial::query()
            ->where('emid', $dtrid)
            ->where('lmnth', (int) date('m', strtotime($date)))
            ->where('lyr', (int) date('Y', strtotime($date)))
            ->first();

        if ($special) {
            $detail = $special->details()->where('specdate', $date)->first();
            if ($detail) {
                return [
                    'source' => 'special',
                    'am_in' => $this->normalizeNullableTime($detail->amintime) ?: '00:00:00',
                    'am_out' => $this->normalizeNullableTime($detail->amouttime) ?: '00:00:00',
                    'pm_in' => $this->normalizeNullableTime($detail->pmintime) ?: '00:00:00',
                    'pm_out' => $this->normalizeNullableTime($detail->pmouttime) ?: '00:00:00',
                ];
            }
        }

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
//dd($employeeId."/". $dtrid);
        $row = EmSched::query()
            ->where('emid', $employeeId)
            ->where('sday', $sday)
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $date);
            })
            ->where(function ($query) use ($date) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $date);
            })
            ->orderByRaw('CASE WHEN effective_date IS NULL THEN 0 ELSE 1 END DESC')
            ->orderByDesc('effective_date')
            ->first();
//dump($employeeId);
        return [
            'source' => 'regular',
            'am_in' => $this->normalizeNullableTime($row->sinam ?? null) ?: '00:00:00',
            'am_out' => $this->normalizeNullableTime($row->soutam ?? null) ?: '00:00:00',
            'pm_in' => $this->normalizeNullableTime($row->sinpm ?? null) ?: '00:00:00',
            'pm_out' => $this->normalizeNullableTime($row->soutpm ?? null) ?: '00:00:00',
        ];
    }

=======
>>>>>>> e0cb7b3ec70944227fe87a7d0a646ab9569778c5
    private function buildRegularRowFromLogs(Collection $logs, array $schedule): array
    {
<<<<<<< HEAD
        dd($schedule);
        $windows = $this->scheduleWindows($schedule);
=======
        return $this->classifyPunchesBySchedule($logs, $schedule);
    }

    private function normalizeRegularAndOtPunches(array $row, array $schedule, array $approvedWindows): array
    {
        $row['otin'] = null;
        $row['otout'] = null;

        $actualPmOut = $this->normalizeNullableTime($row['pmout'] ?? null);
        $scheduledPmOut = $this->normalizeNullableTime($schedule['pm_out'] ?? null);

        // An approved OT request separates regular time from OT in the DTR:
        // the regular PM OUT is the scheduled departure, while the filed or
        // HR-adjusted OT window is reflected as OT. If there is no approved
        // OT, preserve the actual PM OUT and do not create payable OT fields.
        if (
            $approvedWindows !== []
            && $actualPmOut !== null
            && $scheduledPmOut !== null
            && $this->minutesOfDay($actualPmOut) > $this->minutesOfDay($scheduledPmOut)
        ) {
            $row['pmout'] = $scheduledPmOut;
        }

        foreach ($approvedWindows as $window) {
            [$start, $end] = $window;
            $start = $this->normalizeNullableTime($start);
            $end = $this->normalizeNullableTime($end);
            if ($start === null || $end === null || $this->minutesOfDay($end) <= $this->minutesOfDay($start)) {
                continue;
            }

            $row['otin'] = $start;
            $row['otout'] = $end;
            break;
        }

        return $row;
    }

    private function dtrRowFromArray(array $row): DtrRec
    {
        $dtr = new DtrRec();
        $dtr->amin = $row['amin'] ?? null;
        $dtr->amout = $row['amout'] ?? null;
        $dtr->pmin = $row['pmin'] ?? null;
        $dtr->pmout = $row['pmout'] ?? null;
        $dtr->otin = $row['otin'] ?? null;
        $dtr->otout = $row['otout'] ?? null;

        return $dtr;
    }

    private function classifyPunchesBySchedule(Collection $logs, array $schedule): array
    {
        $typedLogs = $logs
            ->map(function ($log) {
                if (is_array($log)) {
                    $time = $this->normalizeNullableTime($log['time'] ?? null);

                    return [
                        'time' => $time,
                        'type' => $this->normalizePunchType($log['type'] ?? null),
                        'occurred_at' => $log['occurred_at'] ?? $time,
                    ];
                }

                $time = $this->normalizeNullableTime($log);

                return [
                    'time' => $time,
                    'type' => null,
                    'occurred_at' => $time,
                ];
            })
            ->filter(fn ($log) => ! empty($log['time']))
            ->sortBy('occurred_at')
            ->values();

        $typedRow = ($schedule['is_rest_day'] ?? false)
            ? null
            : $this->classifyPunchesByType($typedLogs, $schedule);
        if ($typedRow !== null) {
            return $typedRow;
        }

        $normalizedLogs = $typedLogs
            ->pluck('time')
            ->map(fn ($time) => $this->normalizeNullableTime($time))
            ->filter()
<<<<<<< HEAD
            ->sort()
            ->values()
            ->all();
>>>>>>> 118214743094a01443f4431d5a873cab1be60b46
=======
            ->values();
        if (! ($schedule['is_overnight'] ?? false)) {
            $normalizedLogs = $normalizedLogs->sort()->values();
        }
        $normalizedLogs = $normalizedLogs->all();
>>>>>>> e0cb7b3ec70944227fe87a7d0a646ab9569778c5

        $row = [
            'amin' => null,
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
        ];
        dd($logs);
        foreach ($logs as $log) {

            $ts = strtotime($log->dtime);

<<<<<<< HEAD
            if ($ts === false) {
                continue;
            }
            dump($log->date,$log->dtime);
            //dd($this->betweenWindow($ts, $windows['am_out']) && (int)$log->dtype === 0);
            if ($this->betweenWindow($ts, $windows['am_in']) && (int)$log->dtype === 1) {
                // if ($row['amin'] === null || strtotime($row['amin']->dtime) > $ts) {
                    $row['amin'] = $log;
                // }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['am_out']) && (int)$log->dtype === 0) {
                // if ($row['amout'] === null || strtotime($row['amout']->dtime) < $ts) {
                    $row['amout'] = $log;
                // }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['pm_in']) && (int)$log->dtype === 1) {
                // if ($row['pmin'] === null || strtotime($row['pmin']->dtime) > $ts) {
                    $row['pmin'] = $log;
                // }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['pm_out']) && (int)$log->dtype === 0) {
                if ($row['pmout'] === null || strtotime($row['pmout']->dtime) < $ts) {
                    $row['pmout'] = $log;
=======
        if ($normalizedLogs === []) {
            return $row;
        }

        if ($schedule['is_rest_day'] ?? false) {
            return $this->classifyRestDayPunches($normalizedLogs);
        }

        if (count($normalizedLogs) === 2) {
            $first = $normalizedLogs[0];
            $last = $normalizedLogs[1];

            if ($this->minutesOfDay($first) >= $this->minutesOfDay($schedule['pm_in']) - 90) {
                $row['pmin'] = $first;
                $row['pmout'] = $last;
            } else {
                $row['amin'] = $first;
                $row['pmout'] = $last;
            }

            return $row;
        }

        if ($this->isSparseFullDayLunchOut($normalizedLogs, $schedule)) {
            $row['amin'] = $normalizedLogs[0];
            $row['amout'] = $normalizedLogs[1];
            $row['pmout'] = $normalizedLogs[2];

            return $row;
        }

        $slots = [
            'amin' => ['schedule' => $schedule['am_in'], 'window' => $this->slotWindow($schedule['am_in'], 180, 180), 'prefer' => 'earliest'],
            'amout' => ['schedule' => $schedule['am_out'], 'window' => $this->slotWindow($schedule['am_out'], 180, 90), 'prefer' => 'latest'],
            'pmin' => ['schedule' => $schedule['pm_in'], 'window' => $this->slotWindow($schedule['pm_in'], 90, 180), 'prefer' => 'earliest'],
            'pmout' => ['schedule' => $schedule['pm_out'], 'window' => $this->slotWindow($schedule['pm_out'], 180, 300), 'prefer' => 'latest'],
        ];

        $used = [];
        foreach ($slots as $field => $slot) {
            $index = $this->bestPunchIndexForSlot($normalizedLogs, $used, $slot['schedule'], $slot['window'], $slot['prefer']);
            if ($index === null) {
                continue;
            }

            $row[$field] = $normalizedLogs[$index];
            $used[$index] = true;
        }

        if ($row['pmin'] !== null && $row['pmout'] === null) {
            $pmInMinute = $this->minutesOfDay($row['pmin']);
            $pmOutFloor = max($pmInMinute, $this->minutesOfDay($schedule['pm_out']) - 120);

            foreach ($normalizedLogs as $index => $time) {
                if (isset($used[$index])) {
                    continue;
                }

                $minute = $this->minutesOfDay($time);
                if ($minute >= $pmOutFloor && $minute > $pmInMinute) {
                    $row['pmout'] = $time;
                    $used[$index] = true;
                }
            }
        }

        return $row;
    }

    private function classifyRestDayPunches(array $logs): array
    {
        $row = ['amin' => null, 'amout' => null, 'pmin' => null, 'pmout' => null];
        // 12:00/12:01 is normally an AM departure; use 12:30 as the
        // schedule-independent boundary when a rest day has no AM/PM slots.
        $morning = array_values(array_filter($logs, fn (string $time): bool => $this->minutesOfDay($time) < 750));
        $afternoon = array_values(array_filter($logs, fn (string $time): bool => $this->minutesOfDay($time) >= 750));

        if (count($logs) >= 4) {
            [$row['amin'], $row['amout'], $row['pmin'], $row['pmout']] = array_slice($logs, 0, 4);

            return $row;
        }

        if (count($morning) >= 2) {
            $row['amin'] = $morning[0];
            $row['amout'] = $morning[count($morning) - 1];
        } elseif (count($morning) === 1) {
            $row['amin'] = $morning[0];
        }

        if (count($afternoon) >= 2) {
            $row['pmin'] = $afternoon[0];
            $row['pmout'] = $afternoon[count($afternoon) - 1];
        } elseif (count($afternoon) === 1) {
            $row['pmout'] = $afternoon[0];
        }

        // A two-punch shift spanning noon is a continuous IN/OUT pair.
        if (count($logs) === 2 && count($morning) === 1 && count($afternoon) === 1) {
            $row = ['amin' => $logs[0], 'amout' => null, 'pmin' => null, 'pmout' => $logs[1]];
        }

        return $row;
    }

    private function classifyPunchesByType(Collection $logs, array $schedule): ?array
    {
        $inLogs = $logs
            ->filter(fn ($log) => ($log['type'] ?? null) === 'in')
            ->pluck('time')
            ->values()
            ->all();
        $outLogs = $logs
            ->filter(fn ($log) => ($log['type'] ?? null) === 'out')
            ->pluck('time')
            ->values()
            ->all();

        if ($inLogs === [] && $outLogs === []) {
            return null;
        }

        $row = [
            'amin' => null,
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
        ];

        // Do not rely on "first two INs / first two OUTs". Devices can emit
        // an OUT and an IN at the same minute, and noisy logs can contain more
        // than four punches. Match each type to the closest scheduled slot.
        $usedIn = [];
        $usedOut = [];

        $row['amin'] = $this->takeBestTypedPunch(
            $inLogs,
            $usedIn,
            $schedule['am_in'],
            $this->slotWindow($schedule['am_in'], 180, 180),
            'earliest'
        );
        $row['pmin'] = $this->takeBestTypedPunch(
            $inLogs,
            $usedIn,
            $schedule['pm_in'],
            $this->slotWindow($schedule['pm_in'], 90, 180),
            'earliest'
        );
        $row['amout'] = $this->takeBestTypedPunch(
            $outLogs,
            $usedOut,
            $schedule['am_out'],
            $this->slotWindow($schedule['am_out'], 180, 90),
            'latest'
        );
        $row['pmout'] = $this->takeBestTypedPunch(
            $outLogs,
            $usedOut,
            $schedule['pm_out'],
            $this->slotWindow($schedule['pm_out'], 180, 300),
            'latest'
        );

        // For a normal daytime schedule, the final OUT after PM IN is the
        // employee's actual departure. Do not discard a later biometric OUT
        // merely because an earlier OUT is closer to the scheduled end time.
        // Processed OT is separated from regular time later by
        // normalizeRegularAndOtPunches().
        if (! ($schedule['is_overnight'] ?? false) && $row['pmin'] !== null) {
            $pmInMinute = $this->minutesOfDay($row['pmin']);
            $finalOut = collect($outLogs)
                ->filter(fn (string $time): bool => $this->minutesOfDay($time) > $pmInMinute)
                ->sortBy(fn (string $time): int => $this->minutesOfDay($time))
                ->last();

            if ($finalOut !== null) {
                $row['pmout'] = $finalOut;
            }
        }

        return $row;
    }

    private function takeBestTypedPunch(
        array $times,
        array &$used,
        ?string $scheduleTime,
        array $window,
        string $prefer
    ): ?string {
        if ($this->minutesOfDay($scheduleTime) <= 0) {
            return null;
        }

        $index = $this->bestPunchIndexForSlot($times, $used, $scheduleTime, $window, $prefer);
        if ($index === null) {
            return null;
        }

        $used[$index] = true;

        return $times[$index];
    }

    private function shouldSingleOutBeAmOut(string $out, array $schedule): bool
    {
        $outMinute = $this->minutesOfDay($out);
        $amOutMinute = $this->minutesOfDay($schedule['am_out']);
        $pmInMinute = $this->minutesOfDay($schedule['pm_in']);

        if ($pmInMinute <= 0) {
            return $outMinute <= ($amOutMinute + 90);
        }

        $lunchOutLimit = min($pmInMinute, $amOutMinute + 90);

        return $outMinute <= $lunchOutLimit;
    }

    private function shouldSingleOutBePmIn(string $out, array $schedule): bool
    {
        $outMinute = $this->minutesOfDay($out);
        $pmInMinute = $this->minutesOfDay($schedule['pm_in']);

        if ($pmInMinute <= 0) {
            return false;
        }

        return $outMinute >= ($pmInMinute - 30)
            && $outMinute <= ($pmInMinute + 120);
    }

    private function isSparseFullDayLunchOut(array $logs, array $schedule): bool
    {
        if (count($logs) !== 3) {
            return false;
        }

        $first = $this->minutesOfDay($logs[0]);
        $middle = $this->minutesOfDay($logs[1]);
        $last = $this->minutesOfDay($logs[2]);
        $amIn = $this->minutesOfDay($schedule['am_in']);
        $pmIn = $this->minutesOfDay($schedule['pm_in']);
        $pmOut = $this->minutesOfDay($schedule['pm_out']);

        return abs($first - $amIn) <= 180
            && $middle <= ($pmIn + 30)
            && $last >= ($pmOut - 120);
    }

    private function bestPunchIndexForSlot(array $logs, array $used, ?string $scheduleTime, array $window, string $prefer): ?int
    {
        $scheduleMinute = $this->minutesOfDay($scheduleTime);
        $bestIndex = null;
        $bestScore = null;

        foreach ($logs as $index => $time) {
            if (isset($used[$index])) {
                continue;
            }

            $minute = $this->minutesOfDay($time);
            if ($minute < $window[0] || $minute > $window[1]) {
                continue;
            }

            $score = abs($minute - $scheduleMinute);
            if ($bestScore === null || $score < $bestScore) {
                $bestScore = $score;
                $bestIndex = $index;
                continue;
            }

            if ($score === $bestScore && $bestIndex !== null) {
                if ($prefer === 'latest' && $minute > $this->minutesOfDay($logs[$bestIndex])) {
                    $bestIndex = $index;
                }

                if ($prefer === 'earliest' && $minute < $this->minutesOfDay($logs[$bestIndex])) {
                    $bestIndex = $index;
>>>>>>> 118214743094a01443f4431d5a873cab1be60b46
                }
            }
        }

        return $bestIndex;
    }

    private function slotWindow(?string $time, int $beforeMinutes, int $afterMinutes): array
    {
        $minute = $this->minutesOfDay($time);

        return [
            max(0, $minute - $beforeMinutes),
            min(1439, $minute + $afterMinutes),
        ];
    }

    private function minutesOfDay(?string $time): int
    {
        $time = $this->normalizeNullableTime($time);
        if ($time === null) {
            return 0;
        }

        return ((int) substr($time, 0, 2) * 60) + (int) substr($time, 3, 2);
    }

    private function normalizePunchType($value): ?string
    {
        $value = strtoupper(trim((string) $value));

        return match ($value) {
            '1', 'I', 'IN' => 'in',
            '0', 'O', 'OUT' => 'out',
            default => null,
        };
    }

    private function persistRegularRow(string $dtrid, string $date, array $row): void
    {

        $dtr = DtrRec::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
<<<<<<< HEAD
        $dtr->amin = $row['amin']?->dtime ?: '0';
        $dtr->amout = $row['amout']?->dtime ?: '0';
        $dtr->pmin = $row['pmin']?->dtime ?: '0';
        $dtr->pmout = $row['pmout']?->dtime ?: '0';
        $dtr->otin = null;
        $dtr->otout = null;
=======
        $dtr->amin = $row['amin'];
        $dtr->amout = $row['amout'];
        $dtr->pmin = $row['pmin'];
        $dtr->pmout = $row['pmout'];
        $dtr->otin = $row['otin'] ?? null;
        $dtr->otout = $row['otout'] ?? null;
>>>>>>> 1875a5428b19e9225816014b4ef8f67f5b45d3e5
        $dtr->olev = 0;
        $dtr->cntprob = 1;
        $dtr->otdtr = 0;
        $dtr->save();
    //dd($dtr);
        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
<<<<<<< HEAD
        $print->amin = $row['amin']?->dtime ?: '0';
        $print->amout = $row['amout']?->dtime ?: '0';
        $print->pmin = $row['pmin']?->dtime ?: '0';
        $print->pmout = $row['pmout']?->dtime ?: '0';
        $print->otin = '0';
        $print->otout = '0';
=======
        $print->amin = $row['amin'] ?: '0';
        $print->amout = $row['amout'] ?: '0';
        $print->pmin = $row['pmin'] ?: '0';
        $print->pmout = $row['pmout'] ?: '0';
        $print->otin = $row['otin'] ?? '0';
        $print->otout = $row['otout'] ?? '0';
>>>>>>> 1875a5428b19e9225816014b4ef8f67f5b45d3e5
        $print->olev = 0;
        $print->cntprob = 1;
        $print->save();
        //dd($dtr);
    }

    private function resolveCurrentDtrRow(string $dtrid, string $date): ?DtrRec
    {
        return DtrRec::query()
            ->where('emid', $dtrid)
            ->where('dtrdate', $date)
            ->first();
    }

    private function buildEvalPayload(
        EmployeeModel $employee,
        string $date,
        ?DtrRec $row,
        array $schedule,
        ?int $specialType,
        ?string $specialDurationType = null,
        ?string $officialBusinessHalf = null,
        float $unpaidLeaveDays = 0.0
    ): array
    {
        $dayCode = date('D', strtotime($date));

        if ($specialType === 2) {
            if (in_array($specialDurationType, ['first_half', 'second_half'], true)) {
                return $this->buildHalfLeaveEvalPayload(
                    $employee,
                    $date,
                    $row,
                    $schedule,
                    $specialDurationType,
                    $unpaidLeaveDays,
                );
            }

            $unpaidMinutes = (int) round(min(1.0, max(0.0, $unpaidLeaveDays)) * 480);
            $unpaidAm = min(240, $unpaidMinutes);
            $unpaidPm = min(240, max(0, $unpaidMinutes - $unpaidAm));

            return [
                'nlateam' => 0,
                'nlateoutam' => $unpaidAm,
                'nlatepm' => 0,
                'nlateoutpm' => $unpaidPm,
                'otime' => 0,
                'nday' => $dayCode,
            ];
        }

        if ($specialType === 1 && in_array($officialBusinessHalf, ['am', 'pm'], true)) {
            return $this->buildPartialOfficialBusinessEvalPayload(
                $employee,
                $date,
                $row,
                $schedule,
                $officialBusinessHalf,
            );
        }

        $holiday = $this->isHolidayPayEligible($employee) && $this->isHoliday($date, (int) ($employee->branch ?? 0));

        // A holiday changes the pay classification, but it does not erase an
        // early departure when the employee actually worked. Continue through
        // the normal schedule comparison so worked holiday rows still report
        // late/undertime. Empty and incomplete halves remain penalty-free by
        // the attendance-pair rules below.

        if ($schedule['is_rest_day'] ?? false) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, false),
                'nday' => $dayCode,
            ];
        }

        // A completely absent half-day must not be reported as both late and
        // undertime. For example, a PM-only attendance has no AM punches, so
        // the AM side is an absence/missing half-day, not a 2-hour late and a
        // 2-hour undertime penalty. Keep the existing missing-punch treatment
        // for a half that has only one punch.
        $amInTime = $this->normalizeNullableTime($row?->amin ?? null);
        $amOutTime = $this->normalizeNullableTime($row?->amout ?? null);
        $pmInTime = $this->normalizeNullableTime($row?->pmin ?? null);
        $pmOutTime = $this->normalizeNullableTime($row?->pmout ?? null);

        $amHasCompletePair = $amInTime !== null && $amOutTime !== null;
        $pmHasCompletePair = $pmInTime !== null && $pmOutTime !== null;

        // The print format represents a single biometric punch as a half-day
        // record. There is no missing arrival/departure pair to penalize in
        // that case; otherwise one punch becomes a false late + undertime
        // combination (for example, 07:56 on Aug 12 became 2h + 6h).
        if ($this->isSinglePunchHalfDayRow($row)) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, false),
                'nday' => $dayCode,
            ];
        }

        // A half-day is represented by an incomplete AM or PM pair. That
        // half is already valued as 0.5 day, so neither its missing punch nor
        // its remaining punch should create a late/undertime penalty. Only a
        // complete half-day pair is evaluated for late and undertime.
        $amIn = $amHasCompletePair ? $this->lateFromIn($amInTime, $schedule['am_in']) : 0;
        $amOut = $amHasCompletePair ? $this->lateFromOut($amOutTime, $schedule['am_out']) : 0;
        $pmIn = $pmHasCompletePair ? $this->lateFromIn($pmInTime, $schedule['pm_in']) : 0;
        $pmOut = $pmHasCompletePair ? $this->lateFromOut($pmOutTime, $schedule['pm_out']) : 0;

        if ($this->isContinuousSingleInOutRow($row)) {
            $amOut = 0;
            $pmIn = 0;
            // The two-punch continuous row is printed with Half Day markers
            // for the missing AM OUT and PM IN. Do not turn the PM OUT into
            // undertime while that row is being treated as half-day data.
            $pmOut = 0;
        }

        if ($pmOut === 240 && $row && $this->approvedOtCoversMissingPmOut($employee, $date, $row)) {
            $pmOut = 0;
        }

        if ($amIn === 240 && $amOut === 240) {
            $amIn = 120;
            $amOut = 120;
        }

        if ($pmIn === 240 && $pmOut === 240) {
            $pmIn = 120;
            $pmOut = 120;
        }

        if (($amIn + $amOut + $pmIn + $pmOut) > 480) {
            $amIn = 120;
            $amOut = 120;
            $pmIn = 120;
            $pmOut = 120;
        }

        return [
            'nlateam' => $amIn,
            'nlateoutam' => $amOut,
            'nlatepm' => $pmIn,
            'nlateoutpm' => $pmOut,
            'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, $holiday),
            'nday' => $dayCode,
        ];
    }

    private function buildPartialOfficialBusinessEvalPayload(
        EmployeeModel $employee,
        string $date,
        ?DtrRec $row,
        array $schedule,
        string $officialBusinessHalf
    ): array {
        if (($schedule['is_rest_day'] ?? false) || !$row) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => 0,
                'nday' => date('D', strtotime($date)),
            ];
        }

        $amIn = $this->normalizeNullableTime($row->amin ?? null);
        $amOut = $this->normalizeNullableTime($row->amout ?? null);
        $pmIn = $this->normalizeNullableTime($row->pmin ?? null);
        $pmOut = $this->normalizeNullableTime($row->pmout ?? null);
        $amComplete = $amIn !== null && $amOut !== null;
        $pmComplete = $pmIn !== null && $pmOut !== null;
        $otherHalfAbsent = $officialBusinessHalf === 'am'
            ? ! $this->isActualPunch($pmIn) && ! $this->isActualPunch($pmOut)
            : ! $this->isActualPunch($amIn) && ! $this->isActualPunch($amOut);
        $absenceUndertime = $otherHalfAbsent ? 240 : 0;

        // OB covers one half. Evaluate punches on the other half; if the
        // employee is absent for that whole half, record its four hours as UT.
        // Never assess late or undertime against the OB-covered half.
        return [
            'nlateam' => $officialBusinessHalf === 'pm' && $amComplete
                ? $this->lateFromIn($amIn, $schedule['am_in']) : 0,
            'nlateoutam' => $officialBusinessHalf === 'pm'
                ? ($amComplete ? $this->lateFromOut($amOut, $schedule['am_out']) : $absenceUndertime)
                : 0,
            'nlatepm' => $officialBusinessHalf === 'am' && $pmComplete
                ? $this->lateFromIn($pmIn, $schedule['pm_in']) : 0,
            'nlateoutpm' => $officialBusinessHalf === 'am'
                ? ($pmComplete ? $this->lateFromOut($pmOut, $schedule['pm_out']) : $absenceUndertime)
                : 0,
            'otime' => 0,
            'nday' => date('D', strtotime($date)),
        ];
    }

    private function buildHalfLeaveEvalPayload(
        EmployeeModel $employee,
        string $date,
        ?DtrRec $row,
        array $schedule,
        string $durationType,
        float $unpaidLeaveDays = 0.0
    ): array
    {
        if (($schedule['is_rest_day'] ?? false) || ! $row) {
            return ['nlateam' => 0, 'nlateoutam' => 0, 'nlatepm' => 0, 'nlateoutpm' => 0, 'otime' => 0, 'nday' => date('D', strtotime($date))];
        }

        $amIn = $this->normalizeNullableTime($row->amin ?? null);
        $amOut = $this->normalizeNullableTime($row->amout ?? null);
        $pmIn = $this->normalizeNullableTime($row->pmin ?? null);
        $pmOut = $this->normalizeNullableTime($row->pmout ?? null);
        $amComplete = $amIn !== null && $amOut !== null;
        $pmComplete = $pmIn !== null && $pmOut !== null;

        $isUnpaidLeave = $unpaidLeaveDays > 0;
        $leaveUndertime = (int) round(min(0.5, max(0.0, $unpaidLeaveDays)) * 480);
        $otherHalfAbsent = $durationType === 'first_half'
            ? ! $this->isActualPunch($pmIn) && ! $this->isActualPunch($pmOut)
            : ! $this->isActualPunch($amIn) && ! $this->isActualPunch($amOut);
        $absenceUndertime = $isUnpaidLeave && $otherHalfAbsent ? 240 : 0;

        return [
            'nlateam' => $durationType === 'second_half' && $amComplete ? $this->lateFromIn($amIn, $schedule['am_in']) : 0,
            'nlateoutam' => $durationType === 'second_half'
                ? ($amComplete ? $this->lateFromOut($amOut, $schedule['am_out']) : $absenceUndertime)
                : $leaveUndertime,
            'nlatepm' => $durationType === 'first_half' && $pmComplete ? $this->lateFromIn($pmIn, $schedule['pm_in']) : 0,
            'nlateoutpm' => $durationType === 'first_half'
                ? ($pmComplete ? $this->lateFromOut($pmOut, $schedule['pm_out']) : $absenceUndertime)
                : $leaveUndertime,
            'otime' => 0,
            'nday' => date('D', strtotime($date)),
        ];
    }

    private function persistEvalRow(string $dtrid, string $date, array $payload): void
    {
        EvalTime::query()->updateOrCreate(
            [
                'emdtrid' => $dtrid,
                'ddate' => $date,
            ],
            $payload
        );
    }

    /**
     * Remove stale late/undertime values when their source DTR no longer exists.
     * An independently evaluated OT amount is preserved, but can never carry a
     * full-day missing-punch penalty without a final attendance row.
     */
    private function clearOrphanedEvaluationDate(string $dtrid, string $date, ?DtrRec $emptyDtrRow = null): void
    {
        $emptyDtrRow?->delete();

        DtrRecPrint::query()
            ->where('emid', $dtrid)
            ->where('dtrdate', $date)
            ->delete();

        $evaluation = EvalTime::query()
            ->where('emdtrid', $dtrid)
            ->where('ddate', $date)
            ->first();

        if (! $evaluation) {
            return;
        }

        if ((int) ($evaluation->otime ?? 0) > 0) {
            $evaluation->fill([
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'nday' => date('D', strtotime($date)),
            ])->save();

            return;
        }

        $evaluation->delete();
    }

    private function rowHasAnyTime(DtrRec $row): bool
    {
        return $this->normalizeNullableTime($row->amin) !== null
            || $this->normalizeNullableTime($row->amout) !== null
            || $this->normalizeNullableTime($row->pmin) !== null
            || $this->normalizeNullableTime($row->pmout) !== null;
    }

    private function isHoliday(string $date, int $branchId): bool
    {
        if (!Schema::hasTable('holiday')) {
            return false;
        }

        return DB::table('holiday')
            ->where('ddate', $date)
            ->whereIn('branchhol', array_values(array_unique([0, $branchId])))
            ->exists();
    }

    private function isHolidayPayEligible(EmployeeModel $employee): bool
    {
        return (string) ($employee->work_category ?? 'office') !== 'non_office';
    }

    private function computeApprovedOtMinutes(EmployeeModel $employee, string $date, ?DtrRec $row, bool $holiday): int
    {
        // Approval alone does not make OT payroll/print-ready. HR must first
        // create the processed OT record; Final DTR may then override its time.
        if (! $this->hasProcessedOtRecord($employee, $date)) {
            return 0;
        }

        $finalDtrOtMinutes = $this->finalDtrOtMinutes($row);
        if ($finalDtrOtMinutes !== null) {
            return $finalDtrOtMinutes;
        }

        $approvedWindows = $this->approvedOtWindowsForDate($employee, $date);
        if ($approvedWindows === []) {
            return 0;
        }

        $total = 0;
        foreach ($approvedWindows as $window) {
            $windowTotal = 0;

            if (
                $row
                && $this->normalizeNullableTime($row->otin ?? null) !== null
                && $this->normalizeNullableTime($row->otout ?? null) !== null
            ) {
                [$payableStart, $payableEnd] = $window;
                $windowTotal += $this->overlapMinutes($row->otin, $row->otout, $payableStart, $payableEnd);
            } elseif ($row) {
                [$payableStart, $payableEnd] = $window;
                $windowTotal += $this->overlapMinutes($row->amin, $row->amout, $payableStart, $payableEnd);
                $windowTotal += $this->overlapMinutes($row->pmin, $row->pmout, $payableStart, $payableEnd);

                if ($windowTotal === 0 && $this->canUseApprovedOtWindowWithoutOut($row, $payableStart)) {
                    $windowTotal = $this->windowMinutes($payableStart, $payableEnd);
                }
            }

            if ($windowTotal > 0) {
                $total += $windowTotal;
            }
        }

        return max(0, (int) $total);
    }

    private function hasProcessedOtRecord(EmployeeModel $employee, string $date): bool
    {
        if (! Schema::hasTable('ovtimerec')) {
            return false;
        }

        return Ovtimerec::query()
            ->where('dtremid', $employee->dtrid)
            ->whereDate('ddate', $date)
            ->exists();
    }

    /**
     * A complete OT pair in the final DTR is an HR adjustment and therefore
     * owns the payable duration. Generated rows still use approved windows.
     */
    private function finalDtrOtMinutes(?DtrRec $row): ?int
    {
        if (! $row) {
            return null;
        }

        $start = $this->normalizeNullableTime($row->otin ?? null);
        $end = $this->normalizeNullableTime($row->otout ?? null);
        if ($start === null || $end === null) {
            return null;
        }

        return $this->windowMinutes($start, $end);
    }

    private function canUseApprovedOtWindowWithoutOut(DtrRec $row, string $payableStart): bool
    {
        $pmOut = $this->normalizeNullableTime($row->pmout);
        if ($pmOut !== null) {
            return false;
        }

        $pmIn = $this->normalizeNullableTime($row->pmin);
        if ($pmIn !== null && $this->timeDiffMinutes($pmIn, $payableStart) >= 0) {
            return true;
        }

        $amIn = $this->normalizeNullableTime($row->amin);
        return $amIn !== null && $this->timeDiffMinutes($amIn, $payableStart) >= 0;
    }

    private function approvedOtCoversMissingPmOut(EmployeeModel $employee, string $date, DtrRec $row): bool
    {
        foreach ($this->approvedOtWindowsForDate($employee, $date) as $window) {
            if ($this->canUseApprovedOtWindowWithoutOut($row, $window[0])) {
                return true;
            }
        }

        return false;
    }

    private function approvedOtWindowsForDate(EmployeeModel $employee, string $date): array
    {
        $windows = [];

        $records = Ovtimerec::query()
            ->with('overtimeRequest')
            ->where('dtremid', $employee->dtrid)
            ->where('ddate', $date)
            ->orderBy('id')
            ->get();

        $processedRequestIds = [];
        foreach ($records as $record) {
            if (! empty($record->otreq)) {
                $processedRequestIds[] = (int) $record->otreq;
            }

            $window = $this->approvedPayableWindow($record, $date) ?: $this->approvedRecordWindow($record);
            if ($window !== null) {
                $windows[] = $window;
            }
        }

        $requests = Ovtimereq::query()
            ->with('segments')
            ->where('emdtrid', $employee->dtrid)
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
                    })
                    ->orWhereHas('segments', function ($segmentQuery) use ($date) {
                        $segmentQuery->whereDate('ot_start_at', '<=', $date)
                            ->whereDate('ot_end_at', '>=', $date);
                    });
            })
            ->when($processedRequestIds !== [], fn ($query) => $query->whereNotIn('id', $processedRequestIds))
            ->orderBy('id')
            ->get();

        foreach ($requests as $request) {
            foreach ($this->approvedRequestWindows($request, $date) as $window) {
                $windows[] = $window;
            }
        }

        return $this->overtimeRegularScheduleService->timeWindowsOutsideRegularSchedule($employee, $date, $windows);
    }

    private function approvedPayableWindow(Ovtimerec $approval, string $date): ?array
    {
        $request = $approval->overtimeRequest;
        if (! $request || empty($request->approved_payable_start_at) || empty($request->approved_payable_end_at)) {
            return null;
        }

        $startDate = date('Y-m-d', strtotime((string) $request->approved_payable_start_at));
        $endDate = date('Y-m-d', strtotime((string) $request->approved_payable_end_at));
        if ($startDate !== $date) {
            return null;
        }

        return [
            date('H:i:s', strtotime((string) $request->approved_payable_start_at)),
            date('H:i:s', strtotime((string) $request->approved_payable_end_at)),
        ];
    }

    private function isContinuousSingleInOutRow(?DtrRec $row): bool
    {
        if (! $row) {
            return false;
        }

        return ! empty($this->normalizeNullableTime($row->amin ?? null))
            && empty($this->normalizeNullableTime($row->amout ?? null))
            && empty($this->normalizeNullableTime($row->pmin ?? null))
            && ! empty($this->normalizeNullableTime($row->pmout ?? null));
    }

    private function isSinglePunchHalfDayRow(?DtrRec $row): bool
    {
        if (! $row) {
            return false;
        }

        $punches = [
            $this->normalizeNullableTime($row->amin ?? null),
            $this->normalizeNullableTime($row->amout ?? null),
            $this->normalizeNullableTime($row->pmin ?? null),
            $this->normalizeNullableTime($row->pmout ?? null),
        ];

        return count(array_filter($punches, static fn (?string $punch): bool => $punch !== null)) === 1;
    }

    private function approvedRecordWindow(Ovtimerec $approval): ?array
    {
        $start = $this->normalizeNullableTime($approval->inpm ?? null) ?: $this->normalizeNullableTime($approval->inam ?? null);
        $end = $this->normalizeNullableTime($approval->outpm ?? null) ?: $this->normalizeNullableTime($approval->outam ?? null);

        if ($start === null || $end === null) {
            return null;
        }

        return [$start, $end];
    }

    private function approvedRequestWindow(Ovtimereq $request, string $date): ?array
    {
        $useHrAdjustedWindow = (string) ($request->hrrec ?? '0') === '1'
            && $request->approved_payable_start_at
            && $request->approved_payable_end_at;
        $start = $useHrAdjustedWindow ? $request->approved_payable_start_at : $request->ot_start_at;
        $end = $useHrAdjustedWindow ? $request->approved_payable_end_at : $request->ot_end_at;
        if (empty($start) || empty($end)) {
            return null;
        }

        $startDate = date('Y-m-d', strtotime((string) $start));
        $endDate = date('Y-m-d', strtotime((string) $end));
        if ($startDate !== $date) {
            return null;
        }

        return [
            date('H:i:s', strtotime((string) $start)),
            date('H:i:s', strtotime((string) $end)),
        ];
    }

    private function approvedRequestWindows(Ovtimereq $request, string $date): array
    {
        $useHrAdjustedWindow = (string) ($request->hrrec ?? '0') === '1'
            && $request->approved_payable_start_at
            && $request->approved_payable_end_at;

        if ($useHrAdjustedWindow) {
            $window = $this->approvedRequestWindow($request, $date);

            return $window ? [$window] : [];
        }

        if ($request->relationLoaded('segments') && $request->segments->isNotEmpty()) {
            return $request->segments
                ->map(function ($segment) use ($date) {
                    if (empty($segment->ot_start_at) || empty($segment->ot_end_at)) {
                        return null;
                    }

                    if ($segment->ot_start_at->format('Y-m-d') !== $date) {
                        return null;
                    }

                    return [
                        $segment->ot_start_at->format('H:i:s'),
                        $segment->ot_end_at->format('H:i:s'),
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        $window = $this->approvedRequestWindow($request, $date);

        return $window ? [$window] : [];
    }

    private function overlapMinutes($actualStart, $actualEnd, $windowStart, $windowEnd): int
    {
        $actualStart = $this->normalizeNullableTime($actualStart);
        $actualEnd = $this->normalizeNullableTime($actualEnd);
        $windowStart = $this->normalizeNullableTime($windowStart);
        $windowEnd = $this->normalizeNullableTime($windowEnd);

        if ($actualStart === null || $actualEnd === null || $windowStart === null || $windowEnd === null) {
            return 0;
        }

        $actualStartTs = strtotime($actualStart);
        $actualEndTs = strtotime($actualEnd);
        $windowStartTs = strtotime($windowStart);
        $windowEndTs = strtotime($windowEnd);

        if ($actualStartTs === false || $actualEndTs === false || $windowStartTs === false || $windowEndTs === false) {
            return 0;
        }

        if ($actualEndTs <= $actualStartTs) {
            $actualEndTs = strtotime('+1 day', $actualEndTs);
        }

        if ($windowEndTs <= $windowStartTs) {
            $windowEndTs = strtotime('+1 day', $windowEndTs);
        }

        $start = max($actualStartTs, $windowStartTs);
        $end = min($actualEndTs, $windowEndTs);

        if ($end <= $start) {
            return 0;
        }

        return (int) floor(($end - $start) / 60);
    }

    private function windowMinutes(string $start, string $end): int
    {
        $start = $this->normalizeNullableTime($start);
        $end = $this->normalizeNullableTime($end);

        if ($start === null || $end === null) {
            return 0;
        }

        $startTs = strtotime($start);
        $endTs = strtotime($end);

        if ($startTs === false || $endTs === false) {
            return 0;
        }

        if ($endTs <= $startTs) {
            $endTs = strtotime('+1 day', $endTs);
        }

        return max(0, (int) floor(($endTs - $startTs) / 60));
    }

    private function lateFromIn($actual, string $official): int
    {
        $official = $this->normalizeNullableTime($official);
        if ($official === null) {
            return 0;
        }

        $actual = $this->normalizeNullableTime($actual);
        if ($actual === null) {
            return 240;
        }

        $actualTs = strtotime($actual);
        $officialTs = strtotime($official);
        if ($actualTs === false || $officialTs === false || $actualTs <= $officialTs) {
            return 0;
        }

        $rawLateMinutes = (int) floor(($actualTs - $officialTs) / 60);
        $grace = $this->lateGraceMinutes();

        if ($this->lateGracePerPunch()) {
            return max(0, $rawLateMinutes - $grace);
        }

        $remainingGrace = max(0, $grace - $this->lateGraceUsedMinutes);
        $this->lateGraceUsedMinutes += min($rawLateMinutes, $remainingGrace);

        return max(0, $rawLateMinutes - $remainingGrace);
    }

    private function lateFromOut($actual, string $official): int
    {
        $official = $this->normalizeNullableTime($official);
        if ($official === null) {
            return 0;
        }

        $actual = $this->normalizeNullableTime($actual);
        if ($actual === null) {
            return 240;
        }

        $actualTs = strtotime($actual);
        $officialTs = strtotime($official);
        if ($actualTs === false || $officialTs === false || $actualTs >= $officialTs) {
            return 0;
        }

        $diff = (int) floor(($officialTs - $actualTs) / 60);

        $grace = $this->undertimeGraceMinutes();
        if ($this->undertimeGracePerPunch()) {
            return $diff > $grace ? $diff : 0;
        }

        // In shared mode, consume one allowance across the selected period.
        // Once the allowance is exhausted, retain the full early-departure
        // duration rather than charging only the excess over the allowance.
        $remainingGrace = max(0, $grace - $this->undertimeGraceUsedMinutes);
        $this->undertimeGraceUsedMinutes += min($diff, $remainingGrace);

        return $diff > $remainingGrace ? $diff : 0;
    }

    private function scheduleWindows(array $schedule): array
    {
        $special = in_array(($schedule['source'] ?? 'weekly'), ['special', 'monthly'], true);

        return [
            'am_in' => [
                strtotime('-120 minutes', strtotime($schedule['am_in'])),
                strtotime('+160 minutes', strtotime($schedule['am_in'])),
            ],
            'am_out' => [
                strtotime('-120 minutes', strtotime($schedule['am_out'])),
                strtotime($special ? '+29 minutes' : '+30 minutes', strtotime($schedule['am_out'])),
            ],
            'pm_in' => [
                strtotime($special ? '-30 minutes' : '-29 minutes', strtotime($schedule['pm_in'])),
                strtotime('+120 minutes', strtotime($schedule['pm_in'])),
            ],
            'pm_out' => [
                strtotime('-120 minutes', strtotime($schedule['pm_out'])),
                strtotime('+300 minutes', strtotime($schedule['pm_out'])),
            ],
        ];
    }

    private function lateGraceMinutes(): int
    {
        if ($this->lateGraceMinutes !== null) {
            return $this->lateGraceMinutes;
        }

        if (! Schema::hasTable('attendance_settings')) {
            return $this->lateGraceMinutes = 0;
        }

        return $this->lateGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_late_grace_minutes', 0)));
    }

    private function lateGracePerPunch(): bool
    {
        if ($this->lateGracePerPunch !== null) {
            return $this->lateGracePerPunch;
        }

        try {
            if (! Schema::hasTable('attendance_settings')) {
                return $this->lateGracePerPunch = true;
            }

            return $this->lateGracePerPunch = AttendanceSetting::getInt('dtr_late_grace_per_punch', 1) === 1;
        } catch (\Throwable) {
            return $this->lateGracePerPunch = true;
        }
    }

    private function undertimeGraceMinutes(): int
    {
        if ($this->undertimeGraceMinutes !== null) {
            return $this->undertimeGraceMinutes;
        }

        try {
            if (! Schema::hasTable('attendance_settings')) {
                return $this->undertimeGraceMinutes = 0;
            }

            return $this->undertimeGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0)));
        } catch (\Throwable) {
            // Keep the evaluator usable in contexts without a configured DB
            // connection (for example isolated unit tests).
            return $this->undertimeGraceMinutes = 0;
        }
    }

    private function undertimeGracePerPunch(): bool
    {
        if ($this->undertimeGracePerPunch !== null) {
            return $this->undertimeGracePerPunch;
        }

        try {
            if (! Schema::hasTable('attendance_settings')) {
                return $this->undertimeGracePerPunch = true;
            }

            return $this->undertimeGracePerPunch = AttendanceSetting::getInt('dtr_undertime_grace_per_punch', 1) === 1;
        } catch (\Throwable) {
            return $this->undertimeGracePerPunch = true;
        }
    }

    private function betweenWindow(int $value, array $window): bool
    {
        return $value >= $window[0] && $value <= $window[1];
    }

    private function dateRange(string $from, string $to): array
    {
        $dates = [];
        $cursor = strtotime($from);
        $end = strtotime($to);

        while ($cursor <= $end) {
            $dates[] = date('Y-m-d', $cursor);
            $cursor = strtotime('+1 day', $cursor);
        }

        return $dates;
    }

    private function normalizeTime($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return $value;
        }

        return date('H:i:s', $ts);
    }

    private function isActualPunch(mixed $value): bool
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== ''
            && !in_array($normalized, ['0', '00:00', '00:00:00', 'OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'], true);
    }

    private function normalizeNullableTime($value): ?string
    {
        $normalized = $this->normalizeTime($value);
        return in_array($normalized, ['', '0', '00:00:00'], true) ? null : $normalized;
    }

    private function timeDiffMinutes($from, $to): int
    {
        $from = $this->normalizeNullableTime($from);
        $to = $this->normalizeNullableTime($to);

        if ($from === null || $to === null) {
            return 0;
        }

        return (int) floor((strtotime($to) - strtotime($from)) / 60);
    }
}
