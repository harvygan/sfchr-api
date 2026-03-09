<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;

class LeaveCreditIndividual extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        return view('pages.report.LeaveCredit.individual', compact('branches', 'departments'));
    }

    private function employeeOrFail($employeeId): EmployeeModel
    {
        return EmployeeModel::query()
            ->select('id', 'dtrid', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);
    }

    private function employeeName(EmployeeModel $emp): string
    {
        return trim(
            ($emp->lname ?? '') . ', ' .
            ($emp->fname ?? '') .
            (!empty($emp->mname) ? ', ' . $emp->mname : '')
        );
    }

    private function getLeaveSetup(int $employeeId, int $year): object
    {
        if (!Schema::hasTable('emleaverec')) {
            return (object) [
                'vacleave'  => 0,
                'sickleave' => 0,
                'remvleave' => 0,
                'remsleave' => 0,
            ];
        }

        $row = DB::table('emleaverec')
            ->where('emid', $employeeId)
            ->where('yrleave', $year)
            ->first();

        return (object) [
            'vacleave'  => (float) ($row->vacleave ?? 0),
            'sickleave' => (float) ($row->sickleave ?? 0),
            'remvleave' => (float) ($row->remvleave ?? 0),
            'remsleave' => (float) ($row->remsleave ?? 0),
        ];
    }

    private function getUsedLeave(string $dtrId, int $year): object
    {
        if (!Schema::hasTable('leavecreditrec')) {
            return (object) [
                'used_vl' => 0,
                'used_sl' => 0,
            ];
        }

        $row = DB::table('leavecreditrec')
            ->selectRaw('COALESCE(SUM(vacrec),0) as used_vl, COALESCE(SUM(sickrec),0) as used_sl')
            ->where('emdtrid', $dtrId)
            ->where('yrlv', $year)
            ->first();

        return (object) [
            'used_vl' => (float) ($row->used_vl ?? 0),
            'used_sl' => (float) ($row->used_sl ?? 0),
        ];
    }

    private function buildSummary(int $employeeId, int $year): array
    {
        $emp = $this->employeeOrFail($employeeId);

        $setup = $this->getLeaveSetup($employeeId, $year);
        $used  = $this->getUsedLeave((string) $emp->dtrid, $year);

        $prevRemVl = (float) $setup->remvleave;
        $prevRemSl = (float) $setup->remsleave;

        $monthlyVl = (float) $setup->vacleave;
        $monthlySl = (float) $setup->sickleave;

        $annualVl = $monthlyVl * 12;
        $annualSl = $monthlySl * 12;
        $annually = $annualVl + $annualSl;

        $totalVl = $prevRemVl + $annualVl;
        $totalSl = $prevRemSl + $annualSl;
        $total   = $totalVl + $totalSl;

        $usedVl = (float) $used->used_vl;
        $usedSl = (float) $used->used_sl;

        $remainingVl = $totalVl - $usedVl;
        $remainingSl = $totalSl - $usedSl;
        $remaining   = $remainingVl + $remainingSl;

        return [
            'employee_id'   => $emp->id,
            'employee_name' => $this->employeeName($emp),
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
        ];
    }

    public function summary(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'year' => ['required', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => [$this->buildSummary((int) $request->employee_id, (int) $request->year)]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function sick(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'year' => ['required', 'integer'],
        ]);

        try {
            $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);

            return response()->json([
                'data' => [[
                    'employee_name' => $summary['employee_name'],
                    'sick_leave'    => $summary['remaining_sl'],
                ]]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function vacation(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'year' => ['required', 'integer'],
        ]);

        try {
            $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);

            return response()->json([
                'data' => [[
                    'employee_name'   => $summary['employee_name'],
                    'vacation_leave'  => $summary['remaining_vl'],
                ]]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function download(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'year' => ['required', 'integer'],
            'tab' => ['nullable', 'string'],
        ]);

        $tab = $request->tab ?: 'summary';
        $summary = $this->buildSummary((int) $request->employee_id, (int) $request->year);

        $filename = 'leave_credit_individual_' . $tab . '_' . now()->format('Ymd_His') . '.csv';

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
                    'Rem. Leave'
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
}