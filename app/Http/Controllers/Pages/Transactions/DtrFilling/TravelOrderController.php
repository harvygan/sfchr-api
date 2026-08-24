<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\Obtimerec;
use App\Services\Approval\ApprovalFlowResolver;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TravelOrderController extends Controller
{
    private const MODULE_KEY = 'dtr_filling_travel_order';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly ApprovalFlowResolver $approvalFlowResolver,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:transaction travel order')->only([
            'index',
            'load',
            'employees',
            'show',
        ]);

        $this->middleware('permission:store transaction travel order')->only([
            'store',
        ]);

        $this->middleware('permission:deleteBatch transaction travel order')->only([
            'deleteBatch',
        ]);
    }

    public function index(): View
    {
        $this->writeActivityLog(
            activity: 'Viewed travel order transaction page for managing employee travel orders.'
        );

        return view('pages.transaction.dtr_filling.travel_order');
    }

    public function load(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'allowanceApprovedBy:id,fname,mname,lname',
            ])
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $list = $query->get()->map(function (OBTime $row) {
            return [
                'id'             => $row->id,
                'employee_id'    => $row->employee?->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'date_from'      => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'date_to'        => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos ?? '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
                'status'         => $this->resolveStatus($row),
                'is_payrollable' => (bool) ($row->is_payrollable ?? false),
                'allowance_type' => $row->allowance_type ?: 'none',
                'allowance_amount' => round((float) ($row->allowance_amount ?? 0), 2),
                'approved_allowance_amount' => $row->approved_allowance_amount !== null ? round((float) $row->approved_allowance_amount, 2) : null,
                'final_allowance_amount' => $this->finalAllowanceAmount($row),
                'allowance_applied_to_payroll' => (bool) ($row->allowance_applied_to_payroll ?? false),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $list,
            ],
        ]);
    }

    public function employees(): JsonResponse
    {

        $rows = EmployeeModel::query()
            ->with([
                'position:id,title',
                'department:id,name',
                'branchDetail:id,name',
            ])
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id'              => $employee->id,
                    'dtrid'           => $employee->dtrid,
                    'code'            => $employee->ecode,
                    'employee_name'   => $employee->full_name,
                    'designation'     => $employee->position?->title ?? $employee->designation ?? '',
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

        $row = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'allowanceApprovedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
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
                'employee_id'    => $row->employee?->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'        => $row->lpurpos,
                'date_from'      => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'date_to'        => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'          => $this->normalizeTime($row->tinam),
                'am_out'         => $this->normalizeTime($row->toutam),
                'pm_in'          => $this->normalizeTime($row->tinpm),
                'pm_out'         => $this->normalizeTime($row->toutpm),
                'checked_by_id'  => $row->noteid,
                'checked_by'     => $row->notedEmployee?->full_name ?? '',
                'approved_by_id' => $row->approvid,
                'approved_by'    => $row->approvedBy?->full_name ?? '',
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
        $validated = $request->validate([
            'id'             => ['nullable', 'integer'],
            'employee_id'    => ['required', 'integer', 'exists:employee,id'],
            'filing_date'    => ['required', 'date'],
            'purpose'        => ['required', 'string', 'max:1000'],
            'date_from'      => ['required', 'date'],
            'date_to'        => ['required', 'date', 'after_or_equal:date_from'],
            'am_in'          => ['required', 'date_format:H:i'],
            'am_out'         => ['required', 'date_format:H:i'],
            'pm_in'          => ['required', 'date_format:H:i'],
            'pm_out'         => ['required', 'date_format:H:i'],
            'checked_by_id'  => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'approved_by_id' => ['nullable', 'integer', 'exists:employee,id'],
        ] + $this->allowanceValidationRules());

        $allowancePayload = $this->computedAllowancePayload($validated);

        $employee = EmployeeModel::query()
            ->select('id', 'dtrid', 'ecode', 'fname', 'mname', 'lname', 'dept', 'superid')
            ->findOrFail($validated['employee_id']);

        $existingTravelOrder = null;

        if (! empty($validated['id'])) {
            $existingTravelOrder = OBTime::query()
                ->travelOrder()
                ->with([
                    'employee:id,dtrid,ecode,fname,mname,lname',
                    'notedEmployee:id,fname,mname,lname',
                    'approvedBy:id,fname,mname,lname',
                ])
                ->where('id', $validated['id'])
                ->first();

            abort_if(! $existingTravelOrder, 404, 'Record not found.');
            abort_if((bool) ($existingTravelOrder->allowance_applied_to_payroll ?? false), 422, 'This travel order allowance has already been applied to payroll and can no longer be edited.');
        }

        $legacyTravelOrder = !empty($validated['id'])
            ? OBTime::query()->travelOrder()->where('id', $validated['id'])->firstOrFail()
            : null;
        $resolution = $legacyTravelOrder && $legacyTravelOrder->department_approver_source === null
            ? null
            : $this->departmentApproverResolver->resolve($employee, 'travel_order', $validated['date_from'], $validated['date_to']);
        if ($legacyTravelOrder && $legacyTravelOrder->department_approver_source === null) {
            $departmentApprover = EmployeeModel::query()->find((int) ($legacyTravelOrder->noteid ?? 0));
            $departmentApproverSource = null;
        } elseif ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
            }
            try {
                $departmentApprover = $this->departmentApproverResolver->validateManualSelection($employee, 'travel_order', $validated['date_from'], $validated['date_to'], (int) ($validated['department_approver_employee_id'] ?? 0));
            } catch (\InvalidArgumentException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }
            $departmentApproverSource = DepartmentApproverResolver::SOURCE_MANUAL;
        } else {
            $departmentApprover = $resolution->approver;
            $departmentApproverSource = $resolution->approverType;
        }

        $travelOrder = DB::transaction(function () use ($validated, $employee, $allowancePayload, $departmentApprover, $departmentApproverSource) {
            $travelOrder = null;

            if (! empty($validated['id'])) {
                $travelOrder = OBTime::query()
                    ->travelOrder()
                    ->where('id', $validated['id'])
                    ->first();

                abort_if(!$travelOrder, 404, 'Record not found.');
                abort_if((bool) ($travelOrder->allowance_applied_to_payroll ?? false), 422, 'This travel order allowance has already been applied to payroll and can no longer be edited.');
            }

            if (!$travelOrder) {
                $travelOrder = new OBTime();
                $travelOrder->dtremid = $employee->dtrid;
                $travelOrder->typerec = 3;
            }

            $travelOrder->filingdate = $validated['filing_date'];
            $travelOrder->dfdate = $validated['date_from'];
            $travelOrder->dtdate = $validated['date_to'];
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

            $travelOrder->noteid = (int) $departmentApprover?->id;
            $travelOrder->department_approver_source = $departmentApproverSource;
            $travelOrder->approvid = $approvedById;

            $travelOrder->aplv = 2;
            $travelOrder->klev = 0;
            $travelOrder->obtype = 0;
            $travelOrder->emreq = 1;
            $travelOrder->superid = 0;
            $travelOrder->noteapp = 1;
            $travelOrder->saplv = $departmentApprover?->id ? 1 : 2;
            $travelOrder->approapp = 0;

            $travelOrder->save();

            Obtimerec::query()
                ->where('obtimeid', $travelOrder->id)
                ->delete();

            $period = CarbonPeriod::create($validated['date_from'], $validated['date_to']);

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

            return $travelOrder;
        });

        $travelOrder->loadMissing([
            'employee:id,dtrid,ecode,fname,mname,lname',
            'notedEmployee:id,fname,mname,lname',
            'approvedBy:id,fname,mname,lname',
            'allowanceApprovedBy:id,fname,mname,lname',
        ]);

        if ($existingTravelOrder) {
            $this->writeActivityLog(
                actionKey: 'update',
                activity: 'Updated travel order: id=' . $travelOrder->id
                . '. Previous: ' . $this->buildTravelOrderSummary($existingTravelOrder)
                . '. New: ' . $this->buildTravelOrderSummary($travelOrder),
                employeeId: $travelOrder->employee?->id
            );
        } else {
            $this->writeActivityLog(
                actionKey: 'create',
                activity: 'Created travel order: id=' . $travelOrder->id
                . ', ' . $this->buildTravelOrderSummary($travelOrder) . '.',
                employeeId: $travelOrder->employee?->id
            );
        }

        return response()->json([
            'status'  => true,
            'message' => 'Travel order saved successfully.',
            'id'      => $travelOrder->id,
        ]);
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $travelOrders = OBTime::query()
            ->travelOrder()
            ->with([
                'employee:id,dtrid,ecode,fname,mname,lname',
                'notedEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->whereIn('id', $validated['ids'])
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($validated) {
            $ids = $validated['ids'];

            OBTime::query()
                ->whereIn('id', $ids)
                ->where('typerec', 3)
                ->update([
                    'obtype' => 9,
                    'saplv' => 9,
                    'noteapp' => 0,
                    'approapp' => 0,
                ]);

            Obtimerec::query()
                ->whereIn('obtimeid', $ids)
                ->update(['obtype' => 9]);
        });

        if ($travelOrders->isNotEmpty()) {
            $travelOrderSummaries = $travelOrders
                ->take(10)
                ->map(function (OBTime $travelOrder): string {
                    return 'id=' . $travelOrder->id . ', ' . $this->buildTravelOrderSummary($travelOrder);
                })
                ->values();

            $activity = 'Converted deleted travel order record'
                . ($travelOrders->count() > 1 ? 's' : '')
                . ' to disapproved: count=' . $travelOrders->count()
                . '. Records: ' . $travelOrderSummaries->implode('; ');

            if ($travelOrders->count() > 10) {
                $activity .= '; and ' . ($travelOrders->count() - 10) . ' more record(s)';
            }

            $activity .= '.';

            $this->writeActivityLog(
                actionKey: 'disapprove',
                activity: $activity,
                employeeId: $travelOrders->count() === 1 ? $travelOrders->first()?->employee?->id : null
            );
        }

        return response()->json([
            'status'  => true,
            'message' => 'Selected records were marked as disapproved successfully.',
        ]);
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
            1 => 'For checking of Department Head',
            2 => 'For approval of Manager / GM',
            8 => 'Disapproved by Department Head',
            9 => 'Disapproved by Manager / GM',
            0 => 'Approved',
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

    private function buildTravelOrderSummary(OBTime $travelOrder): string
    {
        return 'employee=' . $this->formatEmployeeReference(
                employee: $travelOrder->employee,
                employeeId: $travelOrder->employee?->id,
                includeCode: true
            )
            . ', filing_date=' . ($travelOrder->filingdate?->format('Y-m-d') ?? 'N/A')
            . ', date_from=' . ($travelOrder->dfdate?->format('Y-m-d') ?? 'N/A')
            . ', date_to=' . ($travelOrder->dtdate?->format('Y-m-d') ?? 'N/A')
            . ', purpose=' . ($travelOrder->lpurpos ?? '')
            . ', am_in=' . ($this->normalizeTime($travelOrder->tinam) ?? 'N/A')
            . ', am_out=' . ($this->normalizeTime($travelOrder->toutam) ?? 'N/A')
            . ', pm_in=' . ($this->normalizeTime($travelOrder->tinpm) ?? 'N/A')
            . ', pm_out=' . ($this->normalizeTime($travelOrder->toutpm) ?? 'N/A')
            . ', checked_by=' . $this->formatEmployeeReference(
                employee: $travelOrder->notedEmployee,
                employeeId: $travelOrder->noteid ?: null
            )
            . ', approved_by=' . $this->formatEmployeeReference(
                employee: $travelOrder->approvedBy,
                employeeId: $travelOrder->approvid ?: null
            )
            . ', status=' . $this->resolveStatus($travelOrder)
            . ', payrollable_allowance=' . ((bool) ($travelOrder->is_payrollable ?? false) ? 'Yes' : 'No')
            . ', allowance_type=' . ($travelOrder->allowance_type ?: 'none')
            . ', allowance_amount=' . number_format((float) ($travelOrder->allowance_amount ?? 0), 2, '.', '')
            . ', approved_allowance_amount=' . ($travelOrder->approved_allowance_amount !== null ? number_format((float) $travelOrder->approved_allowance_amount, 2, '.', '') : 'N/A')
            . ', allowance_applied_to_payroll=' . ((bool) ($travelOrder->allowance_applied_to_payroll ?? false) ? 'Yes' : 'No');
    }

    private function formatEmployeeReference(
        ?EmployeeModel $employee,
        ?int $employeeId = null,
        bool $includeCode = false
    ): string {
        if (! $employeeId && ! $employee) {
            return 'N/A';
        }

        $resolvedEmployeeId = $employee?->id ?? $employeeId;
        $reference = 'id=' . ($resolvedEmployeeId ?? 0);

        if ($includeCode) {
            $reference .= ', code=' . ($employee?->ecode ?: 'Unknown');
        }

        return $reference . ', name=' . ($employee?->full_name ?? 'Unknown');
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
            // Keep audit logging non-blocking for existing page behavior.
        }
    }
}
