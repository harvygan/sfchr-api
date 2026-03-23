<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\System\LogHistory;

class EmployeeBirthdayofTheMonthController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report employee birthday of the month'), 403);

        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        $this->logHistory('View Birthday of the Month Page', 'View');

        return view(
            'pages.report.employee.BirthdayOfTheMonth',
            compact('branches', 'departments')
        );
    }

    public function list(Request $request)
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

        $this->logHistory(
            'Load Birthday of the Month Report: ' . json_encode($validated),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function download(Request $request)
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
    if (!$bdate) {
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
            // ignore logging failure
        }
    }
}