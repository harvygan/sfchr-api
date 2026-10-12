<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Report\LeaveCreditReportDataService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveCreditIndividual extends Controller
{
    private const MODULE_KEY = 'leave_credit_individual_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveCreditReportDataService $creditReportData
    )
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        $this->logActivity(
            'view',
            'Viewed individual leave credit report page for reviewing employee leave credit summary, sick leave, and vacation leave by year.'
        );

        return view('pages.report.LeaveCredit.individual', compact('branches', 'departments'));
    }

    private function employeeOrFail(int $employeeId): EmployeeModel
    {
        return EmployeeModel::query()
            ->select('id', 'dtrid', 'ecode', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);
    }

    private function employeeName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function buildLegacySummary(int $employeeId, int $year): array
    {
        $employee = $this->employeeOrFail($employeeId);
        $asOf = $this->creditReportData->asOfForYear($year);

        if ($asOf === null) {
            throw new \InvalidArgumentException('Future leave-credit years are not available for balance reporting.');
        }

        $row = $this->creditReportData->row($employee, $year, $asOf);
        $configured = (bool) ($row['configured'] ?? false);

        return [
            'employee_id' => $employee->id,
            'employee_name' => $this->employeeName($employee),
            'year' => $year,
            'status' => $row['status'],
            'configured' => $configured,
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
            'accrual_method' => $row['accrual_method'],
            'domain_version' => $row['domain_version'],
            'is_sil_aware' => $row['is_sil_aware'],
            'effectivity_basis' => $row['effectivity_basis'],
            'effectivity_month' => $row['effectivity_month'],
            'as_of_date' => $row['as_of_date'],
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
            'reserved_vl' => $configured ? $row['reserved_vl'] : null,
            'reserved_sl' => $configured ? $row['reserved_sl'] : null,
            'reserved_sil' => $configured ? $row['reserved_sil'] : null,
            'available_vl' => $configured ? $row['available_vl'] : null,
            'available_sl' => $configured ? $row['available_sl'] : null,
            'available_sil' => $configured ? $row['available_sil'] : null,
            'remaining_leave_value' => $configured ? $row['remaining_leave_value'] : null,
            'integrity_error' => $row['integrity_error'],
            'integrity_warnings' => $row['integrity_warnings'],
        ];
    }

    public function summary(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer', 'digits:4'],
        ]);

        try {
            $data = [$this->buildLegacySummary((int) $validated['employee_id'], (int) $validated['year'])];

            return response()->json([
                'status' => true,
                'data'   => $data,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Unable to load the leave-credit report for the selected employee and year.',
                'data'    => [],
            ], 500);
        }
    }

    public function sick(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer', 'digits:4'],
        ]);

        try {
            $summary = $this->buildLegacySummary((int) $validated['employee_id'], (int) $validated['year']);

            return response()->json([
                'status' => true,
                'data'   => [[
                    'employee_id'   => $summary['employee_id'],
                    'employee_name' => $summary['employee_name'],
                    'sick_leave'    => $summary['remaining_sl'],
                ]],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Unable to load the sick-leave report for the selected employee and year.',
                'data'    => [],
            ], 500);
        }
    }

    public function vacation(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer', 'digits:4'],
        ]);

        try {
            $summary = $this->buildLegacySummary((int) $validated['employee_id'], (int) $validated['year']);

            return response()->json([
                'status' => true,
                'data'   => [[
                    'employee_id'     => $summary['employee_id'],
                    'employee_name'   => $summary['employee_name'],
                    'vacation_leave'  => $summary['remaining_vl'],
                ]],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Unable to load the vacation-leave report for the selected employee and year.',
                'data'    => [],
            ], 500);
        }
    }

    public function sil(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer', 'digits:4'],
        ]);

        try {
            $summary = $this->buildLegacySummary((int) $validated['employee_id'], (int) $validated['year']);

            return response()->json([
                'status' => true,
                'data'   => [[
                    'employee_id'   => $summary['employee_id'],
                    'employee_name' => $summary['employee_name'],
                    'sil_leave'     => $summary['remaining_sil'],
                ]],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Unable to load the Service Incentive Leave report for the selected employee and year.',
                'data'    => [],
            ], 500);
        }
    }

    public function download(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->can('report download leave credit individual'), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer', 'digits:4'],
            'tab'         => ['nullable', 'string', 'in:summary,sl,vl,sil'],
        ]);

        $tab = $validated['tab'] ?? 'summary';
        $employee = $this->employeeOrFail((int) $validated['employee_id']);
        $summary = $this->buildLegacySummary((int) $validated['employee_id'], (int) $validated['year']);
        $filename = 'leave_credit_individual_' . $tab . '_' . now()->format('Ymd_His') . '.csv';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded individual leave credit report: employee=%s, year=%s, tab=%s, file=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($validated['year']),
                $this->formatAuditValue($tab),
                $this->formatAuditValue($filename)
            ),
            (int) $employee->id
        );

        return response()->streamDownload(function () use ($summary, $tab) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if ($tab === 'sl') {
                fputcsv($file, ['No.', 'Name', 'Sick Leave']);
                fputcsv($file, [1, $summary['employee_name'], $summary['remaining_sl']]);
            } elseif ($tab === 'vl') {
                fputcsv($file, ['No.', 'Name', 'Vacation Leave']);
                fputcsv($file, [1, $summary['employee_name'], $summary['remaining_vl']]);
            } elseif ($tab === 'sil') {
                fputcsv($file, ['No.', 'Name', 'Service Incentive Leave']);
                fputcsv($file, [1, $summary['employee_name'], $summary['remaining_sil']]);
            } else {
                fputcsv($file, [
                    'No.', 'Name', 'Status', 'Source / Frozen Policy',
                    'Authority State', 'Policy', 'Policy Revision', 'Authority Revision',
                    'Entitlement', 'Consumed', 'Funded / Paid', 'Unfunded / Unpaid', 'Reserved', 'Available',
                    'Domain', 'Opening VL', 'Opening SL', 'Opening SIL', 'Accrued VL', 'Accrued SL', 'Accrued SIL',
                    'Adjustments VL', 'Adjustments SL', 'Adjustments SIL', 'Earned VL', 'Earned SL', 'Earned SIL',
                    'Consumed VL', 'Consumed SL', 'Consumed SIL', 'Monetized VL', 'Monetized SL', 'Monetized SIL', 'Remaining VL', 'Remaining SL', 'Remaining SIL',
                    'Reserved VL', 'Reserved SL', 'Reserved SIL', 'Available VL', 'Available SL', 'Available SIL',
                    'Remaining Leave Value', 'As Of',
                ]);

                fputcsv($file, [
                    1,
                    $summary['employee_name'],
                    $summary['status'],
                    $summary['source_display'] ?? ($summary['source_label'] ?? ($summary['policy_name_snapshot'] ?? '')),
                    $summary['authority_state'] ?? 'Not Initialized',
                    $summary['policy_name_snapshot'] ?? 'Not Initialized',
                    $summary['policy_revision_id'] ?? 'Not Initialized',
                    $summary['authority_revision'] ?? 'Not Initialized',
                    $this->exportNumber($summary['entitlement']),
                    $this->exportNumber($summary['consumed']),
                    $this->exportNumber($summary['funded']),
                    $this->exportNumber($summary['unfunded']),
                    $this->exportNumber($summary['reserved']),
                    $this->exportNumber($summary['available']),
                    $summary['is_sil_aware'] ? 'SIL-aware' : 'Legacy',
                    $this->exportNumber($summary['opening_vl']),
                    $this->exportNumber($summary['opening_sl']),
                    $this->exportNumber($summary['opening_sil']),
                    $this->exportNumber($summary['accrued_vl']),
                    $this->exportNumber($summary['accrued_sl']),
                    $this->exportNumber($summary['accrued_sil']),
                    $this->exportNumber($summary['adjustment_vl']),
                    $this->exportNumber($summary['adjustment_sl']),
                    $this->exportNumber($summary['adjustment_sil']),
                    $this->exportNumber($summary['earned_vl']),
                    $this->exportNumber($summary['earned_sl']),
                    $this->exportNumber($summary['earned_sil']),
                    $this->exportNumber($summary['consumed_vl']),
                    $this->exportNumber($summary['consumed_sl']),
                    $this->exportNumber($summary['consumed_sil']),
                    $this->exportNumber($summary['monetized_vl']),
                    $this->exportNumber($summary['monetized_sl']),
                    $this->exportNumber($summary['monetized_sil']),
                    $this->exportNumber($summary['remaining_vl']),
                    $this->exportNumber($summary['remaining_sl']),
                    $this->exportNumber($summary['remaining_sil']),
                    $this->exportNumber($summary['reserved_vl']),
                    $this->exportNumber($summary['reserved_sl']),
                    $this->exportNumber($summary['reserved_sil']),
                    $this->exportNumber($summary['available_vl']),
                    $this->exportNumber($summary['available_sl']),
                    $this->exportNumber($summary['available_sil']),
                    $summary['remaining_leave_value'] === null ? 'Not Initialized' : number_format((float) $summary['remaining_leave_value'], 2, '.', ''),
                    $summary['as_of_date'],
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($this->employeeName($employee))
        );
    }

    private function exportNumber(mixed $value): string
    {
        return $value === null ? 'Not Initialized' : number_format((float) $value, 3, '.', '');
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // do not break report flow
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
