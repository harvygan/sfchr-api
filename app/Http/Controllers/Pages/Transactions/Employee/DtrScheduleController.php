<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\EmSched;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);

        $this->middleware('permission:update dtr schedule')->only([
            'updateSchedule',
            'saveSchedule',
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

        $rows = EmSched::query()
            ->where('emid', $employeeId)
            ->orderBy('sday')
            ->get([
                'id',
                'emid',
                'sday',
                'sinam',
                'soutam',
                'sinpm',
                'soutpm',
                'sinot',
                'soutot',
            ]);

        $mapped = $rows->map(function ($row) {
            return [
                'id' => $row->id,
                'sday' => (int) $row->sday,
                'sinam' => $row->sinam,
                'soutam' => $row->soutam,
                'sinpm' => $row->sinpm,
                'soutpm' => $row->soutpm,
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
                ];

                $newValues = [
                    'sinam' => $row['sinam'] ?: null,
                    'soutam' => $row['soutam'] ?: null,
                    'sinpm' => $row['sinpm'] ?: null,
                    'soutpm' => $row['soutpm'] ?: null,
                ];

                $schedule->sinam = $newValues['sinam'];
                $schedule->soutam = $newValues['soutam'];
                $schedule->sinpm = $newValues['sinpm'];
                $schedule->soutpm = $newValues['soutpm'];

                $schedule->save();

                $fieldChanges = [];

                foreach (['sinam', 'soutam', 'sinpm', 'soutpm'] as $field) {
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
