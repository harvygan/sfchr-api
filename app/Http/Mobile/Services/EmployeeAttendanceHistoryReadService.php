<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services;

use App\Models\EvalTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only projection of the official DTR evaluation used by the mobile
 * History page. This deliberately reads saved evaluation rows; it never
 * triggers DTR recalculation or writes attendance/payroll data.
 */
final class EmployeeAttendanceHistoryReadService
{
    private const EVALUATION_COLUMNS = [
        'id', 'emdtrid', 'ddate', 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm',
    ];

    /** @return array{available: bool, late_minutes: ?int, undertime_minutes: ?int, evaluated_days: int, daily: array<int, array{date: string, late_minutes: int, undertime_minutes: int}>} */
    public function summary(int $dtrEmployeeId, ?int $branchId, string $from, string $to): array
    {
        $unavailable = [
            'available' => false,
            'late_minutes' => null,
            'undertime_minutes' => null,
            'evaluated_days' => 0,
            'daily' => [],
        ];

        if (! Schema::hasTable('evaltime') || ! Schema::hasTable('dtrrec')) {
            return $unavailable;
        }

        foreach (self::EVALUATION_COLUMNS as $column) {
            if (! Schema::hasColumn('evaltime', $column)) {
                return $unavailable;
            }
        }

        $evaluations = EvalTime::query()
            ->backedByFinalDtr()
            ->latestPerEmployeeDate()
            ->where('emdtrid', $dtrEmployeeId)
            ->whereBetween('ddate', [$from, $to])
            ->orderBy('ddate')
            ->orderBy('id')
            ->get(self::EVALUATION_COLUMNS);

        if ($evaluations->isEmpty()) {
            return $unavailable;
        }

        $printPunches = $this->printPunches($dtrEmployeeId, $from, $to);
        $approvedOb = $this->approvedOfficialBusinessCoverage($dtrEmployeeId, $from, $to);
        $travelPassDates = $this->approvedTravelPassDates($dtrEmployeeId, $from, $to);
        $holidayDates = $this->holidayDates($branchId, $from, $to);

        $daily = [];
        foreach ($evaluations as $evaluation) {
            $date = $this->dateKey($evaluation->ddate ?? null);
            if ($date === '') {
                continue;
            }

            $lateAm = (int) ($evaluation->nlateam ?? 0);
            $latePm = (int) ($evaluation->nlatepm ?? 0);
            $undertimeAm = (int) ($evaluation->nlateoutam ?? 0);
            $undertimePm = (int) ($evaluation->nlateoutpm ?? 0);

            // Match the web Form 48 correction for an erroneous PM biometric
            // pair between 12:00 and 12:59. Approved OB, travel pass, and
            // holidays suppress that correction exactly as on the web page.
            $punches = $printPunches[$date] ?? [];
            $noonPair = $this->isNoonHourAfternoonPair(
                $punches['pmin'] ?? null,
                $punches['pmout'] ?? null,
            );
            $obCoverage = $approvedOb[$date] ?? null;
            $hasApprovedObCoverage = $obCoverage !== null
                && (($obCoverage['full'] ?? false)
                    || ($obCoverage['am'] ?? false)
                    || ($obCoverage['pm'] ?? false));
            if ($noonPair && ! isset($travelPassDates[$date])
                && ! $hasApprovedObCoverage && ! isset($holidayDates[$date])) {
                $latePm = 0;
                $undertimePm = 0;
            }

            // The web DTR treats approved Travel Pass dates as authorized
            // absence and excludes their late/undertime from the totals.
            if (isset($travelPassDates[$date])) {
                $lateAm = 0;
                $latePm = 0;
                $undertimeAm = 0;
                $undertimePm = 0;
            }

            $daily[$date] = [
                'date' => $date,
                'late_minutes' => $lateAm + $latePm,
                'undertime_minutes' => $undertimeAm + $undertimePm,
            ];
        }

        if ($daily === []) {
            return $unavailable;
        }

        return [
            'available' => true,
            'late_minutes' => array_sum(array_column($daily, 'late_minutes')),
            'undertime_minutes' => array_sum(array_column($daily, 'undertime_minutes')),
            'evaluated_days' => count($daily),
            'daily' => array_values($daily),
        ];
    }

    /** @return array<string, array{pmin: mixed, pmout: mixed}> */
    private function printPunches(int $dtrEmployeeId, string $from, string $to): array
    {
        $table = Schema::hasTable('dtrrecprint')
            ? 'dtrrecprint'
            : (Schema::hasTable('dtrrec') ? 'dtrrec' : 'dtrrecord');
        if (! Schema::hasTable($table)) {
            return [];
        }

        $employeeColumn = $this->firstColumn($table, ['emid', 'emdtrid']);
        $dateColumn = $this->firstColumn($table, ['dtrdate', 'ddate', 'datefile']);
        if ($employeeColumn === null || $dateColumn === null
            || ! Schema::hasColumn($table, 'pmin') || ! Schema::hasColumn($table, 'pmout')) {
            return [];
        }

        $rows = DB::table($table)
            ->where($employeeColumn, $dtrEmployeeId)
            ->whereBetween($dateColumn, [$from, $to])
            ->orderBy($dateColumn)
            ->get([$dateColumn . ' as dtr_date', 'pmin', 'pmout']);

        $result = [];
        foreach ($rows as $row) {
            $date = $this->dateKey($row->dtr_date ?? null);
            if ($date !== '') {
                $result[$date] = ['pmin' => $row->pmin, 'pmout' => $row->pmout];
            }
        }

        return $result;
    }

    /**
     * Match the web DTR's approved OB coverage map. An OB with no explicit
     * half-day time pair covers the full day; AM/PM pairs are merged across
     * multiple records for the same employee/date.
     *
     * @return array<string, array{full: bool, am: bool, pm: bool}>
     */
    private function approvedOfficialBusinessCoverage(int $dtrEmployeeId, string $from, string $to): array
    {
        if (! Schema::hasTable('obtimerec')) {
            return [];
        }

        $employeeColumn = $this->firstColumn('obtimerec', ['emdtrid', 'emid']);
        $dateColumn = $this->firstColumn('obtimerec', ['ddate', 'dtrdate', 'datefile']);
        if ($employeeColumn === null || $dateColumn === null
            || ! Schema::hasColumn('obtimerec', 'typerec')
            || ! Schema::hasColumn('obtimerec', 'tinam')
            || ! Schema::hasColumn('obtimerec', 'toutam')
            || ! Schema::hasColumn('obtimerec', 'tinpm')
            || ! Schema::hasColumn('obtimerec', 'toutpm')) {
            return [];
        }

        $hasRecordType = Schema::hasColumn('obtimerec', 'obtype');
        $hasHeaderType = Schema::hasTable('obtime')
            && Schema::hasColumn('obtime', 'obtype')
            && Schema::hasColumn('obtimerec', 'obtimeid');
        if (! $hasRecordType && ! $hasHeaderType) {
            return [];
        }

        $query = DB::table('obtimerec as obr')
            ->where('obr.' . $employeeColumn, $dtrEmployeeId)
            ->where('obr.typerec', 1)
            ->whereBetween('obr.' . $dateColumn, [$from, $to]);

        if ($hasHeaderType) {
            $query->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
                ->where(function ($builder) use ($hasRecordType): void {
                    if ($hasRecordType) {
                        $builder->where('obr.obtype', 1);
                    }
                    $method = $hasRecordType ? 'orWhere' : 'where';
                    $builder->{$method}('ob.obtype', 1);
                });
        } else {
            $query->where('obr.obtype', 1);
        }

        $coverageByDate = [];
        foreach ($query->get([
            'obr.' . $dateColumn . ' as ob_date',
            'obr.tinam', 'obr.toutam', 'obr.tinpm', 'obr.toutpm',
        ]) as $row) {
            $date = $this->dateKey($row->ob_date ?? null);
            if ($date === '') {
                continue;
            }

            $hasAm = $this->hasOfficialBusinessTimePair($row->tinam ?? null, $row->toutam ?? null);
            $hasPm = $this->hasOfficialBusinessTimePair($row->tinpm ?? null, $row->toutpm ?? null);
            $current = $coverageByDate[$date] ?? ['full' => false, 'am' => false, 'pm' => false];
            if (! $hasAm && ! $hasPm) {
                $current['full'] = true;
            } else {
                $current['am'] = $current['am'] || $hasAm;
                $current['pm'] = $current['pm'] || $hasPm;
                $current['full'] = $current['full'] || ($current['am'] && $current['pm']);
            }
            $coverageByDate[$date] = $current;
        }

        return $coverageByDate;
    }

    /** @return array<string, true> */
    private function approvedTravelPassDates(int $dtrEmployeeId, string $from, string $to): array
    {
        if (! Schema::hasTable('obtimerec') || ! Schema::hasTable('obtime')
            || ! Schema::hasColumn('obtime', 'travel_pass_id')
            || ! Schema::hasColumn('obtime', 'id')
            || ! Schema::hasColumn('obtimerec', 'obtimeid')) {
            return [];
        }

        $employeeColumn = $this->firstColumn('obtimerec', ['emdtrid', 'emid']);
        $dateColumn = $this->firstColumn('obtimerec', ['ddate', 'dtrdate', 'datefile']);
        if ($employeeColumn === null || $dateColumn === null) {
            return [];
        }

        $query = DB::table('obtimerec as obr')
            ->join('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
            ->where('obr.' . $employeeColumn, $dtrEmployeeId)
            ->whereNotNull('ob.travel_pass_id')
            ->whereBetween('obr.' . $dateColumn, [$from, $to]);

        $hasRecordType = Schema::hasColumn('obtimerec', 'obtype');
        $hasHeaderType = Schema::hasColumn('obtime', 'obtype');
        if ($hasRecordType && $hasHeaderType) {
            $query->where(fn ($builder) => $builder->where('obr.obtype', 1)->orWhere('ob.obtype', 1));
        } elseif ($hasRecordType) {
            $query->where('obr.obtype', 1);
        } elseif ($hasHeaderType) {
            $query->where('ob.obtype', 1);
        } else {
            return [];
        }

        $dates = [];
        foreach ($query->pluck('obr.' . $dateColumn) as $value) {
            $date = $this->dateKey($value);
            if ($date !== '') {
                $dates[$date] = true;
            }
        }

        return $dates;
    }

    /** @return array<string, true> */
    private function holidayDates(?int $branchId, string $from, string $to): array
    {
        if (! Schema::hasTable('holiday') || ! Schema::hasColumn('holiday', 'ddate')
            || ! Schema::hasColumn('holiday', 'branchhol')) {
            return [];
        }

        $dates = [];
        $rows = DB::table('holiday')
            ->whereBetween('ddate', [$from, $to])
            ->whereIn('branchhol', array_values(array_unique([0, $branchId ?? 0])))
            ->orderByDesc('branchhol')
            ->pluck('ddate');

        foreach ($rows as $value) {
            $date = $this->dateKey($value);
            if ($date !== '') {
                $dates[$date] = true;
            }
        }

        return $dates;
    }

    private function isNoonHourAfternoonPair(mixed $pmIn, mixed $pmOut): bool
    {
        if (! $this->isActualPunch($pmIn) || ! $this->isActualPunch($pmOut)) {
            return false;
        }

        $in = $this->normalizedTime($pmIn);
        $out = $this->normalizedTime($pmOut);
        if ($in === null || $out === null) {
            return false;
        }

        $inMinute = ((int) substr($in, 0, 2) * 60) + (int) substr($in, 3, 2);
        $outMinute = ((int) substr($out, 0, 2) * 60) + (int) substr($out, 3, 2);

        return $inMinute >= 720 && $inMinute < 780 && $outMinute >= 720 && $outMinute < 780;
    }

    private function isActualPunch(mixed $value): bool
    {
        $normalized = strtoupper(trim((string) ($value ?? '')));

        return $normalized !== ''
            && ! in_array($normalized, ['0', '00:00', '00:00:00', 'OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'], true);
    }

    private function hasOfficialBusinessTimePair(mixed $in, mixed $out): bool
    {
        return $this->normalizedOfficialBusinessTime($in) !== null
            && $this->normalizedOfficialBusinessTime($out) !== null;
    }

    private function normalizedOfficialBusinessTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '' || $raw === '0') {
            return null;
        }

        $time = $this->normalizedTime($raw);

        return $time === null || $time === '00:00:00' ? null : $time;
    }

    private function normalizedTime(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '' || $raw === '0' || $raw === '00:00:00') {
            return null;
        }

        $timestamp = strtotime($raw);
        if ($timestamp === false) {
            return null;
        }

        $time = date('H:i:s', $timestamp);

        return $time === '00:00:00' ? null : $time;
    }

    private function firstColumn(string $table, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (Schema::hasColumn($table, $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function dateKey(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return '';
        }

        $timestamp = strtotime($raw);

        return $timestamp === false ? '' : date('Y-m-d', $timestamp);
    }
}
