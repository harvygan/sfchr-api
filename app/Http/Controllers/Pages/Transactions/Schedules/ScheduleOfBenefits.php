<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\BenefitModel;
use App\Models\BenefitScheduleModel;

class ScheduleOfBenefits extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('transched bensched'), 403);
        return view('pages.transaction.schedule.schedule_of_benefits');
    }

    // GET /transaction/schedule/schedule_of_benefits/load?period=1
    public function load(Request $request)
    {
        abort_unless(auth()->user()?->can('transched bensched'), 403);
        $period = (int)($request->period ?? 1);

        $rows = BenefitScheduleModel::with('benefit:id,name')
            ->where('schedtype', $period)
            ->orderBy('id')
            ->get(['id', 'beneid', 'benshare']);

        $mapped = $rows->map(function ($r) {
            return [
                'id'   => $r->id,
                'name' => $r->benefit?->name ?? '',
                'rate' => (string)($r->benshare ?? 100),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $mapped,
        ]);
    }

    // GET /transaction/schedule/schedule_of_benefits/options?period=1
    public function options(Request $request)
    {
        abort_unless(auth()->user()?->can('transched bensched add'), 403);
        $period = (int)($request->period ?? 1);

        $existing = BenefitScheduleModel::where('schedtype', $period)->pluck('beneid');

        $benefits = BenefitModel::whereNotIn('id', $existing)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'status' => true,
            'data' => [
                'benefits' => $benefits
            ]
        ]);
    }

    // POST /transaction/schedule/schedule_of_benefits/add
    // Body: period, benefit_id
    public function add(Request $request)
    {
        abort_unless(auth()->user()?->can('transched bensched add'), 403);
        $period = (int)($request->period ?? 1);
        $benefitId = (int)($request->benefit_id ?? 0);

        if ($benefitId <= 0) {
            return response()->json([
                'status' => false, 
                'message' => 'Invalid benefit.'
            ], 422);
        }

        if (!BenefitModel::where('id', $benefitId)->exists()) {
            return response()->json(['status' => false, 'message' => 'Benefit not found.'], 404);
        }

        $dup = BenefitScheduleModel::where('schedtype', $period)
            ->where('beneid', $benefitId)
            ->exists();

        if ($dup) {
            return response()->json(['status' => false, 'message' => 'Benefit already added.'], 409);
        }

        BenefitScheduleModel::create([
            'beneid'    => $benefitId,
            'schedtype' => $period,
            'benshare'  => 100,
        ]);

        return response()->json(['status' => true, 'message' => 'Added.']);
    }

    // POST /transaction/schedule/schedule_of_benefits/rate
    // Body: id, rate
    public function saveRate(Request $request)
    {
        abort_unless(auth()->user()?->can('transched bensched upd'), 403);
        $id = (int)($request->id ?? 0);
        $rate = (int)($request->rate ?? 100);

        if ($id <= 0) {
            return response()->json(['status' => false, 'message' => 'Invalid schedule id.'], 422);
        }

        if (!in_array($rate, [50, 75, 100], true)) {
            return response()->json(['status' => false, 'message' => 'Invalid rate.'], 422);
        }

        $row = BenefitScheduleModel::find($id);
        if (!$row) {
            return response()->json(['status' => false, 'message' => 'Item not found.'], 404);
        }

        $row->benshare = $rate;
        $row->save();

        return response()->json(['status' => true, 'message' => 'Saved.']);
    }

    // DELETE /transaction/schedule/schedule_of_benefits/delete/{id}
    public function destroyItem($id)
    {
        abort_unless(auth()->user()?->can('transched bensched del'), 403);
        $id = (int)$id;

        $row = BenefitScheduleModel::find($id);
        if (!$row) {
            return response()->json(['status' => false, 'message' => 'Item not found.'], 404);
        }

        $row->delete();

        return response()->json(['status' => true, 'message' => 'Deleted.']);
    }
}