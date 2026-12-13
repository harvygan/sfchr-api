<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeLocatorSlip;
use App\Models\EmployeeModel;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Employee\LocatorSlipFilingLimit;
use App\Services\PdfDownloadService;
use App\Services\Report\ReportExportSettingsService;
use App\Support\PdfFilename;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile adapter for the SFCHR Locator Slip workflow. Records use the
 * employee_locator_slips table shared with the SFCHR web application.
 */
final class EmployeeLocatorSlipController extends Controller
{
    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly DepartmentApproverResolver $approvers,
        private readonly LocatorSlipFilingLimit $filingLimit,
    ) {}

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee($request);
        $rows = EmployeeLocatorSlip::query()
            ->where('employee_id', $employee->id)
            ->with(['departmentApprover', 'departmentDecider'])
            ->latest('id')
            ->get()
            ->map(fn (EmployeeLocatorSlip $slip) => $this->payload($slip));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee($request);
        $slip = EmployeeLocatorSlip::query()
            ->where('employee_id', $employee->id)
            ->with(['departmentApprover', 'departmentDecider'])
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->payload($slip)]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slip_type' => ['required', 'in:personal,official'],
            'time_from' => ['required', 'date_format:H:i'],
            'time_to' => ['required', 'date_format:H:i', 'after:time_from'],
            'destination' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:1000'],
        ]);

        if ($validated['slip_type'] === 'personal') {
            $from = Carbon::createFromFormat('!H:i', $validated['time_from'], 'UTC');
            $to = Carbon::createFromFormat('!H:i', $validated['time_to'], 'UTC');
            if ($from->diffInMinutes($to) > EmployeeLocatorSlip::PERSONAL_MAX_MINUTES) {
                throw ValidationException::withMessages([
                    'time_to' => 'For a Personal Locator Slip, Time To must be within 2 hours of Time From.',
                ]);
            }
        }

        $employee = $this->currentEmployee($request);
        $slipDate = now()->toDateString();
        $resolution = $this->approvers->resolve(
            $employee,
            'locator_slip',
            $slipDate,
            $slipDate,
            [(int) $employee->id],
        );
        if (! $resolution->approver) {
            throw ValidationException::withMessages([
                'department_approver' => 'No eligible Department Head is configured for your branch and department. Please contact HRMDO.',
            ]);
        }

        $employee->loadMissing(['department', 'branchDetail']);
        $attributes = [
            'employee_id' => (int) $employee->id,
            'employee_code_snapshot' => (string) ($employee->ecode ?? ''),
            'employee_name_snapshot' => (string) $employee->full_name,
            'branch_id_at_filing' => $employee->branch,
            'branch_name_snapshot' => $employee->branchDetail?->name,
            'department_id_at_filing' => $employee->dept,
            'department_name_snapshot' => $employee->department?->name,
            'slip_type' => $validated['slip_type'],
            'date_applied' => $slipDate,
            'slip_date' => $slipDate,
            'time_from' => $validated['time_from'],
            'time_to' => $validated['time_to'],
            'destination' => trim($validated['destination']),
            'purpose' => trim($validated['purpose']),
            'department_approver_employee_id' => (int) $resolution->approver->id,
            'department_approver_assignment_id' => $resolution->assignment?->id,
            'department_approver_source' => $resolution->approverType,
            'status' => EmployeeLocatorSlip::STATUS_PENDING,
            'filed_by_user_id' => auth()->id(),
            'filed_at' => now(),
        ];

        $slip = DB::transaction(function () use ($employee, $slipDate, $attributes): EmployeeLocatorSlip {
            EmployeeModel::query()->lockForUpdate()->findOrFail($employee->id);
            $this->filingLimit->ensureAvailable((int) $employee->id, $slipDate);

            return EmployeeLocatorSlip::query()->create($attributes);
        }, 3);

        return response()->json([
            'status' => true,
            'message' => 'Locator Slip filed for Department Head approval.',
            'data' => $this->payload($slip->load(['departmentApprover', 'departmentDecider'])),
        ], 201);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee($request);
        $cancelled = EmployeeLocatorSlip::query()
            ->whereKey($id)
            ->where('employee_id', $employee->id)
            ->where('status', EmployeeLocatorSlip::STATUS_PENDING)
            ->update([
                'status' => EmployeeLocatorSlip::STATUS_CANCELLED,
                'updated_at' => now(),
            ]);

        if ($cancelled === 0) {
            $exists = EmployeeLocatorSlip::query()
                ->where('employee_id', $employee->id)
                ->whereKey($id)
                ->exists();
            abort_unless($exists, 404);

            return response()->json([
                'status' => false,
                'message' => 'Only pending Locator Slips can be cancelled.',
            ], 422);
        }

        return response()->json(['status' => true, 'message' => 'Locator Slip cancelled.']);
    }

    public function download(Request $request, int $id, ReportExportSettingsService $settings, PdfDownloadService $pdf): Response
    {
        $employee = $this->currentEmployee($request);
        $slip = EmployeeLocatorSlip::query()
            ->where('employee_id', $employee->id)
            ->with('departmentDecider')
            ->findOrFail($id);

        return $pdf->download(
            'pages.employee_page.filling.locator_slip.print',
            [
                'slip' => $slip,
                'settings' => $settings->resolve(ReportExportSettingsService::LOCATOR_SLIP),
            ],
            PdfFilename::make(['Locator_Slip', 'ID_' . $slip->id, $slip->date_applied?->format('Y-m-d'), $slip->employee_name_snapshot]),
            'letter portrait',
        );
    }

    private function payload(EmployeeLocatorSlip $slip): array
    {
        return [
            'id' => (int) $slip->id,
            'employee_name' => $slip->employee_name_snapshot,
            'employee_code' => $slip->employee_code_snapshot,
            'department' => $slip->department_name_snapshot,
            'slip_type' => $slip->slip_type,
            'date_applied' => $slip->date_applied?->format('Y-m-d'),
            'slip_date' => $slip->slip_date?->format('Y-m-d'),
            'time_from' => substr((string) $slip->time_from, 0, 5),
            'time_to' => substr((string) $slip->time_to, 0, 5),
            'destination' => $slip->destination,
            'purpose' => $slip->purpose,
            'status' => $slip->status,
            'department_approver' => $slip->departmentApprover?->full_name ?? '',
            'department_decider' => $slip->departmentDecider?->full_name ?? '',
            'department_approval_remarks' => $slip->department_approval_remarks,
            'can_cancel' => $slip->status === EmployeeLocatorSlip::STATUS_PENDING,
        ];
    }

    private function currentEmployee(Request $request): EmployeeModel
    {
        return $this->contextResolver->requireEmployee($request);
    }
}
