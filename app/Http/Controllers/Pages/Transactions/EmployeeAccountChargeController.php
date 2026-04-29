<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAccountCharge;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeAccountChargeController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:transaction employee account charges view');
    }

    public function index(): View
    {
        return view('pages.transaction.employee_account_charges');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'source_type' => ['nullable', 'string', 'max:50'],
            'employee' => ['nullable', 'string', 'max:100'],
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));

        $rows = EmployeeAccountCharge::query()
            ->with(['employee', 'deduction'])
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['source_type']) && $validated['source_type'] !== 'all', function ($query) use ($validated) {
                $query->where('source_type', $validated['source_type']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->whereHas('employee', function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeAccountCharge $charge) => $this->payload($charge));

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->with(['employee', 'deduction', 'schedules', 'deductions', 'histories.actorUser'])
            ->find($id);

        if (!$charge) {
            return response()->json([
                'status' => false,
                'message' => 'Employee account charge not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->payload($charge, true),
        ]);
    }

    public function history(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->with('histories.actorUser')
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->histories->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    public function schedules(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()->with('schedules')->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->schedules->map(fn ($schedule) => [
                'period' => sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period),
                'scheduled_amount' => (float) $schedule->scheduled_amount,
                'deducted_amount' => (float) $schedule->deducted_amount,
                'remaining_after' => (float) $schedule->remaining_after,
                'status' => $schedule->status,
                'due_date' => optional($schedule->due_date)->format('Y-m-d'),
            ])->values(),
        ]);
    }

    public function deductions(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()->with('deductions')->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->deductions->map(fn ($deduction) => [
                'period' => sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
                'amount' => (float) $deduction->amount,
                'status' => $deduction->status,
                'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
                'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    private function payload(EmployeeAccountCharge $charge, bool $withDetails = false): array
    {
        $employee = $charge->employee;

        $payload = [
            'id' => (int) $charge->id,
            'employee_id' => (int) $charge->employee_id,
            'employee_code' => $employee?->ecode ?? '',
            'employee_name' => $employee?->full_name ?? '',
            'source_type' => $charge->source_type,
            'source_id' => (int) ($charge->source_id ?? 0),
            'deduction_name' => $charge->deduction?->name ?? '',
            'approved_amount' => (float) $charge->approved_amount,
            'paid_amount' => (float) $charge->paid_amount,
            'remaining_balance' => (float) $charge->remaining_balance,
            'deduction_per_payroll' => (float) $charge->deduction_per_payroll,
            'retention_amount' => (float) $charge->retention_amount,
            'status' => $charge->status,
            'start_period' => $charge->start_year ? sprintf('%04d-%02d / %d', (int) $charge->start_year, (int) $charge->start_month, (int) $charge->start_pay_period) : '',
            'end_period' => $charge->end_year ? sprintf('%04d-%02d / %d', (int) $charge->end_year, (int) $charge->end_month, (int) $charge->end_pay_period) : '',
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
            'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i:s'),
        ])->values();

        $payload['histories'] = $charge->histories->map(fn ($history) => [
            'action' => $history->action,
            'description' => $history->description,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
        ])->values();

        return $payload;
    }
}
