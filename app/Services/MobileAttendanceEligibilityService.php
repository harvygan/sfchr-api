<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Services\DTR\DtrOtEvaluationService;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class MobileAttendanceEligibilityService
{
    public function __construct(
        private readonly EmployeeScheduleResolver $schedules,
        private readonly DtrOtEvaluationService $overtime,
    ) {}

    /**
     * The mobile app sends a generic in/out action. Resolve its regular DTR
     * field here from the employee's effective schedule and existing punches.
     * Overtime punches remain outside the mobile punch workflow.
     *
     * @return array<string, mixed>
     */
    public function snapshot(
        EmployeeModel $employee,
        ?DateTimeInterface $at = null,
        ?object $row = null,
    ): array {
        $at = $at === null
            ? CarbonImmutable::now()
            : CarbonImmutable::instance($at);
        $date = $at->toDateString();
        $time = $at->format('H:i:s');
        $row ??= DB::table('dtrrec')
            ->where('emid', (string) $employee->dtrid)
            ->whereDate('dtrdate', $date)
            ->first();

        $schedule = $this->schedules->resolve($employee, $date);
        $windows = $this->overtime->approvedWindowsForMobile($employee, $date);
        $overtimeAuthorized = $windows !== [];

        $hasAmSchedule = $schedule['am_in'] !== null || $schedule['am_out'] !== null;
        $hasPmSchedule = $schedule['pm_in'] !== null || $schedule['pm_out'] !== null;
        $amIn = MobileAttendancePunchRules::hasRecordedPunch($row->amin ?? null);
        $amOut = MobileAttendancePunchRules::hasRecordedPunch($row->amout ?? null);
        $pmIn = MobileAttendancePunchRules::hasRecordedPunch($row->pmin ?? null);
        $pmOut = MobileAttendancePunchRules::hasRecordedPunch($row->pmout ?? null);

        $period = null;
        $nextAction = null;
        $targetField = null;

        // An open scheduled session must be closed before another one starts.
        if ($amIn && ! $amOut) {
            [$period, $nextAction, $targetField] = ['am', 'out', 'amout'];
        } elseif ($pmIn && ! $pmOut) {
            [$period, $nextAction, $targetField] = ['pm', 'out', 'pmout'];
        } else {
            $amCutoff = $schedule['am_out'];
            $amStart = $schedule['am_in'];
            $pmStart = $schedule['pm_in'];
            $pmEnd = $schedule['pm_out'];
            $pastAmCutoff = $hasAmSchedule
                && $amCutoff !== null
                && strcmp($time, $amCutoff) > 0;

            // A generic Time In is only available inside the assigned session.
            // Do not open PM at the AM cutoff when the employee has a later
            // configured PM start time.
            $canStartPm = $hasPmSchedule
                && ! $pmIn
                && ! $pmOut
                && ($pmStart !== null
                    ? strcmp($time, $pmStart) >= 0
                    : (! $hasAmSchedule || $pastAmCutoff))
                && ($pmEnd === null || strcmp($time, $pmEnd) <= 0);

            if ($canStartPm) {
                [$period, $nextAction, $targetField] = ['pm', 'in', 'pmin'];
            } elseif ($hasAmSchedule
                && ! $amIn
                && ! $amOut
                && ! $pmIn
                && ! $pmOut
                && ($amStart === null || strcmp($time, $amStart) >= 0)
                && ($amCutoff === null || strcmp($time, $amCutoff) <= 0)) {
                [$period, $nextAction, $targetField] = ['am', 'in', 'amin'];
            }
        }

        $outstanding = $amIn && ! $amOut
            ? 'am'
            : ($pmIn && ! $pmOut ? 'pm' : null);

        // Keep the currently relevant or most recent regular session visible
        // even when no action is available. This controls display only.
        $displayPeriod = $period;
        if ($displayPeriod === null) {
            if ($pmIn || $pmOut || ($hasPmSchedule && ($amOut || ! $hasAmSchedule))) {
                $displayPeriod = 'pm';
            } elseif ($hasAmSchedule) {
                $displayPeriod = 'am';
            } elseif ($hasPmSchedule) {
                $displayPeriod = 'pm';
            }
        }

        $hasAnyPunch = $amIn || $amOut || $pmIn || $pmOut;
        $allScheduledSessionsComplete = (! $hasAmSchedule || ($amIn && $amOut))
            && (! $hasPmSchedule || ($pmIn && $pmOut));
        $attendanceStatus = match (true) {
            ! $hasAmSchedule && ! $hasPmSchedule => 'unavailable',
            $allScheduledSessionsComplete => 'complete',
            $nextAction === 'out' => 'in_progress',
            $nextAction === 'in' && $hasAnyPunch => 'in_progress',
            $nextAction === 'in' => 'not_started',
            default => 'waiting',
        };

        $scheduleWindowStatus = match (true) {
            ! $hasAmSchedule && ! $hasPmSchedule => 'rest_day',
            $nextAction === 'out' => 'in_progress',
            $nextAction === 'in' => 'open',
            $schedule['is_overnight'] => 'overnight',
            $schedule['am_out'] !== null
                && $schedule['pm_in'] !== null
                && strcmp($time, $schedule['am_out']) > 0
                && strcmp($time, $schedule['pm_in']) < 0 => 'between_sessions',
            ($schedule['am_in'] ?? $schedule['pm_in']) !== null
                && strcmp($time, $schedule['am_in'] ?? $schedule['pm_in']) < 0 => 'before_shift',
            ($schedule['pm_out'] ?? $schedule['am_out']) !== null
                && strcmp($time, $schedule['pm_out'] ?? $schedule['am_out']) > 0 => 'after_hours',
            default => 'closed',
        };

        $pmEnd = $schedule['pm_out'];
        $lateCurrentWork = $pmIn
            && ! $pmOut
            && $pmEnd !== null
            && strcmp($time, $pmEnd) > 0
            && ! $this->timeIsCoveredByApprovedWindow($windows, $time);
        $lateRecordedPmOut = $pmOut
            && $pmEnd !== null
            && strcmp((string) $row->pmout, $pmEnd) > 0
            && ! $this->timeIsCoveredByApprovedWindow($windows, (string) $row->pmout);

        return [
            'attendance_date' => $date,
            'server_time' => $time,
            'current_period' => $displayPeriod,
            'punch_period' => $displayPeriod,
            'next_action' => $nextAction,
            'target_field' => $targetField,
            'attendance_status' => $attendanceStatus,
            'schedule_window_status' => $scheduleWindowStatus,
            'regular_schedule' => [
                'source' => $schedule['source'],
                'day_type' => $schedule['day_type'],
                'is_rest_day' => $schedule['is_rest_day'],
                'is_overnight' => $schedule['is_overnight'],
                'am_in' => $schedule['am_in'],
                'am_out' => $schedule['am_out'],
                'pm_in' => $schedule['pm_in'],
                'pm_out' => $schedule['pm_out'],
            ],
            'overtime_authorized' => $overtimeAuthorized,
            'overtime_visible' => false,
            'overtime_request_required' => $lateCurrentWork || $lateRecordedPmOut,
            'outstanding_period' => $outstanding,
        ];
    }

    /** @param array<int, array{0: mixed, 1: mixed}> $windows */
    private function timeIsCoveredByApprovedWindow(array $windows, string $time): bool
    {
        foreach ($windows as [$start, $end]) {
            $start = (string) $start;
            $end = (string) $end;
            if (strcmp($end, $start) < 0) {
                if (strcmp($time, $start) >= 0 || strcmp($time, $end) <= 0) {
                    return true;
                }
            } elseif (strcmp($time, $start) >= 0 && strcmp($time, $end) <= 0) {
                return true;
            }
        }

        return false;
    }
}
