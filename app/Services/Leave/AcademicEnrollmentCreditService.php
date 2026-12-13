<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AcademicEnrollmentCreditService
{
    public function available(): bool
    {
        return Schema::hasTable('academic_enrollment_credit_rules')
            && Schema::hasTable('academic_enrollment_dates')
            && Schema::hasTable('academic_enrollment_awards');
    }

    public function rule(int $year, int $branchId): ?object
    {
        if (!$this->available()) return null;

        return DB::table('academic_enrollment_credit_rules')
            ->where('credit_year', $year)->where('branch_id', $branchId)->first();
    }

    /** The posted award belongs to the employee even after a department transfer. */
    public function postedUnits(int $employeeId, int $year, CarbonImmutable $asOf): array
    {
        $units = ['vl' => 0, 'sl' => 0, 'sil' => 0];
        if (!$this->available()) return $units;

        $rows = DB::table('academic_enrollment_awards as a')
            ->join('academic_enrollment_dates as d', 'd.id', '=', 'a.date_id')
            ->where('a.employee_id', $employeeId)
            ->whereYear('d.event_date', $year)
            ->whereDate('d.event_date', '<=', $asOf->toDateString())
            ->get(['a.bucket', 'a.days']);
        foreach ($rows as $row) {
            if (array_key_exists($row->bucket, $units)) {
                $units[$row->bucket] += (int) round((float) $row->days * 1000);
            }
        }

        return $units;
    }

    /** Only current Academic assignments use the configured replacement policy. */
    public function replacedBuckets(EmployeeModel $employee, int $year): array
    {
        $employee->loadMissing('department');
        if ($employee->department?->category !== 'academic') return [];
        $rule = $this->rule($year, (int) $employee->branch);
        $buckets = $rule ? json_decode((string) $rule->replace_regular_buckets, true) : [];

        return array_values(array_intersect(['vl', 'sl', 'sil'], is_array($buckets) ? $buckets : []));
    }

    public function review(object $event, EmployeeModel $employee): array
    {
        $rule = DB::table('academic_enrollment_credit_rules')->find($event->rule_id);
        if (!$rule) throw ValidationException::withMessages(['event' => 'The enrollment rule is missing.']);
        $employee->loadMissing('department');
        $date = CarbonImmutable::parse($event->event_date)->toDateString();
        $reason = null;
        if ((int) $employee->emrem !== 1) $reason = 'Employee is inactive';
        if ((int) $employee->branch !== (int) $rule->branch_id
            || (int) $employee->department?->id !== (int) $employee->dept
            || $employee->department?->category !== 'academic') $reason = 'Not assigned to an Academic department in this branch';
        if (!$employee->dtrid) $reason = 'No DTR identity';
        if ($date > CarbonImmutable::today()->toDateString()) $reason = 'Enrollment date is in the future';

        $punches = $employee->dtrid && Schema::hasTable('dtrmac')
            ? DB::table('dtrmac')->where('emid', $employee->dtrid)->whereDate('ddate', $date)->pluck('dtime')->all()
            : [];
        $print = $employee->dtrid && Schema::hasTable('dtrrecprint')
            ? DB::table('dtrrecprint')->where('emid', $employee->dtrid)->whereDate('dtrdate', $date)->orderByDesc('id')->first()
            : null;
        $finalDtr = $employee->dtrid && Schema::hasTable('dtrrec')
            && DB::table('dtrrec')->where('emid', $employee->dtrid)->whereDate('dtrdate', $date)->exists();
        $actualTimes = $this->times($punches);
        $finalTimes = $print ? $this->times([$print->amin, $print->amout, $print->pmin, $print->pmout]) : [];
        $correction = $employee->dtrid && Schema::hasTable('obtimerec')
            && DB::table('obtimerec')->where('emdtrid', $employee->dtrid)
                ->where('typerec', 4)->whereDate('ddate', $date)->exists();
        $basis = (string) $rule->attendance_basis;
        $times = $basis === 'biometric_pair' ? $actualTimes : $finalTimes;
        if (!$finalDtr) $reason ??= 'No finalized DTR record for this date';
        if ($basis === 'biometric_pair' && count($finalTimes) < 2) {
            $reason ??= 'The final DTR must show an in and out pair';
        }
        if ($basis === 'final_dtr_pair' && count($actualTimes) < 2 && !$correction) {
            $reason ??= 'Final DTR must be backed by actual punches or an HR DTR correction';
        }
        if (count($times) < 2) $reason ??= $basis === 'biometric_pair'
            ? 'Two actual biometric punches are required'
            : 'A final DTR with physical in and out times is required';
        $schedule = app(EmployeeScheduleResolver::class)->resolve($employee, $date);
        $minutes = count($times) >= 2 ? max(0, end($times) - reset($times)) : 0;
        if ($minutes > 0 && !($schedule['is_rest_day'] ?? false)) {
            $breakStart = $this->timeMinutes($schedule['am_out'] ?? null);
            $breakEnd = $this->timeMinutes($schedule['pm_in'] ?? null);
            if ($breakStart !== null && $breakEnd !== null && $breakEnd > $breakStart) {
                $minutes -= max(0, min(end($times), $breakEnd) - max(reset($times), $breakStart));
            }
        }
        if ($minutes < (int) ($rule->minimum_minutes ?? 0)) $reason ??= 'Attended minutes are below the configured minimum';

        $rest = (bool) ($schedule['is_rest_day'] ?? false);
        $holiday = Schema::hasTable('holiday') && DB::table('holiday')->whereDate('ddate', $date)
            ->whereIn('branchhol', [0, (int) $employee->branch])->exists();
        $evaluation = $employee->dtrid && Schema::hasTable('evaltime') ? DB::table('evaltime')->where('emdtrid', $employee->dtrid)
            ->whereDate('ddate', $date)->orderByDesc('id')->first() : null;
        $late = $evaluation && ((int) $evaluation->nlateam + (int) $evaluation->nlatepm > 0);
        $undertime = $evaluation && ((int) $evaluation->nlateoutam + (int) $evaluation->nlateoutpm > 0);
        $halfDay = $minutes > 0 && $minutes < (int) $rule->full_day_minutes;
        $policies = json_decode((string) $rule->exception_rules, true) ?: [];
        $multiplier = 1000;
        foreach (['late' => $late, 'undertime' => $undertime, 'half_day' => $halfDay,
            'rest_day' => $rest, 'holiday' => $holiday] as $key => $applies) {
            if (!$applies) continue;
            $policy = $policies[$key] ?? 'none';
            $multiplier = min($multiplier, match ($policy) {'full' => 1000, 'half' => 500, default => 0});
            if ($multiplier === 0) $reason ??= str_replace('_', ' ', $key).' earns no credit under this rule';
        }
        $days = $reason === null ? (int) round((float) $rule->days_per_date * $multiplier) : 0;
        if ($days === 0) $reason ??= 'No credit is due';

        return [
            'employee_id' => (int) $employee->id,
            'name' => trim($employee->lname.', '.$employee->fname.' '.$employee->mname),
            'department_id' => (int) $employee->dept,
            'branch_id' => (int) $employee->branch,
            'bucket' => $rule->bucket,
            'days_units' => $days,
            'days' => number_format($days / 1000, 3, '.', ''),
            'eligible' => $reason === null,
            'reason' => $reason,
            'evidence' => ['date' => $date, 'basis' => $basis, 'raw_punches' => count($actualTimes),
                'final_dtr_times' => count($finalTimes), 'hr_dtr_correction' => (bool) $correction,
                'attended_minutes' => $minutes,
                'late' => (bool) $late, 'undertime' => (bool) $undertime,
                'half_day' => $halfDay, 'rest_day' => $rest, 'holiday' => $holiday],
        ];
    }

    public function post(object $event, array $employeeIds, int $actorId): array
    {
        return DB::transaction(function () use ($event, $employeeIds, $actorId): array {
            DB::table('academic_enrollment_dates')->where('id', $event->id)->lockForUpdate()->first();
            $posted = 0;
            $errors = [];
            foreach (array_unique(array_map('intval', $employeeIds)) as $id) {
                $employee = EmployeeModel::query()->with('department')->find($id);
                if (!$employee) { $errors[$id] = 'Employee not found'; continue; }
                if (DB::table('academic_enrollment_awards')->where('event_date', $event->event_date)->where('employee_id', $id)->exists()) {
                    $errors[$id] = 'Already posted'; continue;
                }
                $review = $this->review($event, $employee);
                if (!$review['eligible']) { $errors[$id] = $review['reason']; continue; }
                $configured = app(LeaveCreditBalanceService::class)->calculate($employee,
                    (int) substr((string) $event->event_date, 0, 4), (string) $event->event_date);
                if (!($configured['configured'] ?? false)) { $errors[$id] = 'Leave credit year is not initialized'; continue; }
                if ($review['bucket'] === 'sil' && !($configured['is_sil_aware'] ?? false)) {
                    $errors[$id] = 'SIL is not enabled for this employee-year'; continue;
                }
                DB::table('academic_enrollment_awards')->insert([
                    'date_id' => $event->id, 'event_date' => $event->event_date, 'employee_id' => $id,
                    'department_id' => $review['department_id'], 'branch_id' => $review['branch_id'],
                    'bucket' => $review['bucket'], 'days' => $review['days'],
                    'attendance_snapshot' => json_encode($review['evidence'], JSON_THROW_ON_ERROR),
                    'posted_by' => $actorId, 'posted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $posted++;
            }

            if ($errors !== []) {
                throw ValidationException::withMessages(['employee_ids' => collect($errors)
                    ->map(fn ($message, $id) => 'Employee '.$id.': '.$message)->implode('; ')]);
            }

            return ['posted' => $posted];
        });
    }

    private function times(array $values): array
    {
        $times = [];
        foreach ($values as $value) {
            if (!is_scalar($value)) continue;
            $value = trim((string) $value);
            if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $match)) continue;
            $hour = (int) $match[1];
            $minute = (int) $match[2];
            if ($hour > 23 || $minute > 59) continue;
            $times[] = $hour * 60 + $minute;
        }
        sort($times);

        return array_values(array_unique($times));
    }

    private function timeMinutes(mixed $value): ?int
    {
        if (!is_scalar($value) || !preg_match('/^(\d{1,2}):(\d{2})/', (string) $value, $match)) return null;
        $hour = (int) $match[1];
        $minute = (int) $match[2];

        return $hour < 24 && $minute < 60 ? $hour * 60 + $minute : null;
    }
}
