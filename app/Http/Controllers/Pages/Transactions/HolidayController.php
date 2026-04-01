<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\Holiday;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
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
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed holiday transaction management page.'
        );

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
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created holiday: id=%d, description=%s, date=%s, branch=%s, type=%d.',
                $holiday->id,
                $holiday->title,
                $this->formatDateValue($holiday->ddate),
                $this->resolveBranchAuditLabel((int) $holiday->branchhol),
                (int) $holiday->typehol
            )
        );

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

        $oldDescription = (string) $holiday->title;
        $oldDate = $this->formatDateValue($holiday->ddate);
        $oldBranchId = (int) $holiday->branchhol;
        $oldBranchLabel = $this->resolveBranchAuditLabel($oldBranchId);
        $oldType = (int) $holiday->typehol;

        DB::transaction(function () use ($holiday, $validated, $branchId) {
            $holiday->update([
                'ddate'     => $validated['holiday_date'],
                'typehol'   => (int) $validated['type'],
                'branchhol' => $branchId,
                'title'     => $validated['description'],
            ]);
        });

        $holiday->refresh();

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated holiday: id=%d, description=%s -> %s, date=%s -> %s, branch=%s -> %s, type=%d -> %d.',
                $holiday->id,
                $oldDescription,
                $holiday->title,
                $oldDate,
                $this->formatDateValue($holiday->ddate),
                $oldBranchLabel,
                $this->resolveBranchAuditLabel((int) $holiday->branchhol),
                $oldType,
                (int) $holiday->typehol
            )
        );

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

        $holidayId = (int) $holiday->id;
        $holidayTitle = (string) $holiday->title;
        $holidayDate = $this->formatDateValue($holiday->ddate);
        $branchLabel = $this->resolveBranchAuditLabel((int) $holiday->branchhol);
        $type = (int) $holiday->typehol;

        DB::transaction(function () use ($holiday) {
            $holiday->delete();
        });

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted holiday: id=%d, description=%s, date=%s, branch=%s, type=%d.',
                $holidayId,
                $holidayTitle,
                $holidayDate,
                $branchLabel,
                $type
            )
        );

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

    private function logActivity(string $actionKey, string $activity): void
    {
        $this->activityLogger->write(
            moduleKey: 'holiday',
            actionKey: $actionKey,
            activity: $activity,
            employeeId: null
        );
    }

    private function resolveBranchAuditLabel(int $branchId): string
    {
        if ($branchId === 0) {
            return 'id=0, name=All';
        }

        $branch = ComBranch::query()->find($branchId);

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            $branch?->name ?? 'Unknown'
        );
    }

    private function formatDateValue(mixed $date): string
    {
        if (empty($date)) {
            return 'Unknown';
        }

        return \Carbon\Carbon::parse($date)->format('Y-m-d');
    }
}
