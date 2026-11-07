<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Services\RetentionPrintService;
use App\Services\RetentionBreakdownService;
use App\Services\Report\DynamicReportWorkbookService;
use App\Services\Report\ReportExportSettingsService;
use App\Services\Report\RetentionPayrollSummaryReportDataService;
use App\Services\Report\RetentionAuthorizationReportDataService;
use App\Services\Report\RetentionReportWorkbookService;
use App\Services\Report\RetentionReportLayoutSpec;
use App\Support\OrganizationFilterOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Barryvdh\DomPDF\Facade\Pdf;

class RetentionReportController extends Controller
{
    public function __construct(
        private readonly RetentionPrintService $printService,
        private readonly RetentionBreakdownService $breakdownService,
        private readonly RetentionPayrollSummaryReportDataService $summaryData,
        private readonly DynamicReportWorkbookService $reportWorkbook,
        private readonly RetentionAuthorizationReportDataService $authorizationData,
        private readonly RetentionReportWorkbookService $retentionWorkbook,
        private readonly ReportExportSettingsService $reportSettings
    ) {
        $this->middleware('permission:report retention view')->only([
            'index',
            'list',
            'show',
            'transactions',
        ]);

        $this->middleware('permission:report retention print')->only([
            'print',
        ]);

        $this->middleware('permission:report retention print settings manage')->only([
            'printSettings',
            'savePrintSettings',
        ]);
    }

    public function index(): View
    {
        return view('pages.report.retention', OrganizationFilterOptions::viewData());
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));
        $status = $validated['status'] ?? 'all';

        $transactionSummary = DB::table('employee_retention_transactions')
            ->select(
                'employee_id',
                DB::raw('COALESCE(SUM(amount), 0) as current_balance'),
                DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'payroll_deduction' THEN amount ELSE 0 END), 0) as total_saved"),
                DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawn")
            )
            ->groupBy('employee_id');

        $rows = EmployeeRetentionRequest::query()
            ->from('employee_retention_requests as rr')
            ->leftJoin('employee as e', 'e.id', '=', 'rr.employee_id')
            ->leftJoin('employee_retention_settings as rs', 'rs.id', '=', 'rr.approved_setting_id')
            ->leftJoin('muser as u', 'u.id', '=', 'rr.requested_by_user_id')
            ->leftJoinSub($transactionSummary, 'rt', function ($join) {
                $join->on('rt.employee_id', '=', 'rr.employee_id');
            })
            ->when($status !== 'all', function ($query) use ($status) {
                if ($status === EmployeeRetentionSetting::STATUS_STOPPED) {
                    $query->where('rs.status', EmployeeRetentionSetting::STATUS_STOPPED);
                    return;
                }

                $query->where('rr.status', $status);
            })
            ->when(filled($validated['branch_id'] ?? null), fn ($query) => $query->where('e.branch', (int) $validated['branch_id']))
            ->when(filled($validated['department_id'] ?? null), fn ($query) => $query->where('e.dept', (int) $validated['department_id']))
            ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('rr.created_at', '>=', $validated['date_from']);
            })
            ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('rr.created_at', '<=', $validated['date_to']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('rr.reference_no', 'like', "%{$keyword}%")
                        ->orWhere('rr.employee_name_snapshot', 'like', "%{$keyword}%")
                        ->orWhere('rr.employee_code_snapshot', 'like', "%{$keyword}%")
                        ->orWhere('e.ecode', 'like', "%{$keyword}%")
                        ->orWhere('e.fname', 'like', "%{$keyword}%")
                        ->orWhere('e.mname', 'like', "%{$keyword}%")
                        ->orWhere('e.lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('rr.id')
            ->get([
                'rr.id',
                'rr.reference_no',
                'rr.employee_id',
                'rr.deduction_amount',
                'rr.deduction_percentage',
                'rr.deduction_method',
                'rr.total_amount',
                'rr.status',
                'rr.created_at',
                'rr.employee_approved_at',
                'rr.employee_name_snapshot',
                'rr.employee_code_snapshot',
                'rs.status as retention_setting_status',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                'u.fullname as created_by_fullname',
                'u.username as created_by_username',
                DB::raw('COALESCE(rt.current_balance, 0) as current_balance'),
                DB::raw('COALESCE(rt.total_saved, 0) as total_saved'),
                DB::raw('COALESCE(rt.total_withdrawn, 0) as total_withdrawn'),
            ])
            ->map(function ($row) {
                $status = $row->retention_setting_status === EmployeeRetentionSetting::STATUS_STOPPED
                    ? EmployeeRetentionSetting::STATUS_STOPPED
                    : $row->status;

                return [
                    'id' => (int) $row->id,
                    'reference_no' => $row->reference_no,
                    'employee_id' => (int) $row->employee_id,
                    'employee_code' => $row->employee_code_snapshot ?: ($row->ecode ?? ''),
                    'employee_name' => $row->employee_name_snapshot ?: $this->employeeName($row->fname, $row->mname, $row->lname),
                    'deduction_amount' => (float) $row->deduction_amount,
                    'deduction_percentage' => $row->deduction_percentage !== null ? (float) $row->deduction_percentage : null,
                    'deduction_method' => $row->deduction_method,
                    'deduction_display' => $this->deductionDisplay($row->deduction_method, $row->deduction_percentage, $row->deduction_amount),
                    'total_amount' => $row->total_amount !== null ? (float) $row->total_amount : null,
                    'status' => $status,
                    'created_at' => $this->dateTimeText($row->created_at),
                    'approval_date' => $this->dateTimeText($row->employee_approved_at),
                    'created_by' => $row->created_by_fullname ?: ($row->created_by_username ?? ''),
                    'current_balance' => (float) $row->current_balance,
                    'total_saved' => (float) $row->total_saved,
                    'total_withdrawn' => abs((float) $row->total_withdrawn),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'summary' => [
                'pending' => $rows->where('status', EmployeeRetentionRequest::STATUS_PENDING)->count(),
                'approved' => $rows->where('status', EmployeeRetentionRequest::STATUS_APPROVED)->count(),
                'rejected' => $rows->where('status', EmployeeRetentionRequest::STATUS_REJECTED)->count(),
                'cancelled' => $rows->where('status', EmployeeRetentionRequest::STATUS_CANCELLED)->count(),
                'completed' => $rows->where('status', EmployeeRetentionRequest::STATUS_COMPLETED)->count(),
                'stopped' => $rows->where('status', EmployeeRetentionSetting::STATUS_STOPPED)->count(),
                'total_balance' => round((float) $rows->sum('current_balance'), 2),
                'total_saved' => round((float) $rows->sum('total_saved'), 2),
                'total_withdrawn' => round((float) $rows->sum('total_withdrawn'), 2),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $request = EmployeeRetentionRequest::query()
            ->with(['requestedBy', 'employeeApprovalUser', 'cancelledBy', 'approvedSetting', 'histories.actorUser'])
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $this->requestPayload($request),
        ]);
    }

    public function breakdown(int $id): JsonResponse
    {
        $request = EmployeeRetentionRequest::query()->with(['approvedSetting'])->findOrFail($id);
        return response()->json(['status' => true, 'data' => $this->breakdownService->forRequest($request)]);
    }

    public function print(int $id): View
    {
        $request = EmployeeRetentionRequest::query()
            ->with(['employee.department', 'employee.position', 'requestedBy', 'employeeApprovalUser', 'approvedSetting'])
            ->findOrFail($id);

        return view('pages.report.retention_atd_print', $this->printService->buildPrintablePayload($request));
    }

    public function printSettings(): JsonResponse
    {
        $settings = $this->printService->settings();

        return response()->json([
            'status' => true,
            'data' => $settings,
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'default_noted_by' => ['nullable', 'string', 'max:255'],
            'employee_signature_label' => ['nullable', 'string', 'max:255'],
            'noted_by_signature_label' => ['nullable', 'string', 'max:255'],
            'atd_employee_label' => ['nullable', 'string', 'max:255'],
            'atd_employee_signature_label' => ['nullable', 'string', 'max:255'],
            'atd_noted_by_label' => ['nullable', 'string', 'max:255'],
            'atd_noted_by_signature_label' => ['nullable', 'string', 'max:255'],
            'rrf_employee_label' => ['nullable', 'string', 'max:255'],
            'rrf_employee_signature_label' => ['nullable', 'string', 'max:255'],
            'rrf_approved_by_label' => ['nullable', 'string', 'max:255'],
            'rrf_approved_by_signature_label' => ['nullable', 'string', 'max:255'],
            'rrf_noted_by_label' => ['nullable', 'string', 'max:255'],
            'rrf_noted_by_name' => ['nullable', 'string', 'max:255'],
            'rrf_noted_by_signature_label' => ['nullable', 'string', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'show_signature_lines' => ['nullable', 'boolean'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = $this->printService->saveSettings($validated, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention print settings saved successfully.',
            'data' => $settings,
        ]);
    }

    public function transactions(int $employeeId): JsonResponse
    {
        $rows = EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->orderByDesc('id')
            ->limit(200)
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

    public function payrollSummary(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->summaryPayload($request)]);
    }

    public function payrollSummaryExcel(Request $request)
    {
        $payload = $this->summaryPayload($request);
        $headers = ['EMPLOYEE NO.', 'NAME', 'TYPE OF RETENTION', 'RETENTION AMOUNT'];
        $rows = array_map(static fn (array $r) => [$r['employee_no'], $r['employee_name'], $r['retention_type'], $r['amount']], $payload['rows']);
        $settings = $this->reportSettings->resolve(ReportExportSettingsService::RETENTION_SUMMARY, $request->integer('branch_id') ?: null);
        $settings['prepared_label'] ??= 'Prepared by:';
        $file = $this->retentionWorkbook->create($payload['coverage_title'], $headers, $rows, $settings, $payload['total']);
        return response()->download($file, 'retention_payroll_deduction_summary.xlsx')->deleteFileAfterSend(true);
    }

    public function payrollSummaryPdf(Request $request)
    {
        $payload = $this->summaryPayload($request);
        $settings = $this->reportSettings->resolve(ReportExportSettingsService::RETENTION_SUMMARY, $request->integer('branch_id') ?: null);
        $settings['report_title'] = $payload['coverage_title'];
        return Pdf::loadView('pages.report.exports.retention_summary', [
            ...$payload,
            'headers' => ['EMPLOYEE NO.', 'NAME', 'TYPE OF RETENTION', 'RETENTION AMOUNT'],
            'settings' => $settings,
            'layout' => RetentionReportLayoutSpec::asArray(),
        ])->setPaper('letter', 'portrait')->download('retention_payroll_deduction_summary.pdf');
    }

    public function authorizationExcel(Request $request)
    {
        $payload = $this->authorizationData->build($this->authorizationFilters($request));
        $headers = ['Reference No.', 'Employee No.', 'Employee Name', 'Department', 'Retention Type', 'Source', 'Frequency', 'Deduction Amount', 'Authorized Total', 'Status', 'Approval Date'];
        $rows = array_map(static fn (array $r) => [$r['reference_no'], $r['employee_code'], $r['employee_name'], $r['department'], $r['retention_type'], $r['source'], $r['frequency'], $r['deduction_display'], $r['total_amount'], $r['status'], $r['approval_date']], $payload['rows']);
        $file = $this->retentionWorkbook->create('Retention Authorization Report', $headers, $rows, $this->reportSettings->resolve(ReportExportSettingsService::RETENTION_SUMMARY), $payload['total_deduction']);
        return response()->download($file, 'retention_authorization_report.xlsx')->deleteFileAfterSend(true);
    }

    public function authorizationPdf(Request $request)
    {
        $payload = $this->authorizationData->build($this->authorizationFilters($request));
        $settings = $this->reportSettings->resolve(ReportExportSettingsService::RETENTION_SUMMARY);
        return Pdf::loadView('pages.report.exports.retention_authorization', compact('payload', 'settings'))->setPaper('letter', 'landscape')->download('retention_authorization_report.pdf');
    }

    private function summaryPayload(Request $request): array
    {
        $scheduleType = $request->input('schedule_type', 'regular');
        $periodOptions = $scheduleType === 'weekly' ? range(1, 5) : [1, 2, 3];
        $filters = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'schedule_type' => ['nullable', Rule::in(['regular', 'weekly'])],
            'period_id' => ['nullable', 'integer', Rule::in($periodOptions)],
            'run_key' => ['nullable', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);
        $filters['schedule_type'] = $filters['schedule_type'] ?? 'regular';
        return $this->summaryData->build($filters);
    }

    private function authorizationFilters(Request $request): array
    {
        return $request->validate([
            'employee' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            ...OrganizationFilterOptions::rules(),
        ]);
    }

    private function employeeName(?string $firstName, ?string $middleName, ?string $lastName): string
    {
        return trim(collect([$firstName, $middleName, $lastName])->filter()->implode(' '));
    }

    private function dateTimeText($value): string
    {
        if (!$value) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function deductionDisplay(mixed $method, mixed $percentage, mixed $amount): string
    {
        if ((string) $method === EmployeeRetentionRequest::TYPE_PERCENTAGE) {
            $rate = rtrim(rtrim(number_format((float) $percentage, 4, '.', ''), '0'), '.');

            return $rate . '% of Gross Income';
        }

        return number_format((float) $amount, 2);
    }

    private function requestPayload(EmployeeRetentionRequest $request): array
    {
        return [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'employee_name' => $request->employee_name_snapshot,
            'employee_code' => $request->employee_code_snapshot,
            'deduction_amount' => (float) $request->deduction_amount,
            'deduction_percentage' => $request->deduction_percentage !== null ? (float) $request->deduction_percentage : null,
            'deduction_method' => $request->deduction_method,
            'deduction_display' => $this->deductionDisplay($request->deduction_method, $request->deduction_percentage, $request->deduction_amount),
            'total_amount' => $request->total_amount !== null ? (float) $request->total_amount : null,
            'status' => $request->approvedSetting?->status === EmployeeRetentionSetting::STATUS_STOPPED
                ? EmployeeRetentionSetting::STATUS_STOPPED
                : $request->status,
            'purpose' => $request->purpose,
            'payment_schedule' => $request->payment_schedule,
            'start_month' => $request->start_month,
            'start_year' => $request->start_year,
            'start_pay_period' => $request->start_pay_period,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'approval_date' => optional($request->employee_approved_at)->format('Y-m-d H:i:s'),
            'created_by' => trim((string) ($request->requestedBy?->fullname ?? $request->requestedBy?->username ?? '')),
            'approved_by' => trim((string) ($request->employeeApprovalUser?->fullname ?? $request->employeeApprovalUser?->username ?? '')),
            'approval_ip' => $request->employee_approval_ip,
            'approval_statement' => $request->employee_approval_statement,
            'rejected_at' => optional($request->employee_rejected_at)->format('Y-m-d H:i:s'),
            'rejection_reason' => $request->employee_rejection_reason,
            'cancelled_at' => optional($request->cancelled_at)->format('Y-m-d H:i:s'),
            'cancelled_by' => trim((string) ($request->cancelledBy?->fullname ?? $request->cancelledBy?->username ?? '')),
            'cancelled_reason' => $request->cancelled_reason,
            'completed_at' => optional($request->completed_at)->format('Y-m-d H:i:s'),
            'payroll_setting' => $request->approvedSetting ? [
                'id' => (int) $request->approvedSetting->id,
                'status' => $request->approvedSetting->status,
                'deduction_amount' => (float) $request->approvedSetting->deduction_amount,
                'started_at' => optional($request->approvedSetting->started_at)->format('Y-m-d H:i:s'),
            ] : null,
            'snapshots' => [
                'company_name' => $request->company_name_snapshot,
                'company_address' => $request->company_address_snapshot,
                'company_contact' => $request->company_contact_snapshot,
                'company_email' => $request->company_email_snapshot,
                'department' => $request->department_snapshot,
                'position' => $request->position_snapshot,
                'date_hired' => optional($request->date_hired_snapshot)->format('Y-m-d'),
                'noted_by' => $request->noted_by_snapshot,
                'operations_manager' => $request->operations_manager_snapshot,
            ],
            'histories' => $request->histories->map(fn (EmployeeRetentionRequestHistory $history) => [
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
                'action' => $history->action,
                'description' => $history->description,
                'actor' => trim((string) ($history->actorUser?->fullname ?? $history->actorUser?->username ?? '')),
                'ip_address' => $history->ip_address,
            ])->values(),
        ];
    }
}
