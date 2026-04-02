<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DtrFillingLeaveController extends Controller
{
    private const MODULE_KEY = 'leave_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report leave'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed DTR filing leave report page for submitted leave records.'
        );

        return view('pages.report.DTRFilling.leave', compact('branches', 'departments'));
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave'), 403);

        $validated = $request->validate([
            'date_from'  => ['nullable', 'date'],
            'date_to'    => ['nullable', 'date'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        $rows = $this->buildQuery($validated)
            ->get()
            ->map(function (OBTime $row) {
                $employee = $row->employee;

                $employeeName = $employee
                    ? trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (empty($employee->mname) ? '' : ' ' . $employee->mname)
                    )
                    : ('DTRID: ' . ($row->dtremid ?? 'UNKNOWN'));

                return [
                    'employee_name' => $employeeName,
                    'filing_date'   => optional($row->filingdate)->format('Y-m-d') ?: $row->filingdate,
                    'purpose'       => $row->lpurpos ?? '',
                    'date_from'     => optional($row->dfdate)->format('Y-m-d') ?: $row->dfdate,
                    'date_to'       => optional($row->dtdate)->format('Y-m-d') ?: $row->dtdate,
                    'no_of_days'    => $row->noday ?? 0,
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    private function buildQuery(array $filters)
    {
        abort_unless(auth()->user()?->can('report leave'), 403);

        $employeeSearch = trim((string) ($filters['employee'] ?? ''));

        if (str_contains($employeeSearch, ',')) {
            [$lname, $fname] = array_map('trim', explode(',', $employeeSearch, 2));
        } else {
            $lname = $employeeSearch;
            $fname = '';
        }

        return OBTime::query()
            ->with([
                'employee:id,dtrid,lname,fname,mname,branch,dept',
            ])
            ->where('typerec', 2)
            ->where('obtype', 1)
            ->when(
                !empty($filters['date_from']),
                fn ($q) => $q->whereDate('filingdate', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn ($q) => $q->whereDate('filingdate', '<=', $filters['date_to'])
            )
            ->whereHas('employee', function ($q) use ($filters, $lname, $fname, $employeeSearch) {
                if (!empty($filters['branch'])) {
                    $q->where('branch', (int) $filters['branch']);
                }

                if (!empty($filters['department'])) {
                    $q->where('dept', (int) $filters['department']);
                }

                if ($employeeSearch !== '') {
                    $q->where(function ($inner) use ($lname, $fname, $employeeSearch) {
                        if ($fname !== '') {
                            $inner->where('lname', 'like', $lname . '%')
                                ->where('fname', 'like', $fname . '%');
                        } else {
                            $inner->where('lname', 'like', $employeeSearch . '%')
                                ->orWhere('fname', 'like', $employeeSearch . '%')
                                ->orWhere('mname', 'like', $employeeSearch . '%');
                        }
                    });
                }
            })
            ->orderByDesc('filingdate')
            ->limit(2000);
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
