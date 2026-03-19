<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\System\LogHistory;
use App\Services\Payroll\PayrollSalaryGenerationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayrollSalaryController extends Controller
{
    public function __construct(private PayrollSalaryGenerationService $payrollSalaryGenerationService)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $this->logHistory('View Generate Salary Page', 'View');

        return view('pages.transaction.payroll.salary', compact('branches', 'departments'));
    }

    public function load(Request $request)
    {
        try {
            $filters = $this->validatedFilters($request);
            $dataset = $this->payrollSalaryGenerationService->dataset($filters);

            $rows = array_map(function (array $row) {
                return [
                    'employee_id' => $row['employee_id'],
                    'employee_code' => $row['employee_code'],
                    'name' => $row['employee_name'],
                    'total' => $row['total_text'],
                    'basic_salary' => number_format((float) $row['basic_salary'], 2),
                    'benefit_plus_ot' => number_format((float) $row['benefit_plus_ot'], 2),
                    'obligatory_deduction' => number_format((float) $row['obligatory_deduction'], 2),
                    'withholding_tax' => number_format((float) $row['withholding_tax'], 2),
                ];
            }, $dataset['rows']);

            $this->logHistory(
                'Load Generate Salary: ' . json_encode([
                    'branch' => $filters['branch_id'],
                    'department' => $filters['department_id'],
                    'month' => $filters['month'],
                    'year' => $filters['year'],
                    'cutoff' => $filters['cutoff'],
                ]),
                'View'
            );

            return response()->json([
                'status' => true,
                'data' => [
                    'list' => $rows,
                    'grand_total' => $dataset['grand_total_text'],
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load salary rows.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $filters = $this->validatedFilters($request);
            $result = $this->payrollSalaryGenerationService->generate($filters);

            $this->logHistory(
                'Generate Salary: ' . json_encode([
                    'branch' => $filters['branch_id'],
                    'department' => $filters['department_id'],
                    'month' => $filters['month'],
                    'year' => $filters['year'],
                    'cutoff' => $filters['cutoff'],
                    'date_from' => $result['date_from'],
                    'date_to' => $result['date_to'],
                    'employee_count' => $result['employee_count'],
                ]),
                'Create'
            );

            return response()->json([
                'status' => true,
                'message' => sprintf(
                    'Payroll salary generated successfully for %d employee(s).',
                    (int) $result['employee_count']
                ),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Payroll generation failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildViewPayload($filters);
        $safeType = strtolower($type);

        $this->logHistory(
            'Download Generate Salary: ' . json_encode([
                'type' => $safeType,
                'branch' => $filters['branch_id'],
                'department' => $filters['department_id'],
                'month' => $filters['month'],
                'year' => $filters['year'],
                'cutoff' => $filters['cutoff'],
            ]),
            'Download'
        );

        if ($safeType === 'csv') {
            return $this->downloadCsv($payload);
        }

        if ($safeType === 'xls') {
            return $this->downloadHtmlTable($payload, 'application/vnd.ms-excel', 'salary_' . $payload['file_stub'] . '.xls');
        }

        if ($safeType === 'word') {
            return $this->downloadHtmlTable($payload, 'application/msword', 'salary_' . $payload['file_stub'] . '.doc');
        }

        if ($safeType === 'pdf') {
            return $this->downloadPdf($payload);
        }

        abort(404);
    }

    public function print(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildViewPayload($filters);

        $this->logHistory(
            'Print Generate Salary: ' . json_encode([
                'branch' => $filters['branch_id'],
                'department' => $filters['department_id'],
                'month' => $filters['month'],
                'year' => $filters['year'],
                'cutoff' => $filters['cutoff'],
            ]),
            'Print'
        );

        return view('pages.transaction.payroll.salary_print', $payload);
    }

    public function deleteBatch(Request $request)
    {
        try {
            $filters = $this->validatedFilters($request);
            $employeeIds = $this->payrollSalaryGenerationService
                ->employeeQuery($filters['branch_id'], $filters['department_id'])
                ->pluck('id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->values();

            if ($employeeIds->isEmpty()) {
                return response()->json([
                    'status' => false,
                    'message' => 'No employee records found for the selected filters.',
                ], 404);
            }

            DB::transaction(function () use ($employeeIds, $filters) {
                DB::table('payrelease')
                    ->whereIn('emid', $employeeIds)
                    ->where('lmnth', $filters['month'])
                    ->where('lyr', $filters['year'])
                    ->where('payprd', $filters['cutoff'])
                    ->delete();

                if (DB::getSchemaBuilder()->hasTable('paycontribreak')) {
                    DB::table('paycontribreak')
                        ->whereIn('emid', $employeeIds)
                        ->where('lmnth', $filters['month'])
                        ->where('lyr', $filters['year'])
                        ->where('payprd', $filters['cutoff'])
                        ->delete();
                }
            });

            $this->logHistory(
                'Delete Generate Salary: ' . json_encode([
                    'branch' => $filters['branch_id'],
                    'department' => $filters['department_id'],
                    'month' => $filters['month'],
                    'year' => $filters['year'],
                    'cutoff' => $filters['cutoff'],
                    'employee_count' => $employeeIds->count(),
                ]),
                'Delete'
            );

            return response()->json([
                'status' => true,
                'message' => 'Generated salary rows deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Delete failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', 'in:1,2'],
        ]);

        return [
            'branch_id' => !empty($validated['branch']) ? (int) $validated['branch'] : null,
            'department_id' => !empty($validated['department']) ? (int) $validated['department'] : null,
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'cutoff' => (int) $validated['cutoff'],
        ];
    }

    private function buildViewPayload(array $filters): array
    {
        $dataset = $this->payrollSalaryGenerationService->dataset($filters);
        [$from, $to] = $this->payrollSalaryGenerationService->resolveRange(
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
        );

        $branchName = $filters['branch_id']
            ? (ComBranch::query()->where('id', $filters['branch_id'])->value('name') ?? 'Unknown Branch')
            : 'All Branch';

        $departmentName = $filters['department_id']
            ? (DepartmentModel::query()->where('id', $filters['department_id'])->value('name') ?? 'Unknown Department')
            : 'All Department';

        return [
            'rows' => $dataset['rows'],
            'grand_total' => $dataset['grand_total'],
            'grand_total_text' => $dataset['grand_total_text'],
            'month_label' => date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            'year' => $filters['year'],
            'cutoff' => $filters['cutoff'],
            'cutoff_label' => $filters['cutoff'] === 1 ? '15th of the Month' : 'End of the Month',
            'range_from' => $from,
            'range_to' => $to,
            'branch_name' => $branchName,
            'department_name' => $departmentName,
            'file_stub' => sprintf('%04d_%02d_cutoff_%d', $filters['year'], $filters['month'], $filters['cutoff']),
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
            fputcsv($out, ['Range', $payload['range_from'] . ' to ' . $payload['range_to']]);
            fputcsv($out, []);
            fputcsv($out, ['No.', 'Name', 'Total']);

            foreach ($payload['rows'] as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['employee_name'],
                    number_format((float) $row['total'], 2, '.', ''),
                ]);
            }

            fputcsv($out, ['', 'Grand Total', number_format((float) $payload['grand_total'], 2, '.', '')]);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function downloadHtmlTable(array $payload, string $contentType, string $filename)
    {
        $html = view('pages.transaction.payroll.salary_print', $payload + ['download_mode' => true, 'auto_print' => false])->render();

        return response($html)
            ->header('Content-Type', $contentType . '; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    private function downloadPdf(array $payload)
    {
        if (class_exists('Dompdf\\Dompdf')) {
            $html = view('pages.transaction.payroll.salary_print', $payload + ['download_mode' => true, 'auto_print' => false])->render();
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return response($dompdf->output())
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
        }

        $pdfBinary = $this->buildPlainPdf($payload);

        return response($pdfBinary)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
    }

    private function buildPlainPdf(array $payload): string
    {
        $title = 'Generate Salary';
        $metaLines = [
            'Branch: ' . $payload['branch_name'],
            'Department: ' . $payload['department_name'],
            'Month: ' . $payload['month_label'] . ' ' . $payload['year'],
            'Cutoff: ' . $payload['cutoff_label'],
            'Range: ' . $payload['range_from'] . ' to ' . $payload['range_to'],
        ];

        $dataLines = ['No.  Name                                               Total'];
        foreach ($payload['rows'] as $row) {
            $name = Str::limit($row['employee_name'], 46, '');
            $line = str_pad((string) $row['no'], 4, ' ', STR_PAD_RIGHT)
                . str_pad($name, 50, ' ', STR_PAD_RIGHT)
                . str_pad(number_format((float) $row['total'], 2), 12, ' ', STR_PAD_LEFT);
            $dataLines[] = $line;
        }
        $dataLines[] = '';
        $dataLines[] = str_pad('Grand Total', 54, ' ', STR_PAD_RIGHT) . str_pad($payload['grand_total_text'], 12, ' ', STR_PAD_LEFT);

        $allLines = array_merge([$title], $metaLines, [''], $dataLines);
        $linesPerPage = 42;
        $chunks = array_chunk($allLines, $linesPerPage);
        if ($chunks === []) {
            $chunks = [[]];
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';

        $pageKids = [];
        $nextObject = 4;

        foreach ($chunks as $chunk) {
            $content = "BT\n/F1 12 Tf\n";
            $y = 800;
            foreach ($chunk as $index => $line) {
                $fontSize = $index === 0 ? 14 : 10;
                if ($index === 0) {
                    $content .= "/F1 {$fontSize} Tf\n";
                } elseif ($index === 1) {
                    $content .= "/F1 10 Tf\n";
                }
                $escaped = $this->pdfEscape($line);
                $content .= sprintf("1 0 0 1 40 %d Tm (%s) Tj\n", $y, $escaped);
                $y -= ($index === 0 ? 22 : 14);
            }
            $content .= "ET";

            $contentObject = $nextObject++;
            $pageObject = $nextObject++;

            $objects[$contentObject] = "<< /Length " . strlen($content) . " >>\nstream\n{$content}\nendstream";
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentObject} 0 R >>";
            $pageKids[] = "{$pageObject} 0 R";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageKids) . '] /Count ' . count($pageKids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n";
        $pdf .= sprintf("%010d 65535 f \n", 0);
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= 'trailer' . "\n<< /Size " . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n";
        $pdf .= 'startxref' . "\n" . $xrefOffset . "\n%%EOF";

        return $pdf;
    }

    private function pdfEscape(string $value): string
    {
        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', '', ' '],
            $value
        );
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
