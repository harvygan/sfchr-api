<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\PayrollUbReplenishmentSetting;
use App\Services\Report\PayrollUbReplenishmentWorkbookService;
use App\Services\Report\PayrollLetterReportDataService;
use App\Services\Report\PayrollLetterLayoutSpec;
use App\Services\Report\PayrollLetterTemplateWorkbookService;
use App\Services\Report\ReportExportSettingsService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Barryvdh\DomPDF\Facade\Pdf;

class PayrollController extends Controller
{
    private const MODULE_KEY = 'payroll_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PayrollUbReplenishmentWorkbookService $ubReplenishmentWorkbookService,
        private readonly PayrollLetterReportDataService $payrollLetterData,
        private readonly PayrollLetterTemplateWorkbookService $payrollLetterWorkbook,
        private readonly ReportExportSettingsService $reportSettings
    ) {
        $this->middleware('permission:report payroll view')->only([
            'index',
            'periods',
            'coverageRuns',
            'list',
            'printUbReplenishment',
        ]);

        $this->middleware('permission:report download payroll view')->only([
            'download',
            'downloadUbReplenishment',
        ]);

        $this->middleware('permission:report payroll ub replenishment settings manage')->only([
            'ubReplenishmentSettings',
            'saveUbReplenishmentSettings',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $departments = DB::table('comoffice')
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->writeActivityLog(
            activity: 'Viewed payroll report page for payroll summary review and CSV export.'
        );

        return view('pages.report.payroll', compact('branches', 'departments'));
    }

    public function periods(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
        ]);

        $month = (int) $validated['month'];
        $year  = (int) $validated['year'];
        $coverageType = $validated['payroll_coverage_type'] ?? 'cutoff';
        $isWeekly = $coverageType === 'weekly';
        $periodOptions = $isWeekly
            ? [
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
            ]
            : [
                1 => '15th of the Month',
                2 => '30th of the Month',
                3 => '15th & 30th of the Month',
            ];

        // Period choices are payroll configuration, not proof that a
        // released run exists. The available-run selector below handles
        // whether the selected month/period has released data.
        $rows = collect($periodOptions)
            ->map(static fn (string $title, int $id): array => [
                'id' => $id,
                'title' => $title,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $payload = $this->buildPayload($request);

        return response()->json([
            'success' => true,
            'data'    => $payload,
        ]);
    }

    public function coverageRuns(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'period_id' => ['required', 'integer'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
        ]);

        $requestedCoverageType = $validated['payroll_coverage_type'] ?? 'cutoff';

        $hasCoverageColumns = Schema::hasColumn('payrelease', 'payroll_coverage_type')
            && Schema::hasColumn('payrelease', 'payroll_coverage_from')
            && Schema::hasColumn('payrelease', 'payroll_coverage_to');

        if (! $hasCoverageColumns) {
            return response()->json([
                'success' => true,
                'data' => [[
                    'type' => 'cutoff',
                    'from' => null,
                    'to' => null,
                    'employee_count' => 0,
                    'label' => 'Regular Cut-Off',
                ]],
            ]);
        }

        $normalizedCoverageType = "CASE
                WHEN LOWER(TRIM(COALESCE(payroll_coverage_type, ''))) IN ('weekly', 'custom')
                    THEN LOWER(TRIM(payroll_coverage_type))
                ELSE 'cutoff'
            END";
        $normalizedCoverageFrom = "CASE
                WHEN NULLIF(TRIM(payroll_coverage_from), '') IS NULL THEN NULL
                ELSE payroll_coverage_from
            END";
        $normalizedCoverageTo = "CASE
                WHEN NULLIF(TRIM(payroll_coverage_to), '') IS NULL THEN NULL
                ELSE payroll_coverage_to
            END";

        $normalizedRuns = DB::table('payrelease')
            ->where('lmnth', (int) $validated['month'])
            ->where('lyr', (int) $validated['year'])
            ->where('payprd', (int) $validated['period_id'])
            ->where('onhold', (int) ($validated['on_hold'] ?? 0))
            ->select([
                'emid',
                DB::raw($normalizedCoverageType . ' as coverage_type'),
                DB::raw($normalizedCoverageFrom . ' as coverage_from'),
                DB::raw($normalizedCoverageTo . ' as coverage_to'),
            ]);

        if ($requestedCoverageType === 'weekly') {
            $normalizedRuns->whereRaw("LOWER(TRIM(COALESCE(payroll_coverage_type, ''))) = 'weekly'");
        } else {
            $normalizedRuns->where(function ($scope) {
                $scope->whereNull('payroll_coverage_type')
                    ->orWhereRaw("LOWER(TRIM(COALESCE(payroll_coverage_type, ''))) IN ('cutoff', 'custom', '')");
            });
        }

        $runs = DB::query()
            ->fromSub($normalizedRuns, 'normalized_payroll_runs')
            ->groupBy('coverage_type', 'coverage_from', 'coverage_to')
            ->get([
                'coverage_type as payroll_coverage_type',
                'coverage_from as payroll_coverage_from',
                'coverage_to as payroll_coverage_to',
                DB::raw('COUNT(DISTINCT emid) as employee_count'),
            ])
            ->map(function ($row): array {
                $type = strtolower(trim((string) ($row->payroll_coverage_type ?: 'cutoff')));
                // Custom is a legacy storage value. Present it as Regular
                // Cut-Off while retaining its exact date basis.
                $type = $type === 'custom' ? 'cutoff' : $type;
                $type = in_array($type, ['cutoff', 'weekly'], true) ? $type : 'cutoff';
                $from = $row->payroll_coverage_from !== null ? (string) $row->payroll_coverage_from : null;
                $to = $row->payroll_coverage_to !== null ? (string) $row->payroll_coverage_to : null;
                $employeeCount = (int) $row->employee_count;
                $label = $type === 'cutoff' && $from !== null && $to !== null
                    ? sprintf(
                        'Regular Cut-Off: %s - %s (%d employees)',
                        Carbon::parse($from)->format('M j, Y'),
                        Carbon::parse($to)->format('M j, Y'),
                        $employeeCount
                    )
                    : ($type === 'cutoff'
                        ? 'Regular Cut-Off (' . $employeeCount . ' employees)'
                        : sprintf(
                            '%s: %s - %s (%d employees)',
                            $this->coverageLabel($type),
                            Carbon::parse($from)->format('M j, Y'),
                            Carbon::parse($to)->format('M j, Y'),
                            $employeeCount
                        ));

                return [
                    'type' => $type,
                    'from' => $from,
                    'to' => $to,
                    'employee_count' => $employeeCount,
                    'label' => $label,
                ];
            })
            ->sortBy([
                ['employee_count', 'desc'],
                ['to', 'desc'],
                ['from', 'desc'],
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => $runs,
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($request);

        $month    = $filters['month'];
        $year     = $filters['year'];
        $periodId = $filters['period_id'];

        $periodTitle = DB::table('payperiordrec')
            ->where('id', $periodId)
            ->value('title') ?? 'Payroll';

        $filename = sprintf('payroll_%d_%02d_%d.csv', $year, $month, $periodId);

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payroll report CSV: month=' . $this->monthName($month)
            . ' ' . $year
            . ', period=id=' . $periodId . ', title=' . $periodTitle
            . ', branch=' . $this->formatBranchReference($filters['branch_id'])
            . ', department=' . $this->formatDepartmentReference($filters['department_id'])
            . ', on_hold=' . $this->formatOnHoldLabel($filters['on_hold'])
            . ', coverage=' . $this->coverageLabel($filters['payroll_coverage_type'])
            . (($filters['payroll_coverage_type'] !== 'cutoff') ? ', from=' . ($filters['base_date_from'] ?? 'N/A') . ', to=' . ($filters['base_date_to'] ?? 'N/A') : '')
            . '.'
        );

        return response()->streamDownload(function () use ($payload, $periodTitle, $month, $year, $filters) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Payroll Report']);
            fputcsv($out, ['Month', $this->monthName($month)]);
            fputcsv($out, ['Year', $year]);
            fputcsv($out, ['Period', $periodTitle]);
            fputcsv($out, ['Coverage Type', $this->coverageLabel($filters['payroll_coverage_type'])]);
            if ($filters['payroll_coverage_type'] !== 'cutoff') {
                fputcsv($out, ['Coverage From', $filters['base_date_from'] ?? '']);
                fputcsv($out, ['Coverage To', $filters['base_date_to'] ?? '']);
            }
            fputcsv($out, []);

            $header = ['No.', 'ID', 'Acct #', 'Name'];
            foreach ($payload['columns'] as $col) {
                $header[] = $col['name'];
            }
            fputcsv($out, $header);

            foreach ($payload['rows'] as $row) {
                $line = [
                    $row['no'],
                    $row['employee_code'],
                    $row['acct_no'],
                    $row['employee_name'],
                ];

                foreach ($payload['columns'] as $col) {
                    if ($col['key'] === 'total_deduction') {
                        $line[] = number_format((float) ($row['total_deduction'] ?? 0), 2, '.', '');
                    } elseif ($col['key'] === 'total') {
                        $line[] = number_format((float) ($row['total'] ?? 0), 2, '.', '');
                    } else {
                        $line[] = number_format((float) ($row['cells'][$col['key']] ?? 0), 2, '.', '');
                    }
                }

                fputcsv($out, $line);
            }

            $totalLine = ['', '', '', 'Total'];
            foreach ($payload['columns'] as $col) {
                $totalLine[] = number_format((float) ($payload['totals'][$col['key']] ?? 0), 2, '.', '');
            }
            fputcsv($out, $totalLine);

            fputcsv($out, []);
            foreach ($payload['expenses'] as $expense) {
                fputcsv($out, [
                    $expense['label'],
                    number_format((float) $expense['amount'], 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadPayrollLetter(Request $request): BinaryFileResponse
    {
        $payload = $this->payrollLetterPayload($request);
        $file = $this->payrollLetterWorkbook->create($payload);
        return response()->download($file, 'Payroll_Approval_Letter_' . $payload['period_slug'] . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    public function downloadPayrollLetterPdf(Request $request)
    {
        return Pdf::loadView('pages.report.exports.payroll_letter', $this->payrollLetterPayload($request))->setPaper('letter', 'portrait')->download('payroll_approval_letter.pdf');
    }

    private function payrollLetterPayload(Request $request): array
    {
        $filters = $this->validatedFilters($request);
        $data = $this->payrollLetterData->build($filters);
        $settings = $this->reportSettings->resolve(ReportExportSettingsService::PAYROLL_LETTER, $filters['branch_id']);
        $settings['logo_data_uri'] = $this->payrollLetterLogoDataUri($settings);
        $period = $this->monthName($filters['month']) . ' ' . $filters['year'] . ' / period ' . $filters['period_id'];
        if ($data['employee_count'] === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payroll' => 'No qualifying bank-credit employees were found for the selected payroll run.']);
        }
        $placeholders = ['company_name' => $settings['company_name'] ?? '', 'branch' => $filters['branch_id'] ?? '', 'period' => $period, 'month' => $this->monthName($filters['month']), 'year' => $filters['year'], 'date' => now()->format('F j, Y'), 'coverage_from' => $filters['base_date_from'] ?? '', 'coverage_to' => $filters['base_date_to'] ?? ''];
        $subject = $this->reportSettings->interpolate($settings['subject'] ?? ($settings['report_title'] ?? ''), $placeholders);
        $body = $this->reportSettings->interpolate($settings['body'] ?? '', $placeholders);
        $letterDateValue = $filters['base_date_to'] ?? sprintf('%04d-%02d-%02d', $filters['year'], $filters['month'], $filters['period_id'] === 1 ? 15 : Carbon::create($filters['year'], $filters['month'], 1)->endOfMonth()->day);
        $letterDate = Carbon::parse($letterDateValue)->format('F j, Y');
        $periodSlug = sprintf('%04d-%02d-period-%d', $filters['year'], $filters['month'], $filters['period_id']);
        return array_merge($data, ['settings' => $settings, 'period' => $period, 'period_slug' => $periodSlug, 'letter_date' => $letterDate, 'subject' => $subject, 'body' => $body, 'thru' => $settings['bank_payment_label'] ?? ($settings['payment_channel'] ?? 'ATM'), 'layout' => PayrollLetterLayoutSpec::definition()]);
    }

    private function payrollLetterLogoDataUri(array $settings): ?string
    {
        if (! ($settings['show_logo'] ?? true)) {
            return null;
        }

        $path = $settings['logo_path'] ?? null;
        if (! $path || ! Storage::disk('public')->exists($path)) {
            $fallback = public_path('images/company-logo/dgi logo.png');
            $path = is_file($fallback) ? $fallback : null;
        } else {
            $path = Storage::disk('public')->path($path);
        }

        if (! $path || ! is_readable($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    public function downloadUbReplenishment(Request $request): BinaryFileResponse
    {
        ['filters' => $filters, 'payload' => $payload] = $this->buildUbReplenishmentPayload($request);

        $coverageSuffix = $filters['payroll_coverage_type'] === 'cutoff'
            ? 'cutoff'
            : $filters['payroll_coverage_type'] . '_' . str_replace('-', '', (string) $filters['base_date_from'])
                . '_' . str_replace('-', '', (string) $filters['base_date_to']);
        $filename = sprintf(
            'ub_replenishment_%04d_%02d_period_%d_%s.xlsx',
            $filters['year'],
            $filters['month'],
            $filters['period_id'],
            $coverageSuffix
        );

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded UB replenishment XLSX: month=' . $this->monthName($filters['month'])
                . ' ' . $filters['year']
                . ', period=id=' . $filters['period_id']
                . ', branch=' . $this->formatBranchReference($filters['branch_id'])
                . ', department=' . $this->formatDepartmentReference($filters['department_id'])
                . ', on_hold=' . $this->formatOnHoldLabel($filters['on_hold'])
                . ', coverage=' . $this->coverageLabel($filters['payroll_coverage_type'])
                . ', eligible_bank_records=' . count($payload['rows'])
                . ', transfer_total=' . number_format((float) $payload['payroll_total'], 2, '.', '') . '.'
        );

        $file = $this->ubReplenishmentWorkbookService->create($payload);

        return response()->download($file, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ])->deleteFileAfterSend(true);
    }

    public function printUbReplenishment(Request $request): View
    {
        ['filters' => $filters, 'payload' => $payload] = $this->buildUbReplenishmentPayload($request);

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed UB replenishment: month=' . $this->monthName($filters['month'])
                . ' ' . $filters['year']
                . ', period=id=' . $filters['period_id']
                . ', coverage=' . $this->coverageLabel($filters['payroll_coverage_type'])
                . ', eligible_bank_records=' . count($payload['rows'])
                . ', transfer_total=' . number_format((float) $payload['payroll_total'], 2, '.', '') . '.'
        );

        return view('pages.report.payroll_ub_replenishment_print', $payload);
    }

    public function ubReplenishmentSettings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->payrollUbReplenishmentSettings(),
        ]);
    }

    public function saveUbReplenishmentSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'prepared_by_name' => ['nullable', 'string', 'max:255'],
            'prepared_by_position' => ['nullable', 'string', 'max:255'],
            'released_by_name' => ['nullable', 'string', 'max:255'],
            'released_by_position' => ['nullable', 'string', 'max:255'],
            'reviewed_by_name' => ['nullable', 'string', 'max:255'],
            'reviewed_by_position' => ['nullable', 'string', 'max:255'],
            'approved_by_name' => ['nullable', 'string', 'max:255'],
            'approved_by_position' => ['nullable', 'string', 'max:255'],
            'show_hold_salary_row' => ['nullable', 'boolean'],
        ]);

        if (! Schema::hasTable('payroll_ub_replenishment_settings')) {
            return response()->json([
                'success' => false,
                'message' => 'Please run the UB replenishment settings migration first.',
            ], 422);
        }

        $validated['show_hold_salary_row'] = $request->boolean('show_hold_salary_row');
        $existing = PayrollUbReplenishmentSetting::query()->first();
        $setting = PayrollUbReplenishmentSetting::query()->updateOrCreate(
            ['id' => $existing?->id ?? 1],
            array_merge($validated, [
                'created_by' => $existing?->created_by ?: $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ])
        );

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Updated UB replenishment workbook and print settings.'
        );

        return response()->json([
            'success' => true,
            'message' => 'UB replenishment settings saved.',
            'data' => $this->normalizeUbReplenishmentSettings($setting->toArray()),
        ]);
    }

    private function buildPayload(Request $request): array
    {
        $filters = $this->validatedFilters($request);

        $employees = $this->employeeBatch($filters);
        $columns   = $this->buildColumns(
            $filters
        );

        if ($employees->isEmpty()) {
            return [
                'columns'  => $columns,
                'rows'     => [],
                'totals'   => $this->emptyTotals($columns),
                'expenses' => [
                    ['label' => 'EXPENSE - SALARIES & WAGES', 'amount' => 0],
                    ['label' => 'EXPENSE - STAFF BENEFIT (OTHERS)', 'amount' => 0],
                ],
            ];
        }

        $amountMap = $this->amountMap($filters, $employees->pluck('employee_id')->all());
        $employees = $employees
            ->filter(static fn (array $employee): bool => isset($amountMap[(int) $employee['employee_id']]))
            ->values();
        $rows      = [];
        $totals    = $this->emptyTotals($columns);
        $index     = 1;

        foreach ($employees as $employee) {
            $employeeId     = (int) $employee['employee_id'];
            $employeeCells  = [];
            $salaryTotal    = 0.0;
            $benefitTotal   = 0.0;
            $deductionTotal = 0.0;

            foreach ($columns as $column) {
                $key = $column['key'];

                if (in_array($key, ['total_deduction', 'total'], true)) {
                    continue;
                }

                $amount = 0.0;

                if ($key === 'salary') {
                    $amount = (float) ($amountMap[$employeeId][1][0] ?? 0);
                    $salaryTotal += $amount;
                } else {
                    $payType = (int) ($column['paytype'] ?? 0);
                    $payId   = (int) ($column['payid'] ?? 0);
                    $amount  = (float) ($amountMap[$employeeId][$payType][$payId] ?? 0);

                    if (in_array($payType, [2, 3], true)) {
                        $benefitTotal += $amount;
                    } elseif (in_array($payType, [4, 5, 6, 7], true)) {
                        $deductionTotal += $amount;
                    }
                }

                $amount = round($amount, 2);
                $employeeCells[$key] = $amount;
                $totals[$key] += $amount;
            }

            $totalDeduction = round($deductionTotal, 2);
            $total          = round(($salaryTotal + $benefitTotal) - $deductionTotal, 2);

            $totals['total_deduction'] += $totalDeduction;
            $totals['total'] += $total;

            $rows[] = [
                'no'              => $index++,
                'employee_id'     => $employeeId,
                'employee_code'   => $employee['employee_code'],
                'acct_no'         => $employee['acct_no'],
                'employee_name'   => $employee['employee_name'],
                'department'      => $employee['department'],
                'position'        => $employee['position'],
                'cells'           => $employeeCells,
                'total_deduction' => $totalDeduction,
                'total'           => $total,
            ];
        }

        foreach ($totals as $key => $value) {
            $totals[$key] = round((float) $value, 2);
        }

        $expenseSalary = round((float) ($totals['salary'] ?? 0), 2);
        $expenseBenefits = round((float) collect($columns)
            ->filter(static fn (array $column) => ($column['kind'] ?? null) === 'benefit')
            ->sum(static fn (array $column) => (float) ($totals[$column['key']] ?? 0)), 2);

        return [
            'columns'  => $columns,
            'rows'     => $rows,
            'totals'   => $totals,
            'expenses' => [
                ['label' => 'EXPENSE - SALARIES & WAGES', 'amount' => $expenseSalary],
                ['label' => 'EXPENSE - STAFF BENEFIT (OTHERS)', 'amount' => $expenseBenefits],
            ],
        ];
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
            'period_id'     => ['required', 'integer'],
            'on_hold'       => ['nullable', 'integer', 'in:0,1'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'base_date_from' => ['nullable', 'date'],
            'base_date_to' => ['nullable', 'date', 'after_or_equal:base_date_from'],
        ]);

        $coverageType = $validated['payroll_coverage_type'] ?? 'cutoff';

        if (in_array($coverageType, ['weekly', 'custom'], true)) {
            $request->validate([
                'base_date_from' => ['required', 'date'],
                'base_date_to' => ['required', 'date', 'after_or_equal:base_date_from'],
            ]);
        }

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'month'         => (int) $validated['month'],
            'year'          => (int) $validated['year'],
            'period_id'     => (int) $validated['period_id'],
            'on_hold'       => (int) ($validated['on_hold'] ?? 0),
            'payroll_coverage_type' => $coverageType,
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
        ];
    }

    private function employeeBatch(array $filters): Collection
    {
        return DB::table('employee as e')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->where('e.emrem', 1)
            ->where('es.ohs', $filters['on_hold'])
            ->when($filters['branch_id'], static function ($query, $branchId) {
                $query->where('e.branch', $branchId);
            })
            ->when($filters['department_id'], static function ($query, $departmentId) {
                $query->where('e.dept', $departmentId);
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'e.id as employee_id',
                'e.ecode as employee_code',
                'e.bankacc as acct_no',
                'd.name as department_name',
                'p.title as position_title',
                'e.lname',
                'e.fname',
                'e.mname',
            ])
            ->map(function ($row) {
                return [
                    'employee_id'   => (int) $row->employee_id,
                    'employee_code' => $row->employee_code ?? '',
                    'acct_no'       => $row->acct_no ?? '',
                    'department'    => $row->department_name ?? 'Unassigned',
                    'position'      => $row->position_title ?? '',
                    'employee_name' => $this->formatEmployeeName(
                        $row->lname ?? '',
                        $row->fname ?? '',
                        $row->mname ?? ''
                    ),
                ];
            })
            ->values();
    }

    /** @return array<string, mixed> */
    private function payrollUbReplenishmentSettings(): array
    {
        if (! Schema::hasTable('payroll_ub_replenishment_settings')) {
            return $this->defaultUbReplenishmentSettings();
        }

        $setting = PayrollUbReplenishmentSetting::query()->first();

        return $this->normalizeUbReplenishmentSettings($setting?->toArray() ?? []);
    }

    /** @return array<string, mixed> */
    private function defaultUbReplenishmentSettings(): array
    {
        return [
            'company_name' => 'A&D GROUP INCORPORATED',
            'prepared_by_name' => 'MA. SOCORRO G. SOBERANO, RPm',
            'prepared_by_position' => 'HR/PAYROLL - TEAM LEAD',
            'released_by_name' => 'ERICKA C. VILLANUEVA',
            'released_by_position' => 'TREASURY & FINANCE - TEAM LEAD',
            'reviewed_by_name' => 'ATTY. ALYSSA L. DANICA TAN, CPA',
            'reviewed_by_position' => 'ADGI CHO - MANAGING DIRECTOR',
            'approved_by_name' => 'AR. ARMANDO S. TAN/MS EDINA L. TAN',
            'approved_by_position' => 'PRESIDENT/VICE PRESIDENT',
            'show_hold_salary_row' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function normalizeUbReplenishmentSettings(array $settings): array
    {
        $normalized = array_merge($this->defaultUbReplenishmentSettings(), $settings);
        $normalized['show_hold_salary_row'] = (bool) $normalized['show_hold_salary_row'];

        return $normalized;
    }

    /** @return array{filters: array<string, mixed>, payload: array<string, mixed>} */
    private function buildUbReplenishmentPayload(Request $request): array
    {
        $filters = $this->validatedFilters($request);
        $payroll = $this->buildPayload($request);
        $rows = collect($payroll['rows'])
            ->filter(static fn (array $row): bool => trim((string) ($row['acct_no'] ?? '')) !== ''
                && (float) ($row['total'] ?? 0) > 0)
            ->sortBy([
                ['department', 'asc'],
                ['employee_name', 'asc'],
            ], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
        $settings = $this->payrollUbReplenishmentSettings();
        $payrollTotal = round((float) collect($rows)->sum('total'), 2);

        return [
            'filters' => $filters,
            'payload' => array_merge($settings, [
                'period_label' => $this->ubPeriodLabel($filters),
                'on_hold' => $filters['on_hold'],
                'rows' => $rows,
                'payroll_total' => $payrollTotal,
                'regular_salary_total' => $filters['on_hold'] === 0 ? $payrollTotal : 0.0,
                'hold_salary_total' => $filters['on_hold'] === 1 ? $payrollTotal : 0.0,
            ]),
        ];
    }

    private function ubPeriodLabel(array $filters): string
    {
        if ($filters['payroll_coverage_type'] !== 'cutoff'
            && $filters['base_date_from'] !== null
            && $filters['base_date_to'] !== null) {
            return $this->formatDateRange($filters['base_date_from'], $filters['base_date_to']);
        }

        $year = $filters['year'];
        $month = $filters['month'];
        $lastDay = Carbon::create($year, $month, 1)->endOfMonth()->day;
        [$startDay, $endDay] = match ($filters['period_id']) {
            1 => [1, 15],
            2 => [16, $lastDay],
            default => [1, $lastDay],
        };

        return $this->formatDateRange(
            sprintf('%04d-%02d-%02d', $year, $month, $startDay),
            sprintf('%04d-%02d-%02d', $year, $month, $endDay)
        );
    }

    private function formatDateRange(string $from, string $to): string
    {
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);

        if ($start->year === $end->year && $start->month === $end->month) {
            return $start->format('F j') . '-' . $end->format('j, Y');
        }

        return $start->format('F j, Y') . ' - ' . $end->format('F j, Y');
    }

    private function amountMap(array $filters, array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $rowsQuery = DB::table('payrelease as pr')
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold']);

        $this->applyCoverageScope($rowsQuery, $filters, 'pr');

        $rows = $rowsQuery
            ->groupBy('pr.emid', 'pr.paytype', 'pr.payid')
            ->get([
                'pr.emid',
                'pr.paytype',
                'pr.payid',
                DB::raw('SUM(COALESCE(pr.eeamt,0)) as amount'),
            ]);

        $map = [];

        foreach ($rows as $row) {
            $employeeId = (int) $row->emid;
            $payType    = (int) $row->paytype;
            $payId      = $payType === 1 ? 0 : (int) $row->payid;
            $amount     = round((float) $row->amount, 2);

            if (!isset($map[$employeeId])) {
                $map[$employeeId] = [];
            }

            if (!isset($map[$employeeId][$payType])) {
                $map[$employeeId][$payType] = [];
            }

            $map[$employeeId][$payType][$payId] = ($map[$employeeId][$payType][$payId] ?? 0) + $amount;
        }

        return $map;
    }

    private function buildColumns(array $filters): array
    {
        $payTypesQuery = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold'])
            ->when($filters['branch_id'], static function ($query, $value) {
                $query->where('e.branch', $value);
            })
            ->when($filters['department_id'], static function ($query, $value) {
                $query->where('e.dept', $value);
            });

        $this->applyCoverageScope($payTypesQuery, $filters, 'pr');

        $payTypes = $payTypesQuery
            ->groupBy('pr.paytype')
            ->orderBy('pr.paytype')
            ->pluck('pr.paytype')
            ->map(static fn ($value) => (int) $value)
            ->values();

        $benefitNames = DB::table('benefit')
            ->pluck('name', 'id')
            ->mapWithKeys(static fn ($name, $id) => [(int) $id => $name])
            ->all();

        $deductionNames = DB::table('deduction')
            ->pluck('name', 'id')
            ->mapWithKeys(static fn ($name, $id) => [(int) $id => $name])
            ->all();

        $columns = [];

        foreach ($payTypes as $payType) {
            if ($payType === 1) {
                $columns[] = [
                    'key'     => 'salary',
                    'name'    => 'Salary',
                    'kind'    => 'salary',
                    'paytype' => 1,
                    'payid'   => 0,
                ];
                continue;
            }

            $payIdsQuery = DB::table('payrelease as pr')
                ->join('employee as e', 'e.id', '=', 'pr.emid')
                ->where('pr.lmnth', $filters['month'])
                ->where('pr.lyr', $filters['year'])
                ->where('pr.payprd', $filters['period_id'])
                ->where('pr.paytype', $payType)
                ->when($filters['branch_id'], static function ($query, $value) {
                    $query->where('e.branch', $value);
                })
                ->when($filters['department_id'], static function ($query, $value) {
                    $query->where('e.dept', $value);
                });

            $this->applyCoverageScope($payIdsQuery, $filters, 'pr');

            $payIds = $payIdsQuery
                ->groupBy('pr.payid')
                ->orderBy('pr.payid')
                ->pluck('pr.payid')
                ->map(static fn ($value) => (int) $value)
                ->values();

            foreach ($payIds as $payId) {
                $key = 'p' . $payType . '_' . $payId;

                if (in_array($payType, [2, 3], true)) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $benefitNames[$payId] ?? ('Benefit #' . $payId),
                        'kind'    => 'benefit',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                    continue;
                }

                if (in_array($payType, [4, 5, 6, 7], true)) {
                    $columns[] = [
                        'key'     => $key,
                        'name'    => $deductionNames[$payId] ?? ('Deduction #' . $payId),
                        'kind'    => 'deduction',
                        'paytype' => $payType,
                        'payid'   => $payId,
                    ];
                }
            }
        }

        $columns[] = [
            'key'     => 'total_deduction',
            'name'    => 'Total Deduction',
            'kind'    => 'computed',
            'paytype' => 0,
            'payid'   => 0,
        ];

        $columns[] = [
            'key'     => 'total',
            'name'    => 'Total',
            'kind'    => 'computed',
            'paytype' => 0,
            'payid'   => 0,
        ];

        return $columns;
    }

    private function applyCoverageScope($query, array $filters, string $alias = 'payrelease'): void
    {
        if (!Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        $coverageType = $filters['payroll_coverage_type'] ?? 'cutoff';

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($alias, $filters) {
                $scope->where(function ($regular) use ($alias) {
                    $regular->whereNull("{$alias}.payroll_coverage_type")
                        ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                });

                if (
                    !empty($filters['base_date_from'])
                    && !empty($filters['base_date_to'])
                    && Schema::hasColumn('payrelease', 'payroll_coverage_from')
                    && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                ) {
                    $scope->orWhere(function ($legacy) use ($alias, $filters) {
                        $legacy
                            ->where("{$alias}.payroll_coverage_type", 'custom')
                            ->where("{$alias}.payroll_coverage_from", $filters['base_date_from'])
                            ->where("{$alias}.payroll_coverage_to", $filters['base_date_to']);
                    });
                }
            });

            return;
        }

        $query->where("{$alias}.payroll_coverage_type", $coverageType);

        if (!empty($filters['base_date_from']) && Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $query->where("{$alias}.payroll_coverage_from", $filters['base_date_from']);
        }

        if (!empty($filters['base_date_to']) && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where("{$alias}.payroll_coverage_to", $filters['base_date_to']);
        }
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cut-Off',
        };
    }

    private function emptyTotals(array $columns): array
    {
        $totals = [];

        foreach ($columns as $column) {
            $totals[$column['key']] = 0;
        }

        return $totals;
    }

    private function formatEmployeeName(string $lname, string $fname, string $mname): string
    {
        $lname = strtoupper(trim($lname));
        $fname = ucfirst(strtolower(trim($fname)));
        $mname = trim($mname);
        $middleInitial = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($lname . ', ' . $fname . $middleInitial);
    }

    private function monthName(int $month): string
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
            default => '',
        };
    }

    private function formatBranchReference(?int $branchId): string
    {
        if (! $branchId) {
            return 'All branches';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        return 'id=' . $branchId . ', name=' . ($branch?->name ?? 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if (! $departmentId) {
            return 'All departments';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        return 'id=' . $departmentId . ', name=' . ($department?->name ?? 'Unknown');
    }

    private function formatOnHoldLabel(int $onHold): string
    {
        return $onHold === 1 ? 'Yes' : 'No';
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Do not break payroll page if logging fails.
        }
    }
}
