<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DeductionModel;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\LateRecord;
use App\Models\LateRecordPost;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrLateRecordController extends Controller
{
    private const MODULE_KEY = 'dtr_late_record';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:transact late record view')->only([
            'index',
            'load',
            'deductions',
            'latePostedList',
        ]);

        $this->middleware('permission:transact late record post')->only([
            'latePostForm',
            'latePostSalary',
            'latePostLeave',
        ]);

        $this->middleware('permission:transact late record delete')->only([
            'deletePosted',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $this->writeActivityLog(
            activity: 'Viewed DTR late record page for reviewing and posting employee late minutes.'
        );

        return view('pages.transaction.daily_time_record.late_record', compact('branches', 'departments'));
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

        $branch = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $monthInt = (int) $validated['month'];
        $yearInt = (int) $validated['year'];
        $month = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT);
        $year = (string) $yearInt;
        $cutoff = (string) ($request->cutoff ?? '1');

        [$startDate, $endDate, $legacyPeriod] = $this->resolvePeriod($yearInt, $monthInt, $cutoff);

        $branchDetail = $branch !== null
            ? ComBranch::query()->select('id', 'name')->find($branch)
            : null;

        $departmentDetail = $department !== null
            ? DepartmentModel::query()->select('id', 'name')->find($department)
            : null;

        $employees = EmployeeModel::query()
            ->select(['id', 'ecode', 'dtrid', 'lname', 'fname', 'mname', 'branch', 'dept', 'emrem'])
            ->where('emrem', 1)
            ->when($branch !== null && $department !== null, function ($query) use ($branch, $department) {
                $query->where('branch', $branch)->where('dept', $department);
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

        $dtrIds = $employees->pluck('dtrid')->filter()->map(fn ($id) => (string) $id)->values();

        $currentLateMap = collect();
        if (! $dtrIds->isEmpty() && Schema::hasTable('evaltime')) {
            $currentLateMap = DB::table('evaltime')
                ->selectRaw('emdtrid, SUM(COALESCE(nlateam,0)) + SUM(COALESCE(nlateoutam,0)) + SUM(COALESCE(nlatepm,0)) + SUM(COALESCE(nlateoutpm,0)) as nolate')
                ->whereIn('emdtrid', $dtrIds)
                ->whereBetween('ddate', [$startDate, $endDate])
                ->groupBy('emdtrid')
                ->pluck('nolate', 'emdtrid');
        }

        $refreshedCount = 0;

        DB::transaction(function () use ($employees, $currentLateMap, $month, $year, $legacyPeriod, &$refreshedCount) {
            foreach ($employees as $employee) {
                $dtrid = (string) $employee->dtrid;
                if ($dtrid === '') {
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

                $refreshedCount++;
            }
        });

        $yearlyLateMap = LateRecord::query()
            ->selectRaw('emid, SUM(COALESCE(nolate,0)) as total_late')
            ->where('recyr', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->pluck('total_late', 'emid');

        $yearlyPostedMap = LateRecordPost::query()
            ->selectRaw('emid, SUM(COALESCE(nolate,0)) as total_posted')
            ->where('recyr', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->pluck('total_posted', 'emid');

        $list = $employees->values()->map(function (EmployeeModel $employee) use ($currentLateMap, $yearlyLateMap, $yearlyPostedMap) {
            $dtrid = (string) $employee->dtrid;
            $currentLate = (int) ($currentLateMap[$dtrid] ?? 0);
            $postedLate = (int) ($yearlyPostedMap[$dtrid] ?? 0);
            $accLate = ((int) ($yearlyLateMap[$dtrid] ?? 0)) - $postedLate;

            return [
                'emp_id'         => (string) ($employee->ecode ?? ''),
                'employee_row'   => (int) $employee->id,
                'dtrid'          => $dtrid,
                'name'           => trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (empty($employee->mname) ? '' : ' ' . $employee->mname)),
                'no_late'        => $this->formatLegacyDuration($currentLate),
                'post_late'      => $this->formatLegacyDuration($postedLate),
                'acc_late'       => $this->formatLegacyDuration($accLate),
                'late_minutes'   => $currentLate,
                'posted_minutes' => $postedLate,
                'acc_minutes'    => $accLate,
            ];
        })->values();

        if ($refreshedCount > 0) {
            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Refreshed DTR late records: period=' . $this->formatPostedPeriod($year, $month, (string) $legacyPeriod)
                . ', cutoff=' . $this->formatCutoffLabel($cutoff)
                . ', date_range=' . $startDate . ' to ' . $endDate
                . ', ' . $this->formatNamedReference('branch', $branch, $branchDetail?->name ?? null)
                . ', ' . $this->formatNamedReference('department', $department, $departmentDetail?->name ?? null)
                . ', affected_employees=' . $refreshedCount . '.'
            );
        }

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function deductions(): JsonResponse
    {
        if (!Schema::hasTable('deduction')) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('deduction')
            ->when(Schema::hasColumn('deduction', 'obliga'), fn ($q) => $q->where('obliga', '<>', 1))
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'data' => $rows->map(function ($row) {
                return [
                    'value' => (string) $row->id,
                    'text' => (string) ($row->name !== null && $row->name !== '' ? $row->name : ($row->code ?? '')),
                ];
            })->values(),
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

        $dtrid = (string) $validated['dtrid'];
        $yearInt = (int) $validated['year'];

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $yearlyLate = (int) LateRecord::query()->where('emid', $dtrid)->where('recyr', (string) $yearInt)->sum('nolate');
        $yearlyPosted = (int) LateRecordPost::query()->where('emid', $dtrid)->where('recyr', (string) $yearInt)->sum('nolate');
        $accMinutes = $yearlyLate - $yearlyPosted;
        [$days, $hours, $minutes] = $this->splitMinutes(max(0, $accMinutes));

        $rates = $this->resolveEmployeeRates((int) $employee->id);
        [$totalRemaining, $slRemaining, $vlRemaining] = $this->resolveLegacyLeaveBalances($dtrid);

        $halfDays = round($days / 2, 3);
        $halfHours = round(($hours / 2) / 10, 3);
        $halfMinutes = round((($minutes / 2) / 10) / 100, 3);
        $halfTotal = round($halfDays + $halfHours + $halfMinutes, 3);

        return response()->json([
            'data' => [
                'employee_name' => trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (empty($employee->mname) ? '' : ' ' . $employee->mname)),
                'raw_acc_minutes' => $accMinutes,
                'salary' => [
                    'days' => [
                        'late' => $days,
                        'post' => $days,
                        'rate' => $rates['daily'],
                        'total' => round($days * $rates['daily'], 2),
                    ],
                    'hours' => [
                        'late' => $hours,
                        'post' => $hours,
                        'rate' => $rates['hourly'],
                        'total' => round($hours * $rates['hourly'], 2),
                    ],
                    'minutes' => [
                        'late' => $minutes,
                        'post' => $minutes,
                        'rate' => $rates['per_minute'],
                        'total' => round($minutes * $rates['per_minute'], 2),
                    ],
                    'grand_total' => round(($days * $rates['daily']) + ($hours * $rates['hourly']) + ($minutes * $rates['per_minute']), 2),
                ],
                'leave' => [
                    'sl_remaining' => $slRemaining,
                    'vl_remaining' => $vlRemaining,
                    'total_remaining' => $totalRemaining,
                    'days' => [
                        'late' => $days,
                        'sl_post' => $halfDays,
                        'vl_post' => $halfDays,
                    ],
                    'hours' => [
                        'late' => $hours,
                        'sl_post' => $halfHours,
                        'vl_post' => $halfHours,
                    ],
                    'minutes' => [
                        'late' => $minutes,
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
        $validated = $request->validate([
            'dtrid' => ['required'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $dtrid = (string) $validated['dtrid'];
        $year = (string) $validated['year'];
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        // Legacy query depends on MySQL's non-strict GROUP BY behavior.
        $rows = DB::select(
            "SELECT id, emid, SUM(nolate) as totnolate, nod, nohr, nomin, recmon, recyr, rtype, crtype
             FROM laterecordpost
             WHERE recyr = ? AND emid = ?
             GROUP BY recmon, recyr, rtype",
            [$year, $dtrid]
        );

        $list = collect($rows)->map(function ($row) {
            return [
                'id' => (string) $row->id,
                'period' => $this->formatPostedPeriod((string) ($row->recyr ?? ''), (string) ($row->recmon ?? ''), (string) ($row->rtype ?? '')),
                'no_late' => $this->formatLegacyDuration((int) ($row->totnolate ?? 0)),
                'remark' => ((int) ($row->crtype ?? 0) === 2) ? 'Leave Credit' : 'Salary',
                'recmon' => (string) ($row->recmon ?? ''),
                'recyr' => (string) ($row->recyr ?? ''),
                'rtype' => (string) ($row->rtype ?? ''),
                'crtype' => (string) ($row->crtype ?? ''),
                'nolate' => (string) ($row->totnolate ?? 0),
            ];
        })->values();

        return response()->json([
            'data' => [
                'employee_name' => $employee ? trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (empty($employee->mname) ? '' : ' ' . $employee->mname)) : '',
                'list' => $list,
            ],
        ]);
    }

    public function deletePosted(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required'],
            'dtrid' => ['required'],
            'month' => ['required'],
            'year' => ['required'],
            'type' => ['required'],
            'crtype' => ['required'],
            'nolate' => ['nullable'],
        ]);

        $id = (int) $validated['id'];
        $dtrid = (string) $validated['dtrid'];
        $month = (string) $validated['month'];
        $year = (string) $validated['year'];
        $type = (string) $validated['type'];
        $crtype = (string) $validated['crtype'];
        $nolate = (string) ($validated['nolate'] ?? '0');

        $postedRecord = LateRecordPost::query()
            ->with(['employee:id,dtrid,ecode,fname,mname,lname'])
            ->where('id', $id)
            ->first();

        $salaryPosting = null;
        $leaveCreditRecord = null;
        $deduction = null;

        if ($crtype === '1' && Schema::hasTable('emlatededuc')) {
            $salaryPosting = DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $month)
                ->where('payyr', $year)
                ->where('paytype', $type)
                ->first([
                    'deducid',
                    'paymonpost',
                    'payyrpost',
                    'paytypepost',
                    'payeeamt',
                ]);

            if ($salaryPosting && Schema::hasTable('deduction') && ! blank($salaryPosting->deducid)) {
                $deduction = DeductionModel::query()
                    ->select('id', 'code', 'name')
                    ->find($salaryPosting->deducid);
            }
        }

        if ($crtype === '2' && Schema::hasTable('leavecreditrec')) {
            $leaveCreditRecord = DB::table('leavecreditrec')
                ->where('emdtrid', $dtrid)
                ->where('recid', $id)
                ->where('typerec', '5')
                ->first(['sickrec', 'vacrec']);

            DB::table('leavecreditrec')
                ->where('emdtrid', $dtrid)
                ->where('recid', $id)
                ->where('typerec', '5')
                ->delete();
        }

        $isAlreadyUsed = false;
        if (Schema::hasTable('emlatededuc')) {
            $isAlreadyUsed = DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $month)
                ->where('payyr', $year)
                ->where('paytype', $type)
                ->where('payroll', '1')
                ->exists();
        }

        if ($isAlreadyUsed) {
            return response()->json([
                'status' => false,
                'message' => 'Record is already used!',
            ], 422);
        }

        DB::transaction(function () use ($dtrid, $month, $year, $type, $id) {
            if (Schema::hasTable('emlatededuc')) {
                DB::table('emlatededuc')
                    ->where('emdtrid', $dtrid)
                    ->where('paymon', $month)
                    ->where('payyr', $year)
                    ->where('paytype', $type)
                    ->delete();
            }

            DB::table('laterecordpost')->where('id', $id)->delete();
        });

        $employee = $postedRecord?->employee;
        $activity = ((int) $crtype === 2)
            ? 'Deleted leave credit posting for DTR late record: ' . $this->buildLeavePostingDetails(
                employee: $employee,
                postId: $postedRecord?->id ?? $id,
                sourceYear: (string) ($postedRecord->recyr ?? $year),
                sourceMonth: (string) ($postedRecord->recmon ?? $month),
                sourceType: (string) ($postedRecord->rtype ?? $type),
                postDate: $postedRecord?->postdate?->format('Y-m-d'),
                totalMinutes: (int) ($postedRecord->nolate ?? $nolate),
                sickLeave: $leaveCreditRecord?->sickrec ?? null,
                vacationLeave: $leaveCreditRecord?->vacrec ?? null
            ) . '.'
            : 'Deleted salary posting for DTR late record: ' . $this->buildSalaryPostingDetails(
                employee: $employee,
                postId: $postedRecord?->id ?? $id,
                sourceYear: (string) ($postedRecord->recyr ?? $year),
                sourceMonth: (string) ($postedRecord->recmon ?? $month),
                sourceType: (string) ($postedRecord->rtype ?? $type),
                postingYear: isset($salaryPosting?->payyrpost) ? (string) $salaryPosting->payyrpost : null,
                postingMonth: isset($salaryPosting?->paymonpost) ? (string) $salaryPosting->paymonpost : null,
                postingType: isset($salaryPosting?->paytypepost) ? (string) $salaryPosting->paytypepost : null,
                totalMinutes: (int) ($postedRecord->nolate ?? $nolate),
                amount: $salaryPosting?->payeeamt ?? null,
                deduction: $deduction,
                deductionId: isset($salaryPosting?->deducid) ? (string) $salaryPosting->deducid : ''
            ) . '.';

        $this->writeActivityLog(
            actionKey: 'delete',
            activity: $activity,
            employeeId: $employee?->id
        );

        return response()->json([
            'status' => true,
            'message' => 'Record was successfully deleted.',
        ]);
    }

    public function latePostSalary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'post_month' => ['required', 'integer', 'between:1,12'],
            'post_year' => ['required', 'integer', 'between:2000,2100'],
            'post_cutoff' => ['required', 'string', 'in:1,2,3,4,5,6,7,8,15,30,1530'],
            'post_days' => ['nullable', 'numeric'],
            'post_hours' => ['nullable', 'numeric'],
            'post_minutes' => ['nullable', 'numeric'],
            'salary_day' => ['nullable', 'numeric'],
            'salary_hour' => ['nullable', 'numeric'],
            'salary_minute' => ['nullable', 'numeric'],
            'deduction_type' => ['nullable'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        $days = (float) ($validated['post_days'] ?? 0);
        $hours = (float) ($validated['post_hours'] ?? 0);
        $minutesOnly = (float) ($validated['post_minutes'] ?? 0);
        $minutes = (int) round(($days * 8 * 60) + ($hours * 60) + $minutesOnly);

        if ($minutes <= 0) {
            return response()->json(['status' => false, 'message' => 'Post value is invalid'], 422);
        }

        [, , $legacyPeriod] = $this->resolvePeriod((int) $validated['year'], (int) $validated['month'], (string) $validated['cutoff']);
        [, , $postLegacyPeriod] = $this->resolvePeriod((int) $validated['post_year'], (int) $validated['post_month'], (string) $validated['post_cutoff']);

        $defaultRates = $this->resolveEmployeeRates((int) $employee->id);
        $salDay = (float) str_replace(',', '', (string) ($validated['salary_day'] ?? $defaultRates['daily']));
        $salHour = (float) ($validated['salary_hour'] ?? $defaultRates['hourly']);
        $salMinute = (float) ($validated['salary_minute'] ?? $defaultRates['per_minute']);
        $grandTotal = round(($days * $salDay) + ($hours * $salHour) + ($minutesOnly * $salMinute), 2);

        $payMon = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $payYr = (string) $validated['year'];
        $postMon = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYr = (string) $validated['post_year'];
        $dtrid = (string) $validated['dtrid'];
        $deductionTypeId = trim((string) ($validated['deduction_type'] ?? ''));

        $deducExists = Schema::hasTable('emlatededuc')
            ? DB::table('emlatededuc')->where('emdtrid', $dtrid)->where('paymon', $payMon)->where('payyr', $payYr)->where('paytype', $legacyPeriod)->exists()
            : false;

        $latePostExists = LateRecordPost::query()
            ->where('emid', $dtrid)
            ->where('recmon', $payMon)
            ->where('recyr', $payYr)
            ->where('rtype', $legacyPeriod)
            ->where('crtype', 1)
            ->exists();

        $hasExistingSalaryPosting = $latePostExists || $deducExists;

        $existingLatePost = $hasExistingSalaryPosting
            ? LateRecordPost::query()
                ->where('emid', $dtrid)
                ->where('recmon', $payMon)
                ->where('recyr', $payYr)
                ->where('rtype', $legacyPeriod)
                ->where('crtype', 1)
                ->first(['id', 'emid', 'nolate', 'recmon', 'recyr', 'rtype'])
            : null;

        $existingSalaryPosting = $hasExistingSalaryPosting && Schema::hasTable('emlatededuc')
            ? DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $payMon)
                ->where('payyr', $payYr)
                ->where('paytype', $legacyPeriod)
                ->first([
                    'deducid',
                    'paymonpost',
                    'payyrpost',
                    'paytypepost',
                    'payeeamt',
                    'nolate',
                ])
            : null;

        $deduction = null;
        if ($deductionTypeId !== '' && Schema::hasTable('deduction')) {
            $deduction = DeductionModel::query()
                ->select('id', 'code', 'name')
                ->find($deductionTypeId);
        }

        $existingDeduction = null;
        if ($existingSalaryPosting && Schema::hasTable('deduction') && ! blank($existingSalaryPosting->deducid)) {
            $existingDeduction = DeductionModel::query()
                ->select('id', 'code', 'name')
                ->find($existingSalaryPosting->deducid);
        }

        $latePost = DB::transaction(function () use ($validated, $employee, $minutes, $days, $hours, $minutesOnly, $salDay, $salHour, $salMinute, $grandTotal, $legacyPeriod, $postLegacyPeriod, $payMon, $payYr, $postMon, $postYr, $dtrid) {
            if (Schema::hasTable('emlatededuc')) {
                DB::table('emlatededuc')->updateOrInsert(
                    [
                        'emdtrid' => $dtrid,
                        'paymon' => $payMon,
                        'payyr' => $payYr,
                        'paytype' => $legacyPeriod,
                    ],
                    [
                        'emid' => (int) $employee->id,
                        'nolate' => $minutes,
                        'crday' => $days,
                        'crhr' => $hours,
                        'crmn' => $minutesOnly,
                        'crsalday' => $salDay,
                        'crsalhr' => $salHour,
                        'crsalmn' => $salMinute,
                        'paymonpost' => $postMon,
                        'payyrpost' => $postYr,
                        'paytypepost' => $postLegacyPeriod,
                        'payeeamt' => $grandTotal,
                        'payroll' => 0,
                        'deducid' => (string) ($validated['deduction_type'] ?? ''),
                    ]
                );
            }

            return LateRecordPost::query()->updateOrCreate(
                [
                    'emid' => $dtrid,
                    'recmon' => $payMon,
                    'recyr' => $payYr,
                    'rtype' => $legacyPeriod,
                    'crtype' => 1,
                ],
                [
                    'nolate' => $minutes,
                    'nod' => $days,
                    'nohr' => $hours,
                    'nomin' => $minutesOnly,
                    'postdate' => now()->toDateString(),
                ]
            );
        });

        $newDetails = $this->buildSalaryPostingDetails(
            employee: $employee,
            postId: $latePost->id,
            sourceYear: $payYr,
            sourceMonth: $payMon,
            sourceType: (string) $legacyPeriod,
            postingYear: $postYr,
            postingMonth: $postMon,
            postingType: (string) $postLegacyPeriod,
            totalMinutes: $minutes,
            amount: $grandTotal,
            deduction: $deduction,
            deductionId: $deductionTypeId
        );

        if ($hasExistingSalaryPosting) {
            $previousDetails = $this->buildSalaryPostingDetails(
                employee: $employee,
                postId: $existingLatePost?->id,
                sourceYear: (string) ($existingLatePost->recyr ?? $payYr),
                sourceMonth: (string) ($existingLatePost->recmon ?? $payMon),
                sourceType: (string) ($existingLatePost->rtype ?? $legacyPeriod),
                postingYear: isset($existingSalaryPosting?->payyrpost) ? (string) $existingSalaryPosting->payyrpost : null,
                postingMonth: isset($existingSalaryPosting?->paymonpost) ? (string) $existingSalaryPosting->paymonpost : null,
                postingType: isset($existingSalaryPosting?->paytypepost) ? (string) $existingSalaryPosting->paytypepost : null,
                totalMinutes: (int) ($existingLatePost->nolate ?? $existingSalaryPosting->nolate ?? 0),
                amount: $existingSalaryPosting->payeeamt ?? null,
                deduction: $existingDeduction,
                deductionId: isset($existingSalaryPosting?->deducid) ? (string) $existingSalaryPosting->deducid : ''
            );

            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated salary posting for DTR late record. Previous: ' . $previousDetails . '. New: ' . $newDetails . '.',
                employeeId: (int) $employee->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Created salary posting for DTR late record: ' . $newDetails . '.',
                employeeId: (int) $employee->id
            );
        }

        return response()->json(['status' => true, 'message' => 'Record was successfully save']);
    }

    public function latePostLeave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'post_date' => ['required', 'date'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'sl_days' => ['nullable', 'numeric'],
            'sl_hours' => ['nullable', 'numeric'],
            'sl_minutes' => ['nullable', 'numeric'],
            'vl_days' => ['nullable', 'numeric'],
            'vl_hours' => ['nullable', 'numeric'],
            'vl_minutes' => ['nullable', 'numeric'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        [, , $legacyPeriod] = $this->resolvePeriod((int) $validated['year'], (int) $validated['month'], (string) $validated['cutoff']);

        $slDays = (float) ($validated['sl_days'] ?? 0);
        $slHoursEq = (float) ($validated['sl_hours'] ?? 0);
        $slMinutesEq = (float) ($validated['sl_minutes'] ?? 0);
        $vlDays = (float) ($validated['vl_days'] ?? 0);
        $vlHoursEq = (float) ($validated['vl_hours'] ?? 0);
        $vlMinutesEq = (float) ($validated['vl_minutes'] ?? 0);

        $slTotal = round($slDays + $slHoursEq + $slMinutesEq, 3);
        $vlTotal = round($vlDays + $vlHoursEq + $vlMinutesEq, 3);

        [, $slRemaining, $vlRemaining] = $this->resolveLegacyLeaveBalances((string) $validated['dtrid']);

        if ($vlTotal <= 0 && $slTotal <= 0) {
            return response()->json(['status' => false, 'message' => 'Post value is invalid!'], 422);
        }

        if ($vlTotal > $vlRemaining) {
            return response()->json(['status' => false, 'message' => 'Pls. post vacation leave not more than from the remaining vacation leave!'], 422);
        }

        if ($slTotal > $slRemaining) {
            return response()->json(['status' => false, 'message' => 'Pls. post sick leave not more than from the remaining sick leave!'], 422);
        }

        $slActualHours = $slHoursEq * 10;
        $slActualMinutes = $slMinutesEq * 100;
        $vlActualHours = $vlHoursEq * 10;
        $vlActualMinutes = $vlMinutesEq * 100;

        $slPostedMinutes = ((int) ($slDays * 8) * 60) + (((int) $slActualHours * 60) + (int) $slActualMinutes);
        $vlPostedMinutes = ((int) ($vlDays * 8) * 60) + (((int) $vlActualHours * 60) + (int) $vlActualMinutes);
        $totalMinutes = $slPostedMinutes + $vlPostedMinutes;

        $payMon = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $payYr = (string) $validated['year'];
        $dtrid = (string) $validated['dtrid'];
        $postDate = date('Y-m-d', strtotime((string) $validated['post_date']));

        $latePostExists = LateRecordPost::query()
            ->where('emid', $dtrid)
            ->where('recmon', $payMon)
            ->where('recyr', $payYr)
            ->where('rtype', $legacyPeriod)
            ->where('crtype', 2)
            ->exists();

        $existingLatePost = $latePostExists
            ? LateRecordPost::query()
                ->where('emid', $dtrid)
                ->where('recmon', $payMon)
                ->where('recyr', $payYr)
                ->where('rtype', $legacyPeriod)
                ->where('crtype', 2)
                ->first(['id', 'emid', 'nolate', 'recmon', 'recyr', 'rtype', 'postdate'])
            : null;

        $existingLeaveCredit = null;
        if ($existingLatePost && Schema::hasTable('leavecreditrec')) {
            $existingLeaveCredit = DB::table('leavecreditrec')
                ->where('emdtrid', $dtrid)
                ->where('recid', (int) $existingLatePost->id)
                ->where('typerec', '5')
                ->first(['sickrec', 'vacrec']);
        }

        $latePost = DB::transaction(function () use ($legacyPeriod, $slTotal, $vlTotal, $totalMinutes, $slDays, $vlDays, $slActualHours, $vlActualHours, $slActualMinutes, $vlActualMinutes, $payMon, $payYr, $dtrid, $postDate) {
            $post = LateRecordPost::query()->updateOrCreate(
                [
                    'emid' => $dtrid,
                    'recmon' => $payMon,
                    'recyr' => $payYr,
                    'rtype' => $legacyPeriod,
                    'crtype' => 2,
                ],
                [
                    'nolate' => $totalMinutes,
                    'nod' => $slDays + $vlDays,
                    'nohr' => $slActualHours + $vlActualHours,
                    'nomin' => $slActualMinutes + $vlActualMinutes,
                    'postdate' => $postDate,
                ]
            );

            if (Schema::hasTable('leavecreditrec')) {
                DB::table('leavecreditrec')->updateOrInsert(
                    [
                        'emdtrid' => $dtrid,
                        'recid' => (int) $post->id,
                        'typerec' => '5',
                    ],
                    [
                        'sickrec' => $slTotal,
                        'vacrec' => $vlTotal,
                        'yrlv' => $payYr,
                    ]
                );
            }

            return $post;
        });

        $newDetails = $this->buildLeavePostingDetails(
            employee: $employee,
            postId: $latePost->id,
            sourceYear: $payYr,
            sourceMonth: $payMon,
            sourceType: (string) $legacyPeriod,
            postDate: $postDate,
            totalMinutes: $totalMinutes,
            sickLeave: $slTotal,
            vacationLeave: $vlTotal
        );

        if ($latePostExists) {
            $previousDetails = $this->buildLeavePostingDetails(
                employee: $employee,
                postId: $existingLatePost?->id,
                sourceYear: (string) ($existingLatePost->recyr ?? $payYr),
                sourceMonth: (string) ($existingLatePost->recmon ?? $payMon),
                sourceType: (string) ($existingLatePost->rtype ?? $legacyPeriod),
                postDate: $existingLatePost?->postdate?->format('Y-m-d'),
                totalMinutes: (int) ($existingLatePost->nolate ?? 0),
                sickLeave: $existingLeaveCredit?->sickrec ?? null,
                vacationLeave: $existingLeaveCredit?->vacrec ?? null
            );

            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated leave credit posting for DTR late record. Previous: ' . $previousDetails . '. New: ' . $newDetails . '.',
                employeeId: (int) $employee->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Created leave credit posting for DTR late record: ' . $newDetails . '.',
                employeeId: (int) $employee->id
            );
        }

        return response()->json(['status' => true, 'message' => 'Record was successfully save']);
    }

    private function resolvePeriod(int $year, int $month, string $cutoff): array
    {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return match ($cutoff) {
            '1', '15' => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month), 1],
            '2', '30' => [sprintf('%04d-%02d-16', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth), 2],
            '3', '1530' => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth), 3],
            '4' => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-07', $year, $month), 4],
            '5' => [sprintf('%04d-%02d-08', $year, $month), sprintf('%04d-%02d-14', $year, $month), 5],
            '6' => [sprintf('%04d-%02d-15', $year, $month), sprintf('%04d-%02d-21', $year, $month), 6],
            '7' => [sprintf('%04d-%02d-22', $year, $month), sprintf('%04d-%02d-28', $year, $month), 7],
            '8' => $daysInMonth >= 29
                ? [sprintf('%04d-%02d-29', $year, $month), sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth), 8]
                : ['', '', 8],
            default => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month), 1],
        };
    }

    private function resolveEmployeeRates(int $employeeId): array
    {
        $row = null;
        if (Schema::hasTable('emsalary') && Schema::hasTable('salarygrade')) {
            $row = DB::table('emsalary')
                ->join('salarygrade', 'emsalary.salid', '=', 'salarygrade.id')
                ->where('emsalary.emid', $employeeId)
                ->first(['salarygrade.sgamount', 'salarygrade.dayamt', 'salarygrade.hramt', 'salarygrade.mnamt']);
        }

        return [
            'monthly' => round((float) ($row->sgamount ?? 0), 2),
            'daily' => round((float) ($row->dayamt ?? 0), 2),
            'hourly' => round((float) ($row->hramt ?? 0), 2),
            'per_minute' => round((float) ($row->mnamt ?? 0), 2),
        ];
    }

    private function resolveLegacyLeaveBalances(string $dtrid): array
    {
        if (!Schema::hasTable('emleaverec')) {
            return [0.0, 0.0, 0.0];
        }

        $currentYear = (int) now()->format('Y');
        $currentMonth = (int) now()->format('m');

        $base = DB::table('emleaverec')
            ->where('emid', $dtrid)
            ->where('yrleave', $currentYear)
            ->first();

        if (!$base) {
            return [0.0, 0.0, 0.0];
        }

        $rvl = (float) ($base->vacleave ?? 0);
        $rsl = (float) ($base->sickleave ?? 0);
        $rremvl = (float) ($base->remvleave ?? 0);
        $rremsl = (float) ($base->remsleave ?? 0);

        $rsleavmon = $rsl * $currentMonth;
        $rtotleavsl = $rsleavmon + $rremsl;

        // Legacy bug: vacation monthly accrual also uses sickleave.
        $rvleavmon = $rsl * $currentMonth;
        $rtotleavvl = $rvleavmon + $rremvl;

        $rleavmon = ($rsl + $rvl) * $currentMonth;
        $rtotalleave = $rleavmon + $rremvl + $rremsl;

        $sumSl = 0.0;
        $sumVl = 0.0;
        if (Schema::hasTable('leavecreditrec')) {
            $used = DB::table('leavecreditrec')
                ->selectRaw('SUM(sickrec) as slcon, SUM(vacrec) as vlcon')
                ->where('emdtrid', $dtrid)
                ->where('yrlv', $currentYear)
                ->first();
            $sumSl = (float) ($used->slcon ?? 0);
            $sumVl = (float) ($used->vlcon ?? 0);
        }

        $sumLeave = $sumSl + $sumVl;
        return [
            round($rtotalleave - $sumLeave, 3),
            round($rtotleavsl - $sumSl, 3),
            round($rtotleavvl - $sumVl, 3),
        ];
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
        $label = match ($rtype) {
            '1' => '15th of the Month',
            '2' => '30th of the Month',
            '3' => '15th and 30th of the Month',
            '4' => '1st Week',
            '5' => '2nd Week',
            '6' => '3rd Week',
            '7' => '4th Week',
            '8' => '5th Week',
            default => '',
        };

        return trim("{$year}/{$month}" . ($label !== '' ? " - {$label}" : ''));
    }

    private function formatCutoffLabel(string $cutoff): string
    {
        return match ($cutoff) {
            '1', '15' => '1st half',
            '2', '30' => '2nd half',
            '3', '1530' => 'whole month',
            default => $cutoff,
        };
    }

    private function formatNamedReference(string $label, int|string|null $id, ?string $name): string
    {
        if ($id === null || $id === '') {
            return $label . '=All';
        }

        return $label . '=id=' . $id . ', name=' . ($name !== null && trim($name) !== '' ? trim($name) : 'Unknown');
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=Unknown, code=Unknown, dtrid=Unknown, name=Unknown';
        }

        return 'id=' . $employee->id
            . ', code=' . (($employee->ecode ?? '') !== '' ? $employee->ecode : 'Unknown')
            . ', dtrid=' . (($employee->dtrid ?? '') !== '' ? $employee->dtrid : 'Unknown')
            . ', name=' . ($employee->full_name !== '' ? $employee->full_name : 'Unknown');
    }

    private function formatDeductionReference(?DeductionModel $deduction, string $deductionId = ''): string
    {
        if ($deduction) {
            return 'id=' . $deduction->id
                . ', code=' . (($deduction->code ?? '') !== '' ? $deduction->code : 'Unknown')
                . ', name=' . (($deduction->name ?? '') !== '' ? $deduction->name : 'Unknown');
        }

        if ($deductionId !== '') {
            return 'id=' . $deductionId . ', code=Unknown, name=Unknown';
        }

        return 'N/A';
    }

    private function formatMinutesForActivity(int $minutes): string
    {
        return $this->formatLegacyDuration($minutes) . ' (' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ')';
    }

    private function buildSalaryPostingDetails(
        ?EmployeeModel $employee,
        ?int $postId,
        string $sourceYear,
        string $sourceMonth,
        string $sourceType,
        ?string $postingYear,
        ?string $postingMonth,
        ?string $postingType,
        int $totalMinutes,
        float|int|null $amount,
        ?DeductionModel $deduction = null,
        string $deductionId = ''
    ): string {
        $postingPeriod = ($postingYear !== null && $postingMonth !== null && $postingType !== null && $postingYear !== '' && $postingMonth !== '' && $postingType !== '')
            ? $this->formatPostedPeriod($postingYear, $postingMonth, $postingType)
            : 'N/A';

        return 'post_id=' . ($postId ?? 'N/A')
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', source_period=' . $this->formatPostedPeriod($sourceYear, $sourceMonth, $sourceType)
            . ', posting_period=' . $postingPeriod
            . ', posted_late=' . $this->formatMinutesForActivity($totalMinutes)
            . ', amount=' . ($amount !== null ? number_format((float) $amount, 2, '.', '') : 'N/A')
            . ', deduction=' . $this->formatDeductionReference($deduction, $deductionId);
    }

    private function buildLeavePostingDetails(
        ?EmployeeModel $employee,
        ?int $postId,
        string $sourceYear,
        string $sourceMonth,
        string $sourceType,
        ?string $postDate,
        int $totalMinutes,
        float|int|null $sickLeave,
        float|int|null $vacationLeave
    ): string {
        return 'post_id=' . ($postId ?? 'N/A')
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', source_period=' . $this->formatPostedPeriod($sourceYear, $sourceMonth, $sourceType)
            . ', post_date=' . ($postDate !== null && $postDate !== '' ? $postDate : 'N/A')
            . ', posted_late=' . $this->formatMinutesForActivity($totalMinutes)
            . ', sick_leave=' . ($sickLeave !== null ? number_format((float) $sickLeave, 3, '.', '') : 'N/A')
            . ', vacation_leave=' . ($vacationLeave !== null ? number_format((float) $vacationLeave, 3, '.', '') : 'N/A');
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep audit logging non-blocking for existing page behavior.
        }
    }
}
