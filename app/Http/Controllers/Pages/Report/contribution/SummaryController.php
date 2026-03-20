<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use App\Models\DeductionModel;
use App\Models\LegacyPayReleaseModel;
use App\Models\System\LogHistory;

class SummaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');

        $this->middleware('permission:view contribution summary report')->only([
            'index',
            'summary',
        ]);

        $this->middleware('permission:download contribution summary report')->only([
            'summaryDownload',
        ]);
    }

    public function index()
    {
        $contributions = DeductionModel::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->logHistory('View Contribution Summary Page', 'View');

        return view('pages.report.contribution.summary', [
            'contributions'       => $contributions,
            'canViewSummary'      => auth()->user()?->can('view contribution summary report') ?? false,
            'canDownloadSummary'  => auth()->user()?->can('download contribution summary report') ?? false,
        ]);
    }

    public function summary(Request $request)
    {
        $filters = $this->validateFilters($request);
        $rows = $this->buildRows($filters);

        $this->logHistory(
            'Load Contribution Summary: ' . json_encode($filters),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function summaryDownload(Request $request)
    {
        $filters = $this->validateFilters($request);
        $rows = $this->buildRows($filters);

        $filename = 'contribution_summary.csv';

        $this->logHistory(
            'Download Contribution Summary: ' . json_encode($filters),
            'Download'
        );

        return Response::streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Branch', 'Employee', 'Employer', 'Total']);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r['branch_name'] ?? 'N/A',
                    number_format((float) ($r['employee_share'] ?? 0), 2, '.', ''),
                    number_format((float) ($r['employer_share'] ?? 0), 2, '.', ''),
                    number_format((float) ($r['total'] ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildRows(array $filters)
    {
        $contribution = null;

        if (!empty($filters['contribution_id'])) {
            $contribution = DeductionModel::query()->find($filters['contribution_id']);
        }

        $query = LegacyPayReleaseModel::query()
            ->from('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->join('combranch as b', 'b.id', '=', 'e.branch')
            ->where('e.emrem', 1)
            ->when(
                !empty($filters['month']),
                fn ($q) => $q->where('pr.lmnth', (int) $filters['month'])
            )
            ->when(
                !empty($filters['year']),
                fn ($q) => $q->where('pr.lyr', (int) $filters['year'])
            )
            ->when(
                !empty($filters['cutoff']),
                fn ($q) => $q->where('pr.payprd', (int) $filters['cutoff'])
            );

        if ($contribution) {
            $isTax = strtoupper(trim($contribution->name)) === 'TAX';

            $query->where('pr.payid', (int) $contribution->id)
                  ->where('pr.paytype', $isTax ? 7 : 4);
        } else {
            $query->whereIn('pr.paytype', [4, 7]);
        }

        return $query
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name')
            ->selectRaw("
                b.id as branch_id,
                b.name as branch_name,
                COALESCE(SUM(pr.eeamt),0) as employee_share,
                COALESCE(SUM(pr.eramt),0) as employer_share,
                COALESCE(SUM(COALESCE(pr.eeamt,0) + COALESCE(pr.eramt,0)),0) as total
            ")
            ->get()
            ->map(fn ($row) => [
                'branch_id'      => (int) $row->branch_id,
                'branch_name'    => $row->branch_name,
                'employee_share' => (float) $row->employee_share,
                'employer_share' => (float) $row->employer_share,
                'total'          => (float) $row->total,
            ]);
    }

    private function validateFilters(Request $request): array
    {
        $validated = $request->validate([
            'contribution_id' => ['nullable', 'integer'],
            'month'           => ['nullable', 'integer', 'between:1,12'],
            'year'            => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff'          => ['nullable', 'integer', 'in:1,2,3'],
        ]);

        return [
            'contribution_id' => !empty($validated['contribution_id']) ? (int) $validated['contribution_id'] : null,
            'month'           => !empty($validated['month']) ? (int) $validated['month'] : null,
            'year'            => !empty($validated['year']) ? (int) $validated['year'] : null,
            'cutoff'          => !empty($validated['cutoff']) ? (int) $validated['cutoff'] : null,
        ];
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