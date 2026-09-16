<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DeductionModel;
use App\Models\LegacyPayReleaseModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SummaryController extends Controller
{
    private const MODULE_KEY = 'contribution_summary_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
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

    public function index(): View
    {
        $contributions = DeductionModel::query()
            ->whereIn('contritype', [1, 2])
            ->orderBy('name')
            ->get(['id', 'name', 'contritype']);

        $this->writeActivityLog(
            activity: 'Viewed contribution summary report page for payroll contribution and withholding tax summaries.'
        );

        return view('pages.report.contribution.summary', [
            'contributions'      => $contributions,
            'canViewSummary'     => auth()->user()?->can('view contribution summary report') ?? false,
            'canDownloadSummary' => auth()->user()?->can('download contribution summary report') ?? false,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $filters = $this->validateFilters($request);
        $payload = $this->buildPayload($filters);

        return response()->json([
            'status' => true,
            'data'   => $payload,
        ]);
    }

    public function summaryDownload(Request $request): StreamedResponse
    {
        $filters = $this->validateFilters($request);
        $payload = $this->buildPayload($filters);

        $title = $payload['title'] ?: 'Contribution Summary';
        $filename = strtolower(str_replace([' ', '/'], ['_', '-'], $title)) . '.csv';

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded contribution summary report CSV: contribution=' . $this->formatContributionReference(
                $filters['contribution_id']
            ) . ', month=' . $this->formatMonthReference($filters['month'])
            . ', year=' . ($filters['year'] ? (string) $filters['year'] : 'All years')
            . ', cutoff=' . $this->formatCutoffReference($filters['cutoff'], $filters['schedule_type']) . '.'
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
            ->tap(fn ($query) => $this->scopeCoverageType($query, $filters['schedule_type']))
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
            'schedule_type' => $filters['schedule_type'],
            'period' => $filters['cutoff'],
            'period_label' => $this->formatCutoffReference($filters['cutoff'], $filters['schedule_type']),
        ];
    }

    private function validateFilters(Request $request): array
    {
        $validated = $request->validate([
            'contribution_id' => ['nullable', 'integer'],
            'month'           => ['nullable', 'integer', 'between:1,12'],
            'year'            => ['nullable', 'integer', 'between:2000,2100'],
            'schedule_type'   => ['nullable', Rule::in(['regular', 'weekly'])],
            'cutoff'          => ['nullable', 'integer', Rule::in($this->periodOptions((string) $request->input('schedule_type', 'regular')))],
        ]);

        return [
            'contribution_id' => !empty($validated['contribution_id']) ? (int) $validated['contribution_id'] : null,
            'month'           => !empty($validated['month']) ? (int) $validated['month'] : null,
            'year'            => !empty($validated['year']) ? (int) $validated['year'] : null,
            'cutoff'          => !empty($validated['cutoff']) ? (int) $validated['cutoff'] : null,
            'schedule_type'   => $validated['schedule_type'] ?? 'regular',
        ];
    }

    private function formatContributionReference(?int $contributionId): string
    {
        if (! $contributionId) {
            return 'N/A';
        }

        $contribution = DeductionModel::query()
            ->select(['id', 'name', 'contritype'])
            ->find($contributionId);

        $type = match ((int) ($contribution?->contritype ?? 0)) {
            1 => 'Contribution',
            2 => 'Withholding Tax',
            default => 'Unknown',
        };

        return 'id=' . $contributionId
            . ', name=' . ($contribution?->name ?? 'Unknown')
            . ', type=' . $type;
    }

    private function formatMonthReference(?int $month): string
    {
        if (! $month) {
            return 'All months';
        }

        return match ($month) {
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
            default => 'Unknown',
        };
    }

    private function periodOptions(string $scheduleType): array
    {
        return strtolower(trim($scheduleType)) === 'weekly' ? [1, 2, 3, 4, 5] : [1, 2, 3];
    }

    private function formatCutoffReference(?int $cutoff, string $scheduleType = 'regular'): string
    {
        if (strtolower(trim($scheduleType)) === 'weekly') {
            return match ($cutoff) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'All weeks',
            };
        }

        return match ($cutoff) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th and 30th of the Month',
            default => 'All periods',
        };
    }

    private function scopeCoverageType($query, string $scheduleType): void
    {
        if (!Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        if (strtolower(trim($scheduleType)) === 'weekly') {
            $query->whereRaw("LOWER(TRIM(COALESCE(pr.payroll_coverage_type, ''))) = 'weekly'");
            return;
        }

        $query->where(function ($scope) {
            $scope->whereNull('pr.payroll_coverage_type')
                ->orWhereRaw("LOWER(TRIM(COALESCE(pr.payroll_coverage_type, ''))) IN ('cutoff', 'custom', '')");
        });
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // do not break page if logging fails
        }
    }
}
