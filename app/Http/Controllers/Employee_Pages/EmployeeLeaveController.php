<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmSched;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryModel;
use App\Models\Leaveconsume;
use App\Models\LeaveFile;
use App\Models\Leavesuperapp;
use App\Models\OBTime;
use App\Services\Approval\ApprovalFlowResolver;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\LeavePrintService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeLeaveController extends Controller
{
    private const MODULE_KEY = 'filling_leave';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeavePrintService $printService,
        private readonly ApprovalFlowResolver $approvalFlowResolver,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();

        $supervisor = null;
        if (!empty($employee->superid)) {
            $supervisor = EmployeeModel::select('id', 'fname', 'mname', 'lname')
                ->find($employee->superid);
        }

        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed employee leave filing page: employee=' . $this->formatEmployeeReference($employee) . '.',
            employeeId: (int) $employee->id
        );

        return view('pages.employee_page.filling.leave.index', [
            'employeeName'   => $this->employeeFullName($employee),
            'supervisorId'   => $supervisor?->id,
            'supervisorName' => $supervisor ? $this->employeePickerName($supervisor) : '',
            'branches'       => $branches,
            'departments'    => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = LeaveFile::with([
            'headApprover',
            'hrApprover',
            'supervisorApprovalRecord',
            'hrApprovalRecord',
        ])
            ->where('emid', $employee->id);

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $rows = $query->orderByDesc('id')
            ->get()
            ->map(function (LeaveFile $leave) {
                $status = $this->resolveStatus($leave);

                return [
                    'id'             => $leave->id,
                    'filing_date'    => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                    'inclusive_date' => $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                    'nwd'            => (float) $leave->noworkday,
                    'leave_day'      => (float) $leave->leavenoday,
                    'status'         => $status,
                    'editable'       => (int) ($leave->apprec ?? 0) === 0,
                    'deletable'      => (int) ($leave->apprec ?? 0) === 0,
                    'can_set_dtr'    => auth()->user()?->can('set leave dtr') && $this->isFinalApproved($leave),
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('create employee leave') || auth()->user()?->can('edit employee leave'),
            403
        );

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $employee = $this->currentEmployee();

        $rows = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("
                e.id,
                e.ecode as code,
                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,
                p.title as designation,
                d.name as department_name,
                b.name as branch_name
            ")
            ->where('e.id', '!=', $employee->id)
            ->when(!empty($validated['branch_id']), fn ($query) => $query->where('e.branch', $validated['branch_id']))
            ->when(!empty($validated['department_id']), fn ($query) => $query->where('e.dept', $validated['department_id']))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(2000)
            ->get()
            ->map(function ($row) {
                return [
                    'id'              => $row->id,
                    'employee_id'     => $row->id,
                    'code'            => $row->code ?? '',
                    'name'            => $row->employee_name ?? '',
                    'employee_name'   => $row->employee_name ?? '',
                    'designation'     => $row->designation ?? '',
                    'department'      => $row->department_name ?? '',
                    'department_name' => $row->department_name ?? '',
                    'branch'          => $row->branch_name ?? '',
                    'branch_name'     => $row->branch_name ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function balance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'filing_date' => ['nullable', 'date'],
            'leave_id'    => ['nullable', 'integer'],
        ]);

        $filingDate = !empty($validated['filing_date'])
            ? Carbon::parse($validated['filing_date'])->toDateString()
            : now()->toDateString();

        [$remainingSl, $remainingVl] = $this->computeBalanceValues(
            $employee,
            $filingDate,
            !empty($validated['leave_id']) ? (int) $validated['leave_id'] : null
        );

        return response()->json([
            'success' => true,
            'data'    => [
                'remaining_sl'    => $remainingSl,
                'remaining_vl'    => $remainingVl,
                'remaining_total' => $remainingSl + $remainingVl,
                'balance_as_of'   => Carbon::parse($filingDate)->format('M-Y'),
            ],
        ]);
    }

    public function show(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);

        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be edited.');

        $leave->load([
            'headApprover',
            'hrApprover',
            'hrApprovalRecord',
            'supervisorApprovalRecord',
        ]);

        [$remainingSl, $remainingVl] = $this->computeBalanceValues(
            $employee,
            Carbon::parse($leave->filingdate)->toDateString(),
            $leave->id
        );

        $typeInfo = $this->decodeLeaveType($leave->modleave, $leave->modname);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'                       => $leave->id,
                'filing_date'              => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'leave_type'               => $typeInfo['leave_type'],
                'leave_type_other'         => $typeInfo['leave_type_other'],
                'spentleave_code'          => (int) ($leave->spentleave ?? 0),
                'spentname'                => $leave->spentname ?? '',
                'nwd'                      => (float) $leave->noworkday,
                'inclusive_from'           => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'             => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'purpose'                  => $leave->purpose ?? '',
                'commutation'              => $this->decodeCommutation($leave->commu),
                'apply_sl'                 => (float) $leave->slnoday,
                'apply_vl'                 => (float) $leave->vlnoday,
                'apply_total'              => (float) $leave->leavenoday,
                'recommended_by_id'        => $leave->headapp,
                'recommended_by'           => $leave->headApprover ? $this->employeePickerName($leave->headApprover) : '',
                'approved_with_pay'        => (float) $leave->appday,
                'approved_without_pay'     => (float) $leave->appwpay,
                'approved_others'          => (float) $leave->appother,
                'approved_others_text'     => $leave->appdayname ?? '',
                'disapproved_reason'       => (int) ($leave->apprec ?? 0) === 2 ? ($leave->apprecname ?? '') : '',
                'final_disapproved_reason' => $leave->hrApprovalRecord?->rem ?? '',
                'remaining_sl'             => $remainingSl,
                'remaining_vl'             => $remainingVl,
                'remaining_total'          => $remainingSl + $remainingVl,
                'balance_as_of'            => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('M-Y') : '',
                'status'                   => $this->resolveStatus($leave),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create employee leave'), 403);

        $employee = $this->currentEmployee();
        $validated = $this->validateLeave($request);

        $applySl = (float) ($validated['apply_sl'] ?? 0);
        $applyVl = (float) ($validated['apply_vl'] ?? 0);
        $applyTotal = $applySl + $applyVl;

        [$departmentApproverId, $departmentApproverSource] = $this->resolveDepartmentApprover($employee, $validated);

        [$remainingSl, $remainingVl] = $this->computeBalanceValues($employee, $validated['filing_date']);

        $leave = DB::transaction(function () use (
            $validated,
            $employee,
            $applySl,
            $applyVl,
            $applyTotal,
            $remainingSl,
            $remainingVl,
            $departmentApproverId,
            $departmentApproverSource
        ) {
            [$modleave, $modname] = $this->mapLeaveType(
                $validated['leave_type'],
                $validated['leave_type_other'] ?? null
            );

            [$spentleave, $spentname] = $this->mapSpentLeave($validated);

            $approvedById = $this->approvalFlowResolver->managerOrGeneralManagerId();

            $leave = LeaveFile::create([
                'emid'       => $employee->id,
                'emdtrid'    => $employee->dtrid,
                'filingdate' => $validated['filing_date'],
                'modleave'   => $modleave,
                'modname'    => $modname,
                'spentleave' => $spentleave,
                'spentname'  => $spentname,
                'noworkday'  => $validated['nwd'],
                'dincfdate'  => $validated['inclusive_from'],
                'dinctdate'  => $validated['inclusive_to'],
                'slnoday'    => $applySl,
                'vlnoday'    => $applyVl,
                'leavenoday' => $applyTotal,
                'purpose'    => $validated['purpose'] ?? '',
                'commu'      => $this->mapCommutation($validated['commutation'] ?? null),
                'appday'     => 0,
                'appwpay'    => 0,
                'appdayname' => '',
                'appother'   => 0,
                'apprec'     => 0,
                'apprecname' => '',
                'hrapp'      => $approvedById,
                'headapp'    => $departmentApproverId,
                'department_approver_source' => $departmentApproverSource,
                'remslnoday' => $remainingSl,
                'remvlnoday' => $remainingVl,
                'hrrev'      => 0,
            ]);

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $leave->id],
                ['rem' => 0]
            );

            return $leave;
        });

        $leave->loadMissing('headApprover');

        $this->writeActivityLog(
            actionKey: 'create',
            activity: 'Submitted leave application: id=' . $leave->id . ', ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application submitted successfully.',
        ]);
    }

    public function update(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be edited.');

        $leave->loadMissing('headApprover');
        $originalSummary = $this->leaveAuditSummary($leave, $employee);

        $validated = $this->validateLeave($request);

        $applySl = (float) ($validated['apply_sl'] ?? 0);
        $applyVl = (float) ($validated['apply_vl'] ?? 0);
        $applyTotal = $applySl + $applyVl;

        [$remainingSl, $remainingVl] = $this->computeBalanceValues(
            $employee,
            $validated['filing_date'],
            $leave->id
        );

        [$departmentApproverId, $departmentApproverSource] = $leave->department_approver_source === null
            ? [(int) ($leave->headapp ?? 0), null]
            : $this->resolveDepartmentApprover($employee, $validated);

        DB::transaction(function () use (
            $leave,
            $validated,
            $employee,
            $applySl,
            $applyVl,
            $applyTotal,
            $remainingSl,
            $remainingVl,
            $departmentApproverId,
            $departmentApproverSource
        ) {
            [$modleave, $modname] = $this->mapLeaveType(
                $validated['leave_type'],
                $validated['leave_type_other'] ?? null
            );

            [$spentleave, $spentname] = $this->mapSpentLeave($validated);

            $approvedById = $this->approvalFlowResolver->managerOrGeneralManagerId((int) ($leave->hrapp ?? 0) ?: null);

            $leave->update([
                'filingdate' => $validated['filing_date'],
                'modleave'   => $modleave,
                'modname'    => $modname,
                'spentleave' => $spentleave,
                'spentname'  => $spentname,
                'noworkday'  => $validated['nwd'],
                'dincfdate'  => $validated['inclusive_from'],
                'dinctdate'  => $validated['inclusive_to'],
                'slnoday'    => $applySl,
                'vlnoday'    => $applyVl,
                'leavenoday' => $applyTotal,
                'purpose'    => $validated['purpose'] ?? '',
                'commu'      => $this->mapCommutation($validated['commutation'] ?? null),
                'headapp'    => $departmentApproverId,
                'department_approver_source' => $departmentApproverSource,
                'hrapp'      => $approvedById,
                'remslnoday' => $remainingSl,
                'remvlnoday' => $remainingVl,
            ]);
        });

        $leave->refresh()->loadMissing('headApprover');

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Updated leave application: id=' . $leave->id
            . '. Previous: ' . $originalSummary
            . '. New: ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application updated successfully.',
        ]);
    }

    public function destroy(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be deleted.');

        $leave->loadMissing('headApprover');
        $leaveSummary = $this->leaveAuditSummary($leave, $employee);

        DB::transaction(function () use ($leave) {
            $leave->update([
                'apprec' => 2,
                'apprecname' => 'Deleted filing converted to disapproved.',
                'hrrev' => 2,
            ]);

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $leave->id],
                ['rem' => 2]
            );

            DB::table('leavehrapp')->updateOrInsert(
                ['leavefile' => $leave->id],
                ['rem' => 2, 'slapp' => 0, 'vlapp' => 0]
            );

            Leaveconsume::where('leavefile', $leave->id)->delete();
        });

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: 'Converted deleted leave application to disapproved: id=' . $leave->id . ', ' . $leaveSummary . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application marked as disapproved successfully.',
        ]);
    }

    public function dtrForm(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('set leave dtr'), 403);

        $employee = $this->currentEmployee();

        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if(!$this->isFinalApproved($leave), 422, 'DTR can only be set after final leave approval.');

        $schedule = EmSched::where('emid', $employee->id)
            ->where('sday', Carbon::parse($leave->dincfdate)->dayOfWeekIso)
            ->first();

        $resumeDate = Carbon::parse($leave->dinctdate)->addDay();
        while ($resumeDate->isWeekend()) {
            $resumeDate->addDay();
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'             => $leave->id,
                'inclusive_from' => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'   => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'resume_date'    => $resumeDate->format('Y-m-d'),
                'in_am'          => substr((string) ($schedule->sinam ?? '08:00'), 0, 5),
                'out_am'         => substr((string) ($schedule->soutam ?? '12:00'), 0, 5),
                'in_pm'          => substr((string) ($schedule->sinpm ?? '13:00'), 0, 5),
                'out_pm'         => substr((string) ($schedule->soutpm ?? '17:00'), 0, 5),
            ],
        ]);
    }

    public function print(LeaveFile $leave): View
    {
        abort_unless(auth()->user()?->can('employee leave print'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed leave request form: id=' . $leave->id . ', ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return view(
            'pages.employee_page.filling.leave.leave_request_print',
            $this->printService->buildPrintablePayload($leave)
        );
    }

    public function saveDtr(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('set leave dtr'), 403);

        $employee = $this->currentEmployee();

        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if(!$this->isFinalApproved($leave), 422, 'DTR can only be set after final leave approval.');

        $validated = $request->validate([
            'resume_date' => ['required', 'date'],
            'in_am'       => ['required', 'date_format:H:i'],
            'out_am'      => ['required', 'date_format:H:i'],
            'in_pm'       => ['required', 'date_format:H:i'],
            'out_pm'      => ['required', 'date_format:H:i'],
        ]);

        DB::transaction(function () use ($employee, $leave, $validated) {
            $salary = EmployeeSalaryModel::where('emid', $employee->id)->first();
            $isActive = (int) ($salary->emstat ?? 0) === 1;

            $obTime = OBTime::updateOrCreate(
                ['leavefile' => $leave->id],
                [
                    'dtremid'      => $employee->dtrid,
                    'filingdate'   => $leave->filingdate,
                    'dfdate'       => $leave->dincfdate,
                    'dtdate'       => $leave->dinctdate,
                    'lpurpos'      => $leave->purpose,
                    'typerec'      => 2,
                    'noday'        => $leave->leavenoday,
                    'slnoday'      => $leave->slnoday,
                    'vlnoday'      => $leave->vlnoday,
                    'tinam'        => $isActive ? $validated['in_am'] : '00:00',
                    'toutam'       => $isActive ? $validated['out_am'] : '00:00',
                    'tinpm'        => $isActive ? $validated['in_pm'] : '00:00',
                    'toutpm'       => $isActive ? $validated['out_pm'] : '00:00',
                    'leavefileapp' => 1,
                    'aplv'         => 1,
                    'klev'         => 0,
                    'obtype'       => 1,
                    'emreq'        => 1,
                    'superid'      => $leave->headapp,
                    'saplv'        => 0,
                    'typeofleave'  => 2,
                    'dateresume'   => $validated['resume_date'],
                    'placevisit'   => '',
                ]
            );

            DB::table('obtimerec')->where('obtimeid', $obTime->id)->delete();

            $period = CarbonPeriod::create($leave->dincfdate, $leave->dinctdate);
            $rows = [];

            foreach ($period as $date) {
                $rows[] = [
                    'emdtrid'  => $employee->dtrid,
                    'obtimeid' => $obTime->id,
                    'typerec'  => 2,
                    'ddate'    => $date->format('Y-m-d'),
                    'tinam'    => $isActive ? $validated['in_am'] : '00:00',
                    'toutam'   => $isActive ? $validated['out_am'] : '00:00',
                    'tinpm'    => $isActive ? $validated['in_pm'] : '00:00',
                    'toutpm'   => $isActive ? $validated['out_pm'] : '00:00',
                    'obtype'   => 1,
                ];
            }

            if (!empty($rows)) {
                DB::table('obtimerec')->insert($rows);
            }
        });

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Saved leave DTR schedule: leave_id=' . $leave->id
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', inclusive_date=' . $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate)
            . ', resume_date=' . $validated['resume_date']
            . ', in_am=' . $validated['in_am']
            . ', out_am=' . $validated['out_am']
            . ', in_pm=' . $validated['in_pm']
            . ', out_pm=' . $validated['out_pm'] . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'DTR schedule saved successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::with(['supervisor'])->find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function validateLeave(Request $request): array
    {
        $validated = $request->validate([
            'filing_date'                => ['required', 'date'],
            'leave_type'                 => ['required', 'string', 'in:Vacation Leave,Sick Leave,Maternity/Paternity,Forced Leave,Others'],
            'leave_type_other'           => ['nullable', 'string', 'max:255'],
            'leave_spent_vacation'       => ['nullable', 'string', 'max:255'],
            'leave_spent_vacation_note'  => ['nullable', 'string'],
            'leave_spent_sick'           => ['nullable', 'string', 'max:255'],
            'leave_spent_sick_note'      => ['nullable', 'string'],
            'leave_spent_maternity_note' => ['nullable', 'string'],
            'leave_spent_forced_note'    => ['nullable', 'string'],
            'leave_spent_other_note'     => ['nullable', 'string'],
            'nwd'                        => ['required', 'numeric', 'min:0.01'],
            'inclusive_from'             => ['required', 'date'],
            'inclusive_to'               => ['required', 'date', 'after_or_equal:inclusive_from'],
            'purpose'                    => ['nullable', 'string'],
            'commutation'                => ['nullable', 'string', 'in:Requested,Not Requested'],
            'apply_sl'                   => ['nullable', 'numeric', 'min:0'],
            'apply_vl'                   => ['nullable', 'numeric', 'min:0'],
            'apply_total'                => ['nullable', 'numeric', 'min:0'],
            'recommended_by_id'          => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $applySl = (float) ($validated['apply_sl'] ?? 0);
        $applyVl = (float) ($validated['apply_vl'] ?? 0);
        $applyTotal = round($applySl + $applyVl, 2);
        $nwd = round((float) $validated['nwd'], 2);

        if ($validated['leave_type'] === 'Others' && empty($validated['leave_type_other'])) {
            throw ValidationException::withMessages([
                'leave_type_other' => 'Other leave type is required.',
            ]);
        }

        if ($applyTotal <= 0) {
            throw ValidationException::withMessages([
                'apply_total' => 'Applied leave total must be greater than zero.',
            ]);
        }

        if ($applyTotal > $nwd) {
            throw ValidationException::withMessages([
                'apply_total' => 'Applied leave total cannot be greater than number of working days.',
            ]);
        }

        return $validated;
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve(
            $employee,
            'leave',
            $validated['inclusive_from'],
            $validated['inclusive_to']
        );

        if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw ValidationException::withMessages([
                    'department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.',
                ]);
            }

            $candidateId = (int) ($validated['department_approver_employee_id'] ?? 0);
            if ($candidateId <= 0) {
                throw ValidationException::withMessages([
                    'department_approver_employee_id' => 'Select an available Department Head.',
                ]);
            }

            try {
                $candidate = $this->departmentApproverResolver->validateManualSelection(
                    $employee,
                    'leave',
                    $validated['inclusive_from'],
                    $validated['inclusive_to'],
                    $candidateId
                );
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }

            return [(int) $candidate->id, DepartmentApproverResolver::SOURCE_MANUAL];
        }

        return [(int) $resolution->approver?->id, $resolution->approverType];
    }

    private function resolveStatus(LeaveFile $leave): string
    {
        if ((int) ($leave->apprec ?? 0) === 2) {
            return 'Disapproved by Department Head';
        }

        if ((int) ($leave->hrrev ?? 0) === 2) {
            return 'Disapproved';
        }

        if ((int) ($leave->hrrev ?? 0) === 1) {
            return 'Approved';
        }

        if ((int) ($leave->apprec ?? 0) === 1) {
            return 'Checked by Department Head';
        }

        return 'For checking of Department Head';
    }

    private function isFinalApproved(LeaveFile $leave): bool
    {
        return (int) ($leave->hrrev ?? 0) === 1;
    }

    private function formatInclusiveDate($from, $to): string
    {
        $fromDate = $from ? Carbon::parse($from)->format('Y-m-d') : '';
        $toDate = $to ? Carbon::parse($to)->format('Y-m-d') : '';

        return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
    }

    private function mapLeaveType(string $leaveType, ?string $other): array
    {
        return match ($leaveType) {
            'Vacation Leave'      => [1, 'Vacation Leave'],
            'Sick Leave'          => [2, 'Sick Leave'],
            'Maternity/Paternity' => [3, 'Maternity/Paternity'],
            'Forced Leave'        => [4, 'Forced Leave'],
            'Others'              => [5, $other ?: 'Others'],
            default               => [5, $other ?: $leaveType],
        };
    }

    private function decodeLeaveType($modleave, $modname): array
    {
        return match ((int) $modleave) {
            1       => ['leave_type' => 'Vacation Leave', 'leave_type_other' => ''],
            2       => ['leave_type' => 'Sick Leave', 'leave_type_other' => ''],
            3       => ['leave_type' => 'Maternity/Paternity', 'leave_type_other' => ''],
            4       => ['leave_type' => 'Forced Leave', 'leave_type_other' => ''],
            5       => ['leave_type' => 'Others', 'leave_type_other' => (string) $modname],
            default => ['leave_type' => 'Others', 'leave_type_other' => (string) $modname],
        };
    }

    private function mapSpentLeave(array $validated): array
    {
        if ($validated['leave_type'] === 'Vacation Leave') {
            $code = ($validated['leave_spent_vacation'] ?? '') === 'Abroad' ? 2 : 1;
            return [$code, $validated['leave_spent_vacation_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Sick Leave') {
            $code = ($validated['leave_spent_sick'] ?? '') === 'Out Patient' ? 4 : 3;
            return [$code, $validated['leave_spent_sick_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Maternity/Paternity') {
            return [0, $validated['leave_spent_maternity_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Forced Leave') {
            return [0, $validated['leave_spent_forced_note'] ?? ''];
        }

        return [0, $validated['leave_spent_other_note'] ?? ''];
    }

    private function mapCommutation(?string $value): int
    {
        return match ($value) {
            'Requested'     => 1,
            'Not Requested' => 2,
            default         => 0,
        };
    }

    private function decodeCommutation($value): ?string
    {
        return match ((int) $value) {
            1       => 'Requested',
            2       => 'Not Requested',
            default => null,
        };
    }

    private function computeBalanceValues(EmployeeModel $employee, string $filingDate, ?int $excludeLeaveId = null): array
    {
        $credit = $employee->leaveCreditBalance;

        $baseSl = (float) ($credit->remsleave ?? 0);
        $baseVl = (float) ($credit->remvleave ?? 0);

        $consumeSlQuery = Leaveconsume::where('emid', $employee->id)
            ->whereDate('dateeffect', '<=', $filingDate);

        $consumeVlQuery = Leaveconsume::where('emid', $employee->id)
            ->whereDate('dateeffect', '<=', $filingDate);

        if ($excludeLeaveId) {
            $consumeSlQuery->where('leavefile', '!=', $excludeLeaveId);
            $consumeVlQuery->where('leavefile', '!=', $excludeLeaveId);
        }

        $consumedSl = (float) $consumeSlQuery->sum('sl');
        $consumedVl = (float) $consumeVlQuery->sum('vl');

        return [
            max(0, $baseSl - $consumedSl),
            max(0, $baseVl - $consumedVl),
        ];
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim($employee->fname . ' ' . $employee->mname . ' ' . $employee->lname);
    }

    private function employeePickerName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . $this->employeePickerName($employee);
    }

    private function formatApproverReference(?EmployeeModel $employee, ?int $employeeId): string
    {
        if (! $employee && ! $employeeId) {
            return 'N/A';
        }

        return 'id=' . ($employee?->id ?? $employeeId ?? 0)
            . ', name=' . ($employee ? $this->employeePickerName($employee) : 'Unknown');
    }

    private function leaveAuditSummary(LeaveFile $leave, EmployeeModel $employee): string
    {
        $typeInfo = $this->decodeLeaveType($leave->modleave, $leave->modname);

        return 'employee=' . $this->formatEmployeeReference($employee)
            . ', filing_date=' . ($leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : 'N/A')
            . ', leave_type=' . $typeInfo['leave_type']
            . ($typeInfo['leave_type'] === 'Others' && $typeInfo['leave_type_other'] !== ''
                ? ', leave_type_other=' . $typeInfo['leave_type_other']
                : '')
            . ', inclusive_date=' . $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate)
            . ', nwd=' . (float) ($leave->noworkday ?? 0)
            . ', apply_sl=' . (float) ($leave->slnoday ?? 0)
            . ', apply_vl=' . (float) ($leave->vlnoday ?? 0)
            . ', apply_total=' . (float) ($leave->leavenoday ?? 0)
            . ', recommended_by=' . $this->formatApproverReference($leave->headApprover, $leave->headapp)
            . ', purpose=' . trim((string) ($leave->purpose ?? ''))
            . ', status=' . $this->resolveStatus($leave);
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
            // Keep existing employee leave flows working even if audit logging fails.
        }
    }
}
