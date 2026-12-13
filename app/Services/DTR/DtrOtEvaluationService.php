<?php

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Models\Ovtimerec;
use App\Models\Ovtimereq;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtrOtEvaluationService
{
    public function __construct(
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService
    ) {
    }

    public function evaluateEmployeeOt(string $employeeId, string $from, string $to): void
    {
        if (!Schema::hasTable('evaltime')) {
            throw new \RuntimeException('evaltime table not found.');
        }

        $employee = EmployeeModel::query()->where('dtrid', $employeeId)->first();
        if (!$employee) {
            return;
        }

        foreach ($this->dateRange($from, $to) as $date) {
            $row = DtrRec::query()
                ->where('emid', $employeeId)
                ->where('dtrdate', $date)
                ->first();

            // Re-read raw punches when available. The final DTR may cap an
            // unapproved late PM OUT at the regular schedule, while OT
            // approval still needs the original punch for overlap.
            $rawRow = $this->buildDtrRowFromMachineLogs($employeeId, $date);
            $row = $rawRow ?: $row;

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

    /** Return the same HR-approved, schedule-adjusted windows used by DTR evaluation. */
    public function approvedWindowsForMobile(EmployeeModel $employee, string $date): array
    {
        return $this->approvedOtWindowsForDate($employee, $date);
    }

    private function buildDtrRowFromMachineLogs(string $employeeId, string $date): ?DtrRec
    {
        if (!Schema::hasTable('dtrmac')) {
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
        $approvedWindows = $this->approvedOtWindowsForDate($employee, $date);
        if ($approvedWindows === []) {
            return 0;
        }

        $total = 0;
        $noonHourHalfDay = $row && $this->isNoonHourAfternoonPair($row->pmin, $row->pmout);
        foreach ($approvedWindows as $window) {
            $windowTotal = 0;

            if ($row) {
                if ($noonHourHalfDay) {
                    // Do not let the noon-hour half-day pattern block an
                    // otherwise approved and processed OT request.
                    $windowTotal = $this->windowMinutes($window[0], $window[1]);
                } else {
                    // Approved OT is a maximum window. Credit only time covered
                    // by actual punch pairs, so an early OUT shortens the result.
                    $windowTotal = $this->overlapMinutes($row->amin, $row->amout, $window[0], $window[1])
                        + $this->overlapMinutes($row->pmin, $row->pmout, $window[0], $window[1]);
                }

                if (
                    ! $noonHourHalfDay
                    && $windowTotal === 0
                    && ! $this->isActualPunch($row->pmout ?? null)
                    && $this->hasActualAttendancePunch($row)
                ) {
                    $windowTotal = $this->windowMinutes($window[0], $window[1]);
                }
            }

            if ($windowTotal > 0) {
                $total += $windowTotal;
            }
        }

        return max(0, (int) $total);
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

    private function isNoonHourAfternoonPair($pmIn, $pmOut): bool
    {
        if (! $this->isActualPunch($pmIn) || ! $this->isActualPunch($pmOut)) {
            return false;
        }

        $pmIn = $this->normalizeNullableTime($pmIn);
        $pmOut = $this->normalizeNullableTime($pmOut);
        if ($pmIn === null || $pmOut === null) {
            return false;
        }

        $pmInMinute = ((int) substr($pmIn, 0, 2) * 60) + (int) substr($pmIn, 3, 2);
        $pmOutMinute = ((int) substr($pmOut, 0, 2) * 60) + (int) substr($pmOut, 3, 2);

        return $pmInMinute >= 12 * 60 && $pmInMinute < 13 * 60
            && $pmOutMinute >= 12 * 60 && $pmOutMinute < 13 * 60;
    }

    private function isActualPunch(mixed $value): bool
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== ''
            && ! in_array($normalized, ['0', '00:00', '00:00:00', 'OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'], true);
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

}
