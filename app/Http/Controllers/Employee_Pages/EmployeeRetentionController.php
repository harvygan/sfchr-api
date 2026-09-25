<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionBreakdownService;
use App\Services\RetentionStopService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeRetentionController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService
        ,private readonly RetentionBreakdownService $breakdownService
        ,private readonly RetentionStopService $stopService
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
        $pendingRequests = EmployeeRetentionWithdrawalRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
            ->count();

        $totalWithdrawn = abs((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $employee->id)
            ->where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)
            ->sum('amount'));

        $summary = $this->breakdownService->forEmployee((int) $employee->id)['summary'];
        return response()->json([
            'status' => true,
            'data' => [
                'balance' => $summary['available_balance'],
                'pending_requests' => $pendingRequests,
                'total_withdrawn' => round($totalWithdrawn, 2),
                'configured_15th_amount' => $summary['configured_15th_amount'],
                'configured_month_end_amount' => $summary['configured_month_end_amount'],
                'active_authorizations' => $summary['active_authorizations'],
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
                'payroll_month' => $transaction->payroll_month ? (int) $transaction->payroll_month : null,
                'payroll_year' => $transaction->payroll_year ? (int) $transaction->payroll_year : null,
                'payroll_period' => $transaction->payroll_period ? (int) $transaction->payroll_period : null,
                'payroll_period_label' => $this->payrollPeriodLabel($transaction),
                'remarks' => $transaction->remarks,
            ]);

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    private function payrollPeriodLabel(EmployeeRetentionTransaction $transaction): string
    {
        if (!$transaction->payroll_year || !$transaction->payroll_month || !$transaction->payroll_period) {
            return '';
        }

        $coverageType = (string) ($transaction->payroll_coverage_type ?: 'cutoff');
        $periodLabel = match ($coverageType) {
            'whole_month' => '15th & 30th of the Month',
            'weekly' => (new \App\ValueObjects\WeeklyPayrollPeriod((int) $transaction->payroll_year, (int) $transaction->payroll_month, max(1, (int) $transaction->payroll_period - 3)))->label(),
            default => (int) $transaction->payroll_period === 1 ? '15th Cut-off' : '30th Cut-off',
        };

        return sprintf(
            '%s %d / %s',
            date('F', mktime(0, 0, 0, (int) $transaction->payroll_month, 1)),
            (int) $transaction->payroll_year,
            $periodLabel
        );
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

    public function breakdown(): JsonResponse
    {
        $employee = $this->currentEmployee();
        return response()->json(['status' => true, 'data' => $this->breakdownService->forEmployee((int) $employee->id)]);
    }

    public function authorizations(): JsonResponse
    {
        $employee = $this->currentEmployee();
        return response()->json(['status' => true, 'data' => $this->breakdownService->forEmployee((int) $employee->id)['authorizations']]);
    }

    public function authorizationDetails(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $setting = \App\Models\EmployeeRetentionSetting::query()->where('employee_id', $employee->id)->whereKey($id)->firstOrFail();
        return response()->json(['status' => true, 'data' => $this->breakdownService->forSetting($setting)]);
    }

    public function requestAuthorizationDetails(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $request = EmployeeRetentionRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        return response()->json(['status' => true, 'data' => $this->breakdownService->forRequest($request)]);
    }

    public function requestStop(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'stop_reason' => ['required', 'string', 'max:2000'],
            'confirmed' => ['accepted'],
        ]);
        $stop = $this->stopService->create((int)$employee->id, $id, $validated['stop_reason'], Auth::id());
        return response()->json([
            'status' => true,
            'message' => 'Stop Retention Request submitted.',
            'data' => [
                'id' => (int) $stop->id,
                'reference_no' => $stop->reference_no,
                'status' => $stop->status,
            ],
        ], 201);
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
