<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\Holiday;
use App\Models\HolidayPayClassification;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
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
            'copy',
            'classificationAdd',
        ]);

        $this->middleware('permission:transother holiday upd')->only([
            'save',
            'classificationSave',
        ]);

        $this->middleware('permission:transother holiday del')->only([
            'destroy',
            'classificationDestroy',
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

    public function classifications(): JsonResponse
    {
        $data = HolidayPayClassification::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (HolidayPayClassification $classification) => $this->classificationData($classification))
            ->values();

        return response()->json(['status' => true, 'data' => $data]);
    }

    public function classificationAdd(Request $request): JsonResponse
    {
        $validated = $this->validatedClassificationPayload($request);
        $classification = HolidayPayClassification::create($validated);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf('Created holiday pay classification: code=%s, name=%s.', $classification->code, $classification->name)
        );

        return response()->json([
            'status' => true,
            'message' => 'Pay classification added successfully.',
            'data' => $this->classificationData($classification),
        ]);
    }

    public function classificationSave(Request $request): JsonResponse
    {
        $validated = $this->validatedClassificationPayload($request, true);
        $classification = HolidayPayClassification::findOrFail((int) $validated['id']);
        unset($validated['id']);
        $classification->update($validated);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf('Updated holiday pay classification: id=%d, code=%s, name=%s.', $classification->id, $classification->code, $classification->name)
        );

        return response()->json([
            'status' => true,
            'message' => 'Pay classification updated successfully.',
            'data' => $this->classificationData($classification->refresh()),
        ]);
    }

    public function classificationDestroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:holiday_pay_classifications,id'],
        ]);

        $classification = HolidayPayClassification::findOrFail((int) $validated['id']);
        $isUsed = Holiday::query()->where('holiday_type', $classification->code)->exists();

        if ($isUsed) {
            return response()->json([
                'status' => false,
                'message' => 'This classification is already used by a holiday. Deactivate it instead of deleting it.',
            ], 422);
        }

        $classification->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf('Deleted holiday pay classification: id=%d, code=%s, name=%s.', $classification->id, $classification->code, $classification->name)
        );

        return response()->json(['status' => true, 'message' => 'Pay classification deleted successfully.']);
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
                'holiday.no_work_pay_mode',
                'holiday.no_work_pay_percentage',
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
                'no_work_pay_mode' => $row->no_work_pay_mode ?: ($row->is_paid ? 'regular_rate' : 'no_pay'),
                'no_work_pay_percentage' => $row->no_work_pay_percentage,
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
                'no_work_pay_mode' => $validated['no_work_pay_mode'],
                'no_work_pay_percentage' => $validated['no_work_pay_percentage'] ?? null,
            ]);
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created holiday pay rule: id=%d, description=%s, date=%s, branch=%s, type=%d, holiday_type=%s, pay_mode=%s, pay_percentage=%s, no_work_pay_mode=%s, no_work_pay_percentage=%s, ot_percentage=%s, rest_day_percentage=%s, is_paid=%s.',
                $holiday->id,
                $holiday->title,
                $this->formatDateValue($holiday->ddate),
                $this->resolveBranchAuditLabel((int) $holiday->branchhol),
                (int) $holiday->typehol,
                $holiday->holiday_type ?? 'null',
                $holiday->pay_mode ?? 'null',
                $holiday->pay_percentage ?? 'null',
                $holiday->no_work_pay_mode ?? 'null',
                $holiday->no_work_pay_percentage ?? 'null',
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

    public function copy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_year' => ['required', 'digits:4'],
            'target_year' => ['required', 'digits:4', 'different:source_year'],
            'holiday_ids' => ['required', 'array', 'min:1'],
            'holiday_ids.*' => ['integer', 'distinct', 'exists:holiday,id'],
        ]);

        $sourceYear = (int) $validated['source_year'];
        $targetYear = (int) $validated['target_year'];
        $holidays = Holiday::query()
            ->whereIn('id', $validated['holiday_ids'])
            ->whereYear('ddate', $sourceYear)
            ->orderBy('ddate')
            ->get();

        if ($holidays->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => 'None of the selected holidays belong to the source year.',
            ], 422);
        }

        $copied = 0;
        $skipped = 0;
        $invalidDates = [];

        DB::transaction(function () use ($holidays, $targetYear, &$copied, &$skipped, &$invalidDates): void {
            foreach ($holidays as $holiday) {
                $sourceDate = Carbon::parse($holiday->ddate);

                try {
                    $targetDate = Carbon::createSafe(
                        $targetYear,
                        (int) $sourceDate->month,
                        (int) $sourceDate->day,
                        0,
                        0,
                        0
                    );
                } catch (\Throwable) {
                    $invalidDates[] = $sourceDate->format('m/d/Y');
                    $skipped++;
                    continue;
                }

                $exists = Holiday::query()
                    ->whereDate('ddate', $targetDate->toDateString())
                    ->where('branchhol', (int) $holiday->branchhol)
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                Holiday::create([
                    'ddate' => $targetDate->toDateString(),
                    'typehol' => (int) $holiday->typehol,
                    'branchhol' => (int) $holiday->branchhol,
                    'title' => $holiday->title,
                    'holiday_type' => $holiday->holiday_type,
                    'pay_mode' => $holiday->pay_mode,
                    'pay_percentage' => $holiday->pay_percentage,
                    'ot_percentage' => $holiday->ot_percentage,
                    'rest_day_percentage' => $holiday->rest_day_percentage,
                    'is_paid' => (bool) $holiday->is_paid,
                    'no_work_pay_mode' => $holiday->no_work_pay_mode,
                    'no_work_pay_percentage' => $holiday->no_work_pay_percentage,
                ]);
                $copied++;
            }
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Copied holidays from year %d to %d: copied=%d, skipped=%d%s.',
                $sourceYear,
                $targetYear,
                $copied,
                $skipped,
                $invalidDates ? ', invalid_dates=' . implode('|', $invalidDates) : ''
            )
        );

        $message = sprintf('%d holiday%s copied to %d.', $copied, $copied === 1 ? '' : 's', $targetYear);
        if ($skipped > 0) {
            $message .= sprintf(' %d skipped because they already exist or have an invalid date.', $skipped);
        }

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => ['copied' => $copied, 'skipped' => $skipped],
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
                'no_work_pay_mode' => $validated['no_work_pay_mode'],
                'no_work_pay_percentage' => $validated['no_work_pay_percentage'] ?? null,
            ]);
        });

        $holiday->refresh();

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated holiday pay rule: id=%d, description=%s -> %s, date=%s -> %s, branch=%s -> %s, type=%d -> %d, holiday_type=%s, pay_mode=%s, pay_percentage=%s, no_work_pay_mode=%s, no_work_pay_percentage=%s, ot_percentage=%s, rest_day_percentage=%s, is_paid=%s.',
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
                $holiday->no_work_pay_mode ?? 'null',
                $holiday->no_work_pay_percentage ?? 'null',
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
            'holiday_type' => ['nullable', 'string', 'max:50', Rule::exists('holiday_pay_classifications', 'code')],
            'pay_mode' => ['nullable', 'string', Rule::in(['percentage', 'multiplier', 'double_pay'])],
            'pay_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'ot_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'rest_day_percentage' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'is_paid' => ['nullable', 'boolean'],
            'no_work_pay_mode' => ['nullable', 'string', Rule::in(['no_pay', 'regular_rate', 'percentage'])],
            'no_work_pay_percentage' => ['nullable', 'numeric', 'min:0', 'max:500', 'required_if:no_work_pay_mode,percentage'],
        ]);

        $classification = !empty($validated['holiday_type'])
            ? HolidayPayClassification::query()->where('code', $validated['holiday_type'])->first()
            : null;

        $validated['no_work_pay_mode'] = $validated['no_work_pay_mode']
            ?? $classification?->default_no_work_pay_mode
            ?? ($request->boolean('is_paid') ? 'regular_rate' : 'no_pay');

        $validated['no_work_pay_percentage'] = $validated['no_work_pay_percentage']
            ?? $classification?->default_no_work_pay_percentage;
        $validated['rest_day_percentage'] = $validated['rest_day_percentage']
            ?? $classification?->default_rest_day_percentage;
        $validated['is_paid'] = array_key_exists('is_paid', $validated)
            ? (bool) $validated['is_paid']
            : $validated['no_work_pay_mode'] !== 'no_pay';

        if ($validated['no_work_pay_mode'] !== 'percentage') {
            $validated['no_work_pay_percentage'] = null;
        }

        return $validated;
    }

    private function validatedClassificationPayload(Request $request, bool $withId = false): array
    {
        $rules = [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', Rule::unique('holiday_pay_classifications', 'code')->ignore($request->input('id'))],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_no_work_pay_mode' => ['required', Rule::in(['no_pay', 'regular_rate', 'percentage'])],
            'default_no_work_pay_percentage' => ['nullable', 'numeric', 'min:0', 'max:500', 'required_if:default_no_work_pay_mode,percentage'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($withId) {
            $rules['id'] = ['required', 'integer', 'exists:holiday_pay_classifications,id'];
        }

        $validated = $request->validate($rules);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active');

        if ($validated['default_no_work_pay_mode'] !== 'percentage') {
            $validated['default_no_work_pay_percentage'] = null;
        }

        return $validated;
    }

    private function classificationData(HolidayPayClassification $classification): array
    {
        return [
            'id' => (int) $classification->id,
            'code' => $classification->code,
            'name' => $classification->name,
            'description' => $classification->description,
            'default_no_work_pay_mode' => $classification->default_no_work_pay_mode,
            'default_no_work_pay_percentage' => $classification->default_no_work_pay_percentage,
            'default_rest_day_percentage' => $classification->default_rest_day_percentage,
            'sort_order' => (int) $classification->sort_order,
            'is_active' => (bool) $classification->is_active,
        ];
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
