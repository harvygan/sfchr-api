<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmSched;
use App\Models\OBTime;
use App\Models\SchedSpecial;
use App\Models\TravelPass;
use App\Services\DTR\DtrEvaluationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TravelPassDtrSyncService
{
    public function __construct(private readonly DtrEvaluationService $dtrEvaluationService)
    {
    }

    public function syncApproved(TravelPass $travelPass): void
    {
        if ($travelPass->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only approved travel passes can be synchronized to DTR.']);
        }

        $travelPass->loadMissing(['employee', 'passengers.employee']);
        $date = Carbon::parse($travelPass->travel_date ?: $travelPass->created_at)->toDateString();
        $employees = $this->coveredEmployees($travelPass);

        DB::transaction(function () use ($travelPass, $date, $employees) {
            foreach ($employees as $employee) {
                if (blank($employee->dtrid)) {
                    throw ValidationException::withMessages([
                        'passengers' => sprintf('%s has no DTR ID and cannot be synchronized.', $employee->full_name),
                    ]);
                }

                DB::table('employee')->where('id', $employee->id)->lockForUpdate()->first();
                $this->ensureNoApprovedConflict($travelPass, $employee, $date);
                $schedule = $this->scheduleFor($employee, $date);

                $obTime = OBTime::query()->updateOrCreate(
                    ['travel_pass_id' => $travelPass->id, 'dtremid' => $employee->dtrid],
                    [
                        'filingdate' => $travelPass->created_at?->toDateString() ?: $date,
                        'dfdate' => $date,
                        'dtdate' => $date,
                        'lpurpos' => $travelPass->purpose,
                        'typerec' => 3,
                        'tinam' => $schedule['am_in'],
                        'toutam' => $schedule['am_out'],
                        'tinpm' => $schedule['pm_in'],
                        'toutpm' => $schedule['pm_out'],
                        'klev' => 0,
                        'obtype' => 1,
                        'emreq' => 1,
                        'aplv' => 0,
                        'superid' => 0,
                        'saplv' => 0,
                        'noteapp' => 0,
                        'approvid' => $travelPass->department_approver_employee_id
                            ?: $travelPass->operations_manager_employee_id,
                        'approapp' => 0,
                        'placevisit' => '',
                    ]
                );

                $obTime->dailyRecords()->delete();
                $obTime->dailyRecords()->create([
                    'emdtrid' => $employee->dtrid,
                    'typerec' => 3,
                    'ddate' => $date,
                    'tinam' => $schedule['am_in'],
                    'toutam' => $schedule['am_out'],
                    'tinpm' => $schedule['pm_in'],
                    'toutpm' => $schedule['pm_out'],
                    'obtype' => 1,
                ]);
            }

            foreach ($employees as $employee) {
                $this->dtrEvaluationService->evaluateEmployee((string) $employee->dtrid, $date, $date);
            }

            $travelPass->forceFill(['dtr_synced_at' => now()])->save();
        });
    }

    private function coveredEmployees(TravelPass $travelPass): Collection
    {
        return collect([$travelPass->employee])
            ->merge($travelPass->passengers->pluck('employee'))
            ->filter()
            ->unique('id')
            ->values();
    }

    private function ensureNoApprovedConflict(TravelPass $travelPass, EmployeeModel $employee, string $date): void
    {
        $conflict = DB::table('obtimerec as obr')
            ->join('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
            ->where('obr.emdtrid', $employee->dtrid)
            ->where('obr.ddate', $date)
            ->where('obr.obtype', 1)
            ->where(function ($query) use ($travelPass) {
                $query->whereNull('ob.travel_pass_id')
                    ->orWhere('ob.travel_pass_id', '<>', $travelPass->id);
            })
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'travel_date' => sprintf('%s already has an approved DTR filing on %s.', $employee->full_name, $date),
            ]);
        }
    }

    private function scheduleFor(EmployeeModel $employee, string $date): array
    {
        $dateValue = Carbon::parse($date);
        $special = SchedSpecial::query()
            ->with(['details' => fn ($query) => $query->whereDate('specdate', $date)])
            ->where('emid', $employee->dtrid)
            ->where('lmnth', $dateValue->month)
            ->where('lyr', $dateValue->year)
            ->first();
        $specialDetail = $special?->details->first();

        if ($specialDetail) {
            return [
                'am_in' => $specialDetail->amintime ?: '08:00:00',
                'am_out' => $specialDetail->amouttime ?: '12:00:00',
                'pm_in' => $specialDetail->pmintime ?: '13:00:00',
                'pm_out' => $specialDetail->pmouttime ?: '17:00:00',
            ];
        }

        $weekday = ['Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6, 'Sun' => 7][$dateValue->format('D')];
        $schedule = EmSched::effectiveWeeklySchedule((int) $employee->id, $date)->firstWhere('sday', $weekday);

        return [
            'am_in' => $schedule?->sinam ?: '08:00:00',
            'am_out' => $schedule?->soutam ?: '12:00:00',
            'pm_in' => $schedule?->sinpm ?: '13:00:00',
            'pm_out' => $schedule?->soutpm ?: '17:00:00',
        ];
    }
}
