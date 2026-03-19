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
        $this->middleware('auth');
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

        $list = array_map(function (array $row) {
            return [
                'id' => $row['employee_id'],
                'name' => $row['employee_name'],
                'total' => $row['total_text'],
                'on_hold' => $row['on_hold'],
            ];
        }, $dataset['rows']);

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
                'list' => $list,
                'grand_total' => $dataset['grand_total_text'],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request, true);
        $result = $this->generationService->generate($filters);
        $meta = $this->generationService->typeMeta($filters['type']);

        $this->logHistory(
            sprintf(
                'Generate Other Benefits: %s, month %02d, year %d, branch %s, department %s, onhold %d, employees %d, rows %d',
                $meta['label'],
                $filters['month'],
                $filters['year'],
                $filters['branch_id'] ?? 'all',
                $filters['department_id'] ?? 'all',
                $filters['on_hold'],
                $result['employee_count'],
                $result['row_count'],
            ),
            'Create'
        );

        return response()->json([
            'status' => true,
            'message' => sprintf(
                '%s generated successfully for %d employee(s).',
                $meta['label'],
                $result['employee_count']
            ),
        ]);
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
            'csv' => $this->downloadCsv($dataset['rows'], $dataset['grand_total_text'], $meta['label'], $filenameBase . '.csv'),
            'xls', 'word', 'pdf' => response()->view('pages.transaction.payroll.other_benefits_print', [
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
        ]);

        $month = (int) ($validated['month'] ?? date('n'));
        $year = (int) ($validated['year'] ?? date('Y'));
        $type = (string) ($validated['type'] ?? 'bonus');
        $meta = $this->generationService->typeMeta($type);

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
            'schedule_type' => (int) $meta['schedule_type'],
        ];
    }

    private function downloadCsv(array $rows, string $grandTotal, string $typeLabel, string $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return Response::stream(function () use ($rows, $grandTotal, $typeLabel): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [$typeLabel]);
            fputcsv($handle, ['No.', 'Name', 'Total']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['no'],
                    $row['employee_name'],
                    number_format((float) $row['total'], 2, '.', ''),
                ]);
            }

            fputcsv($handle, ['', 'Grand Total', $grandTotal]);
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
