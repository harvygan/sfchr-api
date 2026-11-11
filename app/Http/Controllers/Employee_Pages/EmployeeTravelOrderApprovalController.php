<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeTravelOrderApprovalController extends Controller
{
    private const MODULE_KEY = 'travel_order_approval';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
        $this->middleware('permission:employee approval travel order')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('employee approval travel order'), 403);

        $approver = $this->currentEmployee();

        $this->writeActivityLog(
            activity: 'Viewed employee travel order approval page: approver=' . $this->formatEmployeeReference($approver) . '.',
            employeeId: (int) $approver->id
        );

        return view('pages.employee_page.approval.travel_order_old.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval travel order'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,disapproved,all'],
        ]);

        $query = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname,designation,empos,dept,branch',
                'employee.position:id,title',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'notedEmployee:id,fname,mname,lname,empos',
                'notedEmployee.position:id,title',
                'approvedBy:id,fname,mname,lname,empos',
                'approvedBy.position:id,title',
                'allowanceApprovedBy:id,fname,mname,lname',
            ])
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $status = $validated['status'] ?? 'pending';

        if ($status === 'pending') {
            $query->where(function ($query) use ($approver) {
                $query->where(function ($department) use ($approver) {
                    $department->where('saplv', 1)->where(function ($scope) use ($approver) {
                        $scope->where('noteid', $approver->id)
                            ->orWhere(fn ($configured) => $this->departmentApproverResolver->constrainForConfiguredApprover(
                                $configured,
                                $approver,
                                'travel_order'
                            ));
                    });
                })->orWhere(function ($q) use ($approver) {
                    $q->where('saplv', 2)
                        ->where('approvid', $approver->id);
                });
            });
        } else {
            $query->where(function ($query) use ($approver) {
                $query->where(fn ($department) => $this->departmentApproverResolver->constrainForApprover(
                    $department,
                    $approver,
                    'noteid',
                    'travel_order'
                ))
                    ->orWhere('approvid', $approver->id)
                    ->orWhere('suppapp', $approver->id);
            });

            if ($status === 'approved') {
                $query->where('saplv', 0);
            } elseif ($status === 'disapproved') {
                $query->whereIn('saplv', [8, 9]);
            }
        }

        $rows = $query->get()->map(function (OBTime $row) use ($approver) {
            return [
                'id'             => $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'employee_code'  => $row->employee?->ecode ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'travel_from'    => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos ?? '',
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'can_approve'    => $this->canApprove($row, $approver),
                'can_disapprove' => $this->canApprove($row, $approver),
                'is_payrollable' => (bool) ($row->is_payrollable ?? false),
                'final_allowance_amount' => $this->finalAllowanceAmount($row),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval travel order'), 403);

        $approver = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname,designation,empos,dept,branch',
                'employee.position:id,title',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'notedEmployee:id,fname,mname,lname,empos',
                'notedEmployee.position:id,title',
                'approvedBy:id,fname,mname,lname,empos',
                'approvedBy.position:id,title',
                'allowanceApprovedBy:id,fname,mname,lname',
                'travelItineraries',
                'dailyRecords',
            ])
            ->where('id', $id)
            ->where(function ($query) use ($approver) {
                $query->where(fn ($department) => $this->departmentApproverResolver->constrainForApprover(
                    $department,
                    $approver,
                    'noteid',
                    'travel_order'
                ))
                    ->orWhere('approvid', $approver->id)
                    ->orWhere('suppapp', $approver->id);
            })
            ->first();

        if (!$travelOrder) {
            return response()->json([
                'status'  => false,
                'message' => 'Travel order not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => $travelOrder->id,
                'employee_name'  => $travelOrder->employee?->full_name ?? '',
                'employee_code'  => $travelOrder->employee?->ecode ?? '',
                'position'       => $travelOrder->employee?->displayPositionTitle() ?? '—',
                'department'     => $travelOrder->employee?->department?->name ?? '',
                'branch'         => $travelOrder->employee?->branchDetail?->name ?? '',
                'filing_date'    => $travelOrder->filingdate ? Carbon::parse($travelOrder->filingdate)->format('Y-m-d') : '',
                'travel_from'    => $travelOrder->dfdate ? Carbon::parse($travelOrder->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $travelOrder->dtdate ? Carbon::parse($travelOrder->dtdate)->format('Y-m-d') : '',
                'purpose'        => $travelOrder->lpurpos ?? '',
                'am_in'          => $this->normalizeTime($travelOrder->tinam),
                'am_out'         => $this->normalizeTime($travelOrder->toutam),
                'pm_in'          => $this->normalizeTime($travelOrder->tinpm),
                'pm_out'         => $this->normalizeTime($travelOrder->toutpm),
                'checked_by'     => $travelOrder->notedEmployee?->full_name ?? '',
                'approved_by'    => $travelOrder->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($travelOrder),
                'can_approve'    => $this->canApprove($travelOrder, $approver),
                'can_disapprove' => $this->canApprove($travelOrder, $approver),
                'is_payrollable' => (bool) ($travelOrder->is_payrollable ?? false),
                'allowance_type' => $travelOrder->allowance_type ?: 'none',
                'allowance_rate' => round((float) ($travelOrder->allowance_rate ?? 0), 2),
                'allowance_days' => $travelOrder->allowance_days !== null ? round((float) $travelOrder->allowance_days, 2) : null,
                'allowance_amount' => round((float) ($travelOrder->allowance_amount ?? 0), 2),
                'allowance_remarks' => $travelOrder->allowance_remarks ?? '',
                'approved_allowance_amount' => $travelOrder->approved_allowance_amount !== null ? round((float) $travelOrder->approved_allowance_amount, 2) : null,
                'allowance_approval_remarks' => $travelOrder->allowance_approval_remarks ?? '',
                'allowance_approved_by' => $travelOrder->allowanceApprovedBy?->full_name ?? '',
                'allowance_approved_at' => $travelOrder->allowance_approved_at ? Carbon::parse($travelOrder->allowance_approved_at)->format('Y-m-d H:i:s') : '',
                'final_allowance_amount' => $this->finalAllowanceAmount($travelOrder),
                'allowance_applied_to_payroll' => (bool) ($travelOrder->allowance_applied_to_payroll ?? false),
                'itineraries'    => $travelOrder->travelItineraries->map(function ($row) {
                    return [
                        'id'             => $row->id,
                        'datetravel'     => $row->datetravel ? Carbon::parse($row->datetravel)->format('Y-m-d') : '',
                        'placevisit'     => $row->placevisit ?? '',
                        'departime'      => $this->normalizeTime($row->departime),
                        'arrivaltime'    => $this->normalizeTime($row->arrivaltime),
                        'meanstransport' => $row->meanstransport ?? '',
                        'transportation' => $row->transportation ?? '',
                        'allowance'      => $row->allowance ?? '',
                        'totalamnt'      => $row->totalamnt ?? '',
                    ];
                })->values(),
            ],
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval travel order'), 403);

        $validated = $request->validate([
            'approved_allowance_amount' => ['nullable', 'numeric', 'min:0'],
            'allowance_approval_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $approver = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$this->canApprove($travelOrder, $approver), 422, 'You are not allowed to approve this record.');

        $previousStatus = $this->resolveStatus($travelOrder);
        $approvalStage = $this->approvalStageLabel($travelOrder, $approver);

        $travelOrder = DB::transaction(function () use ($travelOrder, $approver, $validated) {
            $lockedOrder = OBTime::query()
                ->travelOrder()
                ->with([
                    'employee:id,dtrid,ecode,fname,mname,lname',
                    'notedEmployee:id,fname,mname,lname',
                    'approvedBy:id,fname,mname,lname',
                ])
                ->whereKey($travelOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(!$this->canApprove($lockedOrder, $approver), 422, 'This travel order is no longer pending for your approval.');

            if ((int) $lockedOrder->saplv === 1) {
                // The resolver has already confirmed that this is either the
                // selected primary approver or an active configured backup.
                // Record the person who actually reviewed the filing.
                $lockedOrder->suppapp = $approver->id;
                $lockedOrder->noteapp = 0;
                $lockedOrder->aplv = 1;
                $lockedOrder->saplv = 2;
                $lockedOrder->obtype = 0;
                $lockedOrder->save();

                DB::table('obtimerec')
                    ->where('obtimeid', $lockedOrder->id)
                    ->update([
                        'obtype' => 0,
                    ]);

                return $lockedOrder;
            }

            if ((int) $lockedOrder->saplv === 2 && (int) $lockedOrder->approvid === (int) $approver->id) {
                $lockedOrder->suppapp = $approver->id;
                $lockedOrder->noteapp = 0;
                $lockedOrder->aplv = 0;
                $lockedOrder->saplv = 0;
                $lockedOrder->obtype = 1;

                if ((bool) ($lockedOrder->is_payrollable ?? false)) {
                    $lockedOrder->approved_allowance_amount = array_key_exists('approved_allowance_amount', $validated) && $validated['approved_allowance_amount'] !== null && $validated['approved_allowance_amount'] !== ''
                        ? round((float) $validated['approved_allowance_amount'], 2)
                        : round((float) ($lockedOrder->allowance_amount ?? 0), 2);
                    $lockedOrder->allowance_approval_remarks = $validated['allowance_approval_remarks'] ?? $lockedOrder->allowance_remarks;
                    $lockedOrder->allowance_approved_by = $approver->id;
                    $lockedOrder->allowance_approved_at = now();
                }

                $lockedOrder->save();

                DB::table('obtimerec')
                    ->where('obtimeid', $lockedOrder->id)
                    ->update([
                        'obtype' => 1,
                    ]);
            }

            return $lockedOrder;
        });

        $this->writeActivityLog(
            actionKey: 'approve',
            activity: 'Approved employee travel order: id=' . $travelOrder->id
            . ', stage=' . $approvalStage
            . ', ' . $this->travelOrderAuditSummary($travelOrder)
            . ', status=' . $previousStatus . ' -> ' . $this->resolveStatus($travelOrder) . '.',
            employeeId: $travelOrder->employee?->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel order approved successfully.',
        ]);
    }

    public function disapprove(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval travel order'), 403);

        $approver = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$this->canApprove($travelOrder, $approver), 422, 'You are not allowed to disapprove this record.');

        $previousStatus = $this->resolveStatus($travelOrder);
        $approvalStage = $this->approvalStageLabel($travelOrder, $approver);

        DB::transaction(function () use ($travelOrder) {
            $currentSaplv = (int) $travelOrder->saplv;

            $travelOrder->obtype = 9;
            $travelOrder->superid = 0;
            $travelOrder->saplv = $currentSaplv === 2 ? 9 : 8;
            $travelOrder->save();
        });

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: 'Disapproved employee travel order: id=' . $travelOrder->id
            . ', stage=' . $approvalStage
            . ', ' . $this->travelOrderAuditSummary($travelOrder)
            . ', status=' . $previousStatus . ' -> ' . $this->resolveStatus($travelOrder) . '.',
            employeeId: $travelOrder->employee?->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel order disapproved successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::query()
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::query()
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
    }

    private function canApprove(OBTime $row, EmployeeModel $approver): bool
    {
        $saplv = (int) ($row->saplv ?? 0);

        $isConfiguredDepartmentApprover = $row->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $approver,
                (int) ($row->employee?->id ?? 0),
                'travel_order'
            );

        return ($saplv === 1 && ((int) $row->noteid === (int) $approver->id || $isConfiguredDepartmentApprover))
            || ($saplv === 2 && (int) $row->approvid === (int) $approver->id);
    }

    private function normalizeTime($value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim((string) $value);

        foreach (['H:i:s', 'H:i', 'g:i A', 'g:iA', 'g:i a', 'g:ia'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('H:i:s');
            } catch (\Throwable $e) {
            }
        }

        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return $value . ':00';
        }

        return $value;
    }

    private function resolveStatus(OBTime $row): string
    {
        return match ((int) ($row->saplv ?? 0)) {
            1 => 'For checking of Department Approver',
            2 => 'For approval of Manager / GM',
            8 => 'Disapproved by Department Approver',
            9 => 'Disapproved by Manager / GM',
            0 => 'Approved',
            default => 'Approved',
        };
    }

    private function finalAllowanceAmount(OBTime $row): float
    {
        if (!(bool) ($row->is_payrollable ?? false)) {
            return 0.0;
        }

        $approved = $row->approved_allowance_amount;

        return round((float) ($approved !== null ? $approved : ($row->allowance_amount ?? 0)), 2);
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=0, code=Unknown, name=Unknown';
        }

        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . ($employee->full_name ?? 'Unknown');
    }

    private function formatApproverReference(?EmployeeModel $employee, ?int $employeeId): string
    {
        if (! $employee && ! $employeeId) {
            return 'N/A';
        }

        return 'id=' . ($employee?->id ?? $employeeId ?? 0)
            . ', name=' . ($employee?->full_name ?? 'Unknown');
    }

    private function approvalStageLabel(OBTime $travelOrder, EmployeeModel $approver): string
    {
        if ((int) ($travelOrder->saplv ?? 0) === 1 && $this->canApprove($travelOrder, $approver)) {
            return 'Department Approver';
        }

        if ((int) ($travelOrder->saplv ?? 0) === 2 && (int) $travelOrder->approvid === (int) $approver->id) {
            return 'Manager / GM';
        }

        return 'Unknown';
    }

    private function travelOrderAuditSummary(OBTime $travelOrder): string
    {
        return 'employee=' . $this->formatEmployeeReference($travelOrder->employee)
            . ', filing_date=' . ($travelOrder->filingdate ? Carbon::parse($travelOrder->filingdate)->format('Y-m-d') : 'N/A')
            . ', travel_from=' . ($travelOrder->dfdate ? Carbon::parse($travelOrder->dfdate)->format('Y-m-d') : 'N/A')
            . ', travel_to=' . ($travelOrder->dtdate ? Carbon::parse($travelOrder->dtdate)->format('Y-m-d') : 'N/A')
            . ', purpose=' . trim((string) ($travelOrder->lpurpos ?? ''))
            . ', checked_by=' . $this->formatApproverReference($travelOrder->notedEmployee, $travelOrder->noteid)
            . ', approved_by=' . $this->formatApproverReference($travelOrder->approvedBy, $travelOrder->approvid)
            . ', payrollable_allowance=' . ((bool) ($travelOrder->is_payrollable ?? false) ? 'Yes' : 'No')
            . ', allowance_type=' . ($travelOrder->allowance_type ?: 'none')
            . ', allowance_amount=' . number_format((float) ($travelOrder->allowance_amount ?? 0), 2, '.', '')
            . ', approved_allowance_amount=' . ($travelOrder->approved_allowance_amount !== null ? number_format((float) $travelOrder->approved_allowance_amount, 2, '.', '') : 'N/A');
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
            // Keep approval flows working even if audit logging fails.
        }
    }
}
