<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\TravelPass;
use App\Services\TravelPassDtrSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeTravelPassApprovalController extends Controller
{
    public function __construct(private TravelPassDtrSyncService $dtrSyncService)
    {
    }

    private function employee(): EmployeeModel
    {
        $employee = EmployeeModel::find(Auth::user()->employee_id);
        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
    }

    private function query()
    {
        return TravelPass::with(['employee.position', 'employee.branchDetail', 'passengers'])
            ->where(function ($query) {
                $query->where('department_approver_employee_id', $this->employee()->id)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('department_approver_employee_id')
                            ->where('operations_manager_employee_id', $this->employee()->id);
                    });
            });
    }

    public function index()
    {
        return view('pages.employee_page.approval.travel_order.index');
    }

    public function list()
    {
        return response()->json(['data' => $this->query()->latest()->get()]);
    }

    public function show(int $id)
    {
        return response()->json(['data' => $this->query()->findOrFail($id)]);
    }

    public function approve(Request $request, int $id)
    {
        $validated = $request->validate([
            'approved_allowance_amount' => ['nullable', 'numeric', 'min:0'],
            'allowance_approval_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->act($id, 'approved', null, $validated);

        return response()->json(['status' => true, 'message' => 'Travel pass approved and synchronized to DTR successfully.']);
    }

    public function reject(Request $request, int $id)
    {
        $validated = $request->validate(['reason' => 'required|string|max:1000']);
        $this->act($id, 'rejected', $validated['reason']);

        return response()->json(['status' => true, 'message' => 'Travel pass rejected successfully.']);
    }

    private function act(int $id, string $status, ?string $reason = null, array $allowance = []): void
    {
        DB::transaction(function () use ($id, $status, $reason, $allowance) {
            $pass = $this->query()->lockForUpdate()->findOrFail($id);
            abort_unless($pass->status === 'pending', 422, 'Travel pass is already processed.');

            $payload = [
                'status' => $status,
                'approved_at' => $status === 'approved' ? now() : null,
                'rejected_at' => $status === 'rejected' ? now() : null,
                'rejection_reason' => $reason,
                'action_user_id' => Auth::id(),
                'action_ip' => request()->ip(),
                'action_user_agent' => request()->userAgent(),
            ];

            if ($status === 'approved' && (bool) ($pass->is_payrollable ?? false)) {
                $payload['approved_allowance_amount'] = isset($allowance['approved_allowance_amount']) && $allowance['approved_allowance_amount'] !== ''
                    ? round((float) $allowance['approved_allowance_amount'], 2)
                    : round((float) ($pass->allowance_amount ?? 0), 2);
                $payload['allowance_approval_remarks'] = $allowance['allowance_approval_remarks'] ?? null;
                $payload['allowance_approved_by'] = Auth::user()?->employee_id;
                $payload['allowance_approved_at'] = now();
            }

            $pass->update($payload);

            if ($status === 'approved') {
                $this->dtrSyncService->syncApproved($pass->fresh());
            }
        });
    }
}
