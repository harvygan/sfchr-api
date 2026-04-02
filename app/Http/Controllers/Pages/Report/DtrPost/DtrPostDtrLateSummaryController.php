<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DtrPostDtrLateSummaryController extends Controller
{
    private const MODULE_KEY = 'dtr_late_summary_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report dtrpost late summary'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed DTR late summary report page for monthly employee late records.'
        );

        return view('pages.report.DTRPost.DTRLateSummary', compact('branches', 'departments'));
    }

    private function normalizeMonth(?string $month): string
    {
        $value = (int) ($month ?: now()->format('m'));
        $value = $value > 0 ? $value : (int) now()->format('m');

        return str_pad((string) $value, 2, '0', STR_PAD_LEFT);
    }

    private function normalizeYear(?string $year): string
    {
        $value = (int) ($year ?: now()->format('Y'));
        $value = $value > 0 ? $value : (int) now()->format('Y');

        return (string) $value;
    }

    private function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }

        $hours = intdiv($minutes, 60);
        $mins  = $minutes % 60;

        if ($hours < 1) {
            return $mins . ' Min';
        }

        if ($mins < 1) {
            return $hours . ' Hr';
        }

        return sprintf('%d.%02d Hr', $hours, $mins);
    }

    private function getLateSummary(array $filters): array
    {
        abort_unless(auth()->user()?->can('report dtrpost late summary'), 403);

        $month    = $this->normalizeMonth($filters['month'] ?? null);
        $year     = $this->normalizeYear($filters['year'] ?? null);
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $deptId   = !empty($filters['department_id']) ? (int) $filters['department_id'] : null;

        $startDate = Carbon::createFromFormat('Y-m-d', "{$year}-{$month}-01")->startOfMonth();
        $endDate   = $startDate->copy()->endOfMonth();

        $employees = EmployeeModel::query()
            ->select(['id', 'dtrid', 'lname', 'fname', 'mname', 'branch', 'dept', 'emrem'])
            ->where('emrem', 1)
            ->when($branchId, fn ($q) => $q->where('branch', $branchId))
            ->when($deptId, fn ($q) => $q->where('dept', $deptId))
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->orderBy('id')
            ->get();

        if ($employees->isEmpty()) {
            return [];
        }

        $dtrIds = $employees->pluck('dtrid')->filter()->unique()->values()->all();

        if (empty($dtrIds)) {
            return [];
        }

        $evalRows = EvalTime::query()
            ->selectRaw('
                emdtrid,
                ddate,
                SUM(COALESCE(nlateam, 0) + COALESCE(nlateoutam, 0)) as am_minutes,
                SUM(COALESCE(nlatepm, 0) + COALESCE(nlateoutpm, 0)) as pm_minutes
            ')
            ->whereIn('emdtrid', $dtrIds)
            ->whereBetween('ddate', [$startDate->toDateString(), $endDate->toDateString()])
            ->groupBy('emdtrid', 'ddate')
            ->get();

        $evalMap = [];
        foreach ($evalRows as $row) {
            $date = Carbon::parse($row->ddate)->format('d');

            $evalMap[(string) $row->emdtrid][$date] = [
                'am_minutes' => (int) $row->am_minutes,
                'pm_minutes' => (int) $row->pm_minutes,
            ];
        }

        $rows = [];

        foreach ($employees as $employee) {
            $days = [];
            $totalMinutes = 0;
            $daysAm = 0;
            $daysPm = 0;

            for ($day = 1; $day <= $endDate->day; $day++) {
                $dayKey = str_pad((string) $day, 2, '0', STR_PAD_LEFT);

                $amMinutes = (int) ($evalMap[(string) $employee->dtrid][$dayKey]['am_minutes'] ?? 0);
                $pmMinutes = (int) ($evalMap[(string) $employee->dtrid][$dayKey]['pm_minutes'] ?? 0);

                if ($amMinutes > 0) {
                    $daysAm++;
                }

                if ($pmMinutes > 0) {
                    $daysPm++;
                }

                $totalMinutes += $amMinutes + $pmMinutes;

                $days[$dayKey] = [
                    'am' => $this->formatMinutes($amMinutes),
                    'pm' => $this->formatMinutes($pmMinutes),
                ];
            }

            $employeeName = trim(
                ($employee->lname ?? '') .
                (filled($employee->fname) ? ', ' . $employee->fname : '') .
                (empty($employee->mname) ? '' : ' ' . $employee->mname)
            );

            $rows[] = [
                'employee_id'   => (int) $employee->id,
                'employee_name' => $employeeName !== '' ? $employeeName : ('DTRID: ' . ($employee->dtrid ?? $employee->id)),
                'total'         => $this->formatMinutes($totalMinutes),
                'days_am'       => $daysAm,
                'days_pm'       => $daysPm,
                'days'          => $days,
            ];
        }

        return $rows;
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report dtrpost late summary'), 403);

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'numeric'],
            'department_id' => ['nullable', 'numeric'],
            'month'         => ['nullable', 'numeric'],
            'year'          => ['nullable', 'numeric'],
        ]);

        $data = $this->getLateSummary($validated);

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->can('report download dtrpost late summary'), 403);

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'numeric'],
            'department_id' => ['nullable', 'numeric'],
            'month'         => ['nullable', 'numeric'],
            'year'          => ['nullable', 'numeric'],
        ]);

        $month = $this->normalizeMonth($request->month);
        $year  = $this->normalizeYear($request->year);
        $daysInMonth = Carbon::createFromFormat('Y-m-d', "{$year}-{$month}-01")->endOfMonth()->day;

        $rows = $this->getLateSummary($validated);

        $filename = "dtr_late_summary_{$year}_{$month}.csv";

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded DTR late summary report CSV: month=' . $this->formatMonthReference((int) $month)
            . ', year=' . $year
            . ', branch=' . $this->formatBranchReference(
                ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
            )
            . ', department=' . $this->formatDepartmentReference(
                ! empty($validated['department_id']) ? (int) $validated['department_id'] : null
            ) . '.'
        );

        return response()->streamDownload(function () use ($rows, $daysInMonth) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $header = ['No.', 'Name'];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $header[] = sprintf('%02d AM', $day);
                $header[] = sprintf('%02d PM', $day);
            }
            $header[] = 'Total';
            $header[] = 'AM Days';
            $header[] = 'PM Days';

            fputcsv($handle, $header);

            foreach ($rows as $index => $row) {
                $line = [
                    $index + 1,
                    $row['employee_name'] ?? '',
                ];

                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $dayKey = str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                    $line[] = $row['days'][$dayKey]['am'] ?? '';
                    $line[] = $row['days'][$dayKey]['pm'] ?? '';
                }

                $line[] = $row['total'] ?? '';
                $line[] = $row['days_am'] ?? 0;
                $line[] = $row['days_pm'] ?? 0;

                fputcsv($handle, $line);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function formatMonthReference(?int $month): string
    {
        if (! $month) {
            return 'Unknown';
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

    private function formatBranchReference(?int $branchId): string
    {
        if (! $branchId) {
            return 'All branches';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        return 'id=' . $branchId . ', name=' . ($branch?->name ?? 'Unknown');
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
            // do not break page if logging fails
        }
    }
}
