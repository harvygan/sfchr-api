<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;

class DtrFillingLeaveController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report leave'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->logHistory('View DTR Filing - Leave Report Page', 'View');

        return view('pages.report.DTRFilling.leave', compact('branches', 'departments'));
    }

    public function list(Request $request)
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

        $this->logHistory(
            'Load DTR Filing - Leave Report: ' . json_encode($validated),
            'View'
        );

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
            // do not break page if logging fails
        }
    }
}