<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\DepartmentModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveCreditMonthly extends Controller
{
    private const MODULE_KEY = 'leave_credit_monthly_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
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
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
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

        /*LEAVECONSUME + LEAVEFILE*/
        $leaveConsume = DB::table('leaveconsume as lc')
            ->join('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->when($year, function ($q) use ($year) {
                $q->whereYear('lc.datefile', $year);
            })
            ->when($month, function ($q) use ($month) {
                $q->whereMonth('lc.datefile', $month);
            })
            ->selectRaw('
                e.id as employee_id,
                COALESCE(SUM(lc.vl), 0) as vl,
                COALESCE(SUM(lc.sl), 0) as sl
            ')
            ->groupBy('e.id')
            ->get()
            ->keyBy('employee_id');

        /*
        OBTIME + LEAVECREDITREC
        | - employee matched by dtrid
        | - typerec = 2
        | - obtype = 1
        | - leavefileapp = 1
        | - leavecreditrec typerec = 1
        */
        $obtimeRows = DB::table('obtime as o')
            ->leftJoin('leavecreditrec as lcr', function ($join) {
                $join->on('lcr.recid', '=', 'o.id')
                    ->where('lcr.typerec', '=', '1');
            })
            ->join('employee as e', 'e.dtrid', '=', 'o.dtremid')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->when($year, function ($q) use ($year) {
                $q->whereYear('o.dtdate', $year);
            })
            ->when($month, function ($q) use ($month) {
                $q->whereMonth('o.dtdate', $month);
            })
            ->where('o.typerec', '2')
            ->where('o.obtype', '1')
            ->where('o.leavefileapp', '1')
            ->select([
                'e.id as employee_id',
                'o.aplv',
                'lcr.vacrec',
                'lcr.sickrec',
                'lcr.vacrecnot',
                'lcr.sickrecnot',
            ])
            ->get();

        $obtime = [];
        foreach ($obtimeRows as $row) {
            $employeeId = (int) $row->employee_id;

            if (! isset($obtime[$employeeId])) {
                $obtime[$employeeId] = ['vl' => 0, 'sl' => 0];
            }

            if ((int) $row->aplv <= 1) {
                $obtime[$employeeId]['vl'] += (float) ($row->vacrec ?? 0);
                $obtime[$employeeId]['sl'] += (float) ($row->sickrec ?? 0);
            } elseif ((int) $row->aplv === 2) {
                $obtime[$employeeId]['vl'] += (float) ($row->vacrecnot ?? 0);
                $obtime[$employeeId]['sl'] += (float) ($row->sickrecnot ?? 0);
            }
        }

        /* LATERECORDPOST + LEAVECREDITREC*/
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
            ->selectRaw('
                e.id as employee_id,
                COALESCE(SUM(lcr.vacrec), 0) as vl,
                COALESCE(SUM(lcr.sickrec), 0) as sl
            ')
            ->groupBy('e.id')
            ->get()
            ->keyBy('employee_id');

        /*EMPLOYEE LIST*/
        $employees = DB::table('employee as e')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->where('e.dept', $departmentId);
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->select('e.id', 'e.lname', 'e.fname', 'e.mname')
            ->get();

        return $employees->map(function ($emp) use ($leaveConsume, $obtime, $latepost) {
            $lc = $leaveConsume[$emp->id] ?? null;
            $ob = $obtime[$emp->id] ?? ['vl' => 0, 'sl' => 0];
            $lp = $latepost[$emp->id] ?? null;

            $vl = (float) ($lc->vl ?? 0)
                + (float) ($ob['vl'] ?? 0)
                + (float) ($lp->vl ?? 0);

            $sl = (float) ($lc->sl ?? 0)
                + (float) ($ob['sl'] ?? 0)
                + (float) ($lp->sl ?? 0);

            $middle = $emp->mname ? ' ' . $emp->mname : '';

            return [
                'employee_id'    => $emp->id,
                'employee_name'  => trim($emp->lname . ', ' . $emp->fname . $middle),
                'vacation_leave' => $this->truncate($vl, 3),
                'sick_leave'     => $this->truncate($sl, 3),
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
                'Vacation Leave',
                'Sick Leave',
            ]);

            foreach ($data as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['employee_name'],
                    number_format((float) $row['vacation_leave'], 3, '.', ''),
                    number_format((float) $row['sick_leave'], 3, '.', ''),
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
