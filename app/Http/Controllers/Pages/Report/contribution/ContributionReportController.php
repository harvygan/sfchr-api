<?php

namespace App\Http\Controllers\Pages\Report\contribution;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\DeductionModel;
use App\Models\LegacyPayReleaseModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ContributionReportController extends Controller
{
    private const MODULE_KEY = 'contribution_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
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
            ->where('obliga', 1)
            ->orderBy('deductype', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'code', 'name', 'deductype', 'contritype']);

        $this->logActivity(
            'view',
            'Viewed contribution report page for reviewing contribution and withholding reports by branch, department, contribution, month, year, and cutoff.'
        );

        return view('pages.report.contribution.contribution', [
            'branches'      => $branches,
            'departments'   => $departments,
            'contributions' => $contributions,
            'canDownload'   => auth()->user()?->can('download contribution report') ?? false,
            'canViewReport' => auth()->user()?->can('view contribution report') ?? false,
        ]);
    }

    public function list(Request $request)
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer'],
            'department_id'   => ['nullable', 'integer'],
            'contribution_id' => ['required', 'integer', 'exists:deduction,id'],
            'month'           => ['required', 'integer', 'between:1,12'],
            'year'            => ['required', 'integer', 'between:2000,2100'],
            'schedule_type'   => ['nullable', Rule::in(['regular', 'weekly'])],
            'cutoff'          => ['required', 'integer', Rule::in($this->periodOptions((string) $request->input('schedule_type', 'regular')))],
        ]);
        $validated['schedule_type'] = $validated['schedule_type'] ?? 'regular';

        $dataset = $this->buildDataset($validated);

        return response()->json([
            'status' => true,
            'data'   => $dataset,
        ]);
    }

    public function download(Request $request)
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer'],
            'department_id'   => ['nullable', 'integer'],
            'contribution_id' => ['required', 'integer', 'exists:deduction,id'],
            'month'           => ['required', 'integer', 'between:1,12'],
            'year'            => ['required', 'integer', 'between:2000,2100'],
            'schedule_type'   => ['nullable', Rule::in(['regular', 'weekly'])],
            'cutoff'          => ['required', 'integer', Rule::in($this->periodOptions((string) $request->input('schedule_type', 'regular')))],
        ]);
        $validated['schedule_type'] = $validated['schedule_type'] ?? 'regular';

        $dataset = $this->buildDataset($validated);

        $month  = str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT);
        $year   = (int) $validated['year'];
        $cutoff = (int) $validated['cutoff'];
        $scheduleType = (string) $validated['schedule_type'];
        $slug   = strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) ($dataset['meta']['contribution_name'] ?? 'contribution')));
        $slug   = trim($slug, '_') ?: 'contribution';

        $filename = "{$slug}_{$year}_{$month}_{$scheduleType}_period{$cutoff}.csv";

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded contribution report: branch=%s, department=%s, contribution=%s, month=%s, year=%s, cutoff=%s, mode=%s, file=%s.',
                $this->formatBranchReference(!empty($validated['branch_id']) ? (int) $validated['branch_id'] : null),
                $this->formatDepartmentReference(!empty($validated['department_id']) ? (int) $validated['department_id'] : null),
                $this->formatContributionReference((int) $validated['contribution_id']),
                $this->formatAuditValue($this->monthLabel((int) $validated['month'])),
                $this->formatAuditValue($year),
                $this->formatAuditValue($this->cutoffLabel($cutoff, $scheduleType)),
                $this->formatAuditValue($dataset['meta']['mode'] ?? 'contribution'),
                $this->formatAuditValue($filename)
            )
        );

        return Response::streamDownload(function () use ($dataset) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $headers = array_map(static fn ($column) => $column['label'], $dataset['columns']);
            fputcsv($out, $headers);

            foreach ($dataset['rows'] as $row) {
                if (($row['kind'] ?? '') === 'branch_header') {
                    $cells = array_fill(0, count($headers), '');
                    $cells[1] = $row['label'] ?? '';
                    fputcsv($out, $cells);
                    continue;
                }

                if (($row['kind'] ?? '') === 'subtotal') {
                    $cells = $this->csvEmptyCells($dataset['columns']);
                    $cells[2] = 'T O T A L';
                    foreach (($row['cells'] ?? []) as $key => $value) {
                        $index = $this->columnIndexByKey($dataset['columns'], $key);
                        if ($index !== null) {
                            $cells[$index] = $this->formatNumberForCsv($value);
                        }
                    }
                    fputcsv($out, $cells);
                    continue;
                }

                $cells = [];
                foreach ($dataset['columns'] as $column) {
                    $key = $column['key'];
                    $value = $row['cells'][$key] ?? '';
                    $cells[] = ($column['type'] ?? 'text') === 'amount'
                        ? $this->formatNumberForCsv($value)
                        : $value;
                }
                fputcsv($out, $cells);
            }

            if (!$dataset['meta']['grouped']) {
                fputcsv($out, []);
                $cells = $this->csvEmptyCells($dataset['columns']);
                $cells[2] = 'T O T A L';
                foreach (($dataset['totals'] ?? []) as $key => $value) {
                    $index = $this->columnIndexByKey($dataset['columns'], $key);
                    if ($index !== null) {
                        $cells[$index] = $this->formatNumberForCsv($value);
                    }
                }
                fputcsv($out, $cells);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildDataset(array $validated): array
    {
        $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $deptId   = !empty($validated['department_id']) ? (int) $validated['department_id'] : null;
        $contriId = (int) $validated['contribution_id'];
        $month    = (int) $validated['month'];
        $year     = (int) $validated['year'];
        $cutoff   = (int) $validated['cutoff'];
        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');

        $contribution = DeductionModel::query()
            ->select(['id', 'code', 'name', 'deductype', 'contritype', 'groupto'])
            ->findOrFail($contriId);

        // The deduction category determines whether this is withholding tax.
        // contritype only describes the monthly/semi-monthly calculation basis.
        $isWithholding = (int) $contribution->deductype === 4;
        $payType = $isWithholding ? 7 : 4;
        $isGroupedByBranch = !$isWithholding && $branchId === null && $deptId === null;

        $childContributions = $isWithholding
            ? collect()
            : DeductionModel::query()
                ->where('groupto', $contriId)
                ->orderBy('id', 'asc')
                ->get(['id', 'code', 'name']);

        $columns = $this->buildColumns($isWithholding, $childContributions);

        $baseRows = LegacyPayReleaseModel::query()
            ->from('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->where('pr.payid', $contriId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $cutoff)
            ->where('pr.paytype', $payType)
            ->tap(fn ($query) => $this->scopeCoverageType($query, $scheduleType))
            ->when($branchId, fn ($query) => $query->where('e.branch', $branchId))
            ->when($deptId, fn ($query) => $query->where('e.dept', $deptId))
            ->groupBy(
                'e.id',
                'e.branch',
                'b.name',
                'e.ecode',
                'e.sssno',
                'e.tin',
                'e.philno',
                'e.pagibigmid',
                'e.lname',
                'e.fname',
                'e.mname'
            )
            ->orderBy('b.name')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->selectRaw('
                e.id as employee_id,
                e.branch as branch_id,
                COALESCE(b.name, "") as branch_name,
                e.ecode,
                e.sssno,
                e.tin,
                e.philno,
                e.pagibigmid,
                e.lname,
                e.fname,
                e.mname,
                COALESCE(SUM(pr.eramt), 0) as employer_share,
                COALESCE(SUM(pr.eeamt), 0) as employee_share
            ')
            ->get();

        $childAmounts = $this->buildChildAmountsMap(
            $childContributions->pluck('id')->all(),
            $baseRows->pluck('employee_id')->all(),
            $month,
            $year,
            $cutoff,
            $scheduleType,
            $branchId,
            $deptId
        );

        $grandTotals = $this->emptyTotals($columns);
        $rows = [];

        if ($isGroupedByBranch) {
            $groupedRows = $baseRows->groupBy(fn ($row) => $row->branch_name ?: 'No Branch');

            foreach ($groupedRows as $branchName => $employees) {
                $rows[] = [
                    'kind'  => 'branch_header',
                    'label' => $branchName,
                ];

                $branchTotals = $this->emptyTotals($columns);
                $counter = 0;

                foreach ($employees as $employee) {
                    $counter++;
                    $cells = $this->buildEmployeeCells(
                        employee: $employee,
                        number: $counter,
                        deductType: (int) $contribution->deductype,
                        isWithholding: $isWithholding,
                        childContributions: $childContributions,
                        childAmounts: $childAmounts
                    );

                    $rows[] = [
                        'kind'  => 'data',
                        'cells' => $cells,
                    ];

                    $this->accumulateTotals($branchTotals, $cells);
                    $this->accumulateTotals($grandTotals, $cells);
                }

                $rows[] = [
                    'kind'  => 'subtotal',
                    'cells' => $branchTotals,
                ];
            }
        } else {
            $counter = 0;

            foreach ($baseRows as $employee) {
                $counter++;
                $cells = $this->buildEmployeeCells(
                    employee: $employee,
                    number: $counter,
                    deductType: (int) $contribution->deductype,
                    isWithholding: $isWithholding,
                    childContributions: $childContributions,
                    childAmounts: $childAmounts
                );

                $rows[] = [
                    'kind'  => 'data',
                    'cells' => $cells,
                ];

                $this->accumulateTotals($grandTotals, $cells);
            }
        }

        return [
            'meta' => [
                'mode'              => $isWithholding ? 'withholding' : 'contribution',
                'grouped'           => $isGroupedByBranch,
                'contribution_id'   => $contribution->id,
                'contribution_name' => $contribution->name,
                'deduct_type'       => (int) $contribution->deductype,
                'contri_type'       => (int) $contribution->contritype,
                'schedule_type'     => $scheduleType,
                'period'            => $cutoff,
                'period_label'      => $this->cutoffLabel($cutoff, $scheduleType),
            ],
            'columns' => $columns,
            'rows'    => $rows,
            'totals'  => $isGroupedByBranch ? [] : $grandTotals,
        ];
    }

    private function buildColumns(bool $isWithholding, $childContributions): array
    {
        $columns = [
            ['key' => 'no', 'label' => 'No.', 'type' => 'text', 'class' => 'text-center'],
            ['key' => 'id_number', 'label' => 'ID Number', 'type' => 'text'],
            ['key' => 'employee_name', 'label' => 'Name', 'type' => 'text'],
        ];

        if ($isWithholding) {
            $columns[] = ['key' => 'withholding_tax', 'label' => 'WithHolding Tax', 'type' => 'amount', 'class' => 'text-end'];
            return $columns;
        }

        $columns[] = ['key' => 'employer_share', 'label' => 'Employer', 'type' => 'amount', 'class' => 'text-end'];
        $columns[] = ['key' => 'employee_share', 'label' => 'Employee', 'type' => 'amount', 'class' => 'text-end'];
        $columns[] = ['key' => 'total', 'label' => 'Total', 'type' => 'amount', 'class' => 'text-end'];

        foreach ($childContributions as $child) {
            $columns[] = [
                'key'   => 'group_' . $child->id,
                'label' => $child->code,
                'type'  => 'amount',
                'class' => 'text-end',
            ];
        }

        return $columns;
    }

    private function buildChildAmountsMap(array $childIds, array $employeeIds, int $month, int $year, int $cutoff, string $scheduleType, ?int $branchId, ?int $deptId): array
    {
        if (empty($childIds) || empty($employeeIds)) {
            return [];
        }

        $rows = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->whereIn('pr.payid', $childIds)
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $cutoff)
            ->where('pr.paytype', 5)
            ->tap(fn ($query) => $this->scopeCoverageType($query, $scheduleType))
            ->when($branchId, fn ($query) => $query->where('e.branch', $branchId))
            ->when($deptId, fn ($query) => $query->where('e.dept', $deptId))
            ->groupBy('pr.emid', 'pr.payid')
            ->selectRaw('pr.emid as employee_id, pr.payid as payid, COALESCE(SUM(pr.eeamt), 0) as amount')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->employee_id][(int) $row->payid] = (float) $row->amount;
        }

        return $map;
    }

    private function buildEmployeeCells($employee, int $number, int $deductType, bool $isWithholding, $childContributions, array $childAmounts): array
    {
        $employeeId = (int) $employee->employee_id;
        $employeeShare = (float) $employee->employee_share;
        $employerShare = (float) $employee->employer_share;

        $cells = [
            'no'            => $number,
            'id_number'     => $this->resolveIdNumber($employee, $deductType),
            'employee_name' => $this->formatLegacyEmployeeName(
                (string) $employee->lname,
                (string) $employee->fname,
                (string) ($employee->mname ?? '')
            ),
        ];

        if ($isWithholding) {
            $cells['withholding_tax'] = $employeeShare;
            return $cells;
        }

        $cells['employer_share'] = $employerShare;
        $cells['employee_share'] = $employeeShare;
        $cells['total'] = $employerShare + $employeeShare;

        foreach ($childContributions as $child) {
            $cells['group_' . $child->id] = (float) ($childAmounts[$employeeId][$child->id] ?? 0);
        }

        return $cells;
    }

    private function resolveIdNumber($employee, int $deductType): string
    {
        return match ($deductType) {
            3 => (string) ($employee->sssno ?? ''),
            4 => (string) ($employee->tin ?? ''),
            2 => (string) ($employee->philno ?? ''),
            1 => (string) ($employee->pagibigmid ?? ''),
            default => (string) ($employee->ecode ?? ''),
        };
    }

    private function formatLegacyEmployeeName(string $lname, string $fname, string $mname = ''): string
    {
        $middleInitial = trim($mname) !== '' ? ' ' . strtoupper(substr(trim($mname), 0, 1)) . '.' : '';

        return strtoupper($lname) . ', ' . ucfirst(strtolower($fname)) . $middleInitial;
    }

    private function emptyTotals(array $columns): array
    {
        $totals = [];
        foreach ($columns as $column) {
            if (($column['type'] ?? 'text') === 'amount') {
                $totals[$column['key']] = 0;
            }
        }
        return $totals;
    }

    private function accumulateTotals(array &$totals, array $cells): void
    {
        foreach ($totals as $key => $value) {
            $totals[$key] += (float) ($cells[$key] ?? 0);
        }
    }

    private function csvEmptyCells(array $columns): array
    {
        return array_fill(0, count($columns), '');
    }

    private function columnIndexByKey(array $columns, string $key): ?int
    {
        foreach ($columns as $index => $column) {
            if (($column['key'] ?? null) === $key) {
                return $index;
            }
        }

        return null;
    }

    private function formatNumberForCsv($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function monthLabel(int $month): string
    {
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
            default => 'Unknown Month',
        };
    }

    private function periodOptions(string $scheduleType): array
    {
        return strtolower(trim($scheduleType)) === 'weekly' ? [1, 2, 3, 4, 5] : [1, 2, 3];
    }

    private function cutoffLabel(int $cutoff, string $scheduleType = 'regular'): string
    {
        if (strtolower(trim($scheduleType)) === 'weekly') {
            return match ($cutoff) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown Week',
            };
        }

        return match ($cutoff) {
            1 => '15th of the month',
            2 => '30th of the month',
            3 => '15th and 30th of the month',
            default => 'Unknown Cutoff',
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

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'All Branches';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            $this->formatAuditValue($branch?->name ?? 'Unknown')
        );
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'All Departments';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        return sprintf(
            'id=%d, name=%s',
            $departmentId,
            $this->formatAuditValue($department?->name ?? 'Unknown')
        );
    }

    private function formatContributionReference(int $contributionId): string
    {
        $contribution = DeductionModel::query()
            ->select('id', 'code', 'name')
            ->find($contributionId);

        return sprintf(
            'id=%d, code=%s, name=%s',
            $contributionId,
            $this->formatAuditValue($contribution?->code ?? 'Unknown'),
            $this->formatAuditValue($contribution?->name ?? 'Unknown')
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
            // do not break page if logging fails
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
