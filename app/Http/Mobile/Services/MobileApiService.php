<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services;

use App\Services\Leave\LeaveDurationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MobileApiService
{
    public function employee(?int $id = null, ?string $code = null): ?object
    {
        $query = DB::table('employee');
        if ($id) {
            $query->where('id', $id);
        } elseif ($code) {
            $query->where('ecode', trim($code));
        } else {
            return null;
        }

        return $query->first(['id', 'dtrid', 'ecode', 'fname', 'mname', 'lname', 'branch']);
    }

    public function resolve(array $input): array
    {
        $id = filter_var($input['emid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $code = trim((string) ($input['ecode'] ?? '')) ?: null;
        $employee = $this->employee($id, $code);

        return [
            'employee' => $employee,
            'emid' => $employee?->id ? (int) $employee->id : null,
            'ecode' => trim((string) ($employee?->ecode ?? $code ?? '')),
            'dtrid' => $employee?->dtrid ? (int) $employee->dtrid : null,
        ];
    }

    public function name(?object $employee): string
    {
        return trim(implode(' ', array_filter([
            trim((string) ($employee->fname ?? '')),
            trim((string) ($employee->mname ?? '')),
            trim((string) ($employee->lname ?? '')),
        ]))) ?: 'Employee';
    }

    public function dtrRow(int $dtrid, ?string $date = null): ?object
    {
        $q = DB::table('dtrrec')->where('emid', $dtrid);
        if ($date) {
            $q->whereDate('dtrdate', $date);
        }

        return $q->orderByDesc('dtrdate')->orderBy('id')->first([
            'emid', 'device_id', DB::raw("DATE_FORMAT(DATE(dtrdate), '%Y-%m-%d') AS dtrdate"),
            'amin', 'amout', 'pmin', 'pmout', 'otin', 'otout', 'auth_method', 'biometric_type',
            DB::raw("CASE WHEN onsite = 1 THEN CONCAT(location, '||ON_SITE') ELSE location END AS location"),
        ]);
    }

    public function branchForEmployee(int $employeeId): ?object
    {
        return DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->where('e.id', $employeeId)
              ->first(['b.id', 'b.code', 'b.name', 'b.address', 'b.headid', 'b.emplat', 'b.emplng',
                  ...array_map(fn (string $field) => Schema::hasColumn('combranch', $field) ? "b.{$field}" : DB::raw("NULL as {$field}"), ['geofence_radius', 'geofence_unit', 'geofence_shape', 'geofence_polygon'])]);
    }

    public function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function cleanLocation(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        $value = preg_replace('/^[A-Z0-9]+\+[A-Z0-9]+\s*/i', '', $value) ?? $value;
        $parts = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
        if (count($parts) >= 4) $parts = array_slice($parts, -4);
        return trim(preg_replace('/\s+/', ' ', implode(', ', $parts)) ?? '') ?: null;
    }

    public function now(): array
    {
        return [now()->format('Y-m-d'), now()->format('H:i:s')];
    }

    /** Same approval rule used by LeaveFile::isApproved(). */
    public function approvedLeaveDates(int $employeeId, string $from, string $to): array
    {
        return collect($this->approvedLeaveDetails($employeeId, $from, $to))
            ->pluck('date')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Returns approved leave coverage with the Phase 1 duration metadata.
     * Legacy installations without duration_type remain whole-day compatible.
     *
     * @return array<int, array{date: string, duration_type: string, duration_label: string}>
     */
    public function approvedLeaveDetails(int $employeeId, string $from, string $to): array
    {
        $hasDuration = Schema::hasColumn('leavefile', 'duration_type');
        $columns = ['dincfdate', 'dinctdate'];
        if ($hasDuration) {
            $columns[] = 'duration_type';
        }

        return DB::table('leavefile')
            ->where('emid', $employeeId)
            ->whereDate('dincfdate', '<=', $to)
            ->whereDate('dinctdate', '>=', $from)
            ->where(function ($query) {
                $query->where('apprec', 1)
                    ->orWhereRaw('(COALESCE(appday, 0) + COALESCE(appwpay, 0) + COALESCE(appother, 0)) > 0');
            })
            ->get($columns)
            ->flatMap(function (object $leave): array {
                $start = \Carbon\Carbon::parse($leave->dincfdate);
                $end = \Carbon\Carbon::parse($leave->dinctdate);
                $dates = [];
                $durationType = app(LeaveDurationService::class)->normalize(
                    $leave->duration_type ?? LeaveDurationService::WHOLE_DAY
                );
                $durationLabel = app(LeaveDurationService::class)->label($durationType);
                for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                    $dates[] = [
                        'date' => $date->toDateString(),
                        'duration_type' => $durationType,
                        'duration_label' => $durationLabel,
                    ];
                }
                return $dates;
            })
            ->unique(fn (array $leave): string => $leave['date'] . '|' . $leave['duration_type'])
            ->values()
            ->all();
    }

    /** Returns employee ids with an approved leave covering the given date. */
    public function employeesOnLeave(string $date): array
    {
        return DB::table('leavefile')
            ->whereDate('dincfdate', '<=', $date)
            ->whereDate('dinctdate', '>=', $date)
            ->where(function ($query) {
                $query->where('apprec', 1)
                    ->orWhereRaw('(COALESCE(appday, 0) + COALESCE(appwpay, 0) + COALESCE(appother, 0)) > 0');
            })
            ->pluck('emid')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
