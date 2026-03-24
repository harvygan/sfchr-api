<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\System\LogHistory;
use App\Services\Payroll\OtherBenefitsGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OtherBenefitsController extends Controller
{
    
    public function __construct(private OtherBenefitsGenerationService $generationService)
    {

        $this->middleware('permission:view payroll other benefits')->only([
            'index',
            'branches',
            'departments',
            'load',
        ]);

        $this->middleware('permission:create payroll other benefits')->only([
            'store',
        ]);

        $this->middleware('permission:download payroll other benefits')->only([
            'download',
        ]);

        $this->middleware('permission:print payroll other benefits')->only([
            'print',
        ]);

    }

    public function index(): View
    {
        $this->logHistory('View Generate Other Benefits Page', 'View');

        return view('pages.transaction.payroll.other_benefits');
    }

    public function branches(): JsonResponse
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $branches]);
    }

    public function departments(): JsonResponse
    {
        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $departments]);
    }

    public function load(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);

        $this->logHistory('Load Generate Other Benefits: ' . json_encode([
            'branch' => $filters['branch_id'],
            'department' => $filters['department_id'],
            'month' => $filters['month'],
            'year' => $filters['year'],
            'type' => $filters['type'],
            'on_hold' => $filters['on_hold'],
        ]), 'View');

        return response()->json([
            'status' => true,
            'data' => [
                'columns' => $dataset['columns'],
                'rows' => $dataset['rows'],
                'grand_total' => $dataset['grand_total_text'],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, true);
            $result = $this->generationService->generate($filters);
            $meta = $this->generationService->typeMeta($filters['type']);

            $this->logHistory(
                sprintf(
                    'Generate Other Benefits: %s, month %02d, year %d, branch %s, department %s, employee %s, onhold %d, regular %d, probationary %d, baseon %s, bonus %.2f, tax %d, employees %d, eligible %d, rows %d',
                    $meta['label'],
                    $filters['month'],
                    $filters['year'],
                    $filters['branch_id'] ?? 'all',
                    $filters['department_id'] ?? 'all',
                    $filters['generate_employee_id'] ?? 'batch',
                    $filters['on_hold'],
                    $filters['for_regular'],
                    $filters['for_probationary'],
                    $filters['base_on'],
                    $filters['bonus_amount'],
                    $filters['with_tax'],
                    $result['employee_count'],
                    $result['eligible_count'],
                    $result['row_count'],
                ),
                'Create'
            );

            return response()->json([
                'status' => true,
                'message' => sprintf(
                    '%s generated. Matched employees: %d. Eligible employees: %d. Rows written to payrelease: %d.',
                    $meta['label'],
                    $result['employee_count'],
                    $result['eligible_count'],
                    $result['row_count'],
                ),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Generate failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function print(Request $request): View
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);
        $meta = $this->generationService->typeMeta($filters['type']);

        $this->logHistory(
            sprintf('Print Other Benefits: %s, month %02d, year %d', $meta['label'], $filters['month'], $filters['year']),
            'Print'
        );

        return view('pages.transaction.payroll.other_benefits_print', [
            'columns' => $dataset['columns'],
            'rows' => $dataset['rows'],
            'grandTotal' => $dataset['grand_total_text'],
            'filters' => $filters,
            'typeLabel' => $meta['label'],
        ]);
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);
        $meta = $this->generationService->typeMeta($filters['type']);
        $downloadType = strtolower(trim($type));
        $filenameBase = sprintf('other-benefits-%s-%04d-%02d', Str::slug($meta['label']), $filters['year'], $filters['month']);

        $this->logHistory(
            sprintf('Download Other Benefits: %s, format %s, month %02d, year %d', $meta['label'], strtoupper($downloadType), $filters['month'], $filters['year']),
            'Print'
        );

        return match ($downloadType) {
            'csv' => $this->downloadCsv($dataset['columns'], $dataset['rows'], $dataset['grand_total_text'], $meta['label'], $filenameBase . '.csv'),
            'xls', 'word', 'pdf' => response()->view('pages.transaction.payroll.other_benefits_print', [
                'columns' => $dataset['columns'],
                'rows' => $dataset['rows'],
                'grandTotal' => $dataset['grand_total_text'],
                'filters' => $filters,
                'typeLabel' => $meta['label'],
                'downloadMode' => $downloadType,
            ], 200, $this->downloadHeaders($downloadType, $filenameBase . '.' . $this->extensionFor($downloadType))),
            default => response()->json([
                'status' => false,
                'message' => 'Invalid download type.',
            ], 422),
        };
    }

    private function validatedFilters(Request $request, bool $strict): array
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month' => [$strict ? 'required' : 'nullable', 'integer', 'between:1,12'],
            'year' => [$strict ? 'required' : 'nullable', 'integer', 'min:2000', 'max:2100'],
            'type' => [$strict ? 'required' : 'nullable', 'string', 'in:bonus,13th,14th'],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
            'generate_employee_id' => ['nullable', 'integer'],
            'for_regular' => ['nullable', 'integer', 'in:0,1'],
            'for_probationary' => ['nullable', 'integer', 'in:0,1'],
            'base_on' => [$strict ? 'required' : 'nullable', 'string', 'in:full,half'],
            'bonus_enabled' => ['nullable', 'integer', 'in:0,1'],
            'bonus_amount' => ['nullable', 'numeric', 'min:0'],
            'with_tax' => ['nullable', 'integer', 'in:0,1'],
        ]);

        $month = (int) ($validated['month'] ?? date('n'));
        $year = (int) ($validated['year'] ?? date('Y'));
        $type = (string) ($validated['type'] ?? 'bonus');
        $meta = $this->generationService->typeMeta($type);
        $bonusEnabled = (int) ($validated['bonus_enabled'] ?? 0);

        return [
            'branch_id' => isset($validated['branch']) && $validated['branch'] !== null && $validated['branch'] !== ''
                ? (int) $validated['branch']
                : null,
            'department_id' => isset($validated['department']) && $validated['department'] !== null && $validated['department'] !== ''
                ? (int) $validated['department']
                : null,
            'month' => $month,
            'year' => $year,
            'type' => $type,
            'on_hold' => (int) ($validated['on_hold'] ?? 0),
            'run_type' => (int) $meta['run_type'],
            'generate_employee_id' => isset($validated['generate_employee_id']) && $validated['generate_employee_id'] !== null && $validated['generate_employee_id'] !== ''
                ? (int) $validated['generate_employee_id']
                : null,
            'for_regular' => (int) ($validated['for_regular'] ?? 1),
            'for_probationary' => (int) ($validated['for_probationary'] ?? 0),
            'base_on' => (string) ($validated['base_on'] ?? 'full'),
            'bonus_enabled' => $bonusEnabled,
            'bonus_amount' => $bonusEnabled === 1 ? round((float) ($validated['bonus_amount'] ?? 0), 2) : 0.0,
            'with_tax' => (int) ($validated['with_tax'] ?? 0),
        ];
    }

    private function downloadCsv(array $columns, array $rows, string $grandTotal, string $typeLabel, string $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return Response::stream(function () use ($columns, $rows, $grandTotal, $typeLabel): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [$typeLabel]);

            $header = ['No.', 'Name'];
            foreach ($columns as $column) {
                $header[] = $column['label'];
            }
            $header[] = 'Total';
            fputcsv($handle, $header);

            foreach ($rows as $row) {
                $csvRow = [
                    $row['no'],
                    $row['employee_name'],
                ];
                foreach ($columns as $column) {
                    $csvRow[] = number_format((float) ($row['cells'][$column['key']]['amount'] ?? 0), 2, '.', '');
                }
                $csvRow[] = number_format((float) $row['total'], 2, '.', '');
                fputcsv($handle, $csvRow);
            }

            $footer = ['', 'Grand Total'];
            foreach ($columns as $column) {
                $footer[] = '';
            }
            $footer[] = $grandTotal;
            fputcsv($handle, $footer);
            fclose($handle);
        }, 200, $headers);
    }

    private function downloadHeaders(string $type, string $filename): array
    {
        $contentType = match ($type) {
            'xls' => 'application/vnd.ms-excel; charset=UTF-8',
            'word' => 'application/msword; charset=UTF-8',
            'pdf' => 'application/pdf; charset=UTF-8',
            default => 'text/html; charset=UTF-8',
        };

        return [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];
    }

    private function extensionFor(string $type): string
    {
        return match ($type) {
            'xls' => 'xls',
            'word' => 'doc',
            'pdf' => 'pdf',
            default => 'html',
        };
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
            // silent by project pattern
        }
    }
}
