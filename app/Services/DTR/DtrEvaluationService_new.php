<?php

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Models\EmSched;
use App\Models\EvalTime;
use App\Models\Ovtimerec;
use App\Models\SchedSpecial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrEvaluationService
{
    public function evaluate(array $params): void
    {
        $employees = collect($params['employees'] ?? []);
        $from = (string) ($params['from'] ?? '');
        $to = (string) ($params['to'] ?? '');

        foreach ($employees as $employee) {
            $dtrid = (string) ($employee->dtrid ?? $employee->emid ?? '');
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
        if (! $employee) {
            return;
        }

        foreach ($this->dateRange($from, $to) as $date) {
            $this->evaluateEmployeeDate($dtrid, $date, $employee);
        }
    }

    public function evaluateEmployeeDate(string $dtrid, string $date, ?EmployeeModel $employee = null): void
    {
        if (!Schema::hasTable('dtrrec') || !Schema::hasTable('dtrrecprint') || !Schema::hasTable('evaltime')) {
            throw new \RuntimeException('DTR output tables not found.');
        }

        $employee ??= EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (! $employee) {
            return;
        }

        $schedule = $this->resolveScheduleForDate((int) $employee->id, $dtrid, $date);
        $special = $this->resolveApprovedSpecialRecord($dtrid, $date);

        if ($special !== null) {
            $this->persistSpecialRow($dtrid, $date, $special);

            $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
            $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, (int) $special['typerec']);
            $this->persistEvalRow($dtrid, $date, $eval);

            return;
        }

        $logs = $this->resolveMachineLogsForDate($dtrid, $date);
        $existingRow = $this->resolveCurrentDtrRow($dtrid, $date);

        $row = null;

        if (! $logs->isEmpty()) {
            $row = $this->buildRegularRowFromLogs($logs, $schedule);
        } elseif ($existingRow && $this->rowHasAnyTime($existingRow)) {
            $row = [
                'amin' => $this->normalizeNullableTime($existingRow->amin),
                'amout' => $this->normalizeNullableTime($existingRow->amout),
                'pmin' => $this->normalizeNullableTime($existingRow->pmin),
                'pmout' => $this->normalizeNullableTime($existingRow->pmout),
            ];
        }

        if ($row === null) {
            $this->clearEvaluatedDate($dtrid, $date);
            return;
        }

        $this->persistRegularRow($dtrid, $date, $row);

        $dtrRow = $this->resolveCurrentDtrRow($dtrid, $date);
        $eval = $this->buildEvalPayload($employee, $date, $dtrRow, $schedule, null);
        $this->persistEvalRow($dtrid, $date, $eval);
    }

    private function resolveApprovedSpecialRecord(string $dtrid, string $date): ?array
    {
        if (! Schema::hasTable('obtimerec')) {
            return null;
        }

        $query = DB::table('obtimerec as obr')
            ->where('obr.emdtrid', $dtrid)
            ->where('obr.ddate', $date)
            ->where('obr.obtype', 1);

        if (Schema::hasTable('obtime')) {
            $query->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid');

            if (Schema::hasColumn('obtime', 'saplv')) {
                if (Schema::hasColumn('obtime', 'travel_pass_id')) {
                    $query->where(function ($statusQuery) {
                        $statusQuery->where('ob.saplv', 1)
                            ->orWhereNotNull('ob.travel_pass_id');
                    });
                } else {
                    $query->where('ob.saplv', 1);
                }
            } elseif (Schema::hasColumn('obtime', 'aplv')) {
                $query->where('ob.aplv', 1);
            }
        }

        $selects = [
            'obr.typerec',
            'obr.tinam',
            'obr.toutam',
            'obr.tinpm',
            'obr.toutpm',
        ];
        if (Schema::hasTable('obtime') && Schema::hasColumn('obtime', 'travel_pass_id')) {
            $selects[] = 'ob.travel_pass_id';
        }

        $row = $query
            ->orderBy('obr.id')
            ->first($selects);

        if (! $row) {
            return null;
        }

        return [
            'typerec' => (int) ($row->typerec ?? 0),
            'label' => !empty($row->travel_pass_id) ? 'TP' : null,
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

    private function resolveMachineLogsForDate(string $dtrid, string $date): Collection
    {
        if (! Schema::hasTable('dtrmac')) {
            return collect();
        }

        return DB::table('dtrmac')
            ->where('emid', $dtrid)
            ->where('ddate', $date)
            ->orderBy('dtime')
            ->pluck('dtime')
            ->map(fn ($value) => $this->normalizeNullableTime($value))
            ->filter()
            ->values();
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

        $row = EmSched::query()
            ->where('emid', $employeeId)
            ->where('sday', $sday)
            ->first();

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
        $windows = $this->scheduleWindows($schedule);

        $row = [
            'amin' => null,
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
        ];

        foreach ($logs as $time) {
            $ts = strtotime($time);
            if ($ts === false) {
                continue;
            }

            if ($this->betweenWindow($ts, $windows['am_in'])) {
                if ($row['amin'] === null || strtotime($row['amin']) > $ts) {
                    $row['amin'] = $time;
                }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['am_out'])) {
                if ($row['amout'] === null || strtotime($row['amout']) < $ts) {
                    $row['amout'] = $time;
                }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['pm_in'])) {
                if ($row['pmin'] === null || strtotime($row['pmin']) > $ts) {
                    $row['pmin'] = $time;
                }
                continue;
            }

            if ($this->betweenWindow($ts, $windows['pm_out'])) {
                if ($row['pmout'] === null || strtotime($row['pmout']) < $ts) {
                    $row['pmout'] = $time;
                }
            }
        }

        return $row;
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

        $print->amin = $row['amin'] ?: '0';
        $print->amout = $row['amout'] ?: '0';
        $print->pmin = $row['pmin'] ?: '0';
        $print->pmout = $row['pmout'] ?: '0';
        $print->otin = '0';
        $print->otout = '0';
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

        $holiday = $this->isHoliday($date, (int) ($employee->branch ?? 0));
        if ($holiday) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row),
                'nday' => $dayCode,
            ];
        }

        // A single biometric punch is displayed as a half-day record. Do not
        // turn that marker into false missing-punch late/undertime penalties.
        if ($this->isSinglePunchHalfDayRow($row)) {
            return [
                'nlateam' => 0,
                'nlateoutam' => 0,
                'nlatepm' => 0,
                'nlateoutpm' => 0,
                'otime' => $this->computeApprovedOtMinutes($employee, $date, $row),
                'nday' => $dayCode,
            ];
        }

        $amInTime = $this->normalizeNullableTime($row?->amin ?? null);
        $amOutTime = $this->normalizeNullableTime($row?->amout ?? null);
        $pmInTime = $this->normalizeNullableTime($row?->pmin ?? null);
        $pmOutTime = $this->normalizeNullableTime($row?->pmout ?? null);
        $amHasCompletePair = $amInTime !== null && $amOutTime !== null;
        $pmHasCompletePair = $pmInTime !== null && $pmOutTime !== null;

        // An incomplete half is already represented as a half-day. Do not
        // add late or undertime for that half's missing punch.
        $amIn = $amHasCompletePair ? $this->lateFromIn($amInTime, $schedule['am_in']) : 0;
        $amOut = $amHasCompletePair ? $this->lateFromOut($amOutTime, $schedule['am_out']) : 0;
        $pmIn = $pmHasCompletePair ? $this->lateFromIn($pmInTime, $schedule['pm_in']) : 0;
        $pmOut = $pmHasCompletePair ? $this->lateFromOut($pmOutTime, $schedule['pm_out']) : 0;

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
            'otime' => $this->computeApprovedOtMinutes($employee, $date, $row),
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

    private function clearEvaluatedDate(string $dtrid, string $date): void
    {
        DtrRec::query()
            ->where('emid', $dtrid)
            ->where('dtrdate', $date)
            ->delete();

        DtrRecPrint::query()
            ->where('emid', $dtrid)
            ->where('dtrdate', $date)
            ->delete();

        EvalTime::query()
            ->where('emdtrid', $dtrid)
            ->where('ddate', $date)
            ->delete();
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

    private function computeApprovedOtMinutes(EmployeeModel $employee, string $date, ?DtrRec $row): int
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
            if ($start === null || ! $row) {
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

                $pmIn = $this->normalizeNullableTime($row->pmin);
                $pmOut = $this->normalizeNullableTime($row->pmout);
                if ($pmOut !== null && $pmOut >= '17:00:00') {
                    $pmOut = '17:00:00';
                }

                $total += max(0, $this->timeDiffMinutes($start, $amOut));
                $total += max(0, $this->timeDiffMinutes($pmIn, $pmOut));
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

        $diff = $this->timeDiffMinutes($official, $actual);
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
        if ($value === '' || $value === '0') {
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
