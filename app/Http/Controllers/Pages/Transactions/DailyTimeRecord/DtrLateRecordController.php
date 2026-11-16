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
use App\Services\DTR\DtrLeaveCreditConversionService;
use App\Services\DTR\DtrLeaveCreditSourceService;
use App\Services\DTR\DtrMinuteAllocationService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrLateRecordController extends Controller
{
    private const MODULE_KEY = 'dtr_late_record';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DtrLeaveCreditConversionService $leaveCreditConversions,
        private readonly DtrLeaveCreditSourceService $leaveCreditSources,
        private readonly DtrMinuteAllocationService $minuteAllocations,
        private readonly LeaveCreditBalanceService $leaveCreditBalances
    )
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

        $allocationFrameMap = $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->summariesForEmployees($employees, $startDate, $endDate)
            : [];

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

        $list = $employees->values()->map(function (EmployeeModel $employee) use ($currentLateMap, $yearlyLateMap, $yearlyPostedMap, $allocationFrameMap) {
            $dtrid = (string) $employee->dtrid;
            $currentLate = (int) ($currentLateMap[$dtrid] ?? 0);
            $frame = $allocationFrameMap[$dtrid] ?? null;
            $postedLate = $frame === null
                ? (int) ($yearlyPostedMap[$dtrid] ?? 0)
                : (int) $frame['posted_allocated_minutes'];
            $accLate = $frame === null
                ? ((int) ($yearlyLateMap[$dtrid] ?? 0)) - $postedLate
                : (int) $frame['remaining_unallocated_minutes'];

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
                'evaluated_minutes' => $frame === null ? $currentLate : (int) $frame['total_eligible_minutes'],
                'leave_allocated_minutes' => $frame === null ? 0 : (int) $frame['leave_allocated_minutes'],
                'salary_allocated_minutes' => $frame === null ? 0 : (int) $frame['salary_allocated_minutes'],
                'remaining_unallocated_minutes' => $accLate,
                'allocation_status' => $frame['allocation_status'] ?? ($postedLate > 0 ? 'partially_posted' : 'unposted'),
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

    public function sourceOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'string', 'in:1,2,3,15,30,1530'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (! $employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        [$from, $to] = $this->resolvePeriod(
            (int) $validated['year'],
            (int) $validated['month'],
            (string) $validated['cutoff']
        );

        return response()->json([
            'data' => [
                'list' => $this->leaveCreditSources->list($employee, $from, $to)->map(function (array $source): array {
                    return [
                        'dtr_record_id' => $source['dtr_record_id'],
                        'source_date' => $source['source_date'],
                        'late_minutes' => $source['late_minutes'],
                        'undertime_minutes' => $source['undertime_minutes'],
                        'scheduled_workday_minutes' => $source['scheduled_workday_minutes'],
                        'is_rest_day' => $source['is_rest_day'],
                    ];
                })->all(),
            ],
        ]);
    }

    public function latePostForm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'  => ['required'],
            'month'  => ['required', 'integer', 'between:1,12'],
            'year'   => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:1,2,3,15,30,1530'],
            'dtr_record_id' => ['nullable', 'integer'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);

        $dtrid = (string) $validated['dtrid'];
        $yearInt = (int) $validated['year'];

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $dtrRecordId = $request->filled('dtr_record_id') ? (int) $request->input('dtr_record_id') : null;
        $source = $dtrRecordId === null
            ? null
            : $this->leaveCreditSources->resolve($employee, $dtrRecordId);
        if ($dtrRecordId !== null && $source === null) {
            return response()->json(['message' => 'The selected DTR source incident could not be found.'], 404);
        }

        [$periodFrom, $periodTo] = $this->resolvePeriod(
            $yearInt,
            (int) $validated['month'],
            (string) ($validated['cutoff'] ?? '1')
        );
        $baseFrom = (string) ($validated['base_from'] ?? $periodFrom);
        $baseTo = (string) ($validated['base_to'] ?? $periodTo);
        $aggregate = $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->frame($employee, $baseFrom, $baseTo)
            : [
                'base_from' => $baseFrom,
                'base_to' => $baseTo,
                'sources' => [],
                'source_count' => 0,
                'total_eligible_minutes' => 0,
                'leave_allocated_minutes' => 0,
                'salary_allocated_minutes' => 0,
                'remaining_unallocated_minutes' => 0,
            ];
        $accMinutes = $source === null
            ? (int) $aggregate['remaining_unallocated_minutes']
            : (int) $source['late_minutes'];
        [$days, $hours, $minutes] = $this->splitMinutes(max(0, $accMinutes));

        $rates = $this->resolveEmployeeRates((int) $employee->id);
        [$totalRemaining, $slRemaining, $vlRemaining] = $this->resolveLegacyLeaveBalances($dtrid);
        $leaveCredit = $this->leaveCreditBalances->calculate($employee, $yearInt, now()->toDateString());
        $isSilAware = (bool) ($leaveCredit['is_sil_aware'] ?? false);
        $remainingVl = (float) ($leaveCredit['display_remaining_vl'] ?? 0);
        $remainingSl = (float) ($leaveCredit['display_remaining_sl'] ?? 0);
        $remainingSil = (float) ($leaveCredit['display_remaining_sil'] ?? 0);
        $availableVl = (float) ($leaveCredit['display_available_vl'] ?? 0);
        $availableSl = (float) ($leaveCredit['display_available_sl'] ?? 0);
        $availableSil = (float) ($leaveCredit['display_available_sil'] ?? 0);
        $sourceDate = $source['source_date'] ?? null;
        $leaveSourceMinutes = $source === null ? 0 : (int) $source['late_minutes'];
        $scheduledWorkdayMinutes = $source === null
            ? null
            : $this->leaveCreditConversions->scheduledWorkdayMinutes($employee, (string) $sourceDate);
        $previewLeaveUnits = $scheduledWorkdayMinutes === null
            ? 0.0
            : $this->leaveCreditBalances->fromUnits($this->leaveCreditConversions->minutesToUnits(max(0, $leaveSourceMinutes), $scheduledWorkdayMinutes));
        $dtrConversionFieldsAvailable = Schema::hasColumn('leave_credit_year_snapshots', 'dtr_leave_credit_conversion_enabled')
            && (Schema::hasColumn('leave_credit_year_snapshots', 'dtr_leave_credit_conversion_bucket')
                || Schema::hasColumn('leave_credit_year_snapshots', 'dtr_leave_credit_conversion_eligible_vl'));
        $dtrEligibleBuckets = $this->leaveCreditConversions->eligibleBuckets($leaveCredit);
        $dtrAvailableTotal = $this->leaveCreditConversions->eligibleAvailableTotal($leaveCredit);
        $previewYear = is_numeric($request->input('post_year'))
            ? (int) $request->input('post_year')
            : $yearInt;
        $leaveCreditPreview = $request->filled('preview_minutes') && $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->previewLeave(
                employee: $employee,
                from: $baseFrom,
                to: $baseTo,
                minutes: max(0, (int) $request->input('preview_minutes')),
                bucket: null,
                creditYear: $previewYear,
            )
            : null;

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
                'leave_credit' => [
                    'configured' => (bool) ($leaveCredit['configured'] ?? false),
                    'domain_version' => $leaveCredit['domain_version'] ?? null,
                    'is_sil_aware' => (bool) ($leaveCredit['is_sil_aware'] ?? false),
                    'remaining_vl' => $remainingVl,
                    'remaining_sl' => $remainingSl,
                    'remaining_sil' => $remainingSil,
                    'remaining_total' => round($remainingVl + $remainingSl + ($isSilAware ? $remainingSil : 0), 3),
                    'available_vl' => $availableVl,
                    'available_sl' => $availableSl,
                    'available_sil' => $availableSil,
                    'available_total' => $dtrAvailableTotal,
                    'dtr_available_total' => $dtrAvailableTotal,
                    'dtr_leave_credit_conversion_configured' => $dtrConversionFieldsAvailable,
                    'dtr_leave_credit_conversion_enabled' => (bool) ($leaveCredit['dtr_leave_credit_conversion_enabled'] ?? false),
                    'dtr_leave_credit_conversion_bucket' => $leaveCredit['dtr_leave_credit_conversion_bucket'] ?? null,
                    'dtr_leave_credit_conversion_eligible_buckets' => $dtrEligibleBuckets,
                    'source_record_id' => $source['dtr_record_id'] ?? null,
                    'source_required' => $source === null,
                    'source_date' => $sourceDate,
                    'source_late_minutes' => $leaveSourceMinutes,
                    'scheduled_workday_minutes' => $scheduledWorkdayMinutes,
                    'preview_leave_units' => $previewLeaveUnits,
                    'base_date_from' => $baseFrom,
                    'base_date_to' => $baseTo,
                    'total_eligible_minutes' => (int) $aggregate['total_eligible_minutes'],
                    'leave_allocated_minutes' => (int) $aggregate['leave_allocated_minutes'],
                    'salary_allocated_minutes' => (int) $aggregate['salary_allocated_minutes'],
                    'remaining_unallocated_minutes' => (int) $aggregate['remaining_unallocated_minutes'],
                    'source_count' => (int) $aggregate['source_count'],
                    'source_breakdown' => $aggregate['sources'],
                    'preview' => $leaveCreditPreview,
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

        $allocationHistory = $employee === null
            ? []
            : $this->minuteAllocations->allocationHistory($employee, null, null, (int) $year);
        $allocationSourcePostIds = $employee === null
            ? []
            : $this->minuteAllocations->allocationSourcePostIds($employee, null, null, (int) $year);

        $rows = DB::table('laterecordpost')
            ->where('recyr', $year)
            ->where('emid', $dtrid)
            ->when($allocationSourcePostIds !== [], fn ($query) => $query->whereNotIn('id', $allocationSourcePostIds))
            ->selectRaw('MIN(id) AS id, emid, SUM(COALESCE(nolate, 0)) AS totnolate, recmon, recyr, rtype, crtype, basedatefr, basedateto')
            ->groupBy('emid', 'recmon', 'recyr', 'rtype', 'crtype', 'basedatefr', 'basedateto')
            ->orderBy('recmon')
            ->orderBy('rtype')
            ->orderBy('basedatefr')
            ->get();

        $legacyList = collect($rows)->map(function ($row) {
            return [
                'id' => (string) $row->id,
                'history_type' => 'legacy',
                'period' => $this->formatPostedPeriod((string) ($row->recyr ?? ''), (string) ($row->recmon ?? ''), (string) ($row->rtype ?? '')),
                'no_late' => $this->formatLegacyDuration((int) ($row->totnolate ?? 0)),
                'remark' => ((int) ($row->crtype ?? 0) === 2) ? 'Leave Credit' : 'Salary',
                'recmon' => (string) ($row->recmon ?? ''),
                'recyr' => (string) ($row->recyr ?? ''),
                'rtype' => (string) ($row->rtype ?? ''),
                'crtype' => (string) ($row->crtype ?? ''),
                'nolate' => (string) ($row->totnolate ?? 0),
                'base_from' => (string) ($row->basedatefr ?? ''),
                'base_to' => (string) ($row->basedateto ?? ''),
            ];
        })->values();

        $allocationList = collect($allocationHistory)->map(function (array $row): array {
            return [
                'id' => (string) $row['id'],
                'history_type' => 'allocation',
                'batch_fingerprint' => $row['batch_fingerprint'],
                'period' => $this->formatPostedPeriod((string) $row['credit_year'], str_pad((string) $row['credit_month'], 2, '0', STR_PAD_LEFT), (string) $row['credit_cutoff']),
                'no_late' => $this->formatLegacyDuration((int) $row['allocated_minutes']),
                'remark' => $row['allocation_mode'] === 'salary' ? 'Salary' : 'Leave Credit',
                'allocation_mode' => $row['allocation_mode'],
                'bucket' => $row['bucket'],
                'allocated_minutes' => (int) $row['allocated_minutes'],
                'leave_units' => round((float) $row['leave_units'], 3),
                'status' => $row['status'],
                'recmon' => str_pad((string) $row['credit_month'], 2, '0', STR_PAD_LEFT),
                'recyr' => (string) $row['credit_year'],
                'rtype' => (string) $row['credit_cutoff'],
                'crtype' => $row['allocation_mode'] === 'salary' ? '1' : '2',
                'nolate' => (string) $row['allocated_minutes'],
                'base_from' => $row['base_from'],
                'base_to' => $row['base_to'],
                'source_breakdown' => $row['source_breakdown'],
            ];
        });

        $list = $legacyList->concat($allocationList)
            ->sortBy(fn (array $row): string => ($row['period'] ?? '') . '|' . ($row['history_type'] ?? ''))
            ->values();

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
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
            'batch_fingerprint' => ['nullable', 'string', 'size:64'],
        ]);

        $id = (int) $validated['id'];
        $dtrid = (string) $validated['dtrid'];
        $month = (string) $validated['month'];
        $year = (string) $validated['year'];
        $type = (string) $validated['type'];
        $crtype = (string) $validated['crtype'];
        $nolate = (string) ($validated['nolate'] ?? '0');
        $baseFrom = isset($validated['base_from']) ? (string) $validated['base_from'] : null;
        $baseTo = isset($validated['base_to']) ? (string) $validated['base_to'] : null;
        $batchFingerprint = trim((string) ($validated['batch_fingerprint'] ?? ''));

        $postedRecord = LateRecordPost::query()
            ->with(['employee:id,dtrid,ecode,fname,mname,lname'])
            ->where('id', $id)
            ->first();

        $salaryPosting = null;
        $leaveCreditRecord = null;
        $deduction = null;
        $salarySourceMonth = (string) ($postedRecord?->recmon ?? $month);
        $salarySourceYear = (string) ($postedRecord?->recyr ?? $year);
        $salarySourceType = (string) ($postedRecord?->rtype ?? $type);

        if ($crtype === '1' && Schema::hasTable('emlatededuc')) {
            $salaryPosting = DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $salarySourceMonth)
                ->where('payyr', $salarySourceYear)
                ->where('paytype', $salarySourceType)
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
        }

        $isAlreadyUsed = false;
        if (Schema::hasTable('emlatededuc')) {
            $isAlreadyUsed = DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $salarySourceMonth)
                ->where('payyr', $salarySourceYear)
                ->where('paytype', $salarySourceType)
                ->where('payroll', '1')
                ->exists();
        }

        if ($isAlreadyUsed) {
            return response()->json([
                'status' => false,
                'message' => 'Record is already used!',
            ], 422);
        }

        DB::transaction(function () use ($dtrid, $month, $year, $type, $id, $crtype, $baseFrom, $baseTo, $batchFingerprint) {
            // The posted-history table displays one grouped row per employee /
            // period / posting type. Aggregate posting creates one source post
            // per DTR incident, so deleting only the representative MIN(id)
            // would leave the other allocations active and keep balance minutes
            // consumed. Resolve and void the complete displayed group.
            $groupQuery = DB::table('laterecordpost')
                ->where('emid', $dtrid)
                ->where('recmon', $month)
                ->where('recyr', $year)
                ->where('rtype', $type)
                ->where('crtype', $crtype);
            if ($baseFrom !== null && $baseTo !== null) {
                $groupQuery->whereDate('basedatefr', $baseFrom)->whereDate('basedateto', $baseTo);
            }
            $groupIds = $groupQuery->lockForUpdate()->pluck('id')
                ->map(fn ($sourceId): int => (int) $sourceId)
                ->all();

            $employee = EmployeeModel::query()->where('dtrid', $dtrid)->lockForUpdate()->first();
            if ($batchFingerprint !== '' && $employee !== null) {
                $batchIds = $this->minuteAllocations->allocationBatchSourcePostIds($employee, $batchFingerprint, true);
                if ($batchIds !== []) {
                    $groupIds = $batchIds;
                }
            }

            if ($groupIds === []) {
                $groupIds = [$id];
            }

            if (Schema::hasTable('emlatededuc')) {
                $sourcePosts = $batchFingerprint !== '' && $groupIds !== []
                    ? DB::table('laterecordpost')
                        ->whereIn('id', $groupIds)
                        ->get(['recmon', 'recyr', 'rtype', 'basedatefr', 'basedateto'])
                    : collect();

                if ($sourcePosts->isEmpty()) {
                    DB::table('emlatededuc')
                        ->where('emdtrid', $dtrid)
                        ->where('paymon', $month)
                        ->where('payyr', $year)
                        ->where('paytype', $type)
                        ->delete();
                } else {
                    foreach ($sourcePosts as $sourcePost) {
                        DB::table('emlatededuc')
                            ->where('emdtrid', $dtrid)
                            ->where('paymon', (string) $sourcePost->recmon)
                            ->where('payyr', (string) $sourcePost->recyr)
                            ->where('paytype', (string) $sourcePost->rtype)
                            ->whereDate('basedatefr', (string) $sourcePost->basedatefr)
                            ->whereDate('basedateto', (string) $sourcePost->basedateto)
                            ->delete();
                    }
                }
            }

            if ($crtype === '2' && Schema::hasTable('dtr_leave_credit_conversions')) {
                $this->minuteAllocations->voidForLeaveSourcePosts($groupIds);
                DB::table('dtr_leave_credit_conversions')
                    ->whereIn('source_record_id', $groupIds)
                    ->where('status', 'active')
                ->update(['status' => 'voided', 'voided_at' => now(), 'updated_at' => now()]);
            }

            if ($crtype === '1') {
                foreach ($groupIds as $salaryPostId) {
                    $this->minuteAllocations->voidForSalaryPost($salaryPostId);
                }
            }

            if ($crtype === '2' && Schema::hasTable('leavecreditrec')) {
                DB::table('leavecreditrec')
                    ->where('emdtrid', $dtrid)
                    ->whereIn('recid', $groupIds)
                    ->where('typerec', '5')
                    ->delete();
            }

            if ($batchFingerprint !== '' && $groupIds !== []) {
                DB::table('laterecordpost')->whereIn('id', $groupIds)->delete();
            } else {
                DB::table('laterecordpost')
                    ->where('emid', $dtrid)
                    ->where('recmon', $month)
                    ->where('recyr', $year)
                    ->where('rtype', $type)
                    ->where('crtype', $crtype)
                    ->when($baseFrom !== null && $baseTo !== null, fn ($query) => $query->whereDate('basedatefr', $baseFrom)->whereDate('basedateto', $baseTo))
                    ->delete();
            }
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
            'allocation_mode' => ['nullable', 'string', 'in:aggregate,legacy'],
            'posting_token' => ['nullable', 'string', 'max:128'],
            'post_days' => ['nullable', 'numeric'],
            'post_hours' => ['nullable', 'numeric'],
            'post_minutes' => ['nullable', 'numeric'],
            'salary_day' => ['nullable', 'numeric'],
            'salary_hour' => ['nullable', 'numeric'],
            'salary_minute' => ['nullable', 'numeric'],
            'deduction_type' => ['nullable'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        if (($validated['allocation_mode'] ?? '') === 'aggregate'
            && $this->minuteAllocations->isAvailable()) {
            return $this->postAggregateSalary($validated, $employee);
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

        try {
            $latePost = DB::transaction(function () use ($validated, $employee, $minutes, $days, $hours, $minutesOnly, $salDay, $salHour, $salMinute, $grandTotal, $legacyPeriod, $postLegacyPeriod, $payMon, $payYr, $postMon, $postYr, $dtrid) {
            EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            $this->leaveCreditConversions->clearLeaveCreditPostingForSalary(
                dtrid: $dtrid,
                month: $payMon,
                year: $payYr,
                type: (string) $legacyPeriod,
            );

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
        } catch (\RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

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

    private function postAggregateSalary(array $validated, EmployeeModel $employee): JsonResponse
    {
        $days = (float) ($validated['post_days'] ?? 0);
        $hours = (float) ($validated['post_hours'] ?? 0);
        $minutesOnly = (float) ($validated['post_minutes'] ?? 0);
        $minutes = (int) round(($days * 480) + ($hours * 60) + $minutesOnly);
        if ($minutes <= 0) {
            return response()->json(['status' => false, 'message' => 'Salary allocation must be at least 1 minute.'], 422);
        }
        if (empty($validated['base_from']) || empty($validated['base_to'])) {
            return response()->json(['status' => false, 'message' => 'Aggregate Salary posting requires a valid base-date frame.'], 422);
        }

        [, , $sourceCutoffValue] = $this->resolvePeriod((int) $validated['year'], (int) $validated['month'], (string) $validated['cutoff']);
        [, , $postCutoffValue] = $this->resolvePeriod((int) $validated['post_year'], (int) $validated['post_month'], (string) $validated['post_cutoff']);
        $sourceCutoff = (string) $sourceCutoffValue;
        $postCutoff = (string) $postCutoffValue;
        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $baseFrom = (string) $validated['base_from'];
        $baseTo = (string) $validated['base_to'];
        $rates = $this->resolveEmployeeRates((int) $employee->id);
        $salDay = (float) str_replace(',', '', (string) ($validated['salary_day'] ?? $rates['daily']));
        $salHour = (float) ($validated['salary_hour'] ?? $rates['hourly']);
        $salMinute = (float) ($validated['salary_minute'] ?? $rates['per_minute']);
        $payeeAmount = round(($days * $salDay) + ($hours * $salHour) + ($minutesOnly * $salMinute), 2);

        try {
            $latePost = DB::transaction(function () use (
                $employee,
                $validated,
                $days,
                $hours,
                $minutesOnly,
                $minutes,
                $sourceMonth,
                $sourceYear,
                $sourceCutoff,
                $postMonth,
                $postYear,
                $postCutoff,
                $baseFrom,
                $baseTo,
                $salDay,
                $salHour,
                $salMinute,
                $payeeAmount,
            ): LateRecordPost {
                EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
                if (Schema::hasTable('emlatededuc')) {
                    $finalized = DB::table('emlatededuc')
                        ->where('emdtrid', (string) $employee->dtrid)
                        ->where('paymon', $sourceMonth)
                        ->where('payyr', $sourceYear)
                        ->where('paytype', $sourceCutoff)
                        ->where('payroll', 1)
                        ->exists();
                    if ($finalized) {
                        throw new RuntimeException('This DTR Salary posting is already in payroll and cannot be changed.');
                    }
                }

                $latePost = LateRecordPost::query()->updateOrCreate(
                    [
                        'emid' => (string) $employee->dtrid,
                        'recmon' => $sourceMonth,
                        'recyr' => $sourceYear,
                        'rtype' => $sourceCutoff,
                        'crtype' => 1,
                        'basedatefr' => $baseFrom,
                        'basedateto' => $baseTo,
                    ],
                    [
                        'nolate' => $minutes,
                        'nod' => $days,
                        'nohr' => $hours,
                        'nomin' => $minutesOnly,
                        'postdate' => now()->toDateString(),
                        'postad' => 0,
                        'postype' => 1,
                    ]
                );

                $this->minuteAllocations->allocateSalary(
                    employee: $employee,
                    from: $baseFrom,
                    to: $baseTo,
                    minutes: $minutes,
                    salaryPostId: (int) $latePost->id,
                    creditYear: (int) $postYear,
                    creditMonth: (int) $postMonth,
                    creditCutoff: $postCutoff,
                    actorId: auth()->id() === null ? null : (int) auth()->id(),
                    postingToken: $validated['posting_token'] ?? null,
                );

                if (Schema::hasTable('emlatededuc')) {
                    DB::table('emlatededuc')->updateOrInsert(
                        [
                            'emdtrid' => (string) $employee->dtrid,
                            'paymon' => $sourceMonth,
                            'payyr' => $sourceYear,
                            'paytype' => $sourceCutoff,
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
                            'paymonpost' => $postMonth,
                            'payyrpost' => $postYear,
                            'paytypepost' => $postCutoff,
                            'payeeamt' => $payeeAmount,
                            'payroll' => 0,
                            'deducid' => ! empty($validated['deduction_type']) ? (int) $validated['deduction_type'] : 0,
                            'postad' => 0,
                            'basedatefr' => $baseFrom,
                            'basedateto' => $baseTo,
                        ]
                    );
                }

                return $latePost;
            });
        } catch (RuntimeException $exception) {
            return response()->json(['status' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'status' => true,
            'message' => 'Late salary minutes allocated successfully.',
            'data' => ['allocated_minutes' => $minutes, 'salary_post_id' => $latePost->id],
        ]);
    }

    public function latePostLeave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'dtr_record_id' => ['nullable', 'integer'],
            'post_date' => ['nullable', 'date'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'string', 'in:1,2,3,15,30,1530'],
            'sl_days' => ['nullable', 'numeric'],
            'sl_hours' => ['nullable', 'numeric'],
            'sl_minutes' => ['nullable', 'numeric'],
            'vl_days' => ['nullable', 'numeric'],
            'vl_hours' => ['nullable', 'numeric'],
            'vl_minutes' => ['nullable', 'numeric'],
            'posting_mode' => ['nullable', 'string', 'in:legacy,leave_credit'],
            'allocation_mode' => ['nullable', 'string', 'in:aggregate,incident'],
            'posting_token' => ['nullable', 'string', 'max:128'],
            'bucket' => ['nullable', 'string', 'in:vl,sl,sil'],
            // Kept for old clients, but the conversion service derives the
            // minutes from the locked DTR source row.
            'leave_credit_minutes' => ['nullable', 'integer', 'min:0'],
            'source_date' => ['nullable', 'date'],
            'post_month' => ['nullable', 'integer', 'between:1,12'],
            'post_year' => ['nullable', 'integer', 'between:2000,2100'],
            'post_cutoff' => ['nullable', 'string', 'in:1,2,3,4,5,6,7,8,15,30,1530'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        if (($validated['allocation_mode'] ?? '') === 'aggregate'
            && ($validated['posting_mode'] ?? '') === 'leave_credit') {
            return $this->postAggregateLeaveCredit($validated, $employee);
        }

        if (($validated['posting_mode'] ?? 'legacy') === 'leave_credit') {
            return $this->postLeaveCreditMode($validated, $employee);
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

    /**
     * Store the new explicit DTR Leave Credit mode without changing the
     * historical VL/SL leavecreditrec writer above.
     */
    private function postLeaveCreditMode(array $validated, EmployeeModel $employee): JsonResponse
    {
        if (! $this->leaveCreditConversions->isAvailable()) {
            return response()->json([
                'status' => false,
                'message' => 'Leave Credit mode is unavailable until the DTR conversion migration is applied.',
            ], 422);
        }

        $bucket = (string) ($validated['bucket'] ?? '');
        if ($bucket === '') {
            return response()->json([
                'status' => false,
                'message' => 'Leave Credit posting requires one eligible bucket.',
            ], 422);
        }

        [, , $legacyPeriod] = $this->resolvePeriod(
            (int) $validated['year'],
            (int) $validated['month'],
            (string) $validated['cutoff']
        );
        $dtrRecordId = (int) ($validated['dtr_record_id'] ?? 0);
        if ($dtrRecordId <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Select one exact DTR source incident before posting Leave Credit.',
            ], 422);
        }

        $source = $this->leaveCreditSources->resolve($employee, $dtrRecordId);
        if ($source === null) {
            return response()->json([
                'status' => false,
                'message' => 'The selected DTR source incident could not be found.',
            ], 404);
        }

        $sourceDate = (string) $source['source_date'];
        $payMon = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $payYr = (string) $validated['year'];
        $dtrid = (string) $validated['dtrid'];
        $postDate = $sourceDate;
        $creditMonth = (int) ($validated['post_month'] ?? $validated['month']);
        $creditYear = (int) ($validated['post_year'] ?? $validated['year']);
        $creditCutoff = (string) ($validated['post_cutoff'] ?? $validated['cutoff']);
        $lateMinutes = max(0, (int) $source['late_minutes']);
        if ($lateMinutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'The selected DTR source incident has no authoritative late or undertime minutes.',
            ], 422);
        }
        $actorId = auth()->id() === null ? null : (int) auth()->id();

        try {
            $result = DB::transaction(function () use (
                $employee,
                $dtrid,
                $payMon,
                $payYr,
                $legacyPeriod,
                $postDate,
                $sourceDate,
                $dtrRecordId,
                $validated,
                $bucket,
                $lateMinutes,
                $creditMonth,
                $creditYear,
                $creditCutoff,
                $actorId
            ): array {
                EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
                $lockedSourceIncident = $this->leaveCreditSources->resolve($employee, $dtrRecordId, true);
                if ($lockedSourceIncident === null || (int) $lockedSourceIncident['late_minutes'] <= 0) {
                    throw new RuntimeException('The selected DTR source incident is no longer available for Leave Credit posting.');
                }
                $sourceDate = (string) $lockedSourceIncident['source_date'];
                $lateMinutes = (int) $lockedSourceIncident['late_minutes'];
                $this->leaveCreditConversions->clearSalaryPostingForLeaveCredit(
                    dtrid: $dtrid,
                    month: $payMon,
                    year: $payYr,
                    type: (string) $legacyPeriod,
                );

                $post = LateRecordPost::query()
                    ->where('emid', $dtrid)
                    ->where('recmon', $payMon)
                    ->where('recyr', $payYr)
                    ->where('rtype', $legacyPeriod)
                    ->where('crtype', 2)
                    ->where('basedatefr', $sourceDate)
                    ->where('basedateto', $sourceDate)
                    ->lockForUpdate()
                    ->first();

                if ($post === null) {
                    $post = new LateRecordPost();
                } elseif ((int) $post->nolate > 0) {
                    // Reposts use the locked source value. The browser's
                    // leave_credit_minutes field is never authoritative.
                    $lateMinutes = (int) $post->nolate;
                }

                if ($lateMinutes <= 0) {
                    throw new RuntimeException('No unposted authoritative late or undertime minutes are available for Leave Credit posting.');
                }

                $post->fill([
                    'emid' => $dtrid,
                    'nolate' => $lateMinutes,
                    'nod' => 0,
                    'nohr' => 0,
                    'nomin' => $lateMinutes,
                    'recmon' => $payMon,
                    'recyr' => $payYr,
                    'rtype' => $legacyPeriod,
                    'crtype' => 2,
                    'postdate' => $sourceDate,
                    'postad' => 0,
                    'postype' => 2,
                    'basedatefr' => $sourceDate,
                    'basedateto' => $sourceDate,
                ]);
                $post->save();

                if (Schema::hasTable('leavecreditrec') && DB::table('leavecreditrec')
                    ->where('recid', $post->id)
                    ->where('typerec', 5)
                    ->exists()) {
                    throw new RuntimeException(
                        'This DTR period already has a legacy VL/SL Leave Credit posting; remove it before using Leave Credit mode.'
                    );
                }

                return $this->leaveCreditConversions->post(
                    employee: $employee,
                    source: $post,
                    sourceDate: $sourceDate,
                    creditYear: $creditYear,
                    creditMonth: $creditMonth,
                    creditCutoff: $creditCutoff,
                    bucket: $bucket,
                    lateMinutes: $lateMinutes,
                    actorId: $actorId,
                );
            });
        } catch (RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $this->writeActivityLog(
            actionKey: 'create',
            activity: sprintf(
                'Created DTR Leave Credit conversion: employee=%s, source_period=%s, source_date=%s, bucket=%s, late_minutes=%d, leave_units=%s, scheduled_workday_minutes=%s.',
                $this->formatEmployeeReference($employee),
                $payYr . '-' . $payMon . '-' . $legacyPeriod,
                $sourceDate,
                strtoupper($bucket),
                $lateMinutes,
                number_format((float) ($result['leave_units'] ?? 0), 3, '.', ''),
                (string) ($result['scheduled_workday_minutes'] ?? '')
            ),
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status' => true,
            'message' => 'DTR Leave Credit conversion posted successfully.',
            'data' => [
                'bucket' => $bucket,
                'late_minutes' => $lateMinutes,
                'scheduled_workday_minutes' => $result['scheduled_workday_minutes'] ?? null,
                'leave_units' => $result['leave_units'] ?? 0.0,
            ],
        ]);
    }

    private function postAggregateLeaveCredit(array $validated, EmployeeModel $employee): JsonResponse
    {
        $minutes = (int) ($validated['leave_credit_minutes'] ?? 0);
        if (empty($validated['base_from']) || empty($validated['base_to'])) {
            return response()->json(['status' => false, 'message' => 'Aggregate Leave Credit posting requires a valid base-date frame.'], 422);
        }
        $creditMonth = (int) ($validated['post_month'] ?? $validated['month']);
        $creditYear = (int) ($validated['post_year'] ?? $validated['year']);
        $creditCutoff = (string) ($validated['post_cutoff'] ?? $validated['cutoff']);

        try {
            $result = $this->minuteAllocations->allocateLeave(
                employee: $employee,
                from: (string) $validated['base_from'],
                to: (string) $validated['base_to'],
                minutes: $minutes,
                bucket: trim((string) ($validated['bucket'] ?? '')) !== ''
                    ? (string) $validated['bucket']
                    : null,
                creditYear: $creditYear,
                creditMonth: $creditMonth,
                creditCutoff: $creditCutoff,
                actorId: auth()->id() === null ? null : (int) auth()->id(),
                postingToken: $validated['posting_token'] ?? null,
            );
        } catch (RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => true,
            'message' => 'DTR Leave Credit minutes allocated successfully.',
            'data' => [
                'allocated_minutes' => $result['allocated_minutes'],
                'remaining_unallocated_minutes' => $result['frame']['remaining_unallocated_minutes'] - $result['allocated_minutes'],
                'source_count' => count($result['allocations']),
            ],
        ]);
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
                ->first(['salarygrade.sgamount', 'salarygrade.dayamt', 'salarygrade.hramt']);
        }

        $hourlyRate = round((float) ($row->hramt ?? 0), 2);

        return [
            'monthly' => round((float) ($row->sgamount ?? 0), 2),
            'daily' => round((float) ($row->dayamt ?? 0), 2),
            'hourly' => $hourlyRate,
            'per_minute' => floor((($hourlyRate / 60) * 10000) + 1e-8) / 10000,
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
        float|int|string|null $amount,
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
