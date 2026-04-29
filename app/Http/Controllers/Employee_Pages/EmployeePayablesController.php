<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeModel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class EmployeePayablesController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view employee payables');
    }

    public function index(): View
    {
        return view('pages.employee_page.payables.index');
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charges = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions'])
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->get();

        $rows = $charges->map(fn (EmployeeAccountCharge $charge) => $this->chargePayload($charge));

        return response()->json([
            'status' => true,
            'summary' => [
                'total_loan_amount' => 0,
                'total_cash_advance_amount' => round((float) $charges->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)->sum('approved_amount'), 2),
                'total_payable_amount' => round((float) $charges->sum('approved_amount'), 2),
                'total_paid' => round((float) $charges->sum('paid_amount'), 2),
                'remaining_balance' => round((float) $charges->sum('remaining_balance'), 2),
                'retention_amount' => round((float) $charges->sum('retention_amount'), 2),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $charge = EmployeeAccountCharge::query()
            ->with(['deduction', 'schedules', 'deductions', 'histories.actorUser'])
            ->where('employee_id', $employee->id)
            ->whereKey($id)
            ->first();

        if (!$charge) {
            return response()->json([
                'status' => false,
                'message' => 'Payable record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->chargePayload($charge, true),
        ]);
    }

    private function chargePayload(EmployeeAccountCharge $charge, bool $withDetails = false): array
    {
        $nextSchedule = $charge->schedules
            ->whereIn('status', ['pending', 'partial'])
            ->sortBy(fn ($schedule) => sprintf('%04d%02d%d', $schedule->payroll_year, $schedule->payroll_month, $schedule->payroll_period))
            ->first();

        $payload = [
            'id' => (int) $charge->id,
            'source_type' => $charge->source_type,
            'deduction_name' => $charge->deduction?->name ?? '',
            'approved_amount' => (float) $charge->approved_amount,
            'paid_amount' => (float) $charge->paid_amount,
            'remaining_balance' => (float) $charge->remaining_balance,
            'deduction_per_payroll' => (float) $charge->deduction_per_payroll,
            'retention_amount' => (float) $charge->retention_amount,
            'status' => $charge->status,
            'next_deduction_period' => $nextSchedule
                ? sprintf('%04d-%02d / %d', (int) $nextSchedule->payroll_year, (int) $nextSchedule->payroll_month, (int) $nextSchedule->payroll_period)
                : '',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $charge->schedules->map(fn ($schedule) => [
            'period' => sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period),
            'scheduled_amount' => (float) $schedule->scheduled_amount,
            'deducted_amount' => (float) $schedule->deducted_amount,
            'remaining_after' => (float) $schedule->remaining_after,
            'status' => $schedule->status,
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values();

        $payload['deductions'] = $charge->deductions->map(fn ($deduction) => [
            'period' => sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'amount' => (float) $deduction->amount,
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
        ])->values();

        $payload['histories'] = $charge->histories->map(fn ($history) => [
            'action' => $history->action,
            'description' => $history->description,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
        ])->values();

        return $payload;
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
