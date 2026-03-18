<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrOvertimeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $this->logHistory('View DTR Overtime Record Page', 'View');

        return view('pages.transaction.daily_time_record.overtime_record', compact(
            'branches',
            'departments'
        ));
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch'     => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month'      => ['required', 'integer', 'between:1,12'],
            'year'       => ['required', 'integer', 'between:2000,2100'],
            'cutoff'     => ['nullable', 'string', 'in:15,30,1530,1,2,3'],
        ]);

        $branch     = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $month      = str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT);
        $year       = (int) $request->year;
        $cutoff     = (string) ($request->cutoff ?? '15');

        [$startDate, $endDate, $legacyPeriod] = $this->resolvePeriod($year, $month, $cutoff);

        $employees = EmployeeModel::query()
            ->select([
                'id',
                'ecode',
                'dtrid',
                'lname',
                'fname',
                'mname',
                'branch',
                'dept',
                'emrem',
            ])
            ->where('emrem', 1)
            ->when($branch !== null && $department !== null, function ($query) use ($branch, $department) {
                $query->where('branch', $branch)
                    ->where('dept', $department);
            })
            ->when($branch !== null && $department === null, function ($query) use ($branch) {
                $query->where('branch', $branch);
            })
            ->when($branch === null && $department !== null, function ($query) use ($department) {
                $query->where('dept', $department);
            })
            ->withSum(['evalTimes as total_ot_minutes' => function ($query) use ($startDate, $endDate) {
                $query->whereBetween('ddate', [$startDate, $endDate]);
            }], 'otime')
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $list = $employees->map(function (EmployeeModel $employee) {
            $totalMinutes = (int) ($employee->total_ot_minutes ?? 0);

            return [
                'employee_row_id' => (int) $employee->id,
                'employee_id'     => $employee->ecode,
                'dtrid'           => $employee->dtrid,
                'name'            => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'total_ot_minutes' => $totalMinutes,
                'no_ot'            => $this->formatLegacyDuration($totalMinutes),
                'can_post'         => $totalMinutes > 0,
            ];
        });

        $this->logHistory(
            'Load DTR Overtime Record: ' . json_encode([
                'branch'      => $branch,
                'department'  => $department,
                'month'       => $month,
                'year'        => $year,
                'cutoff'      => $cutoff,
                'legacy_type' => $legacyPeriod,
                'start_date'  => $startDate,
                'end_date'    => $endDate,
            ]),
            'View'
        );

        return response()->json([
            'status' => true,
            'list'   => $list,
            'used'   => [
                'branch'      => $branch,
                'department'  => $department,
                'month'       => $month,
                'year'        => $year,
                'cutoff'      => $cutoff,
                'legacy_type' => $legacyPeriod,
                'start_date'  => $startDate,
                'end_date'    => $endDate,
            ],
        ]);
    }

    private function resolvePeriod(int $year, string $month, string $cutoff): array
    {
        $monthInt = (int) $month;
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $monthInt, $year);

        return match ($cutoff) {
            '15', '1' => [
                sprintf('%04d-%02d-01', $year, $monthInt),
                sprintf('%04d-%02d-15', $year, $monthInt),
                1,
            ],
            '30', '2' => [
                sprintf('%04d-%02d-16', $year, $monthInt),
                sprintf('%04d-%02d-%02d', $year, $monthInt, $daysInMonth),
                2,
            ],
            '1530', '3' => [
                sprintf('%04d-%02d-01', $year, $monthInt),
                sprintf('%04d-%02d-%02d', $year, $monthInt, $daysInMonth),
                3,
            ],
            default => [
                sprintf('%04d-%02d-01', $year, $monthInt),
                sprintf('%04d-%02d-15', $year, $monthInt),
                1,
            ],
        };
    }

    private function formatLegacyDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0';
        }

        $day = intdiv($minutes, 480);
        $hour = intdiv($minutes - ($day * 480), 60);
        $min = $minutes - ($day * 480) - ($hour * 60);

        if ($day > 0) {
            return "{$day}d {$hour}h {$min}m";
        }

        if ($hour > 0) {
            return "{$hour}h {$min}m";
        }

        if ($min > 0) {
            return "{$min}m";
        }

        return '0';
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
            // Keep page functional even if logging fails
        }
    }
}