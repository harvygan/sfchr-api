<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\TravelPass;
use App\Services\Approval\DepartmentApproverVisibility;
use App\Services\PdfDownloadService;
use App\Services\TravelPassPrintService;
use App\Support\PdfFilename;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeTravelPassApprovalController extends Controller
{
    private function employee(): EmployeeModel
    {
        $employee = EmployeeModel::find(Auth::user()->employee_id);
        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
    }

    private function query()
    {
        $query = TravelPass::with([
            'employee.position', 'employee.branchDetail', 'employee.department',
            'departmentApprover.position', 'presidentApprover.position', 'passengers',
        ]);
        DepartmentApproverVisibility::constrain(
            $query,
            $this->employee(),
            'employee_id',
            'id',
            'COALESCE(travel_passes.travel_date, travel_passes.created_at)',
            ['department_approver_employee_id', 'president_approver_employee_id', 'operations_manager_employee_id'],
        );
        $employeeId = (int) $this->employee()->id;

        return $query->where(function ($visibility) use ($employeeId): void {
            $visibility->where('two_stage_approval', false)
                ->orWhere(function ($fixed) use ($employeeId): void {
                    $fixed->where('two_stage_approval', true)
                        ->where(function ($assigned) use ($employeeId): void {
                            $assigned->where('department_approver_employee_id', $employeeId)
                                ->orWhere('president_approver_employee_id', $employeeId);
                        });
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

        $employeeId = (int) $this->employee()->id;

        return response()->json(['data' => $query->latest()->get()->map(function (TravelPass $pass) use ($employeeId) {
            $pass->setAttribute('approval_stage', $pass->approvalStageLabel());
            $pass->setAttribute('can_act', $pass->isActionableBy($employeeId));

            return $pass;
        })]);
    }

    public function show(int $id)
    {
        $pass = $this->query()->findOrFail($id);
        $pass->setAttribute('approval_stage', $pass->approvalStageLabel());
        $pass->setAttribute('can_act', $pass->isActionableBy((int) $this->employee()->id));

        return response()->json(['data' => $pass]);
    }

    public function download(int $id, PdfDownloadService $pdf, TravelPassPrintService $printService)
    {
        $pass = $this->query()->findOrFail($id);
        $payload = $printService->payload(
            $pass,
            $printService->settingsForPdfDownload((int) $pass->branch_id)
        );
        $travelDate = $pass->travel_date?->format('Y-m-d')
            ?: $pass->created_at?->format('Y-m-d');

        return $pdf->download(
            'pages.employee_page.filling.travel_pass.print',
            $payload,
            PdfFilename::make([
                'Travel_Pass',
                'ID_' . $pass->id,
                $travelDate,
                $pass->employee?->full_name ?: 'Employee_' . $pass->employee_id,
            ])
        );
    }

    public function approve(Request $request, int $id)
    {
        $recommended = $this->act($id, 'approved');

        return response()->json([
            'status' => true,
            'message' => $recommended
                ? 'Travel Pass recommendation recorded and forwarded for President approval.'
                : 'Travel Pass approval recorded.',
        ]);
    }

    public function reject(Request $request, int $id)
    {
        $validated = $request->validate(['reason' => 'required|string|max:1000']);
        $this->act($id, 'rejected', $validated['reason']);

        return response()->json(['status' => true, 'message' => 'Travel pass disapproved successfully.']);
    }

    private function act(int $id, string $status, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($id, $status, $reason): bool {
            $pass = $this->query()->lockForUpdate()->findOrFail($id);
            abort_unless($pass->status === 'pending', 422, 'Travel pass is already processed.');

            if ($pass->two_stage_approval) {
                $expectedApprover = (int) $pass->currentApproverEmployeeId();
                $employeeId = (int) $this->employee()->id;
                abort_unless($expectedApprover > 0 && $expectedApprover === $employeeId, 403, 'This Travel Pass is awaiting another approver.');
                abort_if((int) $pass->employee_id === $expectedApprover, 403, 'Employees cannot approve their own Travel Pass.');

                if ($status === 'approved' && ! $pass->recommended_at) {
                    $pass->update([
                        'recommended_at' => now(),
                        'recommended_by_user_id' => Auth::id(),
                    ]);

                    return true;
                }
            }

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

            return false;
        });
    }
}
