<?php

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Models\Ovtimerec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrOtEvaluationService
{
    public function evaluateEmployeeOt(string $employeeId, string $from, string $to): void
    {
        if (!Schema::hasTable('evaltime')) {
            throw new \RuntimeException('evaltime table not found.');
        }

        $employee = EmployeeModel::query()->where('dtrid', $employeeId)->first();
        if (! $employee) {
            return;
        }

        foreach ($this->dateRange($from, $to) as $date) {
            $row = DtrRec::query()
                ->where('emid', $employeeId)
                ->where('dtrdate', $date)
                ->first();

            if (! $row) {
                $row = $this->buildDtrRowFromMachineLogs($employeeId, $date);
            }

            $otMinutes = $this->computeApprovedOtMinutes($employee, $date, $row);

            $payload = ['otime' => $otMinutes];
            if (Schema::hasColumn('evaltime', 'otmin')) {
                $payload['otmin'] = $otMinutes;
            }

            DB::table('evaltime')->updateOrInsert(
                [
                    'emdtrid' => $employeeId,
                    'ddate' => $date,
                ],
                $payload
            );
        }
    }

    private function buildDtrRowFromMachineLogs(string $employeeId, string $date): ?DtrRec
    {
        if (! Schema::hasTable('dtrmac')) {
            return null;
        }

        $logs = DB::table('dtrmac')
            ->where('emid', $employeeId)
            ->where('ddate', $date)
            ->orderBy('dtime')
            ->pluck('dtime')
            ->map(fn ($value) => $this->normalizeNullableTime($value))
            ->filter()
            ->values();

        if ($logs->isEmpty()) {
            return null;
        }

        $row = new DtrRec();
        $count = $logs->count();

        $row->amin = $logs[0] ?? null;
        $row->amout = $count >= 2 ? ($logs[1] ?? null) : null;
        $row->pmin = $count >= 3 ? ($logs[2] ?? null) : null;
        $row->pmout = $count >= 4 ? ($logs[$count - 1] ?? null) : null;

        return $row;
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

        $f = strtotime($from);
        $t = strtotime($to);

        if ($f === false || $t === false) {
            return 0;
        }

        return (int) floor(($t - $f) / 60);
    }
}
