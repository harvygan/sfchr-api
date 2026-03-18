<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryModel;
use App\Models\EvalTime;
use App\Models\LateRecordPost;
use App\Models\SchedSpecial;
use App\Models\System\LogHistory;
use App\Services\DTR\DtrEvaluationService;
use App\Services\DTR\DtrOtEvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrRecordController extends Controller
{
    public function __construct(
        private DtrEvaluationService $dtrEvaluationService,
        private DtrOtEvaluationService $dtrOtEvaluationService
    ) {
        $this->middleware('auth');
    }

    public function index(): View
    {
        $this->logHistory('View DTR Record Page', 'View');

        return view('pages.transaction.daily_time_record.dtr_record');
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

        $postedLateMap = [];
        if (!$dtrIds->isEmpty() && Schema::hasTable('laterecordpost')) {
            $postedLateMap = LateRecordPost::query()
                ->selectRaw('emid, COALESCE(SUM(nolate),0) AS total_posted')
                ->whereIn('emid', $dtrIds)
                ->where('recmon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('recyr', (string) $year)
                ->where('rtype', $cutoff)
                ->groupBy('emid')
                ->pluck('total_posted', 'emid')
                ->toArray();
        }

        $otMap = $this->loadOvertimeMap($dtrIds, $from, $to);

        $rows = [];
        foreach ($employees as $index => $employee) {
            $empId = (int) $employee->id;
            $dtrId = (string) ($employee->dtrid ?? '');
            $empCode = (string) ($employee->ecode ?? '');

            $status = ((int) ($statusMap[$empId] ?? 1) === 0)
                ? 'Regular'
                : 'Probationary';

            $lateMinutes = (int) ($lateMap[$dtrId] ?? 0);
            $postedLateMinutes = (int) ($postedLateMap[$dtrId] ?? 0);
            $remainingLate = max(0, $lateMinutes - $postedLateMinutes);
            $otMinutes = (int) ($otMap[$dtrId] ?? 0);

            $rows[] = [
                'no'              => $index + 1,
                'employee_row_id' => (int) $employee->id,
                'dtrid'           => $dtrId,
                'empid'           => $empCode,
                'name'            => $this->employeeName($employee),
                'status'          => $status,
                'late'            => $this->gdayhrmin($remainingLate),
                'late_minutes'    => $remainingLate,
                'ot'              => $this->gdayhrmin($otMinutes),
                'ot_minutes'      => $otMinutes,
            ];
        }

        $this->logHistory(
            'Load DTR Record: ' . json_encode([
                'branch'     => $branch,
                'department' => $department,
                'month'      => $month,
                'year'       => $year,
                'cutoff'     => $cutoff,
                'base_from'  => $from,
                'base_to'    => $to,
            ]),
            'View'
        );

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
                'ss.emid as employee_id',
                'e.lname',
                'e.fname',
                'e.mname',
            ])
            ->where('ss.lmnth', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('ss.lyr', (string) $year)
            ->where('e.emrem', 1)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get();

        $list = $rows->values()->map(function ($row, int $index) {
            return [
                'no'            => $index + 1,
                'employee_id'   => (string) $row->employee_id,
                'employee_name' => trim(
                    ($row->lname ?? '') . ', ' .
                    ($row->fname ?? '') .
                    (!empty($row->mname) ? ' ' . $row->mname : '')
                ),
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

        return response()->json([
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function latePostForm(Request $request): JsonResponse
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

        $remainingLate = $this->getRemainingLateMinutesForPeriod($dtrid, $month, $year, $cutoff, $from, $to);
        $salaryRate = $this->resolveEmployeeRates((int) $employee->id);
        $split = $this->splitMinutes($remainingLate);

        $dayEquivalent = (float) $split['days'];
        $hourEquivalent = (float) $split['hours'];
        $minuteEquivalent = round($split['minutes'] / 480, 4);

        $slRem = $this->resolveLeaveBalance((int) $employee->id, 'sl');
        $vlRem = $this->resolveLeaveBalance((int) $employee->id, 'vl');

        return response()->json([
            'data' => [
                'employee_name' => $this->employeeName($employee),
                'salary' => [
                    'days' => [
                        'late' => $split['days'],
                        'equivalent' => $dayEquivalent,
                        'post' => $dayEquivalent,
                        'rate' => $salaryRate['daily'],
                        'total' => round($dayEquivalent * $salaryRate['daily'], 2),
                    ],
                    'hours' => [
                        'late' => $split['hours'],
                        'equivalent' => $hourEquivalent,
                        'post' => $hourEquivalent,
                        'rate' => $salaryRate['hourly'],
                        'total' => round($hourEquivalent * $salaryRate['hourly'], 2),
                    ],
                    'minutes' => [
                        'late' => $split['minutes'],
                        'equivalent' => $minuteEquivalent,
                        'post' => $minuteEquivalent,
                        'rate' => $salaryRate['daily'],
                        'total' => round($minuteEquivalent * $salaryRate['daily'], 2),
                    ],
                    'grand_total' => round(
                        ($dayEquivalent * $salaryRate['daily']) +
                        ($hourEquivalent * $salaryRate['hourly']) +
                        ($minuteEquivalent * $salaryRate['daily']),
                        2
                    ),
                ],
                'leave' => [
                    'sl_remaining' => $slRem,
                    'vl_remaining' => $vlRem,
                    'total_remaining' => round($slRem + $vlRem, 3),
                    'days' => [
                        'late' => $split['days'],
                        'equivalent' => $dayEquivalent,
                        'sl_post' => 0,
                        'vl_post' => $dayEquivalent,
                    ],
                    'hours' => [
                        'late' => $split['hours'],
                        'equivalent' => $hourEquivalent,
                        'sl_post' => 0,
                        'vl_post' => 0,
                    ],
                    'minutes' => [
                        'late' => $split['minutes'],
                        'equivalent' => $minuteEquivalent,
                        'sl_post' => 0,
                        'vl_post' => $minuteEquivalent,
                    ],
                    'sl_total' => 0,
                    'vl_total' => round($dayEquivalent + $minuteEquivalent, 3),
                ],
            ],
        ]);
    }

    public function latePostSalary(Request $request): JsonResponse
    {
        $request->validate([
            'dtrid' => ['required', 'string'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required'],
            'post_days' => ['nullable', 'numeric'],
            'post_hours' => ['nullable', 'numeric'],
            'post_minutes_equivalent' => ['nullable', 'numeric'],
            'deduction_type' => ['nullable', 'string'],
        ]);

        if (!Schema::hasTable('laterecordpost')) {
            return response()->json([
                'status' => false,
                'message' => 'laterecordpost table not found.',
            ], 422);
        }

        $employee = EmployeeModel::query()->where('dtrid', (string) $request->dtrid)->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $minutes = ((float) $request->post_days * 480)
            + ((float) $request->post_hours * 60)
            + round((float) $request->post_minutes_equivalent * 480);

        if ($minutes <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Nothing to post.',
            ], 422);
        }

        $payload = [];
        if (Schema::hasColumn('laterecordpost', 'emid')) {
            $payload['emid'] = (string) $request->dtrid;
        }
        if (Schema::hasColumn('laterecordpost', 'recmon')) {
            $payload['recmon'] = str_pad((string) $request->post_month, 2, '0', STR_PAD_LEFT);
        }
        if (Schema::hasColumn('laterecordpost', 'recyr')) {
            $payload['recyr'] = (string) $request->post_year;
        }
        if (Schema::hasColumn('laterecordpost', 'rtype')) {
            $payload['rtype'] = (string) $request->post_cutoff;
        }
        if (Schema::hasColumn('laterecordpost', 'nolate')) {
            $payload['nolate'] = (int) round($minutes);
        }
        if (Schema::hasColumn('laterecordpost', 'remarks')) {
            $payload['remarks'] = 'SALARY';
        }
        if (Schema::hasColumn('laterecordpost', 'dtype')) {
            $payload['dtype'] = (string) ($request->deduction_type ?: 'salary');
        }
        if (Schema::hasColumn('laterecordpost', 'dateposted')) {
            $payload['dateposted'] = now()->toDateString();
        }
        if (Schema::hasColumn('laterecordpost', 'uid')) {
            $payload['uid'] = auth()->id();
        }

        DB::table('laterecordpost')->insert($payload);

        $this->logHistory("Late Salary Post: DTR ID {$request->dtrid}, minutes {$minutes}", 'Create');

        return response()->json([
            'status' => true,
            'message' => 'Late salary posted successfully.',
        ]);
    }

    public function latePostLeave(Request $request): JsonResponse
    {
        $request->validate([
            'dtrid' => ['required', 'string'],
            'post_date' => ['required', 'date'],
            'sl_days' => ['nullable', 'numeric'],
            'sl_hours' => ['nullable', 'numeric'],
            'sl_minutes_equivalent' => ['nullable', 'numeric'],
            'vl_days' => ['nullable', 'numeric'],
            'vl_hours' => ['nullable', 'numeric'],
            'vl_minutes_equivalent' => ['nullable', 'numeric'],
        ]);

        if (!Schema::hasTable('laterecordpost')) {
            return response()->json([
                'status' => false,
                'message' => 'laterecordpost table not found.',
            ], 422);
        }

        $employee = EmployeeModel::query()->where('dtrid', (string) $request->dtrid)->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $slEq = (float) $request->sl_days + ((float) $request->sl_hours / 8) + (float) $request->sl_minutes_equivalent;
        $vlEq = (float) $request->vl_days + ((float) $request->vl_hours / 8) + (float) $request->vl_minutes_equivalent;

        if ($slEq <= 0 && $vlEq <= 0) {
            return response()->json([
                'status' => false,
                'message' => 'Nothing to post.',
            ], 422);
        }

        $records = [];

        if ($slEq > 0) {
            $records[] = $this->buildLateLeavePayload((string) $request->dtrid, (string) $request->post_date, $slEq, 'SL');
        }

        if ($vlEq > 0) {
            $records[] = $this->buildLateLeavePayload((string) $request->dtrid, (string) $request->post_date, $vlEq, 'VL');
        }

        DB::table('laterecordpost')->insert($records);

        $this->logHistory("Late Leave Post: DTR ID {$request->dtrid}", 'Create');

        return response()->json([
            'status' => true,
            'message' => 'Late leave credit posted successfully.',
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

        return response()->json([
            'data' => [
                'employee_name' => $this->employeeName($employee),
                'rows' => $rows['rows'],
                'grand_total' => $rows['grand_total'],
                'grand_total_text' => number_format($rows['grand_total'], 2),
            ],
        ]);
    }

    public function otPostSave(Request $request): JsonResponse
    {
        $request->validate([
            'dtrid' => ['required', 'string'],
            'post_month' => ['required'],
            'post_year' => ['required'],
            'post_cutoff' => ['required'],
            'benefit_type' => ['nullable', 'string'],
            'rows' => ['nullable', 'string'],
        ]);

        $decodedRows = json_decode((string) $request->rows, true);
        if (!is_array($decodedRows) || count($decodedRows) === 0) {
            return response()->json([
                'status' => false,
                'message' => 'No OT rows to post.',
            ], 422);
        }

        $otPostTable = $this->resolveOtPostTable();
        if (!$otPostTable) {
            return response()->json([
                'status' => false,
                'message' => 'No OT posting table found in this database.',
            ], 422);
        }

        $insertRows = [];
        foreach ($decodedRows as $row) {
            $hours = (float) ($row['hours'] ?? 0);
            if ($hours <= 0) {
                continue;
            }

            $payload = [];
            if (Schema::hasColumn($otPostTable, 'emid')) {
                $payload['emid'] = (string) $request->dtrid;
            }
            if (Schema::hasColumn($otPostTable, 'dtremid')) {
                $payload['dtremid'] = (string) $request->dtrid;
            }
            if (Schema::hasColumn($otPostTable, 'ddate')) {
                $payload['ddate'] = (string) ($row['date'] ?? now()->toDateString());
            }
            if (Schema::hasColumn($otPostTable, 'datefile')) {
                $payload['datefile'] = (string) ($row['date'] ?? now()->toDateString());
            }
            if (Schema::hasColumn($otPostTable, 'recmon')) {
                $payload['recmon'] = str_pad((string) $request->post_month, 2, '0', STR_PAD_LEFT);
            }
            if (Schema::hasColumn($otPostTable, 'recyr')) {
                $payload['recyr'] = (string) $request->post_year;
            }
            if (Schema::hasColumn($otPostTable, 'rtype')) {
                $payload['rtype'] = (string) $request->post_cutoff;
            }
            if (Schema::hasColumn($otPostTable, 'nohrs')) {
                $payload['nohrs'] = $hours;
            }
            if (Schema::hasColumn($otPostTable, 'hours')) {
                $payload['hours'] = $hours;
            }
            if (Schema::hasColumn($otPostTable, 'othrs')) {
                $payload['othrs'] = $hours;
            }
            if (Schema::hasColumn($otPostTable, 'remarks')) {
                $payload['remarks'] = (string) ($request->benefit_type ?: 'overtime');
            }
            if (Schema::hasColumn($otPostTable, 'uid')) {
                $payload['uid'] = auth()->id();
            }

            $insertRows[] = $payload;
        }

        if (count($insertRows) === 0) {
            return response()->json([
                'status' => false,
                'message' => 'No OT rows to post.',
            ], 422);
        }

        DB::table($otPostTable)->insert($insertRows);

        $this->logHistory("OT Post: DTR ID {$request->dtrid}", 'Create');

        return response()->json([
            'status' => true,
            'message' => 'OT posted successfully.',
        ]);
    }

    public function adjustmentGrid(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $dtrid = (string) $request->input('dtrid');

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $table = $this->resolveDtrTable();

        $rows = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $weekday = date('D', strtotime($date));

            $record = null;
            if ($table) {
                $record = DB::table($table)
                    ->where($this->firstExistingColumn($table, ['emid', 'emdtrid']), $dtrid)
                    ->where($this->firstExistingColumn($table, ['dtrdate', 'ddate', 'datefile']), $date)
                    ->first();
            }

            $rows[] = [
                'day_no' => $day,
                'date' => $date,
                'weekday' => $weekday,
                'record_id' => $record->id ?? null,
                'amin' => $record->amin ?? '',
                'amout' => $record->amout ?? '',
                'pmin' => $record->pmin ?? '',
                'pmout' => $record->pmout ?? '',
            ];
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

        if (!Schema::hasTable('muser')) {
            return response()->json([
                'status' => false,
                'message' => 'Password verification table not found.',
            ], 422);
        }

        $user = DB::table('muser')
            ->where('levid', '1')
            ->where('spassword', md5((string) $request->password))
            ->first();

        return response()->json([
            'status' => (bool) $user,
        ]);
    }

    public function updateAdjustment(Request $request): JsonResponse
    {
        $request->validate([
            'record_id' => ['nullable'],
            'dtrid'     => ['required'],
            'date'      => ['required', 'date'],
            'field'     => ['required', 'in:amin,amout,pmin,pmout'],
            'value'     => ['nullable', 'string', 'max:20'],
        ]);

        $table = $this->resolveDtrTable();

        if (!$table) {
            return response()->json([
                'status' => false,
                'message' => 'DTR table not found.',
            ], 422);
        }

        $employeeColumn = $this->firstExistingColumn($table, ['emid', 'emdtrid']);
        $dateColumn = $this->firstExistingColumn($table, ['dtrdate', 'ddate', 'datefile']);

        if (!$employeeColumn || !$dateColumn) {
            return response()->json([
                'status' => false,
                'message' => 'DTR structure is invalid.',
            ], 422);
        }

        $recordId = $request->record_id;
        $dtrid = (string) $request->dtrid;
        $date = (string) $request->date;
        $field = (string) $request->field;
        $value = trim((string) $request->value);

        DB::beginTransaction();

        try {
            if ($recordId) {
                DB::table($table)
                    ->where('id', $recordId)
                    ->update([$field => $value === '' ? null : $value]);
            } else {
                $existing = DB::table($table)
                    ->where($employeeColumn, $dtrid)
                    ->where($dateColumn, $date)
                    ->first();

                if ($existing) {
                    DB::table($table)
                        ->where('id', $existing->id)
                        ->update([$field => $value === '' ? null : $value]);
                    $recordId = $existing->id;
                } else {
                    $payload = [
                        $employeeColumn => $dtrid,
                        $dateColumn => $date,
                        'amin' => null,
                        'amout' => null,
                        'pmin' => null,
                        'pmout' => null,
                        $field => $value === '' ? null : $value,
                    ];

                    if (Schema::hasColumn($table, 'olev')) {
                        $payload['olev'] = 0;
                    }
                    if (Schema::hasColumn($table, 'cntprob')) {
                        $payload['cntprob'] = 1;
                    }
                    if (Schema::hasColumn($table, 'otdtr')) {
                        $payload['otdtr'] = 0;
                    }

                    $recordId = DB::table($table)->insertGetId($payload);
                }
            }

            DB::commit();

            $this->logHistory(
                "Modify DTR: {$date}, DTR ID {$dtrid}, field {$field}, value {$value}",
                'Update'
            );

            return response()->json([
                'status' => true,
                'record_id' => $recordId,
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
            'file' => ['required', 'file', 'mimes:csv,txt,dat'],
        ]);

        if (!Schema::hasTable('dtrmac')) {
            return response()->json([
                'status'  => false,
                'message' => 'Table dtrmac does not exist.',
            ], 422);
        }

        try {
            $path = $request->file('file')->getRealPath();
            $handle = fopen($path, 'r');

            if (!$handle) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Unable to read file.',
                ], 422);
            }

            fgetcsv($handle, 0, ',');

            $inserted = 0;
            DB::beginTransaction();

            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                if (count($row) < 4) {
                    continue;
                }

                $emid = trim((string) $row[0]);
                $dateTimeRaw = trim((string) $row[1]);
                $dno = trim((string) $row[2]);
                $dtype = trim((string) $row[3]);

                if ($emid === '' || $dateTimeRaw === '') {
                    continue;
                }

                $dt = date_create($dateTimeRaw);
                if (!$dt) {
                    continue;
                }

                $ddate = $dt->format('Y-m-d');
                $dtime = $dt->format('H:i:s');

                $exists = DB::table('dtrmac')
                    ->where('emid', $emid)
                    ->where('ddate', $ddate)
                    ->where('dtime', $dtime)
                    ->where('dtype', $dtype)
                    ->exists();

                if (!$exists) {
                    DB::table('dtrmac')->insert([
                        'emid'  => $emid,
                        'ddate' => $ddate,
                        'dtime' => $dtime,
                        'dno'   => $dno === '' ? 0 : $dno,
                        'dtype' => $dtype === '' ? null : $dtype,
                    ]);
                    $inserted++;
                }
            }

            fclose($handle);
            DB::commit();

            $this->logHistory("Import DTR: {$inserted} record(s) added", 'Create');

            return response()->json([
                'status'  => true,
                'message' => "Imported successfully. {$inserted} record(s) added.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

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

        DB::transaction(function () use ($from, $to) {
            $this->deleteRangeByDate('dtrrec', ['dtrdate', 'ddate', 'datefile'], $from, $to);
            $this->deleteRangeByDate('dtrrecprint', ['dtrdate', 'ddate', 'datefile'], $from, $to);
            $this->deleteRangeByDate('evaltime', ['ddate', 'dtrdate', 'datefile'], $from, $to);
        });

        $this->logHistory("Delete DTR Batch: {$from} to {$to}", 'Delete');

        return response()->json([
            'status'  => true,
            'message' => 'DTR records deleted successfully.',
        ]);
    }

    public function deleteOne(Request $request): JsonResponse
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

        DB::transaction(function () use ($dtrid, $from, $to) {
            $this->deleteEmployeeRange('dtrrec', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $dtrid, $from, $to);
            $this->deleteEmployeeRange('dtrrecprint', ['emid', 'emdtrid'], ['dtrdate', 'ddate', 'datefile'], $dtrid, $from, $to);
            $this->deleteEmployeeRange('evaltime', ['emdtrid', 'emid'], ['ddate', 'dtrdate', 'datefile'], $dtrid, $from, $to);
        });

        $this->logHistory("Delete Employee DTR: {$dtrid}, {$from} to {$to}", 'Delete');

        return response()->json([
            'status'  => true,
            'message' => 'Employee DTR records deleted successfully.',
        ]);
    }

    public function printOne(Request $request): View
    {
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

        $this->logHistory(
            "Print DTR One: employee_id {$employee->id}, {$print['month_label']}, range {$from} to {$to}",
            'Print'
        );

        return view('pages.transaction.daily_time_record.dtr_record_print_one', $print);
    }

    public function printAll(Request $request): View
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

        $documents = $employees->map(function ($employee) use ($month, $year, $from, $to) {
            return $this->buildCsForm48Data($employee, $month, $year, $from, $to);
        });

        $this->logHistory("Print DTR All: {$month}/{$year}, range {$from} to {$to}", 'Print');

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

            $this->logHistory("Evaluate All DTR: {$from} to {$to}", 'Update');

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

    public function evaluateMonthlyAll(Request $request): JsonResponse
    {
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

        if (!Schema::hasTable('schedspecial')) {
            return response()->json([
                'status' => false,
                'message' => 'schedspecial table not found.',
            ], 422);
        }

        $employees = DB::table('schedspecial as ss')
            ->join('employee as e', 'e.dtrid', '=', 'ss.emid')
            ->where('ss.lmnth', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('ss.lyr', (string) $year)
            ->where('e.emrem', 1)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'e.id',
                'e.dtrid',
            ]);

        DB::beginTransaction();
        try {
            $this->dtrEvaluationService->evaluate([
                'employees' => $employees,
                'from' => $from,
                'to' => $to,
            ]);

            DB::commit();

            $this->logHistory("Evaluate Monthly DTR: {$from} to {$to}", 'Update');

            return response()->json([
                'status' => true,
                'message' => 'Monthly DTR evaluation completed.',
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

    public function evaluateOne(Request $request): JsonResponse
    {
        $month = is_numeric($request->month) ? (int) $request->month : (int) date('n');
        $year = is_numeric($request->year) ? (int) $request->year : (int) date('Y');
        $cutoff = is_numeric($request->cutoff) ? (string) (int) $request->cutoff : '1';
        $monthlyMode = (int) $request->input('monthly_mode', 0);

        [$from, $to] = $monthlyMode === 1
            ? $this->resolveRange($month, $year, $cutoff, $request->input('base_from'), $request->input('base_to'))
            : $this->resolveRange($month, $year, '3', null, null);

        $dtrid = (string) ($request->input('emp_id') ?: $request->input('dtrid'));

        DB::beginTransaction();
        try {
            $this->dtrEvaluationService->evaluateEmployee($dtrid, $from, $to);

            DB::commit();

            $this->logHistory("Evaluate One DTR: {$dtrid}, {$from} to {$to}", 'Update');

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

        [$from, $to] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $request->input('base_from'),
            $request->input('base_to')
        );

        $dtrid = (string) ($request->input('emp_id') ?: $request->input('dtrid'));

        DB::beginTransaction();
        try {
            $this->dtrOtEvaluationService->evaluateEmployeeOt($dtrid, $from, $to);

            DB::commit();

            $this->logHistory("Evaluate OT One: {$dtrid}, {$from} to {$to}", 'Update');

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
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        $printTable = $this->resolveDtrPrintTable();
        $printMap = [];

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
                    ]);

                foreach ($printRows as $row) {
                    $printMap[$row->dtrdate] = $row;
                }
            }
        }

        $evalMap = [];
        if (Schema::hasTable('evaltime')) {
            $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);

            if ($dateColumn && $employeeColumn) {
                $evalRows = DB::table('evaltime')
                    ->selectRaw("
                        {$dateColumn} as ddate,
                        COALESCE(nlateam,0) as nlateam,
                        COALESCE(nlateoutam,0) as nlateoutam,
                        COALESCE(nlatepm,0) as nlatepm,
                        COALESCE(nlateoutpm,0) as nlateoutpm
                    ")
                    ->where($employeeColumn, $employee->dtrid)
                    ->whereBetween($dateColumn, [$from, $to])
                    ->get();

                foreach ($evalRows as $row) {
                    $evalMap[$row->ddate] = $row;
                }
            }
        }

        $totalLate = 0;
        $totalLateAm = 0;
        $totalLatePm = 0;
        $totalOt = 0;

        if (Schema::hasTable('evaltime')) {
            $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
            $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

            if ($dateColumn && $employeeColumn) {
                $totals = DB::table('evaltime')
                    ->selectRaw("
                        COALESCE(SUM(nlateam),0) + COALESCE(SUM(nlateoutam),0) + COALESCE(SUM(nlatepm),0) + COALESCE(SUM(nlateoutpm),0) as total_late,
                        COALESCE(SUM(nlateam),0) + COALESCE(SUM(nlateoutam),0) as total_late_am,
                        COALESCE(SUM(nlatepm),0) + COALESCE(SUM(nlateoutpm),0) as total_late_pm,
                        COALESCE(SUM(" . ($otColumn ?: '0') . "),0) as total_ot
                    ")
                    ->where($employeeColumn, $employee->dtrid)
                    ->whereBetween($dateColumn, [$from, $to])
                    ->first();

                $totalLate = (int) ($totals->total_late ?? 0);
                $totalLateAm = (int) ($totals->total_late_am ?? 0);
                $totalLatePm = (int) ($totals->total_late_pm ?? 0);
                $totalOt = (int) ($totals->total_ot ?? 0);
            }
        }

        $days = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $printRow = $printMap[$date] ?? null;
            $evalRow = $evalMap[$date] ?? null;

            $lateAm = 0;
            $latePm = 0;

            if ($evalRow) {
                $lateAm = (int) ($evalRow->nlateam ?? 0) + (int) ($evalRow->nlateoutam ?? 0);
                $latePm = (int) ($evalRow->nlatepm ?? 0) + (int) ($evalRow->nlateoutpm ?? 0);
            }

            $days[] = [
                'day' => $day,
                'date' => $date,
                'am_in' => $this->formatPrintTime($printRow->amin ?? ''),
                'am_out' => $this->formatPrintTime($printRow->amout ?? ''),
                'pm_in' => $this->formatPrintTime($printRow->pmin ?? ''),
                'pm_out' => $this->formatPrintTime($printRow->pmout ?? ''),
                'late_am' => $this->comdhm($lateAm),
                'late_pm' => $this->comdhm($latePm),
                'undertime' => $this->comdhm($lateAm + $latePm),
            ];
        }

        return [
            'employee' => $employee,
            'employee_name_upper' => strtoupper(trim($employee->lname . ', ' . $employee->fname . ($employee->mname ? ' ' . $employee->mname : ''))),
            'month_label' => date('F Y', strtotime($monthStart)),
            'days' => $days,
            'total_late' => $this->gdayhrmin($totalLate),
            'total_late_am' => $this->gdayhrmin($totalLateAm),
            'total_late_pm' => $this->gdayhrmin($totalLatePm),
            'total_ot' => $this->gdayhrmin($totalOt),
            'range_from' => $from,
            'range_to' => $to,
        ];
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
            ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM(nlateam),0) + COALESCE(SUM(nlateoutam),0) + COALESCE(SUM(nlatepm),0) + COALESCE(SUM(nlateoutpm),0) AS nolate")
            ->whereIn($employeeColumn, $dtrIds)
            ->whereBetween($dateColumn, [$from, $to])
            ->groupBy($employeeColumn)
            ->pluck('nolate', 'emdtrid')
            ->toArray();
    }

    private function loadOvertimeMap($dtrIds, string $from, string $to): array
    {
        if ($dtrIds->isEmpty()) {
            return [];
        }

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

                $minutes = [];
                foreach ($rows as $key => $hours) {
                    $minutes[(string) $key] = (int) round(((float) $hours) * 60);
                }

                return $minutes;
            }
        }

        if (!Schema::hasTable('evaltime')) {
            return [];
        }

        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

        if (!$dateColumn || !$employeeColumn || !$otColumn) {
            return [];
        }

        return DB::table('evaltime')
            ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM({$otColumn}),0) as total_ot")
            ->whereIn($employeeColumn, $dtrIds)
            ->whereBetween($dateColumn, [$from, $to])
            ->groupBy($employeeColumn)
            ->pluck('total_ot', 'emdtrid')
            ->toArray();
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

            $posted = (int) $query->sum(Schema::hasColumn('laterecordpost', 'nolate') ? 'nolate' : DB::raw('0'));
        }

        return max(0, $lateMinutes - $posted);
    }

    private function resolveEmployeeRates(int $employeeId): array
    {
        $monthly = 0.0;

        if (Schema::hasTable('emsalary')) {
            $salary = DB::table('emsalary')->where('emid', $employeeId)->first();

            if ($salary) {
                foreach (['salary', 'msalary', 'monthsalary', 'bsalary', 'basicpay'] as $col) {
                    if (isset($salary->$col) && is_numeric($salary->$col)) {
                        $monthly = (float) $salary->$col;
                        break;
                    }
                }
            }
        }

        $daily = $monthly > 0 ? $monthly / 22 : 0.0;
        $hourly = $daily / 8;

        return [
            'monthly' => round($monthly, 2),
            'daily' => round($daily, 2),
            'hourly' => round($hourly, 2),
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

    private function buildOtPostingRows(string $dtrid, string $from, string $to, float $hourlyRate): array
    {
        $rows = [];
        $grandTotal = 0.0;

        if (!Schema::hasTable('evaltime')) {
            return ['rows' => [], 'grand_total' => 0.0];
        }

        $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
        $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
        $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

        if (!$dateColumn || !$employeeColumn || !$otColumn) {
            return ['rows' => [], 'grand_total' => 0.0];
        }

        $otRows = DB::table('evaltime')
            ->where($employeeColumn, $dtrid)
            ->whereBetween($dateColumn, [$from, $to])
            ->orderBy($dateColumn)
            ->get([
                DB::raw("{$dateColumn} as ddate"),
                DB::raw("COALESCE({$otColumn},0) as ot_minutes"),
            ]);

        $i = 1;
        foreach ($otRows as $row) {
            $minutes = (int) $row->ot_minutes;
            if ($minutes <= 0) {
                continue;
            }

            $hours = round($minutes / 60, 2);
            $ratePercent = 130.00;
            $total = round($hours * $hourlyRate * ($ratePercent / 100), 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $i++,
                'date' => $row->ddate,
                'hours' => $hours,
                'rate_percent' => $ratePercent,
                'rate_percent_text' => number_format($ratePercent, 2),
                'rate_per_hour' => round($hourlyRate, 2),
                'rate_per_hour_text' => number_format($hourlyRate, 2),
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return [
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
        ];
    }

    private function deleteRangeByDate(string $table, array $dateColumns, string $from, string $to): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $dateColumn = $this->firstExistingColumn($table, $dateColumns);
        if (!$dateColumn) {
            return;
        }

        DB::table($table)
            ->whereBetween($dateColumn, [$from, $to])
            ->delete();
    }

    private function deleteEmployeeRange(string $table, array $employeeColumns, array $dateColumns, string $employeeValue, string $from, string $to): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $employeeColumn = $this->firstExistingColumn($table, $employeeColumns);
        $dateColumn = $this->firstExistingColumn($table, $dateColumns);

        if (!$employeeColumn || !$dateColumn) {
            return;
        }

        DB::table($table)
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

    private function formatPrintTime($value): string
    {
        $value = trim((string) $value);

        if ($value === '' || $value === '0') {
            return '';
        }

        if (in_array($value, ['Leave', 'OB', 'TO', 'Holiday'])) {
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
            // keep silent to match project pattern
        }
    }
}