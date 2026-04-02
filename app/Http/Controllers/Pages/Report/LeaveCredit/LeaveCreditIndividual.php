<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Emleaverec;
use App\Models\LeaveCreditRecord;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveCreditIndividual extends Controller
{
    private const MODULE_KEY = 'leave_credit_individual_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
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

    private function getLeaveSetup(int $employeeDtrId, int $year): object
    {
        $row = Emleaverec::query()
            ->select([
                'emid',
                'yrleave',
                'vacleave',
                'sickleave',
                'remvleave',
                'remsleave',
                'montheffect',
            ])
            ->where('emid', $employeeDtrId)
            ->where('yrleave', $year)
            ->first();

        return (object) [
            'vacleave'    => (float) ($row->vacleave ?? 0),
            'sickleave'   => (float) ($row->sickleave ?? 0),
            'remvleave'   => (float) ($row->remvleave ?? 0),
            'remsleave'   => (float) ($row->remsleave ?? 0),
            'montheffect' => (int) ($row->montheffect ?? 0),
        ];
    }

    private function getUsedLeave(int $employeeDtrId, int $year): object
    {
        $row = LeaveCreditRecord::query()
            ->selectRaw('COALESCE(SUM(vacrec), 0) as used_vl, COALESCE(SUM(sickrec), 0) as used_sl')
            ->where('emdtrid', $employeeDtrId)
            ->where('yrlv', $year)
            ->first();

        return (object) [
            'used_vl' => (float) ($row->used_vl ?? 0),
            'used_sl' => (float) ($row->used_sl ?? 0),
        ];
    }

    /**
     * Legacy source:
     * ps/modules/rptleavecredit/summary/view.php
     *
     * Business rule:
     * - annual multiplier is fixed at 12
     * - montheffect is not used in summary computation
     * - usage comes from leavecreditrec
     * - no negative clamping in summary
     */
    private function buildLegacySummary(int $employeeId, int $year): array
    {
        $employee = $this->employeeOrFail($employeeId);
        $employeeDtrId = (int) $employee->dtrid;

        $setup = $this->getLeaveSetup($employeeDtrId, $year);
        $used  = $this->getUsedLeave($employeeDtrId, $year);

        $prevRemVl = (float) $setup->remvleave;
        $prevRemSl = (float) $setup->remsleave;

        $monthlyVl = (float) $setup->vacleave;
        $monthlySl = (float) $setup->sickleave;

        $annualMultiplier = 12;

        // exact legacy summary behavior
        $annually = ($monthlyVl + $monthlySl) * $annualMultiplier;
        $total = $prevRemVl + $prevRemSl + $annually;

        $usedVl = (float) $used->used_vl;
        $usedSl = (float) $used->used_sl;

        $remainingVl = ($prevRemVl + ($monthlyVl * $annualMultiplier)) - $usedVl;
        $remainingSl = ($prevRemSl + ($monthlySl * $annualMultiplier)) - $usedSl;
        $remLeave = $total - ($usedVl + $usedSl);

        return [
            'employee_id'   => $employee->id,
            'employee_name' => $this->employeeName($employee),
            'year'          => $year,

            'prev_rem_vl'   => round($prevRemVl, 2),
            'prev_rem_sl'   => round($prevRemSl, 2),

            'monthly_vl'    => round($monthlyVl, 2),
            'monthly_sl'    => round($monthlySl, 2),

            'annually'      => round($annually, 2),
            'total'         => round($total, 2),

            'used_vl'       => round($usedVl, 2),
            'used_sl'       => round($usedSl, 2),

            'remaining_vl'  => round($remainingVl, 2),
            'remaining_sl'  => round($remainingSl, 2),
            'rem_leave'     => round($remLeave, 2),

            // kept for compatibility with the current frontend
            'montheffect'   => (int) $setup->montheffect,
            'earned_months' => $annualMultiplier,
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
                'message' => $e->getMessage(),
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
                'message' => $e->getMessage(),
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
                'message' => $e->getMessage(),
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
            'tab'         => ['nullable', 'string', 'in:summary,sl,vl'],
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
            } else {
                fputcsv($file, [
                    'No.',
                    'Name',
                    ($summary['year'] - 1) . ' Rem. VL',
                    ($summary['year'] - 1) . ' Rem. SL',
                    'Monthly VL',
                    'Monthly SL',
                    'Annually',
                    'Total',
                    'Used VL',
                    'Used SL',
                    'Rem. Leave',
                ]);

                fputcsv($file, [
                    1,
                    $summary['employee_name'],
                    $summary['prev_rem_vl'],
                    $summary['prev_rem_sl'],
                    $summary['monthly_vl'],
                    $summary['monthly_sl'],
                    $summary['annually'],
                    $summary['total'],
                    $summary['used_vl'],
                    $summary['used_sl'],
                    $summary['rem_leave'],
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
