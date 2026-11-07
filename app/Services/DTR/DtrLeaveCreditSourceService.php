<?php

declare(strict_types=1);

namespace App\Services\DTR;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Resolves the exact attendance incident used by a DTR Leave Credit post.
 *
 * Period totals remain useful for Salary posting and reporting, but they are
 * not a safe source identity for a Leave Credit conversion.  This service is
 * deliberately date/row based so both DTR screens use the same authority.
 */
final class DtrLeaveCreditSourceService
{
    public function __construct(
        private readonly EmployeeScheduleResolver $scheduleResolver,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolve(EmployeeModel $employee, int $dtrRecordId, bool $lock = false): ?array
    {
        $query = DtrRec::query()
            ->whereKey($dtrRecordId)
            ->where('emid', (string) $employee->dtrid);

        if ($lock) {
            $query->lockForUpdate();
        }

        $record = $query->first();
        if (! $record) {
            return null;
        }

        return $this->mapRecord($employee, $record);
    }

    /**
     * Return exact, positive late/undertime incidents in a period.  No date
     * is selected implicitly when more than one incident is available.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(EmployeeModel $employee, string $from, string $to): Collection
    {
        return DtrRec::query()
            ->where('emid', (string) $employee->dtrid)
            ->whereBetween('dtrdate', [$from, $to])
            ->orderBy('dtrdate')
            ->orderBy('id')
            ->get()
            ->map(fn (DtrRec $record): ?array => $this->mapRecord($employee, $record))
            ->filter(fn (?array $source): bool => $source !== null && (int) $source['late_minutes'] > 0)
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function mapRecord(EmployeeModel $employee, DtrRec $record): ?array
    {
        $sourceDate = CarbonImmutable::parse((string) $record->dtrdate)->toDateString();
        $evaluation = EvalTime::query()
            ->backedByFinalDtr()
            ->latestPerEmployeeDate()
            ->where('emdtrid', (string) $employee->dtrid)
            ->whereDate('ddate', $sourceDate)
            ->orderByDesc('id')
            ->first();

        $lateMinutes = $evaluation
            ? (int) ($evaluation->nlateam ?? 0)
                + (int) ($evaluation->nlateoutam ?? 0)
                + (int) ($evaluation->nlatepm ?? 0)
                + (int) ($evaluation->nlateoutpm ?? 0)
            : 0;

        $undertimeMinutes = $evaluation
            ? (int) ($evaluation->nlateoutam ?? 0) + (int) ($evaluation->nlateoutpm ?? 0)
            : 0;
        $schedule = $this->scheduleResolver->resolve($employee, $sourceDate);
        $scheduledMinutes = $this->scheduledWorkdayMinutes($schedule);

        return [
            'dtr_record_id' => (int) $record->getKey(),
            'source_date' => $sourceDate,
            'late_minutes' => max(0, $lateMinutes),
            'undertime_minutes' => max(0, $undertimeMinutes),
            'scheduled_workday_minutes' => $scheduledMinutes,
            'schedule' => $schedule,
            'is_rest_day' => (bool) ($schedule['is_rest_day'] ?? false),
        ];
    }

    private function scheduledWorkdayMinutes(array $schedule): ?int
    {
        if (($schedule['is_rest_day'] ?? false) === true) {
            return null;
        }

        $minutes = 0;
        foreach ([['am_in', 'am_out'], ['pm_in', 'pm_out']] as [$start, $end]) {
            $from = $this->minutesOfDay($schedule[$start] ?? null);
            $to = $this->minutesOfDay($schedule[$end] ?? null);
            if ($from === null || $to === null) {
                continue;
            }
            if ($to < $from) {
                $to += 24 * 60;
            }
            $minutes += max(0, $to - $from);
        }

        return $minutes > 0 ? $minutes : null;
    }

    private function minutesOfDay(mixed $time): ?int
    {
        $value = trim((string) ($time ?? ''));
        if ($value === '') {
            return null;
        }

        $parts = explode(':', $value);
        if (count($parts) < 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
            return null;
        }

        return ((int) $parts[0] * 60) + (int) $parts[1];
    }
}
