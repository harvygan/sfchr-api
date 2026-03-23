<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\BenefitModel;
use App\Models\BenefitScheduleModel;

class ScheduleOfBenefits extends Controller
{
    public function __construct()
    {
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

        BenefitScheduleModel::create([
            'beneid'    => $benefitId,
            'schedtype' => $period,
            'benshare'  => 100,
        ]);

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

        $row = BenefitScheduleModel::find($validated['id']);

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled benefit not found.',
            ], 404);
        }

        $row->benshare = (int) $validated['rate'];
        $row->save();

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

        $row = BenefitScheduleModel::find($id);

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled benefit not found.',
            ], 404);
        }

        $row->delete();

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
}
