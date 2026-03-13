<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Emleaverec;
use App\Models\LeaveCreditRecord;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;

class LeaveCreditIndividual extends Controller
{
    public function __construct()
    {
        //
    }

    public function index()
    {
        $branches = ComBranch::query()->orderBy('name')->get();
        $departments = DepartmentModel::query()->orderBy('name')->get();

        $this->logHistory('View Leave Credit Individual Page', 'View');

        return view('pages.report.LeaveCredit.individual', compact('branches', 'departments'));
    }

    private function employeeOrFail(int $employeeId): EmployeeModel
    {
        return EmployeeModel::query()
            ->select('id', 'dtrid', 'fname', 'mname', 'lname')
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

    private function currentReferenceMonth(): int
    {
        return (int) now()->month;
    }

    private function getLeaveSetup(int $employeeDtrId, int $year): object
    {
        $row = Emleaverec::query()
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

    private function earnedMonths(int $monthEffect): int
    {
        $months = $this->currentReferenceMonth() - $monthEffect;

        return max($months, 0);
    }

    private function buildSummary(int $employeeId, int $year): array
    {
        $employee = $this->employeeOrFail($employeeId);
        $employeeDtrId = (int) $employee->dtrid;

        $setup = $this->getLeaveSetup($employeeDtrId, $year);
        $used  = $this->getUsedLeave($employeeDtrId, $year);

        $prevRemVl = (float) $setup->remvleave;
        $prevRemSl = (float) $setup->remsleave;

        $monthlyVl = (float) $setup->vacleave;
        $monthlySl = (float) $setup->sickleave;

        $earnedMonths = $this->earnedMonths((int) $setup->montheffect);

        $earnedVl = $monthlyVl * $earnedMonths;
        $earnedSl = $monthlySl * $earnedMonths;

        $annually = $earnedVl + $earnedSl;

        $totalVl = $prevRemVl + $earnedVl;
        $totalSl = $prevRemSl + $earnedSl;
        $total   = $totalVl + $totalSl;

        $usedVl = (float) $used->used_vl;
        $usedSl = (float) $used->used_sl;

        $remainingVl = $totalVl - $usedVl;
        $remainingSl = $totalSl - $usedSl;
        $remaining   = $remainingVl + $remainingSl;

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
            'rem_leave'     => round($remaining, 2),

            'montheffect'   => (int) $setup->montheffect,
            'earned_months' => $earnedMonths,
        ];
    }

    public function summary(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer'],
        ]);

        try {
            $data = [$this->buildSummary((int) $request->employee_id, (int) $request->year)];

            $this->logHistory('Load Leave Credit Individual Summary', 'View');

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

    public function sick(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer'],
        ]);

        try {
            $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);

            $this->logHistory('Load Leave Credit Individual Sick Leave', 'View');

            return response()->json([
                'status' => true,
                'data'   => [[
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

    public function vacation(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer'],
        ]);

        try {
            $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);

            $this->logHistory('Load Leave Credit Individual Vacation Leave', 'View');

            return response()->json([
                'status' => true,
                'data'   => [[
                    'employee_name'  => $summary['employee_name'],
                    'vacation_leave' => $summary['remaining_vl'],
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

    public function download(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'year'        => ['required', 'integer'],
            'tab'         => ['nullable', 'string'],
        ]);

        $tab = $request->tab ?: 'summary';
        $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);
        $filename = 'leave_credit_individual_' . $tab . '_' . now()->format('Ymd_His') . '.csv';

        $this->logHistory('Download Leave Credit Individual Report', 'Download');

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
                    'Prev. Rem. VL',
                    'Prev. Rem. SL',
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

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
            // logging errors should not break the system
        }
    }
}