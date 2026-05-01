<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeRetentionController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService
    ) {
        $this->middleware('permission:view employee retention');
    }

    public function index(): View
    {
        return view('pages.employee_page.retention.index');
    }

    public function summary(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $setting = $this->retentionService->activeSetting((int) $employee->id);

        $pendingRequests = EmployeeRetentionWithdrawalRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
            ->count();

        $totalWithdrawn = abs((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $employee->id)
            ->where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)
            ->sum('amount'));

        return response()->json([
            'status' => true,
            'data' => [
                'balance' => $this->retentionService->currentBalance((int) $employee->id),
                'deduction_amount' => (float) ($setting?->deduction_amount ?? 0),
                'deduction_status' => $setting?->status ?? 'inactive',
                'pending_requests' => $pendingRequests,
                'total_withdrawn' => round($totalWithdrawn, 2),
            ],
        ]);
    }

    public function transactions(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $rows = EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $employee->id)
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(fn (EmployeeRetentionTransaction $transaction) => [
                'created_at' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'transaction_type' => $transaction->transaction_type,
                'amount' => (float) $transaction->amount,
                'running_balance' => (float) $transaction->running_balance,
                'remarks' => $transaction->remarks,
            ]);

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function withdrawals(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $rows = EmployeeRetentionWithdrawalRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionWithdrawalRequest $request) => [
                'id' => (int) $request->id,
                'requested_amount' => (float) $request->requested_amount,
                'current_balance_at_request' => (float) $request->current_balance_at_request,
                'status' => $request->status,
                'request_reason' => $request->request_reason,
                'rejection_reason' => $request->rejection_reason,
                'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
                'approved_at' => optional($request->approved_at)->format('Y-m-d H:i:s'),
                'released_at' => optional($request->released_at)->format('Y-m-d H:i:s'),
            ]);

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function storeWithdrawal(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1'],
            'request_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $withdrawal = $this->retentionService->createWithdrawalRequest(
            employeeId: (int) $employee->id,
            amount: (float) $validated['requested_amount'],
            reason: $validated['request_reason'] ?? null,
            actorUserId: Auth::id()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request submitted successfully.',
            'data' => [
                'id' => (int) $withdrawal->id,
            ],
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()->where('accname', $accountName)->first();
            if ($employee) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
