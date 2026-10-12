<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\DepartmentModel;
use App\Services\Report\LeaveReportDataService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveCreditMonthly extends Controller
{
    private const MODULE_KEY = 'leave_credit_monthly_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveReportDataService $leaveReportData
    )
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report leave credit monthly'), 403);

        $departments = DepartmentModel::orderBy('name')->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed monthly leave credit report page for department-based leave credit balances.'
        );

        return view('pages.report.LeaveCredit.monthly', compact('departments'));
    }

    private function truncate($value, int $precision = 3): float
    {
        $value = (float) ($value ?? 0);
        $factor = 10 ** $precision;

        if ($value >= 0) {
            return floor($value * $factor) / $factor;
        }

        return ceil($value * $factor) / $factor;
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'month'         => ['nullable', 'integer', 'between:1,12'],
            'year'          => ['nullable', 'integer', 'digits:4'],
        ]);
    }

    private function rows(Request $request): Collection
    {
        $validated = $this->validateFilters($request);

        $departmentId = $validated['department_id'] ?? null;
        $month = isset($validated['month']) && $validated['month'] !== '' ? (int) $validated['month'] : null;
        $year = isset($validated['year']) && $validated['year'] !== '' ? (int) $validated['year'] : null;

    
        $hasBucket = Schema::hasColumn('leavefile', 'leave_credit_bucket');
        $hasSil = Schema::hasColumn('leaveconsume', 'sil');
        $leaveColumns = ['lc.emid', 'lc.dateeffect', 'lc.sl', 'lc.vl'];
        if ($hasSil) {
            $leaveColumns[] = 'lc.sil';
        }
        if ($hasBucket) {
            $leaveColumns[] = 'lf.leave_credit_bucket';
        }

        $leaveConsume = DB::table('leaveconsume as lc')
            ->leftJoin('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->join('employee as e', 'e.id', '=', 'lc.emid')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->when($year, function ($q) use ($year) {
                $q->whereYear('lc.dateeffect', $year);
            })
            ->when($month, function ($q) use ($month) {
                $q->whereMonth('lc.dateeffect', $month);
            })
            ->get($leaveColumns)
            ->groupBy('emid')
            ->map(function (Collection $rows) use ($hasBucket): object {
                $totals = ['vl' => 0.0, 'sl' => 0.0, 'sil' => 0.0];
                foreach ($rows as $row) {
                    $buckets = $this->leaveReportData->sourceUsageBuckets($row, $hasBucket);
                    foreach (array_keys($totals) as $bucket) {
                        $totals[$bucket] += $buckets[$bucket];
                    }
                }

                return (object) $totals;
            })
            ->all();

        $normalizedSourceIds = Schema::hasTable('dtr_leave_credit_conversions')
            ? DB::table('dtr_leave_credit_conversions')
                ->where('status', 'active')
                ->pluck('source_record_id')
                ->filter()
                ->map(fn ($id): string => (string) $id)
                ->all()
            : [];

        $latepost = collect();
        if (Schema::hasTable('laterecordpost') && Schema::hasTable('leavecreditrec')) {
            $latepost = DB::table('laterecordpost as lp')
                ->join('leavecreditrec as lcr', function ($join) {
                    $join->on('lcr.recid', '=', 'lp.id')
                        ->where('lcr.typerec', '=', '5');
                })
                ->join('employee as e', 'e.dtrid', '=', 'lp.emid')
                ->when($departmentId, function ($q) use ($departmentId) {
                    $q->where('e.dept', $departmentId);
                })
                ->when($year, function ($q) use ($year) {
                    $q->whereYear('lp.postdate', $year);
                })
                ->when($month, function ($q) use ($month) {
                    $q->whereMonth('lp.postdate', $month);
                })
                ->where('lp.crtype', '2')
                ->when($normalizedSourceIds !== [], fn ($q) => $q->whereNotIn('lp.id', $normalizedSourceIds))
                ->select('e.id as employee_id', 'lp.id as source_id', 'lcr.vacrec as vl', 'lcr.sickrec as sl')
                ->get()
                ->unique(fn ($row): string => (string) $row->employee_id . '|' . (string) $row->source_id)
                ->groupBy('employee_id')
                ->map(fn (Collection $rows): object => (object) [
                    'vl' => $rows->sum(fn ($row): float => (float) ($row->vl ?? 0)),
                    'sl' => $rows->sum(fn ($row): float => (float) ($row->sl ?? 0)),
                    'sil' => 0.0,
                ]);
        }

       
        $normalized = $this->normalizedConversionMap($departmentId, $year, $month);

        $employees = DB::table('employee as e')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->select('e.id', 'e.lname', 'e.fname', 'e.mname')
            ->get();

        return $employees->map(function ($emp) use ($leaveConsume, $latepost, $normalized) {
            $lc = $leaveConsume[$emp->id] ?? null;
            $lp = $latepost[$emp->id] ?? null;

            $vl = (float) ($lc->vl ?? 0)
                + (float) ($lp->vl ?? 0)
                + (float) ($normalized[$emp->id]['vl'] ?? 0);

            $sl = (float) ($lc->sl ?? 0)
                + (float) ($lp->sl ?? 0)
                + (float) ($normalized[$emp->id]['sl'] ?? 0);
            $sil = (float) ($lc->sil ?? 0)
                + (float) ($lp->sil ?? 0)
                + (float) ($normalized[$emp->id]['sil'] ?? 0);

            $middle = $emp->mname ? ' ' . $emp->mname : '';

            return [
                'employee_id'    => $emp->id,
                'employee_name'  => trim($emp->lname . ', ' . $emp->fname . $middle),
                'vacation_leave' => $this->truncate($vl, 3),
                'sick_leave'     => $this->truncate($sl, 3),
                'sil_leave'      => $this->truncate($sil, 3),
            ];
        })->values();
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit monthly'), 403);

        $data = $this->rows($request);

        return response()->json([
            'data' => $data,
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->can('report download leave credit monthly'), 403);

        $validated = $this->validateFilters($request);
        $data = $this->rows($request);

        $month = $request->filled('month') ? str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT) : 'all';
        $year = $request->filled('year') ? (string) $request->year : 'all';

        $filename = "leave_credit_monthly_{$year}_{$month}.csv";

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded monthly leave credit report CSV: department=' . $this->formatDepartmentReference(
                isset($validated['department_id']) ? (int) $validated['department_id'] : null
            ) . ', month=' . $this->formatMonthReference(
                isset($validated['month']) ? (int) $validated['month'] : null
            ) . ', year=' . (isset($validated['year']) ? (string) $validated['year'] : 'All years') . '.'
        );

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'No.',
                'Employee Name',
                'Vacation / VL Source Usage',
                'Sick / SL Source Usage',
                'Service Incentive / SIL Source Usage',
            ]);

            foreach ($data as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['employee_name'],
                    number_format((float) $row['vacation_leave'], 3, '.', ''),
                    number_format((float) $row['sick_leave'], 3, '.', ''),
                    number_format((float) $row['sil_leave'], 3, '.', ''),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if (! $departmentId) {
            return 'All departments';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        return 'id=' . $departmentId . ', name=' . ($department?->name ?? 'Unknown');
    }

    /** @return array<int|string, array{vl: float, sl: float, sil: float}> */
    private function normalizedConversionMap(?int $departmentId, ?int $year, ?int $month): array
    {
        if (! Schema::hasTable('dtr_leave_credit_conversions')) {
            return [];
        }

        $hasPostingMode = Schema::hasColumn('dtr_leave_credit_conversions', 'posting_mode');
        $hasCreditMonth = Schema::hasColumn('dtr_leave_credit_conversions', 'credit_month');

        return DB::table('dtr_leave_credit_conversions as conversion')
            ->join('employee as e', 'e.id', '=', 'conversion.employee_id')
            ->where('conversion.status', 'active')
            ->when($hasPostingMode, fn ($q) => $q->where('conversion.posting_mode', 'leave_credit'))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->when($year, fn ($q) => $q->where('conversion.credit_year', $year))
            ->when($month, fn ($q) => $hasCreditMonth
                ? $q->where('conversion.credit_month', $month)
                : $q->whereMonth('conversion.source_date', $month))
            ->select('conversion.employee_id', 'conversion.bucket', 'conversion.leave_units')
            ->get()
            ->groupBy('employee_id')
            ->map(function (Collection $rows): array {
                $totals = ['vl' => 0.0, 'sl' => 0.0, 'sil' => 0.0];
                foreach ($rows as $row) {
                    $bucket = strtolower((string) ($row->bucket ?? ''));
                    if (array_key_exists($bucket, $totals)) {
                        $totals[$bucket] += (float) ($row->leave_units ?? 0);
                    }
                }

                return $totals;
            })
            ->all();
    }

    private function formatMonthReference(?int $month): string
    {
        if (! $month) {
            return 'All months';
        }

        return match ($month) {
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
            default => 'Unknown',
        };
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
            //
        }
    }
}
