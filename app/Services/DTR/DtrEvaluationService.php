<?php

namespace App\Services\DTR;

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
        $dtrTable = $this->resolveDtrTable();
        $printTable = $this->resolveDtrPrintTable();

        if (!$dtrTable || !$printTable) {
            throw new \RuntimeException('DTR output tables not found.');
        }

        foreach ($this->dateRange($from, $to) as $date) {
            $special = $this->resolveSpecialDayRecord($dtrid, $date);
            $logs = $this->resolveMachineLogsForDate($dtrid, $date);
            $schedule = $this->resolveEmployeeSchedule($dtrid, $date);

            $hasSpecial = $special !== null;
            $hasLogs = $logs->isNotEmpty();

            // IMPORTANT:
            // Do not create blank rows for dates with no actual source data.
            if (!$hasSpecial && !$hasLogs) {
                continue;
            }

            if ($hasSpecial) {
                $row = $this->buildSpecialRow($special);
                $eval = $this->buildSpecialEvalRow();
            } else {
                $pair = $this->pairLogsPsStyle($logs);
                $row = $this->buildRegularDtrRow($pair);
                $eval = $this->buildRegularEvalRow($row, $schedule);
            }

            $this->persistDtrRow($dtrTable, $dtrid, $date, $row);
            $this->persistDtrRow($printTable, $dtrid, $date, $row);
            $this->persistEvalRow($dtrid, $date, $eval);
        }
    }

    private function resolveSpecialDayRecord(string $dtrid, string $date): ?array
    {
        $specialTables = [
            ['table' => 'obrec',    'date' => ['datefile', 'ddate', 'dtrdate'], 'employee' => ['emid', 'emdtrid'], 'label' => 'OB'],
            ['table' => 'torec',    'date' => ['datefile', 'ddate', 'dtrdate'], 'employee' => ['emid', 'emdtrid'], 'label' => 'TO'],
            ['table' => 'leaverec', 'date' => ['datefile', 'ddate', 'dtrdate'], 'employee' => ['emid', 'emdtrid'], 'label' => 'Leave'],
            ['table' => 'empleave', 'date' => ['datefile', 'ddate', 'dtrdate'], 'employee' => ['emid', 'emdtrid'], 'label' => 'Leave'],
        ];

        foreach ($specialTables as $config) {
            if (!Schema::hasTable($config['table'])) {
                continue;
            }

            $dateColumn = $this->firstExistingColumn($config['table'], $config['date']);
            $employeeColumn = $this->firstExistingColumn($config['table'], $config['employee']);

            if (!$dateColumn || !$employeeColumn) {
                continue;
            }

            $row = DB::table($config['table'])
                ->where($employeeColumn, $dtrid)
                ->where($dateColumn, $date)
                ->first();

            if ($row) {
                return [
                    'label' => $config['label'],
                    'raw' => $row,
                ];
            }
        }

        return null;
    }

    private function buildSpecialRow(array $special): array
    {
        $label = $special['label'];

        return [
            'amin' => null,
            'amout' => null,
            'pmin' => null,
            'pmout' => null,
            'otin' => null,
            'otout' => null,
            'olev' => $label === 'Leave' ? 1 : 0,
            'cntprob' => 1,
            'otdtr' => 0,
        ];
    }

    private function buildSpecialEvalRow(): array
    {
        return [
            'nlateam' => 0,
            'nlateoutam' => 0,
            'nlatepm' => 0,
            'nlateoutpm' => 0,
            'otime' => 0,
        ];
    }

    private function resolveMachineLogsForDate(string $dtrid, string $date): Collection
    {
        if (!Schema::hasTable('dtrmac')) {
            return collect();
        }

        $dateColumn = $this->firstExistingColumn('dtrmac', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('dtrmac', ['emid', 'emdtrid']);
        $timeColumn = $this->firstExistingColumn('dtrmac', ['dtime', 'timefile', 'time']);

        if (!$dateColumn || !$employeeColumn || !$timeColumn) {
            return collect();
        }

        return DB::table('dtrmac')
            ->where($employeeColumn, $dtrid)
            ->where($dateColumn, $date)
            ->orderBy($timeColumn)
            ->pluck($timeColumn)
            ->map(fn($value) => $this->normalizeTime($value))
            ->filter()
            ->values();
    }

    private function pairLogsPsStyle(Collection $times): array
    {
        $count = $times->count();

        if ($count === 0) {
            return [
                'amin' => null,
                'amout' => null,
                'pmin' => null,
                'pmout' => null,
            ];
        }

        if ($count === 1) {
            return [
                'amin' => $times[0],
                'amout' => null,
                'pmin' => null,
                'pmout' => null,
            ];
        }

        if ($count === 2) {
            return [
                'amin' => $times[0],
                'amout' => $times[1],
                'pmin' => null,
                'pmout' => null,
            ];
        }

        if ($count === 3) {
            return [
                'amin' => $times[0],
                'amout' => $times[1],
                'pmin' => $times[2],
                'pmout' => null,
            ];
        }

        return [
            'amin' => $times[0] ?? null,
            'amout' => $times[1] ?? null,
            'pmin' => $times[2] ?? null,
            'pmout' => $times[$count - 1] ?? null,
        ];
    }

    private function resolveEmployeeSchedule(string $dtrid, string $date): array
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

            $employeeColumn = $this->firstExistingColumn($table, ['emid', 'emdtrid', 'dtrid']);
            if (!$employeeColumn) {
                continue;
            }

            $query = DB::table($table)->where($employeeColumn, $dtrid);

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

    private function buildRegularDtrRow(array $pair): array
    {
        return [
            'amin' => $pair['amin'] ?? null,
            'amout' => $pair['amout'] ?? null,
            'pmin' => $pair['pmin'] ?? null,
            'pmout' => $pair['pmout'] ?? null,
            'otin' => null,
            'otout' => null,
            'olev' => 0,
            'cntprob' => 1,
            'otdtr' => 0,
        ];
    }

    private function buildRegularEvalRow(array $row, array $schedule): array
    {
        $lateAm = $this->minutesLate($row['amin'] ?? null, $schedule['am_in']);
        $underAm = $this->minutesUnder($row['amout'] ?? null, $schedule['am_out']);
        $latePm = $this->minutesLate($row['pmin'] ?? null, $schedule['pm_in']);
        $underPm = $this->minutesUnder($row['pmout'] ?? null, $schedule['pm_out']);

        return [
            'nlateam' => $lateAm,
            'nlateoutam' => $underAm,
            'nlatepm' => $latePm,
            'nlateoutpm' => $underPm,
        ];
    }

    private function persistDtrRow(string $table, string $dtrid, string $date, array $row): void
    {
        $employeeColumn = $this->firstExistingColumn($table, ['emid', 'emdtrid']);
        $dateColumn = $this->firstExistingColumn($table, ['dtrdate', 'ddate', 'datefile']);

        if (!$employeeColumn || !$dateColumn) {
            throw new \RuntimeException("Invalid structure for table {$table}.");
        }

        $payload = array_intersect_key($row, array_flip($this->existingColumns($table, [
            'amin', 'amout', 'pmin', 'pmout', 'otin', 'otout', 'olev', 'cntprob', 'otdtr',
        ])));

        foreach (['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'] as $timeField) {
            if (array_key_exists($timeField, $payload)) {
                $payload[$timeField] = $this->normalizeNullableTime($payload[$timeField]);
            }
        }

        DB::table($table)->updateOrInsert(
            [
                $employeeColumn => $dtrid,
                $dateColumn => $date,
            ],
            $payload
        );
    }

    private function persistEvalRow(string $dtrid, string $date, array $eval): void
    {
        if (!Schema::hasTable('evaltime')) {
            throw new \RuntimeException('evaltime table not found.');
        }

        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);

        if (!$employeeColumn || !$dateColumn) {
            throw new \RuntimeException('Invalid evaltime structure.');
        }

        $payload = array_intersect_key($eval, array_flip($this->existingColumns('evaltime', [
            'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm', 'otime', 'otmin',
        ])));

        DB::table('evaltime')->updateOrInsert(
            [
                $employeeColumn => $dtrid,
                $dateColumn => $date,
            ],
            $payload
        );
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

    private function resolveDtrPrintTable(): ?string
    {
        if (Schema::hasTable('dtrrecprint')) {
            return 'dtrrecprint';
        }

        return $this->resolveDtrTable();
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

    private function existingColumns(string $table, array $columns): array
    {
        return array_values(array_filter($columns, function ($column) use ($table) {
            return Schema::hasColumn($table, $column);
        }));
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

    private function minutesLate($actual, string $official): int
    {
        $actual = $this->normalizeNullableTime($actual);
        if ($actual === null) {
            return 0;
        }

        return max(0, $this->timeDiffMinutes($official, $actual));
    }

    private function minutesUnder($actual, string $official): int
    {
        $actual = $this->normalizeNullableTime($actual);
        if ($actual === null) {
            return 0;
        }

        return max(0, $this->timeDiffMinutes($actual, $official));
    }
}