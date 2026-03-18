<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\LateRecord;
use App\Models\LateRecordPost;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrLateRecordController extends Controller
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

        $this->logHistory('View DTR Late Record Page', 'View');

        return view('pages.transaction.daily_time_record.late_record', compact(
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
            'cutoff'     => ['nullable', 'string', 'in:1,2,3,15,30,1530'],
        ]);

        $branch     = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $monthInt   = (int) $validated['month'];
        $yearInt    = (int) $validated['year'];
        $month      = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT);
        $year       = (string) $yearInt;
        $cutoff     = (string) ($request->cutoff ?? '1');

        [$startDate, $endDate, $legacyPeriod] = $this->resolvePeriod($yearInt, $monthInt, $cutoff);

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
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $dtrIds = $employees->pluck('dtrid')->filter()->values();

        $currentLateMap = DB::table('evaltime')
            ->selectRaw('emdtrid, COALESCE(SUM(COALESCE(nlateam,0) + COALESCE(nlateoutam,0) + COALESCE(nlatepm,0) + COALESCE(nlateoutpm,0)), 0) AS total_late')
            ->whereIn('emdtrid', $dtrIds)
            ->whereBetween('ddate', [$startDate, $endDate])
            ->groupBy('emdtrid')
            ->pluck('total_late', 'emdtrid');

        DB::transaction(function () use ($employees, $currentLateMap, $month, $year, $legacyPeriod) {
            foreach ($employees as $employee) {
                $dtrid = (int) $employee->dtrid;
                if ($dtrid <= 0) {
                    continue;
                }

                $lateMinutes = (int) ($currentLateMap[$dtrid] ?? 0);

                if ($lateMinutes <= 0) {
                    continue;
                }

                [$day, $hour, $minute] = $this->splitMinutes($lateMinutes);

                LateRecord::query()->updateOrCreate(
                    [
                        'emid'   => $dtrid,
                        'recmon' => $month,
                        'recyr'  => $year,
                        'rtype'  => $legacyPeriod,
                    ],
                    [
                        'nolate' => $lateMinutes,
                        'nod'    => $day,
                        'nohr'   => $hour,
                        'nomin'  => $minute,
                    ]
                );
            }
        });

        $yearlyLateMap = LateRecord::query()
            ->selectRaw('emid, COALESCE(SUM(nolate), 0) AS total_late')
            ->where('recyr', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->pluck('total_late', 'emid');

        $yearlyPostedMap = LateRecordPost::query()
            ->selectRaw('emid, COALESCE(SUM(nolate), 0) AS total_posted')
            ->where('recyr', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->pluck('total_posted', 'emid');

        $list = $employees->map(function (EmployeeModel $employee, int $index) use ($currentLateMap, $yearlyLateMap, $yearlyPostedMap) {
            $dtrid = (int) $employee->dtrid;

            $currentLate = (int) ($currentLateMap[$dtrid] ?? 0);
            $postedLate  = (int) ($yearlyPostedMap[$dtrid] ?? 0);
            $accLate     = (int) ($yearlyLateMap[$dtrid] ?? 0) - $postedLate;

            return [
                'emp_id'        => $employee->ecode,
                'employee_row'  => (int) $employee->id,
                'dtrid'         => $dtrid,
                'name'          => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'no_late'       => $this->formatLegacyDuration($currentLate),
                'post_late'     => $this->formatLegacyDuration($postedLate),
                'acc_late'      => $this->formatLegacyDuration($accLate),
                'late_minutes'  => $currentLate,
                'posted_minutes'=> $postedLate,
                'acc_minutes'   => $accLate,
            ];
        });

        $this->logHistory(
            'Load DTR Late Record: ' . json_encode([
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

    private function resolvePeriod(int $year, int $month, string $cutoff): array
    {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return match ($cutoff) {
            '1', '15' => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
                1,
            ],
            '2', '30' => [
                sprintf('%04d-%02d-16', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
                2,
            ],
            '3', '1530' => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
                3,
            ],
            default => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
                1,
            ],
        };
    }

    private function splitMinutes(int $minutes): array
    {
        $minutes = max(0, $minutes);

        $day = intdiv($minutes, 480);
        $hour = intdiv($minutes - ($day * 480), 60);
        $minute = $minutes - ($day * 480) - ($hour * 60);

        return [$day, $hour, $minute];
    }

    private function formatLegacyDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0';
        }

        [$day, $hour, $minute] = $this->splitMinutes($minutes);

        if ($day > 0) {
            return "{$day}d {$hour}h {$minute}m";
        }

        if ($hour > 0) {
            return "{$hour}h {$minute}m";
        }

        if ($minute > 0) {
            return "{$minute}m";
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
        }
    }
}