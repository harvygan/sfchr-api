<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\DeductionScheduleModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleOfDeductions extends Controller
{
    private const MODULE_KEY = 'schedule_of_deduction';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:transched deducsched')->only([
            'index',
            'load',
        ]);

        $this->middleware('permission:transched deducsched add')->only([
            'options',
            'add',
        ]);

        $this->middleware('permission:transched deducsched upd')->only([
            'saveRate',
        ]);

        $this->middleware('permission:transched deducsched del')->only([
            'deleteRow',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed schedule of deductions page.'
        );

        return view('pages.transaction.schedule.schedule_of_deductions');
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

        $rows = DeductionScheduleModel::with('deduction:id,name')
            ->where('schedtype', $storagePeriod)
            ->orderBy('id')
            ->get(['id', 'deducid', 'econtri', 'emcontri', 'schedtype']);

        $mapped = $rows->map(function ($row) use ($scheduleType, $period) {
            return [
                'id' => $row->id,
                'name' => $row->deduction?->name ?? '',
                'eme' => (string) ($row->econtri ?? 0),
                'emr' => (string) ($row->emcontri ?? 0),
                'schedtype' => (int) $row->schedtype,
                'schedule_type' => $scheduleType,
                'period' => $period,
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $mapped,
            ],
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

        $existingDeductionIds = DeductionScheduleModel::where('schedtype', $storagePeriod)
            ->pluck('deducid');

        $rows = DeductionModel::query()
            ->whereNotIn('id', $existingDeductionIds)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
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

        $exist = DeductionScheduleModel::where([
            ['deducid', $validated['deduction_id']],
            ['schedtype', $storagePeriod],
        ])->exists();

        if ($exist) {
            return response()->json([
                'status' => false,
                'message' => 'Deduction already exists in this schedule.',
            ]);
        }

        $row = DeductionScheduleModel::create([
            'deducid' => $validated['deduction_id'],
            'schedtype' => $storagePeriod,
            'econtri' => 0,
            'emcontri' => 0,
        ]);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Added deduction schedule entry: id=%d, schedtype=%s, deduction=%s, econtri=%s, emcontri=%s.',
                (int) $row->id,
                $this->scheduleLabel($scheduleType, $period),
                $this->deductionAuditLabel((int) $row->deducid),
                (string) ($row->econtri ?? 0),
                (string) ($row->emcontri ?? 0)
            )
        );

        return response()->json([
            'status' => true,
            'message' => 'Deduction added successfully.',
        ]);
    }

    public function saveRate(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|integer|exists:deducsched,id',
            'eme' => 'required|integer|in:0,20,25,50,100',
            'emr' => 'required|integer|in:0,20,25,50,100',
        ]);

        $row = DeductionScheduleModel::find($request->id);

        $oldEcontri = $row->econtri;
        $oldEmcontri = $row->emcontri;

        $row->update([
            'econtri' => $request->eme,
            'emcontri' => $request->emr,
        ]);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated deduction schedule contribution: id=%d, schedtype=%s, deduction=%s, econtri=%s -> %s, emcontri=%s -> %s.',
                (int) $row->id,
                $this->scheduleLabelForStorage((int) $row->schedtype),
                $this->deductionAuditLabel((int) $row->deducid),
                (string) ($oldEcontri ?? 0),
                (string) $request->eme,
                (string) ($oldEmcontri ?? 0),
                (string) $request->emr
            )
        );

        return response()->json([
            'status' => true,
            'message' => 'Contribution updated successfully.',
        ]);
    }

    public function deleteRow($id): JsonResponse
    {
        $row = DeductionScheduleModel::find($id);

        if (! $row) {
            return response()->json([
                'status' => false,
                'message' => 'Record not found.',
            ]);
        }

        $logMessage = sprintf(
            'Deleted deduction schedule entry: id=%d, schedtype=%s, deduction=%s, econtri=%s, emcontri=%s.',
            (int) $row->id,
            $this->scheduleLabelForStorage((int) $row->schedtype),
            $this->deductionAuditLabel((int) $row->deducid),
            (string) ($row->econtri ?? 0),
            (string) ($row->emcontri ?? 0)
        );

        $row->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: $logMessage
        );

        return response()->json([
            'status' => true,
            'message' => 'Deleted successfully.',
        ]);
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        $this->activityLogger->write(
            moduleKey: self::MODULE_KEY,
            actionKey: $actionKey,
            activity: $activity,
            employeeId: null
        );
    }

    private function deductionAuditLabel(int $deductionId): string
    {
        $deduction = DeductionModel::query()
            ->select('id', 'code', 'name')
            ->find($deductionId);

        if (! $deduction) {
            return sprintf('id=%d, code=Unknown, name=Unknown', $deductionId);
        }

        return sprintf(
            'id=%d, code=%s, name=%s',
            (int) $deduction->id,
            $deduction->code ?: 'Unknown',
            $deduction->name ?: 'Unknown'
        );
    }

    /**
     * Regular schedules keep their existing 1-3 storage values. Weekly
     * schedules use 4-8 so a weekly 1st Week cannot collide with the regular
     * 15th-of-the-month schedule, which also uses the value 1.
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
}
