<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use App\Models\BenefitModel;
use App\Models\BenefitScheduleModel;
use App\Services\System\ActivityLogger;

class ScheduleOfBenefits extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:transaction schedule of benefits view')->only([
            'index',
            'load',
        ]);

        $this->middleware('permission:transaction schedule of benefits create')->only([
            'add',
        ]);

        $this->middleware('permission:transaction schedule of benefits update')->only([
            'options',
            'saveRate',
        ]);

        $this->middleware('permission:transaction schedule of benefits delete')->only([
            'destroyItem',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed Schedule of Benefits page.'
        );

        return view('pages.transaction.schedule.schedule_of_benefits');
    }

    public function load(Request $request): JsonResponse
    {
        $context = $this->scheduleContext($request);
        if ($context === null) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid schedule type or period.',
            ], 422);
        }

        $scheduleType = $context['schedule_type'];
        $period = $context['period'];
        $storagePeriod = $context['storage_period'];

        $rows = BenefitScheduleModel::with('benefit:id,name')
            ->where('schedtype', $storagePeriod)
            ->orderBy('id')
            ->get(['id', 'beneid', 'schedtype', 'benshare']);

        $mapped = $rows->map(function ($row) use ($scheduleType, $period) {
            return [
                'id'        => $row->id,
                'name'      => $row->benefit?->name ?? '',
                'schedtype' => (int) $row->schedtype,
                'rate'      => (string) ($row->benshare ?? 100),
                'schedule_type' => $scheduleType,
                'period' => $period,
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $mapped,
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $context = $this->scheduleContext($request);
        if ($context === null) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid schedule type or period.',
            ], 422);
        }

        $storagePeriod = $context['storage_period'];

        $existingBenefitIds = BenefitScheduleModel::where('schedtype', $storagePeriod)
            ->pluck('beneid');

        $benefits = BenefitModel::query()
            ->whereNotIn('id', $existingBenefitIds)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'status' => true,
            'data'   => [
                'benefits' => $benefits,
            ],
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'benefit_id' => 'required|integer|exists:benefit,id',
        ]);

        $context = $this->scheduleContext($request);
        if ($context === null) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid schedule type or period.',
            ], 422);
        }

        $scheduleType = $context['schedule_type'];
        $period = $context['period'];
        $storagePeriod = $context['storage_period'];
        $benefitId = (int) $validated['benefit_id'];

        $alreadyExists = BenefitScheduleModel::where('schedtype', $storagePeriod)
            ->where('beneid', $benefitId)
            ->exists();

        if ($alreadyExists) {
            return response()->json([
                'status'  => false,
                'message' => 'This benefit is already added to the selected schedule.',
            ], 409);
        }

        $benefit = BenefitModel::query()->findOrFail($benefitId);
        $schedule = null;

        DB::transaction(function () use (&$schedule, $benefitId, $storagePeriod) {
            $schedule = BenefitScheduleModel::create([
                'beneid'    => $benefitId,
                'schedtype' => $storagePeriod,
                'benshare'  => 100,
            ]);
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Added benefit to schedule: id=%d, benefit=id=%d, code=%s, name=%s, schedule_type=%s, employee_share=%d.',
                $schedule->id,
                $benefit->id,
                $benefit->code ?? 'Unknown',
                $benefit->name ?? 'Unknown',
                $this->scheduleLabel($scheduleType, $period),
                100
            )
        );

        return response()->json([
            'status'  => true,
            'message' => 'Benefit successfully added to schedule.',
        ]);
    }

    public function saveRate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'   => 'required|integer|exists:benesched,id',
            'rate' => 'required|integer|in:50,100',
        ]);

        $row = BenefitScheduleModel::with('benefit:id,code,name')->find($validated['id']);

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled benefit not found.',
            ], 404);
        }

        $oldRate = (int) ($row->benshare ?? 100);
        $newRate = (int) $validated['rate'];

        $row->benshare = $newRate;
        $row->save();

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated scheduled benefit employee share: id=%d, benefit=id=%d, code=%s, name=%s, schedule_type=%s, employee_share=%d -> %d.',
                $row->id,
                (int) $row->beneid,
                $row->benefit?->code ?? 'Unknown',
                $row->benefit?->name ?? 'Unknown',
                $this->scheduleLabelForStorage((int) $row->schedtype),
                $oldRate,
                $newRate
            )
        );

        return response()->json([
            'status'  => true,
            'message' => 'Employee share updated successfully.',
        ]);
    }

    public function destroyItem($id): JsonResponse
    {
        $id = (int) $id;
        if ($id <= 0) {
            return response()->json([
                'status'  => false,
                'message' => 'Invalid scheduled benefit ID.',
            ], 422);
        }

        $row = BenefitScheduleModel::with('benefit:id,code,name')->find($id);

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled benefit not found.',
            ], 404);
        }

        $scheduleId = (int) $row->id;
        $benefitId = (int) $row->beneid;
        $benefitCode = $row->benefit?->code ?? 'Unknown';
        $benefitName = $row->benefit?->name ?? 'Unknown';
        $scheduleType = $this->scheduleLabelForStorage((int) $row->schedtype);
        $employeeShare = (int) ($row->benshare ?? 100);

        DB::transaction(function () use ($row) {
            $row->delete();
        });

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted scheduled benefit: id=%d, benefit=id=%d, code=%s, name=%s, schedule_type=%s, employee_share=%d.',
                $scheduleId,
                $benefitId,
                $benefitCode,
                $benefitName,
                $scheduleType,
                $employeeShare
            )
        );

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled benefit deleted successfully.',
        ]);
    }

    /**
     * Regular schedules keep their existing 1-3 storage values. Weekly
     * schedules use 4-8 so a weekly period cannot collide with a regular
     * 15th/30th benefit schedule.
     *
     * @return array{schedule_type:string, period:int, storage_period:int}|null
     */
    private function scheduleContext(Request $request): ?array
    {
        $scheduleType = strtolower(trim((string) $request->input('schedule_type', 'regular')));
        $period = (int) $request->input('period', 1);

        if (! in_array($scheduleType, ['regular', 'weekly'], true)) {
            return null;
        }

        $allowedPeriods = $scheduleType === 'weekly' ? range(1, 5) : [1, 2, 3];
        if (! in_array($period, $allowedPeriods, true)) {
            return null;
        }

        return [
            'schedule_type' => $scheduleType,
            'period' => $period,
            'storage_period' => $scheduleType === 'weekly' ? $period + 3 : $period,
        ];
    }

    private function scheduleLabel(string $scheduleType, int $period): string
    {
        if ($scheduleType === 'weekly') {
            return sprintf('%s Week', $this->ordinal($period));
        }

        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th and 30th of the Month',
            default => 'Unknown',
        };
    }

    private function scheduleLabelForStorage(int $storagePeriod): string
    {
        if ($storagePeriod >= 4 && $storagePeriod <= 8) {
            return $this->scheduleLabel('weekly', $storagePeriod - 3);
        }

        return $this->scheduleLabel('regular', $storagePeriod);
    }

    private function ordinal(int $value): string
    {
        return match ($value) {
            1 => '1st',
            2 => '2nd',
            3 => '3rd',
            4 => '4th',
            5 => '5th',
            default => (string) $value,
        };
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        $this->activityLogger->write(
            moduleKey: 'schedule_of_benefits',
            actionKey: $actionKey,
            activity: $activity,
            employeeId: null
        );
    }
}
