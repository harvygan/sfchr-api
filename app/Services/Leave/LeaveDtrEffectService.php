<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryModel;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\CarbonInterface;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

final class LeaveDtrEffectService
{
    public function __construct(
        private readonly EmployeeScheduleResolver $scheduleResolver,
        private readonly LeaveWorkdayCalculator $workdayCalculator,
    ) {
    }

    /**
     * Apply an approved leave to the ordinary leave-DTR tables.  This service
     * never writes dtr_minute_allocations: those rows belong only to late /
     * undertime minute allocation. Repeated calls converge on the same OBTime
     * and fill only missing date rows.
     *
     * @param array<string, mixed>|null $manualSchedule
     * @return array{obtime_id:int, created:bool, dates:int}
     */
    public function apply(LeaveFile $leave, ?array $manualSchedule = null): array
    {
        $leave = LeaveFile::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
        if ((int) ($leave->hrrev ?? 0) !== 1) {
            throw new \DomainException('Leave DTR effect requires final HR approval.');
        }

        $employee = $leave->employee ?: EmployeeModel::query()->findOrFail($leave->emid);
        $existingRow = DB::table('obtime')->where('leavefile', $leave->id)->orderBy('id')->lockForUpdate()->first();
        $existing = $existingRow ? OBTime::query()->whereKey($existingRow->id)->first() : null;
        $created = $existing === null;
        $rows = $this->dateRows($employee, $leave, $manualSchedule);
        $first = $rows[0] ?? null;
        $times = $manualSchedule !== null
            ? $this->manualTimes($manualSchedule, (int) ($employee->id ?? 0))
            : $this->scheduleTimes($first['schedule'] ?? []);
        $durationType = app(LeaveDurationService::class)->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        $times = $this->timesForDuration($times, $durationType);
        $isActive = (int) (EmployeeSalaryModel::query()->where('emid', $employee->id)->value('emstat') ?? 0) === 1;
        if (! $isActive) {
            $times = ['in_am' => '00:00', 'out_am' => '00:00', 'in_pm' => '00:00', 'out_pm' => '00:00'];
        }

        $resume = array_key_exists('resume_date', $manualSchedule ?? [])
            ? CarbonImmutable::parse($manualSchedule['resume_date'])->toDateString()
            : $this->nextWorkday($employee, $leave->dinctdate);
        $obTime = OBTime::query()->updateOrCreate(
            ['leavefile' => $leave->id],
            [
                'dtremid' => $employee->dtrid,
                'filingdate' => $leave->filingdate,
                'dfdate' => $leave->dincfdate,
                'dtdate' => $leave->dinctdate,
                'lpurpos' => $leave->purpose,
                'typerec' => 2,
                'noday' => $leave->noworkday,
                'slnoday' => $leave->slnoday,
                'vlnoday' => $leave->vlnoday,
                'tinam' => $times['in_am'],
                'toutam' => $times['out_am'],
                'tinpm' => $times['in_pm'],
                'toutpm' => $times['out_pm'],
                'leavefileapp' => 1,
                'aplv' => 1,
                'klev' => 0,
                'obtype' => 1,
                'emreq' => 1,
                'superid' => $leave->headapp,
                'saplv' => 0,
                'typeofleave' => 2,
                'dateresume' => $resume,
                'placevisit' => '',
            ]
        );

        $existingDateRows = DB::table('obtimerec')
            ->where('obtimeid', $obTime->id)
            ->where('typerec', 2)
            ->where('obtype', 1)
            ->get(['id', 'ddate'])
            ->keyBy(fn ($row): string => CarbonImmutable::parse($row->ddate)->toDateString());
        $inserts = [];
        foreach ($rows as $row) {
            $payload = [
                'emdtrid' => $employee->dtrid,
                'obtimeid' => $obTime->id,
                'typerec' => 2,
                'ddate' => $row['date'],
                'tinam' => $times['in_am'],
                'toutam' => $times['out_am'],
                'tinpm' => $times['in_pm'],
                'toutpm' => $times['out_pm'],
                'obtype' => 1,
            ];
            if ($existingDateRows->has($row['date'])) {
                DB::table('obtimerec')->where('id', $existingDateRows->get($row['date'])->id)->update($payload);
                continue;
            }
            $inserts[] = $payload;
        }
        if ($inserts !== []) {
            DB::table('obtimerec')->insert($inserts);
        }

        return ['obtime_id' => (int) $obTime->id, 'created' => $created, 'dates' => count($rows)];
    }

    /** Remove this leave's ordinary DTR effect; callers re-evaluate the affected dates. */
    public function remove(LeaveFile $leave): array
    {
        $rows = DB::table('obtime')
            ->where('leavefile', $leave->id)
            ->where('typerec', 2)
            ->lockForUpdate()
            ->get(['id', 'dtremid', 'dfdate', 'dtdate']);

        if ($rows->isEmpty()) {
            return ['dtrid' => (string) ($leave->emdtrid ?? ''), 'from' => $leave->dincfdate, 'to' => $leave->dinctdate];
        }

        $ids = $rows->pluck('id')->all();
        DB::table('obtimerec')->whereIn('obtimeid', $ids)->delete();
        DB::table('obtime')->whereIn('id', $ids)->delete();

        return [
            'dtrid' => (string) ($rows->first()->dtremid ?? $leave->emdtrid ?? ''),
            'from' => (string) ($rows->min('dfdate') ?? $leave->dincfdate),
            'to' => (string) ($rows->max('dtdate') ?? $leave->dinctdate),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function dateRows(EmployeeModel $employee, LeaveFile $leave, ?array $manualSchedule): array
    {
        $rows = [];
        $from = CarbonImmutable::parse($leave->dincfdate);
        $to = CarbonImmutable::parse($leave->dinctdate);
        $durationType = app(LeaveDurationService::class)->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        $authoritative = collect($this->workdayCalculator
            ->calculate($employee, $from->toDateString(), $to->toDateString(), $durationType)['days'] ?? [])
            ->keyBy('date');
        $period = CarbonPeriod::create($from, $to);
        foreach ($period as $date) {
            $dateString = $date->toDateString();
            $schedule = $this->scheduleResolver->resolve($employee, $dateString);
            $isEligible = (bool) ($authoritative->get($dateString)['is_workday'] ?? false);
            $isDurationEligible = (bool) ($authoritative->get($dateString)['has_valid_duration'] ?? false);
            if ($manualSchedule !== null || ($durationType === LeaveDurationService::WHOLE_DAY ? $isEligible : $isDurationEligible)) {
                $rows[] = ['date' => $dateString, 'schedule' => $schedule];
            }
        }

        return $rows;
    }

    private function nextWorkday(EmployeeModel $employee, CarbonInterface $after): string
    {
        $afterDate = CarbonImmutable::parse($after->toDateString());
        $date = $afterDate->addDay();
        for ($i = 0; $i < 370; $i++) {
            $day = $this->workdayCalculator->calculate($employee, $date->toDateString(), $date->toDateString())['days'][0] ?? [];
            if (($day['is_workday'] ?? false) === true) {
                return $date->toDateString();
            }
            $date = $date->addDay();
        }

        return $afterDate->addDay()->toDateString();
    }

    /** @return array{in_am:string,out_am:string,in_pm:string,out_pm:string} */
    private function scheduleTimes(array $schedule): array
    {
        return [
            'in_am' => $this->time($schedule['am_in'] ?? null),
            'out_am' => $this->time($schedule['am_out'] ?? null),
            'in_pm' => $this->time($schedule['pm_in'] ?? null),
            'out_pm' => $this->time($schedule['pm_out'] ?? null),
        ];
    }

    /** @return array{in_am:string,out_am:string,in_pm:string,out_pm:string} */
    private function manualTimes(array $schedule, int $employeeId): array
    {
        return [
            'in_am' => (string) ($schedule['in_am'] ?? '00:00'),
            'out_am' => (string) ($schedule['out_am'] ?? '00:00'),
            'in_pm' => (string) ($schedule['in_pm'] ?? '00:00'),
            'out_pm' => (string) ($schedule['out_pm'] ?? '00:00'),
        ];
    }

    /** @param array{in_am:string,out_am:string,in_pm:string,out_pm:string} $times */
    private function timesForDuration(array $times, string $durationType): array
    {
        if ($durationType === LeaveDurationService::FIRST_HALF) {
            return ['in_am' => $times['in_am'], 'out_am' => $times['out_am'], 'in_pm' => '00:00', 'out_pm' => '00:00'];
        }
        if ($durationType === LeaveDurationService::SECOND_HALF) {
            return ['in_am' => '00:00', 'out_am' => '00:00', 'in_pm' => $times['in_pm'], 'out_pm' => $times['out_pm']];
        }

        return $times;
    }

    private function time(mixed $value): string
    {
        $value = trim((string) $value);
        return $value === '' ? '00:00' : substr($value, 0, 5);
    }
}
