<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeaveDurationService
{
    public const WHOLE_DAY = 'whole_day';
    public const FIRST_HALF = 'first_half';
    public const SECOND_HALF = 'second_half';

    /** @var array<int, string> */
    private const HALF_DAY_TYPES = [
        'Vacation Leave',
        'Sick Leave',
        'Forced Leave',
        'Service Incentive Leave',
        'Others',
    ];

    public function normalize(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            self::FIRST_HALF, 'am', 'half_day_am' => self::FIRST_HALF,
            self::SECOND_HALF, 'pm', 'half_day_pm' => self::SECOND_HALF,
            default => self::WHOLE_DAY,
        };
    }

    public function label(mixed $value): string
    {
        return match ($this->normalize($value)) {
            self::FIRST_HALF => 'Half Day - First Half (AM)',
            self::SECOND_HALF => 'Half Day - Second Half (PM)',
            default => 'Whole Day',
        };
    }

    public function isHalf(mixed $value): bool
    {
        return in_array($this->normalize($value), [self::FIRST_HALF, self::SECOND_HALF], true);
    }

    public function units(mixed $value): float
    {
        return $this->isHalf($value) ? 0.5 : 1.0;
    }

    public function validate(string $leaveType, mixed $durationType, string $from, string $to): string
    {
        $durationType = $this->normalize($durationType);
        $fromDate = CarbonImmutable::parse($from)->toDateString();
        $toDate = CarbonImmutable::parse($to)->toDateString();

        if ($this->isHalf($durationType) && $fromDate !== $toDate) {
            throw ValidationException::withMessages([
                'inclusive_to' => 'Half-day leave must use one leave date. Multi-day leave remains whole-day only.',
            ]);
        }

        if ($this->isHalf($durationType) && ! in_array($leaveType, self::HALF_DAY_TYPES, true)) {
            throw ValidationException::withMessages([
                'duration_type' => 'Half-day leave is available for Vacation Leave, Sick Leave, Forced Leave, Service Incentive Leave, and Others.',
            ]);
        }

        return $durationType;
    }

    /** @return array<int, array{key:string,in:mixed,out:mixed}> */
    public function segments(array $schedule): array
    {
        $segments = [];
        foreach ([
            ['key' => 'am', 'in' => $schedule['am_in'] ?? null, 'out' => $schedule['am_out'] ?? null],
            ['key' => 'pm', 'in' => $schedule['pm_in'] ?? null, 'out' => $schedule['pm_out'] ?? null],
        ] as $segment) {
            if ($this->validTime($segment['in']) && $this->validTime($segment['out'])) {
                $segments[] = $segment;
            }
        }

        return $segments;
    }

    /** @return array{key:string,in:mixed,out:mixed}|null */
    public function selectedSegment(array $schedule, mixed $durationType): ?array
    {
        if (! $this->isHalf($durationType)) {
            return null;
        }

        $segments = $this->segments($schedule);
        $index = $this->normalize($durationType) === self::FIRST_HALF ? 0 : 1;

        return $segments[$index] ?? null;
    }

    public function displayForLeave(?LeaveFile $leave): array
    {
        $duration = $this->normalize($leave?->duration_type ?? self::WHOLE_DAY);

        return [
            'duration_type' => $duration,
            'duration_label' => $this->label($duration),
            'is_half_day' => $this->isHalf($duration),
        ];
    }

    /**
     * Phase 1 uses one active request per employee/date. Terminal requests do
     * not block a new filing; approved pending/active workflow rows do.
     */
    public function assertNoActiveOverlap(int $employeeId, string $from, string $to, ?int $excludeId = null): void
    {
        if (! Schema::hasTable('leavefile')) {
            return;
        }

        $query = LeaveFile::query()
            ->where('emid', $employeeId)
            ->whereDate('dincfdate', '<=', $to)
            ->whereDate('dinctdate', '>=', $from)
            ->where(function ($status): void {
                $status->whereNull('apprec')->orWhereIn('apprec', [0, 1]);
            })
            ->where(function ($status): void {
                $status->whereNull('hrrev')->orWhereIn('hrrev', [0, 1]);
            });

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        if ($query->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([
                'inclusive_from' => 'An active Leave request already covers this date. AM and PM cannot be filed as separate requests in Phase 1.',
            ]);
        }
    }

    private function validTime(mixed $value): bool
    {
        $value = trim((string) $value);

        return $value !== '' && ! in_array($value, ['0', '00:00', '00:00:00'], true);
    }
}
