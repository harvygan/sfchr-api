<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\LeaveFile;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveScheduleReviewService
{
    public function __construct(
        private readonly LeaveWorkdayCalculator $workdayCalculator,
        private readonly EmployeeScheduleResolver $scheduleResolver,
    ) {
    }

    /**
     * Build the read-only schedule/DTR review used by employee, approver, and
     * HR views.  This service never creates an attendance or leave-DTR row.
     *
     * @return array{number_of_working_days:float,rows:array<int,array<string,mixed>>,dtr_effect:array<string,mixed>}
     */
    public function review(LeaveFile $leave): array
    {
        $employee = $leave->relationLoaded('employee')
            ? $leave->employee
            : EmployeeModel::query()->find($leave->emid);

        if (! $employee || ! $leave->dincfdate || ! $leave->dinctdate) {
            return [
                'number_of_working_days' => 0.0,
                'rows' => [],
                'dtr_effect' => $this->effectPayload($leave),
            ];
        }

        $from = CarbonImmutable::parse($leave->dincfdate)->toDateString();
        $to = CarbonImmutable::parse($leave->dinctdate)->toDateString();
        $durationService = app(LeaveDurationService::class);
        $durationType = $durationService->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        $durationLabel = $durationService->label($durationType);
        $workdayReview = $this->workdayCalculator->calculate($employee, $from, $to, $durationType);
        $actual = $this->actualDtrRows($employee, $from, $to);
        $evaluated = $this->evaluationRows($employee, $from, $to);
        $finalApproved = (int) ($leave->hrrev ?? 0) === 1;
        $disapproved = (int) ($leave->hrrev ?? 0) === 2;

        $rows = [];
        foreach ($workdayReview['days'] as $day) {
            $date = (string) $day['date'];
            $schedule = (array) ($day['schedule'] ?? []);
            $actualRow = $actual[$date] ?? null;
            $evaluation = $evaluated[$date] ?? null;
            $hasAttendance = $actualRow !== null && $this->hasPunches($actualRow);
            $dayType = $this->dayType($employee, $date, $day);
            $scheduleText = $this->scheduleText($schedule, $dayType);
            $currentStatus = $hasAttendance
                ? 'Actual DTR Exists'
                : ($actualRow !== null ? 'DTR Record Exists (No Punches)' : 'No Actual DTR Yet');

            if ($disapproved || $dayType !== 'Working Day') {
                $proposedEffect = 'No ordinary Leave DTR row';
            } elseif ($finalApproved) {
                $proposedEffect = $this->effectStatus($leave) === 'Applied'
                    ? 'Approved Leave — DTR Applied'
                    : 'Approved Leave — Legacy DTR recovery required';
            } else {
                $proposedEffect = 'Will be marked Leave after final HR approval';
            }

            if (! empty($durationType) && $durationType !== LeaveDurationService::WHOLE_DAY && $dayType === 'Working Day') {
                $proposedEffect .= ' (' . $durationLabel . ')';
            }

            if ($hasAttendance && $dayType === 'Working Day') {
                $proposedEffect .= ' · Actual attendance exists; review before approval';
            }

            $rows[] = [
                'date' => $date,
                'day' => (string) ($day['day'] ?? CarbonImmutable::parse($date)->format('D')),
                'schedule' => $scheduleText,
                'schedule_source' => (string) ($schedule['source'] ?? $day['schedule_source'] ?? 'weekly'),
                'day_type' => $dayType,
                'is_workday' => (bool) ($day['is_workday'] ?? false),
                'holiday' => (bool) ($day['holiday'] ?? false),
                'holiday_title' => $day['holiday_title'] ?? null,
                'actual_time_in' => $hasAttendance ? $this->firstTime($actualRow, ['amin', 'pmin']) : null,
                'actual_time_out' => $hasAttendance ? $this->lastTime($actualRow, ['pmout', 'amout']) : null,
                'current_dtr_status' => $currentStatus,
                'late_undertime_minutes' => $evaluation ? $this->evaluationMinutes($evaluation) : 0,
                'proposed_leave_effect' => $proposedEffect,
            ];
        }

        return [
            'number_of_working_days' => (float) $workdayReview['number_of_working_days'],
            'from' => $workdayReview['from'],
            'to' => $workdayReview['to'],
            'duration_type' => $durationType,
            'duration_label' => $durationLabel,
            'rows' => $rows,
            'dtr_effect' => $this->effectPayload($leave),
        ];
    }

    public function effectStatus(LeaveFile $leave): string
    {
        if ((int) ($leave->hrrev ?? 0) === 2) {
            return 'Not Applicable';
        }

        if ($this->ordinaryEffectExists($leave)) {
            return 'Applied';
        }

        if ((int) ($leave->hrrev ?? 0) !== 1) {
            return 'Pending HR Approval';
        }

        $hasFinalFunding = Schema::hasTable('leave_request_funding_allocations')
            && DB::table('leave_request_funding_allocations')
                ->where('leavefile_id', $leave->id)
                ->where('stage', 'final')
                ->where('status', 'active')
                ->exists();

        return $hasFinalFunding ? 'Pending DTR Effect' : 'Pending Legacy Recovery';
    }

    public function ordinaryEffectExists(LeaveFile $leave): bool
    {
        return Schema::hasTable('obtime')
            && DB::table('obtime')
                ->where('leavefile', $leave->id)
                ->where('typerec', 2)
                ->exists();
    }

    /** @return array<string,mixed> */
    private function effectPayload(LeaveFile $leave): array
    {
        $effect = null;
        $coveredDates = [];

        if (Schema::hasTable('obtime')) {
            $effect = DB::table('obtime')
                ->where('leavefile', $leave->id)
                ->where('typerec', 2)
                ->orderBy('id')
                ->first(['id', 'filingdate']);

            if ($effect && Schema::hasTable('obtimerec')) {
                $coveredDates = DB::table('obtimerec')
                    ->where('obtimeid', $effect->id)
                    ->where('typerec', 2)
                    ->where('obtype', 1)
                    ->orderBy('ddate')
                    ->pluck('ddate')
                    ->map(static fn ($date): string => CarbonImmutable::parse($date)->toDateString())
                    ->values()
                    ->all();
            }
        }

        return [
            'status' => $this->effectStatus($leave),
            'applied' => $effect !== null,
            'record_id' => $effect?->id,
            'applied_date' => $effect?->filingdate ? CarbonImmutable::parse($effect->filingdate)->toDateString() : null,
            'covered_dates' => $coveredDates,
        ];
    }

    /** @return array<string,object> */
    private function actualDtrRows(EmployeeModel $employee, string $from, string $to): array
    {
        if (! Schema::hasTable('dtrrec') || ! $employee->dtrid) {
            return [];
        }

        return DtrRec::query()
            ->where('emid', $employee->dtrid)
            ->whereBetween('dtrdate', [$from, $to])
            ->get(['id', 'dtrdate', 'amin', 'amout', 'pmin', 'pmout'])
            ->keyBy(fn (DtrRec $row): string => CarbonImmutable::parse($row->dtrdate)->toDateString())
            ->all();
    }

    /** @return array<string,object> */
    private function evaluationRows(EmployeeModel $employee, string $from, string $to): array
    {
        if (! Schema::hasTable('evaltime') || ! $employee->dtrid) {
            return [];
        }

        return EvalTime::query()
            ->where('emdtrid', $employee->dtrid)
            ->whereBetween('ddate', [$from, $to])
            ->get(['ddate', 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm'])
            ->keyBy(fn (EvalTime $row): string => CarbonImmutable::parse($row->ddate)->toDateString())
            ->all();
    }

    private function dayType(EmployeeModel $employee, string $date, array $day): string
    {
        if (($day['holiday'] ?? false) === true) {
            return 'Holiday';
        }

        if (($day['schedule']['day_type'] ?? null) === 'work') {
            return 'Working Day';
        }

        if (($day['schedule']['source'] ?? null) === 'monthly'
            || $this->scheduleResolver->hasWeeklySchedule($employee, $date)) {
            return 'Rest Day';
        }

        return 'No Schedule';
    }

    private function scheduleText(array $schedule, string $dayType): string
    {
        if ($dayType !== 'Working Day') {
            return $dayType;
        }

        $am = $this->timeRange($schedule['am_in'] ?? null, $schedule['am_out'] ?? null);
        $pm = $this->timeRange($schedule['pm_in'] ?? null, $schedule['pm_out'] ?? null);

        return collect([$am, $pm])->filter()->implode(' / ') ?: 'Scheduled workday';
    }

    private function timeRange(mixed $from, mixed $to): ?string
    {
        $from = $this->displayTime($from);
        $to = $this->displayTime($to);

        return $from && $to ? $from . '–' . $to : null;
    }

    private function displayTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0' || str_starts_with($value, '00:00')) {
            return null;
        }

        return substr($value, 0, 5);
    }

    private function hasPunches(object $row): bool
    {
        return collect(['amin', 'amout', 'pmin', 'pmout'])
            ->contains(fn (string $field): bool => $this->displayTime($row->{$field} ?? null) !== null);
    }

    /** @param array<int,string> $fields */
    private function firstTime(object $row, array $fields): ?string
    {
        foreach ($fields as $field) {
            $time = $this->displayTime($row->{$field} ?? null);
            if ($time !== null) {
                return $time;
            }
        }

        return null;
    }

    /** @param array<int,string> $fields */
    private function lastTime(object $row, array $fields): ?string
    {
        foreach ($fields as $field) {
            $time = $this->displayTime($row->{$field} ?? null);
            if ($time !== null) {
                return $time;
            }
        }

        return null;
    }

    private function evaluationMinutes(object $row): int
    {
        return (int) ($row->nlateam ?? 0)
            + (int) ($row->nlateoutam ?? 0)
            + (int) ($row->nlatepm ?? 0)
            + (int) ($row->nlateoutpm ?? 0);
    }
}
