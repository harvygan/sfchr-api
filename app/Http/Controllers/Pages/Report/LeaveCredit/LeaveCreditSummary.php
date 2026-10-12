<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Report\LeaveCreditReportDataService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LeaveCreditSummary extends Controller
{
    private const MODULE_KEY = 'leave_credit_summary';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveCreditReportDataService $creditReportData
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report leave credit summary'), 403);

        $branches = ComBranch::orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::orderBy('name')->get(['id', 'name']);

        $this->logActivity(
            'view',
            'Viewed leave credit summary report page for reviewing employee leave credit balances by branch, department, and year.'
        );

        return view('pages.report.LeaveCredit.summary', compact('branches', 'departments'));
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'year' => ['nullable', 'integer', 'digits:4'],
        ]);
    }

    private function rows(Request $request): Collection
    {
        $validated = $this->validateFilters($request);
        $year = (int) ($validated['year'] ?? now()->year);
        $asOf = $this->creditReportData->asOfForYear($year);

        if ($asOf === null) {
            throw ValidationException::withMessages([
                'year' => 'Future leave-credit years are not available for balance reporting.',
            ]);
        }

        $employees = EmployeeModel::query()
            ->with([
                'branchDetail:id,name',
                'department:id,name',
            ])
            ->where('emrem', 1)
            ->when(! empty($validated['branch_id']), fn ($query) => $query->where('branch', $validated['branch_id']))
            ->when(! empty($validated['department_id']), fn ($query) => $query->where('dept', $validated['department_id']))
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get([
                'id', 'dtrid', 'ecode', 'lname', 'fname', 'mname', 'branch', 'dept',
            ]);

        return collect($this->creditReportData->rows($employees, $year, $asOf))
            ->values()
            ->map(fn (array $row): array => $this->summaryRow($row));
    }

    /** @param array<string, mixed> $row */
    private function summaryRow(array $row): array
    {
        $configured = (bool) ($row['configured'] ?? false);

        return [
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'status' => $row['status'],
            'source_label' => $row['source_label'],
            'source_display' => $row['source_display'],
            'policy_name_snapshot' => $row['policy_name_snapshot'],
            'policy_id' => $row['policy_id'],
            'policy_revision_id' => $row['policy_revision_id'],
            'authority_state' => $row['authority_state'],
            'authority_revision' => $row['authority_revision'],
            'authority_revision_id' => $row['authority_revision_id'],
            'entitlement' => $configured ? $row['entitlement'] : null,
            'consumed' => $configured ? $row['consumed'] : null,
            'funded' => $configured ? $row['funded'] : null,
            'unfunded' => $configured ? $row['unfunded'] : null,
            'reserved' => $configured ? $row['reserved'] : null,
            'available' => $configured ? $row['available'] : null,
            'as_of_date' => $row['as_of_date'],
            'effectivity_month' => $row['effectivity_month'],
            'effectivity_basis' => $row['effectivity_basis'],
            'accrual_method' => $row['accrual_method'],
            'domain_version' => $row['domain_version'],
            'is_sil_aware' => $row['is_sil_aware'],
            'opening_vl' => $configured ? $row['opening_vl'] : null,
            'opening_sl' => $configured ? $row['opening_sl'] : null,
            'opening_sil' => $configured ? $row['opening_sil'] : null,
            'accrued_vl' => $configured ? $row['accrued_vl'] : null,
            'accrued_sl' => $configured ? $row['accrued_sl'] : null,
            'accrued_sil' => $configured ? $row['accrued_sil'] : null,
            'adjustment_vl' => $configured ? $row['adjustment_vl'] : null,
            'adjustment_sl' => $configured ? $row['adjustment_sl'] : null,
            'adjustment_sil' => $configured ? $row['adjustment_sil'] : null,
            'earned_vl' => $configured ? $row['earned_vl'] : null,
            'earned_sl' => $configured ? $row['earned_sl'] : null,
            'earned_sil' => $configured ? $row['earned_sil'] : null,
            'consumed_vl' => $configured ? $row['consumed_vl'] : null,
            'consumed_sl' => $configured ? $row['consumed_sl'] : null,
            'consumed_sil' => $configured ? $row['consumed_sil'] : null,
            'monetized_vl' => $configured ? $row['monetized_vl'] : null,
            'monetized_sl' => $configured ? $row['monetized_sl'] : null,
            'monetized_sil' => $configured ? $row['monetized_sil'] : null,
            'remaining_vl' => $configured ? $row['remaining_vl'] : null,
            'remaining_sl' => $configured ? $row['remaining_sl'] : null,
            'remaining_sil' => $configured ? $row['remaining_sil'] : null,
            'available_vl' => $configured ? $row['available_vl'] : null,
            'available_sl' => $configured ? $row['available_sl'] : null,
            'available_sil' => $configured ? $row['available_sil'] : null,
            'reserved_vl' => $configured ? $row['reserved_vl'] : null,
            'reserved_sl' => $configured ? $row['reserved_sl'] : null,
            'reserved_sil' => $configured ? $row['reserved_sil'] : null,
            'remaining_leave_value' => $configured ? $row['remaining_leave_value'] : null,
            'integrity_error' => $row['integrity_error'],
            'integrity_warnings' => $row['integrity_warnings'],
        ];
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report leave credit summary'), 403);

        return response()->json(['data' => $this->rows($request)]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download leave credit summary'), 403);

        $rows = $this->rows($request);
        $validated = $this->validateFilters($request);
        $year = (int) ($validated['year'] ?? now()->year);
        $branchName = ! empty($validated['branch_id'])
            ? (ComBranch::query()->whereKey($validated['branch_id'])->value('name') ?? 'Unknown')
            : 'All Branch';
        $departmentName = ! empty($validated['department_id'])
            ? (DepartmentModel::query()->whereKey($validated['department_id'])->value('name') ?? 'Unknown')
            : 'All Department';
        $fileName = 'leave_credit_summary_' . $year . '.csv';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded leave credit summary report: branch=%s, department=%s, year=%s, record_count=%d, file=%s.',
                $this->formatAuditValue($branchName),
                $this->formatAuditValue($departmentName),
                $this->formatAuditValue($year),
                $rows->count(),
                $this->formatAuditValue($fileName)
            )
        );

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, [
                'No.', 'Employee Name', 'Status', 'Source / Frozen Policy',
                'Authority State', 'Policy', 'Policy Revision', 'Authority Revision',
                'Entitlement', 'Consumed', 'Funded / Paid', 'Unfunded / Unpaid', 'Reserved', 'Available',
                'Domain', 'Opening VL', 'Opening SL', 'Opening SIL', 'Accrued VL', 'Accrued SL', 'Accrued SIL',
                'Adjustments VL', 'Adjustments SL', 'Adjustments SIL', 'Earned VL', 'Earned SL', 'Earned SIL',
                'Consumed VL', 'Consumed SL', 'Consumed SIL', 'Monetized VL', 'Monetized SL', 'Monetized SIL', 'Remaining VL', 'Remaining SL', 'Remaining SIL',
                'Available VL', 'Available SL', 'Available SIL', 'Reserved VL', 'Reserved SL', 'Reserved SIL',
                'Remaining Leave Value', 'As Of',
            ]);

            foreach ($rows as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['employee_name'],
                    $row['status'],
                    $row['source_display'] ?? ($row['source_label'] ?? ($row['policy_name_snapshot'] ?? '')),
                    $row['authority_state'] ?? 'Not Initialized',
                    $row['policy_name_snapshot'] ?? 'Not Initialized',
                    $row['policy_revision_id'] ?? 'Not Initialized',
                    $row['authority_revision'] ?? 'Not Initialized',
                    $this->exportNumber($row['entitlement']),
                    $this->exportNumber($row['consumed']),
                    $this->exportNumber($row['funded']),
                    $this->exportNumber($row['unfunded']),
                    $this->exportNumber($row['reserved']),
                    $this->exportNumber($row['available']),
                    $row['is_sil_aware'] ? 'SIL-aware' : 'Legacy',
                    $this->exportNumber($row['opening_vl']),
                    $this->exportNumber($row['opening_sl']),
                    $this->exportNumber($row['opening_sil']),
                    $this->exportNumber($row['accrued_vl']),
                    $this->exportNumber($row['accrued_sl']),
                    $this->exportNumber($row['accrued_sil']),
                    $this->exportNumber($row['adjustment_vl']),
                    $this->exportNumber($row['adjustment_sl']),
                    $this->exportNumber($row['adjustment_sil']),
                    $this->exportNumber($row['earned_vl']),
                    $this->exportNumber($row['earned_sl']),
                    $this->exportNumber($row['earned_sil']),
                    $this->exportNumber($row['consumed_vl']),
                    $this->exportNumber($row['consumed_sl']),
                    $this->exportNumber($row['consumed_sil']),
                    $this->exportNumber($row['monetized_vl']),
                    $this->exportNumber($row['monetized_sl']),
                    $this->exportNumber($row['monetized_sil']),
                    $this->exportNumber($row['remaining_vl']),
                    $this->exportNumber($row['remaining_sl']),
                    $this->exportNumber($row['remaining_sil']),
                    $this->exportNumber($row['available_vl']),
                    $this->exportNumber($row['available_sl']),
                    $this->exportNumber($row['available_sil']),
                    $this->exportNumber($row['reserved_vl']),
                    $this->exportNumber($row['reserved_sl']),
                    $this->exportNumber($row['reserved_sil']),
                    $this->exportMoney($row['remaining_leave_value']),
                    $row['as_of_date'],
                ]);
            }

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function exportNumber(mixed $value): string
    {
        return $value === null ? 'Not Initialized' : number_format((float) $value, 3, '.', '');
    }

    private function exportMoney(mixed $value): string
    {
        return $value === null ? 'Not Initialized' : number_format((float) $value, 2, '.', '');
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity
            );
        } catch (\Throwable) {
            // Reporting remains available when audit logging is unavailable.
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
