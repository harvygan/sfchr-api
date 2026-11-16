<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSetting;
use App\Models\BenefitModel;
use App\Models\ComBranch;
use App\Models\DeductionModel;
use App\Models\DepartmentModel;
use App\Models\DtrMac;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeLateDeductionModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\EmployeeSalaryModel;
use App\Models\EmSched;
use App\Models\Emleaverec;
use App\Models\EvalTime;
use App\Models\LateRecordPost;
use App\Models\LeaveCreditRecord;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;
use App\Models\Holiday;
use App\Models\SalaryGrade;
use App\Models\SchedSpecial;
use App\Services\DTR\DtrEvaluationService;
use App\Services\DTR\DtrLeaveCreditConversionService;
use App\Services\DTR\DtrLeaveCreditSourceService;
use App\Services\DTR\DtrMinuteAllocationService;
use App\Services\DTR\DtrMachineLogParser;
use App\Services\DTR\DtrOtEvaluationService;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Payroll\OvertimeComputationService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrRecordController extends Controller
{
    private const MODULE_KEY = 'dtr_record';

    public function __construct(
        private DtrEvaluationService $dtrEvaluationService,
        private DtrOtEvaluationService $dtrOtEvaluationService,
        private DtrMachineLogParser $dtrMachineLogParser,
        private readonly EmployeeScheduleResolver $scheduleResolver,
        private readonly OvertimeComputationService $overtimeComputationService,
        private readonly ActivityLogger $activityLogger,
        private readonly DtrLeaveCreditConversionService $leaveCreditConversions,
        private readonly DtrLeaveCreditSourceService $leaveCreditSources,
        private readonly DtrMinuteAllocationService $minuteAllocations,
        private readonly LeaveCreditBalanceService $leaveCreditBalances
    ) {
        $this->middleware('auth');

        $this->middleware('permission:transdtr dtrrecord')->only([
            'index',
            'branches',
            'departments',
            'deductions',
            'benefits',
            'load',
            'monthlyList',
            'dtrAll',
            'lateBreakdown',
            'otBreakdown',
            'latePostHistory',
        ]);

        $this->middleware('permission:transdtr dtrrecord import')->only([
            'import',
        ]);

        $this->middleware('permission:transdtr dtrrecord delete')->only([
            'deleteBatch',
            'deleteOne',
        ]);

        $this->middleware('permission:transdtr dtrrecord adjust')->only([
            'adjustmentGrid',
            'verifyAdjustPassword',
            'updateAdjustment',
        ]);

        $this->middleware('permission:transdtr dtrrecord print')->only([
            'printOne',
            'printAll',
        ]);

        $this->middleware('permission:transdtr dtrrecord evaluate')->only([
            'evaluateAll',
            'evaluatePlan',
            'evaluateBatch',
            'evaluateMonthlyAll',
            'evaluateMonthlyOne',
            'revertMonthlyOne',
            'evaluateOne',
            'evaluateOtOne',
        ]);

        $this->middleware('permission:transdtr dtrrecord post late')->only([
            'latePostForm',
            'latePostSalary',
            'latePostLeave',
            'deleteLatePostHistory',
        ]);

        $this->middleware('permission:transdtr dtrrecord post ot')->only([
            'otPostForm',
            'otPostSave',
            'otPostHistory',
            'deleteOtPostHistory',
        ]);
    }

    public function index(): View
    {
        $this->logActivity(
            'view',
            'Viewed DTR record page for reviewing, adjusting, evaluating, printing, and posting employee daily time records.'
        );

        $months = [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
        $curM = (int) date('n');
        $curY = (int) date('Y');

        return view('pages.transaction.daily_time_record.dtr_record', compact('months', 'curM', 'curY'));
    }

    public function branches(): JsonResponse
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $branches,
        ]);
    }

    public function departments(): JsonResponse
    {
        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $departments,
        ]);
    }

    public function deductions(): JsonResponse
    {
        $rows = DeductionModel::query()
            ->select('id', 'code', 'name')
            ->where('obliga', '<>', '1')
            ->orderBy('code')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function benefits(): JsonResponse
    {
        $rows = BenefitModel::query()
            ->select('id', 'code', 'name', 'ratebeni')
            ->where('typebeni', 2)
            ->orderBy('code')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function lateBreakdown(Request $request): JsonResponse
    {
        return $this->latePostForm($request);
    }

    public function otBreakdown(Request $request): JsonResponse
    {
        return $this->otPostForm($request);
    }

    public function load(Request $request): JsonResponse
    {
        $branch = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $employees = $this->employeeBaseQuery($branch, $department)->get();

        $employeeIds = $employees->pluck('id')->filter()->values();
        $dtrIds = $employees->pluck('dtrid')->filter()->values();

        $statusMap = [];
        if (!$employeeIds->isEmpty() && Schema::hasTable('emsalary')) {
            $statusMap = EmployeeSalaryModel::query()
                ->whereIn('emid', $employeeIds)
                ->pluck('emstat', 'emid')
                ->toArray();
        }

        $lateMap = $this->loadLateMap($dtrIds, $from, $to);
        $allocationFrameMap = $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->summariesForEmployees($employees, $from, $to)
            : [];

        $postedLateMap = [];
        $postedLateCountMap = [];
        if (!$dtrIds->isEmpty() && Schema::hasTable('laterecordpost')) {
            $postedLateRows = LateRecordPost::query()
                ->selectRaw('emid, COALESCE(SUM(nolate),0) AS total_posted, COUNT(*) AS total_count')
                ->whereIn('emid', $dtrIds)
                ->where('recmon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('recyr', (string) $year)
                ->where('rtype', $cutoff)
                ->whereDate('basedatefr', $from)
                ->whereDate('basedateto', $to)
                ->groupBy('emid')
                ->get();

            foreach ($postedLateRows as $postedLateRow) {
                $postedLateMap[(string) $postedLateRow->emid] = (int) ($postedLateRow->total_posted ?? 0);
                $postedLateCountMap[(string) $postedLateRow->emid] = (int) ($postedLateRow->total_count ?? 0);
            }
        }

        $otMap = $this->loadOvertimeMap($dtrIds, $from, $to);
        $postedOtMap = [];
        $postedOtCountMap = [];
        if (!$dtrIds->isEmpty() && Schema::hasTable('emotadd')) {
            $postedOtQuery = DB::table('emotadd')
                ->selectRaw('emdtrid, COALESCE(SUM(payeeamt),0) AS total_amount, COUNT(*) AS total_count')
                ->whereIn('emdtrid', $dtrIds)
                ->where('monot', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('yrot', (string) $year)
                ->where('typeot', $cutoff)
                ;
            $this->scopePostedOtToDateRange($postedOtQuery, $from, $to);
            $postedOtRows = $postedOtQuery
                ->groupBy('emdtrid')
                ->get();

            foreach ($postedOtRows as $postedOtRow) {
                $postedOtMap[(string) $postedOtRow->emdtrid] = (float) ($postedOtRow->total_amount ?? 0);
                $postedOtCountMap[(string) $postedOtRow->emdtrid] = (int) ($postedOtRow->total_count ?? 0);
            }
        }

        $rows = [];
        foreach ($employees as $index => $employee) {
            $empId = (int) $employee->id;
            $dtrId = (string) ($employee->dtrid ?? '');
            $empCode = (string) ($employee->ecode ?? '');

            $status = ((int) ($statusMap[$empId] ?? 1) === 0)
                ? 'Regular'
                : 'Probationary';

            $lateMinutes = (int) ($lateMap[$dtrId] ?? 0);
            $frame = $allocationFrameMap[$dtrId] ?? null;
            $postedLateMinutes = $frame === null
                ? (int) ($postedLateMap[$dtrId] ?? 0)
                : (int) $frame['posted_allocated_minutes'];
            $postedLateCount = $frame === null
                ? (int) ($postedLateCountMap[$dtrId] ?? 0)
                : (int) ($frame['posted_source_count'] ?? 0);
            $remainingLate = $frame === null
                ? max(0, $lateMinutes - $postedLateMinutes)
                : (int) $frame['remaining_unallocated_minutes'];
            $otMinutes = (int) ($otMap[$dtrId] ?? 0);
            $postedOtAmount = (float) ($postedOtMap[$dtrId] ?? 0);
            $postedOtCount = (int) ($postedOtCountMap[$dtrId] ?? 0);

            $rows[] = [
                'no'                  => $index + 1,
                'employee_row_id'     => (int) $employee->id,
                'dtrid'               => $dtrId,
                'empid'               => $empCode,
                'name'                => $this->employeeName($employee),
                'status'              => $status,
                'late'                => $this->gdayhrmin($remainingLate),
                'late_minutes'        => $remainingLate,
                'posted_late'         => $this->gdayhrmin($postedLateMinutes),
                'posted_late_minutes' => $postedLateMinutes,
                'posted_late_count'   => $postedLateCount,
                'evaluated_late'      => $this->gdayhrmin($frame === null ? $lateMinutes : (int) $frame['total_eligible_minutes']),
                'evaluated_late_minutes' => $frame === null ? $lateMinutes : (int) $frame['total_eligible_minutes'],
                'leave_allocated_minutes' => $frame === null ? 0 : (int) $frame['leave_allocated_minutes'],
                'salary_allocated_minutes' => $frame === null ? 0 : (int) $frame['salary_allocated_minutes'],
                'remaining_unallocated_minutes' => $remainingLate,
                'allocation_status' => $frame['allocation_status'] ?? ($postedLateMinutes > 0 ? 'partially_posted' : 'unposted'),
                'ot'                  => $this->ghourmin($otMinutes),
                'ot_minutes'          => $otMinutes,
                'posted_ot_amount'    => round($postedOtAmount, 2),
                'posted_ot_count'     => $postedOtCount,
                'posted_ot_label'     => $postedOtAmount > 0 ? ('PHP ' . number_format($postedOtAmount, 2)) : 'Posted',
            ];
        }

        return response()->json([
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function monthlyList(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');

        if (!Schema::hasTable('schedspecial')) {
            return response()->json([
                'data' => [
                    'list' => [],
                ],
            ]);
        }

        $rows = SchedSpecial::query()
            ->from('schedspecial as ss')
            ->join('employee as e', 'e.dtrid', '=', 'ss.emid')
            ->select([
                'ss.id as schedule_id',
                'ss.emid as employee_id',
                'ss.initialized_from_weekly_at',
                'ss.is_active',
                'e.lname',
                'e.fname',
                'e.mname',
            ])
            ->where('ss.lmnth', $month)
            ->where('ss.lyr', $year)
            ->where('e.emrem', 1)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->distinct()
            ->get();

        $list = $rows->values()->map(function ($row, int $index) {
            return [
                'no'            => $index + 1,
                'schedule_id'   => (int) $row->schedule_id,
                'employee_id'   => (string) $row->employee_id,
                'employee_name' => trim(
                    ($row->lname ?? '') . ', ' .
                    ($row->fname ?? '') .
                    (!empty($row->mname) ? ' ' . $row->mname : '')
                ),
                'configured'    => $row->initialized_from_weekly_at !== null,
                'is_active'     => (bool) $row->is_active,
                'status'        => $row->initialized_from_weekly_at === null
                    ? 'Draft'
                    : ((bool) $row->is_active ? 'Active' : 'Weekly Fallback'),
            ];
        });

        return response()->json([
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function dtrAll(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrid = (string) $request->input('dtrid');

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $table = $this->resolveDtrTable();
        if (!$table) {
            return response()->json(['data' => ['list' => []]]);
        }

        $dateColumn = $this->firstExistingColumn($table, ['dtrdate', 'ddate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn($table, ['emid', 'emdtrid']);

        if (!$dateColumn || !$employeeColumn) {
            return response()->json(['data' => ['list' => []]]);
        }

        $rows = DB::table($table)
            ->where($employeeColumn, $dtrid)
            ->whereBetween($dateColumn, [$from, $to])
            ->orderBy($dateColumn)
            ->get([
                DB::raw($this->safeColumnSql($table, 'id') === 'id as id' ? 'id as dtr_record_id' : "'' as dtr_record_id"),
                DB::raw("{$dateColumn} as dtrdate"),
                DB::raw($this->safeColumnSql($table, 'amin')),
                DB::raw($this->safeColumnSql($table, 'amout')),
                DB::raw($this->safeColumnSql($table, 'pmin')),
                DB::raw($this->safeColumnSql($table, 'pmout')),
                DB::raw($this->safeColumnSql($table, 'otin')),
                DB::raw($this->safeColumnSql($table, 'otout')),
                DB::raw($this->safeColumnSql($table, 'olev')),
                DB::raw($this->safeColumnSql($table, 'cntprob')),
                DB::raw($this->safeColumnSql($table, 'otdtr')),
            ]);

        $evalOtMap = $this->loadEvalOtDetailMap($dtrid, $from, $to);
        $evalLateMap = $this->loadEvalLateDetailMap($dtrid, $from, $to);
        $approvedOtMap = $this->loadApprovedOtDetailMap($dtrid, $from, $to);
        $processedOtRows = $this->loadProcessedOtDetailRows($dtrid, $from, $to);
        $baseDates = $rows
            ->pluck('dtrdate')
            ->map(fn ($date) => $date ? date('Y-m-d', strtotime((string) $date)) : null)
            ->filter()
            ->unique()
            ->mapWithKeys(fn ($date) => [$date => true])
            ->all();

        $rows = $rows->flatMap(function ($row) use ($evalOtMap, $evalLateMap, $approvedOtMap, $processedOtRows) {
            $date = $row->dtrdate ? date('Y-m-d', strtotime((string) $row->dtrdate)) : '';
            $approvedOt = $approvedOtMap[$date] ?? null;
            $processedRows = $processedOtRows[$date] ?? [];
            $otMinutes = (int) ($evalOtMap[$date] ?? 0);

            $finalDtrOtMinutes = $this->finalDtrOtMinutes($row);
            if ($processedRows !== [] && $finalDtrOtMinutes !== null) {
                $otMinutes = $finalDtrOtMinutes;
            }

            if ($processedRows !== [] && $otMinutes <= 0 && $approvedOt) {
                $otMinutes = (int) ($approvedOt['minutes'] ?? 0);
            }

            if ($otMinutes > 0) {
                $row->otdtr = $this->ghourmin($otMinutes);
            }

            $row->_date_key = $date;
            $row->_seq = 0;
            $row->late_minutes = (int) ($evalLateMap[$date] ?? 0);

            if ($processedRows !== []) {
                $sortedOtRows = collect($processedRows)
                    ->sortBy(function ($pRow) {
                        return $this->normalizeNullableTime($pRow->otin ?? null)
                            ?: $this->normalizeNullableTime($pRow->otout ?? null)
                            ?: '99:99:99';
                    })
                    ->values();

                if (
                    $this->isBlankDtrTime($row->amin ?? null)
                    && $this->isBlankDtrTime($row->amout ?? null)
                    && $this->isBlankDtrTime($row->pmin ?? null)
                ) {
                    $row->pmout = '';
                }

                $firstOt = $sortedOtRows->first();
                if ($firstOt) {
                    if (! $this->isBlankDtrTime($firstOt->otin ?? null)) {
                        if ($this->isBlankDtrTime($row->otin ?? null)) {
                            $row->otin = $firstOt->otin;
                        }
                    }

                    if (! $this->isBlankDtrTime($firstOt->otout ?? null)) {
                        if ($this->isBlankDtrTime($row->otout ?? null)) {
                            $row->otout = $firstOt->otout;
                        }
                    }

                    if (empty($row->otdtr) && ! empty($firstOt->otdtr)) {
                        $row->otdtr = $firstOt->otdtr;
                    }
                }

                $subRows = $sortedOtRows->slice(1)->values()->map(function ($pRow, $index) use ($date) {
                    return (object) [
                        '_date_key' => $date,
                        '_seq' => $index + 1,
                        'dtrdate' => '',
                        'amin' => '',
                        'amout' => '',
                        'pmin' => '',
                        'pmout' => '',
                        'otin' => $pRow->otin ?? '',
                        'otout' => $pRow->otout ?? '',
                        'olev' => '',
                        'cntprob' => '',
                        'otdtr' => $pRow->otdtr ?? '',
                        'dtr_record_id' => '',
                        'late_minutes' => 0,
                    ];
                });

                return collect([$row])->merge($subRows);
            }

            if ($approvedOt) {
                if ($this->isBlankDtrTime($row->otin ?? null)) {
                    $row->otin = $approvedOt['in'] ?? '';
                }

                if ($this->isBlankDtrTime($row->otout ?? null)) {
                    $row->otout = $approvedOt['out'] ?? '';
                }
            }

            return collect([$row]);
        });

        foreach ($processedOtRows as $date => $processedRowsForDate) {
            if (! isset($baseDates[$date])) {
                $sortedOtRows = collect($processedRowsForDate)
                    ->sortBy(function ($pRow) {
                        return $this->normalizeNullableTime($pRow->otin ?? null)
                            ?: $this->normalizeNullableTime($pRow->otout ?? null)
                            ?: '99:99:99';
                    })
                    ->values();

                if ($sortedOtRows->isNotEmpty()) {
                    $first = $sortedOtRows->first();
                    $mainRow = (object) [
                        '_date_key' => $date,
                        '_seq' => 0,
                        'dtrdate' => $date,
                        'amin' => '',
                        'amout' => '',
                        'pmin' => '',
                        'pmout' => '',
                        'otin' => $first->otin ?? '',
                        'otout' => $first->otout ?? '',
                        'olev' => '',
                        'cntprob' => '',
                        'otdtr' => $first->otdtr ?? '',
                        'dtr_record_id' => '',
                        'late_minutes' => 0,
                    ];

                    $subRows = $sortedOtRows->slice(1)->values()->map(function ($pRow, $index) use ($date) {
                        return (object) [
                            '_date_key' => $date,
                            '_seq' => $index + 1,
                            'dtrdate' => '',
                            'amin' => '',
                            'amout' => '',
                            'pmin' => '',
                            'pmout' => '',
                            'otin' => $pRow->otin ?? '',
                            'otout' => $pRow->otout ?? '',
                            'olev' => '',
                            'cntprob' => '',
                            'otdtr' => $pRow->otdtr ?? '',
                            'dtr_record_id' => '',
                            'late_minutes' => 0,
                        ];
                    });

                    $rows = $rows->merge(collect([$mainRow])->merge($subRows));
                }
            }
        }

        // Keep the detail grid aligned with the selected base period. A date
        // with no final DTR row should still be visible as a blank/missing DTR
        // row instead of disappearing from the detail list. Dates that already
        // have processed OT rows are excluded because those rows are added above.
        $detailStart = new \DateTime($from);
        $detailEnd = new \DateTime($to);
        for ($dateCursor = clone $detailStart; $dateCursor <= $detailEnd; $dateCursor->modify('+1 day')) {
            $date = $dateCursor->format('Y-m-d');
            if (isset($baseDates[$date]) || ! empty($processedOtRows[$date])) {
                continue;
            }

            $rows->push((object) [
                '_date_key' => $date,
                '_seq' => 0,
                'dtrdate' => $date,
                'amin' => '',
                'amout' => '',
                'pmin' => '',
                'pmout' => '',
                'otin' => '',
                'otout' => '',
                'olev' => '',
                'cntprob' => '',
                'otdtr' => '',
                'dtr_record_id' => '',
                'late_minutes' => 0,
                'is_missing_dtr' => true,
            ]);
        }

        $rows = $rows
            ->sortBy(function ($row) {
                $dateKey = $row->_date_key ?? ($row->dtrdate ? date('Y-m-d', strtotime((string) $row->dtrdate)) : '9999-12-31');
                $seqKey = sprintf('%05d', $row->_seq ?? 0);
                $timeKey = $this->firstDetailSortTime($row);

                return sprintf('%s_%s_%s', $dateKey, $seqKey, $timeKey);
            })
            ->values();

        // The evaluated-detail grid is an audit view of the selected source
        // frame. Its allocation state comes from the canonical minute ledger;
        // it must not infer postability from the presence of a DTR row or
        // expose a second per-date posting workflow.
        $allocationBySource = [];
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if ($employee !== null && $this->minuteAllocations->isAvailable()) {
            $allocationFrame = $this->minuteAllocations->frame($employee, $from, $to);
            foreach ($allocationFrame['sources'] as $source) {
                $allocationBySource[(int) $source['dtr_record_id']] = $source;
            }
        }

        $rows = $rows->map(function ($row) use ($allocationBySource) {
            $sourceId = (int) ($row->dtr_record_id ?? 0);
            $source = $sourceId > 0 ? ($allocationBySource[$sourceId] ?? null) : null;
            $lateMinutes = (int) ($row->late_minutes ?? 0);

            if ($source !== null) {
                $postedMinutes = (int) $source['leave_allocated_minutes'] + (int) $source['salary_allocated_minutes'];
                $row->allocation_status = $source['remaining_unallocated_minutes'] <= 0
                    ? ($postedMinutes > 0 ? 'fully_allocated' : 'unposted')
                    : ($postedMinutes > 0 ? 'partially_posted' : 'unposted');
                $row->leave_allocated_minutes = (int) $source['leave_allocated_minutes'];
                $row->salary_allocated_minutes = (int) $source['salary_allocated_minutes'];
                $row->remaining_unallocated_minutes = (int) $source['remaining_unallocated_minutes'];
                $row->leave_allocation_breakdown = $source['leave_allocation_breakdown'] ?? [];
                $row->salary_allocation_breakdown = $source['salary_allocation_breakdown'] ?? [];
            } else {
                $row->allocation_status = ! empty($row->is_missing_dtr)
                    ? 'missing_dtr'
                    : ($lateMinutes > 0 ? 'unposted' : 'no_late');
                $row->leave_allocated_minutes = 0;
                $row->salary_allocated_minutes = 0;
                $row->remaining_unallocated_minutes = max(0, $lateMinutes);
                $row->leave_allocation_breakdown = [];
                $row->salary_allocation_breakdown = [];
            }

            return $row;
        });

        return response()->json([
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    /**
     * Return the exact DTR incidents behind a period aggregate.  Leave Credit
     * posting must select one of these incidents instead of inferring a date
     * from the period start.
     */
    public function sourceOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'string', 'in:1,2,3,15,30,1530'],
        ]);

        [$from, $to] = $this->resolveRange(
            (int) $validated['month'],
            (int) $validated['year'],
            (string) $validated['cutoff'],
            $request->input('base_from'),
            $request->input('base_to')
        );

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (! $employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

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
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrid = (string) $request->input('dtrid');
        $dtrRecordId = $request->filled('dtr_record_id') ? (int) $request->input('dtr_record_id') : null;

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json([
                'message' => 'Employee not found.',
            ], 404);
        }

        $source = $dtrRecordId === null
            ? null
            : $this->leaveCreditSources->resolve($employee, $dtrRecordId);
        if ($dtrRecordId !== null && $source === null) {
            return response()->json(['message' => 'The selected DTR source incident could not be found.'], 404);
        }

        $aggregate = $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->frame($employee, $from, $to)
            : [
                'base_from' => $from,
                'base_to' => $to,
                'sources' => [],
                'source_count' => 0,
                'total_eligible_minutes' => 0,
                'leave_allocated_minutes' => 0,
                'salary_allocated_minutes' => 0,
                'remaining_unallocated_minutes' => 0,
            ];
        $remainingLate = $source !== null
            ? (int) $source['late_minutes']
            : (int) $aggregate['remaining_unallocated_minutes'];
        $rates = $this->resolveEmployeeRates((int) $employee->id);
        $split = $this->splitMinutes($remainingLate);

        $dayEq = (float) $split['days'];
        $hourEq = round($split['hours'] * 0.125, 3);
        $minuteEq = round($split['minutes'] * (0.125 / 60), 4);

        [$totalRem, $slRem, $vlRem] = $this->resolveLegacyLeaveBalancesForDtrRecord((string) $employee->dtrid, (int) $employee->id, $year, $month);
        $leaveCredit = $this->leaveCreditBalances->calculate($employee, $year, $to);
        $isSilAware = (bool) ($leaveCredit['is_sil_aware'] ?? false);
        $sourceDate = $source['source_date'] ?? null;
        $leaveSourceMinutes = $source === null ? 0 : (int) $source['late_minutes'];
        $scheduledWorkdayMinutes = $source === null
            ? null
            : $this->leaveCreditConversions->scheduledWorkdayMinutes($employee, (string) $sourceDate);
        $previewLeaveUnits = $scheduledWorkdayMinutes === null
            ? 0.0
            : $this->leaveCreditBalances->fromUnits($this->leaveCreditConversions->minutesToUnits(max(0, $leaveSourceMinutes), $scheduledWorkdayMinutes));
        $dtrEligibleBuckets = $this->leaveCreditConversions->eligibleBuckets($leaveCredit);
        $dtrAvailableTotal = $this->leaveCreditConversions->eligibleAvailableTotal($leaveCredit);
        $previewMinutes = $request->filled('preview_minutes')
            ? max(0, (int) $request->input('preview_minutes'))
            : max(0, (int) $aggregate['remaining_unallocated_minutes']);
        $previewYear = is_numeric($request->input('post_year'))
            ? (int) $request->input('post_year')
            : $year;
        $leaveCreditPreview = $this->minuteAllocations->isAvailable()
            ? $this->minuteAllocations->previewLeave(
                employee: $employee,
                from: $from,
                to: $to,
                minutes: $previewMinutes,
                bucket: null,
                creditYear: $previewYear,
            )
            : null;

        $halfDays = round($split['days'] / 2, 3);
        $halfHours = round(($split['hours'] / 2) / 10, 3);
        $halfMinutes = round((($split['minutes'] / 2) / 10) / 100, 3);
        $halfTotal = round($halfDays + $halfHours + $halfMinutes, 3);

        return response()->json([
            'data' => [
                'employee_name' => $this->employeeName($employee),
                'salary' => [
                    'days' => [
                        'late' => $split['days'],
                        'equivalent' => $dayEq,
                        'post' => $split['days'],
                        'rate' => $rates['daily'],
                        'total' => round($split['days'] * $rates['daily'], 2),
                    ],
                    'hours' => [
                        'late' => $split['hours'],
                        'equivalent' => $hourEq,
                        'post' => $split['hours'],
                        'rate' => $rates['hourly'],
                        'total' => round($split['hours'] * $rates['hourly'], 2),
                    ],
                    'minutes' => [
                        'late' => $split['minutes'],
                        'equivalent' => $minuteEq,
                        'post' => $split['minutes'],
                        'rate' => $rates['minute'],
                        'total' => round($split['minutes'] * $rates['minute'], 2),
                    ],
                    'grand_total' => round(
                        ($split['days'] * $rates['daily']) +
                        ($split['hours'] * $rates['hourly']) +
                        ($split['minutes'] * $rates['minute']),
                        2
                    ),
                ],
                'leave' => [
                    'sl_remaining' => $slRem,
                    'vl_remaining' => $vlRem,
                    'total_remaining' => $totalRem,
                    'days' => [
                        'late' => $split['days'],
                        'equivalent' => $dayEq,
                        'sl_post' => $halfDays,
                        'vl_post' => $halfDays,
                    ],
                    'hours' => [
                        'late' => $split['hours'],
                        'equivalent' => $hourEq,
                        'sl_post' => $halfHours,
                        'vl_post' => $halfHours,
                    ],
                    'minutes' => [
                        'late' => $split['minutes'],
                        'equivalent' => $minuteEq,
                        'sl_post' => $halfMinutes,
                        'vl_post' => $halfMinutes,
                    ],
                    'sl_total' => $halfTotal,
                    'vl_total' => $halfTotal,
                ],
                'leave_credit' => [
                    'configured' => (bool) ($leaveCredit['configured'] ?? false),
                    'domain_version' => $leaveCredit['domain_version'] ?? null,
                    'is_sil_aware' => $isSilAware,
                    'remaining_vl' => $leaveCredit['display_remaining_vl'] ?? 0,
                    'remaining_sl' => $leaveCredit['display_remaining_sl'] ?? 0,
                    'remaining_sil' => $leaveCredit['display_remaining_sil'] ?? 0,
                    'remaining_total' => round(
                        (float) ($leaveCredit['display_remaining_vl'] ?? 0)
                        + (float) ($leaveCredit['display_remaining_sl'] ?? 0)
                        + ($isSilAware ? (float) ($leaveCredit['display_remaining_sil'] ?? 0) : 0),
                        3
                    ),
                    'available_vl' => $leaveCredit['display_available_vl'] ?? 0,
                    'available_sl' => $leaveCredit['display_available_sl'] ?? 0,
                    'available_sil' => $leaveCredit['display_available_sil'] ?? 0,
                    'available_total' => $dtrAvailableTotal,
                    'dtr_available_total' => $dtrAvailableTotal,
                    'dtr_leave_credit_conversion_configured' => Schema::hasColumn('leave_credit_year_snapshots', 'dtr_leave_credit_conversion_enabled'),
                    'dtr_leave_credit_conversion_enabled' => (bool) ($leaveCredit['dtr_leave_credit_conversion_enabled'] ?? false),
                    'dtr_leave_credit_conversion_bucket' => $leaveCredit['dtr_leave_credit_conversion_bucket'] ?? null,
                    'dtr_leave_credit_conversion_eligible_buckets' => $dtrEligibleBuckets,
                    'source_record_id' => $source['dtr_record_id'] ?? null,
                    'source_required' => $source === null,
                    'source_date' => $sourceDate,
                    'source_late_minutes' => $leaveSourceMinutes,
                    'scheduled_workday_minutes' => $scheduledWorkdayMinutes,
                    'preview_leave_units' => $previewLeaveUnits,
                    'base_date_from' => $from,
                    'base_date_to' => $to,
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

    public function latePostSalary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'month' => ['required'],
            'year' => ['required'],
            'cutoff' => ['required', 'in:1,2,3'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required', 'in:1,2,3,4,5,6,7,8'],
            'allocation_mode' => ['nullable', 'string', 'in:aggregate,legacy'],
            'posting_token' => ['nullable', 'string', 'max:128'],
            'deduction_id' => ['nullable', 'integer', 'exists:deduction,id'],
            'post_days' => ['nullable', 'numeric', 'min:0'],
            'post_hours' => ['nullable', 'numeric', 'min:0'],
            'post_minutes' => ['nullable', 'numeric', 'min:0'],
            'salary_day' => ['nullable', 'numeric', 'min:0'],
            'salary_hour' => ['nullable', 'numeric', 'min:0'],
            'salary_minute' => ['nullable', 'numeric', 'min:0'],
            'base_from' => ['required'],
            'base_to' => ['required'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        if (($validated['allocation_mode'] ?? '') === 'aggregate'
            && $this->minuteAllocations->isAvailable()) {
            return $this->postAggregateSalary($validated, $employee);
        }

        $day = (float) ($validated['post_days'] ?? 0);
        $hours = (float) ($validated['post_hours'] ?? 0);
        $minutesOnly = (float) ($validated['post_minutes'] ?? 0);

        $totalMinutes = (int) round(($day * 480) + ($hours * 60) + $minutesOnly);

        if ($totalMinutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Post value is invalid.',
            ], 422);
        }

        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $sourceCutoff = (string) $validated['cutoff'];
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $postCutoff = (string) $validated['post_cutoff'];
        $basefrom = $validated['base_from'];
        $baseto = $validated['base_to'];
        $deduction = !empty($validated['deduction_id'])
            ? DeductionModel::query()->select('id', 'code', 'name')->find((int) $validated['deduction_id'])
            : null;

        $defaultRates = $this->resolveEmployeeRates((int) $employee->id);
        $salDay = (float) ($validated['salary_day'] ?? $defaultRates['daily']);
        $salHour = (float) ($validated['salary_hour'] ?? $defaultRates['hourly']);
        $salMinute = (float) ($validated['salary_minute'] ?? $defaultRates['minute']);
        $payeeAmount = round(($day * $salDay) + ($hours * $salHour) + ($minutesOnly * $salMinute), 2);

        try {
            DB::transaction(function () use (
            $employee,
            $validated,
            $day,
            $hours,
            $minutesOnly,
            $totalMinutes,
            $salDay,
            $salHour,
            $salMinute,
            $payeeAmount,
            $sourceMonth,
            $sourceYear,
            $sourceCutoff,
            $postMonth,
            $postYear,
            $postCutoff,
            $basefrom,
            $baseto,
        ) {
            EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            $this->leaveCreditConversions->clearLeaveCreditPostingForSalary(
                dtrid: (string) $employee->dtrid,
                month: $sourceMonth,
                year: $sourceYear,
                type: $sourceCutoff,
                baseFrom: (string) $basefrom,
                baseTo: (string) $baseto,
            );

            DB::table('emlatededuc')->updateOrInsert(
                [
                    'emdtrid' => (string) $employee->dtrid,
                    'paymon' => $sourceMonth,
                    'payyr' => $sourceYear,
                    'paytype' => $sourceCutoff,
                ],
                [
                    'emid' => (int) $employee->id,
                    'nolate' => $totalMinutes,
                    'crday' => $day,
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
                    'deducid' => !empty($validated['deduction_id']) ? (int) $validated['deduction_id'] : 0,
                    'postad' => 0,
                    'basedatefr' => $basefrom,
                    'basedateto' => $baseto,
                ]
            );

            LateRecordPost::query()->updateOrCreate(
                [
                    'emid' => (string) $employee->dtrid,
                    'recmon' => $sourceMonth,
                    'recyr' => $sourceYear,
                    'rtype' => $sourceCutoff,
                    'crtype' => 1,
                    'basedatefr' => $basefrom,
                    'basedateto' => $baseto,
                ],
                [
                    'nolate' => $totalMinutes,
                    'nod' => $day,
                    'nohr' => $hours,
                    'nomin' => $minutesOnly,
                    'postdate' => now()->toDateString(),
                    'postad' => 0,
                    'postype' => 1,
                ]
            );
            });
        } catch (\RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $this->logActivity(
            'create',
            sprintf(
                'Posted late record to salary: employee=%s, source_period=%s, post_period=%s, base_date_from=%s, base_date_to=%s, late_minutes=%d, post_days=%s, post_hours=%s, post_minutes=%s, deduction=%s, salary_day=%s, salary_hour=%s, salary_minute=%s, payee_amount=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatPeriodLabel($sourceMonth, $sourceYear, $sourceCutoff),
                $this->formatPeriodLabel($postMonth, $postYear, $postCutoff),
                $this->formatAuditValue($basefrom),
                $this->formatAuditValue($baseto),
                $totalMinutes,
                $this->formatDecimal($day, 3),
                $this->formatDecimal($hours, 3),
                $this->formatDecimal($minutesOnly, 3),
                $this->formatDeductionReference(!empty($validated['deduction_id']) ? (int) $validated['deduction_id'] : null, $deduction),
                $this->formatDecimal($salDay),
                $this->formatDecimal($salHour),
                $this->formatDecimal($salMinute),
                $this->formatDecimal($payeeAmount)
            ),
            (int) $employee->id
        );

        return response()->json([
            'status' => true,
            'message' => 'Late salary posted successfully.',
        ]);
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

        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $sourceCutoff = (string) $validated['cutoff'];
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $postCutoff = (string) $validated['post_cutoff'];
        $baseFrom = (string) $validated['base_from'];
        $baseTo = (string) $validated['base_to'];
        $rates = $this->resolveEmployeeRates((int) $employee->id);
        $salDay = (float) ($validated['salary_day'] ?? $rates['daily']);
        $salHour = (float) ($validated['salary_hour'] ?? $rates['hourly']);
        $salMinute = (float) ($validated['salary_minute'] ?? $rates['minute']);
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
                            'deducid' => ! empty($validated['deduction_id']) ? (int) $validated['deduction_id'] : 0,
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

    public function bulkLatePostForm(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrIds = $this->requestDtrIds($request);

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        if ($dtrIds === []) {
            return response()->json(['data' => [
                'rows' => [],
                'grand_total' => 0,
                'grand_total_text' => '0.00',
            ]]);
        }

        $employees = EmployeeModel::query()
            ->whereIn('dtrid', $dtrIds)
            ->get()
            ->keyBy(fn ($employee) => (string) $employee->dtrid);

        $rows = [];
        $grandTotal = 0.0;
        $i = 1;

        foreach ($dtrIds as $dtrid) {
            $employee = $employees[$dtrid] ?? null;
            if (! $employee) {
                continue;
            }

            $remainingLate = $this->getRemainingLateMinutesForPeriod($dtrid, $month, $year, $cutoff, $from, $to);
            if ($remainingLate <= 0) {
                continue;
            }

            $split = $this->splitMinutes($remainingLate);
            $rates = $this->resolveEmployeeRates((int) $employee->id);
            $total = round(
                ($split['days'] * $rates['daily']) +
                ($split['hours'] * $rates['hourly']) +
                ($split['minutes'] * $rates['minute']),
                2
            );
            $grandTotal += $total;

            $rows[] = [
                'no' => $i++,
                'dtrid' => $dtrid,
                'employee_name' => $this->employeeName($employee),
                'late' => $this->gdayhrmin($remainingLate),
                'days' => $split['days'],
                'hours' => $split['hours'],
                'minutes' => $split['minutes'],
                'salary_day' => $rates['daily'],
                'salary_hour' => $rates['hourly'],
                'salary_minute' => $rates['minute'],
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return response()->json([
            'data' => [
                'rows' => $rows,
                'grand_total' => round($grandTotal, 2),
                'grand_total_text' => number_format($grandTotal, 2),
            ],
        ]);
    }

    public function bulkLatePostSalary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrids' => ['required', 'string'],
            'month' => ['required'],
            'year' => ['required'],
            'cutoff' => ['required', 'in:1,2,3'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required', 'in:1,2,3,4,5,6,7,8'],
            'deduction_id' => ['nullable', 'integer', 'exists:deduction,id'],
            'base_from' => ['required'],
            'base_to' => ['required'],
        ]);

        $dtrIds = $this->requestDtrIds($request);
        if ($dtrIds === []) {
            return response()->json(['status' => false, 'message' => 'No employees selected.'], 422);
        }

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $cutoff = (string) $validated['cutoff'];
        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $validated['base_from'], $validated['base_to']);
        $sourceMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $year;
        $sourceCutoff = $cutoff;
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $postCutoff = (string) $validated['post_cutoff'];
        $basefrom = $validated['base_from'];
        $baseto = $validated['base_to'];
        $deductionId = ! empty($validated['deduction_id']) ? (int) $validated['deduction_id'] : 0;

        $employees = EmployeeModel::query()
            ->whereIn('dtrid', $dtrIds)
            ->get()
            ->keyBy(fn ($employee) => (string) $employee->dtrid);

        $posted = 0;
        $totalAmount = 0.0;

        DB::transaction(function () use (
            $dtrIds,
            $employees,
            $month,
            $year,
            $cutoff,
            $from,
            $to,
            $sourceMonth,
            $sourceYear,
            $sourceCutoff,
            $postMonth,
            $postYear,
            $postCutoff,
            $basefrom,
            $baseto,
            $deductionId,
            &$posted,
            &$totalAmount
        ) {
            foreach ($dtrIds as $dtrid) {
                $employee = $employees[$dtrid] ?? null;
                if (! $employee) {
                    continue;
                }

                $remainingLate = $this->getRemainingLateMinutesForPeriod($dtrid, $month, $year, $cutoff, $from, $to);
                if ($remainingLate <= 0) {
                    continue;
                }

                EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
                $this->leaveCreditConversions->clearLeaveCreditPostingForSalary(
                    dtrid: (string) $employee->dtrid,
                    month: $sourceMonth,
                    year: $sourceYear,
                    type: $sourceCutoff,
                    baseFrom: $basefrom,
                    baseTo: $baseto,
                );

                $split = $this->splitMinutes($remainingLate);
                $rates = $this->resolveEmployeeRates((int) $employee->id);
                $payeeAmount = round(
                    ($split['days'] * $rates['daily']) +
                    ($split['hours'] * $rates['hourly']) +
                    ($split['minutes'] * $rates['minute']),
                    2
                );

                DB::table('emlatededuc')->updateOrInsert(
                    [
                        'emdtrid' => (string) $employee->dtrid,
                        'paymon' => $sourceMonth,
                        'payyr' => $sourceYear,
                        'paytype' => $sourceCutoff,
                    ],
                    [
                        'emid' => (int) $employee->id,
                        'nolate' => $remainingLate,
                        'crday' => $split['days'],
                        'crhr' => $split['hours'],
                        'crmn' => $split['minutes'],
                        'crsalday' => $rates['daily'],
                        'crsalhr' => $rates['hourly'],
                        'crsalmn' => $rates['minute'],
                        'paymonpost' => $postMonth,
                        'payyrpost' => $postYear,
                        'paytypepost' => $postCutoff,
                        'payeeamt' => $payeeAmount,
                        'payroll' => 0,
                        'deducid' => $deductionId,
                        'postad' => 0,
                        'basedatefr' => $basefrom,
                        'basedateto' => $baseto,
                    ]
                );

                LateRecordPost::query()->updateOrCreate(
                    [
                        'emid' => (string) $employee->dtrid,
                        'recmon' => $sourceMonth,
                        'recyr' => $sourceYear,
                        'rtype' => $sourceCutoff,
                        'crtype' => 1,
                        'basedatefr' => $basefrom,
                        'basedateto' => $baseto,
                    ],
                    [
                        'nolate' => $remainingLate,
                        'nod' => $split['days'],
                        'nohr' => $split['hours'],
                        'nomin' => $split['minutes'],
                        'postdate' => now()->toDateString(),
                        'postad' => 0,
                        'postype' => 1,
                    ]
                );

                $posted++;
                $totalAmount += $payeeAmount;
            }
        });

        return response()->json([
            'status' => true,
            'message' => "Bulk late salary posted successfully. {$posted} employee(s) posted.",
            'posted' => $posted,
            'total_amount' => round($totalAmount, 2),
        ]);
    }

    public function latePostLeave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'month' => ['required'],
            'year' => ['required'],
            'cutoff' => ['required', 'in:1,2,3'],
            'post_date' => ['nullable', 'date'],
            'sl_days' => ['nullable', 'numeric', 'min:0'],
            'sl_hours' => ['nullable', 'numeric', 'min:0'],
            'sl_minutes' => ['nullable', 'numeric', 'min:0'],
            'vl_days' => ['nullable', 'numeric', 'min:0'],
            'vl_hours' => ['nullable', 'numeric', 'min:0'],
            'vl_minutes' => ['nullable', 'numeric', 'min:0'],
            'posting_mode' => ['nullable', 'string', 'in:legacy,leave_credit'],
            'allocation_mode' => ['nullable', 'string', 'in:aggregate,incident'],
            'posting_token' => ['nullable', 'string', 'max:128'],
            'bucket' => ['nullable', 'string', 'in:vl,sl,sil'],
            // Compatibility input only. Authoritative minutes come from the
            // server-side DTR source/range, never from the browser.
            'leave_credit_minutes' => ['nullable', 'integer', 'min:0'],
            'source_date' => ['nullable', 'date'],
            'post_month' => ['nullable', 'integer', 'between:1,12'],
            'post_year' => ['nullable', 'integer', 'between:2000,2100'],
            'post_cutoff' => ['nullable', 'string', 'in:1,2,3,4,5,6,7,8,15,30,1530'],
            'base_from' => ['required', 'date'],
            'base_to' => ['required', 'date', 'after_or_equal:base_from'],
            'dtr_record_id' => ['nullable', 'integer'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        if (($validated['allocation_mode'] ?? '') === 'aggregate'
            && ($validated['posting_mode'] ?? '') === 'leave_credit') {
            return $this->postAggregateLeaveCredit($validated, $employee);
        }

        if (($validated['posting_mode'] ?? 'legacy') === 'leave_credit') {
            return $this->postLeaveCreditMode($validated, $employee);
        }

        $slDays = (float) ($validated['sl_days'] ?? 0);
        $slHoursEq = (float) ($validated['sl_hours'] ?? 0);
        $slMinutesEq = (float) ($validated['sl_minutes'] ?? 0);
        $vlDays = (float) ($validated['vl_days'] ?? 0);
        $vlHoursEq = (float) ($validated['vl_hours'] ?? 0);
        $vlMinutesEq = (float) ($validated['vl_minutes'] ?? 0);

        $slTotal = round($slDays + $slHoursEq + $slMinutesEq, 3);
        $vlTotal = round($vlDays + $vlHoursEq + $vlMinutesEq, 3);

        if ($slTotal <= 0 && $vlTotal <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Post value is invalid.',
            ], 422);
        }

        [$totalRem, $slRem, $vlRem] = $this->resolveLegacyLeaveBalancesForDtrRecord((string) $employee->dtrid, (int) $employee->id, (int) $validated['year'], (int) $validated['month']);
        unset($totalRem);

        if ($slTotal > $slRem) {
            return response()->json([
                'status' => false,
                'message' => 'Please post sick leave not more than the remaining sick leave.',
            ], 422);
        }

        if ($vlTotal > $vlRem) {
            return response()->json([
                'status' => false,
                'message' => 'Please post vacation leave not more than the remaining vacation leave.',
            ], 422);
        }

        $totalMinutes = (int) round((($slTotal + $vlTotal) * 480));

        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $sourceCutoff = (string) $validated['cutoff'];
        $basefrom = $validated['base_from'];
        $baseto = $validated['base_to'];

        DB::transaction(function () use (
            $employee,
            $validated,
            $slTotal,
            $vlTotal,
            $totalMinutes,
            $sourceMonth,
            $sourceYear,
            $sourceCutoff,
            $basefrom,
            $baseto
        ) {
            $post = LateRecordPost::query()->firstOrNew([
                'emid' => (string) $employee->dtrid,
                'recmon' => $sourceMonth,
                'recyr' => $sourceYear,
                'rtype' => $sourceCutoff,
                'crtype' => 2,
                'basedatefr' => $basefrom,
                'basedateto' => $baseto,
            ]);

            $post->fill([
                'nolate' => $totalMinutes,
                'nod' => 0,
                'nohr' => 0,
                'nomin' => $totalMinutes,
                'postdate' => $validated['post_date'],
                'postad' => 0,
                'postype' => 2,
            ]);
            $post->save();

            LeaveCreditRecord::query()->updateOrCreate(
                [
                    'emdtrid' => (string) $employee->dtrid,
                    'recid' => (int) $post->id,
                    'typerec' => 5,
                ],
                [
                    'sickrec' => $slTotal,
                    'vacrec' => $vlTotal,
                    'yrlv' => (int) $sourceYear,
                    'postad' => 0,
                ]
            );
        });

        $this->logActivity(
            'create',
            sprintf(
                'Posted late record to leave credit: employee=%s, source_period=%s, post_date=%s, sick_leave_posted=%s, vacation_leave_posted=%s, sick_leave_remaining_before=%s, vacation_leave_remaining_before=%s, total_minutes=%d.',
                $this->formatEmployeeReference($employee),
                $this->formatPeriodLabel($sourceMonth, $sourceYear, $sourceCutoff),
                $this->formatAuditValue($validated['post_date']),
                $this->formatDecimal($slTotal, 3),
                $this->formatDecimal($vlTotal, 3),
                $this->formatDecimal($slRem, 3),
                $this->formatDecimal($vlRem, 3),
                $totalMinutes
            ),
            (int) $employee->id
        );

        return response()->json([
            'status' => true,
            'message' => 'Late leave credit posted successfully.',
        ]);
    }

    /**
     * Store the explicit DTR Leave Credit mode in the normalized immutable
     * ledger. The legacy typerec=5 path above remains unchanged.
     */
    private function postAggregateLeaveCredit(array $validated, EmployeeModel $employee): JsonResponse
    {
        $minutes = (int) ($validated['leave_credit_minutes'] ?? 0);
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

        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $sourceCutoff = (string) $validated['cutoff'];
        $baseFrom = (string) $validated['base_from'];
        $baseTo = (string) $validated['base_to'];
        $dtrid = (string) $validated['dtrid'];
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
        $postDate = $sourceDate;
        $lateMinutes = (int) $source['late_minutes'];
        if ($lateMinutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'The selected DTR source incident has no authoritative late or undertime minutes.',
            ], 422);
        }
        $creditMonth = (int) ($validated['post_month'] ?? $validated['month']);
        $creditYear = (int) ($validated['post_year'] ?? $validated['year']);
        $creditCutoff = (string) ($validated['post_cutoff'] ?? $validated['cutoff']);
        $actorId = auth()->id() === null ? null : (int) auth()->id();

        try {
            $result = DB::transaction(function () use (
                $employee,
                $validated,
                $dtrid,
                $sourceMonth,
                $sourceYear,
                $sourceCutoff,
                $baseFrom,
                $baseTo,
                $sourceDate,
                $dtrRecordId,
                $postDate,
                $bucket,
                $creditMonth,
                $creditYear,
                $creditCutoff,
                $actorId
            ): array {
                EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
                $lockedSourceIncident = $this->leaveCreditSources->resolve($employee, $dtrRecordId, true);
                if ($lockedSourceIncident === null || (int) $lockedSourceIncident['late_minutes'] <= 0) {
                    throw new \RuntimeException('The selected DTR source incident is no longer available for Leave Credit posting.');
                }
                $sourceDate = (string) $lockedSourceIncident['source_date'];
                $lateMinutes = (int) $lockedSourceIncident['late_minutes'];
                $this->leaveCreditConversions->clearSalaryPostingForLeaveCredit(
                    dtrid: $dtrid,
                    month: $sourceMonth,
                    year: $sourceYear,
                    type: $sourceCutoff,
                    baseFrom: $baseFrom,
                    baseTo: $baseTo,
                );

                $post = LateRecordPost::query()
                    ->where('emid', $dtrid)
                    ->where('recmon', $sourceMonth)
                    ->where('recyr', $sourceYear)
                    ->where('rtype', $sourceCutoff)
                    ->where('crtype', 2)
                    ->where('basedatefr', $sourceDate)
                    ->where('basedateto', $sourceDate)
                    ->lockForUpdate()
                    ->first();

                if ($post === null) {
                    $post = new LateRecordPost();
                } elseif ((int) $post->nolate > 0) {
                    // Reposts use the locked existing source value rather
                    // than a request value or a zero remaining calculation.
                    $lateMinutes = (int) $post->nolate;
                }

                if ($lateMinutes <= 0) {
                    throw new \RuntimeException('No unposted authoritative late or undertime minutes are available for Leave Credit posting.');
                }

                $post->fill([
                    'emid' => $dtrid,
                    'nolate' => $lateMinutes,
                    'nod' => 0,
                    'nohr' => 0,
                    'nomin' => $lateMinutes,
                    'recmon' => $sourceMonth,
                    'recyr' => $sourceYear,
                    'rtype' => $sourceCutoff,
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
                    throw new \RuntimeException(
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
        } catch (\RuntimeException $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $this->logActivity(
            'create',
            sprintf(
                'Posted DTR late record to Leave Credit: employee=%s, source_period=%s, source_date=%s, bucket=%s, late_minutes=%d, leave_units=%s, scheduled_workday_minutes=%s.',
                $this->formatEmployeeReference($employee),
                $sourceYear . '-' . $sourceMonth . '-' . $sourceCutoff,
                $sourceDate,
                strtoupper($bucket),
                $lateMinutes,
                number_format((float) ($result['leave_units'] ?? 0), 3, '.', ''),
                (string) ($result['scheduled_workday_minutes'] ?? '')
            ),
            (int) $employee->id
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

    public function otPostForm(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrid = (string) $request->input('dtrid');

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json([
                'message' => 'Employee not found.',
            ], 404);
        }

        $hourlyRate = $this->resolveEmployeeRates((int) $employee->id)['hourly'];
        $rows = $this->buildOtPostingRows($dtrid, $from, $to, $hourlyRate);
        $postingRows = $rows['rows'] ?? [];

        if (Schema::hasTable('emotadd') && Schema::hasColumn('emotadd', 'ot_row_key')) {
            $postedKeys = DB::table('emotadd')
                ->where('emdtrid', $dtrid)
                ->where('monot', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('yrot', (string) $year)
                ->where('typeot', $cutoff)
                ->whereNotNull('ot_row_key')
                ->pluck('ot_row_key')
                ->map(fn ($key) => (string) $key)
                ->all();

            $postedKeyMap = array_fill_keys($postedKeys, true);
            $postingRows = array_map(function (array $row) use ($postedKeyMap): array {
                $row['posted'] = isset($postedKeyMap[(string) ($row['row_key'] ?? '')]);
                $row['selected'] = ! $row['posted'];
                return $row;
            }, $postingRows);
            $rows['rows'] = $postingRows;
        }

        return response()->json([
            'data' => [
                'employee_name' => $this->employeeName($employee),
                'rows' => $rows['rows'],
                'grand_total' => $rows['grand_total'],
                'grand_total_text' => number_format($rows['grand_total'], 2),
                'default_benefit_id' => $rows['default_benefit_id'] ?? null,
                'undertime_grace_minutes' => max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0))),
                'base_from' => $from,
                'base_to' => $to,
            ],
        ]);
    }

    public function otPostSave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'month' => ['required'],
            'year' => ['required'],
            'cutoff' => ['required', 'in:1,2,3'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required', 'in:1,2,3,4,5,6,7,8'],
            'base_from' => ['required', 'date'],
            'base_to' => ['required', 'date', 'after_or_equal:base_from'],
            'normalize_ot_grace' => ['nullable', 'boolean'],
            'rows' => ['required', 'string'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $rows = json_decode((string) $validated['rows'], true);
        if (!is_array($rows) || count($rows) === 0) {
            return response()->json([
                'status' => false,
                'message' => 'No OT rows to post.',
            ], 422);
        }

        $rows = collect($rows)
            ->filter(fn ($row) => ($row['selected'] ?? true) !== false)
            ->values()
            ->all();
        $normalizeOtGrace = (bool) ($validated['normalize_ot_grace'] ?? false);
        $undertimeGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0)));

        $selectedRowKeys = collect($rows)
            ->pluck('row_key')
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->values()
            ->all();
        if (Schema::hasColumn('emotadd', 'ot_row_key') && $selectedRowKeys !== []) {
            $postedRowQuery = DB::table('emotadd')
                ->whereIn('ot_row_key', $selectedRowKeys)
                ->where(function ($query) {
                    $query->where('payrelease', 0)->orWhereNull('payrelease');
                });
            if ($postedRowQuery->exists()) {
                return response()->json([
                    'status' => false,
                    'message' => 'A selected OT row is already posted. Delete it from the Posted tab before changing or reposting it.',
                ], 422);
            }
        }

        if (collect($rows)->contains(function ($row) use ($normalizeOtGrace, $undertimeGraceMinutes) {
            $minutes = is_numeric($row['minutes'] ?? null)
                ? max(0, (int) round((float) $row['minutes']))
                : (is_numeric($row['hours'] ?? null) ? max(0, (int) round((float) $row['hours'] * 60)) : 0);
            if ($normalizeOtGrace) {
                $minutes = $this->normalizeOvertimeMinutes($minutes, $undertimeGraceMinutes);
            }
            return $minutes > 0 && (int) ($row['benefit_id'] ?? 0) <= 0;
        })) {
            return response()->json([
                'status' => false,
                'message' => 'Select a benefit for every OT row before posting.',
            ], 422);
        }

        $sourceMonth = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $validated['year'];
        $sourceCutoff = (string) $validated['cutoff'];
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $postCutoff = (string) $validated['post_cutoff'];
        $benefitIds = collect($rows)
            ->map(fn ($row) => (int) ($row['benefit_id'] ?? 0))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        $benefits = BenefitModel::query()
            ->select('id', 'code', 'name', 'ratebeni')
            ->where('typebeni', 2)
            ->whereIn('id', $benefitIds->all())
            ->get()
            ->keyBy('id');

        if ($benefits->count() !== $benefitIds->count()) {
            return response()->json([
                'status' => false,
                'message' => 'One or more selected benefits are invalid.',
            ], 422);
        }

        $hourlyRate = $this->resolveEmployeeRates((int) $employee->id)['hourly'];
        $rows = collect($rows)->map(function (array $row) use ($benefits, $hourlyRate, $employee, $normalizeOtGrace, $undertimeGraceMinutes): array {
            $benefitId = (int) ($row['benefit_id'] ?? 0);
            $benefit = $benefits->get($benefitId);
            $minutes = is_numeric($row['minutes'] ?? null)
                ? max(0, (int) round((float) $row['minutes']))
                : (is_numeric($row['hours'] ?? null) ? max(0, (int) round((float) $row['hours'] * 60)) : null);
            if ($normalizeOtGrace && $minutes !== null) {
                $minutes = $this->normalizeOvertimeMinutes($minutes, $undertimeGraceMinutes);
            }
            $hours = $minutes !== null ? $minutes / 60 : 0.0;
            $ratePercent = (float) ($benefit->ratebeni ?? 0);
            $holidayDetails = $this->overtimeComputationService->holidayRateDetails(
                $employee,
                (string) ($row['date'] ?? '')
            );
            $holidayRateApplied = (bool) ($row['holiday_rate_applied'] ?? false);

            if ($holidayRateApplied && $holidayDetails !== null) {
                $ratePercent = (float) ($holidayDetails['rate_percent'] ?? $ratePercent);
            }

            $row['rate_percent'] = $ratePercent;
            $row['rate_percent_text'] = number_format($ratePercent, 2);
            $row['rate_per_hour'] = round($hourlyRate, 2);
            $row['rate_per_hour_text'] = number_format($hourlyRate, 2);
            if ($minutes !== null) {
                $row['minutes'] = $minutes;
                $row['hours'] = number_format($hours, 2, '.', '');
                $row['duration_text'] = sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
            }
            $row['total'] = round($hours * $hourlyRate * ($ratePercent / 100), 2);
            $row['total_text'] = number_format($row['total'], 2);

            return $row;
        })->values()->all();

        $benefitTotals = collect($rows)
            ->map(fn ($row) => [
                'benefit_id' => (int) ($row['benefit_id'] ?? 0),
                'amount' => round((float) ($row['total'] ?? 0), 2),
            ])
            ->filter(fn ($row) => $row['amount'] > 0 && $row['benefit_id'] > 0)
            ->groupBy('benefit_id')
            ->map(fn ($items) => round($items->sum('amount'), 2));

        if ($benefitTotals->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => 'No OT amount to post.',
            ], 422);
        }

        DB::transaction(function () use ($benefitTotals, $rows, $employee, $sourceMonth, $sourceYear, $sourceCutoff, $postMonth, $postYear, $postCutoff, $validated) {
            // Re-posting a draft source period replaces its previous un-released OT split.
            $selectedRowKeys = collect($rows)
                ->pluck('row_key')
                ->map(fn ($key) => trim((string) $key))
                ->filter()
                ->values()
                ->all();
            $deleteQuery = DB::table('emotadd')
                ->where('emdtrid', (string) $employee->dtrid)
                ->where('monot', $sourceMonth)
                ->where('yrot', $sourceYear)
                ->where('typeot', $sourceCutoff)
                ->where(function ($query) {
                    $query->where('payrelease', 0)->orWhereNull('payrelease');
                });

            if (Schema::hasColumn('emotadd', 'ot_row_key') && $selectedRowKeys !== []) {
                $deleteQuery->where(function ($query) use ($selectedRowKeys, $validated) {
                    $query->whereIn('ot_row_key', $selectedRowKeys)
                        ->orWhere(function ($legacy) use ($validated) {
                            $legacy->whereNull('ot_row_key');
                            if (Schema::hasColumn('emotadd', 'basedatefr')) {
                                $legacy->whereDate('basedatefr', $validated['base_from']);
                            }
                            if (Schema::hasColumn('emotadd', 'basedateto')) {
                                $legacy->whereDate('basedateto', $validated['base_to']);
                            }
                        });
                });
            } else {
                if (Schema::hasColumn('emotadd', 'basedatefr')) {
                    $deleteQuery->whereDate('basedatefr', $validated['base_from']);
                }
                if (Schema::hasColumn('emotadd', 'basedateto')) {
                    $deleteQuery->whereDate('basedateto', $validated['base_to']);
                }
            }
            $deleteQuery->delete();

            foreach ($rows as $index => $row) {
                $benefitId = (int) ($row['benefit_id'] ?? 0);
                $amount = round((float) ($row['total'] ?? 0), 2);
                if ($benefitId <= 0 || $amount <= 0) {
                    continue;
                }

                $payload = [
                    'emid' => (int) $employee->id,
                    'emdtrid' => (string) $employee->dtrid,
                    'monot' => $sourceMonth,
                    'yrot' => $sourceYear,
                    'typeot' => $sourceCutoff,
                    'paymon' => $postMonth,
                    'payyr' => $postYear,
                    'paytype' => $postCutoff,
                    'payeeamt' => $amount,
                    'payrelease' => 0,
                    'benid' => $benefitId,
                ];

                if (Schema::hasColumn('emotadd', 'basedatefr')) {
                    $payload['basedatefr'] = $validated['base_from'];
                }
                if (Schema::hasColumn('emotadd', 'basedateto')) {
                    $payload['basedateto'] = $validated['base_to'];
                }
                if (Schema::hasColumn('emotadd', 'ot_date')) {
                    $payload['ot_date'] = $row['date'] ?? null;
                }
                if (Schema::hasColumn('emotadd', 'ot_time_from')) {
                    $payload['ot_time_from'] = $row['time_from'] ?? null;
                }
                if (Schema::hasColumn('emotadd', 'ot_time_to')) {
                    $payload['ot_time_to'] = $row['time_to'] ?? null;
                }
                if (Schema::hasColumn('emotadd', 'ot_row_key')) {
                    $payload['ot_row_key'] = (string) ($row['row_key'] ?? sprintf('%s-%s-%s', $row['date'] ?? 'row', $index + 1, $benefitId));
                }

                DB::table('emotadd')->insert($payload);
            }
        });

        $amount = round($benefitTotals->sum(), 2);
        $benefitSummary = $benefitTotals->keys()->map(function ($benefitId) use ($benefits) {
            return $this->formatBenefitReference((int) $benefitId, $benefits->get((int) $benefitId));
        })->implode(', ');

        $this->logActivity(
            'create',
            sprintf(
                'Posted overtime amount: employee=%s, source_period=%s, post_period=%s, benefits=%s, row_count=%d, total_amount=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatPeriodLabel($sourceMonth, $sourceYear, $sourceCutoff),
                $this->formatPeriodLabel($postMonth, $postYear, $postCutoff),
                $benefitSummary,
                count($rows),
                $this->formatDecimal($amount)
            ),
            (int) $employee->id
        );

        return response()->json([
            'status' => true,
            'message' => 'OT posted successfully.',
        ]);
    }

    public function bulkOtPostForm(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrIds = $this->requestDtrIds($request);
        $normalizeOtGrace = $request->boolean('normalize_ot_grace');
        $undertimeGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0)));

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        if ($dtrIds === []) {
            return response()->json(['data' => [
                'rows' => [],
                'grand_total' => 0,
                'grand_total_text' => '0.00',
                'undertime_grace_minutes' => $undertimeGraceMinutes,
            ]]);
        }

        $employees = EmployeeModel::query()
            ->whereIn('dtrid', $dtrIds)
            ->get()
            ->keyBy(fn ($employee) => (string) $employee->dtrid);

        $rows = [];
        $grandTotal = 0.0;
        $defaultBenefitId = null;
        $i = 1;

        foreach ($dtrIds as $dtrid) {
            $employee = $employees[$dtrid] ?? null;
            if (! $employee) {
                continue;
            }

            $hourlyRate = $this->resolveEmployeeRates((int) $employee->id)['hourly'];
            $posting = $this->buildOtPostingRows($dtrid, $from, $to, $hourlyRate);
            if ($normalizeOtGrace) {
                $posting = $this->normalizeOtPostingRows($posting, $undertimeGraceMinutes);
            }
            if (($posting['rows'] ?? []) === []) {
                continue;
            }

            if ($defaultBenefitId === null && ! empty($posting['default_benefit_id'])) {
                $defaultBenefitId = (int) $posting['default_benefit_id'];
            }

            $grandTotal += (float) ($posting['grand_total'] ?? 0);
            $rows[] = [
                'no' => $i++,
                'dtrid' => $dtrid,
                'employee_name' => $this->employeeName($employee),
                'row_count' => count($posting['rows']),
                'hours' => number_format(collect($posting['rows'])->sum(fn ($row) => (float) ($row['hours'] ?? 0)), 2, '.', ''),
                'total' => round((float) ($posting['grand_total'] ?? 0), 2),
                'total_text' => number_format((float) ($posting['grand_total'] ?? 0), 2),
            ];
        }

        return response()->json([
            'data' => [
                'rows' => $rows,
                'grand_total' => round($grandTotal, 2),
                'grand_total_text' => number_format($grandTotal, 2),
                'default_benefit_id' => $defaultBenefitId,
                'undertime_grace_minutes' => $undertimeGraceMinutes,
            ],
        ]);
    }

    public function bulkOtPostSave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrids' => ['required', 'string'],
            'month' => ['required'],
            'year' => ['required'],
            'cutoff' => ['required', 'in:1,2,3'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required', 'in:1,2,3,4,5,6,7,8'],
            'benefit_id' => ['required', 'integer', 'exists:benefit,id'],
            'base_from' => ['required'],
            'base_to' => ['required'],
            'normalize_ot_grace' => ['nullable', 'boolean'],
        ]);

        $dtrIds = $this->requestDtrIds($request);
        if ($dtrIds === []) {
            return response()->json(['status' => false, 'message' => 'No employees selected.'], 422);
        }

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $cutoff = (string) $validated['cutoff'];
        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $validated['base_from'], $validated['base_to']);
        $sourceMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $sourceYear = (string) $year;
        $sourceCutoff = $cutoff;
        $postMonth = str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT);
        $postYear = (string) $validated['post_year'];
        $postCutoff = (string) $validated['post_cutoff'];
        $normalizeOtGrace = (bool) ($validated['normalize_ot_grace'] ?? false);
        $undertimeGraceMinutes = max(0, min(120, AttendanceSetting::getInt('dtr_undertime_grace_minutes', 0)));
        $benefit = BenefitModel::query()->select('id', 'code', 'name')->findOrFail((int) $validated['benefit_id']);

        $employees = EmployeeModel::query()
            ->whereIn('dtrid', $dtrIds)
            ->get()
            ->keyBy(fn ($employee) => (string) $employee->dtrid);

        $posted = 0;
        $totalAmount = 0.0;

        DB::transaction(function () use (
            $dtrIds,
            $employees,
            $from,
            $to,
            $sourceMonth,
            $sourceYear,
            $sourceCutoff,
            $postMonth,
            $postYear,
            $postCutoff,
            $validated,
            $normalizeOtGrace,
            $undertimeGraceMinutes,
            &$posted,
            &$totalAmount
        ) {
            foreach ($dtrIds as $dtrid) {
                $employee = $employees[$dtrid] ?? null;
                if (! $employee) {
                    continue;
                }

                $hourlyRate = $this->resolveEmployeeRates((int) $employee->id)['hourly'];
                $posting = $this->buildOtPostingRows($dtrid, $from, $to, $hourlyRate);
                if ($normalizeOtGrace) {
                    $posting = $this->normalizeOtPostingRows($posting, $undertimeGraceMinutes);
                }
                $rows = $posting['rows'] ?? [];
                if ($rows === []) {
                    continue;
                }

                $benefitTotals = collect($rows)
                    ->map(function ($row) use ($validated) {
                        return [
                            'benefit_id' => (int) ($row['benefit_id'] ?? $validated['benefit_id']),
                            'amount' => round((float) ($row['total'] ?? 0), 2),
                        ];
                    })
                    ->filter(fn ($row) => $row['amount'] > 0)
                    ->groupBy('benefit_id')
                    ->map(fn ($items) => round($items->sum('amount'), 2));

                $amount = round($benefitTotals->sum(), 2);
                $deleteQuery = DB::table('emotadd')
                    ->where('emdtrid', (string) $employee->dtrid)
                    ->where('monot', $sourceMonth)
                    ->where('yrot', $sourceYear)
                    ->where('typeot', $sourceCutoff)
                    ->where(function ($query) {
                        $query->where('payrelease', 0)->orWhereNull('payrelease');
                    });
                if (Schema::hasColumn('emotadd', 'basedatefr')) {
                    $deleteQuery->whereDate('basedatefr', $validated['base_from']);
                }
                if (Schema::hasColumn('emotadd', 'basedateto')) {
                    $deleteQuery->whereDate('basedateto', $validated['base_to']);
                }
                $deleteQuery->delete();

                foreach ($benefitTotals as $benefitId => $benefitAmount) {
                    $payload = [
                        'emid' => (int) $employee->id,
                        'paymon' => $postMonth,
                        'payyr' => $postYear,
                        'paytype' => $postCutoff,
                        'payeeamt' => $benefitAmount,
                        'payrelease' => 0,
                    ];
                    if (Schema::hasColumn('emotadd', 'basedatefr')) {
                        $payload['basedatefr'] = $validated['base_from'];
                    }
                    if (Schema::hasColumn('emotadd', 'basedateto')) {
                        $payload['basedateto'] = $validated['base_to'];
                    }
                    if (Schema::hasColumn('emotadd', 'ot_row_key')) {
                        $payload['ot_row_key'] = sprintf('bulk-%s-%s-%s', $employee->dtrid, $sourceMonth, $benefitId);
                    }

                    DB::table('emotadd')->updateOrInsert(
                        [
                            'emdtrid' => (string) $employee->dtrid,
                            'monot' => $sourceMonth,
                            'yrot' => $sourceYear,
                            'typeot' => $sourceCutoff,
                            'benid' => (int) $benefitId,
                        ],
                        $payload
                    );
                }

                $posted++;
                $totalAmount += $amount;
            }
        });

        $this->logActivity(
            'create',
            sprintf(
                'Bulk posted overtime amount: employee_count=%d, source_period=%s, post_period=%s, benefit=%s, total_amount=%s.',
                $posted,
                $this->formatPeriodLabel($sourceMonth, $sourceYear, $sourceCutoff),
                $this->formatPeriodLabel($postMonth, $postYear, $postCutoff),
                $this->formatBenefitReference((int) $validated['benefit_id'], $benefit),
                $this->formatDecimal($totalAmount)
            )
        );

        return response()->json([
            'status' => true,
            'message' => "Bulk OT posted successfully. {$posted} employee(s) posted.",
            'posted' => $posted,
            'total_amount' => round($totalAmount, 2),
        ]);
    }

    public function adjustmentGrid(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrid = (string) $request->input('dtrid');

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $rangeStart = new \DateTime($from);
        $rangeEnd = new \DateTime($to);
        if ($rangeEnd < $rangeStart) {
            [$rangeStart, $rangeEnd] = [$rangeEnd, $rangeStart];
        }

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        $employeeId = $employee ? (int) $employee->id : 0;

        $table = $this->resolveDtrPrintTable();
        $records = [];

        if ($table) {
            $employeeColumn = $this->firstExistingColumn($table, ['emid', 'emdtrid']);
            $dateColumn = $this->firstExistingColumn($table, ['dtrdate', 'ddate', 'datefile']);

            if ($employeeColumn && $dateColumn) {
                $records = DB::table($table)
                    ->where($employeeColumn, $dtrid)
                    ->whereBetween($dateColumn, [$rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')])
                    ->get([
                        'id',
                        DB::raw("{$dateColumn} as dtrdate"),
                        DB::raw($this->safeColumnSql($table, 'amin')),
                        DB::raw($this->safeColumnSql($table, 'amout')),
                        DB::raw($this->safeColumnSql($table, 'pmin')),
                        DB::raw($this->safeColumnSql($table, 'pmout')),
                        DB::raw($this->safeColumnSql($table, 'otin')),
                        DB::raw($this->safeColumnSql($table, 'otout')),
                    ])
                    ->keyBy(fn ($row) => date('Y-m-d', strtotime((string) $row->dtrdate)))
                    ->all();
            }
        }

        $approvedObMap = [];
        if (Schema::hasTable('obtimerec')) {
            $obQuery = DB::table('obtimerec as obr')
                ->where('obr.emdtrid', $dtrid)
                ->where('obr.typerec', 1)
                ->whereBetween('obr.ddate', [$rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')]);

            if (Schema::hasTable('obtime')) {
                $obQuery->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
                    ->where(function ($query) {
                        $query->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
                    });

                if (Schema::hasColumn('obtime', 'travel_pass_id')) {
                    $obQuery->whereNull('ob.travel_pass_id');
                }
            } else {
                $obQuery->where('obr.obtype', 1);
            }

            foreach ($obQuery->get(['obr.ddate', 'obr.tinam', 'obr.toutam', 'obr.tinpm', 'obr.toutpm']) as $obRow) {
                $obDate = date('Y-m-d', strtotime((string) $obRow->ddate));
                $hasAm = $this->hasOfficialBusinessTimePair($obRow->tinam ?? null, $obRow->toutam ?? null);
                $hasPm = $this->hasOfficialBusinessTimePair($obRow->tinpm ?? null, $obRow->toutpm ?? null);
                $coverage = $approvedObMap[$obDate] ?? ['full' => false, 'am' => false, 'pm' => false];

                if (! $hasAm && ! $hasPm) {
                    $coverage['full'] = true;
                } else {
                    $coverage['am'] = $coverage['am'] || $hasAm;
                    $coverage['pm'] = $coverage['pm'] || $hasPm;
                    $coverage['full'] = $coverage['full'] || ($coverage['am'] && $coverage['pm']);
                }

                $approvedObMap[$obDate] = $coverage;
            }
        }

        $processedOtRows = $this->loadProcessedOtDetailRows($dtrid, $from, $to);

        $rows = [];
        $day = 1;
        for ($dateCursor = clone $rangeStart; $dateCursor <= $rangeEnd; $dateCursor->modify('+1 day')) {
            $date = $dateCursor->format('Y-m-d');
            $weekday = date('D', strtotime($date));
            $record = $records[$date] ?? null;

            $schedule = $employeeId > 0
                ? $this->resolveEmployeeScheduleRow($employeeId, $date)
                : ['sinam' => '00:00:00', 'soutam' => '00:00:00', 'sinpm' => '00:00:00', 'soutpm' => '00:00:00'];

            $schedAmin = $this->normalizeNullableTime($schedule['sinam'] ?? null) ?? '';
            $schedAmout = $this->normalizeNullableTime($schedule['soutam'] ?? null) ?? '';
            $schedPmin = $this->normalizeNullableTime($schedule['sinpm'] ?? null) ?? '';
            $schedPmout = $this->normalizeNullableTime($schedule['soutpm'] ?? null) ?? '';

            $otRows = $processedOtRows[$date] ?? [];
            $sortedOtRows = collect($otRows)
                ->sortBy(fn ($pRow) => $this->normalizeNullableTime($pRow->otin ?? null) ?: '99:99:99')
                ->values();

            // '0' is the dtrprint default — treat it the same as blank/null
            $rawOtIn  = trim((string) ($record->otin  ?? ''));
            $rawOtOut = trim((string) ($record->otout ?? ''));
            $recordHasRealOtIn  = $rawOtIn  !== '' && $rawOtIn  !== '0' && ! $this->isBlankDtrTime($rawOtIn);
            $recordHasRealOtOut = $rawOtOut !== '' && $rawOtOut !== '0' && ! $this->isBlankDtrTime($rawOtOut);

            $firstOtIn  = $recordHasRealOtIn  ? $rawOtIn  : '';
            $firstOtOut = $recordHasRealOtOut ? $rawOtOut : '';

            // A saved final DTR value is authoritative per field. A filed OT
            // value fills only the missing side so both remain editable.
            if ($sortedOtRows->isNotEmpty()) {
                $firstOt = $sortedOtRows->first();
                if (
                    $firstOt
                    && ! $recordHasRealOtIn
                    && ! $this->isBlankDtrTime($firstOt->otin ?? null)
                ) {
                    $firstOtIn = $firstOt->otin;
                }

                if (
                    $firstOt
                    && ! $recordHasRealOtOut
                    && ! $this->isBlankDtrTime($firstOt->otout ?? null)
                ) {
                    $firstOtOut = $firstOt->otout;
                }
            }

            // Only mark as has_filed_ot when ovtimerec has rows OR the stored
            // value is a real non-zero time (not the '0' default fill).
            $hasFiledOt = $sortedOtRows->isNotEmpty()
                || $recordHasRealOtIn
                || $recordHasRealOtOut;

            $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];

            $obPrintFields = [];
            $obCoverage = $approvedObMap[$date] ?? null;
            if ($obCoverage) {
                foreach ([
                    'am' => ['amin', 'amout'],
                    'pm' => ['pmin', 'pmout'],
                ] as $half => $fields) {
                    if (! $obCoverage['full'] && ! $obCoverage[$half]) {
                        continue;
                    }

                    $halfHasPunch = false;
                    foreach ($fields as $punchField) {
                        $punchValue = trim((string) ($record->{$punchField} ?? ''));
                        if (
                            $this->isActualDtrPunch($punchValue, $specialLabels)
                            && ! $this->isBlankDtrTime($punchValue)
                        ) {
                            $halfHasPunch = true;
                            break;
                        }
                    }

                    foreach ($fields as $punchField) {
                        $punchValue = trim((string) ($record->{$punchField} ?? ''));
                        if (
                            ! $halfHasPunch
                            || ! $this->isActualDtrPunch($punchValue, $specialLabels)
                            || $this->isBlankDtrTime($punchValue)
                        ) {
                            $obPrintFields[] = $punchField;
                        }
                    }
                }
            }

            $mainDayNo = $day++;
            $rows[] = [
                'day_no' => $mainDayNo,
                'date' => $date,
                'weekday' => $weekday,
                'record_id' => $record->id ?? null,
                'amin' => $record->amin ?? '',
                'amout' => $record->amout ?? '',
                'pmin' => $record->pmin ?? '',
                'pmout' => $record->pmout ?? '',
                'otin' => $firstOtIn,
                'otout' => $firstOtOut,
                'sched_amin' => $schedAmin,
                'sched_amout' => $schedAmout,
                'sched_pmin' => $schedPmin,
                'sched_pmout' => $schedPmout,
                'is_subrow' => false,
                'has_filed_ot' => $hasFiledOt,
                'ob_print_fields' => array_values(array_unique($obPrintFields)),
            ];

            if ($sortedOtRows->count() > 1) {
                foreach ($sortedOtRows->slice(1)->values() as $index => $subOt) {
                    $rows[] = [
                        'day_no' => '',
                        'date' => $date,
                        'weekday' => '',
                        'record_id' => null,
                        'amin' => '',
                        'amout' => '',
                        'pmin' => '',
                        'pmout' => '',
                        'otin' => $subOt->otin ?? '',
                        'otout' => $subOt->otout ?? '',
                        'sched_amin' => '',
                        'sched_amout' => '',
                        'sched_pmin' => '',
                        'sched_pmout' => '',
                        'is_subrow' => true,
                        'has_filed_ot' => true,
                    ];
                }
            }
        }

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function verifyAdjustPassword(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user || empty($user->spassword)) {
            return response()->json([
                'status' => false,
                'message' => 'Password verification failed.',
            ], 401);
        }

        $password = (string) $request->password;
        $storedPassword = (string) $user->spassword;
        $verified = Hash::check($password, $storedPassword);

        if (! $verified && strlen($storedPassword) === 32) {
            $verified = hash_equals($storedPassword, md5($password));
        }

        return response()->json([
            'status' => $verified,
        ]);
    }

    public function updateAdjustment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'record_id' => ['nullable'],
            'dtrid' => ['required'],
            'date' => ['required', 'date'],
            'field' => ['required', 'in:amin,amout,pmin,pmout,otin,otout'],
            'value' => ['nullable', 'string', 'max:20'],
            'old_value' => ['nullable', 'string', 'max:20'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'in:1,2,3'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);

        $dtrid = (string) $validated['dtrid'];
        $date = (string) $validated['date'];
        $field = (string) $validated['field'];
        $value = trim((string) ($validated['value'] ?? ''));
        $oldValue = trim((string) ($validated['old_value'] ?? ''));
        $normalizedOldValue = $oldValue === '' ? null : $this->normalizeTime($oldValue);
        $normalizedNewValue = $value === '' ? null : $this->normalizeTime($value);

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        DB::beginTransaction();

        try {
            $dtr = DtrRec::query()->firstOrNew([
                'emid' => $dtrid,
                'dtrdate' => $date,
            ]);

            if (!$dtr->exists) {
                $dtr->amin = null;
                $dtr->amout = null;
                $dtr->pmin = null;
                $dtr->pmout = null;
                $dtr->otin = null;
                $dtr->otout = null;
                $dtr->olev = 0;
                $dtr->cntprob = 1;
                $dtr->otdtr = 0;
            }

            $dtr->{$field} = $normalizedNewValue;
            $dtr->save();

            $print = DtrRecPrint::query()->firstOrNew([
                'emid' => $dtrid,
                'dtrdate' => $date,
            ]);
            if (!$print->exists) {
                $print->amin = '0';
                $print->amout = '0';
                $print->pmin = '0';
                $print->pmout = '0';
                $print->otin = '0';
                $print->otout = '0';
                $print->olev = 0;
                $print->cntprob = 1;
            }
            $print->{$field} = $normalizedNewValue === null ? '0' : $normalizedNewValue;
            $print->save();

            if (!empty($validated['month']) && !empty($validated['year']) && !empty($validated['cutoff'])) {
                [$rangeFrom, $rangeTo] = $this->resolveRange(
                    (int) $validated['month'],
                    (int) $validated['year'],
                    (string) $validated['cutoff'],
                    $validated['base_from'] ?? null,
                    $validated['base_to'] ?? null
                );
                $this->dtrEvaluationService->reevaluateStoredRange($dtrid, $rangeFrom, $rangeTo);
            } else {
                $this->dtrEvaluationService->reevaluateStoredDay($dtrid, $date);
            }

            if ($oldValue !== '' && Schema::hasTable('dtrmac')) {
                DtrMac::query()
                    ->where('emid', $dtrid)
                    ->where('ddate', $date)
                    ->where('dtime', $normalizedOldValue)
                    ->update(['dtime' => $normalizedNewValue === null ? '00:00:00' : $normalizedNewValue]);
            }

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Updated DTR adjustment: employee=%s, date=%s, field=%s, old_value=%s, new_value=%s, record_id=%s.',
                    $this->formatEmployeeReference($employee),
                    $this->formatAuditValue($date),
                    $this->formatAuditValue($field),
                    $this->formatAuditValue($normalizedOldValue),
                    $this->formatAuditValue($normalizedNewValue),
                    $this->formatAuditValue($dtr->id)
                ),
                (int) $employee->id
            );

            return response()->json([
                'status' => true,
                'record_id' => $dtr->id,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200'],
        ]);
        $uploadedFile = $request->file('file');

        if (! in_array(strtolower((string) $uploadedFile->getClientOriginalExtension()), ['csv', 'txt', 'dat', 'log'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Unsupported file type. Please upload a CSV, TXT, DAT, or LOG machine-log file.',
            ], 422);
        }

        if (!Schema::hasTable('dtrmac')) {
            return response()->json([
                'status'  => false,
                'message' => 'Table dtrmac does not exist.',
            ], 422);
        }

        try {
            $path = $uploadedFile->getRealPath();
            $handle = fopen($path, 'r');

            if (!$handle) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Unable to read file.',
                ], 422);
            }

            $lineCount = 0;
            $blankCount = 0;
            $invalidCount = 0;
            $duplicateCount = 0;
            $correctedCount = 0;
            $records = [];

            while (($line = fgets($handle)) !== false) {
                $lineCount++;
                if (trim($line) === '') {
                    $blankCount++;
                    continue;
                }

                $record = $this->dtrMachineLogParser->parseLine($line);
                if ($record === null) {
                    $invalidCount++;
                    continue;
                }

                $key = $this->dtrMachineLogParser->identityKey($record);
                if (isset($records[$key])) {
                    $duplicateCount++;
                    continue;
                }

                $records[$key] = $record;
            }

            fclose($handle);
            $handle = null;

            if ($records === []) {
                return response()->json([
                    'status' => false,
                    'message' => "No valid machine logs were found. Read {$lineCount} line(s); {$invalidCount} line(s) had an unsupported ID/date/time/IN-OUT format.",
                    'summary' => compact('lineCount', 'blankCount', 'invalidCount', 'duplicateCount'),
                ], 422);
            }

            $employeeIds = EmployeeModel::query()
                ->whereNotNull('dtrid')
                ->pluck('dtrid')
                ->map(fn ($value) => trim((string) $value))
                ->filter(fn ($value) => $value !== '');
            $canonicalIds = $employeeIds->mapWithKeys(
                fn ($value) => [$this->dtrMachineLogParser->normalizeEmployeeIdKey($value) => $value]
            );

            $unmatchedIds = [];
            $normalizedRecords = [];
            foreach ($records as $record) {
                $idKey = $this->dtrMachineLogParser->normalizeEmployeeIdKey($record['emid']);
                if ($canonicalIds->has($idKey)) {
                    $record['emid'] = (string) $canonicalIds->get($idKey);
                } else {
                    $unmatchedIds[$record['emid']] = true;
                }

                $key = $this->dtrMachineLogParser->identityKey($record);
                if (isset($normalizedRecords[$key])) {
                    $duplicateCount++;
                    continue;
                }
                $normalizedRecords[$key] = $record;
            }

            $records = $normalizedRecords;
            $dates = array_column($records, 'ddate');
            $existingKeys = [];
            foreach (array_chunk(array_values(array_unique(array_column($records, 'emid'))), 500) as $idChunk) {
                DB::table('dtrmac')
                    ->whereIn('emid', $idChunk)
                    ->whereBetween('ddate', [min($dates), max($dates)])
                    ->get(['emid', 'ddate', 'dtime', 'dtype'])
                    ->each(function ($row) use (&$existingKeys) {
                        $date = $row->ddate instanceof \DateTimeInterface
                            ? $row->ddate->format('Y-m-d')
                            : date('Y-m-d', strtotime((string) $row->ddate));
                        $time = date('H:i:s', strtotime((string) $row->dtime));
                        $existingKeys[$this->dtrMachineLogParser->identityKey([
                            'emid' => (string) $row->emid,
                            'ddate' => $date,
                            'dtime' => $time,
                            'dtype' => (int) $row->dtype,
                        ])] = true;
                    });
            }

            $newRecords = [];
            foreach ($records as $key => $record) {
                if (isset($existingKeys[$key])) {
                    $duplicateCount++;
                    continue;
                }
                $newRecords[] = $record;
            }

            DB::transaction(function () use ($newRecords) {
                foreach (array_chunk($newRecords, 500) as $chunk) {
                    DB::table('dtrmac')->insert($chunk);
                }
            });

            $inserted = count($newRecords);
            $unmatchedCount = count($unmatchedIds);

            $this->logActivity(
                'create',
                sprintf(
                    'Imported DTR machine logs: file=%s, lines=%d, inserted=%d, corrected=%d, duplicates=%d, invalid=%d, unmatched_employee_ids=%d.',
                    $this->formatAuditValue($uploadedFile?->getClientOriginalName()),
                    $lineCount,
                    $inserted,
                    $correctedCount,
                    $duplicateCount,
                    $invalidCount,
                    $unmatchedCount
                )
            );

            $message = "Import complete: {$inserted} new log(s), {$correctedCount} corrected punch type(s), {$duplicateCount} duplicate(s), {$invalidCount} invalid line(s).";
            if ($unmatchedCount > 0) {
                $message .= " {$unmatchedCount} DTR ID(s) do not match an employee in HRMIS.";
            }
            $message .= sprintf(
                ' Raw logs are stored, but DTR and print rows are not recalculated by import. Run Evaluate Raw Logs for %s to %s before printing.',
                min($dates),
                max($dates)
            );

            return response()->json([
                'status'  => true,
                'message' => $message,
                'summary' => [
                    'lines' => $lineCount,
                    'inserted' => $inserted,
                    'corrected' => $correctedCount,
                    'duplicates' => $duplicateCount,
                    'invalid' => $invalidCount,
                    'blank' => $blankCount,
                    'unmatched_employee_ids' => array_keys($unmatchedIds),
                ],
            ]);
        } catch (\Throwable $e) {
            if (isset($handle) && is_resource($handle)) {
                fclose($handle);
            }

            Log::error('DTR import failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'message' => 'Import failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'branch' => ['nullable', 'integer', 'min:1'],
            'department' => ['nullable', 'integer', 'min:1'],
        ]);

        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $periodMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $branch = isset($filters['branch']) ? (int) $filters['branch'] : null;
        $department = isset($filters['department']) ? (int) $filters['department'] : null;
        $isScoped = $branch !== null || $department !== null;

        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'));

        $deleted = DB::transaction(function () use ($from, $to, $branch, $department, $isScoped) {
            if ($isScoped) {
                $employeeDtrIds = EmployeeModel::query()
                    ->select('dtrid')
                    ->where('emrem', 1)
                    ->whereNotNull('dtrid')
                    ->when($branch !== null, fn ($query) => $query->where('branch', $branch))
                    ->when($department !== null, fn ($query) => $query->where('dept', $department));

                return
                    $this->deleteEmployeeScopeRange('dtrmac', ['emid', 'emdtrid'], ['ddate', 'dtrdate', 'datefile'], $employeeDtrIds, $from, $to)
                    + $this->deleteEmployeeScopeRange('dtrrec', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $employeeDtrIds, $from, $to)
                    + $this->deleteEmployeeScopeRange('dtrrecprint', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $employeeDtrIds, $from, $to)
                    + $this->deleteEmployeeScopeRange('evaltime', ['emdtrid', 'emid'], ['ddate', 'dtrdate', 'datefile'], $employeeDtrIds, $from, $to);
            }

            return
                $this->deleteRangeByDate('dtrmac', ['ddate', 'dtrdate', 'datefile'], $from, $to)
                + $this->deleteRangeByDate('dtrrec', ['dtrdate', 'ddate', 'datefile'], $from, $to)
                + $this->deleteRangeByDate('dtrrecprint', ['dtrdate', 'ddate', 'datefile'], $from, $to)
                + $this->deleteRangeByDate('evaltime', ['ddate', 'dtrdate', 'datefile'], $from, $to);
        });

        $this->logActivity(
            'delete',
            sprintf(
                'Deleted DTR batch records: period=%s, range=%s to %s, branch=%s, department=%s.',
                $this->formatPeriodLabel($periodMonth, (string) $year, $cutoff),
                $this->formatAuditValue($from),
                $this->formatAuditValue($to),
                $this->formatBranchReference($branch),
                $this->formatDepartmentReference($department)
            )
        );

        return response()->json([
            'status' => true,
            'message' => "DTR records deleted successfully. {$deleted} row(s) removed.",
            'deleted' => $deleted,
        ]);
    }

    public function deleteOne(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $dtrid = (string) $request->input('dtrid');
        $periodMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'));

        $deleted = DB::transaction(function () use ($dtrid, $from, $to) {
            return
                $this->deleteEmployeeRange('dtrmac', ['emid', 'emdtrid'], ['ddate', 'dtrdate', 'datefile'], $dtrid, $from, $to)
                + $this->deleteEmployeeRange('dtrrec', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $dtrid, $from, $to)
                + $this->deleteEmployeeRange('dtrrecprint', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $dtrid, $from, $to)
                + $this->deleteEmployeeRange('evaltime', ['emdtrid', 'emid'], ['ddate', 'dtrdate', 'datefile'], $dtrid, $from, $to);
        });

        $this->logActivity(
            'delete',
            sprintf(
                'Deleted employee DTR records: employee=%s, period=%s, range=%s to %s.',
                $this->formatEmployeeReference($employee, $dtrid),
                $this->formatPeriodLabel($periodMonth, (string) $year, $cutoff),
                $this->formatAuditValue($from),
                $this->formatAuditValue($to)
            ),
            $employee?->id
        );

        return response()->json([
            'status' => true,
            'message' => "Employee DTR records deleted successfully. {$deleted} row(s) removed.",
            'deleted' => $deleted,
        ]);
    }

    public function printOne(Request $request): View
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'));

        $employee = null;
        $employeeId = $request->input('employee_id');
        $dtrid = $request->input('dtrid');

        if ($employeeId) {
            $employee = EmployeeModel::query()->where('id', $employeeId)->first();
        }

        if (!$employee && $dtrid) {
            $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        }

        abort_unless($employee, 404);

        $print = $this->buildCsForm48Data($employee, $month, $year, $from, $to);

        $this->logActivity(
            'print',
            sprintf(
                'Printed DTR record: employee=%s, month=%s, range=%s to %s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($print['month_label']),
                $this->formatAuditValue($from),
                $this->formatAuditValue($to)
            ),
            (int) $employee->id
        );

        if ($request->input('template') === 'summary') {
            return view('pages.transaction.daily_time_record.dtr_record_print_summary', [
                'documents' => collect([$print]),
            ]);
        }

        return view('pages.transaction.daily_time_record.dtr_record_print_one', $print);
    }

    public function printAll(Request $request): View
    {
        $branch = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        [$from, $to] = $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'));

        $employees = $this->employeeBaseQuery($branch, $department)->get();

        $documents = $employees->map(function ($employee) use ($month, $year, $from, $to) {
            return $this->buildCsForm48Data($employee, $month, $year, $from, $to);
        });

        $this->logActivity(
            'print',
            sprintf(
                'Printed DTR records for employee scope: branch=%s, department=%s, period=%s, range=%s to %s, employee_count=%d.',
                $this->formatBranchReference($branch),
                $this->formatDepartmentReference($department),
                $this->formatPeriodLabel(str_pad((string) $month, 2, '0', STR_PAD_LEFT), (string) $year, $cutoff),
                $this->formatAuditValue($from),
                $this->formatAuditValue($to),
                $employees->count()
            )
        );

        if ($request->input('template') === 'summary') {
            return view('pages.transaction.daily_time_record.dtr_record_print_summary', [
                'documents' => $documents,
            ]);
        }

        return view('pages.transaction.daily_time_record.dtr_record_print_all', [
            'documents' => $documents,
            'month' => $month,
            'year' => $year,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function evaluateAll(Request $request): JsonResponse
    {
        $branch = $request->filled('branch') ? (int) $request->branch : null;
        $department = $request->filled('department') ? (int) $request->department : null;
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $employees = $this->employeeBaseQuery($branch, $department)->get(['id', 'dtrid']);

        DB::beginTransaction();
        try {
            $this->dtrEvaluationService->evaluate([
                'employees' => $employees,
                'from' => $from,
                'to' => $to,
            ]);

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Evaluated DTR records for employee scope: branch=%s, department=%s, period=%s, range=%s to %s, employee_count=%d.',
                    $this->formatBranchReference($branch),
                    $this->formatDepartmentReference($department),
                    $this->formatPeriodLabel(str_pad((string) $month, 2, '0', STR_PAD_LEFT), (string) $year, $cutoff),
                    $this->formatAuditValue($from),
                    $this->formatAuditValue($to),
                    $employees->count()
                )
            );

            return response()->json([
                'status' => true,
                'message' => 'DTR evaluation completed.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Evaluate All DTR failed', ['message' => $e->getMessage()]);

            return response()->json([
                'status' => false,
                'message' => 'DTR evaluation failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function evaluatePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', 'in:1,2,3'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);

        $branch = filled($validated['branch'] ?? null) ? (int) $validated['branch'] : null;
        $department = filled($validated['department'] ?? null) ? (int) $validated['department'] : null;
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $cutoff = (string) (int) $validated['cutoff'];
        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );
        $employeeIds = $this->employeeBaseQuery($branch, $department)
            ->get(['id'])
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'employee_ids' => $employeeIds,
                'employee_count' => $employeeIds->count(),
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function evaluateBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', 'in:1,2,3'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
            'employee_ids' => ['required', 'array', 'min:1', 'max:5'],
            'employee_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $branch = filled($validated['branch'] ?? null) ? (int) $validated['branch'] : null;
        $department = filled($validated['department'] ?? null) ? (int) $validated['department'] : null;
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $cutoff = (string) (int) $validated['cutoff'];
        $requestedIds = array_values(array_map('intval', $validated['employee_ids']));
        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $validated['base_from'] ?? null,
            $validated['base_to'] ?? null
        );

        $employees = $this->employeeBaseQuery($branch, $department)
            ->whereIn('id', $requestedIds)
            ->get(['id', 'dtrid']);

        if ($employees->count() !== count($requestedIds)) {
            return response()->json([
                'status' => false,
                'message' => 'The selected employee list changed or no longer matches these filters. Restart Evaluate Raw Logs to refresh the employee list.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $this->dtrEvaluationService->evaluate([
                'employees' => $employees,
                'from' => $from,
                'to' => $to,
            ]);

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Evaluated DTR batch: branch=%s, department=%s, period=%s, range=%s to %s, employee_count=%d.',
                    $this->formatBranchReference($branch),
                    $this->formatDepartmentReference($department),
                    $this->formatPeriodLabel(str_pad((string) $month, 2, '0', STR_PAD_LEFT), (string) $year, $cutoff),
                    $this->formatAuditValue($from),
                    $this->formatAuditValue($to),
                    $employees->count()
                )
            );

            return response()->json([
                'status' => true,
                'processed_count' => $employees->count(),
                'message' => sprintf('Evaluated DTR for %d employee(s).', $employees->count()),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Evaluate DTR batch failed', [
                'message' => $e->getMessage(),
                'employee_ids' => $requestedIds,
                'from' => $from,
                'to' => $to,
            ]);

            return response()->json([
                'status' => false,
                'message' => 'DTR evaluation batch failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function evaluateMonthlyAll(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        [$from, $to] = $this->calendarMonthRange($month, $year);

        if (!Schema::hasTable('schedspecial')) {
            return response()->json([
                'status' => false,
                'message' => 'schedspecial table not found.',
            ], 422);
        }

        $employees = DB::table('schedspecial as ss')
            ->join('employee as e', 'e.dtrid', '=', 'ss.emid')
            ->where('ss.lmnth', $month)
            ->where('ss.lyr', $year)
            ->whereNotNull('ss.initialized_from_weekly_at')
            ->where('e.emrem', 1)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->distinct()->get([
                'e.id',
                'e.dtrid',
            ]);

        DB::beginTransaction();
        try {
            SchedSpecial::query()
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->whereNotNull('initialized_from_weekly_at')
                ->update(['is_active' => true]);

            $this->dtrEvaluationService->evaluate([
                'employees' => $employees,
                'from' => $from,
                'to' => $to,
            ]);

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Evaluated monthly DTR records for employees with special schedules: period=%s, range=%s to %s, employee_count=%d.',
                    sprintf('%04d-%02d', $year, $month),
                    $this->formatAuditValue($from),
                    $this->formatAuditValue($to),
                    $employees->count()
                )
            );

            return response()->json([
                'status' => true,
                'message' => sprintf('Activated and evaluated %d monthly schedule(s) for %s.', $employees->count(), date('F Y', strtotime($from))),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Evaluate Monthly DTR failed', ['message' => $e->getMessage()]);

            return response()->json([
                'status' => false,
                'message' => 'Monthly DTR evaluation failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function evaluateMonthlyOne(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        return $this->setMonthlyScheduleUsage(
            (string) $validated['employee_id'],
            (int) $validated['month'],
            (int) $validated['year'],
            true
        );
    }

    public function revertMonthlyOne(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        return $this->setMonthlyScheduleUsage(
            (string) $validated['employee_id'],
            (int) $validated['month'],
            (int) $validated['year'],
            false
        );
    }

    private function setMonthlyScheduleUsage(string $dtrid, int $month, int $year, bool $activate): JsonResponse
    {
        $schedule = SchedSpecial::query()
            ->where('emid', $dtrid)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->first();
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        if (! $schedule || ! $employee) {
            return response()->json(['status' => false, 'message' => 'Monthly schedule or employee not found.'], 404);
        }

        if ($activate && $schedule->initialized_from_weekly_at === null) {
            return response()->json([
                'status' => false,
                'message' => 'Save the employee monthly schedule before evaluating it.',
            ], 422);
        }

        [$from, $to] = $this->calendarMonthRange($month, $year);

        DB::beginTransaction();
        try {
            $schedule->update(['is_active' => $activate]);
            $this->dtrEvaluationService->evaluateEmployee($dtrid, $from, $to);
            DB::commit();

            $action = $activate ? 'activated and evaluated' : 'reverted to weekly schedule and reevaluated';
            $this->logActivity(
                'update',
                sprintf(
                    'Monthly DTR schedule %s: employee=%s, period=%04d-%02d, range=%s to %s.',
                    $action,
                    $this->formatEmployeeReference($employee, $dtrid),
                    $year,
                    $month,
                    $from,
                    $to
                ),
                $employee->id
            );

            return response()->json([
                'status' => true,
                'message' => $activate
                    ? 'Monthly schedule activated and the month was evaluated.'
                    : 'Monthly schedule reverted. The month was reevaluated using the weekly schedule.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Monthly DTR schedule usage change failed', [
                'employee_id' => $dtrid,
                'month' => $month,
                'year' => $year,
                'activate' => $activate,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unable to update monthly schedule usage. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function evaluateOne(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $monthlyMode = (int) $request->input('monthly_mode', 0);

        $hasExplicitBaseRange = $request->filled('base_from') && $request->filled('base_to');

        [$from, $to] = ($monthlyMode === 1 || $hasExplicitBaseRange)
            ? $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'))
            : $this->resolveRange($month, $year, '3', null, null);

        $dtrid = (string) ($request->input('emp_id') ?: $request->input('dtrid'));
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        DB::beginTransaction();
        try {
            $this->dtrEvaluationService->evaluateEmployee($dtrid, $from, $to);

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Evaluated employee DTR records: employee=%s, range=%s to %s, mode=%s.',
                    $this->formatEmployeeReference($employee, $dtrid),
                    $this->formatAuditValue($from),
                    $this->formatAuditValue($to),
                    $monthlyMode === 1 ? 'monthly_range' : 'one_month'
                ),
                $employee?->id
            );

            return response()->json([
                'status' => true,
                'message' => 'Individual DTR evaluation completed.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Evaluate One DTR failed', ['message' => $e->getMessage()]);

            return response()->json([
                'status' => false,
                'message' => 'Individual DTR evaluation failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function evaluateOtOne(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';

        [$from, $to] = $this->resolveRange($month, $year, $cutoff, null, null);
        $dtrid = (string) ($request->input('emp_id') ?: $request->input('dtrid'));
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        DB::beginTransaction();
        try {
            $this->dtrOtEvaluationService->evaluateEmployeeOt($dtrid, $from, $to);

            DB::commit();

            $this->logActivity(
                'update',
                sprintf(
                    'Evaluated employee overtime from DTR records: employee=%s, range=%s to %s.',
                    $this->formatEmployeeReference($employee, $dtrid),
                    $this->formatAuditValue($from),
                    $this->formatAuditValue($to)
                ),
                $employee?->id
            );

            return response()->json([
                'status' => true,
                'message' => 'Individual OT evaluation completed.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Evaluate OT One failed', ['message' => $e->getMessage()]);

            return response()->json([
                'status' => false,
                'message' => 'Individual OT evaluation failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    private function resolveLegacyLeaveBalancesForDtrRecord(string $dtrid, int $employeeId, int $requestedYear, int $requestedMonth): array
    {
        if (!Schema::hasTable('emleaverec')) {
            return [0.0, 0.0, 0.0];
        }

        $candidateYears = array_values(array_unique([(int) now()->format('Y'), $requestedYear]));
        $candidateMonths = array_values(array_unique([(int) now()->format('m'), $requestedMonth]));
        $candidateIds = array_values(array_unique(array_filter([$dtrid, (string) $employeeId], fn ($v) => (string) $v !== '')));

        foreach ($candidateYears as $year) {
            foreach ($candidateIds as $candidateId) {
                $base = DB::table('emleaverec')
                    ->where('emid', $candidateId)
                    ->where('yrleave', $year)
                    ->first();

                if (!$base) {
                    continue;
                }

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
                            ->where('emdtrid', $candidateId)
                            ->where('yrlv', $year)
                            ->first();

                        $sumSl = (float) ($used->slcon ?? 0);
                        $sumVl = (float) ($used->vlcon ?? 0);
                    }

                    $remTotal = max(0, $rtotalleave - ($sumSl + $sumVl));
                    $remSl = max(0, $rtotleavsl - $sumSl);
                    $remVl = max(0, $rtotleavvl - $sumVl);

                    return [
                        round($remTotal, 3),
                        round($remSl, 3),
                        round($remVl, 3),
                    ];
                }
            }
        }

        return [0.0, 0.0, 0.0];
    }

    private function resolveEmployeeScheduleRow(int $employeeId, string $date): array
    {
        $dayMap = [
            'Mon' => 1,
            'Tue' => 2,
            'Wed' => 3,
            'Thu' => 4,
            'Fri' => 5,
            'Sat' => 6,
            'Sun' => 7,
        ];

        $dow = date('D', strtotime($date));
        $sday = $dayMap[$dow] ?? null;

        $row = EmSched::effectiveWeeklySchedule($employeeId, $date)->firstWhere('sday', $sday);

        return [
            'sinam' => (string) ($row->sinam ?? '00:00:00'),
            'soutam' => (string) ($row->soutam ?? '00:00:00'),
            'sinpm' => (string) ($row->sinpm ?? '00:00:00'),
            'soutpm' => (string) ($row->soutpm ?? '00:00:00'),
        ];
    }

    private function computeAdjustmentLate(?string $actual, string $official): int
    {
        $actual = trim((string) $actual);
        $official = trim((string) $official);

        if ($official === '' || substr($official, 0, 2) < 1) {
            return 0;
        }

        if ($actual === '') {
            return 120;
        }

        $diff = (int) floor((strtotime($this->normalizeTime($actual)) - strtotime($official)) / 60);
        if ($diff < 1) {
            return 0;
        }

        return $diff === 240 ? 120 : $diff;
    }

    private function computeAdjustmentUnder(?string $actual, string $official): int
    {
        $actual = trim((string) $actual);
        $official = trim((string) $official);

        if ($official === '' || substr($official, 0, 2) < 1) {
            return 0;
        }

        if ($actual === '') {
            return 120;
        }

        $diff = (int) floor((strtotime($official) - strtotime($this->normalizeTime($actual))) / 60);
        if ($diff < 1) {
            return 0;
        }

        return $diff === 240 ? 120 : $diff;
    }

    private function legacyOtHoursFromMinutes(int $minutes): float
    {
        if ($minutes <= 0) {
            return 0.0;
        }

        $hour = intdiv($minutes, 60);
        $min = $minutes % 60;

        if ($hour > 0) {
            return (float) ($hour . '.' . $min);
        }

        if ($min > 0) {
            return (float) ('0.' . $min);
        }

        return 0.0;
    }

    private function resolveOtRatePercent(string $dtrid, string $date): float
    {
        $rate = Ovtimerec::query()
            ->where('dtremid', $dtrid)
            ->where('ddate', $date)
            ->value('ratehr');

        if ($rate !== null) {
            return (float) $rate;
        }

        $rate = Ovtimeset::query()
            ->where('dtremid', $dtrid)
            ->where('ddate', $date)
            ->value('ratehr');

        return $rate !== null ? (float) $rate : 0.0;
    }

    public function latePostHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'in:1,2,3'],
            'base_from' => ['required', 'date'],
            'base_to' => ['required', 'date', 'after_or_equal:base_from'],
        ]);
        $dtrid = (string) $validated['dtrid'];

        if ($dtrid === '') {
            return response()->json(['data' => ['list' => []]]);
        }

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        $allocationHistory = $employee === null
            ? []
            : $this->minuteAllocations->allocationHistory(
                $employee,
                (string) $validated['base_from'],
                (string) $validated['base_to'],
                null,
                null,
                null,
            );
        $allocationSourcePostIds = $employee === null
            ? []
            : $this->minuteAllocations->allocationSourcePostIds(
                $employee,
                (string) $validated['base_from'],
                (string) $validated['base_to'],
                null,
                null,
                null,
            );
        $allocationHistory = array_values(array_filter(
            $allocationHistory,
            static fn (array $row): bool => ($row['status'] ?? 'active') === 'active'
        ));

        $rows = collect();
        if (Schema::hasTable('laterecordpost')) {
            $rows = DB::table('laterecordpost as lrp')
                ->leftJoin('emlatededuc as eld', function ($join) {
                    $join->on('eld.emdtrid', '=', 'lrp.emid')
                        ->on('eld.paymon', '=', 'lrp.recmon')
                        ->on('eld.payyr', '=', 'lrp.recyr')
                        ->on('eld.paytype', '=', 'lrp.rtype')
                        ->on('eld.basedatefr', '=', 'lrp.basedatefr')
                        ->on('eld.basedateto', '=', 'lrp.basedateto');
                })
                ->selectRaw('MIN(lrp.id) as id, lrp.emid, COALESCE(SUM(lrp.nolate),0) as total_posted, lrp.recmon, lrp.recyr, lrp.rtype, lrp.crtype, lrp.basedatefr, lrp.basedateto, MAX(eld.paymonpost) as postmon, MAX(eld.payyrpost) as postyr, MAX(eld.paytypepost) as posttype')
                ->where('lrp.emid', $dtrid)
                ->where('lrp.recmon', str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT))
                ->where('lrp.recyr', (string) $validated['year'])
                ->where('lrp.rtype', (string) $validated['cutoff'])
                ->whereDate('lrp.basedatefr', $validated['base_from'])
                ->whereDate('lrp.basedateto', $validated['base_to'])
                ->when($allocationSourcePostIds !== [], fn ($query) => $query->whereNotIn('lrp.id', $allocationSourcePostIds))
                ->groupBy('lrp.emid', 'lrp.recmon', 'lrp.recyr', 'lrp.rtype', 'lrp.crtype', 'lrp.basedatefr', 'lrp.basedateto')
                ->orderByDesc('lrp.recyr')
                ->orderByDesc('lrp.recmon')
                ->orderByDesc('lrp.rtype')
                ->get();
        }

        $legacyList = $rows->values()->map(function ($row, int $index) {
            $sourcePeriod = sprintf('%s/%s - %s', $row->recyr, str_pad((string) $row->recmon, 2, '0', STR_PAD_LEFT), $this->cutoffLabel((string) $row->rtype));
            $hasPostPeriod = trim((string) ($row->postmon ?? '')) !== ''
                && trim((string) ($row->postyr ?? '')) !== ''
                && trim((string) ($row->posttype ?? '')) !== '';
            $postPeriod = $hasPostPeriod
                ? sprintf('%s/%s - %s', $row->postyr, str_pad((string) $row->postmon, 2, '0', STR_PAD_LEFT), $this->cutoffLabel((string) $row->posttype))
                : $sourcePeriod;

            return [
                'id' => (int) $row->id,
                'no' => $index + 1,
                'period' => $postPeriod,
                'source_period' => $sourcePeriod,
                'post_period' => $postPeriod,
                'late' => $this->gdayhrmin((int) ($row->total_posted ?? 0)),
                'remark' => ((int) $row->crtype === 2) ? 'Leave Credit' : 'Salary',
                'recmon' => (string) $row->recmon,
                'recyr' => (string) $row->recyr,
                'rtype' => (string) $row->rtype,
                'crtype' => (string) $row->crtype,
                'basedatefr' => (string) $row->basedatefr,
                'basedateto' => (string) $row->basedateto,
            ];
        });

        $allocationList = collect($allocationHistory)->map(function (array $row, int $index): array {
            $postPeriod = sprintf(
                '%s/%s - %s',
                $row['credit_year'],
                str_pad((string) $row['credit_month'], 2, '0', STR_PAD_LEFT),
                $this->cutoffLabel((string) $row['credit_cutoff'])
            );

            return [
                'id' => (int) $row['id'],
                'no' => $index + 1,
                'history_type' => 'allocation',
                'batch_fingerprint' => $row['batch_fingerprint'],
                'period' => $postPeriod,
                'source_period' => sprintf('%s/%s - %s', $row['credit_year'], str_pad((string) $row['credit_month'], 2, '0', STR_PAD_LEFT), $this->cutoffLabel((string) $row['credit_cutoff'])),
                'post_period' => $postPeriod,
                'late' => $this->gdayhrmin((int) $row['allocated_minutes']),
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
                'basedatefr' => $row['base_from'],
                'basedateto' => $row['base_to'],
                'source_breakdown' => $row['source_breakdown'],
            ];
        });

        $list = $legacyList->concat($allocationList)->values()->map(function (array $row, int $index): array {
            $row['no'] = $index + 1;

            return $row;
        });

        return response()->json(['data' => ['list' => $list]]);
    }

    public function deleteLatePostHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required'],
            'recmon' => ['required'],
            'recyr' => ['required'],
            'rtype' => ['required'],
            'crtype' => ['required'],
            'base_from' => ['required', 'date'],
            'base_to' => ['required', 'date', 'after_or_equal:base_from'],
            'batch_fingerprint' => ['nullable', 'string', 'size:64'],
        ]);
        $dtrid = (string) $validated['dtrid'];
        $recmon = str_pad((string) $validated['recmon'], 2, '0', STR_PAD_LEFT);
        $recyr = (string) $validated['recyr'];
        $rtype = (string) $validated['rtype'];
        $crtype = (string) $validated['crtype'];
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();

        DB::transaction(function () use ($validated) {
            $dtrid = (string) $validated['dtrid'];
            $recmon = str_pad((string) $validated['recmon'], 2, '0', STR_PAD_LEFT);
            $recyr = (string) $validated['recyr'];
            $rtype = (string) $validated['rtype'];
            $crtype = (string) $validated['crtype'];
            $basefrom = (string) $validated['base_from'];
            $baseto = (string) $validated['base_to'];
            $batchFingerprint = trim((string) ($validated['batch_fingerprint'] ?? ''));
            $employee = EmployeeModel::query()->where('dtrid', $dtrid)->lockForUpdate()->first();

            $ids = DB::table('laterecordpost')
                ->where('emid', $dtrid)
                ->where('recmon', $recmon)
                ->where('recyr', $recyr)
                ->where('rtype', $rtype)
                ->where('crtype', $crtype)
                ->whereDate('basedatefr', $basefrom)
                ->whereDate('basedateto', $baseto)
                ->pluck('id')
                ->all();

            if ($batchFingerprint !== '' && $employee !== null) {
                $batchIds = $this->minuteAllocations->allocationBatchSourcePostIds($employee, $batchFingerprint, true);
                if ($batchIds !== []) {
                    $ids = $batchIds;
                }
            }

            if ($crtype === '1') {
                foreach ($ids as $salaryPostId) {
                    $this->minuteAllocations->deleteForSalaryPost((int) $salaryPostId);
                }
            }
            if ($crtype === '2') {
                $this->minuteAllocations->deleteForLeaveSourcePosts(
                    array_map('intval', $ids)
                );
            }

            if ($crtype === '1' && Schema::hasTable('emlatededuc')) {
                $sourcePosts = $batchFingerprint !== '' && $ids !== []
                    ? DB::table('laterecordpost')
                        ->whereIn('id', $ids)
                        ->get(['recmon', 'recyr', 'rtype', 'basedatefr', 'basedateto'])
                    : collect();

                if ($sourcePosts->isEmpty()) {
                    DB::table('emlatededuc')
                        ->where('emdtrid', $dtrid)
                        ->where('paymon', $recmon)
                        ->where('payyr', $recyr)
                        ->where('paytype', $rtype)
                        ->whereDate('basedatefr', $basefrom)
                        ->whereDate('basedateto', $baseto)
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

            if ($crtype === '2' && Schema::hasTable('leavecreditrec') && !empty($ids)) {
                DB::table('leavecreditrec')
                    ->where('emdtrid', $dtrid)
                    ->whereIn('recid', $ids)
                    ->where('typerec', 5)
                    ->delete();
            }

            $deleteQuery = DB::table('laterecordpost');
            if ($batchFingerprint !== '' && $ids !== []) {
                $deleteQuery->whereIn('id', $ids);
            } else {
                $deleteQuery
                    ->where('emid', $dtrid)
                    ->where('recmon', $recmon)
                    ->where('recyr', $recyr)
                    ->where('rtype', $rtype)
                    ->where('crtype', $crtype)
                    ->whereDate('basedatefr', $basefrom)
                    ->whereDate('basedateto', $baseto);
            }
            $deleteQuery->delete();
        });

        $this->logActivity(
            'delete',
            sprintf(
                'Deleted posted late history: employee=%s, source_period=%s, post_type=%s.',
                $this->formatEmployeeReference($employee, $dtrid),
                $this->formatPeriodLabel($recmon, $recyr, $rtype),
                $crtype === '2' ? 'Leave Credit' : 'Salary'
            ),
            $employee?->id
        );

        return response()->json(['status' => true, 'message' => 'Posted late record deleted successfully.']);
    }

    public function otPostHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid' => ['required', 'string'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'in:1,2,3'],
            'base_from' => ['nullable', 'date'],
            'base_to' => ['nullable', 'date', 'after_or_equal:base_from'],
        ]);
        $dtrid = (string) $validated['dtrid'];

        if ($dtrid === '' || !Schema::hasTable('emotadd')) {
            return response()->json(['data' => ['list' => []]]);
        }

        $select = [
            'eo.id',
            'eo.monot',
            'eo.yrot',
            'eo.typeot',
            'eo.paymon',
            'eo.payyr',
            'eo.paytype',
            'eo.payeeamt',
            'eo.benid',
            'b.code as benefit_code',
            'b.name as benefit_name',
            'b.ratebeni as benefit_rate',
        ];
        foreach (['basedatefr', 'basedateto', 'ot_date', 'ot_time_from', 'ot_time_to'] as $column) {
            if (Schema::hasColumn('emotadd', $column)) {
                $select[] = 'eo.' . $column;
            }
        }

        $query = DB::table('emotadd as eo')
            ->leftJoin('benefit as b', 'b.id', '=', 'eo.benid')
            ->where('eo.emdtrid', $dtrid)
            ->orderByDesc('eo.yrot')
            ->orderByDesc('eo.monot')
            ->orderByDesc('eo.typeot');

        if (!empty($validated['month'])) {
            $query->where('eo.monot', str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT));
        }
        if (!empty($validated['year'])) {
            $query->where('eo.yrot', (string) $validated['year']);
        }
        if (!empty($validated['cutoff'])) {
            $query->where('eo.typeot', (string) $validated['cutoff']);
        }
        if (!empty($validated['base_from']) && !empty($validated['base_to'])) {
            $this->scopePostedOtToDateRange(
                $query,
                (string) $validated['base_from'],
                (string) $validated['base_to'],
                'eo.'
            );
        } else {
            if (Schema::hasColumn('emotadd', 'basedatefr') && !empty($validated['base_from'])) {
                $query->whereDate('eo.basedatefr', $validated['base_from']);
            }
            if (Schema::hasColumn('emotadd', 'basedateto') && !empty($validated['base_to'])) {
                $query->whereDate('eo.basedateto', $validated['base_to']);
            }
        }

        $rows = $query->get($select);
        $sourceRows = [];
        $usedSourceRows = [];
        if (!empty($validated['month']) && !empty($validated['year']) && !empty($validated['cutoff'])) {
            [$sourceFrom, $sourceTo] = $this->resolveRange(
                (int) $validated['month'],
                (int) $validated['year'],
                (string) $validated['cutoff'],
                $validated['base_from'] ?? null,
                $validated['base_to'] ?? null
            );
            $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
            if ($employee) {
                $sourceRows = $this->buildOtPostingRows(
                    $dtrid,
                    $sourceFrom,
                    $sourceTo,
                    $this->resolveEmployeeRates((int) $employee->id)['hourly']
                )['rows'] ?? [];
            }
        }

        $list = $rows->values()->map(function ($row, int $index) use ($sourceRows, &$usedSourceRows) {
            $otDate = (string) ($row->ot_date ?? '');
            $timeFrom = (string) ($row->ot_time_from ?? '');
            $timeTo = (string) ($row->ot_time_to ?? '');

            if ($otDate === '' || $timeFrom === '' || $timeTo === '') {
                foreach ($sourceRows as $sourceIndex => $sourceRow) {
                    if (isset($usedSourceRows[$sourceIndex])) {
                        continue;
                    }

                    $benefitRate = (float) ($row->benefit_rate ?? $sourceRow['rate_percent'] ?? 0);
                    $legacyAmount = round(
                        (float) ($sourceRow['hours'] ?? 0)
                        * (float) ($sourceRow['rate_per_hour'] ?? 0)
                        * ($benefitRate / 100),
                        2
                    );
                    $postedAmount = round((float) ($row->payeeamt ?? 0), 2);
                    $currentAmount = round((float) ($sourceRow['total'] ?? 0), 2);

                    if (abs($legacyAmount - $postedAmount) <= 0.01 || abs($currentAmount - $postedAmount) <= 0.01) {
                        $usedSourceRows[$sourceIndex] = true;
                        $otDate = $otDate !== '' ? $otDate : (string) ($sourceRow['date'] ?? '');
                        $timeFrom = $timeFrom !== '' ? $timeFrom : (string) ($sourceRow['time_from'] ?? '');
                        $timeTo = $timeTo !== '' ? $timeTo : (string) ($sourceRow['time_to'] ?? '');
                        break;
                    }
                }
            }

            return [
                'id' => (int) $row->id,
                'no' => $index + 1,
                'source_period' => sprintf('%s/%s - %s', $row->yrot, str_pad((string) $row->monot, 2, '0', STR_PAD_LEFT), $this->cutoffLabel((string) $row->typeot)),
                'post_period' => sprintf('%s/%s - %s', $row->payyr, str_pad((string) $row->paymon, 2, '0', STR_PAD_LEFT), $this->cutoffLabel((string) $row->paytype)),
                'total' => number_format((float) ($row->payeeamt ?? 0), 2),
                'benefit' => trim(((string) ($row->benefit_code ?? '')) . (((string) ($row->benefit_name ?? '')) !== '' ? ' - ' . $row->benefit_name : '')),
                'ot_date' => $otDate,
                'time_from' => $timeFrom,
                'time_to' => $timeTo,
                'base_from' => (string) ($row->basedatefr ?? ''),
                'base_to' => (string) ($row->basedateto ?? ''),
            ];
        });

        return response()->json(['data' => ['list' => $list]]);
    }

    public function deleteOtPostHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
        ]);
        $postRow = DB::table('emotadd')
            ->where('id', (int) $validated['id'])
            ->first();
        $employee = null;

        if ($postRow?->emid) {
            $employee = EmployeeModel::query()->where('id', (int) $postRow->emid)->first();
        } elseif ($postRow?->emdtrid) {
            $employee = EmployeeModel::query()->where('dtrid', (string) $postRow->emdtrid)->first();
        }

        DB::table('emotadd')->where('id', (int) $validated['id'])->delete();

        $this->logActivity(
            'delete',
            sprintf(
                'Deleted posted overtime history: id=%d, employee=%s, source_period=%s, post_period=%s, benefit=%s, amount=%s.',
                (int) $validated['id'],
                $this->formatEmployeeReference($employee, (string) ($postRow->emdtrid ?? '')),
                $postRow ? $this->formatPeriodLabel((string) $postRow->monot, (string) $postRow->yrot, (string) $postRow->typeot) : 'Unknown',
                $postRow ? $this->formatPeriodLabel((string) $postRow->paymon, (string) $postRow->payyr, (string) $postRow->paytype) : 'Unknown',
                $postRow ? $this->formatBenefitReference(!empty($postRow->benid) ? (int) $postRow->benid : null) : 'Unknown',
                $this->formatDecimal((float) ($postRow->payeeamt ?? 0))
            ),
            $employee?->id
        );

        return response()->json(['status' => true, 'message' => 'Posted OT record deleted successfully.']);
    }

    private function employeeBaseQuery(?int $branch, ?int $department)
    {
        return EmployeeModel::query()
            ->select([
                'id',
                'dtrid',
                'ecode',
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
            ->orderBy('mname');
    }

    private function resolveDtrTable(): ?string
    {
        if (Schema::hasTable('dtrrec')) {
            return 'dtrrec';
        }

        if (Schema::hasTable('dtrrecord')) {
            return 'dtrrecord';
        }

        return null;
    }

    private function resolveDtrPrintTable(): ?string
    {
        if (Schema::hasTable('dtrrecprint')) {
            return 'dtrrecprint';
        }

        return $this->resolveDtrTable();
    }

    private function resolveOtPostTable(): ?string
    {
        foreach (['otpost', 'ovtimepost', 'ovtimesetpost', 'otbenefitpost'] as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }

        return null;
    }

    private function buildCsForm48Data(EmployeeModel $employee, int $month, int $year, string $from, string $to): array
    {
        $rangeStart = new \DateTime($from);
        $rangeEnd = new \DateTime($to);
        if ($rangeEnd < $rangeStart) {
            [$rangeStart, $rangeEnd] = [$rangeEnd, $rangeStart];
        }
        $spansMultipleMonths = $rangeStart->format('Y-m') !== $rangeEnd->format('Y-m');

        $printTable = $this->resolveDtrPrintTable();
        $printMap = [];
        $dtrRecordDates = [];

        if (Schema::hasTable('dtrrec')) {
            $recordDates = DB::table('dtrrec')
                ->where('emid', (string) $employee->dtrid)
                ->whereBetween('dtrdate', [$from, $to])
                ->pluck('dtrdate');
            foreach ($recordDates as $recordDate) {
                $dtrRecordDates[date('Y-m-d', strtotime((string) $recordDate))] = true;
            }
        }

        if ($printTable) {
            $dateColumn = $this->firstExistingColumn($printTable, ['dtrdate', 'ddate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn($printTable, ['emid', 'emdtrid']);

            if ($dateColumn && $employeeColumn) {
                $printRows = DB::table($printTable)
                    ->where($employeeColumn, $employee->dtrid)
                    ->whereBetween($dateColumn, [$from, $to])
                    ->orderBy($dateColumn)
                    ->get([
                        DB::raw("{$dateColumn} as dtrdate"),
                        DB::raw($this->safeColumnSql($printTable, 'amin')),
                        DB::raw($this->safeColumnSql($printTable, 'amout')),
                        DB::raw($this->safeColumnSql($printTable, 'pmin')),
                        DB::raw($this->safeColumnSql($printTable, 'pmout')),
                        DB::raw($this->safeColumnSql($printTable, 'otin')),
                        DB::raw($this->safeColumnSql($printTable, 'otout')),
                        DB::raw($this->safeColumnSql($printTable, 'otdtr')),
                    ]);

                foreach ($printRows as $row) {
                    $printMap[$row->dtrdate] = $row;
                }
            }
        }

        $approvedObMap = [];
        if (Schema::hasTable('obtimerec')) {
            $approvedObQuery = DB::table('obtimerec as obr')
                ->where('obr.emdtrid', $employee->dtrid)
                ->where('obr.typerec', 1)
                ->whereBetween('obr.ddate', [$from, $to]);
            if (Schema::hasTable('obtime')) {
                $approvedObQuery->leftJoin('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
                    ->where(function ($query) {
                        $query->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
                    });
            } else {
                $approvedObQuery->where('obr.obtype', 1);
            }
            $approvedObRows = $approvedObQuery->get([
                'obr.ddate',
                'obr.tinam',
                'obr.toutam',
                'obr.tinpm',
                'obr.toutpm',
            ]);

            foreach ($approvedObRows as $row) {
                $date = date('Y-m-d', strtotime((string) $row->ddate));
                $hasAm = $this->hasOfficialBusinessTimePair($row->tinam ?? null, $row->toutam ?? null);
                $hasPm = $this->hasOfficialBusinessTimePair($row->tinpm ?? null, $row->toutpm ?? null);
                $current = $approvedObMap[$date] ?? ['full' => false, 'am' => false, 'pm' => false];

                // Multiple approved OB rows may cover the two halves of the
                // same date. Merge them before deciding whether the date is
                // a full-day or half-day OB.
                if (!$hasAm && !$hasPm) {
                    $current['full'] = true;
                } else {
                    $current['am'] = $current['am'] || $hasAm;
                    $current['pm'] = $current['pm'] || $hasPm;
                    $current['full'] = $current['full'] || ($current['am'] && $current['pm']);
                }

                $approvedObMap[$date] = $current;
            }
        }

        $approvedTravelPassDates = [];
        if (Schema::hasTable('obtimerec')
            && Schema::hasTable('obtime')
            && Schema::hasColumn('obtime', 'travel_pass_id')) {
            $approvedTravelPassRows = DB::table('obtimerec as obr')
                ->join('obtime as ob', 'ob.id', '=', 'obr.obtimeid')
                ->where('obr.emdtrid', $employee->dtrid)
                ->where(function ($query) {
                    $query->where('obr.obtype', 1)->orWhere('ob.obtype', 1);
                })
                ->whereNotNull('ob.travel_pass_id')
                ->whereBetween('obr.ddate', [$from, $to])
                ->get(['obr.ddate']);

            foreach ($approvedTravelPassRows as $row) {
                $approvedTravelPassDates[date('Y-m-d', strtotime((string) $row->ddate))] = true;
            }
        }

        $holidayMap = [];
        if (Schema::hasTable('holiday')) {
            Holiday::query()
                ->whereBetween('ddate', [$from, $to])
                ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
                ->orderByDesc('branchhol')
                ->get(['ddate', 'title', 'holiday_type', 'pay_percentage'])
                ->each(function (Holiday $holiday) use (&$holidayMap): void {
                    $date = date('Y-m-d', strtotime((string) $holiday->ddate));
                    // A branch-specific rule wins over the national rule. The
                    // query is ordered that way, so do not overwrite it.
                    $holidayMap[$date] ??= $holiday;
                });
        }

        $evalMap = [];
        $approvedOtDetailMap = $this->loadApprovedOtDetailMap($employee->dtrid, $from, $to);
        if (Schema::hasTable('evaltime')) {
            $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
            $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

            if ($dateColumn && $employeeColumn) {
                $evalRows = EvalTime::query()
                    ->backedByFinalDtr()
                    ->latestPerEmployeeDate()
                    ->selectRaw("
                        {$dateColumn} as ddate,
                        COALESCE(nlateam,0) as nlateam,
                        COALESCE(nlateoutam,0) as nlateoutam,
                        COALESCE(nlatepm,0) as nlatepm,
                        COALESCE(nlateoutpm,0) as nlateoutpm,
                        " . ($otColumn ? "COALESCE({$otColumn},0)" : '0') . " as otime
                    ")
                    ->where($employeeColumn, $employee->dtrid)
                    ->whereBetween($dateColumn, [$from, $to])
                    ->orderBy('id')
                    ->get();

                foreach ($evalRows as $row) {
                    $evalDate = $row->ddate instanceof \DateTimeInterface
                        ? $row->ddate->format('Y-m-d')
                        : date('Y-m-d', strtotime((string) $row->ddate));
                    $evalMap[$evalDate] = $row;
                }
            }
        }

        $otRemarksMap = [];
        $otBenefitCodesMap = [];
        $processedOtDates = [];
        if (Schema::hasTable('ovtimerec')) {
            $otRemarks = Ovtimerec::query()
                ->with('benefit:id,code,name')
                ->where('dtremid', $employee->dtrid)
                ->whereBetween('ddate', [$from, $to])
                ->orderBy('id')
                ->get();

            foreach ($otRemarks->groupBy(fn ($row) => date('Y-m-d', strtotime((string) $row->ddate))) as $date => $records) {
                $processedOtDates[$date] = true;
                $labels = $records->map(function ($record) {
                    $benefit = $record->benefit;
                    if (!$benefit) {
                        return '';
                    }

                    return trim(($benefit->code ? $benefit->code . ' - ' : '') . ($benefit->name ?? ''));
                })->filter()->unique()->values()->all();

                $otRemarksMap[$date] = implode('; ', $labels);
                $otBenefitCodesMap[$date] = $records
                    ->map(fn ($record) => strtoupper(trim((string) ($record->benefit?->code ?? ''))))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $totalLate = 0;
        $totalLateAm = 0;
        $totalLatePm = 0;
        $totalUndertimeAm = 0;
        $totalUndertimePm = 0;

        foreach ($evalMap as $evalDate => $evalRow) {
            $normalizedEvalDate = date('Y-m-d', strtotime((string) $evalDate));

            // Approved OB is a DTR notation; biometric punches still determine
            // late and undertime. Travel Pass remains an authorized absence.
            if (isset($approvedTravelPassDates[$normalizedEvalDate])) {
                continue;
            }

            $evalLateAm = (int) ($evalRow->nlateam ?? 0);
            $evalLateOutAm = (int) ($evalRow->nlateoutam ?? 0);
            $evalLatePm = (int) ($evalRow->nlatepm ?? 0);
            $evalLateOutPm = (int) ($evalRow->nlateoutpm ?? 0);

            $printRow = $printMap[$normalizedEvalDate] ?? null;
            $obCoverage = $approvedObMap[$normalizedEvalDate] ?? null;
            $noonHourHalfDay = $this->isNoonHourAfternoonPair(
                $printRow->pmin ?? null,
                $printRow->pmout ?? null
            )
                && ! isset($approvedTravelPassDates[$normalizedEvalDate])
                && ! ($obCoverage && ($obCoverage['full'] || $obCoverage['am'] || $obCoverage['pm']))
                && ! isset($holidayMap[$normalizedEvalDate]);
            if ($noonHourHalfDay) {
                $evalLatePm = 0;
                $evalLateOutPm = 0;
            }

            // Keep arrival lateness separate from early departure. The
            // nlateout fields are undertime and must not inflate late totals.
            $totalLateAm += $evalLateAm;
            $totalLatePm += $evalLatePm;
            $totalUndertimeAm += $evalLateOutAm;
            $totalUndertimePm += $evalLateOutPm;
        }

        $totalLate = $totalLateAm + $totalLatePm;

        $days = [];
        $calculatedTotalOt = 0;
        $period = new \DatePeriod(
            clone $rangeStart,
            new \DateInterval('P1D'),
            (clone $rangeEnd)->modify('+1 day')
        );

        foreach ($period as $dateCursor) {
            $date = $dateCursor->format('Y-m-d');
            $printRow = $printMap[$date] ?? null;
            $evalRow = $evalMap[$date] ?? null;

            $lateAm = 0;
            $latePm = 0;
            $undertimeAm = 0;
            $undertimePm = 0;

            if ($evalRow) {
                $lateAm = (int) ($evalRow->nlateam ?? 0);
                $latePm = (int) ($evalRow->nlatepm ?? 0);
                $undertimeAm = (int) ($evalRow->nlateoutam ?? 0);
                $undertimePm = (int) ($evalRow->nlateoutpm ?? 0);
            }

            $lateMinutes = $lateAm + $latePm;
            $undertimeMinutes = $undertimeAm + $undertimePm;

            $ob = $approvedObMap[$date] ?? null;
            $noonHourHalfDay = $this->isNoonHourAfternoonPair(
                $printRow->pmin ?? null,
                $printRow->pmout ?? null
            )
                && ! isset($approvedTravelPassDates[$date])
                && ! ($ob && ($ob['full'] || $ob['am'] || $ob['pm']))
                && ! isset($holidayMap[$date]);
            if ($noonHourHalfDay) {
                $latePm = 0;
                $undertimePm = 0;
                $lateMinutes = $lateAm;
                $undertimeMinutes = $undertimeAm;
            }

            if (isset($approvedTravelPassDates[$date])) {
                $lateAm = 0;
                $latePm = 0;
                $undertimeAm = 0;
                $undertimePm = 0;
                $lateMinutes = 0;
                $undertimeMinutes = 0;
            }

            $otMinutes = 0;
            if (isset($processedOtDates[$date])) {
                $finalDtrOtMinutes = $this->finalDtrOtMinutes($printRow);
                $otMinutes = $finalDtrOtMinutes ?? (int) ($evalRow->otime ?? 0);
                if ($finalDtrOtMinutes === null && $otMinutes <= 0 && isset($approvedOtDetailMap[$date])) {
                    $otMinutes = (int) ($approvedOtDetailMap[$date]['minutes'] ?? 0);
                }
                if ($finalDtrOtMinutes === null && $otMinutes <= 0 && $printRow && ! empty($printRow->otdtr)) {
                    $otMinutes = $this->parseDurationMinutes($printRow->otdtr);
                }
            }

            $schedule = $this->scheduleResolver->resolve($employee, $date);
            $isRestDay = (bool) $schedule['is_rest_day'];
            $holidayCode = $this->dtrHolidayCode($holidayMap[$date] ?? null);

            // Once HR processes OT, the selected benefit is the authoritative
            // payroll classification. RH-OT is not a rest-day benefit;
            // RH-RD-OT explicitly is. The schedule remains the fallback when
            // there is no processed benefit code.
            [$otHolidayCode, $otIsRestDay] = $this->resolveDtrOtClassification(
                $otBenefitCodesMap[$date] ?? [],
                $holidayCode,
                $isRestDay
            );

            $calculatedTotalOt += max(0, $otMinutes);
            $summaryOt = $this->formatDtrOtSummary($otMinutes, $otHolidayCode, $otIsRestDay);

            $amIn = $this->formatPrintTime($printRow->amin ?? '');
            $amOut = $this->formatPrintTime($printRow->amout ?? '');
            $pmIn = $this->formatPrintTime($printRow->pmin ?? '');
            $pmOut = $this->formatPrintTime($printRow->pmout ?? '');
            $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];

            if (isset($approvedTravelPassDates[$date])) {
                $amIn = 'TP';
                $amOut = 'TP';
                $pmIn = 'TP';
                $pmOut = 'TP';
            } elseif ($ob && ($ob['full'] || $ob['am'] || $ob['pm'])) {
                [$amIn, $amOut, $pmIn, $pmOut] = $this->applyMissingDtrHalfDayLabels(
                    $amIn,
                    $amOut,
                    $pmIn,
                    $pmOut,
                    $schedule,
                    isset($dtrRecordDates[$date])
                );

                // Keep each saved punch in its own slot. OB fills only missing
                // slots in the filed half; full-day OB applies this to both
                // halves (for example, AM punches + OB/OB in the PM).
                if ($ob['full'] || $ob['am']) {
                    [$amIn, $amOut] = $this->applyObToMissingDtrPunches($amIn, $amOut, $specialLabels);
                }
                if ($ob['full'] || $ob['pm']) {
                    [$pmIn, $pmOut] = $this->applyObToMissingDtrPunches($pmIn, $pmOut, $specialLabels);
                }
            } elseif (isset($holidayMap[$date])) {
                // On a holiday, keep real biometric punches visible. Any
                // time cell without a punch remains a holiday label instead
                // of being converted to the normal-day Half Day marker.
                $amIn = $amIn !== '' ? $amIn : 'Holiday';
                $amOut = $amOut !== '' ? $amOut : 'Holiday';
                $pmIn = $pmIn !== '' ? $pmIn : 'Holiday';
                $pmOut = $pmOut !== '' ? $pmOut : 'Holiday';
            } else {
                if ($noonHourHalfDay) {
                    // Show the PM period as a half day, not as a short PM shift.
                    $pmIn = '';
                    $pmOut = '';
                }

                [$amIn, $amOut, $pmIn, $pmOut] = $this->applyMissingDtrHalfDayLabels(
                    $amIn,
                    $amOut,
                    $pmIn,
                    $pmOut,
                    $schedule,
                    isset($dtrRecordDates[$date])
                );
            }

            $amInIsBiometric = $this->isActualDtrPunch($amIn, $specialLabels);
            $amOutIsBiometric = $this->isActualDtrPunch($amOut, $specialLabels);
            $pmInIsBiometric = $this->isActualDtrPunch($pmIn, $specialLabels);
            $pmOutIsBiometric = $this->isActualDtrPunch($pmOut, $specialLabels);

            $days[] = [
                'day' => $spansMultipleMonths ? $dateCursor->format('M j') : $dateCursor->format('j'),
                'date' => $date,
                'date_label' => $dateCursor->format('j-M'),
                'weekday' => $dateCursor->format('D'),
                'am_in' => $amIn,
                'am_out' => $amOut,
                'pm_in' => $pmIn,
                'pm_out' => $pmOut,
                'is_rest_day' => $isRestDay,
                'am_in_is_biometric' => $amInIsBiometric,
                'am_out_is_biometric' => $amOutIsBiometric,
                'pm_in_is_biometric' => $pmInIsBiometric,
                'pm_out_is_biometric' => $pmOutIsBiometric,
                'late_am' => $this->comdhm($lateAm),
                'late_pm' => $this->comdhm($latePm),
                'undertime' => $this->comdhm($undertimeMinutes),
                'summary_late' => $this->summaryDuration($lateMinutes),
                'summary_undertime' => $this->summaryDuration($undertimeMinutes),
                'summary_ot' => $summaryOt,
                'remarks' => $otRemarksMap[$date] ?? '',
            ];
        }

        return [
            'employee' => $employee,
            'employee_name_upper' => strtoupper(trim($employee->lname . ', ' . $employee->fname . ($employee->mname ? ' ' . $employee->mname : ''))),
            'month_label' => $this->formatDtrPrintRangeLabel($rangeStart, $rangeEnd),
            'days' => $days,
            'total_late' => $this->gdayhrmin($totalLate),
            'total_late_am' => $this->gdayhrmin($totalLateAm),
            'total_late_pm' => $this->gdayhrmin($totalLatePm),
            'total_undertime' => $this->gdayhrmin($totalUndertimeAm + $totalUndertimePm),
            'total_ot' => $this->ghourmin($calculatedTotalOt),
            'range_from' => $from,
            'range_to' => $to,
        ];
    }

    private function formatDtrPrintRangeLabel(\DateTime $from, \DateTime $to): string
    {
        if ($from->format('Y-m-d') === $to->format('Y-m-d')) {
            return $from->format('F j, Y');
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            return sprintf('%s %s-%s, %s', $from->format('F'), $from->format('j'), $to->format('j'), $from->format('Y'));
        }

        return $from->format('F j, Y') . ' to ' . $to->format('F j, Y');
    }

    private function loadLateMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty() || !Schema::hasTable('evaltime')) {
            return [];
        }

        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);

        if (!$dateColumn || !$employeeColumn) {
            return [];
        }

        return EvalTime::query()
            ->backedByFinalDtr()
            ->latestPerEmployeeDate()
            ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM(nlateam),0) + COALESCE(SUM(nlateoutam),0) + COALESCE(SUM(nlatepm),0) + COALESCE(SUM(nlateoutpm),0) AS nolate")
            ->whereIn($employeeColumn, $dtrIds)
            ->whereBetween($dateColumn, [$from, $to])
            ->groupBy($employeeColumn)
            ->pluck('nolate', 'emdtrid')
            ->toArray();
    }

    private function loadEvalLateDetailMap(string $dtrid, string $from, string $to): array
    {
        if (! Schema::hasTable('evaltime')) {
            return [];
        }

        return EvalTime::query()
            ->backedByFinalDtr()
            ->latestPerEmployeeDate()
            ->where('emdtrid', $dtrid)
            ->whereBetween('ddate', [$from, $to])
            ->get(['ddate', 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm'])
            ->mapWithKeys(function (EvalTime $row): array {
                $date = $row->ddate?->toDateString() ?? date('Y-m-d', strtotime((string) $row->ddate));
                return [$date => (int) ($row->nlateam ?? 0)
                    + (int) ($row->nlateoutam ?? 0)
                    + (int) ($row->nlatepm ?? 0)
                    + (int) ($row->nlateoutpm ?? 0)];
            })
            ->all();
    }

    private function loadOvertimeMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty()) {
            return [];
        }

        $minutes = $this->loadProcessedOtMinutesMap($dtrIds, $from, $to);

        if (Schema::hasTable('ovtimeset')) {
            $dateColumn = $this->firstExistingColumn('ovtimeset', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('ovtimeset', ['dtremid', 'emid', 'emdtrid']);
            $hoursColumn = $this->firstExistingColumn('ovtimeset', ['nohrs', 'hours', 'othrs']);

            if ($dateColumn && $employeeColumn && $hoursColumn) {
                $rows = DB::table('ovtimeset')
                    ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM({$hoursColumn}),0) as total_hours")
                    ->whereIn($employeeColumn, $dtrIds)
                    ->whereBetween($dateColumn, [$from, $to])
                    ->groupBy($employeeColumn)
                    ->pluck('total_hours', 'emdtrid')
                    ->toArray();

                foreach ($rows as $key => $hours) {
                    $key = (string) $key;
                    if (! array_key_exists($key, $minutes)) {
                        $minutes[$key] = (int) round(((float) $hours) * 60);
                    }
                }
            }
        }

        if (!Schema::hasTable('evaltime')) {
            return $minutes;
        }

        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

        if (!$dateColumn || !$employeeColumn || !$otColumn) {
            return $minutes;
        }

        $rows = DB::table('evaltime')
            ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM({$otColumn}),0) as total_ot")
            ->whereIn($employeeColumn, $dtrIds)
            ->whereBetween($dateColumn, [$from, $to])
            ->groupBy($employeeColumn)
            ->pluck('total_ot', 'emdtrid')
            ->toArray();

        foreach ($rows as $key => $totalOt) {
            $key = (string) $key;
            if (!array_key_exists($key, $minutes)) {
                $minutes[$key] = (int) $totalOt;
            }
        }

        foreach ($this->loadApprovedOtMinutesMap($dtrIds, $from, $to) as $key => $approvedMinutes) {
            $key = (string) $key;
            if (!array_key_exists($key, $minutes) || (int) $minutes[$key] <= 0) {
                $minutes[$key] = (int) $approvedMinutes;
            }
        }

        return $minutes;
    }

    private function loadEvalOtDetailMap(string $dtrid, string $from, string $to): array
    {
        if (! Schema::hasTable('evaltime')) {
            return [];
        }

        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

        if (! $dateColumn || ! $employeeColumn || ! $otColumn) {
            return [];
        }

        return DB::table('evaltime')
            ->where($employeeColumn, $dtrid)
            ->whereBetween($dateColumn, [$from, $to])
            ->pluck($otColumn, $dateColumn)
            ->map(fn ($minutes) => (int) $minutes)
            ->toArray();
    }

    private function useHrAdjustedOtWindow(object $request): bool
    {
        return (string) ($request->hrrec ?? '0') === '1'
            && ! empty($request->approved_payable_start_at)
            && ! empty($request->approved_payable_end_at);
    }

    private function loadApprovedOtDetailMap(string $dtrid, string $from, string $to): array
    {
        if (! Schema::hasTable('ovtimereq')) {
            return [];
        }

        $rows = DB::table('ovtimereq')
            ->where('emdtrid', $dtrid)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween(DB::raw('DATE(approved_payable_start_at)'), [$from, $to])
                    ->orWhereBetween(DB::raw('DATE(ot_start_at)'), [$from, $to])
                    ->orWhere(function ($inclusiveQuery) use ($from, $to) {
                        $inclusiveQuery->whereDate('dincfdate', '<=', $to)
                            ->whereDate('dinctdate', '>=', $from);
                    });
            })
            ->orderBy('id')
            ->get();

        $map = [];
        $requestIdsWithSegments = [];

        if ($rows->isNotEmpty() && Schema::hasTable('ovtimereq_segments')) {
            $requestIdsWithSegments = DB::table('ovtimereq_segments')
                ->whereIn('ovtimereq_id', $rows->pluck('id')->all())
                ->distinct()
                ->pluck('ovtimereq_id')
                ->mapWithKeys(fn ($id) => [(int) $id => true])
                ->all();
        }

        foreach ($rows as $row) {
            $useHrAdjustedWindow = $this->useHrAdjustedOtWindow($row);
            if (isset($requestIdsWithSegments[(int) $row->id]) && ! $useHrAdjustedWindow) {
                continue;
            }

            $start = $useHrAdjustedWindow ? $row->approved_payable_start_at : $row->ot_start_at;
            $end = $useHrAdjustedWindow ? $row->approved_payable_end_at : $row->ot_end_at;

            if (empty($start) || empty($end)) {
                continue;
            }

            $date = date('Y-m-d', strtotime((string) $start));
            if ($date < $from || $date > $to) {
                continue;
            }

            $minutes = $this->windowMinutes(
                date('H:i:s', strtotime((string) $start)),
                date('H:i:s', strtotime((string) $end))
            );

            if (! isset($map[$date])) {
                $map[$date] = [
                    'in' => date('H:i:s', strtotime((string) $start)),
                    'out' => date('H:i:s', strtotime((string) $end)),
                    'minutes' => 0,
                ];
            }

            $map[$date]['minutes'] += $minutes;
        }

        if (Schema::hasTable('ovtimereq_segments')) {
            $segmentRows = DB::table('ovtimereq_segments as s')
                ->join('ovtimereq as r', 'r.id', '=', 's.ovtimereq_id')
                ->where('r.emdtrid', $dtrid)
                ->where('r.appnoted', '1')
                ->where('r.apphead', '1')
                ->where('r.appreq', '1')
                ->where(function ($query) {
                    $query->whereNull('r.delclaim')
                        ->orWhere('r.delclaim', '0');
                })
                ->where(function ($query) {
                    $query->whereNull('r.approved_payable_start_at')
                        ->orWhere(function ($unprocessedQuery) {
                            $unprocessedQuery->whereNull('r.hrrec')
                                ->orWhere('r.hrrec', '!=', '1');
                        });
                })
                ->whereBetween(DB::raw('DATE(s.ot_start_at)'), [$from, $to])
                ->orderBy('s.ot_start_at')
                ->get(['s.ot_start_at', 's.ot_end_at']);

            foreach ($segmentRows as $segment) {
                if (empty($segment->ot_start_at) || empty($segment->ot_end_at)) {
                    continue;
                }

                $date = date('Y-m-d', strtotime((string) $segment->ot_start_at));
                $startTime = date('H:i:s', strtotime((string) $segment->ot_start_at));
                $endTime = date('H:i:s', strtotime((string) $segment->ot_end_at));
                $minutes = $this->windowMinutes($startTime, $endTime);

                if (! isset($map[$date])) {
                    $map[$date] = [
                        'in' => $startTime,
                        'out' => $endTime,
                        'minutes' => 0,
                    ];
                }

                if ($startTime < $map[$date]['in']) {
                    $map[$date]['in'] = $startTime;
                }

                if ($endTime > $map[$date]['out']) {
                    $map[$date]['out'] = $endTime;
                }

                $map[$date]['minutes'] += $minutes;
            }
        }

        return $map;
    }

    private function loadProcessedOtDetailRows(string $dtrid, string $from, string $to): array
    {
        if (! Schema::hasTable('ovtimerec')) {
            return [];
        }

        $rows = Ovtimerec::query()
            ->where('dtremid', $dtrid)
            ->whereBetween('ddate', [$from, $to])
            ->where(function ($query) {
                $query->whereNotNull('inpm')
                    ->orWhereNotNull('outpm')
                    ->orWhereNotNull('inam')
                    ->orWhereNotNull('outam');
            })
            ->orderBy('ddate')
            ->orderBy('ftime')
            ->orderBy('id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $start = $this->normalizeNullableTime($row->inpm ?? null)
                ?: $this->normalizeNullableTime($row->inam ?? null)
                ?: $this->normalizeNullableTime($row->ftime ?? null);
            $end = $this->normalizeNullableTime($row->outpm ?? null)
                ?: $this->normalizeNullableTime($row->outam ?? null);

            if ($start === null && $end === null) {
                continue;
            }

            $date = $row->ddate instanceof \DateTimeInterface
                ? $row->ddate->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $row->ddate));

            $minutes = (int) round(((float) ($row->nohrs ?? 0)) * 60);
            if ($minutes <= 0 && $start !== null && $end !== null) {
                $minutes = $this->windowMinutes($start, $end);
            }

            if ($start !== null && $end !== null && strtotime($end) <= strtotime($start)) {
                $endDate = date('Y-m-d', strtotime($date . ' +1 day'));

                if ($date >= $from && $date <= $to) {
                    $map[$date][] = (object) [
                        'dtrdate' => $date,
                        'amin' => '',
                        'amout' => '',
                        'pmin' => '',
                        'pmout' => '',
                        'otin' => $start,
                        'otout' => '',
                        'olev' => '',
                        'cntprob' => '',
                        'otdtr' => $minutes > 0 ? $this->ghourmin($minutes) : '',
                    ];
                }

                if ($endDate >= $from && $endDate <= $to) {
                    $map[$endDate][] = (object) [
                        'dtrdate' => $endDate,
                        'amin' => '',
                        'amout' => '',
                        'pmin' => '',
                        'pmout' => '',
                        'otin' => '',
                        'otout' => $end,
                        'olev' => '',
                        'cntprob' => '',
                        'otdtr' => '',
                    ];
                }

                continue;
            }

            if ($date < $from || $date > $to) {
                continue;
            }

            $map[$date][] = (object) [
                'dtrdate' => $date,
                'amin' => '',
                'amout' => '',
                'pmin' => '',
                'pmout' => '',
                'otin' => $start ?? '',
                'otout' => $end ?? '',
                'olev' => '',
                'cntprob' => '',
                'otdtr' => $minutes > 0 ? $this->ghourmin($minutes) : '',
            ];
        }

        return $map;
    }

    private function loadProcessedOtMinutesMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty()) {
            return [];
        }

        $minutesByEmployeeDate = [];

        if (Schema::hasTable('ovtimerec')) {
            $rows = Ovtimerec::query()
                ->whereIn('dtremid', $dtrIds)
                ->whereBetween('ddate', [$from, $to])
                ->where(function ($query) {
                    $query->where('nohrs', '>', 0)
                        ->orWhereNotNull('inpm')
                        ->orWhereNotNull('outpm')
                        ->orWhereNotNull('inam')
                        ->orWhereNotNull('outam');
                })
                ->get();

            foreach ($rows as $row) {
                $key = (string) ($row->dtremid ?? '');
                $date = $row->ddate instanceof \DateTimeInterface
                    ? $row->ddate->format('Y-m-d')
                    : date('Y-m-d', strtotime((string) $row->ddate));
                if ($key === '' || $date === '') {
                    continue;
                }

                $start = $this->normalizeNullableTime($row->inpm ?? null)
                    ?: $this->normalizeNullableTime($row->inam ?? null)
                    ?: $this->normalizeNullableTime($row->ftime ?? null);
                $end = $this->normalizeNullableTime($row->outpm ?? null)
                    ?: $this->normalizeNullableTime($row->outam ?? null);

                $minutes = (int) round(((float) ($row->nohrs ?? 0)) * 60);
                if ($minutes <= 0 && $start !== null && $end !== null) {
                    $minutes = $this->windowMinutes($start, $end);
                }

                if ($minutes > 0) {
                    $minutesByEmployeeDate[$key][$date] =
                        ($minutesByEmployeeDate[$key][$date] ?? 0) + $minutes;
                }
            }
        }

        // A Final DTR OT pair replaces processed minutes after capping them to
        // actual punch overlap. It must not add an approved-only date to payroll.
        if (Schema::hasTable('dtrrec')) {
            DtrRec::query()
                ->whereIn('emid', $dtrIds)
                ->whereBetween('dtrdate', [$from, $to])
                ->get(['emid', 'dtrdate', 'amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'])
                ->each(function (DtrRec $row) use (&$minutesByEmployeeDate): void {
                    $minutes = $this->finalDtrOtMinutes($row);
                    if ($minutes === null) {
                        return;
                    }

                    $key = (string) $row->emid;
                    $date = $row->dtrdate instanceof \DateTimeInterface
                        ? $row->dtrdate->format('Y-m-d')
                        : date('Y-m-d', strtotime((string) $row->dtrdate));
                    if (isset($minutesByEmployeeDate[$key][$date])) {
                        $minutesByEmployeeDate[$key][$date] = $minutes;
                    }
                });
        }

        return collect($minutesByEmployeeDate)
            ->map(fn (array $dateMinutes) => array_sum($dateMinutes))
            ->all();
    }

    private function loadApprovedOtMinutesMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty() || ! Schema::hasTable('ovtimereq')) {
            return [];
        }

        $rows = DB::table('ovtimereq')
            ->whereIn('emdtrid', $dtrIds)
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where(function ($query) {
                $query->whereNull('delclaim')
                    ->orWhere('delclaim', '0');
            })
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween(DB::raw('DATE(approved_payable_start_at)'), [$from, $to])
                    ->orWhereBetween(DB::raw('DATE(ot_start_at)'), [$from, $to])
                    ->orWhere(function ($inclusiveQuery) use ($from, $to) {
                        $inclusiveQuery->whereDate('dincfdate', '<=', $to)
                            ->whereDate('dinctdate', '>=', $from);
                    });
            })
            ->get();

        $map = [];
        $requestIdsWithSegments = [];

        if ($rows->isNotEmpty() && Schema::hasTable('ovtimereq_segments')) {
            $requestIdsWithSegments = DB::table('ovtimereq_segments')
                ->whereIn('ovtimereq_id', $rows->pluck('id')->all())
                ->distinct()
                ->pluck('ovtimereq_id')
                ->mapWithKeys(fn ($id) => [(int) $id => true])
                ->all();
        }

        foreach ($rows as $row) {
            $useHrAdjustedWindow = $this->useHrAdjustedOtWindow($row);
            if (isset($requestIdsWithSegments[(int) $row->id]) && ! $useHrAdjustedWindow) {
                continue;
            }

            $start = $useHrAdjustedWindow ? $row->approved_payable_start_at : $row->ot_start_at;
            $end = $useHrAdjustedWindow ? $row->approved_payable_end_at : $row->ot_end_at;

            if (empty($start) || empty($end)) {
                continue;
            }

            $date = date('Y-m-d', strtotime((string) $start));
            if ($date < $from || $date > $to) {
                continue;
            }

            $key = (string) $row->emdtrid;
            $map[$key] = ($map[$key] ?? 0) + $this->windowMinutes(
                date('H:i:s', strtotime((string) $start)),
                date('H:i:s', strtotime((string) $end))
            );
        }

        if (Schema::hasTable('ovtimereq_segments')) {
            $segmentRows = DB::table('ovtimereq_segments as s')
                ->join('ovtimereq as r', 'r.id', '=', 's.ovtimereq_id')
                ->whereIn('r.emdtrid', $dtrIds)
                ->where('r.appnoted', '1')
                ->where('r.apphead', '1')
                ->where('r.appreq', '1')
                ->where(function ($query) {
                    $query->whereNull('r.delclaim')
                        ->orWhere('r.delclaim', '0');
                })
                ->where(function ($query) {
                    $query->whereNull('r.approved_payable_start_at')
                        ->orWhere(function ($unprocessedQuery) {
                            $unprocessedQuery->whereNull('r.hrrec')
                                ->orWhere('r.hrrec', '!=', '1');
                        });
                })
                ->whereBetween(DB::raw('DATE(s.ot_start_at)'), [$from, $to])
                ->get(['r.emdtrid', 's.ot_start_at', 's.ot_end_at']);

            foreach ($segmentRows as $segment) {
                if (empty($segment->ot_start_at) || empty($segment->ot_end_at)) {
                    continue;
                }

                $key = (string) $segment->emdtrid;
                $map[$key] = ($map[$key] ?? 0) + $this->windowMinutes(
                    date('H:i:s', strtotime((string) $segment->ot_start_at)),
                    date('H:i:s', strtotime((string) $segment->ot_end_at))
                );
            }
        }

        return $map;
    }

    private function windowMinutes(string $start, string $end): int
    {
        $startTs = strtotime($start);
        $endTs = strtotime($end);

        if ($startTs === false || $endTs === false) {
            return 0;
        }

        if ($endTs <= $startTs) {
            $endTs = strtotime('+1 day', $endTs);
        }

        return max(0, (int) floor(($endTs - $startTs) / 60));
    }

    private function dtrOverlapMinutes($actualStart, $actualEnd, $windowStart, $windowEnd): int
    {
        $actualStart = $this->normalizeNullableTime($actualStart);
        $actualEnd = $this->normalizeNullableTime($actualEnd);
        $windowStart = $this->normalizeNullableTime($windowStart);
        $windowEnd = $this->normalizeNullableTime($windowEnd);

        if ($actualStart === null || $actualEnd === null || $windowStart === null || $windowEnd === null) {
            return 0;
        }

        $actualStartTs = strtotime($actualStart);
        $actualEndTs = strtotime($actualEnd);
        $windowStartTs = strtotime($windowStart);
        $windowEndTs = strtotime($windowEnd);
        if ($actualStartTs === false || $actualEndTs === false || $windowStartTs === false || $windowEndTs === false) {
            return 0;
        }

        if ($actualEndTs <= $actualStartTs) {
            $actualEndTs = strtotime('+1 day', $actualEndTs);
        }
        if ($windowEndTs <= $windowStartTs) {
            $windowEndTs = strtotime('+1 day', $windowEndTs);
        }

        $start = max($actualStartTs, $windowStartTs);
        $end = min($actualEndTs, $windowEndTs);

        return $end > $start ? (int) floor(($end - $start) / 60) : 0;
    }

    private function finalDtrOtMinutes($row): ?int
    {
        if (! $row) {
            return null;
        }

        $start = $this->normalizeNullableTime($row->otin ?? null);
        $end = $this->normalizeNullableTime($row->otout ?? null);
        if ($start === null || $end === null) {
            return null;
        }

        $approvedMinutes = $this->windowMinutes($start, $end);
        if ($this->isNoonHourAfternoonPair($row->pmin ?? null, $row->pmout ?? null)) {
            return $approvedMinutes;
        }

        $workedMinutes = $this->dtrOverlapMinutes($row->amin ?? null, $row->amout ?? null, $start, $end)
            + $this->dtrOverlapMinutes($row->pmin ?? null, $row->pmout ?? null, $start, $end);

        if ($workedMinutes > 0) {
            return min($approvedMinutes, $workedMinutes);
        }

        if ($this->isActualDtrPunch((string) ($row->pmout ?? ''), ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'])) {
            return 0;
        }

        $hasAttendancePunch = collect(['amin', 'amout', 'pmin', 'pmout'])->contains(
            fn (string $field): bool => $this->isActualDtrPunch(
                (string) ($row->{$field} ?? ''),
                ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY']
            )
        );

        return $hasAttendancePunch ? $approvedMinutes : 0;
    }

    private function getRemainingLateMinutesForPeriod(string $dtrid, int $month, int $year, string $cutoff, string $from, string $to): int
    {
        $lateMap = $this->loadLateMap(collect([$dtrid]), $from, $to);
        $lateMinutes = (int) ($lateMap[$dtrid] ?? 0);

        $posted = 0;
        if (Schema::hasTable('laterecordpost')) {
            $query = DB::table('laterecordpost')->where('emid', $dtrid);

            if (Schema::hasColumn('laterecordpost', 'recmon')) {
                $query->where('recmon', str_pad((string) $month, 2, '0', STR_PAD_LEFT));
            }
            if (Schema::hasColumn('laterecordpost', 'recyr')) {
                $query->where('recyr', (string) $year);
            }
            if (Schema::hasColumn('laterecordpost', 'rtype')) {
                $query->where('rtype', $cutoff);
            }
            if (Schema::hasColumn('laterecordpost', 'basedatefr')) {
                $query->whereDate('basedatefr', $from);
            }
            if (Schema::hasColumn('laterecordpost', 'basedateto')) {
                $query->whereDate('basedateto', $to);
            }

            $posted = (int) $query->sum(Schema::hasColumn('laterecordpost', 'nolate') ? 'nolate' : DB::raw('0'));
        }

        return max(0, $lateMinutes - $posted);
    }

    private function resolveEmployeeRates(int $employeeId): array
    {
        $row = EmployeeSalaryModel::query()
            ->from('emsalary as es')
            ->join('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->where('es.emid', $employeeId)
            ->first([
                'sg.sgamount',
                'sg.sghalf',
                'sg.dayamt',
                'sg.hramt',
            ]);

        $hourlyRate = round((float) ($row->hramt ?? 0), 2);

        return [
            'monthly' => round((float) ($row->sgamount ?? 0), 2),
            'half' => round((float) ($row->sghalf ?? 0), 2),
            'daily' => round((float) ($row->dayamt ?? 0), 2),
            'hourly' => $hourlyRate,
            'minute' => floor((($hourlyRate / 60) * 10000) + 1e-8) / 10000,
        ];
    }

    private function splitMinutes(int $minutes): array
    {
        $days = intdiv($minutes, 480);
        $remaining = $minutes - ($days * 480);
        $hours = intdiv($remaining, 60);
        $mins = $remaining - ($hours * 60);

        return [
            'days' => $days,
            'hours' => $hours,
            'minutes' => $mins,
        ];
    }

    private function resolveLeaveBalance(int $employeeId, string $type): float
    {
        $candidateTables = ['leavecredit', 'empleave', 'leave_credits'];

        foreach ($candidateTables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $employeeColumn = $this->firstExistingColumn($table, ['emid', 'employee_id']);
            if (!$employeeColumn) {
                continue;
            }

            $row = DB::table($table)->where($employeeColumn, $employeeId)->first();
            if (!$row) {
                continue;
            }

            $candidates = $type === 'sl'
                ? ['sl', 'slbal', 'sl_balance', 'sleave']
                : ['vl', 'vlbal', 'vl_balance', 'vleave'];

            foreach ($candidates as $col) {
                if (isset($row->$col) && is_numeric($row->$col)) {
                    return round((float) $row->$col, 3);
                }
            }
        }

        return 0.0;
    }

    private function buildLateLeavePayload(string $dtrid, string $postDate, float $equivalent, string $leaveType): array
    {
        $payload = [];

        if (Schema::hasColumn('laterecordpost', 'emid')) {
            $payload['emid'] = $dtrid;
        }
        if (Schema::hasColumn('laterecordpost', 'dateposted')) {
            $payload['dateposted'] = $postDate;
        }
        if (Schema::hasColumn('laterecordpost', 'postdate')) {
            $payload['postdate'] = $postDate;
        }
        if (Schema::hasColumn('laterecordpost', 'nolate')) {
            $payload['nolate'] = (int) round($equivalent * 480);
        }
        if (Schema::hasColumn('laterecordpost', 'remarks')) {
            $payload['remarks'] = $leaveType;
        }
        if (Schema::hasColumn('laterecordpost', 'dtype')) {
            $payload['dtype'] = 'leave_credit';
        }
        if (Schema::hasColumn('laterecordpost', 'uid')) {
            $payload['uid'] = auth()->id();
        }

        return $payload;
    }

    private function requestDtrIds(Request $request): array
    {
        $raw = $request->input('dtrids', []);

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeOvertimeMinutes(int $minutes, int $graceMinutes): int
    {
        $minutes = max(0, $minutes);
        $remainder = $minutes % 30;
        if ($remainder === 0) {
            return $minutes;
        }

        $minutesToNextHalfHour = 30 - $remainder;
        return $minutesToNextHalfHour <= max(0, $graceMinutes)
            ? $minutes + $minutesToNextHalfHour
            : $minutes - $remainder;
    }

    private function normalizeOtPostingRows(array $posting, int $graceMinutes): array
    {
        $rows = [];
        $grandTotal = 0.0;

        foreach (($posting['rows'] ?? []) as $row) {
            $minutes = is_numeric($row['minutes'] ?? null)
                ? max(0, (int) round((float) $row['minutes']))
                : max(0, (int) round((float) ($row['hours'] ?? 0) * 60));
            $minutes = $this->normalizeOvertimeMinutes($minutes, $graceMinutes);
            if ($minutes <= 0) {
                continue;
            }

            $hours = $minutes / 60;
            $row['minutes'] = $minutes;
            $row['hours'] = number_format($hours, 2, '.', '');
            $row['duration_text'] = sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
            $row['total'] = round(
                $hours * (float) ($row['rate_per_hour'] ?? 0) * ((float) ($row['rate_percent'] ?? 0) / 100),
                2
            );
            $row['total_text'] = number_format($row['total'], 2);
            $grandTotal += $row['total'];
            $rows[] = $row;
        }

        $posting['rows'] = $rows;
        $posting['grand_total'] = round($grandTotal, 2);
        $posting['grand_total_text'] = number_format($posting['grand_total'], 2);

        return $posting;
    }

    private function buildOtPostingRows(string $dtrid, string $from, string $to, float $hourlyRate): array
    {
        $rows = [];
        $grandTotal = 0.0;
        $defaultBenefitId = null;
        $approvedOtRanges = $this->loadApprovedOtDetailMap($dtrid, $from, $to);
        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        $finalOtRows = Schema::hasTable('dtrrec')
            ? DtrRec::query()
                ->where('emid', $dtrid)
                ->whereBetween('dtrdate', [$from, $to])
                ->get(['emid', 'dtrdate', 'amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'])
                ->keyBy(fn (DtrRec $row) => $row->dtrdate->format('Y-m-d'))
            : collect();
        $representedDates = [];
        $i = 1;

        if (Schema::hasTable('ovtimerec')) {
            $processedRows = Ovtimerec::query()
                ->where('dtremid', $dtrid)
                ->whereBetween('ddate', [$from, $to])
                ->where(function ($query) {
                    $query->where('nohrs', '>', 0)
                        ->orWhereNotNull('inpm')
                        ->orWhereNotNull('outpm')
                        ->orWhereNotNull('inam')
                        ->orWhereNotNull('outam');
                })
                ->orderBy('ddate')
                ->orderBy('ftime')
                ->orderBy('id')
                ->get();

            $processedCountsByDate = $processedRows->countBy(fn (Ovtimerec $row) =>
                $row->ddate instanceof \DateTimeInterface
                    ? $row->ddate->format('Y-m-d')
                    : date('Y-m-d', strtotime((string) $row->ddate))
            );

            foreach ($processedRows as $processedRow) {
                $rawStart = ($processedRow->inpm ?? null)
                    ?: ($processedRow->inam ?? null)
                    ?: ($processedRow->ftime ?? null);
                $rawEnd = ($processedRow->outpm ?? null)
                    ?: ($processedRow->outam ?? null);
                $hasStoredHours = (float) ($processedRow->nohrs ?? 0) > 0;
                $start = $this->normalizeNullableTime($rawStart);
                $end = $this->normalizeNullableTime($rawEnd);
                if ($hasStoredHours && $start === null && in_array(trim((string) $rawStart), ['00:00', '00:00:00'], true)) {
                    $start = '00:00:00';
                }
                if ($hasStoredHours && $end === null && in_array(trim((string) $rawEnd), ['00:00', '00:00:00'], true)) {
                    $end = '00:00:00';
                }

                $displayDate = $processedRow->ddate instanceof \DateTimeInterface
                    ? $processedRow->ddate->format('Y-m-d')
                    : date('Y-m-d', strtotime((string) $processedRow->ddate));
                $holidayDetails = $employee
                    ? $this->overtimeComputationService->holidayRateDetails($employee, $displayDate)
                    : null;
                $approvedRange = $approvedOtRanges[$displayDate] ?? null;
                if ($approvedRange) {
                    $start = $start ?: ($approvedRange['in'] ?? null);
                    $end = $end ?: ($approvedRange['out'] ?? null);
                }

                $finalOtRow = $finalOtRows->get($displayDate);
                $noonHourHalfDay = $finalOtRow
                    && $this->isNoonHourAfternoonPair($finalOtRow->pmin, $finalOtRow->pmout);

                $finalOtMinutes = $this->finalDtrOtMinutes($finalOtRow);
                $useFinalDtr = $finalOtMinutes !== null
                    && (int) ($processedCountsByDate[$displayDate] ?? 0) === 1;
                if ($useFinalDtr) {
                    $start = $this->normalizeNullableTime($finalOtRow->otin ?? null);
                    $end = $this->normalizeNullableTime($finalOtRow->otout ?? null);
                }

                $minutes = $useFinalDtr
                    ? (int) $finalOtMinutes
                    : (int) round(((float) ($processedRow->nohrs ?? 0)) * 60);
                if (! $useFinalDtr && $minutes <= 0 && $start !== null && $end !== null) {
                    $minutes = $this->windowMinutes($start, $end);
                }

                if (! $useFinalDtr && $finalOtRow && $start !== null && $end !== null) {
                    $workedMinutes = $this->dtrOverlapMinutes($finalOtRow->amin ?? null, $finalOtRow->amout ?? null, $start, $end)
                        + $this->dtrOverlapMinutes($finalOtRow->pmin ?? null, $finalOtRow->pmout ?? null, $start, $end);
                    $hasAttendancePunch = collect(['amin', 'amout', 'pmin', 'pmout'])->contains(
                        fn (string $field): bool => $this->isActualDtrPunch(
                            (string) ($finalOtRow->{$field} ?? ''),
                            ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY']
                        )
                    );

                    $hasActualPmOut = $this->isActualDtrPunch(
                        (string) ($finalOtRow->pmout ?? ''),
                        ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY']
                    );

                    if ($noonHourHalfDay) {
                        // Half-day handling only suppresses regular PM
                        // attendance penalties; approved OT remains payable.
                        $minutes = min($minutes, $this->windowMinutes($start, $end));
                    } elseif ($workedMinutes > 0) {
                        $minutes = min($minutes, $workedMinutes);
                    } elseif ($hasAttendancePunch && $hasActualPmOut) {
                        $minutes = 0;
                    } elseif ($hasAttendancePunch) {
                        $minutes = min($minutes, $this->windowMinutes($start, $end));
                    }
                }

                if ($minutes <= 0) {
                    continue;
                }

                $hoursDecimal = $minutes / 60;
                $hours = round($hoursDecimal, 2);
                $storedRatePercent = (float) ($processedRow->ratehr ?? 0);
                $ratePercent = $storedRatePercent;
                if ($ratePercent <= 0) {
                    $ratePercent = $holidayDetails !== null
                        ? (float) ($holidayDetails['rate_percent'] ?? 0)
                        : $this->resolveOtRatePercent($dtrid, $displayDate);
                }
                $holidayRatePercent = $holidayDetails !== null
                    ? (float) ($holidayDetails['rate_percent'] ?? 0)
                    : null;
                $holidayRateApplied = $holidayRatePercent !== null
                    && $holidayRatePercent > 0
                    && ($storedRatePercent <= 0 || abs($storedRatePercent - $holidayRatePercent) < 0.01);

                $benefitId = (int) ($processedRow->benifid ?? 0);
                if ($defaultBenefitId === null && $benefitId > 0) {
                    $defaultBenefitId = $benefitId;
                }

                $total = round($hoursDecimal * $hourlyRate * ($ratePercent / 100), 2);
                $grandTotal += $total;
                $sourceRowId = (int) ($processedRow->id ?? 0);
                $rowKey = $sourceRowId > 0
                    ? 'ovtimerec-' . $sourceRowId
                    : 'ovtimerec-' . $displayDate . '-' . $i;

                $rows[] = [
                    'no' => $i++,
                    'date' => $displayDate,
                    'minutes' => $minutes,
                    'duration_text' => sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60),
                    'source_row_id' => $sourceRowId > 0 ? $sourceRowId : null,
                    'time_from' => $start,
                    'time_to' => $end,
                    'row_key' => $rowKey,
                    'hours' => number_format($hours, 2, '.', ''),
                    'rate_percent' => $ratePercent,
                    'rate_percent_text' => number_format($ratePercent, 2),
                    'rate_per_hour' => round($hourlyRate, 2),
                    'rate_per_hour_text' => number_format($hourlyRate, 2),
                    'holiday_name' => $holidayDetails['holiday_name'] ?? null,
                    'holiday_type' => $holidayDetails['holiday_type'] ?? null,
                    'holiday_rate_percent' => $holidayRatePercent,
                    'holiday_rate_applied' => $holidayRateApplied,
                    'benefit_id' => $benefitId > 0 ? $benefitId : null,
                    'allow_default_benefit' => true,
                    'total' => $total,
                    'total_text' => number_format($total, 2),
                ];
                $representedDates[$displayDate] = true;
            }

            return [
                'rows' => $rows,
                'grand_total' => round($grandTotal, 2),
                'default_benefit_id' => $defaultBenefitId,
            ];
        }

        $otByDate = $this->loadEvalOtDetailMap($dtrid, $from, $to);
        foreach ($approvedOtRanges as $date => $approvedOt) {
            if (! isset($otByDate[$date]) || (int) $otByDate[$date] <= 0) {
                $otByDate[$date] = (int) ($approvedOt['minutes'] ?? 0);
            }
        }

        foreach ($finalOtRows as $date => $finalOtRow) {
            $finalOtMinutes = $this->finalDtrOtMinutes($finalOtRow);
            if ($finalOtMinutes !== null && $finalOtMinutes > 0) {
                $otByDate[$date] = $finalOtMinutes;
            }
        }

        ksort($otByDate);

        foreach ($otByDate as $date => $minutes) {
            $minutes = (int) $minutes;
            $displayDate = date('Y-m-d', strtotime((string) $date));
            if ($minutes <= 0 || isset($representedDates[$displayDate])) {
                continue;
            }

            $hours = round($minutes / 60, 2);
            $hoursDecimal = $minutes / 60;
            $approvedRange = $approvedOtRanges[$displayDate] ?? [];
            $finalOtRow = $finalOtRows->get($displayDate);
            $finalTimeFrom = $this->normalizeNullableTime($finalOtRow->otin ?? null);
            $finalTimeTo = $this->normalizeNullableTime($finalOtRow->otout ?? null);
            $holidayDetails = $employee
                ? $this->overtimeComputationService->holidayRateDetails($employee, $displayDate)
                : null;
            $holidayRatePercent = $holidayDetails !== null
                ? (float) ($holidayDetails['rate_percent'] ?? 0)
                : null;
            $ratePercent = $holidayRatePercent !== null && $holidayRatePercent > 0
                ? $holidayRatePercent
                : $this->resolveOtRatePercent($dtrid, $displayDate);
            $total = round($hoursDecimal * $hourlyRate * ($ratePercent / 100), 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $i++,
                'date' => $displayDate,
                'minutes' => $minutes,
                'duration_text' => sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60),
                'source_row_id' => null,
                'time_from' => $finalTimeFrom ?: ($approvedRange['in'] ?? null),
                'time_to' => $finalTimeTo ?: ($approvedRange['out'] ?? null),
                'row_key' => 'legacy-' . $displayDate,
                'hours' => number_format($hours, 2, '.', ''),
                'rate_percent' => $ratePercent,
                'rate_percent_text' => number_format($ratePercent, 2),
                'rate_per_hour' => round($hourlyRate, 2),
                'rate_per_hour_text' => number_format($hourlyRate, 2),
                'holiday_name' => $holidayDetails['holiday_name'] ?? null,
                'holiday_type' => $holidayDetails['holiday_type'] ?? null,
                'holiday_rate_percent' => $holidayRatePercent,
                'holiday_rate_applied' => $holidayRatePercent !== null && $holidayRatePercent > 0,
                'benefit_id' => null,
                'allow_default_benefit' => false,
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return [
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
            'default_benefit_id' => $defaultBenefitId,
        ];
    }

    /**
     * Limit posted OT to the selected source dates without requiring the
     * original base-range metadata to match exactly. Detailed postings carry
     * the actual OT date; aggregate/legacy postings fall back to overlapping
     * coverage dates.
     */
    private function scopePostedOtToDateRange($query, string $from, string $to, string $prefix = '')
    {
        $otDate = $prefix . 'ot_date';
        $coverageFrom = $prefix . 'basedatefr';
        $coverageTo = $prefix . 'basedateto';
        $hasOtDate = Schema::hasColumn('emotadd', 'ot_date');
        $hasCoverage = Schema::hasColumn('emotadd', 'basedatefr')
            && Schema::hasColumn('emotadd', 'basedateto');

        if ($hasOtDate) {
            $query->where(function ($range) use ($otDate, $coverageFrom, $coverageTo, $hasCoverage, $from, $to) {
                $range->where(function ($dated) use ($otDate, $from, $to) {
                    $dated->whereNotNull($otDate)
                        ->whereBetween($otDate, [$from, $to]);
                });

                if ($hasCoverage) {
                    $range->orWhere(function ($legacy) use ($otDate, $coverageFrom, $coverageTo, $from, $to) {
                        $legacy->whereNull($otDate)
                            ->whereDate($coverageFrom, '<=', $to)
                            ->whereDate($coverageTo, '>=', $from);
                    });
                }
            });

            return $query;
        }

        if ($hasCoverage) {
            $query->whereDate($coverageFrom, '<=', $to)
                ->whereDate($coverageTo, '>=', $from);
        }

        return $query;
    }

    private function deleteRangeByDate(string $table, array $dateColumns, string $from, string $to): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        $dateColumn = $this->firstExistingColumn($table, $dateColumns);
        if (!$dateColumn) {
            return 0;
        }

        return DB::table($table)
            ->whereBetween($dateColumn, [$from, $to])
            ->delete();
    }

    private function deleteEmployeeScopeRange(string $table, array $employeeColumns, array $dateColumns, $employeeDtrIds, string $from, string $to): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        $employeeColumn = $this->firstExistingColumn($table, $employeeColumns);
        $dateColumn = $this->firstExistingColumn($table, $dateColumns);

        if (!$employeeColumn || !$dateColumn) {
            return 0;
        }

        return DB::table($table)
            ->whereBetween($dateColumn, [$from, $to])
            ->whereIn($employeeColumn, clone $employeeDtrIds)
            ->delete();
    }

    private function deleteEmployeeRange(string $table, array $employeeColumns, array $dateColumns, string $employeeValue, string $from, string $to): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        $employeeColumn = $this->firstExistingColumn($table, $employeeColumns);
        $dateColumn = $this->firstExistingColumn($table, $dateColumns);

        if (!$employeeColumn || !$dateColumn) {
            return 0;
        }

        return DB::table($table)
            ->where($employeeColumn, $employeeValue)
            ->whereBetween($dateColumn, [$from, $to])
            ->delete();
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

    private function safeColumnSql(string $table, string $column): string
    {
        if (Schema::hasColumn($table, $column)) {
            return "{$column} as {$column}";
        }

        return "'' as {$column}";
    }

    private function resolveRange(int $month, int $year, string $cutoff, ?string $baseFrom, ?string $baseTo): array
    {
        if (!empty($baseFrom) && !empty($baseTo)) {
            return [$baseFrom, $baseTo];
        }

        if ($cutoff === '1') {
            $startMonth = $month - 1;
            $startYear = $year;

            if ($startMonth < 1) {
                $startMonth = 12;
                $startYear--;
            }

            $start = new \DateTime(sprintf('%04d-%02d-26', $startYear, $startMonth));
            $end = (clone $start)->modify('+15 days');

            return [$start->format('Y-m-d'), $end->format('Y-m-d')];
        }

        if ($cutoff === '2') {
            $start = new \DateTime(sprintf('%04d-%02d-11', $year, $month));
            $end = (clone $start)->modify('+15 days');

            return [$start->format('Y-m-d'), $end->format('Y-m-d')];
        }

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $start = new \DateTime(sprintf('%04d-%02d-01', $year, $month));
        $end = new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth));

        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /** @return array{0:string, 1:string} */
    private function calendarMonthRange(int $month, int $year): array
    {
        $from = sprintf('%04d-%02d-01', $year, $month);
        $to = date('Y-m-t', strtotime($from));

        return [$from, $to];
    }

    private function normalizeTime($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return $value;
        }

        return date('H:i:s', $ts);
    }

    private function normalizeNullableTime($value): ?string
    {
        $time = $this->normalizeTime($value);

        return $time === '' || $time === '00:00:00' ? null : $time;
    }

    private function isBlankDtrTime($value): bool
    {
        $time = $this->normalizeTime($value);

        return $time === '' || $time === '00:00:00';
    }

    private function firstDetailSortTime($row): string
    {
        $times = [];

        foreach (['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'] as $column) {
            $time = $this->normalizeNullableTime($row->{$column} ?? null);
            if ($time !== null) {
                $times[] = $time;
            }
        }

        sort($times);

        return $times[0] ?? '99:99:99';
    }

    private function formatPrintTime($value): string
    {
        $value = trim((string) $value);

        if (in_array($value, ['', '0', '00:00', '00:00:00'], true)) {
            return '';
        }

        if (in_array($value, ['Leave', 'OB', 'TO', 'TP', 'Holiday'])) {
            return $value;
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('h:i', $timestamp);
        }

        return $value;
    }

    private function comdhm(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return $hours . '.' . str_pad((string) $mins, 2, '0', STR_PAD_LEFT) . ' Hr';
        }

        if ($hours > 0) {
            return $hours . ' Hr';
        }

        return $mins . ' Min';
    }

    private function employeeName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function gdayhrmin(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0';
        }

        $day = intdiv($minutes, 480);
        $hour = intdiv($minutes - ($day * 480), 60);
        $min = $minutes - ($day * 480) - ($hour * 60);

        if ($day > 0) {
            return $day . 'd ' . $hour . 'h ' . $min . 'm';
        }

        if ($hour > 0) {
            return $hour . 'h ' . $min . 'm';
        }

        if ($min > 0) {
            return $min . 'm';
        }

        return '0';
    }

    private function ghourmin(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0';
        }

        return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
    }

    private function summaryDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0 && $remainingMinutes > 0) {
            return $hours . 'hr ' . $remainingMinutes . 'min';
        }

        if ($hours > 0) {
            return $hours . 'hr';
        }

        return $remainingMinutes . 'min';
    }

    private function formatDtrOtSummary(int $minutes, ?string $holidayCode, bool $isRestDay): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $suffixes = [];
        if ($holidayCode !== null) {
            $suffixes[] = $holidayCode;
        }
        if ($isRestDay) {
            $suffixes[] = 'rd';
        }

        return $this->summaryDuration($minutes)
            . ($suffixes !== [] ? '-' . implode('-', $suffixes) : '');
    }

    private function dtrHolidayCode(?Holiday $holiday): ?string
    {
        if ($holiday === null) {
            return null;
        }

        return match (strtolower(trim((string) $holiday->holiday_type))) {
            'regular', 'regular_holiday' => 'rh',
            'special_non_working', 'special_non-working', 'special', 'company', 'other' => 'snw',
            default => null,
        };
    }

    /** @return array{0:?string, 1:bool} */
    private function resolveDtrOtClassification(array $benefitCodes, ?string $holidayCode, bool $isRestDay): array
    {
        $codes = collect($benefitCodes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->values();

        if ($codes->isEmpty()) {
            return [$holidayCode, $isRestDay];
        }

        $recognized = $codes->filter(fn (string $code): bool => in_array($code, [
            'R-OT',
            'RD-OT',
            'RH-OT',
            'RH-RD-OT',
            'SH-OT',
            'SH-RD-OT',
        ], true));

        if ($recognized->isEmpty()) {
            return [$holidayCode, $isRestDay];
        }

        $resolvedHoliday = $recognized->contains(fn (string $code): bool => str_starts_with($code, 'RH-'))
            ? 'rh'
            : ($recognized->contains(fn (string $code): bool => str_starts_with($code, 'SH-')) ? 'snw' : null);
        $resolvedRestDay = $recognized->contains(fn (string $code): bool => in_array($code, [
            'RD-OT',
            'RH-RD-OT',
            'SH-RD-OT',
        ], true));

        return [$resolvedHoliday, $resolvedRestDay];
    }

    private function isDtrRestDay($scheduleRows, ?EmSched $schedule, string $date): bool
    {
        if ($scheduleRows->isEmpty()) {
            return (int) date('N', strtotime($date)) === 7;
        }

        if ($schedule === null) {
            return true;
        }

        return ! $this->hasScheduledTime($schedule->sinam ?? null)
            && ! $this->hasScheduledTime($schedule->soutam ?? null)
            && ! $this->hasScheduledTime($schedule->sinpm ?? null)
            && ! $this->hasScheduledTime($schedule->soutpm ?? null);
    }

    private function workedMinutesFromDtrPrintRow($printRow): int
    {
        $minutes = 0;
        $minutes += $this->dtrPairMinutes($printRow->amin ?? null, $printRow->amout ?? null);
        $minutes += $this->dtrPairMinutes($printRow->pmin ?? null, $printRow->pmout ?? null);

        return $minutes;
    }

    private function dtrPairMinutes($start, $end): int
    {
        $startTime = $this->normalizeNullableTime($start);
        $endTime = $this->normalizeNullableTime($end);

        if ($startTime === null || $endTime === null) {
            return 0;
        }

        $startSeconds = strtotime('1970-01-01 ' . $startTime);
        $endSeconds = strtotime('1970-01-01 ' . $endTime);
        if ($startSeconds === false || $endSeconds === false) {
            return 0;
        }

        if ($endSeconds <= $startSeconds) {
            $endSeconds += 86400;
        }

        return (int) round(($endSeconds - $startSeconds) / 60);
    }

    private function applyMissingDtrHalfDayLabels(
        string $amIn,
        string $amOut,
        string $pmIn,
        string $pmOut,
        ?array $schedule = null,
        bool $hasDtrRecord = true
    ): array
    {
        if (!$hasDtrRecord) {
            return [$amIn, $amOut, $pmIn, $pmOut];
        }

        $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];
        $hasAmIn = $this->isActualDtrPunch($amIn, $specialLabels);
        $hasAmOut = $this->isActualDtrPunch($amOut, $specialLabels);
        $hasPmIn = $this->isActualDtrPunch($pmIn, $specialLabels);
        $hasPmOut = $this->isActualDtrPunch($pmOut, $specialLabels);

        // AM IN plus PM OUT is a complete attendance day under the DTR rule.
        // Leave any missing middle punches blank instead of labelling a half day.
        if ($hasAmIn && $hasPmOut) {
            if (strtoupper(trim($amOut)) === 'HALF DAY') {
                $amOut = '';
            }
            if (strtoupper(trim($pmIn)) === 'HALF DAY') {
                $pmIn = '';
            }

            return [$amIn, $amOut, $pmIn, $pmOut];
        }

        $amHasAnyPunch = $hasAmIn || $hasAmOut;
        $pmHasAnyPunch = $hasPmIn || $hasPmOut;

        // If both periods have punches but the required day endpoints are
        // incomplete, show the Half Day classification in the missing
        // endpoint cell. Prefer PM OUT when it is missing; otherwise mark AM IN.
        if ($amHasAnyPunch && $pmHasAnyPunch) {
            if (!$hasPmOut && trim($pmOut) === '') {
                $pmOut = 'Half Day';
            } elseif (!$hasAmIn && trim($amIn) === '') {
                $amIn = 'Half Day';
            }

            return [$amIn, $amOut, $pmIn, $pmOut];
        }

        $amScheduled = $schedule === null
            || $this->hasScheduledTime($schedule['am_in'] ?? null)
            || $this->hasScheduledTime($schedule['am_out'] ?? null);
        $pmScheduled = $schedule === null
            || $this->hasScheduledTime($schedule['pm_in'] ?? null)
            || $this->hasScheduledTime($schedule['pm_out'] ?? null);

        // Mark only a scheduled half with no biometric punches. A missing
        // partner punch in an otherwise attended half stays blank.
        if ($amScheduled && !$hasAmIn && !$hasAmOut && trim($amIn) === '' && trim($amOut) === '') {
            $amIn = 'Half Day';
        }

        if ($pmScheduled && !$hasPmIn && !$hasPmOut && trim($pmIn) === '' && trim($pmOut) === '') {
            $pmIn = 'Half Day';
        }

        return [$amIn, $amOut, $pmIn, $pmOut];
    }

    private function hasOfficialBusinessTimePair(mixed $in, mixed $out): bool
    {
        return $this->normalizeOfficialBusinessTime($in) !== null
            && $this->normalizeOfficialBusinessTime($out) !== null;
    }

    private function normalizeOfficialBusinessTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '' || $raw === '0') {
            return null;
        }

        $normalized = $this->normalizeTime($raw);

        return in_array($normalized, ['', '0'], true) ? null : $normalized;
    }

    private function isActualDtrPair(string $in, string $out): bool
    {
        $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];

        return $this->isActualDtrPunch($in, $specialLabels)
            && $this->isActualDtrPunch($out, $specialLabels);
    }

    private function hasScheduledTime(mixed $value): bool
    {
        $normalized = trim((string) $value);

        return $normalized !== '' && !in_array($normalized, ['0', '00:00:00'], true);
    }

    private function isActualDtrPunch(string $value, array $specialLabels): bool
    {
        $normalized = strtoupper(trim($value));

        return $normalized !== ''
            && !in_array($normalized, ['0', '00:00', '00:00:00'], true)
            && !in_array($normalized, $specialLabels, true);
    }

    private function isNoonHourAfternoonPair($pmIn, $pmOut): bool
    {
        $specialLabels = ['OB', 'LEAVE', 'TO', 'TP', 'HOLIDAY', 'HALF DAY'];
        if (
            ! $this->isActualDtrPunch((string) ($pmIn ?? ''), $specialLabels)
            || ! $this->isActualDtrPunch((string) ($pmOut ?? ''), $specialLabels)
        ) {
            return false;
        }

        $pmIn = $this->normalizeNullableTime($pmIn);
        $pmOut = $this->normalizeNullableTime($pmOut);
        if ($pmIn === null || $pmOut === null) {
            return false;
        }

        $pmInMinute = ((int) substr($pmIn, 0, 2) * 60) + (int) substr($pmIn, 3, 2);
        $pmOutMinute = ((int) substr($pmOut, 0, 2) * 60) + (int) substr($pmOut, 3, 2);

        return $pmInMinute >= 12 * 60 && $pmInMinute < 13 * 60
            && $pmOutMinute >= 12 * 60 && $pmOutMinute < 13 * 60;
    }

    /**
     * Apply OB without replacing an actual punch in either DTR slot.
     * Empty time sentinels and existing special labels are treated as missing.
     *
     * @return array{0:string, 1:string}
     */
    private function applyObToMissingDtrPunches(string $timeIn, string $timeOut, array $specialLabels): array
    {
        return [
            $this->isActualDtrPunch($timeIn, $specialLabels) ? $timeIn : 'OB',
            $this->isActualDtrPunch($timeOut, $specialLabels) ? $timeOut : 'OB',
        ];
    }

    private function parseDurationMinutes($value): int
    {
        $text = strtolower(trim((string) $value));
        if ($text === '') {
            return 0;
        }

        if (preg_match('/^(\d+)\s*h(?:r|ours?)?\s*(\d+)\s*m(?:in(?:utes?)?)?$/', $text, $matches)) {
            return ((int) $matches[1] * 60) + (int) $matches[2];
        }

        if (preg_match('/^(\d+(?:\.\d+)?)\s*h(?:r|ours?)?$/', $text, $matches)) {
            return (int) round((float) $matches[1] * 60);
        }

        if (preg_match('/^(\d+)\s*m(?:in(?:utes?)?)?$/', $text, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function cutoffLabel(string $cutoff): string
    {
        return match ((string) $cutoff) {
            '1' => '15th of the Month',
            '2' => '30th of the Month',
            '3' => '15th & 30th of the Month',
            '4' => '1st Week',
            '5' => '2nd Week',
            '6' => '3rd Week',
            '7' => '4th Week',
            '8' => '5th Week',
            default => 'Period',
        };
    }

    private function formatPeriodLabel(string $month, string $year, string $cutoff): string
    {
        return sprintf(
            '%s/%s - %s',
            $year,
            str_pad($month, 2, '0', STR_PAD_LEFT),
            $this->cutoffLabel($cutoff)
        );
    }

    private function formatEmployeeReference(?EmployeeModel $employee, ?string $fallbackDtrId = null): string
    {
        if (!$employee) {
            return sprintf(
                'id=null, dtrid=%s, ecode=Unknown, name=Unknown',
                $this->formatAuditValue($fallbackDtrId)
            );
        }

        return sprintf(
            'id=%d, dtrid=%s, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->dtrid ?? null),
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($this->employeeName($employee))
        );
    }

    private function formatDeductionReference(?int $deductionId, ?DeductionModel $deduction = null): string
    {
        if (empty($deductionId)) {
            return 'null';
        }

        $deduction ??= DeductionModel::query()
            ->select('id', 'code', 'name')
            ->find($deductionId);

        return sprintf(
            'id=%d, code=%s, name=%s',
            $deductionId,
            $this->formatAuditValue($deduction?->code ?? 'Unknown'),
            $this->formatAuditValue($deduction?->name ?? 'Unknown')
        );
    }

    private function formatBenefitReference(?int $benefitId, ?BenefitModel $benefit = null): string
    {
        if (empty($benefitId)) {
            return 'null';
        }

        $benefit ??= BenefitModel::query()
            ->select('id', 'code', 'name')
            ->find($benefitId);

        return sprintf(
            'id=%d, code=%s, name=%s',
            $benefitId,
            $this->formatAuditValue($benefit?->code ?? 'Unknown'),
            $this->formatAuditValue($benefit?->name ?? 'Unknown')
        );
    }

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'All';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            $this->formatAuditValue($branch?->name ?? 'Unknown')
        );
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'All';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        return sprintf(
            'id=%d, name=%s',
            $departmentId,
            $this->formatAuditValue($department?->name ?? 'Unknown')
        );
    }

    private function formatDecimal(float $value, int $precision = 2): string
    {
        return number_format($value, $precision, '.', '');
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
            // keep silent to match project pattern
        }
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
