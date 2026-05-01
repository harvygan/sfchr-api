<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RetentionWithdrawalController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService
    ) {
        $this->middleware('permission:transaction retention withdrawals')->only(['index', 'list', 'show', 'employees', 'saveSetting']);
        $this->middleware('permission:transaction retention withdrawals approve')->only(['approve']);
        $this->middleware('permission:transaction retention withdrawals reject')->only(['reject']);
        $this->middleware('permission:transaction retention withdrawals release')->only(['release']);
    }

    public function index(): View
    {
        return view('pages.transaction.retention_withdrawals');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'employee' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));

        $query = EmployeeRetentionWithdrawalRequest::query()
            ->with('employee:id,ecode,fname,mname,lname')
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            })
            ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->whereHas('employee', function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('id');

        $rows = $query->get()->map(fn (EmployeeRetentionWithdrawalRequest $request) => $this->payload($request));

        return response()->json([
            'status' => true,
            'summary' => [
                'pending' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)->count(),
                'approved' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_APPROVED)->count(),
                'released' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_RELEASED)->count(),
                'withdrawn' => abs((float) EmployeeRetentionTransaction::where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)->sum('amount')),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()
            ->with(['employee.branchDetail', 'employee.department', 'transactions', 'approver', 'releaser'])
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $this->payload($request, true),
        ]);
    }

    public function approve(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);
        $this->retentionService->approveWithdrawalRequest($request, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request approved successfully.',
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $withdrawal = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->retentionService->rejectWithdrawalRequest($withdrawal, $validated['rejection_reason'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request rejected successfully.',
        ]);
    }

    public function release(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);
        $this->retentionService->releaseWithdrawalRequest($request, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request marked as released successfully.',
        ]);
    }

    public function saveSetting(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'deduction_amount' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);
        $setting = $this->retentionService->saveSetting(
            employee: $employee,
            deductionAmount: (float) $validated['deduction_amount'],
            status: $validated['status'],
            actorUserId: Auth::id()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention setting saved successfully.',
            'data' => [
                'id' => (int) $setting->id,
            ],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));

        $rows = EmployeeModel::query()
            ->with('retentionSetting')
            ->select('id', 'ecode', 'fname', 'mname', 'lname')
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where('ecode', 'like', "%{$keyword}%")
                    ->orWhere('fname', 'like', "%{$keyword}%")
                    ->orWhere('mname', 'like', "%{$keyword}%")
                    ->orWhere('lname', 'like', "%{$keyword}%");
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'text' => trim(($employee->ecode ? $employee->ecode . ' - ' : '') . $employee->full_name),
                'deduction_amount' => (float) ($employee->retentionSetting?->deduction_amount ?? 0),
                'status' => $employee->retentionSetting?->status ?? EmployeeRetentionSetting::STATUS_INACTIVE,
            ]);

        return response()->json(['results' => $rows]);
    }

    private function payload(EmployeeRetentionWithdrawalRequest $request, bool $withDetails = false): array
    {
        $employee = $request->employee;

        $payload = [
            'id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'employee_code' => $employee?->ecode ?? '',
            'employee_name' => $employee?->full_name ?? '',
            'requested_amount' => (float) $request->requested_amount,
            'current_balance_at_request' => (float) $request->current_balance_at_request,
            'current_balance' => $this->retentionService->currentBalance((int) $request->employee_id),
            'status' => $request->status,
            'request_reason' => $request->request_reason,
            'rejection_reason' => $request->rejection_reason,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'approved_at' => optional($request->approved_at)->format('Y-m-d H:i:s'),
            'released_at' => optional($request->released_at)->format('Y-m-d H:i:s'),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['department'] = $employee?->department?->name ?? '';
        $payload['branch'] = $employee?->branchDetail?->name ?? '';
        $payload['approved_by'] = $request->approver?->fullname ?? $request->approver?->username ?? '';
        $payload['released_by'] = $request->releaser?->fullname ?? $request->releaser?->username ?? '';
        $payload['transactions'] = EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $request->employee_id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeRetentionTransaction $transaction) => [
                'created_at' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'transaction_type' => $transaction->transaction_type,
                'amount' => (float) $transaction->amount,
                'running_balance' => (float) $transaction->running_balance,
                'remarks' => $transaction->remarks,
            ]);

        return $payload;
    }
}
