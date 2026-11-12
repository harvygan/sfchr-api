<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\OBTime;
use App\Services\OfficialBusinessPrintService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DtrFillingOfficialBusiness extends Controller
{
    private const MODULE_KEY = 'official_business_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OfficialBusinessPrintService $printService
    ) {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed official business time report page for filed official business records.'
        );

        return view('pages.report.DTRFilling.OfficialBusiness', compact(
            'branches',
            'departments'
        ));
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $validated = $request->validate([
            'date_from'  => ['nullable', 'date'],
            'date_to'    => ['nullable', 'date'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
        ]);

        $rows = $this->buildQuery($validated)->get();

        $data = $rows->map(function (OBTime $row) {
            $emp = $row->employee;
            $sup = $row->departmentApprovedBy ?: $row->notedEmployee;

            $employeeName = $emp
                ? trim(
                    ($emp->lname ?? '') . ', ' .
                    ($emp->fname ?? '') .
                    (!empty($emp->mname) ? ' ' . $emp->mname : ''),
                    ' ,'
                )
                : ('DTRID: ' . ($row->dtremid ?? 'UNKNOWN'));

            $superiorName = $sup
                ? trim(
                    ($sup->lname ?? '') . ', ' .
                    ($sup->fname ?? '') .
                    (!empty($sup->mname) ? ' ' . substr($sup->mname, 0, 1) . '.' : ''),
                    ' ,'
                )
                : ($row->noteid ? ('EMPID: ' . $row->noteid) : '');

            return [
                'id' => (int) $row->id,
                'employee_name' => $employeeName,
                'date_filed'    => $this->formatDate($row->filingdate),
                'purpose'       => $row->lpurpos ?? '',
                'effectivity'   => $this->buildEffectivity($row->dfdate, $row->dtdate),
                'am_in'         => $this->formatTime($row->tinam),
                'am_out'        => $this->formatTime($row->toutam),
                'pm_in'         => $this->formatTime($row->tinpm),
                'pm_out'        => $this->formatTime($row->toutpm),
                'department_approver' => $superiorName,
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function print(int $id): View
    {
        $user = auth()->user();
        abort_unless(
            $user?->can('employee official business print') || $user?->can('download official business'),
            403
        );

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.position',
                'employee.branchDetail',
                'notedEmployee',
                'departmentApprovedBy',
            ])
            ->findOrFail($id);

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed field work form from official business report: id=' . $row->id . '.',
            employeeId: $row->employee?->id
        );

        return view(
            'pages.employee_page.filling.official_business.field_work_print',
            $this->printService->buildPrintablePayload($row)
        );
    }

    public function view(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee.department',
                'employee.position',
                'employee.branchDetail',
                'notedEmployee',
                'departmentApprovedBy',
            ])
            ->findOrFail($id);

        $this->writeActivityLog(
            activity: 'Viewed official business details from report: id=' . $row->id . '.',
            employeeId: $row->employee?->id
        );

        $payload = $this->printService->buildPrintablePayload($row);

        return response()->json([
            'status' => true,
            'data' => [
                'id' => (int) $row->id,
                'date_filed' => $this->formatDate($row->filingdate),
                'effectivity' => $this->buildEffectivity($row->dfdate, $row->dtdate),
                'purpose' => (string) ($row->lpurpos ?? ''),
                'employee' => $payload['employee'],
                'department_approver' => ($row->departmentApprovedBy ?: $row->notedEmployee)?->full_name ?? '',
                'rows' => $payload['rows'],
            ],
        ]);
    }

    public function printSettings(): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee official business print settings manage'), 403);

        return response()->json([
            'status' => true,
            'settings' => $this->printService->settings(),
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee official business print settings manage'), 403);

        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'default_approved_by' => ['nullable', 'string', 'max:255'],
            'operations_manager_name' => ['nullable', 'string', 'max:255'],
            'operations_manager_signature_label' => ['required', 'string', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = $this->printService->saveSettings($validated, auth()->id());

        return response()->json([
            'status' => true,
            'message' => 'Field work print settings saved successfully.',
            'settings' => $settings,
        ]);
    }

    private function buildQuery(array $filters)
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $keyword = trim((string) ($filters['employee'] ?? ''));
        $lname = $keyword;
        $fname = '';

        if (str_contains($keyword, ',')) {
            [$lname, $fname] = array_map('trim', explode(',', $keyword, 2));
        }

        return OBTime::query()
            ->with([
                'employee:id,dtrid,lname,fname,mname,branch,dept',
                'notedEmployee:id,lname,fname,mname',
                'departmentApprovedBy:id,lname,fname,mname',
            ])
            ->where('typerec', 1)
            ->where('obtype', 1)
            ->when(
                !empty($filters['date_from']),
                fn ($q) => $q->whereDate('filingdate', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn ($q) => $q->whereDate('filingdate', '<=', $filters['date_to'])
            )
            ->whereHas('employee', function ($q) use ($filters, $keyword, $lname, $fname) {
                if (!empty($filters['branch'])) {
                    $q->where('branch', (int) $filters['branch']);
                }

                if (!empty($filters['department'])) {
                    $q->where('dept', (int) $filters['department']);
                }

                if ($keyword !== '') {
                    $q->where(function ($inner) use ($keyword, $lname, $fname) {
                        if ($fname !== '') {
                            $inner->where('lname', 'like', $lname . '%')
                                ->where('fname', 'like', $fname . '%');
                        } else {
                            $inner->where('lname', 'like', $keyword . '%')
                                ->orWhere('fname', 'like', $keyword . '%')
                                ->orWhere('mname', 'like', $keyword . '%');
                        }
                    });
                }
            })
            ->orderByDesc('filingdate')
            ->limit(2000);
    }

    private function formatDate($value): string
    {
        if (empty($value) || $value === '0000-00-00') {
            return '';
        }

        try {
            return Carbon::parse($value)->format('m/d/Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function formatTime($value): string
    {
        if (empty($value)) {
            return '-';
        }

        $raw = trim((string) $value);

        if (
            $raw === '00:00:00' ||
            $raw === '0:00:00' ||
            $raw === '00:00' ||
            $raw === '0'
        ) {
            return '-';
        }

        try {
            return Carbon::parse($raw)->format('h:i a');
        } catch (\Throwable $e) {
            return $raw;
        }
    }

    private function buildEffectivity($from, $to): string
    {
        abort_unless(auth()->user()?->can('report official business'), 403);

        $fromDate = $this->formatDate($from);
        $toDate = $this->formatDate($to);

        if ($fromDate && $toDate) {
            return $fromDate === $toDate
                ? $fromDate
                : $fromDate . ' - ' . $toDate;
        }

        return $fromDate ?: $toDate;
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
            // do not break page if logging fails
        }
    }
}
