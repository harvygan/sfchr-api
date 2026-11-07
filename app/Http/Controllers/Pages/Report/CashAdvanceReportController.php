<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\CashAdvancePrintService;
use App\Support\OrganizationFilterOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CashAdvanceReportController extends Controller
{
    public function __construct(
        private readonly CashAdvancePrintService $printService,
        private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService
    ) {
        $this->middleware('permission:report cash advance view')->only(['index', 'list']);
        $this->middleware('permission:cash advance print')->only(['print']);
        $this->middleware('permission:cash advance print settings manage')->only(['printSettings', 'savePrintSettings']);
    }

    public function index(): View
    {
        return view('pages.report.cash_advance', OrganizationFilterOptions::viewData());
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $relations = ['employee', 'operationsManager', 'employeeAccountCharge.schedules'];
        if (Schema::hasTable('cash_advance_period_selections')) {
            $relations[] = 'employeeAccountCharge.cashAdvancePeriodSelections';
        }

        $rows = OrganizationFilterOptions::applyToEmployeeRelation(
            CashAdvance::query()->with($relations),
            $validated,
        )
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('status', $validated['status']))
            ->when(filled($validated['date_from'] ?? null), fn ($query) => $query->whereDate('requested_at', '>=', $validated['date_from']))
            ->when(filled($validated['date_to'] ?? null), fn ($query) => $query->whereDate('requested_at', '<=', $validated['date_to']))
            ->orderByDesc('id')
            ->get()
            ->map(function (CashAdvance $cashAdvance): array {
                $charge = $cashAdvance->employeeAccountCharge;
                $projectedSchedules = $charge
                    ? $this->additionalDeductionService->projectedScheduleRows($charge)
                    : collect();

                return [
                'id' => (int) $cashAdvance->id,
                'employee' => trim(($cashAdvance->employee?->ecode ? $cashAdvance->employee->ecode . ' ' : '') . ($cashAdvance->employee?->full_name ?? '')),
                'requested_amount' => (float) $cashAdvance->requested_amount,
                'approved_amount' => (float) ($cashAdvance->approved_amount ?? 0),
                'charge_id' => (int) ($cashAdvance->employeeAccountCharge?->id ?? 0),
                'remaining_balance' => (float) ($cashAdvance->employeeAccountCharge?->remaining_balance ?? 0),
                'base_deduction' => (float) ($cashAdvance->employeeAccountCharge?->deduction_per_payroll ?? 0),
                'additional_recurring_deduction' => (float) ($cashAdvance->employeeAccountCharge?->additional_recurring_deduction ?? 0),
                'effective_recurring_deduction' => round((float) ($cashAdvance->employeeAccountCharge?->deduction_per_payroll ?? 0) + (float) ($cashAdvance->employeeAccountCharge?->additional_recurring_deduction ?? 0), 2),
                'purpose' => $cashAdvance->purpose_name_snapshot ?: $cashAdvance->purpose,
                'purpose_specify' => $cashAdvance->purpose_specify,
                'filing_gate_status' => $cashAdvance->filing_gate_status ?: CashAdvance::FILING_GATE_ACTIONABLE,
                'coverage_type' => $cashAdvance->employeeAccountCharge?->cash_advance_coverage_type,
                'coverage_label' => $cashAdvance->employeeAccountCharge?->cashAdvanceCoverageLabel() ?? 'Legacy',
                'payable_term_months' => $cashAdvance->payable_term_months ? (int) $cashAdvance->payable_term_months : null,
                'selected_periods' => Schema::hasTable('cash_advance_period_selections')
                    ? ($cashAdvance->employeeAccountCharge?->cashAdvancePeriodSelections?->pluck('payroll_period')->map(fn ($period) => (int) $period)->values()->all() ?? [])
                    : [],
                'start_deduction_date' => optional($cashAdvance->employeeAccountCharge?->start_deduction_date)->format('Y-m-d'),
                'start_cutoff_label' => $cashAdvance->employeeAccountCharge?->startCutoffLabel() ?? '',
                'end_cutoff_label' => $cashAdvance->employeeAccountCharge?->endCutoffLabel() ?? '',
                'deduction_interval_days' => (int) ($cashAdvance->employeeAccountCharge?->deduction_interval_days ?? 0),
                'deduction_frequency' => $cashAdvance->employeeAccountCharge?->resolvedDeductionFrequency(),
                'deduction_frequency_label' => $cashAdvance->employeeAccountCharge?->deductionFrequencyLabel() ?? 'Legacy',
                'projected_remaining_payment_count' => $projectedSchedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->count(),
                'projected_completion_date' => $charge ? $this->additionalDeductionService->projectedCompletionLabel($charge) : '',
                'operations_manager' => $cashAdvance->operationsManager?->full_name ?? '',
                'operations_manager_status' => $cashAdvance->operations_manager_status,
                'status' => $cashAdvance->status,
                'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function print(int $id): View
    {
        return view('pages.print.cash_advance_request_print', $this->printService->buildPrintablePayload(CashAdvance::query()->findOrFail($id)));
    }

    public function printSettings(): JsonResponse
    {
        return response()->json(['status' => true, 'settings' => $this->printService->settings()]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'footer_notes' => ['nullable', 'string', 'max:4000'],
            'verified_by_label' => ['nullable', 'string', 'max:255'],
            'verified_by_signature_label' => ['nullable', 'string', 'max:255'],
            'approved_by_label' => ['nullable', 'string', 'max:255'],
            'approved_by_signature_label' => ['nullable', 'string', 'max:255'],
            'noted_by_name' => ['nullable', 'string', 'max:255'],
            'noted_by_label' => ['nullable', 'string', 'max:255'],
            'noted_by_signature_label' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Cash Advance print settings saved successfully.',
            'settings' => $this->printService->saveSettings($validated, Auth::id()),
        ]);
    }
}
