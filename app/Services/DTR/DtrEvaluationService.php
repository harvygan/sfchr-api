<?php

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\EmSched;
use App\Models\EvalTime;
use App\Models\AttendanceSetting;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\SchedSpecial;
use DateTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrEvaluationService
{
    private ?int $lateGraceMinutes = null;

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
dd($employee->id."/". $dtrid."/". $from ."/". $to);
        foreach ($this->dateRange($from, $to) as $date) {
            $schedule = $this->resolveScheduleForDate((int) $employee->id, $dtrid, $date);
            $special = $this->resolveApprovedSpecialRecord($dtrid, $date);

            if ($special !== null) {
                $this->persistSpecialRow($dtrid, $date, $special);
                $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
                $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, (int) $special['typerec']);
                $this->persistEvalRow($dtrid, $date, $eval);
                continue;
            }
            $logs = $this->resolveMachineLogsForDate($dtrid, $date);

            if ($logs->isEmpty()) {
                continue;
            }
            dd($schedule);
            $row = $this->buildRegularRowFromLogs($logs, $schedule);
            //dd($row);
            $this->persistRegularRow($dtrid, $date, $row);
            //dd($row);
            $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
            $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, null);

            $this->persistEvalRow($dtrid, $date, $eval);
        }
    }

    private function resolveApprovedSpecialRecord(string $dtrid, string $date): ?array
    {
        if (!Schema::hasTable('obtimerec')) {
            return null;
        }

        $row = DB::table('obtimerec')
            ->where('emdtrid', $dtrid)
            ->where('ddate', $date)
            ->where('obtype', 1)
            ->orderBy('id')
            ->first();

        if (!$row) {
            return null;
        }

        return [
            'typerec' => (int) ($row->typerec ?? 0),
            'tinam' => $this->normalizeNullableTime($row->tinam ?? null),
            'toutam' => $this->normalizeNullableTime($row->toutam ?? null),
            'tinpm' => $this->normalizeNullableTime($row->tinpm ?? null),
            'toutpm' => $this->normalizeNullableTime($row->toutpm ?? null),
        ];
    }

    private function persistSpecialRow(string $dtrid, string $date, array $special): void
    {
        $cntProb = (int) ($special['typerec'] === 2 ? 0 : 1);

        $dtr = DtrRec::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        $dtr->amin = $special['tinam'];
        $dtr->amout = $special['toutam'];
        $dtr->pmin = $special['tinpm'];
        $dtr->pmout = $special['toutpm'];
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
        } else {
            $label = match ((int) $special['typerec']) {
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

    private function resolveMachineLogsForDate(string $dtrid, string $date): Collection
    {
        if (!Schema::hasTable('dtrmac')) {
            return collect();
        }

        return DB::table('dtrmac')
            ->where('emid', $dtrid)
            ->where('ddate', $date)
            ->orderBy('dtime')
            ->get();

    }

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

    private function buildRegularRowFromLogs(Collection $logs, array $schedule): array
    {
<<<<<<< HEAD
        dd($schedule);
        $windows = $this->scheduleWindows($schedule);
=======
        return $this->classifyPunchesBySchedule($logs, $schedule);
    }

    private function classifyPunchesBySchedule(Collection $logs, array $schedule): array
    {
        $normalizedLogs = $logs
            ->map(fn ($time) => $this->normalizeNullableTime($time))
            ->filter()
            ->sort()
            ->values()
            ->all();
>>>>>>> 118214743094a01443f4431d5a873cab1be60b46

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

        return $row;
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

    private function bestPunchIndexForSlot(array $logs, array $used, string $scheduleTime, array $window, string $prefer): ?int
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

    private function slotWindow(string $time, int $beforeMinutes, int $afterMinutes): array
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

    private function persistRegularRow(string $dtrid, string $date, array $row): void
    {

        $dtr = DtrRec::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        $dtr->amin = $row['amin']?->dtime ?: '0';
        $dtr->amout = $row['amout']?->dtime ?: '0';
        $dtr->pmin = $row['pmin']?->dtime ?: '0';
        $dtr->pmout = $row['pmout']?->dtime ?: '0';
        $dtr->otin = null;
        $dtr->otout = null;
        $dtr->olev = 0;
        $dtr->cntprob = 1;
        $dtr->otdtr = 0;
        $dtr->save();
    //dd($dtr);
        $print = DtrRecPrint::query()->firstOrNew([
            'emid' => $dtrid,
            'dtrdate' => $date,
        ]);
        $print->amin = $row['amin']?->dtime ?: '0';
        $print->amout = $row['amout']?->dtime ?: '0';
        $print->pmin = $row['pmin']?->dtime ?: '0';
        $print->pmout = $row['pmout']?->dtime ?: '0';
        $print->otin = '0';
        $print->otout = '0';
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

    private function buildEvalPayload(EmployeeModel $employee, string $date, ?DtrRec $row, array $schedule, ?int $specialType): array
    {
        $dayCode = date('D', strtotime($date));

        if ($specialType === 2) {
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
        if ($holiday) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, true),
                'nday' => $dayCode,
            ];
        }

        $amIn = $this->lateFromIn($row?->amin, $schedule['am_in']);
        $amOut = $this->lateFromOut($row?->amout, $schedule['am_out']);
        $pmIn = $this->lateFromIn($row?->pmin, $schedule['pm_in']);
        $pmOut = $this->lateFromOut($row?->pmout, $schedule['pm_out']);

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
            'otime' => $this->computeApprovedOtMinutes($employee, $date, $row, false),
            'nday' => $dayCode,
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

    private function isHoliday(string $date, int $branchId): bool
    {
        if (!Schema::hasTable('holiday')) {
            return false;
        }

        return DB::table('holiday')
            ->where('ddate', $date)
            ->where('branchhol', $branchId)
            ->exists();
    }

    private function isHolidayPayEligible(EmployeeModel $employee): bool
    {
        return (string) ($employee->work_category ?? 'office') !== 'non_office';
    }

    private function computeApprovedOtMinutes(EmployeeModel $employee, string $date, ?DtrRec $row, bool $holiday): int
    {
        $approved = Ovtimerec::query()
            ->where('dtremid', $employee->dtrid)
            ->where('ddate', $date)
            ->orderBy('id')
            ->get();

        if ($approved->isEmpty()) {
            return 0;
        }

        $total = 0;
        foreach ($approved as $approval) {
            $windowTotal = 0;

            if ($row) {
                $windowTotal += $this->overlapMinutes($row->amin, $row->amout, $approval->inam, $approval->outam);
                $windowTotal += $this->overlapMinutes($row->pmin, $row->pmout, $approval->inpm, $approval->outpm);
            }

            if ($windowTotal > 0) {
                $total += $windowTotal;
                continue;
            }

            $start = $this->normalizeNullableTime($approval->ftime);
            if ($start === null || !$row) {
                continue;
            }

            $hour = (int) substr($start, 0, 2);
            if ($hour >= 17) {
                $total += max(0, $this->timeDiffMinutes($start, $row->pmout));
                continue;
            }

            if ($hour >= 12 && $hour <= 16) {
                $pmOut = $this->normalizeNullableTime($row->pmout);
                if ($pmOut !== null && $pmOut >= '17:00:00') {
                    $pmOut = '17:00:00';
                }
                $total += max(0, $this->timeDiffMinutes($start, $pmOut));
                continue;
            }

            if ($hour >= 7 && $hour <= 11) {
                $amOut = $this->normalizeNullableTime($row->amout);
                if ($amOut !== null && $amOut >= '12:00:00') {
                    $amOut = '12:00:00';
                }
                $pmOut = $this->normalizeNullableTime($row->pmout);
                if ($pmOut !== null && $pmOut >= '17:00:00') {
                    $pmOut = '17:00:00';
                }
                $total += max(0, $this->timeDiffMinutes($start, $amOut));
                $total += max(0, $this->timeDiffMinutes($row->pmin, $pmOut));
            }
        }

        return max(0, (int) $total);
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

        $start = max(strtotime($actualStart), strtotime($windowStart));
        $end = min(strtotime($actualEnd), strtotime($windowEnd));

        if ($end <= $start) {
            return 0;
        }

        return (int) floor(($end - $start) / 60);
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

        // Grace period uses the less harsh basis: only minutes after the grace limit are late.
        $graceLimit = date('H:i:s', strtotime('+' . $this->lateGraceMinutes() . ' minutes', strtotime($official)));
        $diff = $this->timeDiffMinutes($graceLimit, $actual);
        return $diff < 1 ? 0 : $diff;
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

        $diff = $this->timeDiffMinutes($actual, $official);
        return $diff < 1 ? 0 : $diff;
    }

    private function scheduleWindows(array $schedule): array
    {
        $special = ($schedule['source'] ?? 'regular') === 'special';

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

    private function normalizeNullableTime($value): ?string
    {
        $normalized = $this->normalizeTime($value);
        return $normalized === '' || $normalized === '00:00:00' ? null : $normalized;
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
