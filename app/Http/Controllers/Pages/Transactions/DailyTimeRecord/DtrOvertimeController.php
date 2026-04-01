<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DtrOvertimeController extends Controller
{
    private const MODULE_KEY = 'dtr_overtime';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:transact overtime record view')->only([
            'index',
            'load',
            'benefitTypes',
        ]);

        $this->middleware('permission:transact overtime record post')->only([
            'postForm',
            'postSave',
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
            activity: 'Viewed DTR overtime record page for reviewing overtime totals by payroll period.'
        );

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
        $monthInt   = (int) $validated['month'];
        $yearInt    = (int) $validated['year'];
        $cutoff     = (string) ($request->cutoff ?? '15');

        [$startDate, $endDate] = $this->resolvePeriod($yearInt, $monthInt, $cutoff);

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

        $otMap = collect();
        if (!$dtrIds->isEmpty() && Schema::hasTable('evaltime')) {
            $dateColumn = $this->firstExistingColumn('evaltime', ['ddate', 'dtrdate', 'datefile']);
            $employeeColumn = $this->firstExistingColumn('evaltime', ['emdtrid', 'emid']);
            $otColumn = $this->firstExistingColumn('evaltime', ['otime', 'otmin', 'otmins']);

            if ($dateColumn && $employeeColumn && $otColumn) {
                $otMap = DB::table('evaltime')
                    ->selectRaw("{$employeeColumn} as emdtrid, COALESCE(SUM({$otColumn}),0) as total_ot")
                    ->whereIn($employeeColumn, $dtrIds)
                    ->whereBetween($dateColumn, [$startDate, $endDate])
                    ->groupBy($employeeColumn)
                    ->pluck('total_ot', 'emdtrid');
            }
        }

        $list = $employees->values()->map(function (EmployeeModel $employee) use ($otMap) {
            $dtrid = (string) $employee->dtrid;
            $totalMinutes = (int) ($otMap[$dtrid] ?? 0);

            return [
                'employee_row_id' => (int) $employee->id,
                'employee_id'     => (string) ($employee->ecode ?? ''),
                'dtrid'           => $dtrid,
                'name'            => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'total_ot_minutes' => $totalMinutes,
                'no_ot'            => $this->formatLegacyDuration($totalMinutes),
                'can_post'         => $totalMinutes > 0,
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $list,
            ],
        ]);
    }

    public function benefitTypes(): JsonResponse
    {
        $rows = collect();

        if (Schema::hasTable('benefit')) {
            $query = DB::table('benefit');

            if (Schema::hasColumn('benefit', 'typebeni')) {
                $query->where('typebeni', 2);
            }

            $textColumn = $this->firstExistingColumn('benefit', ['code', 'name']);
            $rows = $query->orderBy($textColumn ?: 'id')->get();
        }

        return response()->json([
            'data' => $rows->map(function ($row) {
                $text = trim((string) ($row->code ?? ''));
                if ($text === '') {
                    $text = trim((string) ($row->name ?? 'Benefit'));
                }

                return [
                    'value' => (string) $row->id,
                    'text'  => $text,
                ];
            })->values()->all(),
        ]);
    }

    public function postForm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'  => ['required'],
            'month'  => ['required', 'integer', 'between:1,12'],
            'year'   => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3'],
        ]);

        $monthInt = (int) $validated['month'];
        $yearInt  = (int) $validated['year'];
        $cutoff   = (string) ($validated['cutoff'] ?? '15');
        $dtrid    = (string) $validated['dtrid'];

        $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
        if (!$employee) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        [$startDate, $endDate] = $this->resolvePeriod($yearInt, $monthInt, $cutoff);
        $hourlyRate = $this->resolveHourlyRate((int) $employee->id);
        $rows = $this->buildOtRows($dtrid, $startDate, $endDate, $hourlyRate);

        return response()->json([
            'data' => [
                'employee_name' => trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                ),
                'rows' => $rows['rows'],
                'grand_total' => $rows['grand_total'],
                'grand_total_text' => number_format($rows['grand_total'], 2),
            ],
        ]);
    }

    public function postSave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dtrid'        => ['required'],
            'month'        => ['required', 'integer', 'between:1,12'],
            'year'         => ['required', 'integer', 'between:2000,2100'],
            'cutoff'       => ['required', 'string', 'in:15,30,1530,1,2,3'],
            'post_month'   => ['required', 'integer', 'between:1,12'],
            'post_year'    => ['required', 'integer', 'between:2000,2100'],
            'post_cutoff'  => ['required', 'string', 'in:15,30,1530,1,2,3'],
            'benefit_id'   => ['nullable'],
            'rows'         => ['required', 'string'],
        ]);

        $employee = EmployeeModel::query()->where('dtrid', (string) $validated['dtrid'])->first();
        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $decodedRows = json_decode((string) $validated['rows'], true);
        if (!is_array($decodedRows) || count($decodedRows) === 0) {
            return response()->json([
                'status' => false,
                'message' => 'No OT rows to post.',
            ], 422);
        }

        $total = round(collect($decodedRows)->sum(function ($row) {
            return (float) ($row['total'] ?? 0);
        }), 2);

        if ($total <= 0 && !collect($decodedRows)->contains(fn ($row) => (float) ($row['hours'] ?? 0) > 0)) {
            return response()->json([
                'status' => false,
                'message' => 'No OT rows to post.',
            ], 422);
        }

        [$sourceStartDate, $sourceEndDate, $sourceLegacyPeriod] = $this->resolvePeriod(
            (int) $validated['year'],
            (int) $validated['month'],
            (string) $validated['cutoff']
        );
        [$postStartDate, $postEndDate, $postLegacyPeriod] = $this->resolvePeriod(
            (int) $validated['post_year'],
            (int) $validated['post_month'],
            (string) $validated['post_cutoff']
        );

        if (!Schema::hasTable('emotadd')) {
            return response()->json([
                'status' => false,
                'message' => 'emotadd table not found.',
            ], 422);
        }

        $recordKey = [
            'emdtrid' => (string) $validated['dtrid'],
            'monot'   => str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT),
            'yrot'    => (string) $validated['year'],
            'typeot'  => $sourceLegacyPeriod,
        ];

        $existingPostedOvertime = DB::table('emotadd')
            ->where($recordKey)
            ->first();

        $benefitId = is_numeric($validated['benefit_id'] ?? null)
            ? (int) $validated['benefit_id']
            : 0;

        DB::table('emotadd')->updateOrInsert(
            $recordKey,
            [
                'emid'       => (int) $employee->id,
                'paymon'     => str_pad((string) $validated['post_month'], 2, '0', STR_PAD_LEFT),
                'payyr'      => (string) $validated['post_year'],
                'paytype'    => $postLegacyPeriod,
                'payeeamt'   => $total,
                'payrelease' => 0,
                'benid'      => $benefitId,
            ]
        );

        $employeeReference = $this->formatEmployeeReference($employee);
        $sourcePeriod = $this->formatPeriodRange($sourceStartDate, $sourceEndDate);
        $postPeriod = $this->formatPeriodRange($postStartDate, $postEndDate);
        $benefitReference = $this->formatBenefitReference($benefitId);
        $rowsCount = count($decodedRows);

        if ($existingPostedOvertime) {
            $previousBenefitId = (int) ($existingPostedOvertime->benid ?? 0);
            $previousPostStartDate = null;
            $previousPostEndDate = null;

            if (
                isset($existingPostedOvertime->payyr, $existingPostedOvertime->paymon, $existingPostedOvertime->paytype)
                && is_numeric($existingPostedOvertime->payyr)
                && is_numeric($existingPostedOvertime->paymon)
            ) {
                [$previousPostStartDate, $previousPostEndDate] = $this->resolvePeriod(
                    (int) $existingPostedOvertime->payyr,
                    (int) $existingPostedOvertime->paymon,
                    (string) $existingPostedOvertime->paytype
                );
            }

            $previousPostPeriod = $previousPostStartDate && $previousPostEndDate
                ? $this->formatPeriodRange($previousPostStartDate, $previousPostEndDate)
                : 'Unknown';

            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated posted DTR overtime record: employee=' . $employeeReference
                . ', source_period=' . $sourcePeriod
                . ', post_period=' . $previousPostPeriod . ' -> ' . $postPeriod
                . ', benefit=' . $this->formatBenefitReference($previousBenefitId) . ' -> ' . $benefitReference
                . ', total=' . number_format((float) ($existingPostedOvertime->payeeamt ?? 0), 2, '.', '')
                . ' -> ' . number_format($total, 2, '.', '')
                . ', rows=' . $rowsCount . '.',
                employeeId: (int) $employee->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Posted DTR overtime record: employee=' . $employeeReference
                . ', source_period=' . $sourcePeriod
                . ', post_period=' . $postPeriod
                . ', benefit=' . $benefitReference
                . ', total=' . number_format($total, 2, '.', '')
                . ', rows=' . $rowsCount . '.',
                employeeId: (int) $employee->id
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'Overtime posted successfully.',
        ]);
    }

    private function buildOtRows(string $dtrid, string $startDate, string $endDate, float $hourlyRate): array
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
            ->whereBetween($dateColumn, [$startDate, $endDate])
            ->orderBy($dateColumn)
            ->get([
                DB::raw("{$dateColumn} as ddate"),
                DB::raw("COALESCE({$otColumn},0) as ot_minutes"),
            ]);

        $index = 1;
        foreach ($otRows as $row) {
            $minutes = (int) ($row->ot_minutes ?? 0);
            if ($minutes <= 0) {
                continue;
            }

            $hours = round($minutes / 60, 2);
            $ratePercent = 130.00;
            $lineTotal = round($hours * $hourlyRate * ($ratePercent / 100), 2);
            $grandTotal += $lineTotal;

            $rows[] = [
                'no' => $index++,
                'date' => (string) $row->ddate,
                'hours' => $hours,
                'rate_percent' => $ratePercent,
                'rate_percent_text' => number_format($ratePercent, 2),
                'rate_per_hour' => round($hourlyRate, 2),
                'rate_per_hour_text' => number_format($hourlyRate, 2),
                'total' => $lineTotal,
                'total_text' => number_format($lineTotal, 2),
            ];
        }

        return [
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
        ];
    }

    private function resolveHourlyRate(int $employeeId): float
    {
        if (Schema::hasTable('emsalary') && Schema::hasTable('salarygrade')) {
            $row = DB::table('emsalary as es')
                ->join('salarygrade as sg', 'sg.id', '=', 'es.salid')
                ->where('es.emid', $employeeId)
                ->first(['sg.hramt']);

            return round((float) ($row->hramt ?? 0), 2);
        }

        return 0.0;
    }

    private function resolvePeriod(int $year, int $month, string $cutoff): array
    {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return match ($cutoff) {
            '15', '1' => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
                1,
            ],
            '30', '2' => [
                sprintf('%04d-%02d-16', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
                2,
            ],
            '1530', '3' => [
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

    private function firstExistingColumn(string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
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

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . ($employee->full_name ?? trim(
                ($employee->lname ?? '') . ', ' .
                ($employee->fname ?? '') .
                (empty($employee->mname) ? '' : ' ' . $employee->mname)
            ))
            . ', dtrid=' . ($employee->dtrid ?? 'Unknown');
    }

    private function formatBenefitReference(int $benefitId): string
    {
        if ($benefitId <= 0) {
            return 'N/A';
        }

        $benefit = null;

        if (Schema::hasTable('benefit')) {
            try {
                $benefit = BenefitModel::query()
                    ->select('id', 'code', 'name')
                    ->find($benefitId);
            } catch (\Throwable) {
                $benefit = null;
            }
        }

        return 'id=' . $benefitId
            . ', code=' . ($benefit?->code ?? 'Unknown')
            . ', name=' . ($benefit?->name ?? 'Unknown');
    }

    private function formatPeriodRange(string $startDate, string $endDate): string
    {
        return $startDate . ' to ' . $endDate;
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep page functional even if logging fails
        }
    }
}
