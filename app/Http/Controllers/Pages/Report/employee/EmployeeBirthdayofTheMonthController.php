<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeBirthdayofTheMonthController extends Controller
{
    private const MODULE_KEY = 'birthday_of_the_month';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report employee birthday of the month'), 403);

        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        $this->writeActivityLog(
            activity: 'Viewed birthday of the month report page for employee birthday monitoring.'
        );

        return view(
            'pages.report.employee.BirthdayOfTheMonth',
            compact('branches', 'departments')
        );
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report employee birthday of the month'), 403);

        $validated = $request->validate([
            'month'      => ['nullable', 'numeric'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        $month = !empty($validated['month']) ? (int) $validated['month'] : null;

        $employees = EmployeeModel::query()
            ->with('eminfo')
            ->when(!empty($validated['branch']), function ($q) use ($validated) {
                $q->where('branch', $validated['branch']);
            })
            ->when(!empty($validated['department']), function ($q) use ($validated) {
                $q->where('dept', $validated['department']);
            })
            ->when(!empty($validated['employee']), function ($q) use ($validated) {
                $search = trim($validated['employee']);

                $q->where(function ($x) use ($search) {
                    $x->where('dtrid', 'LIKE', "%{$search}%")
                        ->orWhere('fname', 'LIKE', "%{$search}%")
                        ->orWhere('lname', 'LIKE', "%{$search}%")
                        ->orWhere('mname', 'LIKE', "%{$search}%");
                });
            })
            ->whereHas('eminfo', function ($q) use ($month) {
                if (!empty($month)) {
                    $q->whereRaw('MONTH(bdate) = ?', [$month]);
                }
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $data = $employees->map(function ($emp) use ($month) {
            $bdate = optional($emp->eminfo)->bdate;

            return [
                'dtrid' => $emp->dtrid,
                'fname' => $emp->fname,
                'lname' => $emp->lname,
                'mname' => $emp->mname,
                'bdate' => $this->formatDate($bdate),
                'age'   => $this->computeAge($bdate, $month),
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->can('report download employee birthday of the month'), 403);

        $validated = $request->validate([
            'month'      => ['nullable', 'numeric'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        $month = !empty($validated['month']) ? (int) $validated['month'] : null;

        $employees = EmployeeModel::query()
            ->with('eminfo')
            ->when(!empty($validated['branch']), function ($q) use ($validated) {
                $q->where('branch', $validated['branch']);
            })
            ->when(!empty($validated['department']), function ($q) use ($validated) {
                $q->where('dept', $validated['department']);
            })
            ->when(!empty($validated['employee']), function ($q) use ($validated) {
                $search = trim($validated['employee']);

                $q->where(function ($x) use ($search) {
                    $x->where('dtrid', 'LIKE', "%{$search}%")
                        ->orWhere('fname', 'LIKE', "%{$search}%")
                        ->orWhere('lname', 'LIKE', "%{$search}%")
                        ->orWhere('mname', 'LIKE', "%{$search}%");
                });
            })
            ->whereHas('eminfo', function ($q) use ($month) {
                if (!empty($month)) {
                    $q->whereRaw('MONTH(bdate) = ?', [$month]);
                }
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $filename = 'birthday_of_the_month_' . now()->format('Ymd_His') . '.csv';

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded birthday of the month report CSV: month=' . $this->formatMonthReference($month)
            . ', branch=' . $this->formatBranchReference(
                ! empty($validated['branch']) ? (int) $validated['branch'] : null
            )
            . ', department=' . $this->formatDepartmentReference(
                ! empty($validated['department']) ? (int) $validated['department'] : null
            )
            . ', employee_search=' . $this->formatEmployeeSearchReference($validated['employee'] ?? null) . '.'
        );

        return response()->streamDownload(function () use ($employees, $month) {
            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'No.',
                'DTR ID',
                'Last Name',
                'First Name',
                'Birthday',
                'Age'
            ]);

            foreach ($employees as $index => $emp) {
                $bdate = optional($emp->eminfo)->bdate;

                fputcsv($file, [
                    $index + 1,
                    $emp->dtrid,
                    $emp->lname,
                    $emp->fname,
                    $this->formatDate($bdate),
                    $this->computeAge($bdate, $month)
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function computeAge($bdate, $month)
    {
        if (! $bdate) {
            return '';
        }

        try {
            $reportMonth = $month ?: now()->month;

            $reportDate = Carbon::create(
                now()->year,
                $reportMonth,
                1
            )->endOfMonth();

            return (int) Carbon::parse($bdate)->diffInYears($reportDate);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function formatDate($date)
    {
        if (!$date) {
            return '';
        }

        try {
            return Carbon::parse($date)->format('m/d/Y');
        } catch (\Throwable $e) {
            return $date;
        }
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

    private function formatEmployeeSearchReference(?string $employeeSearch): string
    {
        $employeeSearch = trim((string) $employeeSearch);

        return $employeeSearch !== '' ? $employeeSearch : 'None';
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
            // ignore logging failure
        }
    }
}
