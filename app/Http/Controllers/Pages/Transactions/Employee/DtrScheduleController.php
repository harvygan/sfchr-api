<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\EmSched;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DtrScheduleController extends Controller
{
    public function __construct()
    {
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

    public function index()
    {

        $this->logHistory('View DTR Schedule Page', 'View');

        return view('pages.transaction.employee.dtr_schedule');
    }

    public function list(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'branch_id'     => 'nullable|integer',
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

        $this->logHistory('Load DTR Schedule List', 'View');

        return response()->json([
            'status' => true,
            'data'   => $rows,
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
                    'sinam'  => '08:00',
                    'soutam' => '12:00',
                    'sinpm'  => '13:00',
                    'soutpm' => '17:00',
                    'sinot'  => '17:00',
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
                'id'      => $row->id,
                'sday'    => (int) $row->sday,
                'sinam'   => $row->sinam,
                'soutam'  => $row->soutam,
                'sinpm'   => $row->sinpm,
                'soutpm'  => $row->soutpm,
                'sinot'   => $row->sinot,
                'soutot'  => $row->soutot,
            ];
        });

        $this->logHistory('View Employee DTR Schedule', 'View');

        return response()->json([
            'status' => true,
            'data'   => $mapped,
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
            foreach ($validated['rows'] as $row) {
                $schedule = EmSched::findOrFail($row['id']);

                $schedule->sinam = $row['sinam'] ?: null;
                $schedule->soutam = $row['soutam'] ?: null;
                $schedule->sinpm = $row['sinpm'] ?: null;
                $schedule->soutpm = $row['soutpm'] ?: null;

                $schedule->save();
            }

            DB::commit();

            $this->logHistory('Update Employee DTR Schedule', 'Update');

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

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
        }
    }
}