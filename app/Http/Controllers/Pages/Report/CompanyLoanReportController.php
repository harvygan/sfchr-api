<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Services\CompanyLoanPrintService;
use App\Support\OrganizationFilterOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompanyLoanReportController extends Controller
{
    public function __construct(private readonly CompanyLoanPrintService $printService)
    {
        $this->middleware('permission:report company loans view')->only(['index', 'list']);
        $this->middleware('permission:company loans print')->only(['print']);
        $this->middleware('permission:company loans print settings manage')->only(['printSettings', 'savePrintSettings']);
    }

    public function index(): View
    {
        return view('pages.report.company_loans', OrganizationFilterOptions::viewData());
    }

    public function list(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:all,pending_department,pending_hr,approved,rejected'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $rows = OrganizationFilterOptions::applyToEmployeeRelation(
            CompanyLoanRequest::query()->with(['employee', 'departmentApprover']),
            $filters,
        )
            ->when(filled($filters['date_from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']))
            ->when(($filters['status'] ?? 'all') !== 'all', function ($query) use ($filters): void {
                match ($filters['status']) {
                    'pending_department' => $query->where('status', 'pending')->where(function ($pending): void {
                        $pending->whereNull('department_approval_status')->orWhere('department_approval_status', 'pending');
                    }),
                    'pending_hr' => $query->where('status', 'pending')->where('department_approval_status', 'approved'),
                    'approved', 'rejected' => $query->where('status', $filters['status']),
                };
            })
            ->latest('id')
            ->get()
            ->map(function (CompanyLoanRequest $loan): array {
                $workflowStatus = match (true) {
                    $loan->status === 'approved' => 'approved',
                    $loan->status === 'rejected' => 'rejected',
                    $loan->department_approval_status === 'approved' => 'pending_hr',
                    default => 'pending_department',
                };

                return [
                    'id' => (int) $loan->id,
                    'employee' => trim(($loan->employee?->ecode ? $loan->employee->ecode.' ' : '').($loan->employee?->full_name ?? '')),
                    'requested_amount' => (float) $loan->requested_amount,
                    'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
                    'department_approver' => $loan->departmentApprover?->full_name ?? '',
                    'department_status' => $loan->department_approval_status ?: 'pending',
                    'workflow_status' => $workflowStatus,
                    'requested_at' => optional($loan->created_at)->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function print(int $id): View
    {
        return view('pages.print.company_loan_request_print', $this->printService->buildPrintablePayload(
            CompanyLoanRequest::query()->findOrFail($id)
        ));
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
            'message' => 'Company Loan print settings saved successfully.',
            'settings' => $this->printService->saveSettings($validated, Auth::id()),
        ]);
    }
}
