<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\SchedSpecial;
use App\Models\SchedSpecialDetModel;
use App\Models\AttendanceSetting;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DtrMonthlyScheduleController extends Controller
{
    private const MODULE_KEY = 'dtr_monthly_schedule';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EmployeeScheduleResolver $scheduleResolver
    ) {
        $this->middleware('permission:transched dtrmonthsched')->only([
            'index',
            'load',
            'loadSchedule',
        ]);

        $this->middleware('permission:transched dtrmonthsched add')->only([
            'employeeOptions',
            'addEmployee',
        ]);

        $this->middleware('permission:transched dtrmonthsched upd')->only([
            'saveSchedule',
        ]);

        $this->middleware('permission:transched dtrmonthsched del')->only([
            'deleteEmployee',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed DTR monthly schedule page for managing employee monthly schedules.'
        );

        return view('pages.transaction.schedule.dtr_monthly_schedule');
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        $rows = DB::table('schedspecial as ss')
            ->join('employee as e', 'e.dtrid', '=', 'ss.emid')
            ->where('ss.lmnth', (int) $validated['month'])
            ->where('ss.lyr', (int) $validated['year'])
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->select([
                'ss.id',
                DB::raw("
                    TRIM(
                        CONCAT(
                            COALESCE(e.lname, ''),
                            ', ',
                            COALESCE(e.fname, ''),
                            CASE
                                WHEN e.mname IS NOT NULL AND e.mname <> '' AND UPPER(e.mname) <> 'NA'
                                THEN CONCAT(' ', e.mname)
                                ELSE ''
                            END
                        )
                    ) as name
                "),
            ])
            ->get();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function employeeOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string'],
        ]);

        $month = isset($validated['month']) ? (int) $validated['month'] : null;
        $year = isset($validated['year']) ? (int) $validated['year'] : null;
        $q = trim((string) ($validated['q'] ?? ''));

        $query = DB::table('employee as em')
            ->leftJoin('combranch as b', 'b.id', '=', 'em.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'em.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'em.empos')
            ->select([
                'em.id',
                'em.dtrid',
                'em.ecode as emp_id_no',
                'em.branch as branch_id',
                'em.dept as department_id',
                'b.name as branch',
                'd.name as department',
                DB::raw("
                    TRIM(
                        CONCAT(
                            COALESCE(em.lname, ''),
                            ', ',
                            COALESCE(em.fname, ''),
                            CASE
                                WHEN em.mname IS NOT NULL AND em.mname <> '' AND UPPER(em.mname) <> 'NA'
                                THEN CONCAT(' ', em.mname)
                                ELSE ''
                            END
                        )
                    ) as name
                "),
                DB::raw("COALESCE(p.title, em.designation, '') as designation"),
            ])
            ->whereNotNull('em.dtrid')
            ->where('em.dtrid', '<>', '')
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        if ($month && $year) {
            $existingDtrIds = SchedSpecial::query()
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->pluck('emid')
                ->filter()
                ->values()
                ->all();

            if (! empty($existingDtrIds)) {
                $query->whereNotIn('em.dtrid', $existingDtrIds);
            }
        }

        if (! empty($validated['branch_id'])) {
            $query->where('em.branch', (int) $validated['branch_id']);
        }

        if (! empty($validated['department_id'])) {
            $query->where('em.dept', (int) $validated['department_id']);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('em.ecode', 'like', "%{$q}%")
                    ->orWhere('em.lname', 'like', "%{$q}%")
                    ->orWhere('em.fname', 'like', "%{$q}%")
                    ->orWhere('em.mname', 'like', "%{$q}%");
            });
        }

        $list = $query->limit(500)->get()->map(function ($row) {
            return [
                'id' => (int) $row->id,
                'emp_id_no' => $row->emp_id_no,
                'name' => trim((string) $row->name),
                'branch_id' => $row->branch_id ? (int) $row->branch_id : null,
                'branch' => $row->branch ?? '',
                'department_id' => $row->department_id ? (int) $row->department_id : null,
                'department' => $row->department ?? '',
                'designation' => $row->designation ?? '',
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function addEmployee(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'emp_id' => 'required|integer|exists:employee,id',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        $employee = EmployeeModel::query()
            ->select('id', 'dtrid', 'ecode', 'lname', 'fname', 'mname')
            ->find($validated['emp_id']);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        if (empty($employee->dtrid)) {
            return response()->json([
                'status' => false,
                'message' => 'Employee has no DTR ID.',
            ], 422);
        }

        $exists = SchedSpecial::query()
            ->where('emid', $employee->dtrid)
            ->where('lmnth', (int) $validated['month'])
            ->where('lyr', (int) $validated['year'])
            ->exists();

        if ($exists) {
            return response()->json([
                'status' => false,
                'message' => 'Employee already has a monthly schedule for this period.',
            ], 409);
        }

        DB::beginTransaction();

        try {
            $schedule = SchedSpecial::create([
                'emid' => $employee->dtrid,
                'lmnth' => (int) $validated['month'],
                'lyr' => (int) $validated['year'],
                'initialized_from_weekly_at' => now(),
                'is_active' => false,
            ]);

            $daysInMonth = cal_days_in_month(
                CAL_GREGORIAN,
                (int) $validated['month'],
                (int) $validated['year']
            );

            $detailRows = [];
            $weekly = $this->scheduleResolver->monthSnapshot(
                $employee,
                (int) $validated['year'],
                (int) $validated['month']
            );

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = sprintf('%04d-%02d-%02d', (int) $validated['year'], (int) $validated['month'], $day);
                $resolved = $weekly[$date];
                $detailRows[] = [
                    'schedspec' => $schedule->id,
                    'specdate' => $date,
                    'day_type' => $resolved['day_type'],
                    'is_overnight' => $resolved['is_overnight'],
                    'amintime' => $resolved['am_in'],
                    'amouttime' => $resolved['am_out'],
                    'pmintime' => $resolved['pm_in'],
                    'pmouttime' => $resolved['pm_out'],
                    'aminottime' => null,
                    'amoutottime' => null,
                    'pminottime' => null,
                    'pmoutottime' => null,
                ];
            }

            SchedSpecialDetModel::insert($detailRows);

            DB::commit();

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created DTR monthly schedule: %s; created daily schedule rows=%d.',
                    $this->describeSchedule($schedule, $employee),
                    $daysInMonth
                ),
                employeeId: (int) $employee->id
            );

            return response()->json([
                'status' => true,
                'message' => 'Employee added to monthly schedule successfully.',
                'data' => [
                    'schedule_id' => $schedule->id,
                    'rows_count' => $daysInMonth,
                ],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('DTR monthly addEmployee failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to add employee schedule.',
            ], 500);
        }
    }

    public function loadSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'emp_id' => 'required|integer',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        try {
            $schedule = SchedSpecial::query()
                ->where('id', (int) $validated['emp_id'])
                ->where('lmnth', (int) $validated['month'])
                ->where('lyr', (int) $validated['year'])
                ->first();

            if (! $schedule) {
                return response()->json([
                    'status' => false,
                    'message' => 'Schedule not found.',
                ], 404);
            }

            $details = SchedSpecialDetModel::query()
                ->where('schedspec', $schedule->id)
                ->orderBy('specdate')
                ->get();

            $employee = EmployeeModel::query()->where('dtrid', $schedule->emid)->firstOrFail();
            $weekly = $this->scheduleResolver->monthSnapshot(
                $employee,
                (int) $validated['year'],
                (int) $validated['month']
            );
            $mapped = [];

            foreach ($details as $detail) {
                $dateKey = $detail->specdate instanceof \Carbon\Carbon
                    ? $detail->specdate->format('Y-m-d')
                    : date('Y-m-d', strtotime((string) $detail->specdate));

                $stored = [
                    'source' => 'monthly',
                    'day_type' => $detail->day_type ?: 'rest',
                    'is_overnight' => (bool) $detail->is_overnight,
                    'amintime' => $this->displayTime($detail->amintime),
                    'amouttime' => $this->displayTime($detail->amouttime),
                    'pmintime' => $this->displayTime($detail->pmintime),
                    'pmouttime' => $this->displayTime($detail->pmouttime),
                    'aminottime' => $this->displayTime($detail->aminottime),
                    'amoutottime' => $this->displayTime($detail->amoutottime),
                    'pminottime' => $this->displayTime($detail->pminottime),
                    'pmoutottime' => $this->displayTime($detail->pmoutottime),
                ];
                $fallback = $weekly[$dateKey] ?? null;
                $mapped[$dateKey] = $schedule->initialized_from_weekly_at === null && $detail->day_type === null
                    ? $this->displaySchedule($fallback ?? [])
                    : $stored;
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'sched_id' => $schedule->id,
                    'schedule' => $mapped,
                    'weekly_schedule' => collect($weekly)->map(fn (array $row) => $this->displaySchedule($row))->all(),
                    'initialized' => $schedule->initialized_from_weekly_at !== null,
                    'night_differential' => [
                        'enabled' => AttendanceSetting::getInt('night_diff_enabled', 1) === 1,
                        'start' => AttendanceSetting::getString('night_diff_start_time', '22:00'),
                        'end' => AttendanceSetting::getString('night_diff_end_time', '05:00'),
                        'rate_percent' => AttendanceSetting::getFloat('night_diff_rate_percent', 10),
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('DTR monthly loadSchedule failed', [
                'payload' => $request->all(),
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function saveSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'emp_id' => 'required|integer',
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
            'rows' => 'required',
        ]);

        try {
            $schedule = SchedSpecial::with('employee')
                ->where('id', (int) $validated['emp_id'])
                ->where('lmnth', (int) $validated['month'])
                ->where('lyr', (int) $validated['year'])
                ->first();

            if (! $schedule) {
                return response()->json([
                    'status' => false,
                    'message' => 'Schedule not found for the selected period.',
                ], 404);
            }

            $rows = is_array($request->rows)
                ? $request->rows
                : json_decode($request->rows, true);

            if (! is_array($rows)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Invalid schedule rows payload.',
                ], 422);
            }

            $daysInMonth = cal_days_in_month(CAL_GREGORIAN, (int) $validated['month'], (int) $validated['year']);
            $rowValidator = Validator::make(['rows' => $rows], [
                'rows' => ['required', 'array', 'size:' . $daysInMonth],
                'rows.*.date' => ['required', 'date_format:Y-m-d'],
                'rows.*.day_type' => ['required', 'in:work,rest'],
                'rows.*.am_in' => ['nullable', 'date_format:H:i'],
                'rows.*.am_out' => ['nullable', 'date_format:H:i'],
                'rows.*.pm_in' => ['nullable', 'date_format:H:i'],
                'rows.*.pm_out' => ['nullable', 'date_format:H:i'],
            ]);
            $rowValidator->after(function ($validator) use ($rows, $validated): void {
                $prefix = sprintf('%04d-%02d-', (int) $validated['year'], (int) $validated['month']);
                foreach ($rows as $index => $row) {
                    if (! str_starts_with((string) ($row['date'] ?? ''), $prefix)) {
                        $validator->errors()->add("rows.{$index}.date", 'The date must belong to the selected month.');
                    }
                    if (($row['day_type'] ?? '') !== 'work') {
                        continue;
                    }
                    $amComplete = ! empty($row['am_in']) && ! empty($row['am_out']);
                    $pmComplete = ! empty($row['pm_in']) && ! empty($row['pm_out']);
                    $partialPair = (empty($row['am_in']) xor empty($row['am_out']))
                        || (empty($row['pm_in']) xor empty($row['pm_out']));
                    if ($partialPair || (! $amComplete && ! $pmComplete)) {
                        $validator->errors()->add("rows.{$index}", 'A work day needs at least one complete IN/OUT pair.');
                    }
                    if (($amComplete && $row['am_in'] === $row['am_out']) || ($pmComplete && $row['pm_in'] === $row['pm_out'])) {
                        $validator->errors()->add("rows.{$index}", 'IN and OUT cannot be the same time.');
                    }
                }
            });
            if ($rowValidator->fails()) {
                return response()->json([
                    'status' => false,
                    'message' => $rowValidator->errors()->first(),
                    'errors' => $rowValidator->errors(),
                ], 422);
            }

            $existingDetails = SchedSpecialDetModel::query()
                ->where('schedspec', $schedule->id)
                ->get()
                ->keyBy(function (SchedSpecialDetModel $detail) {
                    return $detail->specdate instanceof \Carbon\Carbon
                        ? $detail->specdate->format('Y-m-d')
                        : date('Y-m-d', strtotime((string) $detail->specdate));
                });

            DB::beginTransaction();

            foreach ($rows as $row) {
                $date = $row['date'] ?? null;
                $isRest = $row['day_type'] === 'rest';
                $amIn = $isRest ? null : $this->nullableTime($row['am_in'] ?? null);
                $amOut = $isRest ? null : $this->nullableTime($row['am_out'] ?? null);
                $pmIn = $isRest ? null : $this->nullableTime($row['pm_in'] ?? null);
                $pmOut = $isRest ? null : $this->nullableTime($row['pm_out'] ?? null);
                $overnight = $this->pairIsOvernight($amIn, $amOut) || $this->pairIsOvernight($pmIn, $pmOut);

                SchedSpecialDetModel::query()->updateOrCreate(
                    ['schedspec' => $schedule->id, 'specdate' => $date],
                    [
                        'day_type' => $row['day_type'],
                        'is_overnight' => $overnight,
                        'amintime' => $amIn,
                        'amouttime' => $amOut,
                        'pmintime' => $pmIn,
                        'pmouttime' => $pmOut,
                    ]
                );
            }

            $schedule->update([
                'initialized_from_weekly_at' => $schedule->initialized_from_weekly_at ?? now(),
                // Saving edits makes this a pending draft. HR explicitly
                // activates and applies it from Monthly Evaluated DTR.
                'is_active' => false,
            ]);

            DB::commit();

            $changeSummary = $this->buildScheduleChangeSummary($rows, $existingDetails);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated DTR monthly schedule: %s; changes: %s.',
                    $this->describeSchedule($schedule, $schedule->employee),
                    $changeSummary
                ),
                employeeId: $schedule->employee?->id
            );

            return response()->json([
                'status' => true,
                'message' => 'Monthly schedule saved as pending. Open Monthly Evaluated DTR and click Evaluate to activate it.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('DTR monthly saveSchedule failed', [
                'payload' => $request->all(),
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteEmployee(Request $request, $empId): JsonResponse
    {
        $validated = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        $schedule = SchedSpecial::with('employee')
            ->where('id', (int) $empId)
            ->where('lmnth', (int) $validated['month'])
            ->where('lyr', (int) $validated['year'])
            ->first();

        if (! $schedule) {
            return response()->json([
                'status' => false,
                'message' => 'No schedule found to delete.',
            ], 404);
        }

        DB::beginTransaction();

        try {
            $detailsCount = SchedSpecialDetModel::query()
                ->where('schedspec', $schedule->id)
                ->count();

            SchedSpecialDetModel::query()
                ->where('schedspec', $schedule->id)
                ->delete();

            $scheduleSummary = $this->describeSchedule($schedule, $schedule->employee);
            $employeeId = $schedule->employee?->id;

            $schedule->delete();

            DB::commit();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted DTR monthly schedule: %s; deleted daily schedule rows=%d.',
                    $scheduleSummary,
                    $detailsCount
                ),
                employeeId: $employeeId
            );

            return response()->json([
                'status' => true,
                'message' => 'Monthly override deleted. The weekly schedule is restored for future DTR evaluation; re-evaluate the period to refresh existing DTR results.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('DTR monthly deleteEmployee failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to delete schedule.',
            ], 500);
        }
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
        } catch (\Throwable) {
            // Keep logging non-blocking so monthly schedule actions still work.
        }
    }

    private function describeSchedule(SchedSpecial $schedule, ?EmployeeModel $employee = null): string
    {
        $employee ??= $schedule->employee;

        return sprintf(
            'schedule_id=%d, employee=%s, period=%04d-%02d',
            (int) $schedule->id,
            $this->describeEmployeeReference($employee, $schedule->emid),
            (int) $schedule->lyr,
            (int) $schedule->lmnth
        );
    }

    private function describeEmployeeReference(?EmployeeModel $employee, mixed $dtrId = null): string
    {
        if ($employee === null && $dtrId !== null) {
            $employee = EmployeeModel::query()
                ->select('id', 'dtrid', 'ecode', 'lname', 'fname', 'mname')
                ->where('dtrid', $dtrId)
                ->first();
        }

        if ($employee === null) {
            return 'id=Unknown, dtrid=' . $this->formatAuditValue($dtrId) . ', ecode=Unknown, name=Unknown';
        }

        return sprintf(
            'id=%d, dtrid=%s, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->dtrid),
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->buildEmployeeName($employee))
        );
    }

    private function buildEmployeeName(EmployeeModel $employee): string
    {
        $last = trim((string) $employee->lname);
        $first = trim((string) $employee->fname);
        $middle = trim((string) $employee->mname);

        $given = trim($first . ' ' . $middle);

        if ($last !== '' && $given !== '') {
            return $last . ', ' . $given;
        }

        return trim($last . ' ' . $given);
    }

    private function buildScheduleChangeSummary(array $rows, $existingDetails): string
    {
        $changes = [];

        foreach ($rows as $row) {
            $date = $row['date'] ?? null;

            if (! $date) {
                continue;
            }

            $existing = $existingDetails->get($date);

            $fieldMap = [
                'am_in' => 'amintime',
                'am_out' => 'amouttime',
                'pm_in' => 'pmintime',
                'pm_out' => 'pmouttime',
            ];

            $dateChanges = [];

            foreach ($fieldMap as $payloadField => $dbField) {
                $oldValue = $existing ? $this->displayTime($existing->{$dbField}) : null;
                $newValue = $this->displayTime($this->nullableTime($row[$payloadField] ?? null));

                if ((string) $oldValue !== (string) $newValue) {
                    $dateChanges[] = sprintf(
                        '%s: %s -> %s',
                        $payloadField,
                        $this->formatAuditValue($oldValue),
                        $this->formatAuditValue($newValue)
                    );
                }
            }

            if ($dateChanges !== []) {
                $changes[] = sprintf(
                    '%s [%s]',
                    $date,
                    implode('; ', $dateChanges)
                );
            }
        }

        if ($changes === []) {
            return 'no daily schedule values changed';
        }

        $preview = array_slice($changes, 0, 5);

        if (count($changes) > 5) {
            $preview[] = sprintf('plus %d more date changes', count($changes) - 5);
        }

        return implode('; ', $preview);
    }

    private function nullableTime($value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $value)) {
            return $value . ':00';
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }

        return null;
    }

    private function displaySchedule(array $schedule): array
    {
        return [
            'source' => $schedule['source'] ?? 'weekly',
            'day_type' => $schedule['day_type'] ?? 'rest',
            'is_overnight' => (bool) ($schedule['is_overnight'] ?? false),
            'amintime' => $this->displayTime($schedule['am_in'] ?? null),
            'amouttime' => $this->displayTime($schedule['am_out'] ?? null),
            'pmintime' => $this->displayTime($schedule['pm_in'] ?? null),
            'pmouttime' => $this->displayTime($schedule['pm_out'] ?? null),
        ];
    }

    private function pairIsOvernight(?string $start, ?string $end): bool
    {
        return $start !== null && $end !== null && strcmp($end, $start) < 0;
    }

    private function displayTime($value): ?string
    {
        if (! $value) {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
