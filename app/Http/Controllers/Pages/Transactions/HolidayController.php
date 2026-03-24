<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\Holiday;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{

    public function __construct()
    {
        $this->middleware('permission:transother holiday')->only([
            'index',
            'load',
            'branches',
        ]);

        $this->middleware('permission:transother holiday add')->only([
            'add',
        ]);

        $this->middleware('permission:transother holiday upd')->only([
            'save',
        ]);

        $this->middleware('permission:transother holiday del')->only([
            'destroy',
        ]);
    }

    public function index()
    {

        return view('pages.transaction.holiday');
    }

    public function branches(): JsonResponse
    {

        $data = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function load(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'year' => ['nullable', 'digits:4'],
        ]);

        $query = Holiday::query()
            ->leftJoin('combranch as b', 'b.id', '=', 'holiday.branchhol')
            ->select([
                'holiday.id',
                'holiday.typehol as type',
                'holiday.ddate',
                'holiday.title as description',
                'holiday.branchhol as branchis',
                DB::raw("CASE WHEN holiday.branchhol = 0 THEN 'All' ELSE COALESCE(b.name, 'Unknown') END as branch"),
            ])
            ->orderBy('holiday.ddate', 'asc');

        if (!empty($validated['year'])) {
            $query->whereYear('holiday.ddate', (int) $validated['year']);
        }

        $data = $query->get()->map(function ($row) {
            return [
                'id'          => (int) $row->id,
                'type'        => (int) $row->type,
                'description' => $row->description,
                'branch'      => $row->branch,
                'branchis'    => (int) $row->branchis,
                'date'        => optional(\Carbon\Carbon::parse($row->ddate))->format('m/d/Y'),
                'raw_date'    => optional(\Carbon\Carbon::parse($row->ddate))->format('Y-m-d'),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function add(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'description'  => ['required', 'string'],
            'type'         => ['required', Rule::in(['0', '1', 0, 1])],
            'branch'       => ['required'],
            'holiday_date' => ['required', 'date'],
        ]);

        $branchId = $this->normalizeBranch($validated['branch']);

        if ($branchId !== 0) {
            abort_unless(ComBranch::whereKey($branchId)->exists(), 422);
        }

        $exists = Holiday::query()
            ->whereDate('ddate', $validated['holiday_date'])
            ->where('branchhol', $branchId)
            ->exists();

        if ($exists) {
            return response()->json([
                'status'  => false,
                'message' => 'Holiday date already exists for the selected branch.',
                'errors'  => [
                    'holiday_date' => ['Holiday date already exists for the selected branch.'],
                ],
            ], 422);
        }

        $holiday = null;

        DB::transaction(function () use (&$holiday, $validated, $branchId) {
            $holiday = Holiday::create([
                'ddate'     => $validated['holiday_date'],
                'typehol'   => (int) $validated['type'],
                'branchhol' => $branchId,
                'title'     => $validated['description'],
            ]);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => 'Add New Holiday: ID=' . $holiday->id . ', Date=' . $holiday->ddate->format('Y-m-d') . ', Branch=' . $branchId . ', Type=' . $holiday->typehol,
                'logdate'    => now(),
                'actionType' => 'Create',
            ]);
        });

        return response()->json([
            'status'  => true,
            'message' => 'Holiday added successfully.',
            'data'    => [
                'id' => $holiday->id,
            ],
        ]);
    }

    public function save(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'id'           => ['required', 'integer', 'exists:holiday,id'],
            'description'  => ['required', 'string'],
            'type'         => ['required', Rule::in(['0', '1', 0, 1])],
            'branch'       => ['required'],
            'holiday_date' => ['required', 'date'],
        ]);

        $branchId = $this->normalizeBranch($validated['branch']);

        if ($branchId !== 0) {
            abort_unless(ComBranch::whereKey($branchId)->exists(), 422);
        }

        $holiday = Holiday::findOrFail((int) $validated['id']);
        $oldData = $holiday->getOriginal();

        DB::transaction(function () use ($holiday, $validated, $branchId, $oldData) {
            $holiday->update([
                'ddate'     => $validated['holiday_date'],
                'typehol'   => (int) $validated['type'],
                'branchhol' => $branchId,
                'title'     => $validated['description'],
            ]);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => 'Update Holiday: ID=' . $holiday->id . ', Old=' . json_encode($oldData) . ', New=' . json_encode($holiday->fresh()->getAttributes()),
                'logdate'    => now(),
                'actionType' => 'Update',
            ]);
        });

        return response()->json([
            'status'  => true,
            'message' => 'Holiday updated successfully.',
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:holiday,id'],
        ]);

        $holiday = Holiday::findOrFail((int) $validated['id']);
        $oldData = $holiday->getOriginal();

        DB::transaction(function () use ($holiday, $oldData) {
            $holiday->delete();

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => 'Delete Holiday: ID=' . $oldData['id'] . ', Data=' . json_encode($oldData),
                'logdate'    => now(),
                'actionType' => 'Delete',
            ]);
        });

        return response()->json([
            'status'  => true,
            'message' => 'Holiday deleted successfully.',
        ]);
    }

    private function normalizeBranch(mixed $branch): int
    {
        if ($branch === 'All' || $branch === null || $branch === '') {
            return 0;
        }

        return (int) $branch;
    }
}