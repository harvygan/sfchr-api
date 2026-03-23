<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DeductionModel;
use App\Models\LegacyPayReleaseModel;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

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
            ->whereIn('contritype', [1, 2])
            ->orderBy('name')
            ->get(['id', 'name', 'contritype']);

        $this->logHistory('View Contribution Summary Page', 'View');

        return view('pages.report.contribution.summary', [
            'contributions'      => $contributions,
            'canViewSummary'     => auth()->user()?->can('view contribution summary report') ?? false,
            'canDownloadSummary' => auth()->user()?->can('download contribution summary report') ?? false,
        ]);
    }

    public function summary(Request $request)
    {
        $filters = $this->validateFilters($request);
        $payload = $this->buildPayload($filters);

        $this->logHistory(
            'Load Contribution Summary: ' . json_encode($filters),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $payload,
        ]);
    }

    public function summaryDownload(Request $request)
    {
        $filters = $this->validateFilters($request);
        $payload = $this->buildPayload($filters);

        $title = $payload['title'] ?: 'Contribution Summary';
        $filename = strtolower(str_replace([' ', '/'], ['_', '-'], $title)) . '.csv';

        $this->logHistory(
            'Download Contribution Summary: ' . json_encode($filters),
            'Download'
        );

        return Response::streamDownload(function () use ($payload) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if (($payload['mode'] ?? null) === 'tax') {
                fputcsv($file, ['No.', 'Branch', 'WithHolding Tax']);

                foreach ($payload['rows'] as $row) {
                    fputcsv($file, [
                        $row['no'],
                        $row['branch_name'],
                        number_format((float) ($row['withholding_tax'] ?? 0), 2, '.', ''),
                    ]);
                }

                fputcsv($file, [
                    '',
                    'TOTAL',
                    number_format((float) ($payload['totals']['withholding_tax'] ?? 0), 2, '.', ''),
                ]);
            } else {
                fputcsv($file, ['No.', 'Branch', 'Employer', 'Employee', 'Total']);

                foreach ($payload['rows'] as $row) {
                    fputcsv($file, [
                        $row['no'],
                        $row['branch_name'],
                        number_format((float) ($row['employer_share'] ?? 0), 2, '.', ''),
                        number_format((float) ($row['employee_share'] ?? 0), 2, '.', ''),
                        number_format((float) ($row['total'] ?? 0), 2, '.', ''),
                    ]);
                }

                fputcsv($file, [
                    '',
                    'TOTAL',
                    number_format((float) ($payload['totals']['employer_share'] ?? 0), 2, '.', ''),
                    number_format((float) ($payload['totals']['employee_share'] ?? 0), 2, '.', ''),
                    number_format((float) ($payload['totals']['total'] ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildPayload(array $filters): array
    {
        $contribution = null;

        if (!empty($filters['contribution_id'])) {
            $contribution = DeductionModel::query()
                ->select(['id', 'name', 'contritype'])
                ->find($filters['contribution_id']);
        }

        if (!$contribution) {
            return [
                'mode'   => null,
                'title'  => 'Contribution Summary',
                'rows'   => [],
                'totals' => [
                    'total' => 0,
                ],
            ];
        }

        $mode = ((int) $contribution->contritype === 2) ? 'tax' : 'contribution';
        $payType = ($mode === 'tax') ? 7 : 4;

        $summaryRows = LegacyPayReleaseModel::query()
            ->from('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->join('combranch as b', 'b.id', '=', 'e.branch')
            ->where('e.emrem', 1)
            ->where('pr.payid', (int) $contribution->id)
            ->where('pr.paytype', $payType)
            ->when(!empty($filters['month']), fn ($q) => $q->where('pr.lmnth', (int) $filters['month']))
            ->when(!empty($filters['year']), fn ($q) => $q->where('pr.lyr', (int) $filters['year']))
            ->when(!empty($filters['cutoff']), fn ($q) => $q->where('pr.payprd', (int) $filters['cutoff']))
            ->groupBy('b.id', 'b.name')
            ->orderBy('b.name')
            ->selectRaw('b.id as branch_id, b.name as branch_name, COALESCE(SUM(pr.eeamt),0) as employee_share, COALESCE(SUM(pr.eramt),0) as employer_share, COALESCE(SUM(COALESCE(pr.eeamt,0) + COALESCE(pr.eramt,0)),0) as total')
            ->get()
            ->keyBy('branch_id');

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $rows = [];
        $totals = [
            'employee_share' => 0,
            'employer_share' => 0,
            'withholding_tax' => 0,
            'total' => 0,
        ];

        foreach ($branches as $index => $branch) {
            $aggregate = $summaryRows->get($branch->id);

            if ($mode === 'tax') {
                $tax = (float) ($aggregate->employee_share ?? 0);

                $rows[] = [
                    'no' => $index + 1,
                    'branch_id' => (int) $branch->id,
                    'branch_name' => $branch->name,
                    'withholding_tax' => $tax,
                ];

                $totals['withholding_tax'] += $tax;
            } else {
                $employee = (float) ($aggregate->employee_share ?? 0);
                $employer = (float) ($aggregate->employer_share ?? 0);
                $total = (float) ($aggregate->total ?? 0);

                $rows[] = [
                    'no' => $index + 1,
                    'branch_id' => (int) $branch->id,
                    'branch_name' => $branch->name,
                    'employer_share' => $employer,
                    'employee_share' => $employee,
                    'total' => $total,
                ];

                $totals['employee_share'] += $employee;
                $totals['employer_share'] += $employer;
                $totals['total'] += $total;
            }
        }

        if ($mode === 'tax') {
            $totals['total'] = $totals['withholding_tax'];
        }

        return [
            'mode' => $mode,
            'title' => trim(($contribution->name ?? 'Contribution') . ' Summary'),
            'rows' => $rows,
            'totals' => [
                'employee_share' => (float) $totals['employee_share'],
                'employer_share' => (float) $totals['employer_share'],
                'withholding_tax' => (float) $totals['withholding_tax'],
                'total' => (float) $totals['total'],
            ],
        ];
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
