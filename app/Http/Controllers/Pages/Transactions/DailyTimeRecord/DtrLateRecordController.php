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
use Illuminate\Support\Facades\Schema;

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

        $currentLateMap = collect();
        if (!$dtrIds->isEmpty() && Schema::hasTable('evaltime')) {
            $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);

            if ($dateColumn && $employeeColumn) {
                $currentLateMap = DB::table('evaltime')
                    ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM(COALESCE(nlateam,0) + COALESCE(nlateoutam,0) + COALESCE(nlatepm,0) + COALESCE(nlateoutpm,0)), 0) AS total_late")
                    ->whereIn($employeeColumn, $dtrIds)
                    ->whereBetween($dateColumn, [$startDate, $endDate])
                    ->groupBy($employeeColumn)
                    ->pluck('total_late', 'emdtrid');
            }
        }

        DB::transaction(function () use ($employees, $currentLateMap, $month, $year, $legacyPeriod) {
            foreach ($employees as $employee) {
                $dtrid = (string) $employee->dtrid;
                if ($dtrid === '' || $dtrid === '0') {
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

        $list = $employees->values()->map(function (EmployeeModel $employee) use ($currentLateMap, $yearlyLateMap, $yearlyPostedMap) {
            $dtrid = (string) $employee->dtrid;

            $currentLate = (int) ($currentLateMap[$dtrid] ?? 0);
            $postedLate  = (int) ($yearlyPostedMap[$dtrid] ?? 0);
            $accLate     = max(0, (int) ($yearlyLateMap[$dtrid] ?? 0) - $postedLate);

            return [
                'emp_id'         => (string) ($employee->ecode ?? ''),
                'employee_row'   => (int) $employee->id,
                'dtrid'          => $dtrid,
                'name'           => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'no_late'        => $this->formatLegacyDuration($currentLate),
                'post_late'      => $this->formatLegacyDuration($postedLate),
                'acc_late'       => $this->formatLegacyDuration($accLate),
                'late_minutes'   => $currentLate,
                'posted_minutes' => $postedLate,
                'acc_minutes'    => $accLate,
            ];
        })->values();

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
            'data'   => [
                'list' => $list,
            ],
        ]);
    }

    public function deductions(): JsonResponse
    {
        return response()->json([
            'data' => $this->resolveDeductionOptions(),
        ]);
    }

    public function latePostForm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'  => ['required'],
            'month'  => ['required', 'integer', 'between:1,12'],
            'year'   => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:1,2,3,15,30,1530'],
        ]);

        $yearInt = (int) $validated['year'];
        $monthInt = (int) $validated['month'];
        $dtrid = (string) $validated['dtrid'];

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $yearlyLate = (int) LateRecord::query()
            ->where('emid', $dtrid)
            ->where('recyr', (string) $yearInt)
            ->sum('nolate');

        $yearlyPosted = (int) LateRecordPost::query()
            ->where('emid', $dtrid)
            ->where('recyr', (string) $yearInt)
            ->sum('nolate');

        $accMinutes = max(0, $yearlyLate - $yearlyPosted);
        [$days, $hours, $minutes] = $this->splitMinutes($accMinutes);

        $rates = $this->resolveEmployeeRates((int) $employee->id);
        [$totalRemaining, $slRemaining, $vlRemaining] = $this->resolveLegacyLeaveBalances((string) $employee->dtrid, (int) $employee->id, $yearInt, $monthInt);

        $halfDays = round($days / 2, 3);
        $halfHours = round(($hours / 2) / 10, 3);
        $halfMinutes = round((($minutes / 2) / 10) / 100, 3);
        $halfTotal = round($halfDays + $halfHours + $halfMinutes, 3);

        return response()->json([
            'data' => [
                'employee_name' => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'salary' => [
                    'days' => [
                        'late'  => $days,
                        'post'  => $days,
                        'rate'  => $rates['daily'],
                        'total' => round($days * $rates['daily'], 2),
                    ],
                    'hours' => [
                        'late'  => $hours,
                        'post'  => $hours,
                        'rate'  => $rates['hourly'],
                        'total' => round($hours * $rates['hourly'], 2),
                    ],
                    'minutes' => [
                        'late'  => $minutes,
                        'post'  => $minutes,
                        'rate'  => $rates['per_minute'],
                        'total' => round($minutes * $rates['per_minute'], 2),
                    ],
                    'grand_total' => round(
                        ($days * $rates['daily']) +
                        ($hours * $rates['hourly']) +
                        ($minutes * $rates['per_minute']),
                        2
                    ),
                ],
                'leave' => [
                    'sl_remaining' => $slRemaining,
                    'vl_remaining' => $vlRemaining,
                    'total_remaining' => $totalRemaining,
                    'days' => [
                        'late'    => $days,
                        'sl_post' => $halfDays,
                        'vl_post' => $halfDays,
                    ],
                    'hours' => [
                        'late'    => $hours,
                        'sl_post' => $halfHours,
                        'vl_post' => $halfHours,
                    ],
                    'minutes' => [
                        'late'    => $minutes,
                        'sl_post' => $halfMinutes,
                        'vl_post' => $halfMinutes,
                    ],
                    'sl_total' => $halfTotal,
                    'vl_total' => $halfTotal,
                ],
            ],
        ]);
    }

    public function latePostedList(Request $request): JsonResponse
    {
        $request->validate([
            'dtrid' => ['required'],
        ]);

        $dtrid = (string) $request->dtrid;
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        $rows = LateRecordPost::query()
            ->selectRaw('MIN(id) as id, emid, recmon, recyr, rtype, crtype, COALESCE(SUM(nolate),0) as totnolate')
            ->where('emid', $dtrid)
            ->groupBy('emid', 'recmon', 'recyr', 'rtype', 'crtype')
            ->orderByDesc('recyr')
            ->orderByDesc('recmon')
            ->orderByDesc('rtype')
            ->get()
            ->map(function ($row) {
                return [
                    'id'      => (string) $row->id,
                    'period'  => $this->formatPostedPeriod(
                        (string) ($row->recyr ?? ''),
                        (string) ($row->recmon ?? ''),
                        (string) ($row->rtype ?? '')
                    ),
                    'no_late' => $this->formatLegacyDuration((int) ($row->totnolate ?? 0)),
                    'remark'  => ((int) ($row->crtype ?? 0) === 2) ? 'Leave Credit' : 'Salary',
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'employee_name' => $employee
                    ? trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (empty($employee->mname) ? '' : ' ' . $employee->mname))
                    : '',
                'list' => $rows,
            ],
        ]);
    }

    public function deletePosted(Request $request): JsonResponse
    {
        $request->validate([
            'id' => ['required'],
        ]);

        $row = LateRecordPost::query()->find($request->id);
        if (!$row) {
            return response()->json([
                'status' => false,
                'message' => 'Posted record not found.',
            ], 404);
        }

        DB::transaction(function () use ($row) {
            if ((int) ($row->crtype ?? 0) === 2 && Schema::hasTable('leavecreditrec')) {
                DB::table('leavecreditrec')
                    ->where('emdtrid', $row->emid)
                    ->where('recid', $row->id)
                    ->where('typerec', 5)
                    ->delete();
            }

            if ((int) ($row->crtype ?? 0) === 1 && Schema::hasTable('emlatededuc')) {
                DB::table('emlatededuc')
                    ->where('emdtrid', $row->emid)
                    ->where('paymon', $row->recmon)
                    ->where('payyr', $row->recyr)
                    ->where('paytype', $row->rtype)
                    ->where(function ($q) {
                        $q->whereNull('payroll')->orWhere('payroll', 0);
                    })
                    ->delete();
            }

            $row->delete();
        });

        $this->logHistory("Delete Late Posted Entry: ID {$row->id}, DTR ID {$row->emid}", 'Delete');

        return response()->json([
            'status' => true,
            'message' => 'Posted late entry deleted successfully.',
        ]);
    }

    public function latePostSalary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'          => ['required'],
            'month'          => ['required', 'integer', 'between:1,12'],
            'year'           => ['required', 'integer', 'between:2000,2100'],
            'cutoff'         => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'post_month'     => ['required', 'integer', 'between:1,12'],
            'post_year'      => ['required', 'integer', 'between:2000,2100'],
            'post_cutoff'    => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'post_days'      => ['nullable', 'numeric'],
            'post_hours'     => ['nullable', 'numeric'],
            'post_minutes'   => ['nullable', 'numeric'],
            'salary_day'     => ['nullable', 'numeric'],
            'salary_hour'    => ['nullable', 'numeric'],
            'salary_minute'  => ['nullable', 'numeric'],
            'deduction_type' => ['nullable', 'string'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $days = (float) ($validated['post_days'] ?? 0);
        $hours = (float) ($validated['post_hours'] ?? 0);
        $minutesOnly = (float) ($validated['post_minutes'] ?? 0);
        $minutes = (int) round(($days * 480) + ($hours * 60) + $minutesOnly);

        if ($minutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Nothing to post.',
            ], 422);
        }

        [, , $legacyPeriod] = $this->resolvePeriod(
            (int) $validated['year'],
            (int) $validated['month'],
            (string) $validated['cutoff']
        );

        [, , $postLegacyPeriod] = $this->resolvePeriod(
            (int) $validated['post_year'],
            (int) $validated['post_month'],
            (string) $validated['post_cutoff']
        );

        $defaultRates = $this->resolveEmployeeRates((int) $employee->id);
        $salDay = (float) ($validated['salary_day'] ?? $defaultRates['daily']);
        $salHour = (float) ($validated['salary_hour'] ?? $defaultRates['hourly']);
        $salMinute = (float) ($validated['salary_minute'] ?? $defaultRates['per_minute']);
        $grandTotal = round(($days * $salDay) + ($hours * $salHour) + ($minutesOnly * $salMinute), 2);

        DB::transaction(function () use ($validated, $employee, $days, $hours, $minutesOnly, $minutes, $legacyPeriod, $postLegacyPeriod, $salDay, $salHour, $salMinute, $grandTotal) {
            if (Schema::hasTable('emlatededuc')) {
                DB::table('emlatededuc')->updateOrInsert(
                    [
                        'emdtrid' => (string) $validated['dtrid'],
                        'paymon'  => str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT),
                        'payyr'   => (string) $validated['year'],
                        'paytype' => $legacyPeriod,
                    ],
                    [
                        'emid'        => (int) $employee->id,
                        'nolate'      => $minutes,
                        'crday'       => $days,
                        'crhr'        => $hours,
                        'crmn'        => $minutesOnly,
                        'crsalday'    => $salDay,
                        'crsalhr'     => $salHour,
                        'crsalmn'     => $salMinute,
                        'paymonpost'  => str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT),
                        'payyrpost'   => (string) $validated['post_year'],
                        'paytypepost' => $postLegacyPeriod,
                        'payeeamt'    => $grandTotal,
                        'payroll'     => 0,
                        'deducid'     => is_numeric($validated['deduction_type'] ?? null) ? (int) $validated['deduction_type'] : 0,
                        'postad'      => 0,
                    ]
                );
            }

            LateRecordPost::query()->updateOrCreate(
                [
                    'emid'   => (string) $validated['dtrid'],
                    'recmon' => str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT),
                    'recyr'  => (string) $validated['year'],
                    'rtype'  => $legacyPeriod,
                    'crtype' => 1,
                ],
                [
                    'nolate'   => $minutes,
                    'nod'      => $days,
                    'nohr'     => $hours,
                    'nomin'    => $minutesOnly,
                    'postdate' => now()->toDateString(),
                    'postad'   => 0,
                    'postype'  => 1,
                ]
            );
        });

        $this->logHistory("Late Salary Post: DTR ID {$validated['dtrid']}, Minutes {$minutes}", 'Create');

        return response()->json([
            'status' => true,
            'message' => 'Late salary posted successfully.',
        ]);
    }

    public function latePostLeave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'      => ['required'],
            'post_date'  => ['required', 'date'],
            'month'      => ['required', 'integer', 'between:1,12'],
            'year'       => ['required', 'integer', 'between:2000,2100'],
            'cutoff'     => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'sl_days'    => ['nullable', 'numeric'],
            'sl_hours'   => ['nullable', 'numeric'],
            'sl_minutes' => ['nullable', 'numeric'],
            'vl_days'    => ['nullable', 'numeric'],
            'vl_hours'   => ['nullable', 'numeric'],
            'vl_minutes' => ['nullable', 'numeric'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        [, , $legacyPeriod] = $this->resolvePeriod(
            (int) $validated['year'],
            (int) $validated['month'],
            (string) $validated['cutoff']
        );

        $slDays = (float) ($validated['sl_days'] ?? 0);
        $slHoursEq = (float) ($validated['sl_hours'] ?? 0);
        $slMinutesEq = (float) ($validated['sl_minutes'] ?? 0);
        $vlDays = (float) ($validated['vl_days'] ?? 0);
        $vlHoursEq = (float) ($validated['vl_hours'] ?? 0);
        $vlMinutesEq = (float) ($validated['vl_minutes'] ?? 0);

        $slTotal = round($slDays + $slHoursEq + $slMinutesEq, 3);
        $vlTotal = round($vlDays + $vlHoursEq + $vlMinutesEq, 3);

        [, $slRemaining, $vlRemaining] = $this->resolveLegacyLeaveBalances((string) $validated['dtrid'], (int) $employee->id, (int) $validated['year'], (int) $validated['month']);

        if ($slTotal > $slRemaining) {
            return response()->json([
                'status' => false,
                'message' => 'Please post sick leave not more than the remaining sick leave.',
            ], 422);
        }

        if ($vlTotal > $vlRemaining) {
            return response()->json([
                'status' => false,
                'message' => 'Please post vacation leave not more than the remaining vacation leave.',
            ], 422);
        }

        $slActualHours = $slHoursEq * 10;
        $slActualMinutes = $slMinutesEq * 100;
        $vlActualHours = $vlHoursEq * 10;
        $vlActualMinutes = $vlMinutesEq * 100;

        $slPostedMinutes = ((int) ($slDays * 8) * 60) + (((int) $slActualHours * 60) + (int) $slActualMinutes);
        $vlPostedMinutes = ((int) ($vlDays * 8) * 60) + (((int) $vlActualHours * 60) + (int) $vlActualMinutes);
        $totalMinutes = $slPostedMinutes + $vlPostedMinutes;

        if ($totalMinutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Nothing to post.',
            ], 422);
        }

        $totalDay = $slDays + $vlDays;
        $totalHour = $slActualHours + $vlActualHours;
        $totalMinute = $slActualMinutes + $vlActualMinutes;

        DB::transaction(function () use ($validated, $slTotal, $vlTotal, $totalMinutes, $legacyPeriod, $totalDay, $totalHour, $totalMinute) {
            $post = LateRecordPost::query()->updateOrCreate(
                [
                    'emid'     => (string) $validated['dtrid'],
                    'recmon'   => str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT),
                    'recyr'    => (string) $validated['year'],
                    'rtype'    => $legacyPeriod,
                    'crtype'   => 2,
                    'postdate' => (string) $validated['post_date'],
                ],
                [
                    'nolate'  => $totalMinutes,
                    'nod'     => $totalDay,
                    'nohr'    => $totalHour,
                    'nomin'   => $totalMinute,
                    'postad'  => 0,
                    'postype' => 2,
                ]
            );

            if (Schema::hasTable('leavecreditrec')) {
                DB::table('leavecreditrec')->updateOrInsert(
                    [
                        'emdtrid' => (string) $validated['dtrid'],
                        'recid'   => (int) $post->id,
                        'typerec' => 5,
                    ],
                    [
                        'sickrec' => $slTotal,
                        'vacrec'  => $vlTotal,
                        'yrlv'    => (int) $validated['year'],
                        'postad'  => 0,
                    ]
                );
            }
        });

        $this->logHistory("Late Leave Post: DTR ID {$validated['dtrid']}", 'Create');

        return response()->json([
            'status' => true,
            'message' => 'Late leave credit posted successfully.',
        ]);
    }

    private function resolveDeductionOptions(): array
    {
        if (Schema::hasTable('deduction')) {
            $query = DB::table('deduction');

            if (Schema::hasColumn('deduction', 'obliga')) {
                $query->where('obliga', '<>', 1);
            }

            $textColumn = $this->firstExistingColumn('deduction', ['code', 'name']);
            $rows = $query->orderBy($textColumn ?: 'id')->get();

            if ($rows->isNotEmpty()) {
                return $rows->map(function ($row) {
                    $text = trim((string) ($row->code ?? ''));
                    if ($text === '') {
                        $text = trim((string) ($row->name ?? 'Deduction'));
                    }

                    return [
                        'value' => (string) $row->id,
                        'text'  => $text,
                    ];
                })->values()->all();
            }
        }

        return [
            ['value' => '', 'text' => 'No Deduction'],
        ];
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

    private function resolveEmployeeRates(int $employeeId): array
    {
        $row = null;

        if (Schema::hasTable('emsalary') && Schema::hasTable('salarygrade')) {
            $row = DB::table('emsalary as es')
                ->join('salarygrade as sg', 'sg.id', '=', 'es.salid')
                ->where('es.emid', $employeeId)
                ->first([
                    'sg.sgamount',
                    'sg.dayamt',
                    'sg.hramt',
                    'sg.mnamt',
                ]);
        }

        return [
            'monthly'    => round((float) ($row->sgamount ?? 0), 2),
            'daily'      => round((float) ($row->dayamt ?? 0), 2),
            'hourly'     => round((float) ($row->hramt ?? 0), 2),
            'per_minute' => round((float) ($row->mnamt ?? 0), 2),
        ];
    }

    private function resolveLegacyLeaveBalances(string $dtrid, int $employeeId, int $requestedYear, int $requestedMonth): array
    {
        if (!Schema::hasTable('emleaverec')) {
            return [0.0, 0.0, 0.0];
        }

        $candidateYears = array_values(array_unique([(int) now()->format('Y'), $requestedYear]));
        $candidateMonths = array_values(array_unique([(int) now()->format('m'), $requestedMonth]));
        $candidateIds = array_values(array_unique(array_filter([$dtrid, (string) $employeeId], fn ($v) => (string) $v !== '')));

        $base = null;
        $used = null;
        $usedKey = null;

        foreach ($candidateYears as $year) {
            foreach ($candidateIds as $candidateId) {
                $base = DB::table('emleaverec')
                    ->where('emid', $candidateId)
                    ->where('yrleave', $year)
                    ->first();

                if ($base) {
                    $usedKey = $candidateId;
                    foreach ($candidateMonths as $month) {
                        $rvl = (float) ($base->vacleave ?? 0);
                        $rsl = (float) ($base->sickleave ?? 0);
                        $rremvl = (float) ($base->remvleave ?? 0);
                        $rremsl = (float) ($base->remsleave ?? 0);

                        $rtotleavsl = ($rsl * $month) + $rremsl;
                        $rtotleavvl = ($rvl * $month) + $rremvl;
                        $rtotalleave = (($rsl + $rvl) * $month) + $rremvl + $rremsl;

                        $sumSl = 0.0;
                        $sumVl = 0.0;

                        if (Schema::hasTable('leavecreditrec')) {
                            $used = DB::table('leavecreditrec')
                                ->selectRaw('COALESCE(SUM(sickrec),0) as slcon, COALESCE(SUM(vacrec),0) as vlcon')
                                ->where('emdtrid', $usedKey)
                                ->where('yrlv', $year)
                                ->first();

                            $sumSl = (float) ($used->slcon ?? 0);
                            $sumVl = (float) ($used->vlcon ?? 0);
                        }

                        $remTotal = max(0, $rtotalleave - ($sumSl + $sumVl));
                        $remSl = max(0, $rtotleavsl - $sumSl);
                        $remVl = max(0, $rtotleavvl - $sumVl);

                        if ($remTotal > 0 || $remSl > 0 || $remVl > 0 || $base) {
                            return [
                                round($remTotal, 3),
                                round($remSl, 3),
                                round($remVl, 3),
                            ];
                        }
                    }
                }
            }
        }

        return [0.0, 0.0, 0.0];
    }

    private function firstExistingColumn(string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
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

    private function formatPostedPeriod(string $year, string $month, string $rtype): string
    {
        $label = match ((string) $rtype) {
            '1' => '15th of the Month',
            '2' => '30th of the Month',
            '3' => 'One Month',
            default => '',
        };

        return trim("{$year}/{$month}" . ($label !== '' ? " - {$label}" : ''));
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
