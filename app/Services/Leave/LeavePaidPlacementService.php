<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\LeavePaidPlacementRevision;
use App\Services\DTR\EmployeeScheduleResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeavePaidPlacementService
{
    public const FIRST_HALF = 'first_half';
    public const SECOND_HALF = 'second_half';

    public function __construct(
        private readonly LeaveDurationService $durationService,
        private readonly LeaveWorkdayCalculator $workdayCalculator,
        private readonly EmployeeScheduleResolver $scheduleResolver,
    ) {
    }

    /** @param array<string,mixed> $workdays @param array<string,mixed> $funding @return array<string,mixed> */
    public function eligibility(
        EmployeeModel $employee,
        string $from,
        string $to,
        string $duration,
        array $workdays,
        array $funding,
    ): array {
        $dayRows = $workdays['days'] ?? [];
        if ($duration !== LeaveDurationService::WHOLE_DAY
            || $from !== $to
            || count($dayRows) !== 1
            || ! $this->isExactUnits($workdays['number_of_working_days'] ?? 0, 1000)
            || ! $this->isExactHalfFunding($funding)) {
            return ['eligible' => false, 'reason' => 'request_or_funding_not_exact_single_day_split'];
        }

        $day = $dayRows[0];
        $schedule = $day['schedule'] ?? [];
        $segments = $this->chronologicalSegments($schedule);
        if (! ($day['is_workday'] ?? false)
            || ($day['holiday'] ?? false)
            || count($segments) !== 2) {
            return ['eligible' => false, 'reason' => 'schedule_does_not_have_two_identifiable_halves'];
        }

        $signature = $this->scheduleFingerprint($schedule, $segments);

        return [
            'eligible' => true,
            'reason' => null,
            'work_date' => $from,
            'schedule_source' => (string) ($schedule['source'] ?? 'weekly'),
            'segments' => $segments,
            'schedule_fingerprint' => $signature,
            'employee_id' => (int) $employee->id,
        ];
    }

    /** @param array<string,mixed> $funding */
    public function isExactHalfFunding(array $funding): bool
    {
        return $this->isExactUnits($funding['paid_total'] ?? 0, 500)
            && $this->isExactUnits($funding['unpaid'] ?? 0, 500)
            && $this->isExactUnits($funding['total'] ?? 0, 1000)
            && $this->isExactUnits($funding['other'] ?? 0, 0);
    }

    /** @param array<string,mixed> $context */
    public function storeRequested(
        LeaveFile $leave,
        string $paidHalf,
        int $fundingVersion,
        array $context,
        ?int $userId,
        ?int $employeeId,
    ): LeavePaidPlacementRevision {
        if (! in_array($paidHalf, [self::FIRST_HALF, self::SECOND_HALF], true)
            || ! ($context['eligible'] ?? false)
            || ! Schema::hasTable('leave_paid_placement_revisions')) {
            throw ValidationException::withMessages([
                'paid_leave_placement' => 'Paid Leave placement is not available for this schedule and funding preview.',
            ]);
        }

        DB::table('leave_paid_placement_revisions')
            ->where('leavefile_id', (int) $leave->id)
            ->where('status', 'requested')
            ->update(['status' => 'superseded', 'updated_at' => now()]);

        $revision = ((int) DB::table('leave_paid_placement_revisions')
            ->where('leavefile_id', (int) $leave->id)
            ->max('revision')) + 1;
        $segments = $context['segments'];

        return LeavePaidPlacementRevision::query()->create([
            'leavefile_id' => (int) $leave->id,
            'revision' => $revision,
            'work_date' => $context['work_date'],
            'requested_paid_half' => $paidHalf,
            'final_paid_half' => null,
            'requested_paid_days' => 0.500,
            'requested_unpaid_days' => 0.500,
            'final_paid_days' => null,
            'final_unpaid_days' => null,
            'requested_funding_version' => $fundingVersion,
            'final_funding_version' => null,
            'schedule_source' => $context['schedule_source'],
            'first_segment_key' => $segments[0]['key'],
            'first_segment_start' => $segments[0]['in'],
            'first_segment_end' => $segments[0]['out'],
            'second_segment_key' => $segments[1]['key'],
            'second_segment_start' => $segments[1]['in'],
            'second_segment_end' => $segments[1]['out'],
            'schedule_fingerprint' => $context['schedule_fingerprint'],
            'status' => 'requested',
            'requested_by_user_id' => $userId,
            'requested_by_employee_id' => $employeeId,
            'metadata' => ['source' => 'employee_filing', 'funding_units_milli' => ['paid' => 500, 'unpaid' => 500]],
        ]);
    }

    public function supersedePending(LeaveFile $leave): void
    {
        if (Schema::hasTable('leave_paid_placement_revisions')) {
            DB::table('leave_paid_placement_revisions')
                ->where('leavefile_id', (int) $leave->id)
                ->where('status', 'requested')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
        }
    }

    /** @param array<string,mixed> $finalFunding */
    public function approveFinal(
        LeaveFile $leave,
        array $finalFunding,
        int $requestedFundingVersion,
        int $finalFundingVersion,
        ?int $userId,
        ?int $employeeId,
    ): void {
        if (! Schema::hasTable('leave_paid_placement_revisions')) {
            if ($this->isExactHalfFunding($finalFunding)) {
                throw ValidationException::withMessages([
                    'paid_leave_placement' => 'Paid Leave placement storage is not installed. Apply the additive Leave placement migration before approving this funding split.',
                ]);
            }

            return;
        }

        $query = LeavePaidPlacementRevision::query()
            ->where('leavefile_id', (int) $leave->id)
            ->where('status', 'requested')
            ->orderByDesc('revision')
            ->lockForUpdate();
        $requested = $query->first();
        $splitFinal = $this->isExactHalfFunding($finalFunding);

        if (! $splitFinal && ! $requested) {
            return;
        }

        if (! $splitFinal || ! $requested) {
            throw ValidationException::withMessages([
                'paid_leave_placement' => 'The requested Paid Leave placement does not match final funding. Review and correct the placement before approval.',
            ]);
        }

        $date = $leave->dincfdate ? date('Y-m-d', strtotime((string) $leave->dincfdate)) : '';
        $employee = $leave->employee;
        $duration = $this->durationService->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        $workdays = $this->workdayCalculator->calculate($employee, $date, $date, $duration);
        $context = $this->eligibility($employee, $date, $date, $duration, $workdays, $finalFunding);

        if (! $context['eligible']
            || (int) $requested->requested_funding_version !== $requestedFundingVersion
            || ! hash_equals((string) $requested->schedule_fingerprint, (string) $context['schedule_fingerprint'])) {
            throw ValidationException::withMessages([
                'paid_leave_placement' => 'Funding or the scheduled shift changed after filing. Review and correct the placement before final approval.',
            ]);
        }

        $requested->update([
            'final_paid_half' => $requested->requested_paid_half,
            'final_paid_days' => 0.500,
            'final_unpaid_days' => 0.500,
            'final_funding_version' => $finalFundingVersion,
            'status' => 'approved',
            'approved_by_user_id' => $userId,
            'approved_by_employee_id' => $employeeId,
            'approved_at' => now(),
            'metadata' => array_merge((array) $requested->metadata, [
                'final_authority' => 'final_hr_approval',
                'final_funding_units_milli' => ['paid' => 500, 'unpaid' => 500],
            ]),
        ]);
    }

    public function activeForLeave(int $leaveId): ?LeavePaidPlacementRevision
    {
        if (! Schema::hasTable('leave_paid_placement_revisions')) {
            return null;
        }

        return LeavePaidPlacementRevision::query()
            ->where('leavefile_id', $leaveId)
            ->whereIn('status', ['requested', 'approved'])
            ->orderByDesc('revision')
            ->first();
    }

    /** @return array<string,mixed>|null */
    public function displayForLeave(int $leaveId): ?array
    {
        $placement = $this->activeForLeave($leaveId);
        if (! $placement) {
            return null;
        }

        $paidHalf = $placement->final_paid_half ?? $placement->requested_paid_half;
        $firstPaid = $paidHalf === self::FIRST_HALF;

        return [
            'status' => $placement->status,
            'work_date' => $placement->work_date?->toDateString(),
            'requested_paid_half' => $placement->requested_paid_half,
            'final_paid_half' => $placement->final_paid_half,
            'requested_label' => $this->halfLabel($placement->requested_paid_half),
            'final_label' => $placement->final_paid_half ? $this->halfLabel($placement->final_paid_half) : null,
            'first_half_classification' => $firstPaid ? 'P-Leave' : 'U-Leave',
            'second_half_classification' => $firstPaid ? 'U-Leave' : 'P-Leave',
            'approved_at' => $placement->approved_at?->toIso8601String(),
        ];
    }

    /** @return array<int,array{key:string,in:string,out:string}> */
    public function scheduledHalves(EmployeeModel $employee, string $date): array
    {
        return $this->chronologicalSegments($this->scheduleResolver->resolve($employee, $date));
    }

    /** @return array<string,mixed>|null */
    public function scheduleDetailsForDate(EmployeeModel $employee, string $date): ?array
    {
        $schedule = $this->scheduleResolver->resolve($employee, $date);
        $segments = $this->chronologicalSegments($schedule);
        if (($schedule['day_type'] ?? null) !== 'work' || count($segments) !== 2) {
            return null;
        }

        return [
            'segments' => $segments,
            'source' => (string) ($schedule['source'] ?? 'weekly'),
            'is_overnight' => (bool) ($schedule['is_overnight'] ?? false),
            'fingerprint' => $this->scheduleFingerprint($schedule, $segments),
        ];
    }

    /** @param array<string,mixed> $schedule @return array<int,array{key:string,in:string,out:string}> */
    private function chronologicalSegments(array $schedule): array
    {
        $segments = $this->durationService->segments($schedule);
        if (count($segments) !== 2) {
            return [];
        }

        $first = $this->normalizeSegment($segments[0]);
        $second = $this->normalizeSegment($segments[1]);
        $firstDuration = $this->clockGap($first['in'], $first['out']);
        $secondDuration = $this->clockGap($second['in'], $second['out']);
        if ($firstDuration <= 0 || $secondDuration <= 0
            || $this->segmentsOverlap($first, $firstDuration, $second, $secondDuration)) {
            return [];
        }
        $afterFirstGap = $this->clockGap($first['out'], $second['in']);
        $afterSecondGap = $this->clockGap($second['out'], $first['in']);
        if ($afterFirstGap === $afterSecondGap) {
            return [];
        }

        return $afterFirstGap < $afterSecondGap ? [$first, $second] : [$second, $first];
    }

    /** @param array{key:string,in:mixed,out:mixed} $segment @return array{key:string,in:string,out:string} */
    private function normalizeSegment(array $segment): array
    {
        return [
            'key' => (string) $segment['key'],
            'in' => date('H:i:s', strtotime((string) $segment['in'])),
            'out' => date('H:i:s', strtotime((string) $segment['out'])),
        ];
    }

    private function scheduleFingerprint(array $schedule, array $segments): string
    {
        return hash('sha256', json_encode([
            'source' => $schedule['source'] ?? 'weekly',
            'overnight' => (bool) ($schedule['is_overnight'] ?? false),
            'segments' => $segments,
        ], JSON_THROW_ON_ERROR));
    }

    private function clockGap(string $out, string $nextIn): int
    {
        $outMinutes = $this->minutes($out);
        $inMinutes = $this->minutes($nextIn);

        return ($inMinutes - $outMinutes + 1440) % 1440;
    }

    /** @param array{key:string,in:string,out:string} $first @param array{key:string,in:string,out:string} $second */
    private function segmentsOverlap(array $first, int $firstDuration, array $second, int $secondDuration): bool
    {
        $firstStart = $this->minutes($first['in']);
        $firstEnd = $firstStart + $firstDuration;
        $secondStart = $this->minutes($second['in']);
        $secondEnd = $secondStart + $secondDuration;

        foreach ([-1440, 0, 1440] as $offset) {
            $shiftedStart = $secondStart + $offset;
            $shiftedEnd = $secondEnd + $offset;
            if ($firstStart < $shiftedEnd && $shiftedStart < $firstEnd) {
                return true;
            }
        }

        return false;
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return ($hours * 60) + $minutes;
    }

    private function units(mixed $days): int
    {
        return (int) round((float) $days * 1000, 0, PHP_ROUND_HALF_UP);
    }

    private function isExactUnits(mixed $days, int $expectedMilliUnits): bool
    {
        $value = (float) $days;
        $rounded = $this->units($value);

        return $rounded === $expectedMilliUnits
            && abs($value - ($rounded / 1000)) < 0.0000001;
    }

    private function halfLabel(string $half): string
    {
        return $half === self::FIRST_HALF
            ? 'First Half of Scheduled Shift'
            : 'Second Half of Scheduled Shift';
    }
}
