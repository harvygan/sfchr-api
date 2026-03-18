<?php

namespace App\Services\DTR;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrOtEvaluationService
{
    public function evaluateEmployeeOt(string $employeeId, string $from, string $to): void
    {
        if (!Schema::hasTable('evaltime')) {
            throw new \RuntimeException('evaltime table not found.');
        }

        $evalDateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $evalEmployeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid', 'employee_id']);

        if (!$evalDateColumn || !$evalEmployeeColumn) {
            throw new \RuntimeException('evaltime table structure not found.');
        }

        foreach ($this->dateRange($from, $to) as $date) {
            $otMinutes = $this->computeApprovedOrActualOtMinutes($employeeId, $date);

            $payload = ['otime' => $otMinutes];
            if (Schema::hasColumn('evaltime', 'otmin')) {
                $payload['otmin'] = $otMinutes;
            }

            DB::table('evaltime')->updateOrInsert(
                [
                    $evalEmployeeColumn => $employeeId,
                    $evalDateColumn => $date,
                ],
                $payload
            );
        }
    }

    private function computeApprovedOrActualOtMinutes(string $employeeId, string $date): int
    {
        $approved = $this->loadApprovedOtMinutes($employeeId, $date);
        if ($approved > 0) {
            return $approved;
        }

        $dtrTable = $this->resolveDtrTable();
        if (!$dtrTable) {
            return 0;
        }

        $employeeColumn = $this->firstExistingColumn($dtrTable, ['emid', 'employee_id', 'emdtrid']);
        $dateColumn = $this->firstExistingColumn($dtrTable, ['dtrdate', 'ddate', 'datefile']);

        if (!$employeeColumn || !$dateColumn) {
            return 0;
        }

        $row = DB::table($dtrTable)
            ->where($employeeColumn, $employeeId)
            ->where($dateColumn, $date)
            ->first();

        if (!$row) {
            return 0;
        }

        $pmout = $this->normalizeNullableTime($row->pmout ?? null);
        if ($pmout === null) {
            return 0;
        }

        $schedule = $this->resolveEmployeeSchedule($employeeId, $date);

        return max(0, $this->timeDiffMinutes($schedule['pm_out'], $pmout));
    }

    private function loadApprovedOtMinutes(string $employeeId, string $date): int
    {
        $tables = ['ovtimeset', 'ovtimerecset', 'ovtimerec'];

        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $employeeColumn = $this->firstExistingColumn($table, ['dtremid', 'emid', 'employee_id', 'emdtrid']);
            $dateColumn = $this->firstExistingColumn($table, ['ddate', 'dtrdate', 'datefile']);
            $hoursColumn = $this->firstExistingColumn($table, ['nohrs', 'hours', 'othrs']);

            if (!$employeeColumn || !$dateColumn || !$hoursColumn) {
                continue;
            }

            $hours = DB::table($table)
                ->where($employeeColumn, $employeeId)
                ->where($dateColumn, $date)
                ->sum($hoursColumn);

            if ((float) $hours > 0) {
                return (int) round(((float) $hours) * 60);
            }
        }

        return 0;
    }

    private function resolveEmployeeSchedule(string $employeeId, string $date): array
    {
        $default = [
            'am_in' => '08:00:00',
            'am_out' => '12:00:00',
            'pm_in' => '13:00:00',
            'pm_out' => '17:00:00',
        ];

        $weekday = strtolower(date('D', strtotime($date)));
        $possibleTables = ['empschedule', 'employee_sched', 'schedule', 'sched', 'comschedule'];

        foreach ($possibleTables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $employeeColumn = $this->firstExistingColumn($table, ['emid', 'employee_id', 'emdtrid', 'dtrid']);
            if (!$employeeColumn) {
                continue;
            }

            $query = DB::table($table)->where($employeeColumn, $employeeId);

            $weekdayColumn = $this->firstExistingColumn($table, ['dayname', 'weekday', 'day', 'wday']);
            if ($weekdayColumn) {
                $query->where($weekdayColumn, $weekday);
            }

            $row = $query->first();
            if (!$row) {
                continue;
            }

            return [
                'am_in' => $this->normalizeTime($row->amin ?? $row->am_in ?? $default['am_in']) ?: $default['am_in'],
                'am_out' => $this->normalizeTime($row->amout ?? $row->am_out ?? $default['am_out']) ?: $default['am_out'],
                'pm_in' => $this->normalizeTime($row->pmin ?? $row->pm_in ?? $default['pm_in']) ?: $default['pm_in'],
                'pm_out' => $this->normalizeTime($row->pmout ?? $row->pm_out ?? $default['pm_out']) ?: $default['pm_out'],
            ];
        }

        return $default;
    }

    private function resolveDtrTable(): ?string
    {
        if (Schema::hasTable('dtrrec')) {
            return 'dtrrec';
        }

        if (Schema::hasTable('dtrrecord')) {
            return 'dtrrecord';
        }

        return null;
    }

    private function firstExistingColumn(string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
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
        return $normalized === '' ? null : $normalized;
    }

    private function timeDiffMinutes(string $from, string $to): int
    {
        $f = strtotime($from);
        $t = strtotime($to);

        if ($f === false || $t === false) {
            return 0;
        }

        return (int) floor(($t - $f) / 60);
    }
}