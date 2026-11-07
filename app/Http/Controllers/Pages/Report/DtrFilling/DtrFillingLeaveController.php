<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Services\LeavePrintService;
use App\Services\Leave\LeaveDurationService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DtrFillingLeaveController extends Controller
{
    private const MODULE_KEY = 'leave_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeavePrintService $printService
    )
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
            ->get(['id', 'combranch', 'name']);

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
            'date_to'    => ['nullable', 'date', 'after_or_equal:date_from'],
            'status'     => ['nullable', 'in:pending,approved,disapproved'],
            'branch'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department' => ['nullable', 'integer', 'exists:comoffice,id'],
            'employee'   => ['nullable', 'string'],
        ]);

        $rows = $this->buildQuery($validated)
            ->get()
            ->map(function (OBTime $row) {
                $employee = $row->employee;
                $leaveFile = $row->leaveFile;

                $employeeName = $employee
                    ? trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (empty($employee->mname) ? '' : ' ' . $employee->mname)
                    )
                    : ('DTRID: ' . ($row->dtremid ?? 'UNKNOWN'));

                return [
                    'id' => (int) ($row->leavefile ?? 0),
                    'employee_name' => $employeeName,
                    'filing_date'   => optional($row->filingdate)->format('Y-m-d') ?: $row->filingdate,
                    'purpose'       => $row->lpurpos ?? '',
                    'date_from'     => optional($row->dfdate)->format('Y-m-d') ?: $row->dfdate,
                    'date_to'       => optional($row->dtdate)->format('Y-m-d') ?: $row->dtdate,
                    'no_of_days'    => $row->noday ?? 0,
                    'status' => $this->leaveStatus($leaveFile?->apprec),
                    ...app(LeaveDurationService::class)->displayForLeave($leaveFile),
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function print(LeaveFile $leave): View
    {
        abort_unless(auth()->user()?->can('admin leave print'), 403);

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed leave request form from leave report: id=' . $leave->id . '.',
            employeeId: (int) ($leave->emid ?? 0) ?: null
        );

        return view(
            'pages.employee_page.filling.leave.leave_request_print',
            $this->printService->buildPrintablePayload($leave)
        );
    }

    public function printSettings(): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee leave print settings manage'), 403);

        return response()->json([
            'status' => true,
            'settings' => $this->printService->settings(),
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee leave print settings manage'), 403);

        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'approved_by_label' => ['nullable', 'string', 'max:255'],
            'approved_by_signature_label' => ['nullable', 'string', 'max:255'],
            'president_name' => ['nullable', 'string', 'max:255'],
            'president_label' => ['nullable', 'string', 'max:255'],
            'president_signature_label' => ['nullable', 'string', 'max:255'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = $this->printService->saveSettings($validated, auth()->id());

        return response()->json([
            'status' => true,
            'message' => 'Leave print settings saved successfully.',
            'settings' => $settings,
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
                'leaveFile:id,apprec,duration_type',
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
            ->when(!empty($filters['status']), function ($q) use ($filters): void {
                $q->whereHas('leaveFile', function ($leaveQuery) use ($filters): void {
                    match ($filters['status']) {
                        'pending' => $leaveQuery->where(function ($statusQuery): void {
                            $statusQuery->whereNull('apprec')->orWhere('apprec', 0);
                        }),
                        'approved' => $leaveQuery->where('apprec', 1),
                        'disapproved' => $leaveQuery->where('apprec', 2),
                        default => null,
                    };
                });
            })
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

    private function leaveStatus($value): string
    {
        return match ((int) ($value ?? 0)) {
            1 => 'Approved',
            2 => 'Disapproved',
            default => 'Pending',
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
            // do not break page if logging fails
        }
    }
}
