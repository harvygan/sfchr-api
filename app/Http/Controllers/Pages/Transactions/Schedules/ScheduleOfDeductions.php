<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\DeductionScheduleModel;
use App\Models\DeductionModel;

class ScheduleOfDeductions extends Controller
{

    public function index()
    {
        abort_unless(auth()->user()?->can('transched deducsched'), 403);

        return view('pages.transaction.schedule.schedule_of_deductions');
    }


    public function load(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transched deducsched'), 403);

        $period = (int) $request->period;

        $rows = DeductionScheduleModel::with('deduction:id,name')
            ->where('schedtype', $period)
            ->orderBy('id')
            ->get(['id','deducid','econtri','emcontri']);

        $mapped = $rows->map(function ($row) {
            return [
                'id'   => $row->id,
                'name' => $row->deduction?->name ?? '',
                'eme'  => (string)($row->econtri ?? 0),
                'emr'  => (string)($row->emcontri ?? 0),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $mapped
            ]
        ]);
    }


    public function options(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transched deducsched add'), 403);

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
                'list' => $rows
            ]
        ]);
    }


    public function add(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transched deducsched add'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
            'period'       => 'required|integer|in:1,2,3'
        ]);

        $exist = DeductionScheduleModel::where([
            ['deducid',$request->deduction_id],
            ['schedtype',$request->period]
        ])->exists();

        if($exist){
            return response()->json([
                'status'=>false,
                'message'=>'Deduction already exists in this schedule.'
            ]);
        }

        DeductionScheduleModel::create([
            'deducid'   => $request->deduction_id,
            'schedtype' => $request->period,
            'econtri'   => 0,
            'emcontri'  => 0
        ]);

        return response()->json([
            'status'=>true,
            'message'=>'Deduction added successfully.'
        ]);
    }


    public function saveRate(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transched deducsched upd'), 403);

        $request->validate([
            'id'  => 'required|integer|exists:deducsched,id',
            'eme' => 'required|integer|in:0,50,100',
            'emr' => 'required|integer|in:0,50,100',
        ]);

        $row = DeductionScheduleModel::find($request->id);

        $row->update([
            'econtri'  => $request->eme,
            'emcontri' => $request->emr
        ]);

        return response()->json([
            'status'=>true,
            'message'=>'Contribution updated successfully.'
        ]);
    }


    public function deleteRow($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('transched deducsched del'), 403);

        $row = DeductionScheduleModel::find($id);

        if(!$row){
            return response()->json([
                'status'=>false,
                'message'=>'Record not found.'
            ]);
        }

        $row->delete();

        return response()->json([
            'status'=>true,
            'message'=>'Deleted successfully.'
        ]);
    }
}