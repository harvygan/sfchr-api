<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\DeductionModel;
use App\Models\LegacyPayReleaseModel;
use App\Models\System\LogHistory;

class ContributionReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');

        $this->middleware('permission:view contribution report')->only([
            'index',
            'list',
        ]);

        $this->middleware('permission:download contribution report')->only([
            'download',
        ]);
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        $departments = DepartmentModel::query()
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        $contributions = DeductionModel::query()
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        $this->logHistory('View Contribution Report Page', 'View');

        return view('pages.report.contribution.contribution', [
            'branches'        => $branches,
            'departments'     => $departments,
            'contributions'   => $contributions,
            'canDownload'     => auth()->user()?->can('download contribution report') ?? false,
            'canViewReport'   => auth()->user()?->can('view contribution report') ?? false,
        ]);
    }

    public function list(Request $request)
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer'],
            'department_id'   => ['nullable', 'integer'],
            'contribution_id' => ['nullable', 'integer'],
            'month'           => ['required', 'integer', 'between:1,12'],
            'year'            => ['required', 'integer', 'between:2000,2100'],
            'cutoff'          => ['required', 'integer', 'in:1,2,3'],
        ]);

        $rows = $this->buildRows($validated);

        $this->logHistory(
            'Load Contribution Report: ' . json_encode($validated),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function download(Request $request)
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer'],
            'department_id'   => ['nullable', 'integer'],
            'contribution_id' => ['nullable', 'integer'],
            'month'           => ['required', 'integer', 'between:1,12'],
            'year'            => ['required', 'integer', 'between:2000,2100'],
            'cutoff'          => ['required', 'integer', 'in:1,2,3'],
        ]);

        $rows = $this->buildRows($validated);

        $month  = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $year   = (int) $validated['year'];
        $cutoff = (int) $validated['cutoff'];

        $filename = "contribution_{$year}_{$month}_cutoff{$cutoff}.csv";

        $this->logHistory(
            "Download Contribution Report: Year={$year}, Month={$month}, Cutoff={$cutoff}",
            'Download'
        );

        return Response::streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['No.', 'ID Number', 'Name', 'Employer', 'Employee', 'Total']);

            $i = 1;
            $sumEr = 0;
            $sumEe = 0;
            $sumTot = 0;

            foreach ($rows as $r) {
                $er  = (float) ($r->employer_share ?? 0);
                $ee  = (float) ($r->employee_share ?? 0);
                $tot = (float) ($r->total ?? 0);

                $sumEr += $er;
                $sumEe += $ee;
                $sumTot += $tot;

                fputcsv($out, [
                    $i++,
                    $r->id_number ?? '',
                    $r->employee_name ?? '',
                    number_format($er, 2, '.', ''),
                    number_format($ee, 2, '.', ''),
                    number_format($tot, 2, '.', ''),
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, [
                '',
                '',
                'TOTAL',
                number_format($sumEr, 2, '.', ''),
                number_format($sumEe, 2, '.', ''),
                number_format($sumTot, 2, '.', ''),
            ]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildRows(array $validated)
    {
        $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $deptId   = !empty($validated['department_id']) ? (int) $validated['department_id'] : null;
        $contriId = !empty($validated['contribution_id']) ? (int) $validated['contribution_id'] : null;
        $month    = (int) $validated['month'];
        $year     = (int) $validated['year'];
        $cutoff   = (int) $validated['cutoff'];

        return LegacyPayReleaseModel::query()
            ->from('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.paytype', 4)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $cutoff)
            ->where('e.emrem', 1)
            ->when($contriId, fn ($q) => $q->where('pr.payid', $contriId))
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($deptId, fn ($q) => $q->where('e.dept', $deptId))
            ->groupBy('e.id', 'e.ecode', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->selectRaw("
                e.ecode as id_number,
                TRIM(CONCAT(e.lname, ', ', e.fname, ' ', COALESCE(e.mname,''))) as employee_name,
                COALESCE(SUM(pr.eramt),0) as employer_share,
                COALESCE(SUM(pr.eeamt),0) as employee_share,
                COALESCE(SUM(COALESCE(pr.eramt,0) + COALESCE(pr.eeamt,0)),0) as total
            ")
            ->get();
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
            // do not break page if logging fails
        }
    }
}