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
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrEvaluationService
{
    private ?int $lateGraceMinutes = null;
    private ?bool $lateGracePerPunch = null;
    private int $lateGraceUsedMinutes = 0;
    private ?int $approverLateGraceMinutes = null;
    private ?bool $approverLateGracePerDay = null;
    private int $approverLateGraceUsedMinutes = 0;
    private bool $currentEmployeeIsApprover = false;
    private ?int $undertimeGraceMinutes = null;
    private ?bool $undertimeGracePerPunch = null;
    private int $undertimeGraceUsedMinutes = 0;
    private ?int $approverUndertimeGraceMinutes = null;
    private ?bool $approverUndertimeGracePerDay = null;
    private int $approverUndertimeGraceUsedMinutes = 0;

    public function __construct(
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService,
        private readonly EmployeeScheduleResolver $scheduleResolver,
        private readonly ?DepartmentApproverResolver $departmentApproverResolver = null
    ) {
    }

    public function evaluate(array $params): void
    {
        $employees = collect($params['employees'] ?? []);
        $from = (string) ($params['from'] ?? '');
        $to = (string) ($params['to'] ?? '');

        foreach ($employees as $employee) {
            $dtrid = (string) ($employee->dtrid ?? $employee->emid ?? $employee->id ?? '');
            if ($dtrid === '') {
                continue;
            }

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

        $this->currentEmployeeIsApprover = $this->isApproverEmployee($employee);

        // A shared late-grace allowance is scoped to this employee's selected
        // evaluation period (normally one payroll cutoff).
        $this->lateGraceUsedMinutes = 0;
        $this->undertimeGraceUsedMinutes = 0;
        $this->approverLateGraceUsedMinutes = 0;
        $this->approverUndertimeGraceUsedMinutes = 0;

        foreach ($this->dateRange($from, $to) as $date) {
            if ($this->approverLateGracePerDay()) {
                $this->approverLateGraceUsedMinutes = 0;
            }
            if ($this->approverUndertimeGracePerDay()) {
                $this->approverUndertimeGraceUsedMinutes = 0;
            }
            $schedule = $this->scheduleResolver->resolve($employee, $date);
            $special = $this->resolveApprovedSpecialRecord($dtrid, $date);

            if ($special !== null) {
                if ($this->isOfficialBusinessAttendance($special)) {
                    $existingRow = $this->resolveCurrentDtrRow($dtrid, $date);
                    $attendance = $this->officialBusinessAttendanceFromStoredRow($existingRow);
                    $this->persistOfficialBusinessAttendanceRow($dtrid, $date, $attendance);

                    $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
                    $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, null);
                    $this->persistEvalRow($dtrid, $date, $eval);
                } else {
                    $this->persistSpecialRow($dtrid, $date, $special);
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
                }
                continue;
            }

            $logs = $this->resolveMachineLogsForDate($employee, $date, $schedule);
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

            $rawRow = $this->buildRegularRowFromLogs($logs, $schedule);
            // An approved request is still pending until HR creates an OT
            // record. Keep the employee's actual PM OUT and suppress the OT
            // split while the request has not yet been processed.
            $approvedOtWindows = $this->hasProcessedOtRecord($employee, $date)
                ? $this->approvedOtWindowsForDate($employee, $date)
                : [];
            $row = $this->normalizeRegularAndOtPunches($rawRow, $approvedOtWindows);
            $this->persistRegularRow($dtrid, $date, $row);

            $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
            $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, null);
            $eval['otime'] = $this->computeApprovedOtMinutes(
                $employee,
                $date,
                $this->dtrRowFromArray($rawRow),
                false
            );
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

        $this->currentEmployeeIsApprover = $this->isApproverEmployee($employee);
        $this->approverLateGraceUsedMinutes = 0;
        $this->approverUndertimeGraceUsedMinutes = 0;
        $this->lateGraceUsedMinutes = 0;
        $this->undertimeGraceUsedMinutes = 0;

        $row = $this->resolveCurrentDtrRow($dtrid, $date);
        if (!$row) {
            return;
        }

        $schedule = $this->scheduleResolver->resolve($employee, $date);
        $special = $this->resolveApprovedSpecialRecord($dtrid, $date);
        if ($this->isOfficialBusinessAttendance($special)) {
            $attendance = $this->officialBusinessAttendanceFromStoredRow($row);
            $this->persistOfficialBusinessAttendanceRow($dtrid, $date, $attendance);
            $row = $this->resolveCurrentDtrRow($dtrid, $date);
        }
        $specialType = $special !== null && ! $this->isOfficialBusinessAttendance($special)
            ? (int) ($special['typerec'] ?? 0)
            : null;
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

    /**
     * Recalculate saved DTR evaluations in chronological order for a payroll
     * range. This preserves the stored punches while applying shared grace
     * allowances once across the range instead of restarting them per day.
     */
    public function reevaluateStoredRange(string $dtrid, string $from, ?string $to = null): void
    {
        if (!Schema::hasTable('dtrrec') || !Schema::hasTable('evaltime')) {
            throw new \RuntimeException('DTR evaluation tables not found.');
        }

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return;
        }

        $endDate = $to ?: DtrRec::query()
            ->where('emid', $dtrid)
            ->whereDate('dtrdate', '>=', $from)
            ->max('dtrdate');
        if (!$endDate || $endDate < $from) {
            return;
        }

        $this->currentEmployeeIsApprover = $this->isApproverEmployee($employee);
        $this->lateGraceUsedMinutes = 0;
        $this->undertimeGraceUsedMinutes = 0;
        $this->approverLateGraceUsedMinutes = 0;
        $this->approverUndertimeGraceUsedMinutes = 0;

        foreach ($this->dateRange($from, (string) $endDate) as $date) {
            if ($this->approverLateGracePerDay()) {
                $this->approverLateGraceUsedMinutes = 0;
            }
            if ($this->approverUndertimeGracePerDay()) {
                $this->approverUndertimeGraceUsedMinutes = 0;
            }

            $row = $this->resolveCurrentDtrRow($dtrid, $date);
            if (!$row) {
                continue;
            }

            $schedule = $this->scheduleResolver->resolve($employee, $date);
            $special = $this->resolveApprovedSpecialRecord($dtrid, $date);
            if ($this->isOfficialBusinessAttendance($special)) {
                $attendance = $this->officialBusinessAttendanceFromStoredRow($row);
                $this->persistOfficialBusinessAttendanceRow($dtrid, $date, $attendance);
                $row = $this->resolveCurrentDtrRow($dtrid, $date);
            }
            $payload = $this->buildEvalPayload(
                $employee,
                $date,
                $row,
                $schedule,
                $special !== null && ! $this->isOfficialBusinessAttendance($special)
                    ? (int) ($special['typerec'] ?? 0)
                    : null,
                $special['duration_type'] ?? null,
                $special['ob_half'] ?? null,
                (float) ($special['unpaid_leave_days'] ?? 0),
            );

            $this->persistEvalRow($dtrid, $date, $payload);
        }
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

        // OB schedules can legitimately start at midnight. Unlike raw DTR
        // punch columns, these nullable filing fields use NULL for an empty
        // slot, so 00:00:00 must remain a valid entered time here.
        $obAmIn = $this->normalizeOfficialBusinessTime($row->tinam ?? null);
        $obAmOut = $this->normalizeOfficialBusinessTime($row->toutam ?? null);
        $obPmIn = $this->normalizeOfficialBusinessTime($row->tinpm ?? null);
        $obPmOut = $this->normalizeOfficialBusinessTime($row->toutpm ?? null);

        $unpaidLeaveDays = (int) ($row->typerec ?? 0) === 2
            ? $this->approvedUnpaidLeaveDaysForDate($row, $date)
            : 0.0;

        return [
            'typerec' => (int) ($row->typerec ?? 0),
            'label' => !empty($row->travel_pass_id) ? 'TP' : null,
            'tinam' => $obAmIn,
            'toutam' => $obAmOut,
            'tinpm' => $obPmIn,
            'toutpm' => $obPmOut,
            'duration_type' => $row->duration_type ?? null,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'ob_half' => (int) ($row->typerec ?? 0) === 1
                ? $this->resolveOfficialBusinessHalf(
                    $obAmIn,
                    $obAmOut,
                    $obPmIn,
                    $obPmOut,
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

    private function isOfficialBusinessAttendance(?array $special): bool
    {
        return $special !== null
            && (int) ($special['typerec'] ?? 0) === 1
            && strtoupper((string) ($special['label'] ?? 'OB')) !== 'TP';
    }

    /**
     * Keep biometric punches in the saved DTR tables. The print view applies
     * approved OB labels separately so editable punch values remain times.
     */
    private function persistOfficialBusinessAttendanceRow(string $dtrid, string $date, array $attendance): void
    {
        $punches = [];
        foreach (['amin', 'amout', 'pmin', 'pmout'] as $field) {
            $value = $attendance[$field] ?? null;
            $punches[$field] = $this->isActualPunch($value)
                ? $this->normalizeNullableTime($value)
                : null;
        }

        $dtr = DtrRec::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        $dtr->amin = $punches['amin'];
        $dtr->amout = $punches['amout'];
        $dtr->pmin = $punches['pmin'];
        $dtr->pmout = $punches['pmout'];
        $dtr->save();

        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);

        $print->amin = $punches['amin'] ?? '0';
        $print->amout = $punches['amout'] ?? '0';
        $print->pmin = $punches['pmin'] ?? '0';
        $print->pmout = $punches['pmout'] ?? '0';
        $print->save();
    }

    private function officialBusinessAttendanceFromStoredRow(?DtrRec $row): array
    {
        $attendance = [];
        foreach (['amin', 'amout', 'pmin', 'pmout'] as $field) {
            $value = $row?->{$field} ?? null;
            $attendance[$field] = $this->isActualPunch($value)
                ? $this->normalizeNullableTime($value)
                : null;
        }

        return $attendance;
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
            ->get(['ddate', 'dtime', 'dtype'])
            ->map(function ($row) use ($date, $overnightEnd, $previousOvernightEnd) {
                $time = $this->normalizeNullableTime($row->dtime ?? null);
                $rowDate = date('Y-m-d', strtotime((string) ($row->ddate ?? $date)));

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

    private function buildRegularRowFromLogs(Collection $logs, array $schedule): array
    {
        return $this->classifyPunchesBySchedule($logs, $schedule);
    }

    private function normalizeRegularAndOtPunches(array $row, array $approvedWindows): array
    {
        $row['otin'] = null;
        $row['otout'] = null;
        $actualPmOut = $this->normalizeNullableTime($row['pmout'] ?? null);

        // Keep PM OUT as the employee's actual punch. The approved OT window
        // is recorded separately and its payable duration is capped against
        // actual worked punches during evaluation and posting.

        foreach ($approvedWindows as $window) {
            [$start, $end] = $window;
            $start = $this->normalizeNullableTime($start);
            $end = $this->normalizeNullableTime($end);
            if ($start === null || $end === null || $this->minutesOfDay($end) <= $this->minutesOfDay($start)) {
                continue;
            }

            if ($actualPmOut !== null) {
                $startMinute = $this->minutesOfDay($start);
                $endMinute = $this->minutesOfDay($end);
                $actualOutMinute = $this->minutesOfDay($actualPmOut);
                if ($endMinute <= $startMinute) {
                    $endMinute += 1440;
                }
                if ($actualOutMinute <= $startMinute && $endMinute > 1440) {
                    $actualOutMinute += 1440;
                }

                if ($actualOutMinute <= $startMinute) {
                    continue;
                }
                if ($actualOutMinute < $endMinute) {
                    $end = $actualPmOut;
                }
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
            // Keep a recorded direction whenever it fits a scheduled slot.
            // Recover an otherwise unmatched punch only when its time points
            // to one unambiguous slot of the opposite direction.
            $typedRow = $this->assignUnmatchedDirectionalPunches($typedRow, $typedLogs, $schedule);
            if ($this->classifiedPunchCount($typedRow) > 0) {
                return $typedRow;
            }
        }

        $normalizedLogs = $typedLogs
            ->pluck('time')
            ->map(fn ($time) => $this->normalizeNullableTime($time))
            ->filter()
            ->values();
        if (! ($schedule['is_overnight'] ?? false)) {
            $normalizedLogs = $normalizedLogs->sort()->values();
        }
        $normalizedLogs = $normalizedLogs->all();

        $row = [
            'amin' => null,
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
        ];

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

    private function classifiedPunchCount(array $row): int
    {
        return count(array_filter(
            ['amin', 'amout', 'pmin', 'pmout'],
            fn (string $field): bool => ! empty($row[$field] ?? null)
        ));
    }

    private function assignUnmatchedDirectionalPunches(array $row, Collection $logs, array $schedule): array
    {
        if (($schedule['is_rest_day'] ?? false) || ($schedule['is_overnight'] ?? false)) {
            return $row;
        }

        $slots = [
            'amin' => ['type' => 'in', 'schedule' => 'am_in', 'before' => 180, 'after' => 180, 'prefer' => 'earliest'],
            'amout' => ['type' => 'out', 'schedule' => 'am_out', 'before' => 180, 'after' => 90, 'prefer' => 'latest'],
            'pmin' => ['type' => 'in', 'schedule' => 'pm_in', 'before' => 90, 'after' => 180, 'prefer' => 'earliest'],
            'pmout' => ['type' => 'out', 'schedule' => 'pm_out', 'before' => 180, 'after' => 300, 'prefer' => 'latest'],
        ];

        $occupiedTimes = array_fill_keys(array_filter(array_map(
            fn (string $field): ?string => $this->normalizeNullableTime($row[$field] ?? null),
            ['amin', 'amout', 'pmin', 'pmout']
        )), true);
        $candidatesBySlot = [];

        foreach ($logs->values() as $logIndex => $log) {
            $type = $log['type'] ?? null;
            $time = $this->normalizeNullableTime($log['time'] ?? null);
            if (! in_array($type, ['in', 'out'], true) || $time === null || isset($occupiedTimes[$time])) {
                continue;
            }

            $minute = $this->minutesOfDay($time);
            $matchingDirectionSlotExists = false;
            foreach ($slots as $slot) {
                if ($slot['type'] !== $type) {
                    continue;
                }

                $scheduledTime = $schedule[$slot['schedule']] ?? null;
                if ($this->minutesOfDay($scheduledTime) <= 0) {
                    continue;
                }

                $window = $this->slotWindow($scheduledTime, $slot['before'], $slot['after']);
                if ($minute >= $window[0] && $minute <= $window[1]) {
                    $matchingDirectionSlotExists = true;
                    break;
                }
            }

            // It may be a second punch for a slot that is already filled. Do
            // not reinterpret it just because another slot is still empty.
            if ($matchingDirectionSlotExists) {
                continue;
            }

            $oppositeCandidates = [];
            foreach ($slots as $field => $slot) {
                if ($slot['type'] === $type || ! empty($row[$field] ?? null)) {
                    continue;
                }

                $scheduledTime = $schedule[$slot['schedule']] ?? null;
                $scheduledMinute = $this->minutesOfDay($scheduledTime);
                if ($scheduledMinute <= 0) {
                    continue;
                }

                $window = $this->slotWindow($scheduledTime, $slot['before'], $slot['after']);
                if ($minute < $window[0] || $minute > $window[1]) {
                    continue;
                }

                $oppositeCandidates[] = [
                    'field' => $field,
                    'time' => $time,
                    'index' => $logIndex,
                    'distance' => abs($minute - $scheduledMinute),
                ];
            }

            if ($oppositeCandidates === []) {
                continue;
            }

            usort($oppositeCandidates, fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);
            if (
                count($oppositeCandidates) > 1
                && ($oppositeCandidates[1]['distance'] - $oppositeCandidates[0]['distance']) < 30
            ) {
                continue;
            }

            $candidate = $oppositeCandidates[0];
            $candidatesBySlot[$candidate['field']][] = $candidate;
        }

        $assignedPunches = [];
        foreach ($slots as $field => $slot) {
            if (! empty($row[$field] ?? null) || empty($candidatesBySlot[$field])) {
                continue;
            }

            $candidates = $candidatesBySlot[$field];
            usort($candidates, function (array $a, array $b) use ($slot): int {
                $timeCompare = $this->minutesOfDay($a['time']) <=> $this->minutesOfDay($b['time']);
                if ($slot['prefer'] === 'latest') {
                    $timeCompare *= -1;
                }

                return $timeCompare !== 0 ? $timeCompare : ($a['distance'] <=> $b['distance']);
            });

            foreach ($candidates as $candidate) {
                if (isset($assignedPunches[$candidate['index']]) || isset($occupiedTimes[$candidate['time']])) {
                    continue;
                }

                $row[$field] = $candidate['time'];
                $occupiedTimes[$candidate['time']] = true;
                $assignedPunches[$candidate['index']] = true;
                break;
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
            // Keep PM IN matching within its scheduled tolerance. A punch
            // outside this window must not be forced into the PM IN slot.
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

        // Imported batches can contain opposite-direction records at the
        // same timestamp. Do not print that single minute in both the AM OUT
        // and PM IN cells; keep the slot nearest its scheduled time.
        if ($row['amout'] !== null && $row['amout'] === $row['pmin']) {
            $sharedMinute = $this->minutesOfDay($row['amout']);
            $amOutDistance = abs($sharedMinute - $this->minutesOfDay($schedule['am_out']));
            $pmInDistance = abs($sharedMinute - $this->minutesOfDay($schedule['pm_in']));

            if ($amOutDistance < $pmInDistance) {
                $row['pmin'] = null;
            } elseif ($pmInDistance < $amOutDistance) {
                $row['amout'] = null;
            }
        }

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

    private function isNoonHourAfternoonPair($pmIn, $pmOut): bool
    {
        $pmIn = $this->normalizeNullableTime($pmIn);
        $pmOut = $this->normalizeNullableTime($pmOut);
        if ($pmIn === null || $pmOut === null) {
            return false;
        }

        return $this->minutesOfDay($pmIn) >= 12 * 60
            && $this->minutesOfDay($pmIn) < 13 * 60
            && $this->minutesOfDay($pmOut) >= 12 * 60
            && $this->minutesOfDay($pmOut) < 13 * 60;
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
        $dtr->amin = $row['amin'];
        $dtr->amout = $row['amout'];
        $dtr->pmin = $row['pmin'];
        $dtr->pmout = $row['pmout'];
        $dtr->otin = $row['otin'] ?? null;
        $dtr->otout = $row['otout'] ?? null;
        $dtr->olev = 0;
        $dtr->cntprob = 1;
        $dtr->otdtr = 0;
        $dtr->save();

        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        $print->amin = $row['amin'] ?: '0';
        $print->amout = $row['amout'] ?: '0';
        $print->pmin = $row['pmin'] ?: '0';
        $print->pmout = $row['pmout'] ?: '0';
        $print->otin = $row['otin'] ?? '0';
        $print->otout = $row['otout'] ?? '0';
        $print->olev = 0;
        $print->cntprob = 1;
        $print->save();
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

        // A full-day travel pass marker has no half-specific attendance to
        // evaluate. Approved OB rows are handled separately so their actual
        // biometric punches still contribute late and undertime values.
        if ($specialType === 1) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => 0,
                'nday' => $dayCode,
            ];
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

        $amInTime = $this->isActualPunch($row?->amin ?? null)
            ? $this->normalizeNullableTime($row?->amin ?? null) : null;
        $amOutTime = $this->isActualPunch($row?->amout ?? null)
            ? $this->normalizeNullableTime($row?->amout ?? null) : null;
        $pmInTime = $this->isActualPunch($row?->pmin ?? null)
            ? $this->normalizeNullableTime($row?->pmin ?? null) : null;
        $pmOutTime = $this->isActualPunch($row?->pmout ?? null)
            ? $this->normalizeNullableTime($row?->pmout ?? null) : null;
        if ($this->isNoonHourAfternoonPair($pmInTime, $pmOutTime)) {
            // A pair of punches in the 12:00 hour is a half-day pattern, not
            // attendance for the scheduled PM shift.
            $pmInTime = null;
            $pmOutTime = null;
        }
        // AM IN and PM OUT establish a full day even when the two middle
        // punches are missing. In that pattern only the day's first arrival
        // and final departure affect late and undertime.
        if ($amInTime !== null && $pmOutTime !== null) {
            return [
                'nlateam' => $this->lateFromIn($amInTime, $schedule['am_in']),
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => $this->lateFromOut($pmOutTime, $schedule['pm_out']),
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, $holiday),
                'nday' => $dayCode,
            ];
        }

        // A half earns attendance credit with any biometric in that half.
        // Evaluate only punch events that exist, so a missing partner does
        // not create a fabricated arrival or departure penalty.
        $amIn = $amInTime !== null ? $this->lateFromIn($amInTime, $schedule['am_in']) : 0;
        // Count an early AM OUT only when the employee has no PM punches,
        // matching the half-day rule for an AM-only attendance record.
        $amOut = $amOutTime !== null && $pmInTime === null && $pmOutTime === null
            ? $this->lateFromOut($amOutTime, $schedule['am_out'])
            : 0;
        $pmIn = $pmInTime !== null ? $this->lateFromIn($pmInTime, $schedule['pm_in']) : 0;
        $pmOut = $pmOutTime !== null ? $this->lateFromOut($pmOutTime, $schedule['pm_out']) : 0;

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
        return (bool) ($employee->holiday_pay_eligible ?? true);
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
        $noonHourHalfDay = $row && $this->isNoonHourAfternoonPair($row->pmin, $row->pmout);
        foreach ($approvedWindows as $window) {
            $windowTotal = 0;

            if ($noonHourHalfDay) {
                // The noon-hour PM pair is ignored for regular attendance,
                // but a processed and approved OT window remains payable.
                [$payableStart, $payableEnd] = $window;
                $windowTotal = $this->windowMinutes($payableStart, $payableEnd);
            } elseif (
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

                if (
                    $windowTotal === 0
                    && $this->normalizeNullableTime($row->pmout ?? null) === null
                    && $this->hasActualAttendancePunch($row)
                ) {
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
     * A final DTR OT pair defines the approved payable window, capped to the
     * employee's actual punch overlap when an OUT punch is available.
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

        $approvedMinutes = $this->windowMinutes($start, $end);
        if ($this->isNoonHourAfternoonPair($row->pmin, $row->pmout)) {
            return $approvedMinutes;
        }

        $actualMinutes = $this->overlapMinutes($row->amin, $row->amout, $start, $end)
            + $this->overlapMinutes($row->pmin, $row->pmout, $start, $end);

        if ($actualMinutes > 0) {
            return min($approvedMinutes, $actualMinutes);
        }

        if ($this->normalizeNullableTime($row->pmout ?? null) !== null) {
            return 0;
        }

        return $this->hasActualAttendancePunch($row) ? $approvedMinutes : 0;
    }

    private function hasActualAttendancePunch(DtrRec $row): bool
    {
        foreach (['amin', 'amout', 'pmin', 'pmout'] as $field) {
            if ($this->isActualPunch($row->{$field} ?? null)) {
                return true;
            }
        }

        return false;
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

        if ($this->currentEmployeeIsApprover) {
            $remainingGrace = max(0, $this->approverLateGraceMinutes() - $this->approverLateGraceUsedMinutes);
            $this->approverLateGraceUsedMinutes += min($rawLateMinutes, $remainingGrace);

            return max(0, $rawLateMinutes - $remainingGrace);
        }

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

        if ($this->currentEmployeeIsApprover) {
            $remainingGrace = max(0, $this->approverUndertimeGraceMinutes() - $this->approverUndertimeGraceUsedMinutes);
            $this->approverUndertimeGraceUsedMinutes += min($diff, $remainingGrace);

            // Once the day's allowance is exceeded, count the full early
            // departure, matching the existing shared-undertime rule.
            return $diff > $remainingGrace ? $diff : 0;
        }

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

    private function approverLateGraceMinutes(): int
    {
        if ($this->approverLateGraceMinutes !== null) {
            return $this->approverLateGraceMinutes;
        }

        if (! Schema::hasTable('attendance_settings')) {
            return $this->approverLateGraceMinutes = 30;
        }

        return $this->approverLateGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_approver_late_grace_minutes', 30)));
    }

    private function approverLateGracePerDay(): bool
    {
        if ($this->approverLateGracePerDay !== null) {
            return $this->approverLateGracePerDay;
        }

        try {
            if (! Schema::hasTable('attendance_settings')) {
                return $this->approverLateGracePerDay = true;
            }

            return $this->approverLateGracePerDay = AttendanceSetting::getInt('dtr_approver_late_grace_per_day', 1) === 1;
        } catch (\Throwable) {
            return $this->approverLateGracePerDay = true;
        }
    }

    private function isApproverEmployee(EmployeeModel $employee): bool
    {
        $resolver = $this->departmentApproverResolver ?? app(DepartmentApproverResolver::class);

        return $resolver->isApprover($employee);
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

    private function approverUndertimeGraceMinutes(): int
    {
        if ($this->approverUndertimeGraceMinutes !== null) {
            return $this->approverUndertimeGraceMinutes;
        }

        if (! Schema::hasTable('attendance_settings')) {
            return $this->approverUndertimeGraceMinutes = 3;
        }

        return $this->approverUndertimeGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_approver_undertime_grace_minutes', 3)));
    }

    private function approverUndertimeGracePerDay(): bool
    {
        if ($this->approverUndertimeGracePerDay !== null) {
            return $this->approverUndertimeGracePerDay;
        }

        try {
            if (! Schema::hasTable('attendance_settings')) {
                return $this->approverUndertimeGracePerDay = true;
            }

            return $this->approverUndertimeGracePerDay = AttendanceSetting::getInt('dtr_approver_undertime_grace_per_day', 1) === 1;
        } catch (\Throwable) {
            return $this->approverUndertimeGracePerDay = true;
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

    private function normalizeOfficialBusinessTime($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '' || $raw === '0') {
            return null;
        }

        $normalized = $this->normalizeTime($raw);

        return in_array($normalized, ['', '0'], true) ? null : $normalized;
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
