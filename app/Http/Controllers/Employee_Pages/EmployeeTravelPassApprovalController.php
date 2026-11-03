<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\TravelPass;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\TravelPassDtrSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeTravelPassApprovalController extends Controller
{
    public function __construct(
        private TravelPassDtrSyncService $dtrSyncService,
        private DepartmentApproverResolver $departmentApproverResolver
    )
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
        $employee = $this->employee();

        return TravelPass::with(['employee.position', 'employee.branchDetail', 'passengers'])
            ->where(function ($query) use ($employee) {
                $this->departmentApproverResolver->constrainForApprover(
                    $query,
                    $employee,
                    'department_approver_employee_id',
                    'travel_pass'
                )->orWhere(function ($legacy) use ($employee) {
                    $legacy->whereNull('department_approver_employee_id')
                        ->where('operations_manager_employee_id', $employee->id);
                });
            });
    }

    private function applyTravelDateBoundary($query, string $operator, string $date): void
    {
        $query->where(function ($dateQuery) use ($operator, $date) {
            $dateQuery->where(function ($travelDate) use ($operator, $date) {
                $travelDate->whereNotNull('travel_date')
                    ->whereDate('travel_date', $operator, $date);
            })->orWhere(function ($createdDate) use ($operator, $date) {
                $createdDate->whereNull('travel_date')
                    ->whereDate('created_at', $operator, $date);
            });
        });
    }

    public function index()
    {
        return view('pages.employee_page.approval.travel_order.index');
    }

    public function list(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
        ]);

        if (!empty($filters['from']) && !empty($filters['to']) && $filters['to'] < $filters['from']) {
            return response()->json([
                'message' => 'The end of the travel date range must be on or after the start date.',
            ], 422);
        }

        $query = $this->query();

        if (!empty($filters['from'])) {
            $this->applyTravelDateBoundary($query, '>=', $filters['from']);
        }

        if (!empty($filters['to'])) {
            $this->applyTravelDateBoundary($query, '<=', $filters['to']);
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        return response()->json(['data' => $query->latest()->get()]);
    }

    public function show(int $id)
    {
        return response()->json(['data' => $this->query()->findOrFail($id)]);
    }

    public function approve(Request $request, int $id)
    {
        $this->act($id, 'approved');

        return response()->json(['status' => true, 'message' => 'Travel pass approved and synchronized to DTR successfully.']);
    }

    public function reject(Request $request, int $id)
    {
        $validated = $request->validate(['reason' => 'required|string|max:1000']);
        $this->act($id, 'rejected', $validated['reason']);

        return response()->json(['status' => true, 'message' => 'Travel pass disapproved successfully.']);
    }

    private function act(int $id, string $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($id, $status, $reason) {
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

            $pass->update($payload);

            if ($status === 'approved') {
                $this->dtrSyncService->syncApproved($pass->fresh());
            }
        });
    }
}
