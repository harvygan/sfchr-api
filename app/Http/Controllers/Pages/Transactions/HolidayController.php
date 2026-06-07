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
                'holiday.holiday_type',
                'holiday.pay_mode',
                'holiday.pay_percentage',
                'holiday.ot_percentage',
                'holiday.rest_day_percentage',
                'holiday.is_paid',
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
                'holiday_type' => $row->holiday_type,
                'pay_mode' => $row->pay_mode,
                'pay_percentage' => $row->pay_percentage,
                'ot_percentage' => $row->ot_percentage,
                'rest_day_percentage' => $row->rest_day_percentage,
                'is_paid' => (bool) $row->is_paid,
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $this->validatedPayload($request);
        $validated = array_merge($validated, $request->validate([
            'description'  => ['required', 'string'],
            'type'         => ['required', Rule::in(['0', '1', 0, 1])],
            'branch'       => ['required'],
            'holiday_date' => ['required', 'date'],
        ]));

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
                'holiday_type' => $validated['holiday_type'] ?? null,
                'pay_mode' => $validated['pay_mode'] ?? null,
                'pay_percentage' => $validated['pay_percentage'] ?? null,
                'ot_percentage' => $validated['ot_percentage'] ?? null,
                'rest_day_percentage' => $validated['rest_day_percentage'] ?? null,
                'is_paid' => $validated['is_paid'],
            ]);
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created holiday pay rule: id=%d, description=%s, date=%s, branch=%s, type=%d, holiday_type=%s, pay_mode=%s, pay_percentage=%s, ot_percentage=%s, rest_day_percentage=%s, is_paid=%s.',
                $holiday->id,
                $holiday->title,
                $this->formatDateValue($holiday->ddate),
                $this->resolveBranchAuditLabel((int) $holiday->branchhol),
                (int) $holiday->typehol,
                $holiday->holiday_type ?? 'null',
                $holiday->pay_mode ?? 'null',
                $holiday->pay_percentage ?? 'null',
                $holiday->ot_percentage ?? 'null',
                $holiday->rest_day_percentage ?? 'null',
                $holiday->is_paid ? 'true' : 'false'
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
        $validated = $this->validatedPayload($request);
        $validated = array_merge($validated, $request->validate([
            'id'           => ['required', 'integer', 'exists:holiday,id'],
            'description'  => ['required', 'string'],
            'type'         => ['required', Rule::in(['0', '1', 0, 1])],
            'branch'       => ['required'],
            'holiday_date' => ['required', 'date'],
        ]));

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
                'holiday_type' => $validated['holiday_type'] ?? null,
                'pay_mode' => $validated['pay_mode'] ?? null,
                'pay_percentage' => $validated['pay_percentage'] ?? null,
                'ot_percentage' => $validated['ot_percentage'] ?? null,
                'rest_day_percentage' => $validated['rest_day_percentage'] ?? null,
                'is_paid' => $validated['is_paid'],
            ]);
        });

        $holiday->refresh();

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated holiday pay rule: id=%d, description=%s -> %s, date=%s -> %s, branch=%s -> %s, type=%d -> %d, holiday_type=%s, pay_mode=%s, pay_percentage=%s, ot_percentage=%s, rest_day_percentage=%s, is_paid=%s.',
                $holiday->id,
                $oldDescription,
                $holiday->title,
                $oldDate,
                $this->formatDateValue($holiday->ddate),
                $oldBranchLabel,
                $this->resolveBranchAuditLabel((int) $holiday->branchhol),
                $oldType,
                (int) $holiday->typehol,
                $holiday->holiday_type ?? 'null',
                $holiday->pay_mode ?? 'null',
                $holiday->pay_percentage ?? 'null',
                $holiday->ot_percentage ?? 'null',
                $holiday->rest_day_percentage ?? 'null',
                $holiday->is_paid ? 'true' : 'false'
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

    private function validatedPayload(Request $request): array
    {
        $validated = $request->validate([
            'holiday_type' => ['nullable', 'string', Rule::in(['regular', 'special_non_working', 'company', 'other'])],
            'pay_mode' => ['nullable', 'string', Rule::in(['percentage', 'multiplier', 'double_pay'])],
            'pay_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'ot_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'rest_day_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'is_paid' => ['nullable', 'boolean'],
        ]);

        $validated['is_paid'] = $request->has('is_paid') ? $request->boolean('is_paid') : true;

        return $validated;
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
