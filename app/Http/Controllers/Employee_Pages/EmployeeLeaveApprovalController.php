<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeLeaveApprovalController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('employee approval leave'), 403);

        return view('pages.employee_page.approval.leave.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval leave'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,disapproved,all'],
        ]);

        $query = LeaveFile::query()
            ->with([
                'employee.department',
                'employee.branchDetail',
                'headApprover',
            ])
            ->where('headapp', $approver->id)
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $status = $validated['status'] ?? 'pending';

        if ($status === 'pending') {
            $query->where(function ($query) {
                $query->whereNull('apprec')
                    ->orWhere('apprec', 0);
            })->whereRaw('(COALESCE(appday,0) + COALESCE(appwpay,0) + COALESCE(appother,0)) = 0');
        } elseif ($status === 'approved') {
            $query->where(function ($query) {
                $query->where('apprec', 1)
                    ->orWhereRaw('(COALESCE(appday,0) + COALESCE(appwpay,0) + COALESCE(appother,0)) > 0');
            });
        } elseif ($status === 'disapproved') {
            $query->where('apprec', 2);
        }

        $rows = $query->get()->map(function (LeaveFile $leave) {
            return [
                'id'             => $leave->id,
                'employee_name'  => $leave->employee ? $this->employeeFullName($leave->employee) : '',
                'filing_date'    => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'inclusive_date' => $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                'leave_type'     => $leave->modname ?? '',
                'nwd'            => (float) $leave->noworkday,
                'leave_day'      => (float) $leave->leavenoday,
                'status'         => $this->resolveStatus($leave),
                'can_approve'    => $this->resolveStatus($leave) === 'Pending',
                'can_disapprove' => $this->resolveStatus($leave) === 'Pending',
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function show(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval leave'), 403);

        $approver = $this->currentEmployee();

        abort_if((int) $leave->headapp !== (int) $approver->id, 403, 'You are not allowed to view this leave application.');

        $leave->load([
            'employee.department',
            'employee.branchDetail',
            'headApprover',
        ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'                   => $leave->id,
                'employee_name'        => $leave->employee ? $this->employeeFullName($leave->employee) : '',
                'employee_code'        => $leave->employee?->ecode ?? '',
                'designation'          => $leave->employee?->designation ?? '',
                'department'           => $leave->employee?->department?->name ?? '',
                'branch'               => $leave->employee?->branchDetail?->name ?? '',
                'filing_date'          => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'inclusive_from'       => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'         => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'leave_type'           => $leave->modname ?? '',
                'purpose'              => $leave->purpose ?? '',
                'nwd'                  => (float) $leave->noworkday,
                'apply_sl'             => (float) $leave->slnoday,
                'apply_vl'             => (float) $leave->vlnoday,
                'apply_total'          => (float) $leave->leavenoday,
                'commutation'          => $this->decodeCommutation($leave->commu),
                'spentname'            => $leave->spentname ?? '',
                'status'               => $this->resolveStatus($leave),
                'approved_with_pay'    => (float) $leave->appday,
                'approved_without_pay' => (float) $leave->appwpay,
                'approved_others'      => (float) $leave->appother,
                'approved_others_text' => $leave->appdayname ?? '',
                'disapproved_reason'   => $leave->apprecname ?? '',
            ],
        ]);
    }

    public function approve(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval leave'), 403);

        $approver = $this->currentEmployee();

        abort_if((int) $leave->headapp !== (int) $approver->id, 403, 'You are not allowed to approve this leave.');
        abort_if($this->resolveStatus($leave) !== 'Pending', 422, 'Only pending leave applications can be approved.');

        $validated = $request->validate([
            'approved_with_pay'    => ['nullable', 'numeric', 'min:0'],
            'approved_without_pay' => ['nullable', 'numeric', 'min:0'],
            'approved_others'      => ['nullable', 'numeric', 'min:0'],
            'approved_others_text' => ['nullable', 'string', 'max:255'],
        ]);

        $approvedWithPay = (float) ($validated['approved_with_pay'] ?? 0);
        $approvedWithoutPay = (float) ($validated['approved_without_pay'] ?? 0);
        $approvedOthers = (float) ($validated['approved_others'] ?? 0);

        if (($approvedWithPay + $approvedWithoutPay + $approvedOthers) <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'At least one approved value must be greater than zero.',
            ], 422);
        }

        DB::transaction(function () use ($leave, $approver, $approvedWithPay, $approvedWithoutPay, $approvedOthers, $validated) {
            $leave->update([
                'headapp'    => $approver->id,
                'appday'     => $approvedWithPay,
                'appwpay'    => $approvedWithoutPay,
                'appother'   => $approvedOthers,
                'appdayname' => $validated['approved_others_text'] ?? '',
                'apprec'     => 1,
                'apprecname' => '',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Leave application approved successfully.',
        ]);
    }

    public function disapprove(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval leave'), 403);

        $approver = $this->currentEmployee();

        abort_if((int) $leave->headapp !== (int) $approver->id, 403, 'You are not allowed to disapprove this leave.');
        abort_if($this->resolveStatus($leave) !== 'Pending', 422, 'Only pending leave applications can be disapproved.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($leave, $approver, $validated) {
            $leave->update([
                'headapp'    => $approver->id,
                'appday'     => 0,
                'appwpay'    => 0,
                'appother'   => 0,
                'appdayname' => '',
                'apprec'     => 2,
                'apprecname' => $validated['reason'],
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Leave application disapproved successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::where('accname', $user->username)->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::where('accname', $user->uname)->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function resolveStatus(LeaveFile $leave): string
    {
        if ((int) $leave->apprec === 2) {
            return 'Disapproved';
        }

        if ((int) $leave->apprec === 1) {
            return 'Approved';
        }

        if (((float) $leave->appday + (float) $leave->appwpay + (float) $leave->appother) > 0) {
            return 'Approved';
        }

        return 'Pending';
    }

    private function formatInclusiveDate($from, $to): string
    {
        $fromDate = $from ? Carbon::parse($from)->format('Y-m-d') : '';
        $toDate = $to ? Carbon::parse($to)->format('Y-m-d') : '';

        return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim($employee->fname . ' ' . $employee->mname . ' ' . $employee->lname);
    }

    private function decodeCommutation($value): ?string
    {
        return match ((int) $value) {
            1       => 'Requested',
            2       => 'Not Requested',
            default => null,
        };
    }
}