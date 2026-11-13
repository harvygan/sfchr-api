<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSetting;
use App\Models\EmSched;
use App\Models\EmployeeModel;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\System\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class DtrScheduleController extends Controller
{
    private const MODULE_KEY = 'employee_dtr_schedule';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:view dtr schedule')->only([
            'index',
            'list',
            'getSchedule',
            'history',
            'scheduleOptions',
            'settings',
        ]);

        $this->middleware('permission:update dtr schedule')->only([
            'updateSchedule',
            'saveSchedule',
            'updateHistory',
            'assignAll',
            'saveSettings',
        ]);
    }

    public function index(): View
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee DTR schedule page.'
        );

        return view('pages.transaction.employee.dtr_schedule');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
        ]);

        $branchId = (int) ($validated['branch_id'] ?? 0);
        $departmentId = (int) ($validated['department_id'] ?? 0);

        $query = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'e.dept', '=', 'd.id')
            ->leftJoin('combranch as b', 'e.branch', '=', 'b.id')
            ->leftJoin('emposition as p', 'e.empos', '=', 'p.id')
            ->select([
                'e.id as employee_id',
                'e.dtrid as dtr_id',
                'e.ecode as code',
                DB::raw("
                    TRIM(
                        CONCAT(
                            COALESCE(e.lname, ''),
                            ', ',
                            COALESCE(e.fname, ''),
                            CASE
                                WHEN e.mname IS NOT NULL
                                     AND e.mname <> ''
                                     AND UPPER(e.mname) <> 'NA'
                                THEN CONCAT(' ', e.mname)
                                ELSE ''
                            END
                        )
                    ) as name
                "),
                DB::raw("COALESCE(p.title, e.designation, '') as designation"),
                DB::raw("COALESCE(d.name, '') as department"),
                DB::raw("COALESCE(b.name, '') as branch"),
                DB::raw("COALESCE(e.employee_type, 'regular') as employee_type"),
                DB::raw("COALESCE(e.work_category, 'office') as work_category"),
            ]);

        if ($branchId > 0) {
            $query->where('e.branch', $branchId);
        }

        if ($departmentId > 0) {
            $query->where('e.dept', $departmentId);
        }

        $rows = $query
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function getSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
        ]);

        $employeeId = (int) $validated['employee_id'];

        $rows = EmSched::effectiveWeeklySchedule(
            $employeeId,
            now(),
            [
                'id',
                'emid',
                'sday',
                'sinam',
                'soutam',
                'sinpm',
                'soutpm',
                'sinot',
                'soutot',
                'effective_date',
                'end_date',
                'override_priority',
            ]
        );

        $hasHistory = EmSched::where('emid', $employeeId)->exists();
        $byDay = $rows->keyBy('sday');
        $mapped = collect(range(1, 7))->map(function ($day) use ($byDay, $hasHistory) {
            // Opening a modal must not invent legacy schedules for past payroll dates.
            $row = $byDay->get($day) ?? new EmSched([
                'sday' => $day,
                'sinam' => $hasHistory ? null : '08:00',
                'soutam' => $hasHistory ? null : '12:00',
                'sinpm' => $hasHistory ? null : '13:00',
                'soutpm' => $hasHistory ? null : '17:00',
            ]);
            return [
                'id' => $row->id,
                'sday' => (int) $row->sday,
                'sinam' => $row->sinam,
                'soutam' => $row->soutam,
                'sinpm' => $row->sinpm,
                'soutpm' => $row->soutpm,
                'effective_date' => $row->effective_date,
                'end_date' => $row->end_date,
            ];
        });

        return response()->json([
            'status' => true,
            'data' => $mapped,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
            'on_date' => 'nullable|required_without:month|date_format:Y-m-d',
            'month' => 'nullable|required_without:on_date|integer|between:1,12',
            'year' => 'nullable|required_with:month|integer|between:1900,9999',
        ]);
        $employeeId = (int) $validated['employee_id'];
        $date = isset($validated['month'])
            ? CarbonImmutable::create((int) $validated['year'], (int) $validated['month'], 1)->startOfDay()
            : CarbonImmutable::parse($validated['on_date']);
        $rows = EmSched::where('emid', $employeeId)->orderBy('sday')->orderBy('id')->get();
        $selectedRow = EmSched::selectEffectiveWeeklySchedule($rows, $date)
            ->firstWhere('sday', $date->isoWeekday());
        $versions = $rows->groupBy(fn ($row) => ($row->effective_date ?: '') . '|' . ($row->end_date ?: ''))
            ->map(function ($group) use ($selectedRow) {
                $first = $group->first();

                return [
                    'effective_date' => $first->effective_date,
                    'end_date' => $first->end_date,
                    'revision' => $this->scheduleRevision($group),
                    'selected' => $selectedRow && $group->contains('id', $selectedRow->id),
                    'rows' => $group->values(),
                ];
            })->sortByDesc(fn ($version) => $version['effective_date'] ?: '0000-00-00')->values();

        if (isset($validated['month'])) {
            $periods = [];
            $usedIds = [];
            $previousSignature = null;
            for ($day = $date; $day->month === $date->month; $day = $day->addDay()) {
                $weekly = EmSched::selectEffectiveWeeklySchedule($rows, $day)->keyBy('sday');
                $signature = $weekly->pluck('id')->implode(',');
                $usedIds = array_merge($usedIds, $weekly->pluck('id')->all());
                $daily = $weekly->get($day->isoWeekday());
                $dailyRow = [
                    'date' => $day->toDateString(),
                    'sday' => $day->isoWeekday(),
                    'sinam' => $daily?->sinam,
                    'soutam' => $daily?->soutam,
                    'sinpm' => $daily?->sinpm,
                    'soutpm' => $daily?->soutpm,
                    'has_schedule' => $daily !== null,
                ];
                if ($previousSignature === $signature && $periods !== []) {
                    $periods[count($periods) - 1]['to'] = $day->toDateString();
                    $periods[count($periods) - 1]['rows'][] = $dailyRow;
                    continue;
                }
                $periods[] = [
                    'from' => $day->toDateString(),
                    'to' => $day->toDateString(),
                    'rows' => [$dailyRow],
                    'version_revisions' => $versions->filter(fn ($version) => $version['rows']->contains(fn ($row) => $weekly->contains('id', $row->id)))
                        ->pluck('revision')->values()->all(),
                ];
                $previousSignature = $signature;
            }

            return response()->json(['status' => true, 'data' => [
                'month_label' => $date->format('F Y'),
                'periods' => $periods,
                'versions' => $versions->filter(fn ($version) => $version['rows']->contains(fn ($row) => in_array($row->id, $usedIds, true)))->values(),
            ]]);
        }

        return response()->json([
            'status' => true,
            'data' => [
                'versions' => $versions,
                'on_date' => $date->toDateString(),
                'resolved' => app(EmployeeScheduleResolver::class)->resolve(EmployeeModel::findOrFail($employeeId), $date->toDateString()),
            ],
        ]);
    }

    public function updateHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
            'revision' => 'required|string|size:64',
            'reason' => 'required|string|max:1000',
            'effective_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'rows' => 'required|array|min:1|max:7',
            'rows.*.id' => 'required|integer|distinct',
            'rows.*.sinam' => 'present|nullable|date_format:H:i',
            'rows.*.soutam' => 'present|nullable|date_format:H:i',
            'rows.*.sinpm' => 'present|nullable|date_format:H:i',
            'rows.*.soutpm' => 'present|nullable|date_format:H:i',
        ]);
        $this->validateSchedulePairs($validated['rows']);
        if (! empty($validated['effective_date']) && ! empty($validated['end_date']) && $validated['end_date'] < $validated['effective_date']) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }
        $employeeId = (int) $validated['employee_id'];

        $changes = DB::transaction(function () use ($validated, $employeeId) {
            DB::table('employee')->where('id', $employeeId)->lockForUpdate()->first();
            $all = EmSched::where('emid', $employeeId)->lockForUpdate()->get();
            $ids = collect($validated['rows'])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
            $source = $all->firstWhere('id', $ids->first());
            abort_unless($source, 422, 'The schedule does not belong to this employee.');
            $group = $all->filter(fn ($row) => $row->effective_date === $source->effective_date && $row->end_date === $source->end_date);
            abort_unless($ids->all() === $group->pluck('id')->sort()->values()->all()
                && hash_equals($this->scheduleRevision($group), $validated['revision']),
                409, 'This schedule version has changed. Reload Schedule History before editing it.');

            $effectiveDate = $validated['effective_date'] ?? null;
            $endDate = $validated['end_date'] ?? null;
            $otherRows = $all->whereNotIn('id', $ids->all());
            if ($otherRows->contains(fn ($row) => $row->effective_date === $effectiveDate && $group->contains('sday', $row->sday))) {
                throw ValidationException::withMessages(['effective_date' => 'Another version already starts on this date. Edit that version from Schedule History.']);
            }

            $before = $group->sortBy('id')->values()->toArray();
            $oldStart = $source->effective_date;
            $oldEnd = $source->end_date;
            $priority = (int) $all->max('override_priority') + 1;
            foreach ($validated['rows'] as $input) {
                $row = $group->firstWhere('id', (int) $input['id']);
                $row->fill(collect($input)->only(['sinam', 'soutam', 'sinpm', 'soutpm'])->all());
                $row->effective_date = $effectiveDate;
                $row->end_date = $endDate;
                $row->override_priority = $priority;
                $row->save();
            }

            // Moving or shortening a version can also change the dates it used to cover.
            $from = min($oldStart ?: '1900-01-01', $effectiveDate ?: '1900-01-01');
            $to = $oldEnd && $endDate ? max($oldEnd, $endDate) : null;
            $this->reevaluateStoredDtrRange($employeeId, $from, $to);

            return ['before' => $before, 'after' => $group->sortBy('id')->values()->toArray()];
        });

        $this->logActivity('update', sprintf(
            'Corrected DTR schedule history: employee=%s; reason=%s; changes=%s',
            $this->employeeAuditLabel($employeeId), $validated['reason'], json_encode($changes)
        ), $employeeId);

        return response()->json(['status' => true, 'message' => 'Schedule version updated. Review the affected DTR and payroll totals.']);
    }

    private function scheduleRevision($rows): string
    {
        return hash('sha256', $rows->sortBy('id')->map(fn ($row) => $row->only([
            'id', 'emid', 'sday', 'sinam', 'soutam', 'sinpm', 'soutpm', 'sinot', 'soutot', 'effective_date', 'end_date', 'override_priority',
        ]))->values()->toJson());
    }

    private function validateSchedulePairs(array $rows): void
    {
        foreach ($rows as $index => $row) {
            foreach ([['sinam', 'soutam'], ['sinpm', 'soutpm']] as [$in, $out]) {
                if (empty($row[$in]) !== empty($row[$out])) {
                    throw ValidationException::withMessages(["rows.$index.$out" => 'Complete both IN and OUT, or clear both for an unused session.']);
                }
            }
        }
    }

    public function saveSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
            'effective_date' => 'required|date_format:Y-m-d',
            'end_date' => 'nullable|date|after_or_equal:effective_date',
            'rows' => 'required|array|min:1|max:7',
            'rows.*.id' => 'nullable|integer|exists:emsched,id',
            'rows.*.sday' => 'required|integer|between:1,7|distinct',
            'rows.*.sinam' => 'present|nullable|date_format:H:i',
            'rows.*.soutam' => 'present|nullable|date_format:H:i',
            'rows.*.sinpm' => 'present|nullable|date_format:H:i',
            'rows.*.soutpm' => 'present|nullable|date_format:H:i',
            'rows.*.effective_date' => 'nullable|date',
            'rows.*.end_date' => 'nullable|date',
        ]);

        $this->validateSchedulePairs($validated['rows']);
        DB::beginTransaction();

        try {
            $employeeIds = [];
            $changeDetails = [];
            $requestedEmployeeId = (int) ($validated['employee_id'] ?? 0);
            $effectiveDate = $validated['effective_date'] ?? now()->toDateString();
            $endDate = $validated['end_date'] ?? null;

            // A correction must be deliberate; creating a new version must not overwrite history.
            DB::table('employee')->where('id', $requestedEmployeeId)->lockForUpdate()->first();
            $priority = (int) EmSched::where('emid', $requestedEmployeeId)->max('override_priority') + 1;
            if (EmSched::where('emid', $requestedEmployeeId)->whereDate('effective_date', $effectiveDate)->exists()) {
                throw ValidationException::withMessages(['effective_date' => 'A schedule version already starts on this date. Edit it from Schedule History.']);
            }

            foreach ($validated['rows'] as $row) {
                $sourceSchedule = ! empty($row['id']) ? EmSched::findOrFail($row['id']) : new EmSched([
                    'emid' => $requestedEmployeeId, 'sday' => (int) $row['sday'], 'sinot' => '17:00', 'soutot' => '24:00',
                ]);
                $employeeId = $requestedEmployeeId ?: (int) $sourceSchedule->emid;

                if ((int) $sourceSchedule->emid !== $employeeId || (int) $sourceSchedule->sday !== (int) $row['sday']) {
                    throw ValidationException::withMessages(['rows' => 'Schedule rows must belong to the selected employee and weekday.']);
                }

                $employeeIds[] = $employeeId;

                $schedule = EmSched::query()->updateOrCreate(
                    [
                        'emid' => $employeeId,
                        'sday' => (int) $sourceSchedule->sday,
                        'effective_date' => $effectiveDate,
                    ],
                    [
                        'sinam' => $row['sinam'] ?: null,
                        'soutam' => $row['soutam'] ?: null,
                        'sinpm' => $row['sinpm'] ?: null,
                        'soutpm' => $row['soutpm'] ?: null,
                        'sinot' => $sourceSchedule->sinot,
                        'soutot' => $sourceSchedule->soutot,
                        'end_date' => $endDate,
                        'override_priority' => $priority,
                    ]
                );

                $oldValues = [
                    'sinam' => $sourceSchedule->sinam,
                    'soutam' => $sourceSchedule->soutam,
                    'sinpm' => $sourceSchedule->sinpm,
                    'soutpm' => $sourceSchedule->soutpm,
                    'effective_date' => $sourceSchedule->effective_date,
                    'end_date' => $sourceSchedule->end_date,
                ];

                $newValues = [
                    'sinam' => $row['sinam'] ?: null,
                    'soutam' => $row['soutam'] ?: null,
                    'sinpm' => $row['sinpm'] ?: null,
                    'soutpm' => $row['soutpm'] ?: null,
                    'effective_date' => $effectiveDate,
                    'end_date' => $endDate,
                ];

                $fieldChanges = [];

                foreach (['sinam', 'soutam', 'sinpm', 'soutpm', 'effective_date', 'end_date'] as $field) {
                    if ($oldValues[$field] !== $newValues[$field]) {
                        $fieldChanges[] = sprintf(
                            '%s=%s -> %s',
                            $field,
                            $this->timeValue($oldValues[$field]),
                            $this->timeValue($newValues[$field])
                        );
                    }
                }

                if ($fieldChanges !== []) {
                    $changeDetails[] = sprintf(
                        '%s [schedule_id=%d]: %s',
                        $this->dayLabel((int) $schedule->sday),
                        (int) $schedule->id,
                        implode(', ', $fieldChanges)
                    );
                }
            }

            foreach (array_unique($employeeIds) as $employeeId) {
                $this->reevaluateStoredDtrRange((int) $employeeId, $effectiveDate, $endDate);
            }

            DB::commit();

            $uniqueEmployeeIds = array_values(array_unique($employeeIds));
            $employeeId = count($uniqueEmployeeIds) === 1 ? (int) $uniqueEmployeeIds[0] : null;

            $activity = sprintf(
                'Updated employee DTR schedule: employee=%s; submitted_rows=%d; %s',
                $this->employeeAuditLabel($employeeId),
                count($validated['rows']),
                $changeDetails !== []
                    ? 'changes=' . implode('; ', $changeDetails) . '.'
                    : 'no AM/PM schedule values changed.'
            );

            $this->logActivity(
                actionKey: 'update',
                activity: $activity,
                employeeId: $employeeId
            );

            return response()->json([
                'status' => true,
                'message' => 'Schedule saved successfully.',
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Failed to save schedule.',
            ], 500);
        }
    }

    public function scheduleOptions(): JsonResponse
    {
        $selects = [
            'e.id',
            'e.ecode',
            'e.dtrid',
            'e.emrem',
            'e.branch as branch_id',
            'e.dept as department_id',
            DB::raw('COUNT(s.id) as has_schedule'),
            'b.name as branch',
            'd.name as department',
            DB::raw("COALESCE(p.title, e.designation, '') as designation"),
            DB::raw("
                TRIM(
                    CONCAT(
                        COALESCE(e.lname, ''),
                        ', ',
                        COALESCE(e.fname, ''),
                        CASE
                            WHEN e.mname IS NOT NULL
                                 AND e.mname <> ''
                                 AND UPPER(e.mname) <> 'NA'
                            THEN CONCAT(' ', e.mname)
                            ELSE ''
                        END
                    )
                ) as name
            "),
        ];
        $groupBy = [
            'e.id', 'e.ecode', 'e.dtrid', 'e.emrem', 'e.branch', 'e.dept',
            'b.name', 'd.name', 'p.title', 'e.designation',
            'e.lname', 'e.fname', 'e.mname',
        ];

        foreach (['employee_type', 'work_category'] as $column) {
            if (Schema::hasColumn('employee', $column)) {
                $selects[] = 'e.' . $column;
                $groupBy[] = 'e.' . $column;
            }
        }

        $rows = DB::table('employee as e')
            ->leftJoin('emsched as s', 's.emid', '=', 'e.id')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->select($selects)
            ->groupBy(...$groupBy)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(500)
            ->get()
            ->map(function ($row) {
                $name = trim((string) $row->name);

                return [
                    'id' => (int) $row->id,
                    'code' => (string) ($row->ecode ?? ''),
                    'name' => $name,
                    'emrem' => (string) ($row->emrem ?? ''),
                    'branch_id' => $row->branch_id,
                    'department_id' => $row->department_id,
                    'has_schedule' => (int) ($row->has_schedule ?? 0) > 0,
                    'branch' => (string) ($row->branch ?? ''),
                    'department' => (string) ($row->department ?? ''),
                    'designation' => (string) ($row->designation ?? ''),
                    'employee_type' => $row->employee_type ?? null,
                    'work_category' => $row->work_category ?? null,
                    'label' => $name . ' - ' . ($row->ecode ?: $row->dtrid ?: 'No Code'),
                ];
            });

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function assignAll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_employee_id' => ['required', 'integer', 'exists:employee,id'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:employee,id'],
            'effective_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'employee_status' => ['nullable', 'string', 'in:active,inactive,all'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
            'work_category' => ['nullable', 'string', 'in:office,non_office'],
            'overwrite' => ['nullable', 'boolean'],
            'confirmed' => ['accepted'],
        ]);

        $sourceRows = EmSched::effectiveWeeklySchedule(
            (int) $validated['schedule_employee_id'],
            $validated['effective_date']
        );

        if ($sourceRows->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => 'Selected schedule has no weekly schedule rows to copy.',
            ], 422);
        }

        $employeeQuery = DB::table('employee')
            ->select('id', 'ecode', 'dtrid', 'lname', 'fname', 'mname')
            ->whereNotNull('id');

        $selectedEmployeeIds = collect($validated['employee_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($selectedEmployeeIds->isNotEmpty()) {
            $employeeQuery->whereIn('id', $selectedEmployeeIds->all());
        }

        if ($selectedEmployeeIds->isEmpty()) {
            $employeeStatus = $validated['employee_status'] ?? 'active';
            if ($employeeStatus === 'active') {
                $employeeQuery->where('emrem', 1);
            } elseif ($employeeStatus === 'inactive') {
                $employeeQuery->where('emrem', 0);
            }

            if (! empty($validated['branch_id'])) {
                $employeeQuery->where('branch', (int) $validated['branch_id']);
            }

            if (! empty($validated['department_id'])) {
                $employeeQuery->where('dept', (int) $validated['department_id']);
            }

            if (! empty($validated['employee_type']) && Schema::hasColumn('employee', 'employee_type')) {
                $employeeQuery->where('employee_type', $validated['employee_type']);
            }

            if (! empty($validated['work_category']) && Schema::hasColumn('employee', 'work_category')) {
                $employeeQuery->where('work_category', $validated['work_category']);
            }
        }

        $employees = $employeeQuery
            ->orderBy('lname')
            ->orderBy('fname')
            ->get();

        $overwrite = (bool) ($validated['overwrite'] ?? false);
        $effectiveDate = $validated['effective_date'];
        $endDate = $validated['end_date'] ?? null;

        $summary = [
            'total_found' => $employees->count(),
            'assigned' => 0,
            'skipped' => 0,
            'failed' => 0,
            'skipped_details' => [],
            'failed_details' => [],
        ];

        DB::beginTransaction();

        try {
            foreach ($employees as $employee) {
                DB::table('employee')->where('id', $employee->id)->lockForUpdate()->first();
                $priority = (int) EmSched::where('emid', $employee->id)->max('override_priority') + 1;
                $employeeLabel = $this->employeeLabelFromRow($employee);
                $existingCount = EmSched::query()
                    ->where('emid', (int) $employee->id)
                    ->where(function ($query) use ($effectiveDate) {
                        $query->whereDate('effective_date', $effectiveDate)
                            ->orWhereNull('effective_date');
                    })
                    ->count();

                if ($existingCount > 0 && ! $overwrite) {
                    $summary['skipped']++;
                    $summary['skipped_details'][] = $employeeLabel . ' - existing schedule found';
                    continue;
                }

                try {
                    foreach ($sourceRows as $sourceRow) {
                        $match = [
                            'emid' => (int) $employee->id,
                            'sday' => (int) $sourceRow->sday,
                            'effective_date' => $effectiveDate,
                        ];

                        $payload = [
                            'sinam' => $sourceRow->sinam,
                            'soutam' => $sourceRow->soutam,
                            'sinpm' => $sourceRow->sinpm,
                            'soutpm' => $sourceRow->soutpm,
                            'sinot' => $sourceRow->sinot,
                            'soutot' => $sourceRow->soutot,
                            'end_date' => $endDate,
                            'override_priority' => $priority,
                        ];

                        EmSched::query()->updateOrCreate($match, $payload);
                    }

                    $summary['assigned']++;
                } catch (\Throwable $e) {
                    $summary['failed']++;
                    $summary['failed_details'][] = $employeeLabel . ' - ' . $e->getMessage();
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Assign All failed.',
            ], 500);
        }

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Bulk assigned DTR schedule: source_employee=%s; effective_date=%s; end_date=%s; overwrite=%s; total_found=%d; assigned=%d; skipped=%d; failed=%d.',
                $this->employeeAuditLabel((int) $validated['schedule_employee_id']),
                $effectiveDate,
                $endDate ?: 'null',
                $overwrite ? 'yes' : 'no',
                $summary['total_found'],
                $summary['assigned'],
                $summary['skipped'],
                $summary['failed']
            )
        );

        return response()->json([
            'status' => true,
            'message' => 'Assign All completed.',
            'data' => $summary,
        ]);
    }

    public function settings(): JsonResponse
    {
        $reevaluateTo = CarbonImmutable::today()->toDateString();
        if (Schema::hasTable('dtrrec') && Schema::hasColumn('dtrrec', 'dtrdate')) {
            $latestDtrDate = DB::table('dtrrec')->max('dtrdate');
            if ($latestDtrDate !== null) {
                $reevaluateTo = CarbonImmutable::parse($latestDtrDate)->toDateString();
            }
        }

        return response()->json([
            'status' => true,
            'data' => [
                'dtr_late_grace_minutes' => AttendanceSetting::getInt('dtr_late_grace_minutes', 0),
                'dtr_late_grace_per_punch' => AttendanceSetting::getInt('dtr_late_grace_per_punch', 1),
                'dtr_approver_late_grace_minutes' => AttendanceSetting::getInt('dtr_approver_late_grace_minutes', 30),
                'dtr_approver_late_grace_per_day' => AttendanceSetting::getInt('dtr_approver_late_grace_per_day', 1),
                'dtr_undertime_grace_minutes' => AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0),
                'dtr_undertime_grace_per_punch' => AttendanceSetting::getInt('dtr_undertime_grace_per_punch', 1),
                'dtr_approver_undertime_grace_minutes' => AttendanceSetting::getInt('dtr_approver_undertime_grace_minutes', 3),
                'dtr_approver_undertime_grace_per_day' => AttendanceSetting::getInt('dtr_approver_undertime_grace_per_day', 1),
                'night_diff_enabled' => AttendanceSetting::getInt('night_diff_enabled', 1),
                'night_diff_start_time' => AttendanceSetting::getString('night_diff_start_time', '22:00'),
                'night_diff_end_time' => AttendanceSetting::getString('night_diff_end_time', '05:00'),
                'night_diff_rate_percent' => AttendanceSetting::getFloat('night_diff_rate_percent', 10.0),
                'reevaluate_from' => CarbonImmutable::parse($reevaluateTo)->subDays(15)->toDateString(),
                'reevaluate_to' => $reevaluateTo,
            ],
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtr_late_grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'dtr_late_grace_per_punch' => ['required', 'boolean'],
            'dtr_approver_late_grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'dtr_approver_late_grace_per_day' => ['required', 'boolean'],
            'dtr_undertime_grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'dtr_undertime_grace_per_punch' => ['required', 'boolean'],
            'dtr_approver_undertime_grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'dtr_approver_undertime_grace_per_day' => ['required', 'boolean'],
            'night_diff_enabled' => ['required', 'boolean'],
            'night_diff_start_time' => ['required', 'date_format:H:i'],
            'night_diff_end_time' => ['required', 'date_format:H:i'],
            'night_diff_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'reevaluate_from' => ['required', 'date_format:Y-m-d'],
            'reevaluate_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:reevaluate_from'],
        ]);

        $reevaluateFrom = CarbonImmutable::parse($validated['reevaluate_from']);
        $reevaluateTo = CarbonImmutable::parse($validated['reevaluate_to']);
        if ($reevaluateFrom->diffInDays($reevaluateTo) > 30) {
            throw ValidationException::withMessages([
                'reevaluate_to' => 'Choose one payroll cutoff of up to 31 calendar days.',
            ]);
        }

        if (
            ! Schema::hasTable('dtrrec')
            || ! Schema::hasTable('evaltime')
            || ! Schema::hasTable('employee')
            || ! Schema::hasColumn('dtrrec', 'emid')
            || ! Schema::hasColumn('dtrrec', 'dtrdate')
            || ! Schema::hasColumn('employee', 'dtrid')
        ) {
            throw ValidationException::withMessages([
                'reevaluate_from' => 'DTR tables are not available. Settings were not saved.',
            ]);
        }

        $oldValue = AttendanceSetting::getInt('dtr_late_grace_minutes', 0);
        $newValue = (int) $validated['dtr_late_grace_minutes'];
        $oldPerPunch = AttendanceSetting::getInt('dtr_late_grace_per_punch', 1);
        $newPerPunch = (int) $validated['dtr_late_grace_per_punch'];
        $oldApproverValue = AttendanceSetting::getInt('dtr_approver_late_grace_minutes', 30);
        $newApproverValue = (int) $validated['dtr_approver_late_grace_minutes'];
        $oldApproverPerDay = AttendanceSetting::getInt('dtr_approver_late_grace_per_day', 1);
        $newApproverPerDay = (int) $validated['dtr_approver_late_grace_per_day'];
        $oldUndertimeValue = AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0);
        $newUndertimeValue = (int) $validated['dtr_undertime_grace_minutes'];
        $oldUndertimePerPunch = AttendanceSetting::getInt('dtr_undertime_grace_per_punch', 1);
        $newUndertimePerPunch = (int) $validated['dtr_undertime_grace_per_punch'];
        $oldApproverUndertimeValue = AttendanceSetting::getInt('dtr_approver_undertime_grace_minutes', 3);
        $newApproverUndertimeValue = (int) $validated['dtr_approver_undertime_grace_minutes'];
        $oldApproverUndertimePerDay = AttendanceSetting::getInt('dtr_approver_undertime_grace_per_day', 1);
        $newApproverUndertimePerDay = (int) $validated['dtr_approver_undertime_grace_per_day'];

        $reevaluatedEmployees = DB::transaction(function () use (
            $validated,
            $newValue,
            $newPerPunch,
            $newApproverValue,
            $newApproverPerDay,
            $newUndertimeValue,
            $newUndertimePerPunch,
            $newApproverUndertimeValue,
            $newApproverUndertimePerDay,
            $reevaluateFrom,
            $reevaluateTo
        ): int {
            AttendanceSetting::setValue(
                'dtr_late_grace_minutes',
                $newValue,
                'Global grace period in minutes before AM/PM time-in is counted as late.'
            );
            AttendanceSetting::setValue(
                'dtr_late_grace_per_punch',
                $newPerPunch,
                'Apply the late grace period separately to each AM/PM time-in when enabled; otherwise share it across the payroll period.'
            );
            AttendanceSetting::setValue(
                'dtr_approver_late_grace_minutes',
                $newApproverValue,
                'Late-grace allowance for employees with the Approval permission; scope is controlled by dtr_approver_late_grace_per_day.'
            );
            AttendanceSetting::setValue(
                'dtr_approver_late_grace_per_day',
                $newApproverPerDay,
                'Give the approver late-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.'
            );
            AttendanceSetting::setValue(
                'dtr_undertime_grace_minutes',
                $newUndertimeValue,
                'Global grace period in minutes before AM/PM time-out is counted as undertime.'
            );
            AttendanceSetting::setValue(
                'dtr_undertime_grace_per_punch',
                $newUndertimePerPunch,
                'Apply the undertime grace period separately to each AM/PM time-out when enabled; otherwise share it across the payroll period.'
            );
            AttendanceSetting::setValue(
                'dtr_approver_undertime_grace_minutes',
                $newApproverUndertimeValue,
                'Undertime-grace allowance for employees with the Approval permission; scope is controlled by dtr_approver_undertime_grace_per_day.'
            );
            AttendanceSetting::setValue(
                'dtr_approver_undertime_grace_per_day',
                $newApproverUndertimePerDay,
                'Give the approver undertime-grace allowance once per day when enabled; otherwise share one allowance across the cutoff.'
            );

            AttendanceSetting::setValue(
                'night_diff_enabled',
                (int) $validated['night_diff_enabled'],
                'Enable automatic night shift differential calculation.'
            );
            AttendanceSetting::setValue(
                'night_diff_start_time',
                $validated['night_diff_start_time'],
                'Night differential start time.'
            );
            AttendanceSetting::setValue(
                'night_diff_end_time',
                $validated['night_diff_end_time'],
                'Night differential end time.'
            );
            AttendanceSetting::setValue(
                'night_diff_rate_percent',
                $validated['night_diff_rate_percent'],
                'Night differential premium percentage.'
            );

            $dtrIds = DB::table('dtrrec as dr')
                ->join('employee as e', 'e.dtrid', '=', 'dr.emid')
                ->whereDate('dr.dtrdate', '>=', $reevaluateFrom->toDateString())
                ->whereDate('dr.dtrdate', '<=', $reevaluateTo->toDateString())
                ->whereNotNull('dr.emid')
                ->where('dr.emid', '<>', '')
                ->distinct()
                ->orderBy('dr.emid')
                ->pluck('dr.emid');

            $evaluator = app(\App\Services\DTR\DtrEvaluationService::class);
            foreach ($dtrIds as $dtrId) {
                $evaluator->reevaluateStoredRange(
                    (string) $dtrId,
                    $reevaluateFrom->toDateString(),
                    $reevaluateTo->toDateString()
                );
            }

            return $dtrIds->count();
        });

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated DTR settings and reevaluated %d employees from %s to %s: employee late %d -> %d minutes (per time-in %d -> %d); approver late %d -> %d minutes (per day %d -> %d); employee undertime %d -> %d minutes (per time-out %d -> %d); approver undertime %d -> %d minutes (per day %d -> %d).',
                $reevaluatedEmployees,
                $reevaluateFrom->toDateString(),
                $reevaluateTo->toDateString(),
                $oldValue,
                $newValue,
                $oldPerPunch,
                $newPerPunch,
                $oldApproverValue,
                $newApproverValue,
                $oldApproverPerDay,
                $newApproverPerDay,
                $oldUndertimeValue,
                $newUndertimeValue,
                $oldUndertimePerPunch,
                $newUndertimePerPunch,
                $oldApproverUndertimeValue,
                $newApproverUndertimeValue,
                $oldApproverUndertimePerDay,
                $newApproverUndertimePerDay
            )
        );

        return response()->json([
            'status' => true,
            'message' => sprintf(
                'DTR settings saved and %d employees reevaluated for %s to %s. Saved punches were preserved.',
                $reevaluatedEmployees,
                $reevaluateFrom->toDateString(),
                $reevaluateTo->toDateString()
            ),
            'data' => [
                'dtr_late_grace_minutes' => $newValue,
                'dtr_late_grace_per_punch' => $newPerPunch,
                'dtr_approver_late_grace_minutes' => $newApproverValue,
                'dtr_approver_late_grace_per_day' => $newApproverPerDay,
                'dtr_undertime_grace_minutes' => $newUndertimeValue,
                'dtr_undertime_grace_per_punch' => $newUndertimePerPunch,
                'dtr_approver_undertime_grace_minutes' => $newApproverUndertimeValue,
                'dtr_approver_undertime_grace_per_day' => $newApproverUndertimePerDay,
                'reevaluated_employees' => $reevaluatedEmployees,
                'reevaluate_from' => $reevaluateFrom->toDateString(),
                'reevaluate_to' => $reevaluateTo->toDateString(),
            ],
        ]);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep logging non-blocking by existing project pattern
        }
    }

    private function reevaluateStoredDtrRange(int $employeeId, string $fromDate, ?string $toDate = null): void
    {
        if (! Schema::hasTable('dtrrec') || ! Schema::hasTable('evaltime')) {
            return;
        }

        $dtrid = DB::table('employee')->where('id', $employeeId)->value('dtrid');
        if ($dtrid === null || $dtrid === '') {
            return;
        }

        $query = DB::table('dtrrec')
            ->where('emid', (string) $dtrid)
            ->whereDate('dtrdate', '>=', $fromDate);

        if ($toDate !== null && $toDate !== '') {
            $query->whereDate('dtrdate', '<=', $toDate);
        }

        $lastDate = $query->max('dtrdate');
        if ($lastDate === null) {
            return;
        }

        app(\App\Services\DTR\DtrEvaluationService::class)
            ->reevaluateStoredRange(
                (string) $dtrid,
                $fromDate,
                $toDate ?: substr((string) $lastDate, 0, 10),
            );
    }

    private function employeeAuditLabel(?int $employeeId): string
    {
        if (! $employeeId) {
            return 'id=Unknown, code=Unknown, name=Unknown';
        }

        $employee = DB::table('employee')
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->where('id', $employeeId)
            ->first();

        if (! $employee) {
            return sprintf('id=%d, code=Unknown, name=Unknown', $employeeId);
        }

        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname)
                ? ' ' . strtoupper(substr((string) $employee->mname, 0, 1)) . '.'
                : '')
        );

        return sprintf(
            'id=%d, code=%s, name=%s',
            (int) $employee->id,
            $employee->ecode ?: 'Unknown',
            $name !== '' ? $name : 'Unknown'
        );
    }

    private function employeeLabelFromRow(object $employee): string
    {
        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname)
                ? ' ' . strtoupper(substr((string) $employee->mname, 0, 1)) . '.'
                : '')
        );

        return sprintf(
            '%s (%s)',
            $name !== '' ? $name : 'Unknown Employee',
            $employee->ecode ?: ($employee->dtrid ?: 'No Code')
        );
    }

    private function dayLabel(int $day): string
    {
        return match ($day) {
            1 => 'Day 1',
            2 => 'Day 2',
            3 => 'Day 3',
            4 => 'Day 4',
            5 => 'Day 5',
            6 => 'Day 6',
            7 => 'Day 7',
            default => 'Day ' . $day,
        };
    }

    private function timeValue(?string $value): string
    {
        return $value !== null && $value !== '' ? $value : 'null';
    }
}
