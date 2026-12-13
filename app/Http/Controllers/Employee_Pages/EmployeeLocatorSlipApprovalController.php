<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Models\EmployeeLocatorSlip;
use App\Models\EmployeeModel;
use App\Services\Employee\LocatorSlipFilingLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Mobile adapter for the assigned Department Head Locator Slip queue. */
final class EmployeeLocatorSlipApprovalController extends Controller
{
    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly LocatorSlipFilingLimit $filingLimit,
    ) {}

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected,all'],
        ]);
        $approver = $this->currentEmployee($request);
        $query = EmployeeLocatorSlip::query()
            ->where('department_approver_employee_id', $approver->id)
            ->latest('id');

        $status = $validated['status'] ?? 'pending';
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return response()->json([
            'status' => true,
            'data' => $query->get()->map(fn (EmployeeLocatorSlip $slip) => $this->payload($slip)),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $approver = $this->currentEmployee($request);
        $slip = EmployeeLocatorSlip::query()
            ->where('department_approver_employee_id', $approver->id)
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->payload($slip)]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $approver = $this->currentEmployee($request);
        $this->decide($id, (int) $approver->id, EmployeeLocatorSlip::STATUS_APPROVED, null);

        return response()->json(['status' => true, 'message' => 'Locator Slip approved.']);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'remarks' => ['required', 'string', 'max:1000'],
        ]);
        $approver = $this->currentEmployee($request);
        $this->decide(
            $id,
            (int) $approver->id,
            EmployeeLocatorSlip::STATUS_REJECTED,
            trim($validated['remarks']),
        );

        return response()->json(['status' => true, 'message' => 'Locator Slip rejected.']);
    }

    private function decide(int $id, int $approverId, string $status, ?string $remarks): void
    {
        DB::transaction(function () use ($id, $approverId, $status, $remarks): void {
            $slip = EmployeeLocatorSlip::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ((int) $slip->department_approver_employee_id !== $approverId) {
                abort(403, 'This Locator Slip is assigned to another Department Head.');
            }
            if ($slip->status !== EmployeeLocatorSlip::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'This Locator Slip is no longer pending.',
                ]);
            }

            if ($status === EmployeeLocatorSlip::STATUS_APPROVED) {
                $slip->employee()->lockForUpdate()->firstOrFail();
                $this->filingLimit->ensureAvailable(
                    (int) $slip->employee_id,
                    $slip->date_applied->toDateString(),
                );
            }

            $slip->update([
                'status' => $status,
                'department_decided_by_employee_id' => $approverId,
                'department_decided_at' => now(),
                'department_approval_remarks' => $remarks,
            ]);
        }, 3);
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
            'remarks' => $slip->department_approval_remarks,
            'can_approve' => $slip->status === EmployeeLocatorSlip::STATUS_PENDING,
            'can_reject' => $slip->status === EmployeeLocatorSlip::STATUS_PENDING,
        ];
    }

    private function currentEmployee(Request $request): EmployeeModel
    {
        return $this->contextResolver->requireEmployee($request);
    }
}
