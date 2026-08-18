<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSetting;
use App\Models\EmSched;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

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
            'scheduleOptions',
            'settings',
        ]);

        $this->middleware('permission:update dtr schedule')->only([
            'updateSchedule',
            'saveSchedule',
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

        for ($day = 1; $day <= 7; $day++) {
            EmSched::firstOrCreate(
                [
                    'emid' => $employeeId,
                    'sday' => $day,
                    'effective_date' => null,
                ],
                [
                    'sinam' => '08:00',
                    'soutam' => '12:00',
                    'sinpm' => '13:00',
                    'soutpm' => '17:00',
                    'sinot' => '17:00',
                    'soutot' => '24:00',
                ]
            );
        }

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
            ]
        );

        $mapped = $rows->map(function ($row) {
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

    public function saveSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.id' => 'required|integer|exists:emsched,id',
            'rows.*.sinam' => 'nullable|date_format:H:i',
            'rows.*.soutam' => 'nullable|date_format:H:i',
            'rows.*.sinpm' => 'nullable|date_format:H:i',
            'rows.*.soutpm' => 'nullable|date_format:H:i',
            'rows.*.effective_date' => 'nullable|date',
            'rows.*.end_date' => 'nullable|date',
        ]);

        DB::beginTransaction();

        try {
            $employeeIds = [];
            $changeDetails = [];

            foreach ($validated['rows'] as $row) {
                $schedule = EmSched::findOrFail($row['id']);

                $employeeIds[] = (int) $schedule->emid;

                $oldValues = [
                    'sinam' => $schedule->sinam,
                    'soutam' => $schedule->soutam,
                    'sinpm' => $schedule->sinpm,
                    'soutpm' => $schedule->soutpm,
                    'effective_date' => $schedule->effective_date,
                    'end_date' => $schedule->end_date,
                ];

                $newValues = [
                    'sinam' => $row['sinam'] ?: null,
                    'soutam' => $row['soutam'] ?: null,
                    'sinpm' => $row['sinpm'] ?: null,
                    'soutpm' => $row['soutpm'] ?: null,
                    'effective_date' => $row['effective_date'] ?? $schedule->effective_date,
                    'end_date' => $row['end_date'] ?? $schedule->end_date,
                ];

                $schedule->sinam = $newValues['sinam'];
                $schedule->soutam = $newValues['soutam'];
                $schedule->sinpm = $newValues['sinpm'];
                $schedule->soutpm = $newValues['soutpm'];
                $schedule->effective_date = $newValues['effective_date'];
                $schedule->end_date = $newValues['end_date'];

                $schedule->save();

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
        $rows = DB::table('employee as e')
            ->join('emsched as s', 's.emid', '=', 'e.id')
            ->select([
                'e.id',
                'e.ecode',
                'e.dtrid',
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
            ])
            ->groupBy('e.id', 'e.ecode', 'e.dtrid', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(500)
            ->get()
            ->map(function ($row) {
                $name = trim((string) $row->name);

                return [
                    'id' => (int) $row->id,
                    'name' => $name,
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
        return response()->json([
            'status' => true,
            'data' => [
                'dtr_late_grace_minutes' => AttendanceSetting::getInt('dtr_late_grace_minutes', 0),
            ],
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtr_late_grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        $oldValue = AttendanceSetting::getInt('dtr_late_grace_minutes', 0);
        $newValue = (int) $validated['dtr_late_grace_minutes'];

        AttendanceSetting::setValue(
            'dtr_late_grace_minutes',
            $newValue,
            'Global grace period in minutes before AM/PM time-in is counted as late.'
        );

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated DTR late grace period setting: %d minutes -> %d minutes.',
                $oldValue,
                $newValue
            )
        );

        return response()->json([
            'status' => true,
            'message' => 'DTR settings saved successfully.',
            'data' => [
                'dtr_late_grace_minutes' => $newValue,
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
