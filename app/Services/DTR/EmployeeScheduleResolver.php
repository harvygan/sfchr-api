<?php

declare(strict_types=1);

namespace App\Services\DTR;

use App\Models\EmployeeModel;
use App\Models\EmSched;
use App\Models\SchedSpecial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

class EmployeeScheduleResolver
{
    private const DEFAULT_WEEKLY_TIMES = [
        'am_in' => '08:00:00',
        'am_out' => '12:00:00',
        'pm_in' => '13:00:00',
        'pm_out' => '17:00:00',
    ];

    /** @var array<int, bool> */
    private array $weeklyScheduleHistory = [];

    public function resolve(EmployeeModel $employee, string $date): array
    {
        $day = CarbonImmutable::parse($date);
        $monthly = null;
        if (Schema::hasTable('schedspecial') && Schema::hasTable('schedspecialdet')) {
            $monthly = SchedSpecial::query()
                ->with(['details' => fn ($query) => $query->whereDate('specdate', $day->toDateString())])
                ->where('emid', (string) $employee->dtrid)
                ->where('lmnth', $day->month)
                ->where('lyr', $day->year)
                ->first();
        }

        $detail = $monthly?->details->first();
        if ($monthly && $monthly->is_active && $detail && ($monthly->initialized_from_weekly_at !== null || $detail->day_type !== null)) {
            return $this->normalize([
                'source' => 'monthly',
                'day_type' => $detail->day_type ?: 'rest',
                'is_overnight' => (bool) $detail->is_overnight,
                'am_in' => $detail->amintime,
                'am_out' => $detail->amouttime,
                'pm_in' => $detail->pmintime,
                'pm_out' => $detail->pmouttime,
            ]);
        }

        return $this->resolveWeekly($employee, $date);
    }

    public function resolveWeekly(EmployeeModel $employee, string $date): array
    {
        $day = CarbonImmutable::parse($date);
        if (! Schema::hasTable('emsched')) {
            return $this->normalize(['source' => 'weekly', 'day_type' => 'rest']);
        }

        $row = EmSched::effectiveWeeklySchedule((int) $employee->id, $day)
            ->first(fn (EmSched $schedule): bool => (int) $schedule->sday === $day->isoWeekday());

        if (! $row) {
            if (! $this->hasWeeklyScheduleHistory($employee)) {
                // Match SFCHR's DTR schedule editor defaults only for an
                // employee who has never had weekly schedule rows saved.
                return $this->normalize(array_merge([
                    'source' => 'weekly',
                    'day_type' => 'work',
                ], self::DEFAULT_WEEKLY_TIMES));
            }

            return $this->normalize(['source' => 'weekly', 'day_type' => 'rest']);
        }

        return $this->normalize([
            'source' => 'weekly',
            'day_type' => $this->hasAnyTime([$row->sinam, $row->soutam, $row->sinpm, $row->soutpm]) ? 'work' : 'rest',
            'am_in' => $row->sinam,
            'am_out' => $row->soutam,
            'pm_in' => $row->sinpm,
            'pm_out' => $row->soutpm,
        ]);
    }

    public function hasWeeklySchedule(EmployeeModel $employee, string $date): bool
    {
        if (! Schema::hasTable('emsched')) {
            return false;
        }

        $day = CarbonImmutable::parse($date);

        return self::scheduleForDate($employee, $day) !== null;
    }

    private function hasWeeklyScheduleHistory(EmployeeModel $employee): bool
    {
        $employeeId = (int) $employee->id;
        if (! array_key_exists($employeeId, $this->weeklyScheduleHistory)) {
            $this->weeklyScheduleHistory[$employeeId] = EmSched::query()
                ->where('emid', $employeeId)
                ->exists();
        }

        return $this->weeklyScheduleHistory[$employeeId];
    }

    private static function scheduleForDate(EmployeeModel $employee, CarbonImmutable $date): ?EmSched
    {
        return EmSched::effectiveWeeklySchedule((int) $employee->id, $date)
            ->first(fn (EmSched $schedule): bool => (int) $schedule->sday === $date->isoWeekday());
    }

    public function monthSnapshot(EmployeeModel $employee, int $year, int $month): array
    {
        $cursor = CarbonImmutable::create($year, $month, 1);
        $result = [];

        for ($day = 1; $day <= $cursor->daysInMonth; $day++) {
            $date = $cursor->setDay($day)->toDateString();
            $result[$date] = $this->resolveWeekly($employee, $date);
        }

        return $result;
    }

    private function normalize(array $schedule): array
    {
        $allowMidnight = ($schedule['source'] ?? null) === 'monthly'
            && ($schedule['day_type'] ?? null) === 'work';
        $times = [
            'am_in' => $this->normalizeTime($schedule['am_in'] ?? null, $allowMidnight),
            'am_out' => $this->normalizeTime($schedule['am_out'] ?? null, $allowMidnight),
            'pm_in' => $this->normalizeTime($schedule['pm_in'] ?? null, $allowMidnight),
            'pm_out' => $this->normalizeTime($schedule['pm_out'] ?? null, $allowMidnight),
        ];
        $dayType = ($schedule['day_type'] ?? null) === 'work'
            && collect($times)->contains(fn ($value): bool => $value !== null) ? 'work' : 'rest';
        $overnight = $dayType === 'work' && ($this->pairIsOvernight($times['am_in'], $times['am_out'])
            || $this->pairIsOvernight($times['pm_in'], $times['pm_out']));

        return array_merge([
            'source' => $schedule['source'] ?? 'weekly',
            'day_type' => $dayType,
            'is_rest_day' => $dayType === 'rest',
            'is_overnight' => (bool) ($schedule['is_overnight'] ?? false) || $overnight,
        ], $dayType === 'rest' ? array_fill_keys(array_keys($times), null) : $times);
    }

    private function hasAnyTime(array $values): bool
    {
        return collect($values)->contains(fn ($value): bool => $this->normalizeTime($value) !== null);
    }

    private function pairIsOvernight(?string $start, ?string $end): bool
    {
        return $start !== null && $end !== null && strcmp($end, $start) < 0;
    }

    private function normalizeTime(mixed $value, bool $allowMidnight = false): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0' || (! $allowMidnight && in_array($value, ['00:00', '00:00:00'], true))) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('H:i:s', $timestamp);
    }
}
