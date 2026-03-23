<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\System\LogHistory;
use App\Services\Payroll\PayrollSalaryGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollSalaryController extends Controller
{
    public function __construct(private PayrollSalaryGenerationService $payrollSalaryGenerationService)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $branches = ComBranch::query()->select('id', 'name')->orderBy('name')->get();
        $departments = DepartmentModel::query()->select('id', 'name')->orderBy('name')->get();

        $this->logHistory('View Generate Salary Page', 'View');

        return view('pages.transaction.payroll.salary', compact('branches', 'departments'));
    }

    public function load(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, false);
            $dataset = $this->payrollSalaryGenerationService->dataset($filters);

            $this->logHistory('Load Generate Salary: ' . json_encode($filters), 'View');

            return response()->json([
                'status' => true,
                'data' => [
                    'columns' => $dataset['columns'],
                    'list' => $dataset['rows'],
                    'grand_total' => $dataset['grand_total_text'],
                ],
            ]);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary load failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to load salary rows.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, true);
            $result = $this->payrollSalaryGenerationService->generate($filters);

            $this->logHistory('Generate Salary: ' . json_encode([
                'filters' => $filters,
                'result' => $result,
            ]), 'Create');

            return response()->json([
                'status' => true,
                'message' => sprintf(
                    'Payroll salary generated successfully for %d employee(s).',
                    (int) $result['employee_count']
                ),
            ]);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary generation failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Payroll generation failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function detail(Request $request): JsonResponse
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'column' => ['required', 'string'],
        ]);

        try {
            $filters = $this->validatedFilters($request, false);
            $filters['employee_id'] = (int) $request->employee_id;
            $column = (string) $request->column;

            $data = $this->payrollSalaryGenerationService->detail($filters, $column);

            return response()->json([
                'status' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary detail failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to load salary detail.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function breakdown(Request $request): JsonResponse
    {
        return $this->detail($request);
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request, false);
        $payload = $this->buildViewPayload($filters);
        $safeType = strtolower($type);

        $this->logHistory('Download Generate Salary: ' . json_encode([
            'type' => $safeType,
            'filters' => $filters,
        ]), 'Download');

        return match ($safeType) {
            'csv' => $this->downloadCsv($payload),
            'xls' => $this->downloadHtmlTable($payload, 'application/vnd.ms-excel', 'salary_' . $payload['file_stub'] . '.xls'),
            'word', 'doc' => $this->downloadHtmlTable($payload, 'application/msword', 'salary_' . $payload['file_stub'] . '.doc'),
            'pdf' => $this->downloadPdf($payload),
            default => abort(404),
        };
    }

    public function print(Request $request)
    {
        $filters = $this->validatedFilters($request, false);
        $payload = $this->buildViewPayload($filters);

        $this->logHistory('Print Generate Salary: ' . json_encode($filters), 'Print');

        return view('pages.transaction.payroll.salary_print', $payload + [
            'download_mode' => false,
            'auto_print' => true,
        ]);
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, false);
            $count = $this->payrollSalaryGenerationService->deleteGenerated($filters);

            $this->logHistory('Delete Generate Salary: ' . json_encode([
                'filters' => $filters,
                'deleted_count' => $count,
            ]), 'Delete');

            return response()->json([
                'status' => true,
                'message' => 'Generated salary rows deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary delete failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Delete failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function validatedFilters(Request $request, bool $includeBaseDates): array
    {
        $rules = [
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', 'in:1,2,3'],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
        ];

        if ($includeBaseDates) {
            $rules['base_date_from'] = ['required', 'date'];
            $rules['base_date_to'] = ['required', 'date', 'after_or_equal:base_date_from'];
            $rules['generate_branch'] = ['nullable', 'integer'];
            $rules['generate_department'] = ['nullable', 'integer'];
            $rules['generate_employee_id'] = ['nullable', 'integer'];
        } else {
            $rules['base_date_from'] = ['nullable', 'date'];
            $rules['base_date_to'] = ['nullable', 'date'];
            $rules['generate_branch'] = ['nullable', 'integer'];
            $rules['generate_department'] = ['nullable', 'integer'];
            $rules['generate_employee_id'] = ['nullable', 'integer'];
        }

        $validated = $request->validate($rules);

        return [
            'branch_id' => !empty($validated['generate_branch'])
                ? (int) $validated['generate_branch']
                : (!empty($validated['branch']) ? (int) $validated['branch'] : null),
            'department_id' => !empty($validated['generate_department'])
                ? (int) $validated['generate_department']
                : (!empty($validated['department']) ? (int) $validated['department'] : null),
            'employee_id' => !empty($validated['generate_employee_id'])
                ? (int) $validated['generate_employee_id']
                : (!empty($validated['employee_id']) ? (int) $validated['employee_id'] : null),
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'cutoff' => (int) $validated['cutoff'],
            'on_hold' => isset($validated['on_hold']) ? (int) $validated['on_hold'] : 0,
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
        ];
    }

    private function buildViewPayload(array $filters): array
    {
        $dataset = $this->payrollSalaryGenerationService->dataset($filters);
        [$from, $to] = $this->payrollSalaryGenerationService->resolveRange(
            $filters['month'],
            $filters['year'],
            $filters['cutoff'],
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null
        );

        $branchName = $filters['branch_id']
            ? (ComBranch::query()->where('id', $filters['branch_id'])->value('name') ?? 'Unknown Branch')
            : 'All Branch';

        $departmentName = $filters['department_id']
            ? (DepartmentModel::query()->where('id', $filters['department_id'])->value('name') ?? 'Unknown Department')
            : 'All Department';

        return [
            'columns' => $dataset['columns'],
            'rows' => $dataset['rows'],
            'grand_total' => $dataset['grand_total'],
            'grand_total_text' => $dataset['grand_total_text'],
            'month_label' => date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            'year' => $filters['year'],
            'cutoff' => $filters['cutoff'],
            'cutoff_label' => match ($filters['cutoff']) {
                1 => '15th of the Month',
                2 => '30th of the Month',
                3 => '15th & 30th of the Month',
                default => '',
            },
            'range_from' => $from,
            'range_to' => $to,
            'branch_name' => $branchName,
            'department_name' => $departmentName,
            'on_hold' => $filters['on_hold'],
            'file_stub' => sprintf('%04d_%02d_cutoff_%d_hold_%d', $filters['year'], $filters['month'], $filters['cutoff'], $filters['on_hold']),
        ];
    }

    private function downloadCsv(array $payload)
    {
        $filename = 'salary_' . $payload['file_stub'] . '.csv';

        return response()->streamDownload(function () use ($payload) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['Generate Salary']);
            fputcsv($out, ['Branch', $payload['branch_name']]);
            fputcsv($out, ['Department', $payload['department_name']]);
            fputcsv($out, ['Month', $payload['month_label']]);
            fputcsv($out, ['Year', $payload['year']]);
            fputcsv($out, ['Cutoff', $payload['cutoff_label']]);
            fputcsv($out, ['On Hold', $payload['on_hold'] ? 'Yes' : 'No']);
            fputcsv($out, ['Range', $payload['range_from'] . ' to ' . $payload['range_to']]);
            fputcsv($out, []);

            $header = ['No.', 'Name'];
            foreach ($payload['columns'] as $column) {
                $header[] = $column['label'];
            }
            $header[] = 'Total';
            fputcsv($out, $header);

            foreach ($payload['rows'] as $row) {
                $line = [$row['no'], $row['employee_name']];
                foreach ($payload['columns'] as $column) {
                    $line[] = number_format((float) ($row['amounts'][$column['key']] ?? 0), 2, '.', '');
                }
                $line[] = number_format((float) ($row['total'] ?? 0), 2, '.', '');
                fputcsv($out, $line);
            }

            $footer = array_fill(0, count($payload['columns']) + 1, '');
            $footer[0] = 'Grand Total';
            $footer[] = number_format((float) $payload['grand_total'], 2, '.', '');
            fputcsv($out, $footer);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadHtmlTable(array $payload, string $contentType, string $filename)
    {
        $html = view('pages.transaction.payroll.salary_print', $payload + [
            'download_mode' => true,
            'auto_print' => false,
        ])->render();

        return response($html)
            ->header('Content-Type', $contentType . '; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    private function downloadPdf(array $payload)
    {
        if (class_exists('Dompdf\\Dompdf')) {
            $html = view('pages.transaction.payroll.salary_print', $payload + [
                'download_mode' => true,
                'auto_print' => false,
            ])->render();

            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return response($dompdf->output())
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
        }

        $html = view('pages.transaction.payroll.salary_print', $payload + [
            'download_mode' => true,
            'auto_print' => false,
        ])->render();

        return response($html)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
    }

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => $activity,
                'logdate' => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
            // keep silent to match project pattern
        }
    }
}
