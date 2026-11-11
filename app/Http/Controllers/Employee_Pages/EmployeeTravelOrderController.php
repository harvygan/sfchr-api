<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Models\Obtimetravel;
use App\Services\Approval\ApprovalFlowResolver;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\FilingApproverAuditResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeTravelOrderController extends Controller
{
    private const MODULE_KEY = 'travel_order';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly ApprovalFlowResolver $approvalFlowResolver,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();
        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed travel order page for filing and managing personal travel orders.',
            employeeId: (int) $employee->id
        );

        return view('pages.employee_page.filling.travel_order.index', [
            'employeeName' => $employee->full_name,
            'branches' => $branches,
            'departments' => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'allowanceApprovedBy:id,fname,mname,lname',
            ])
            ->where('dtremid', $employee->dtrid)
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $rows = $query->get()->map(function (OBTime $row) {
            return [
                'id'             => $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'travel_from'    => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'editable'       => $row->isEmployeeEditable(),
                'is_payrollable' => (bool) ($row->is_payrollable ?? false),
                'allowance_type' => $row->allowance_type ?: 'none',
                'final_allowance_amount' => $this->finalAllowanceAmount($row),
                'allowance_applied_to_payroll' => (bool) ($row->allowance_applied_to_payroll ?? false),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $rows = EmployeeModel::query()
            ->with([
                'position:id,title',
                'department:id,name',
                'branchDetail:id,name',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id'              => $employee->id,
                    'code'            => $employee->ecode,
                    'employee_name'   => $employee->full_name,
                    'designation'     => $employee->displayPositionTitle(),
                    'department_name' => $employee->department?->name ?? '',
                    'branch_name'     => $employee->branchDetail?->name ?? '',
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $row = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'allowanceApprovedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'travel_from'    => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'      => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'editable'       => $row->isEmployeeEditable(),
                'is_payrollable' => (bool) ($row->is_payrollable ?? false),
                'allowance_type' => $row->allowance_type ?: 'none',
                'allowance_rate' => round((float) ($row->allowance_rate ?? 0), 2),
                'allowance_days' => $row->allowance_days !== null ? round((float) $row->allowance_days, 2) : null,
                'allowance_amount' => round((float) ($row->allowance_amount ?? 0), 2),
                'allowance_remarks' => $row->allowance_remarks ?? '',
                'approved_allowance_amount' => $row->approved_allowance_amount !== null ? round((float) $row->approved_allowance_amount, 2) : null,
                'allowance_approval_remarks' => $row->allowance_approval_remarks ?? '',
                'allowance_approved_by' => $row->allowanceApprovedBy?->full_name ?? '',
                'allowance_approved_at' => $row->allowance_approved_at ? Carbon::parse($row->allowance_approved_at)->format('Y-m-d H:i:s') : '',
                'final_allowance_amount' => $this->finalAllowanceAmount($row),
                'allowance_applied_to_payroll' => (bool) ($row->allowance_applied_to_payroll ?? false),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'id'             => ['nullable', 'integer'],
            'filing_date'    => ['required', 'date'],
            'purpose'        => ['required', 'string', 'max:1000'],
            'travel_from'    => ['required', 'date'],
            'travel_to'      => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'          => ['required', 'date_format:H:i'],
            'am_out'         => ['required', 'date_format:H:i'],
            'pm_in'          => ['required', 'date_format:H:i'],
            'pm_out'         => ['required', 'date_format:H:i'],
            'checked_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'approved_by_id' => ['nullable', 'integer', 'exists:employee,id'],
        ] + $this->allowanceValidationRules());

        $allowancePayload = $this->computedAllowancePayload($validated);

        $legacyTravelOrder = !empty($validated['id'])
            ? OBTime::query()->travelOrder()->where('id', $validated['id'])->where('dtremid', $employee->dtrid)->firstOrFail()
            : null;
        [$departmentApproverId, $departmentApproverSource] = $legacyTravelOrder && $legacyTravelOrder->department_approver_source === null
            ? [(int) ($legacyTravelOrder->noteid ?? 0), null]
            : $this->resolveDepartmentApprover($employee, $validated);

        $result = DB::transaction(function () use ($validated, $employee, $allowancePayload, $departmentApproverId, $departmentApproverSource) {
            $travelOrder = null;
            $originalTravelOrder = null;
            $isUpdate = false;

            if (!empty($validated['id'])) {
                $travelOrder = OBTime::query()
                    ->travelOrder()
                    ->where('id', $validated['id'])
                    ->where('dtremid', $employee->dtrid)
                    ->first();

                abort_if(!$travelOrder, 404, 'Record not found.');
                abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');
                abort_if((bool) ($travelOrder->allowance_applied_to_payroll ?? false), 422, 'This travel order allowance has already been applied to payroll and can no longer be edited.');

                $originalTravelOrder = $this->travelOrderSnapshotData($travelOrder);
                $isUpdate = true;
            }

            if (!$travelOrder) {
                $travelOrder = new OBTime();
                $travelOrder->dtremid = $employee->dtrid;
                $travelOrder->typerec = 3;
            }

            $travelOrder->filingdate = $validated['filing_date'];
            $travelOrder->dfdate = $validated['travel_from'];
            $travelOrder->dtdate = $validated['travel_to'];
            $travelOrder->lpurpos = $validated['purpose'];
            $travelOrder->tinam = $validated['am_in'] . ':00';
            $travelOrder->toutam = $validated['am_out'] . ':00';
            $travelOrder->tinpm = $validated['pm_in'] . ':00';
            $travelOrder->toutpm = $validated['pm_out'] . ':00';
            $travelOrder->placevisit = '';
            $travelOrder->fill($allowancePayload);
            $approvedById = $this->approvalFlowResolver->managerOrGeneralManagerId(
                !empty($validated['approved_by_id']) ? (int) $validated['approved_by_id'] : null
            );

            $travelOrder->noteid = $departmentApproverId;
            $travelOrder->department_approver_source = $departmentApproverSource;
            $travelOrder->approvid = $approvedById;

            $travelOrder->aplv = 2;
            $travelOrder->klev = 0;
            $travelOrder->obtype = 0;
            $travelOrder->emreq = 1;
            $travelOrder->superid = 0;
            $travelOrder->noteapp = 1;
            $travelOrder->saplv = $departmentApproverId > 0 ? 1 : 2;
            $travelOrder->approapp = 0;

            $travelOrder->save();

            Obtimerec::query()
                ->where('obtimeid', $travelOrder->id)
                ->delete();

            $period = CarbonPeriod::create($validated['travel_from'], $validated['travel_to']);

            foreach ($period as $date) {
                Obtimerec::query()->create([
                    'emdtrid'  => $employee->dtrid,
                    'obtimeid' => $travelOrder->id,
                    'typerec'  => 3,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $validated['am_in'] . ':00',
                    'toutam'   => $validated['am_out'] . ':00',
                    'tinpm'    => $validated['pm_in'] . ':00',
                    'toutpm'   => $validated['pm_out'] . ':00',
                    'obtype'   => 0,
                ]);
            }

            return [
                'travelOrder' => $travelOrder,
                'originalTravelOrder' => $originalTravelOrder,
                'isUpdate' => $isUpdate,
            ];
        });

        $travelOrder = $result['travelOrder']->load([
            'employee:id,dtrid,ecode,fname,mname,lname',
            'notedEmployee:id,fname,mname,lname',
            'approvedBy:id,fname,mname,lname',
            'allowanceApprovedBy:id,fname,mname,lname',
        ]);

        $this->writeActivityLog(
            actionKey: $result['isUpdate'] ? 'update' : 'create',
            activity: $result['isUpdate']
                ? 'Updated travel order. Previous: '
                . $this->formatTravelOrderSnapshot($result['originalTravelOrder'], $employee)
                . '. New: '
                . $this->formatTravelOrderDetails($travelOrder, $employee)
                . '.'
                : 'Created travel order: ' . $this->formatTravelOrderDetails($travelOrder, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => !empty($validated['id'])
                ? 'Travel order updated successfully.'
                : 'Travel order saved successfully.',
            'id'      => $travelOrder->id,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        if (!$travelOrder) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be deleted.');

        $activity = 'Converted deleted travel order to disapproved: ' . $this->formatTravelOrderDetails($travelOrder, $employee) . '.';

        DB::transaction(function () use ($travelOrder) {
            $travelOrder->obtype = 9;
            $travelOrder->saplv = 8;
            $travelOrder->noteapp = 0;
            $travelOrder->approapp = 0;
            $travelOrder->save();

            Obtimerec::query()
                ->where('obtimeid', $travelOrder->id)
                ->update(['obtype' => 9]);
        });

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: $activity,
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel order marked as disapproved successfully.',
        ]);
    }

    public function itineraries(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');

        $rows = Obtimetravel::query()
            ->where('obtime', $travelOrder->id)
            ->orderBy('datetravel')
            ->orderBy('id')
            ->get()
            ->map(function (Obtimetravel $row) {
                return [
                    'id'             => $row->id,
                    'datetravel'     => $this->normalizeLegacyDate($row->datetravel),
                    'placevisit'     => $row->placevisit,
                    'departime'      => $this->normalizeTime($row->departime),
                    'arrivaltime'    => $this->normalizeTime($row->arrivaltime),
                    'meanstransport' => $row->meanstransport,
                    'transportation' => $row->transportation,
                    'allowance'      => $row->allowance,
                    'totalamnt'      => $row->totalamnt,
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function storeItinerary(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');

        $validated = $request->validate([
            'itinerary_id'      => ['nullable', 'integer'],
            'datetravel'        => ['required', 'date'],
            'placevisit'        => ['required', 'string', 'max:255'],
            'departime'         => ['nullable', 'date_format:H:i'],
            'arrivaltime'       => ['nullable', 'date_format:H:i'],
            'meanstransport'    => ['nullable', 'string', 'max:255'],
            'transportation'    => ['nullable', 'numeric', 'min:0'],
            'allowance'         => ['nullable', 'numeric', 'min:0'],
            'totalamnt'         => ['nullable', 'numeric', 'min:0'],
        ]);

        $itinerary = null;
        $originalItinerary = null;
        $isUpdate = false;

        if (!empty($validated['itinerary_id'])) {
            $itinerary = Obtimetravel::query()
                ->where('id', $validated['itinerary_id'])
                ->where('obtime', $travelOrder->id)
                ->first();

            abort_if(!$itinerary, 404, 'Itinerary not found.');

            $originalItinerary = $this->itinerarySnapshotData($itinerary);
            $isUpdate = true;
        }

        if (!$itinerary) {
            $itinerary = new Obtimetravel();
            $itinerary->obtime = $travelOrder->id;
            $itinerary->obtype = 1;
        }

        $itinerary->datetravel = Carbon::parse($validated['datetravel'])->format('Y-m-d');
        $itinerary->placevisit = $validated['placevisit'];
        $itinerary->departime = !empty($validated['departime']) ? $validated['departime'] . ':00' : null;
        $itinerary->arrivaltime = !empty($validated['arrivaltime']) ? $validated['arrivaltime'] . ':00' : null;
        $itinerary->meanstransport = $validated['meanstransport'] ?? '';
        $itinerary->transportation = (string) ($validated['transportation'] ?? 0);
        $itinerary->allowance = (string) ($validated['allowance'] ?? 0);
        $itinerary->totalamnt = (string) ($validated['totalamnt'] ?? 0);
        $itinerary->save();

        $this->writeActivityLog(
            actionKey: $isUpdate ? 'update' : 'create',
            activity: $isUpdate
                ? 'Updated travel itinerary. Previous: '
                . $this->formatItinerarySnapshot($originalItinerary, $travelOrder->id, $employee)
                . '. New: '
                . $this->formatItineraryDetails($itinerary, $travelOrder->id, $employee)
                . '.'
                : 'Created travel itinerary: '
                . $this->formatItineraryDetails($itinerary, $travelOrder->id, $employee)
                . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel itinerary saved successfully.',
        ]);
    }

    public function destroyItinerary(int $id, int $itineraryId): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->first();

        abort_if(!$travelOrder, 404, 'Travel order not found.');
        abort_if(!$travelOrder->isEmployeeEditable(), 422, 'This travel order can no longer be edited.');

        $itinerary = Obtimetravel::query()
            ->where('id', $itineraryId)
            ->where('obtime', $travelOrder->id)
            ->first();

        abort_if(!$itinerary, 404, 'Itinerary not found.');

        $activity = 'Deleted travel itinerary: '
            . $this->formatItineraryDetails($itinerary, $travelOrder->id, $employee)
            . '.';

        $itinerary->delete();

        $this->writeActivityLog(
            actionKey: 'delete',
            activity: $activity,
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Travel itinerary deleted successfully.',
        ]);
    }

    public function print(int $id): View
    {
        abort_unless(auth()->user()?->can('employee filling travel order'), 403);

        $employee = $this->currentEmployee();

        $travelOrder = OBTime::query()
            ->travelOrder()
            ->with([
                'employee.position',
                'employee.department',
                'employee.branchDetail',
                'notedEmployee.position',
                'approvedBy.position',
                'departmentApprovedBy.position',
                'travelItineraries',
            ])
            ->where('id', $id)
            ->where('dtremid', $employee->dtrid)
            ->firstOrFail();

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed travel order: '
            . $this->formatTravelOrderDetails($travelOrder, $employee)
            . ', itinerary_count=' . $travelOrder->travelItineraries->count() . '.',
            employeeId: (int) $employee->id
        );

        $checkedByApprover = $travelOrder->notedEmployee;
        $managerApprover = $travelOrder->approvedBy;

        $auditResolver = app(FilingApproverAuditResolver::class);
        $checkedByApprover = $auditResolver->latestActor(
            'travel_order_approval',
            'approve',
            'Approved employee travel order: id=' . (int) $travelOrder->id . ', stage=Department Approver,%'
        ) ?: $checkedByApprover;
        $managerApprover = $auditResolver->latestActor(
            'travel_order_approval',
            'approve',
            'Approved employee travel order: id=' . (int) $travelOrder->id . ', stage=Manager / GM,%'
        ) ?: ($travelOrder->departmentApprovedBy ?: $managerApprover);

        return view('pages.employee_page.filling.travel_order.print', [
            'travelOrder' => $travelOrder,
            'checkedByApprover' => $checkedByApprover,
            'managerApprover' => $managerApprover,
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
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

    private function normalizeLegacyDate(?string $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function resolveStatus(OBTime $row): string
    {
        $saplv = (int) ($row->saplv ?? 0);

        if (in_array($saplv, [8, 9], true)) {
            return $saplv === 8
                ? 'Disapproved by Department Approver'
                : 'Disapproved by Manager / GM';
        }

        return match ($saplv) {
            1 => 'For checking of Department Approver',
            2 => 'For approval of Manager / GM',
            default => 'Approved',
        };
    }

    private function allowanceValidationRules(): array
    {
        return [
            'is_payrollable' => ['nullable', 'boolean'],
            'allowance_type' => ['nullable', 'in:none,fixed,per_day,per_travel_order,custom'],
            'allowance_rate' => ['nullable', 'numeric', 'min:0'],
            'allowance_days' => ['nullable', 'numeric', 'min:0'],
            'allowance_amount' => ['nullable', 'numeric', 'min:0'],
            'allowance_remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function computedAllowancePayload(array $validated): array
    {
        $isPayrollable = filter_var($validated['is_payrollable'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $type = $validated['allowance_type'] ?? 'none';

        if (!$isPayrollable || $type === 'none') {
            return [
                'is_payrollable' => false,
                'allowance_type' => 'none',
                'allowance_rate' => 0,
                'allowance_days' => null,
                'allowance_amount' => 0,
                'allowance_remarks' => $validated['allowance_remarks'] ?? null,
                'approved_allowance_amount' => null,
                'allowance_approval_remarks' => null,
                'allowance_approved_by' => null,
                'allowance_approved_at' => null,
            ];
        }

        $rate = round((float) ($validated['allowance_rate'] ?? 0), 2);
        $days = isset($validated['allowance_days']) && $validated['allowance_days'] !== ''
            ? round((float) $validated['allowance_days'], 2)
            : null;
        $amount = round((float) ($validated['allowance_amount'] ?? 0), 2);

        if ($type === 'per_day') {
            $amount = round($rate * (float) ($days ?? 0), 2);
        } elseif (in_array($type, ['fixed', 'per_travel_order'], true)) {
            $amount = $rate;
        }

        return [
            'is_payrollable' => true,
            'allowance_type' => $type,
            'allowance_rate' => $rate,
            'allowance_days' => $days,
            'allowance_amount' => $amount,
            'allowance_remarks' => $validated['allowance_remarks'] ?? null,
            'approved_allowance_amount' => null,
            'allowance_approval_remarks' => null,
            'allowance_approved_by' => null,
            'allowance_approved_at' => null,
        ];
    }

    private function finalAllowanceAmount(OBTime $row): float
    {
        if (!(bool) ($row->is_payrollable ?? false)) {
            return 0.0;
        }

        $approved = $row->approved_allowance_amount;

        return round((float) ($approved !== null ? $approved : ($row->allowance_amount ?? 0)), 2);
    }

    private function travelOrderSnapshotData(OBTime $travelOrder): array
    {
        return [
            'id' => (int) $travelOrder->id,
            'filingdate' => $travelOrder->filingdate ? (string) $travelOrder->filingdate : '',
            'dfdate' => $travelOrder->dfdate ? (string) $travelOrder->dfdate : '',
            'dtdate' => $travelOrder->dtdate ? (string) $travelOrder->dtdate : '',
            'lpurpos' => (string) ($travelOrder->lpurpos ?? ''),
            'noteid' => (int) ($travelOrder->noteid ?? 0),
            'approvid' => (int) ($travelOrder->approvid ?? 0),
            'is_payrollable' => (bool) ($travelOrder->is_payrollable ?? false),
            'allowance_type' => (string) ($travelOrder->allowance_type ?? 'none'),
            'allowance_amount' => (float) ($travelOrder->allowance_amount ?? 0),
        ];
    }

    private function formatTravelOrderSnapshot(array $snapshot, EmployeeModel $employee): string
    {
        return 'id=' . $snapshot['id']
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', filing_date=' . $this->logValue($snapshot['filingdate'])
            . ', travel_from=' . $this->logValue($snapshot['dfdate'])
            . ', travel_to=' . $this->logValue($snapshot['dtdate'])
            . ', purpose=' . $this->logValue($snapshot['lpurpos'])
            . ', checked_by=' . $this->lookupEmployeeReference((int) $snapshot['noteid'])
            . ', approved_by=' . $this->lookupEmployeeReference((int) $snapshot['approvid'])
            . ', payrollable_allowance=' . ($snapshot['is_payrollable'] ? 'Yes' : 'No')
            . ', allowance_type=' . $this->logValue($snapshot['allowance_type'])
            . ', allowance_amount=' . number_format((float) $snapshot['allowance_amount'], 2, '.', '');
    }

    private function formatTravelOrderDetails(OBTime $travelOrder, EmployeeModel $employee): string
    {
        return 'id=' . $travelOrder->id
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', filing_date=' . $this->logValue($travelOrder->filingdate ? (string) $travelOrder->filingdate : '')
            . ', travel_from=' . $this->logValue($travelOrder->dfdate ? (string) $travelOrder->dfdate : '')
            . ', travel_to=' . $this->logValue($travelOrder->dtdate ? (string) $travelOrder->dtdate : '')
            . ', purpose=' . $this->logValue($travelOrder->lpurpos)
            . ', checked_by=' . $this->formatOptionalEmployeeReference($travelOrder->notedEmployee, (int) ($travelOrder->noteid ?? 0))
            . ', approved_by=' . $this->formatOptionalEmployeeReference($travelOrder->approvedBy, (int) ($travelOrder->approvid ?? 0))
            . ', payrollable_allowance=' . ((bool) ($travelOrder->is_payrollable ?? false) ? 'Yes' : 'No')
            . ', allowance_type=' . ($travelOrder->allowance_type ?: 'none')
            . ', allowance_amount=' . number_format((float) ($travelOrder->allowance_amount ?? 0), 2, '.', '')
            . ', approved_allowance_amount=' . ($travelOrder->approved_allowance_amount !== null ? number_format((float) $travelOrder->approved_allowance_amount, 2, '.', '') : 'N/A');
    }

    private function itinerarySnapshotData(Obtimetravel $itinerary): array
    {
        return [
            'id' => (int) $itinerary->id,
            'datetravel' => $itinerary->datetravel ? (string) $itinerary->datetravel : '',
            'placevisit' => (string) ($itinerary->placevisit ?? ''),
            'departime' => $itinerary->departime ? (string) $itinerary->departime : '',
            'arrivaltime' => $itinerary->arrivaltime ? (string) $itinerary->arrivaltime : '',
            'meanstransport' => (string) ($itinerary->meanstransport ?? ''),
            'transportation' => (string) ($itinerary->transportation ?? ''),
            'allowance' => (string) ($itinerary->allowance ?? ''),
            'totalamnt' => (string) ($itinerary->totalamnt ?? ''),
        ];
    }

    private function formatItinerarySnapshot(array $snapshot, int $travelOrderId, EmployeeModel $employee): string
    {
        return 'id=' . $snapshot['id']
            . ', travel_order_id=' . $travelOrderId
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', datetravel=' . $this->logValue($snapshot['datetravel'])
            . ', placevisit=' . $this->logValue($snapshot['placevisit'])
            . ', departime=' . $this->logValue($snapshot['departime'])
            . ', arrivaltime=' . $this->logValue($snapshot['arrivaltime'])
            . ', meanstransport=' . $this->logValue($snapshot['meanstransport'])
            . ', transportation=' . $this->logValue($snapshot['transportation'])
            . ', allowance=' . $this->logValue($snapshot['allowance'])
            . ', totalamnt=' . $this->logValue($snapshot['totalamnt']);
    }

    private function formatItineraryDetails(Obtimetravel $itinerary, int $travelOrderId, EmployeeModel $employee): string
    {
        return 'id=' . $itinerary->id
            . ', travel_order_id=' . $travelOrderId
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', datetravel=' . $this->logValue($itinerary->datetravel ? (string) $itinerary->datetravel : '')
            . ', placevisit=' . $this->logValue($itinerary->placevisit)
            . ', departime=' . $this->logValue($itinerary->departime ? (string) $itinerary->departime : '')
            . ', arrivaltime=' . $this->logValue($itinerary->arrivaltime ? (string) $itinerary->arrivaltime : '')
            . ', meanstransport=' . $this->logValue($itinerary->meanstransport)
            . ', transportation=' . $this->logValue($itinerary->transportation)
            . ', allowance=' . $this->logValue($itinerary->allowance)
            . ', totalamnt=' . $this->logValue($itinerary->totalamnt);
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return 'id=' . $employee->id
            . ', code=' . $this->logValue($employee->ecode ?: $employee->dtrid)
            . ', name=' . $this->logValue($employee->full_name ?? $this->employeeFullName($employee));
    }

    private function formatOptionalEmployeeReference(?EmployeeModel $employee, int $employeeId): string
    {
        if ($employeeId <= 0) {
            return 'N/A';
        }

        if (!$employee) {
            return 'id=' . $employeeId . ', name=Unknown';
        }

        return 'id=' . $employee->id
            . ', name=' . $this->logValue($employee->full_name ?? $this->employeeFullName($employee));
    }

    private function lookupEmployeeReference(int $employeeId): string
    {
        if ($employeeId <= 0) {
            return 'N/A';
        }

        $employee = EmployeeModel::query()
            ->select('id', 'fname', 'mname', 'lname')
            ->find($employeeId);

        if (!$employee) {
            return 'id=' . $employeeId . ', name=Unknown';
        }

        return 'id=' . $employee->id
            . ', name=' . $this->logValue($employee->full_name ?? $this->employeeFullName($employee));
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->fname ?? '') . ' ' .
            ($employee->mname ?? '') . ' ' .
            ($employee->lname ?? '')
        );
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve($employee, 'travel_order', $validated['travel_from'], $validated['travel_to']);
        if (! $resolution->approver) {
            throw \Illuminate\Validation\ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
        }
        return [(int) $resolution->approver->id, $resolution->approverType];
    }

    private function logValue($value, string $fallback = 'N/A'): string
    {
        $text = preg_replace('/\s+/', ' ', trim((string) ($value ?? '')));

        return $text !== null && $text !== '' ? $text : $fallback;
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
            // Keep travel order flow non-blocking if logging fails.
        }
    }
}
