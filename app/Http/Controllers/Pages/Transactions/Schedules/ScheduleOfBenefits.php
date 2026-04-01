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
        $period = $this->normalizePeriod($request->get('period', 1));
        if (!$period) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid schedule type.',
            ], 422);
        }

        $rows = BenefitScheduleModel::with('benefit:id,name')
            ->where('schedtype', $period)
            ->orderBy('id')
            ->get(['id', 'beneid', 'schedtype', 'benshare']);

        $mapped = $rows->map(function ($row) {
            return [
                'id'        => $row->id,
                'name'      => $row->benefit?->name ?? '',
                'schedtype' => (int) $row->schedtype,
                'rate'      => (string) ($row->benshare ?? 100),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $mapped,
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $period = $this->normalizePeriod($request->get('period', 1));
        if (!$period) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid schedule type.',
            ], 422);
        }

        $existingBenefitIds = BenefitScheduleModel::where('schedtype', $period)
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
            'period'     => 'required|integer|in:1,2,3',
            'benefit_id' => 'required|integer|exists:benefit,id',
        ]);

        $period = (int) $validated['period'];
        $benefitId = (int) $validated['benefit_id'];

        $alreadyExists = BenefitScheduleModel::where('schedtype', $period)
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

        DB::transaction(function () use (&$schedule, $benefitId, $period) {
            $schedule = BenefitScheduleModel::create([
                'beneid'    => $benefitId,
                'schedtype' => $period,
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
                $this->periodLabel($period),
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
                $this->periodLabel((int) $row->schedtype),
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
        $scheduleType = $this->periodLabel((int) $row->schedtype);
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

    private function normalizePeriod($period): ?int
    {
        $period = (int) $period;

        return in_array($period, [1, 2, 3], true) ? $period : null;
    }

    private function periodLabel(int $period): string
    {
        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th and 30th of the Month',
            default => 'Unknown',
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
