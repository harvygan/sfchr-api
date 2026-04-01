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
        $period = (int) $request->period;

        $rows = DeductionScheduleModel::with('deduction:id,name')
            ->where('schedtype', $period)
            ->orderBy('id')
            ->get(['id', 'deducid', 'econtri', 'emcontri']);

        $mapped = $rows->map(function ($row) {
            return [
                'id' => $row->id,
                'name' => $row->deduction?->name ?? '',
                'eme' => (string) ($row->econtri ?? 0),
                'emr' => (string) ($row->emcontri ?? 0),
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
        $period = (int) ($request->period ?? 1);

        $existingDeductionIds = DeductionScheduleModel::where('schedtype', $period)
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
        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
            'period' => 'required|integer|in:1,2,3',
        ]);

        $exist = DeductionScheduleModel::where([
            ['deducid', $request->deduction_id],
            ['schedtype', $request->period],
        ])->exists();

        if ($exist) {
            return response()->json([
                'status' => false,
                'message' => 'Deduction already exists in this schedule.',
            ]);
        }

        $row = DeductionScheduleModel::create([
            'deducid' => $request->deduction_id,
            'schedtype' => $request->period,
            'econtri' => 0,
            'emcontri' => 0,
        ]);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Added deduction schedule entry: id=%d, schedtype=%d, deduction=%s, econtri=%s, emcontri=%s.',
                (int) $row->id,
                (int) $row->schedtype,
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
            'eme' => 'required|integer|in:0,50,100',
            'emr' => 'required|integer|in:0,50,100',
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
                'Updated deduction schedule contribution: id=%d, schedtype=%d, deduction=%s, econtri=%s -> %s, emcontri=%s -> %s.',
                (int) $row->id,
                (int) $row->schedtype,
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
            'Deleted deduction schedule entry: id=%d, schedtype=%d, deduction=%s, econtri=%s, emcontri=%s.',
            (int) $row->id,
            (int) $row->schedtype,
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
}
