<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeePositionModel;
use App\Models\EvalTime;
use App\Models\Ovtimerec;
use App\Models\PayslipPrintSetting;
use App\Services\Payroll\PayrollAttendanceCalculator;
use App\Services\Payroll\NightDifferentialCalculator;
use App\Services\Payroll\PayrollSalaryGenerationService;

class PayslipController extends Controller
{
    private const MODULE_KEY = 'payslip_report';
    private const XLSX_COLUMN_OFFSET = 3;
    private const PAYSLIP_LOGO_DIRECTORY = 'payslip/logos';
    private const MAX_PAYSLIP_LOGO_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PayrollAttendanceCalculator $attendanceCalculator,
        private readonly NightDifferentialCalculator $nightDifferentialCalculator,
        private readonly PayrollSalaryGenerationService $payrollSalaryGenerationService,
    )
    {
        $this->middleware('permission:report payslip view')->only([
            'index',
            'periods',
            'list',
            'print',
            'printAll',
        ]);

        $this->middleware('permission:report payslip print settings manage')->only([
            'printSettings',
            'savePrintSettings',
        ]);

        $this->middleware('permission:report download payslip view')->only([
            'download',
            'downloadExcel',
            'downloadWord',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        $this->writeActivityLog(
            activity: 'Viewed payslip report page for filtering, printing, and downloading employee payslips.'
        );

        return view('pages.report.payslip', compact('branches', 'departments'));
    }

    public function periods(Request $request): JsonResponse
    {
        $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
        ]);

        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $periodOptions = $coverageType === 'weekly'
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

        // Period choices are configuration records, not proof that a
        // released payroll already exists for the selected month.
        $rows = collect($periodOptions)
            ->map(static fn (string $title, int $id): array => [
                'id' => $id,
                'title' => $title,
            ])
            ->values();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);

        $branchId     = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $month        = $filters['month'];
        $year         = $filters['year'];
        $periodId     = $filters['period_id'];
        $onHold       = $filters['on_hold'];

        $employeeIds = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('s.ohs', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->pluck('e.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($employeeIds)) {
            return response()->json(['data' => []]);
        }

        $rowsQuery = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('pr.onhold', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId));

        $this->applyCoverageScope($rowsQuery, $filters, 'pr');
        $this->applyReleasedScope($rowsQuery, 'pr');

        $rows = $rowsQuery
            ->groupBy(
                'pr.emid',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname'
            )
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'pr.emid as id',
                'e.bankacc as acct_no',
                'e.lname',
                'e.fname',
                'e.mname',
                DB::raw('SUM(CASE WHEN pr.paytype = 1 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as salary'),
                DB::raw('SUM(CASE WHEN pr.paytype = 2 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as overtime'),
                DB::raw('SUM(CASE WHEN pr.paytype = 3 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as benefits'),
                DB::raw('SUM(CASE WHEN pr.paytype IN (4,5,6,7) THEN COALESCE(pr.eeamt,0) ELSE 0 END) as deduction'),
            ]);

        $data = $rows->map(function ($row) {
            $salary    = round((float) ($row->salary ?? 0), 2);
            $overtime  = round((float) ($row->overtime ?? 0), 2);
            $benefits  = round((float) ($row->benefits ?? 0), 2);
            $deduction = round((float) ($row->deduction ?? 0), 2);
            $total     = round(($salary + $overtime + $benefits) - $deduction, 2);

            return [
                'id'            => (int) $row->id,
                'acct_no'       => $row->acct_no ?? '',
                'employee_name' => $this->formatEmployeeName($row->lname ?? '', $row->fname ?? '', $row->mname ?? ''),
                'salary'        => $salary,
                'overtime'      => $overtime,
                'benefits'      => $benefits,
                'deduction'     => $deduction,
                'total'         => $total,
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function download(Request $request)
    {
        $response = $this->list($request)->getData(true);
        $data = $response['data'] ?? [];

        $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        $departmentId = $request->filled('department_id') ? (int) $request->department_id : null;
        $month = (int) ($request->month ?? date('n'));
        $year = (int) ($request->year ?? date('Y'));
        $periodId = (int) ($request->period_id ?? 0);
        $onHold = (int) ($request->on_hold ?? 0);
        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $baseDateFrom = $request->input('base_date_from');
        $baseDateTo = $request->input('base_date_to');

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payslip report CSV: '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle, $coverageType, $baseDateFrom, $baseDateTo)
            . ', rows=' . count($data) . '.'
        );

        $filename = sprintf('payslip_%d_%02d_%d.csv', $year, $month, $periodId);

        return response()->streamDownload(function () use ($data, $month, $year, $periodTitle, $coverageType, $baseDateFrom, $baseDateTo) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Payslip Report']);
            fputcsv($file, ['Month', $this->monthName($month)]);
            fputcsv($file, ['Year', $year]);
            fputcsv($file, ['Period', $periodTitle]);
            fputcsv($file, ['Coverage Type', $this->coverageLabel((string) $coverageType)]);
            if (($coverageType ?? 'cutoff') !== 'cutoff') {
                fputcsv($file, ['Coverage From', $baseDateFrom]);
                fputcsv($file, ['Coverage To', $baseDateTo]);
            }
            fputcsv($file, []);

            fputcsv($file, ['Acct #', 'Employee', 'Salary', 'Overtime', 'Benefits', 'Deduction', 'Total']);

            foreach ($data as $row) {
                fputcsv($file, [
                    $row['acct_no'] ?? '',
                    $row['employee_name'] ?? 'N/A',
                    number_format((float) ($row['salary'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['overtime'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['benefits'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['deduction'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['total'] ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadExcel(Request $request)
    {
        return $this->downloadExcelWorkbook($request);
    }

    public function downloadWord(Request $request)
    {
        return $this->downloadTemplateFile($request, 'word');
    }

    public function print(int $employeeId, Request $request): View
    {
        $payload = $this->buildPrintPayload($employeeId, $request);

        abort_if(!$payload, 404);

        $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        $departmentId = $request->filled('department_id') ? (int) $request->department_id : null;
        $month = (int) ($request->month ?? date('n'));
        $year = (int) ($request->year ?? date('Y'));
        $periodId = (int) ($request->period_id ?? 0);
        $onHold = (int) ($request->on_hold ?? 0);
        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $baseDateFrom = $request->input('base_date_from');
        $baseDateTo = $request->input('base_date_to');

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed payslip: employee=' . $this->formatEmployeeReference(
                $employeeId,
                (string) ($payload['slip']['employee_name'] ?? 'Unknown')
            ) . ', '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle, $coverageType, $baseDateFrom, $baseDateTo)
            . '.',
            employeeId: $employeeId
        );

        return view('pages.report.payslip_print', $payload);
    }

    public function printAll(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $branchId     = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $month        = $filters['month'];
        $year         = $filters['year'];
        $periodId     = $filters['period_id'];
        $onHold       = $filters['on_hold'];

        $slips = $this->buildFilteredSlips($request, $filters);

        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed payslips in batch: '
            . $this->buildReportFilterSummary($branchId, $departmentId, $month, $year, $periodId, $onHold, $periodTitle, $filters['payroll_coverage_type'], $filters['base_date_from'], $filters['base_date_to'])
            . ', generated_slips=' . count($slips) . '.'
        );

        return view('pages.report.payslip_print', [
            'slips' => $slips,
            'settings' => $this->payslipPrintSettings(),
            'title' => 'Payslip - All',
        ]);
    }

    private function downloadTemplateFile(Request $request, string $format)
    {
        $filters = $this->validatedFilters($request);
        $slips = $this->buildFilteredSlips($request, $filters);
        $periodTitle = DB::table('payperiordrec')->where('id', $filters['period_id'])->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payslip ' . strtoupper($format) . ' template: '
            . $this->buildReportFilterSummary(
                $filters['branch_id'],
                $filters['department_id'],
                $filters['month'],
                $filters['year'],
                $filters['period_id'],
                $filters['on_hold'],
                $periodTitle,
                $filters['payroll_coverage_type'],
                $filters['base_date_from'],
                $filters['base_date_to']
            )
            . ', generated_slips=' . count($slips) . '.'
        );

        $extension = $format === 'word' ? 'doc' : 'xls';
        $contentType = $format === 'word'
            ? 'application/msword; charset=UTF-8'
            : 'application/vnd.ms-excel; charset=UTF-8';
        $filename = 'payslip_template_' . now()->format('Ymd_His') . '.' . $extension;

        $html = view('pages.report.payslip_export', [
            'title' => 'Payslip Template',
            'slips' => $slips,
            'settings' => $this->payslipPrintSettings(),
            'format' => $format,
        ])->render();

        return response("\xEF\xBB\xBF" . $html, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ]);
    }

    private function downloadExcelWorkbook(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $slips = $this->buildFilteredSlips($request, $filters);
        $periodTitle = DB::table('payperiordrec')->where('id', $filters['period_id'])->value('title') ?? '';

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded payslip XLSX template: '
            . $this->buildReportFilterSummary(
                $filters['branch_id'],
                $filters['department_id'],
                $filters['month'],
                $filters['year'],
                $filters['period_id'],
                $filters['on_hold'],
                $periodTitle,
                $filters['payroll_coverage_type'],
                $filters['base_date_from'],
                $filters['base_date_to']
            )
            . ', generated_slips=' . count($slips) . '.'
        );

        $filename = 'payslip_template_' . now()->format('Ymd_His') . '.xlsx';
        $tmpFile = tempnam(sys_get_temp_dir(), 'payslip_xlsx_');

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile, \ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Unable to create Excel file.');
        }

        $settings = $this->payslipPrintSettings();
        $logo = $this->xlsxLogoMedia($settings);

        $zip->addFromString('[Content_Types].xml', $this->xlsxContentTypesXml($logo['extension'] ?? null));
        $zip->addFromString('_rels/.rels', $this->xlsxRootRelsXml());
        $zip->addFromString('docProps/core.xml', $this->xlsxCoreXml());
        $zip->addFromString('docProps/app.xml', $this->xlsxAppXml());
        $zip->addFromString('xl/workbook.xml', $this->xlsxWorkbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xlsxWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->xlsxStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->xlsxWorksheetXml($slips, $settings, $logo !== null));

        if ($logo !== null) {
            $zip->addFromString('xl/media/' . $logo['filename'], $logo['contents']);
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $this->xlsxWorksheetRelsXml());
            $zip->addFromString('xl/drawings/drawing1.xml', $this->xlsxDrawingXml());
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $this->xlsxDrawingRelsXml($logo['filename']));
        }

        $zip->close();

        return response()->download($tmpFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ])->deleteFileAfterSend(true);
    }

    private function xlsxWorksheetXml(array $slips, array $settings, bool $hasLogo = false): string
    {
        $rows = [];
        $merges = [];
        $breaks = [];

        if (empty($slips)) {
            $this->xlsxAddCell($rows, 'A1', $settings['company_name'] ?? 'A&D GROUP INCORPORATED', 1);
            $this->xlsxAddCell($rows, 'A3', 'No payslip records found for the selected filters.', 0);
            $merges[] = 'A1:D1';
            $merges[] = 'A3:L3';
        }

        foreach ($slips as $index => $slip) {
            $startRow = ($index * 49) + 1;
            $this->xlsxAddPayslipBlock($rows, $merges, $slip, $settings, $startRow, $hasLogo);

            if ($index < count($slips) - 1) {
                $breaks[] = $startRow + 47;
            }
        }

        $mergeXml = '';
        if (!empty($merges)) {
            $merges = array_map(fn ($ref) => $this->xlsxOffsetRange($ref, self::XLSX_COLUMN_OFFSET), $merges);
            $mergeXml = '<mergeCells count="' . count($merges) . '">'
                . implode('', array_map(fn ($ref) => '<mergeCell ref="' . $ref . '"/>', $merges))
                . '</mergeCells>';
        }

        $rowBreakXml = '';
        if (!empty($breaks)) {
            $rowBreakXml = '<rowBreaks count="' . count($breaks) . '" manualBreakCount="' . count($breaks) . '">'
                . implode('', array_map(fn ($row) => '<brk id="' . $row . '" max="16383" man="1"/>', $breaks))
                . '</rowBreaks>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="D1:O' . max(1, count($slips) * 49) . '"/>'
            . '<sheetViews><sheetView showGridLines="0" view="pageBreakPreview" topLeftCell="C1" workbookViewId="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>'
            . '<col min="1" max="1" width="1.77734375" hidden="1" customWidth="1"/>'
            . '<col min="2" max="2" width="3.44140625" hidden="1" customWidth="1"/>'
            . '<col min="3" max="3" width="2.21875" customWidth="1"/>'
            . '<col min="4" max="4" width="18.5" customWidth="1"/>'
            . '<col min="5" max="5" width="1.25" customWidth="1"/>'
            . '<col min="6" max="6" width="1.25" customWidth="1"/>'
            . '<col min="7" max="7" width="13" customWidth="1"/>'
            . '<col min="8" max="8" width="25" customWidth="1"/>'
            . '<col min="9" max="9" width="1.25" customWidth="1"/>'
            . '<col min="10" max="10" width="1.25" customWidth="1"/>'
            . '<col min="11" max="11" width="13" customWidth="1"/>'
            . '<col min="12" max="12" width="25" customWidth="1"/>'
            . '<col min="13" max="13" width="1.25" customWidth="1"/>'
            . '<col min="14" max="14" width="1.25" customWidth="1"/>'
            . '<col min="15" max="15" width="13" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . $this->xlsxRowsXml($rows) . '</sheetData>'
            . $mergeXml
            . '<printOptions horizontalCentered="1"/>'
            . '<pageMargins left="0.25" right="0.25" top="0.25" bottom="0.25" header="0.1" footer="0.1"/>'
            . '<pageSetup paperSize="5" orientation="landscape" fitToWidth="1" fitToHeight="1"/>'
            . $rowBreakXml
            . ($hasLogo ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';
    }

    private function xlsxAddPayslipBlock(array &$rows, array &$merges, array $slip, array $settings, int $startRow, bool $hasLogo = false): void
    {
        $plain = fn ($value, string $fallback = '#N/A') => trim((string) ($value ?? '')) !== '' ? trim((string) $value) : $fallback;
        $money = fn ($value) => abs((float) ($value ?? 0)) < 0.00001 ? '#N/A' : number_format((float) $value, 2, '.', ',');
        $number = fn ($value) => number_format((float) ($value ?? 0), 2, '.', ',');
        $earnings = $slip['earnings'] ?? [];
        $deductions = $slip['deductions'] ?? [];
        $otherCharges = $slip['other_charges'] ?? [];

        $salary = $this->amountForPayslipLines($earnings, ['basic salary']);
        $overtime = $this->amountForPayslipLines($earnings, ['overtime']);
        $serviceCharge = $this->amountForPayslipLines($earnings, ['service charge']);
        $lateDeduction = $this->amountForPayslipLines($deductions, ['late']);
        $undertimeDeduction = $this->amountForPayslipLines($deductions, ['undertime']);

        $companyColumn = $hasLogo ? 'B' : 'A';
        $companyMergeEnd = $hasLogo ? 'G' : 'D';

        foreach ([
            $companyColumn . $startRow . ':' . $companyMergeEnd . $startRow,
            $companyColumn . ($startRow + 1) . ':' . $companyMergeEnd . ($startRow + 1),
            'J' . $startRow . ':L' . $startRow,
            'C' . ($startRow + 2) . ':E' . ($startRow + 2),
            'K' . ($startRow + 2) . ':L' . ($startRow + 2),
            'C' . ($startRow + 3) . ':E' . ($startRow + 3),
            'K' . ($startRow + 3) . ':L' . ($startRow + 3),
            'E' . ($startRow + 5) . ':H' . ($startRow + 5),
            'I' . ($startRow + 5) . ':L' . ($startRow + 5),
            'I' . ($startRow + 32) . ':L' . ($startRow + 32),
            'I' . ($startRow + 36) . ':L' . ($startRow + 37),
            'I' . ($startRow + 38) . ':L' . ($startRow + 38),
        ] as $merge) {
            $merges[] = $merge;
        }

        foreach (range($startRow + 27, $startRow + 30) as $tableRow) {
            foreach (['C:D', 'F:H', 'I:J', 'K:L'] as $range) {
                [$from, $to] = explode(':', $range);
                $merges[] = $from . $tableRow . ':' . $to . $tableRow;
            }
        }

        $this->xlsxAddCell($rows, $companyColumn . $startRow, $plain($slip['branch_name'] ?? null, 'Unassigned Branch'), 1);
        $this->xlsxAddCell($rows, $companyColumn . ($startRow + 1), $plain($slip['branch_address'] ?? null, 'No branch address recorded'), 1);
        $this->xlsxAddCell($rows, 'J' . $startRow, $settings['copy_label'] ?? 'OFFICE COPY', 3);

        $this->xlsxAddPair($rows, $startRow + 2, 'A', 'Name of employee', $plain($slip['employee_name'] ?? null));
        $this->xlsxAddPair($rows, $startRow + 3, 'A', 'Employee No.', $plain($slip['employee_no'] ?? null));
        $this->xlsxAddPair($rows, $startRow + 2, 'I', 'Department', $plain($slip['department_name'] ?? null));
        $this->xlsxAddPair($rows, $startRow + 3, 'I', 'Position', $plain($slip['position_name'] ?? null));

        $this->xlsxAddLine($rows, $startRow + 5, 'A', 'Pay out Period', $plain($slip['pay_out_period'] ?? null), false);
        $this->xlsxAddCell($rows, 'E' . ($startRow + 5), 'Gross Pay', 2);
        $this->xlsxAddCell($rows, 'I' . ($startRow + 5), 'DEDUCTIONS', 2);

        $leftRows = [
            ['Cut-off Period', $plain($slip['cutoff_period'] ?? null), false],
            ['Monthly Salary', $money($slip['monthly_salary'] ?? 0), true],
            ['Basic Pay (Semi-monthly)', $money($slip['semi_monthly_salary'] ?? 0), true],
            ['Daily Rate', $money($slip['daily_rate'] ?? 0), true],
            ['Regular Days', '', false, 2],
            ['Days Worked', $number($slip['attendance']['days_worked'] ?? 0), true],
            ['Leave Used', $number($slip['attendance']['leave_used'] ?? 0), true],
            ['Overtime per Hour', $number($slip['attendance']['overtime_per_hour'] ?? 0), true],
            ['RD - Overtime per Hour', $number($slip['attendance']['rest_day_overtime_per_hour'] ?? 0), true],
            ['Night Shift', $number($slip['attendance']['night_shift_hours'] ?? 0), true],
            ['Night Shift Overtime', $number($slip['attendance']['night_shift_overtime_hours'] ?? 0), true],
            ['Holidays', '', false, 2],
            ['Regular Holiday Worked', '#N/A', true],
            ['SNW - Holiday Worked', '#N/A', true],
            ['R - Holiday - Overtime', '#N/A', true],
            ['SNW - Holiday - Overtime', '#N/A', true],
            ['RH x Rest Day Worked', '#N/A', true],
            ['SNW x Rest Day Worked', '#N/A', true],
        ];

        $grossRows = [
            ['Semi Monthly Basic Pay', $money($salary), true],
            ['Paid Leave Used', '#N/A', true],
            ['Overtime Pay', $money($overtime), true],
            ['RD - Overtime Pay', '#N/A', true],
            ['Night Shift Pay', '#N/A', true],
            ['Night Shift Overtime Pay', '#N/A', true],
            ['Regular Holiday Pay', '#N/A', true],
            ['SNW Holiday Pay', '#N/A', true],
            ['R - Holiday Overtime Pay', '#N/A', true],
            ['SNW - Holiday Overtime Pay', '#N/A', true],
            ['RH x Rest Day Pay', '#N/A', true],
            ['SNW x Rest Day Pay', '#N/A', true],
            ['Meal Allowance', $money($this->amountForPayslipLines($earnings, ['meal'])), true],
            ['Days Worked Adjustment', '#N/A', true],
            ['Adjustment', $money($this->amountForPayslipLines($earnings, ['adjustment'])), true],
            ['Service Charge', $money($serviceCharge), true],
            ['Lates', $lateDeduction > 0 ? '(' . number_format($lateDeduction, 2, '.', ',') . ')' : '#N/A', true],
            ['Undertime', $undertimeDeduction > 0 ? '(' . number_format($undertimeDeduction, 2, '.', ',') . ')' : '#N/A', true],
        ];

        $deductionRows = [
            ['SSS Contribution', $money($this->amountForPayslipLines($deductions, ['sss contribution', 'sss contri'])), true],
            ['PHILHEALTH Contribution', $money($this->amountForPayslipLines($deductions, ['philhealth'])), true],
            ['PAGIBIG Contribution', $money($this->amountForPayslipLines($deductions, ['pagibig', 'pag-ibig'])), true],
            ['SSS Salary Loan', $money($this->amountForPayslipLines($deductions, ['sss salary loan'])), true],
            ['SSS Calamity Loan', $money($this->amountForPayslipLines($deductions, ['sss calamity'])), true],
            ['HDMF Salary Loan', $money($this->amountForPayslipLines($deductions, ['hdmf salary'])), true],
            ['HDMF Calamity Loan', $money($this->amountForPayslipLines($deductions, ['hdmf calamity'])), true],
            ['Jewelry', $money($this->amountForPayslipLines($deductions, ['jewelry'])), true],
            ['Cash Advance / Vale', $money($this->amountForPayslipLines($deductions, ['cash advance', 'vale', 'bale'])), true],
            ['Retention', $money($this->amountForPayslipLines($deductions, ['retention'])), true],
            ['Charge', $money($this->amountForPayslipLines($deductions, ['charge'])), true],
            ['Other Charges', $money($this->amountForPayslipLines($deductions, ['other'])), true],
            ['Improper Uniform', $money($this->amountForPayslipLines($deductions, ['uniform'])), true],
            ['Total Deductions', $money($slip['deductions_total'] ?? 0), false, 1],
        ];

        for ($i = 0; $i < 18; $i++) {
            $row = $startRow + 6 + $i;
            $left = $leftRows[$i] ?? ['', '', false];
            $gross = $grossRows[$i] ?? ['', '', false];
            $deduction = $deductionRows[$i] ?? ['', '', false];
            $this->xlsxAddLine($rows, $row, 'A', $left[0], $left[1] ?? '', $left[2] ?? true, $left[3] ?? 0);
            $this->xlsxAddLine($rows, $row, 'E', $gross[0], $gross[1] ?? '', $gross[2] ?? true, $gross[3] ?? 0);
            $this->xlsxAddLine($rows, $row, 'I', $deduction[0], $deduction[1] ?? '', $deduction[2] ?? true, $deduction[3] ?? 0);
        }

        $this->xlsxAddCell($rows, 'E' . ($startRow + 24), 'Total Gross Pay', 5);
        $this->xlsxAddCell($rows, 'F' . ($startRow + 24), ':', 0);
        $this->xlsxAddCell($rows, 'G' . ($startRow + 24), '', 4);
        $this->xlsxAddCell($rows, 'H' . ($startRow + 24), $money($slip['earnings_total'] ?? 0), 8);
        $this->xlsxAddCell($rows, 'E' . ($startRow + 25), 'Net Pay', 5);
        $this->xlsxAddCell($rows, 'F' . ($startRow + 25), ':', 0);
        $this->xlsxAddCell($rows, 'G' . ($startRow + 25), '', 4);
        $this->xlsxAddCell($rows, 'H' . ($startRow + 25), $money($slip['net_amount'] ?? 0), 8);

        foreach (['C' => 'Date', 'E' => 'Add./Exist', 'F' => 'Deduction', 'I' => 'Balance', 'K' => 'Remarks'] as $column => $label) {
            $this->xlsxAddCell($rows, $column . ($startRow + 27), $label, 6);
        }
        foreach (['D', 'G', 'H', 'J', 'L'] as $column) {
            $this->xlsxAddCell($rows, $column . ($startRow + 27), '', 6);
        }

        $chargeRows = array_values($otherCharges);
        for ($i = 0; $i < 3; $i++) {
            $row = $startRow + 28 + $i;
            $charge = $chargeRows[$i] ?? null;
            $this->xlsxAddCell($rows, 'C' . $row, $charge ? ($slip['pay_out_period'] ?? '') : '', 7);
            $this->xlsxAddCell($rows, 'D' . $row, '', 7);
            $this->xlsxAddCell($rows, 'E' . $row, '', 7);
            $this->xlsxAddCell($rows, 'F' . $row, $charge ? '(' . number_format((float) ($charge['amount'] ?? 0), 2, '.', ',') . ')' : '', 9);
            $this->xlsxAddCell($rows, 'G' . $row, '', 7);
            $this->xlsxAddCell($rows, 'H' . $row, '', 7);
            $this->xlsxAddCell($rows, 'I' . $row, '', 7);
            $this->xlsxAddCell($rows, 'J' . $row, '', 7);
            $this->xlsxAddCell($rows, 'K' . $row, $charge ? ($charge['label'] ?? 'OTHER CHARGES') : ($i === 0 ? 'OTHER CHARGES' : ''), 7);
            $this->xlsxAddCell($rows, 'L' . $row, '', 7);
        }

        $this->xlsxAddCell($rows, 'A' . ($startRow + 33), 'Generated by:', 0);
        $this->xlsxAddCell($rows, 'A' . ($startRow + 35), $settings['generated_by_name'] ?? $settings['prepared_by_name'] ?? '', 1);
        $this->xlsxAddCell($rows, 'A' . ($startRow + 36), $settings['generated_by_position'] ?? $settings['prepared_by_position'] ?? '', 0);
        $this->xlsxAddCell($rows, 'A' . ($startRow + 40), 'Company:', 0);
        $this->xlsxAddCell($rows, 'A' . ($startRow + 42), $settings['company_name'] ?? '', 1);
        $this->xlsxAddCell($rows, 'A' . ($startRow + 43), 'Location: ' . ($settings['company_address'] ?? ''), 0);
        $this->xlsxAddCell($rows, 'I' . ($startRow + 33), 'Received by : __________________________', 0);
        $this->xlsxAddCell($rows, 'I' . ($startRow + 34), 'Date : _________________________________', 0);
        $this->xlsxAddCell($rows, 'I' . ($startRow + 36), 'Should verification is needed to determine the authenticity of the information stated in this document, please contact the following:', 10);
        $this->xlsxAddCell($rows, 'I' . ($startRow + 38), $settings['support_email'] ?? 'hrsupport@adgi.ph', 3);
    }

    private function xlsxAddPair(array &$rows, int $row, string $startColumn, string $label, string $value): void
    {
        $labelColumn = $startColumn;
        $colonColumn = chr(ord($startColumn) + 1);
        $valueColumn = chr(ord($startColumn) + 2);

        $this->xlsxAddCell($rows, $labelColumn . $row, $label, 0);
        $this->xlsxAddCell($rows, $colonColumn . $row, ':', 0);
        $this->xlsxAddCell($rows, $valueColumn . $row, $value, 1, true);
    }

    private function xlsxAddLine(array &$rows, int $row, string $startColumn, string $label, string $value, bool $mark = true, int $labelStyle = 0): void
    {
        if (trim($label) === '' && trim($value) === '') {
            return;
        }

        $this->xlsxAddCell($rows, $startColumn . $row, $label, $labelStyle);
        if ($value === '' && $labelStyle === 2) {
            return;
        }

        $colonColumn = chr(ord($startColumn) + 1);
        $markColumn = chr(ord($startColumn) + 2);
        $valueColumn = chr(ord($startColumn) + 3);

        $this->xlsxAddCell($rows, $colonColumn . $row, ':', 0);
        $this->xlsxAddCell($rows, $markColumn . $row, '', 4);
        $this->xlsxAddCell($rows, $valueColumn . $row, $value, 0, true);
    }

    private function xlsxAddCell(array &$rows, string $cell, string|int|float|null $value, int $style = 0, bool $forceText = false): void
    {
        $cell = $this->xlsxOffsetCell($cell, self::XLSX_COLUMN_OFFSET);
        preg_match('/^([A-Z]+)(\d+)$/', $cell, $matches);
        $row = (int) ($matches[2] ?? 1);
        $rows[$row][$cell] = [
            'value' => $value,
            'style' => $style,
            'force_text' => $forceText,
        ];
    }

    private function xlsxRowsXml(array $rows): string
    {
        ksort($rows);
        $xml = '';

        foreach ($rows as $rowNumber => $cells) {
            uksort($cells, fn ($a, $b) => $this->xlsxColumnIndex($a) <=> $this->xlsxColumnIndex($b));
            $xml .= '<row r="' . $rowNumber . '">';
            foreach ($cells as $cell => $data) {
                $xml .= $this->xlsxCellXml($cell, $data['value'] ?? '', (int) ($data['style'] ?? 0), (bool) ($data['force_text'] ?? false));
            }
            $xml .= '</row>';
        }

        return $xml;
    }

    private function xlsxCellXml(string $cell, string|int|float|null $value, int $style, bool $forceText = false): string
    {
        $value = $value ?? '';
        if (!$forceText && is_numeric($value) && !preg_match('/^0\d+/', (string) $value)) {
            return '<c r="' . $cell . '" s="' . $style . '"><v>' . $value . '</v></c>';
        }

        return '<c r="' . $cell . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
            . htmlspecialchars((string) $value, ENT_XML1 | ENT_COMPAT, 'UTF-8')
            . '</t></is></c>';
    }

    private function xlsxColumnIndex(string $cell): int
    {
        preg_match('/^([A-Z]+)/', $cell, $matches);
        $letters = $matches[1] ?? 'A';
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index;
    }

    private function amountForPayslipLines(array $lines, array $needles): float
    {
        foreach ($lines as $line) {
            $label = strtolower((string) ($line['label'] ?? ''));
            foreach ($needles as $needle) {
                if (str_contains($label, strtolower($needle))) {
                    return (float) ($line['amount'] ?? 0);
                }
            }
        }

        return 0.0;
    }

    private function xlsxOffsetRange(string $range, int $offset): string
    {
        return implode(':', array_map(fn ($cell) => $this->xlsxOffsetCell($cell, $offset), explode(':', $range)));
    }

    private function xlsxOffsetCell(string $cell, int $offset): string
    {
        if ($offset <= 0 || !preg_match('/^([A-Z]+)(\d+)$/', $cell, $matches)) {
            return $cell;
        }

        return $this->xlsxColumnLetter($this->xlsxColumnNumber($matches[1]) + $offset) . $matches[2];
    }

    private function xlsxColumnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = ($number * 26) + (ord($letter) - 64);
        }

        return $number;
    }

    private function xlsxColumnLetter(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $number--;
            $letters = chr(65 + ($number % 26)) . $letters;
            $number = intdiv($number, 26);
        }

        return $letters;
    }

    private function xlsxStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="5">'
            . '<font><sz val="10"/><name val="Times New Roman"/></font>'
            . '<font><b/><sz val="10"/><name val="Times New Roman"/></font>'
            . '<font><b/><i/><color rgb="FFFF0000"/><sz val="10"/><name val="Times New Roman"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Times New Roman"/></font>'
            . '<font><i/><sz val="10"/><name val="Times New Roman"/></font>'
            . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF000000"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="5">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><bottom style="thin"><color auto="1"/></bottom></border>'
            . '<border><top style="thin"><color auto="1"/></top></border>'
            . '<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border>'
            . '<border><top style="thin"/><bottom style="double"/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="11">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="3" xfId="0" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="4" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="right"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function xlsxContentTypesXml(?string $logoExtension = null): string
    {
        $imageDefault = '';
        if ($logoExtension !== null) {
            $contentType = match (strtolower($logoExtension)) {
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                default => 'image/png',
            };
            $imageDefault = '<Default Extension="' . htmlspecialchars(strtolower($logoExtension), ENT_XML1 | ENT_COMPAT, 'UTF-8') . '" ContentType="' . $contentType . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $imageDefault
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . ($logoExtension !== null ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function xlsxLogoMedia(array $settings): ?array
    {
        if (empty($settings['show_logo']) || empty($settings['logo_path'])) {
            return null;
        }

        $logo = $this->resolvePayslipLogo((string) $settings['logo_path']);
        if ($logo === null) {
            return null;
        }

        $contents = file_get_contents($logo['path']);
        if ($contents === false) {
            return null;
        }

        return [
            'filename' => 'logo.' . $logo['extension'],
            'extension' => $logo['extension'],
            'contents' => $contents,
        ];
    }

    private function resolvePayslipLogo(string $storedPath): ?array
    {
        $filename = $this->payslipLogoFilename($storedPath);
        if ($filename === null) {
            return null;
        }

        $disk = Storage::disk('public');
        $diskRoot = realpath($disk->path(''));
        $logoDirectory = realpath($disk->path(self::PAYSLIP_LOGO_DIRECTORY));
        if ($diskRoot === false || $logoDirectory === false || !is_dir($diskRoot) || !is_dir($logoDirectory)) {
            return null;
        }

        $expectedLogoDirectory = rtrim($diskRoot, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'payslip'
            . DIRECTORY_SEPARATOR . 'logos';
        if (!$this->sameCanonicalPath($logoDirectory, $expectedLogoDirectory)) {
            return null;
        }

        $canonicalFile = realpath($disk->path(self::PAYSLIP_LOGO_DIRECTORY . '/' . $filename));
        if ($canonicalFile === false || !is_file($canonicalFile) || !is_readable($canonicalFile)
            || !$this->canonicalPathIsWithin($canonicalFile, $logoDirectory)) {
            return null;
        }

        $size = filesize($canonicalFile);
        if ($size === false || $size > self::MAX_PAYSLIP_LOGO_BYTES) {
            return null;
        }

        $image = @getimagesize($canonicalFile);
        $mime = is_array($image) ? strtolower((string) ($image['mime'] ?? '')) : '';
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => null,
        };
        $storedExtension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($extension === null
            || ($mime === 'image/jpeg' && !in_array($storedExtension, ['jpg', 'jpeg'], true))
            || ($mime !== 'image/jpeg' && $storedExtension !== $extension)) {
            return null;
        }

        return [
            'path' => $canonicalFile,
            'filename' => $filename,
            'extension' => $extension,
        ];
    }

    private function payslipLogoFilename(string $storedPath): ?string
    {
        if (str_contains($storedPath, "\0") || str_contains($storedPath, '\\')) {
            return null;
        }

        if (preg_match('~\A(?:storage/)?payslip/logos/([^/]+)\z~i', $storedPath, $matches) !== 1) {
            return null;
        }

        $filename = $matches[1];
        if ($filename === '.' || $filename === '..' || str_contains($filename, '..')
            || preg_match('~\A[A-Za-z0-9][A-Za-z0-9._ -]*\.(?:png|jpe?g|webp)\z~i', $filename) !== 1) {
            return null;
        }

        return $filename;
    }

    private function sameCanonicalPath(string $left, string $right): bool
    {
        $left = rtrim(str_replace('\\', '/', $left), '/');
        $right = rtrim(str_replace('\\', '/', $right), '/');

        if (DIRECTORY_SEPARATOR === '\\') {
            $left = strtolower($left);
            $right = strtolower($right);
        }

        return $left === $right;
    }

    private function canonicalPathIsWithin(string $candidate, string $directory): bool
    {
        $candidate = rtrim(str_replace('\\', '/', $candidate), '/');
        $directory = rtrim(str_replace('\\', '/', $directory), '/');

        if (DIRECTORY_SEPARATOR === '\\') {
            $candidate = strtolower($candidate);
            $directory = strtolower($directory);
        }

        return $candidate !== $directory && str_starts_with($candidate, $directory . '/');
    }

    private function xlsxWorksheetRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';
    }

    private function xlsxDrawingRelsXml(string $logoFilename): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/' . htmlspecialchars($logoFilename, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '"/>'
            . '</Relationships>';
    }

    private function xlsxDrawingXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<xdr:oneCellAnchor>'
            . '<xdr:from><xdr:col>3</xdr:col><xdr:colOff>95250</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="760000" cy="350000"/>'
            . '<xdr:pic>'
            . '<xdr:nvPicPr><xdr:cNvPr id="2" name="Company Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
            . '</xdr:pic>'
            . '<xdr:clientData/>'
            . '</xdr:oneCellAnchor>'
            . '</xdr:wsDr>';
    }

    private function xlsxRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function xlsxWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Payslip" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function xlsxWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function xlsxCoreXml(): string
    {
        $now = now()->toIso8601String();

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>Payslip Template</dc:title>'
            . '<dc:creator>HR Management</dc:creator>'
            . '<cp:lastModifiedBy>HR Management</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private function xlsxAppXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>HR Management</Application>'
            . '</Properties>';
    }

    private function buildFilteredSlips(Request $request, array $filters): array
    {
        $employeeIdsQuery = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->join('payrelease as pr', 'pr.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('s.ohs', $filters['on_hold'])
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold'])
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']));

        $this->applyCoverageScope($employeeIdsQuery, $filters, 'pr');
        $this->applyReleasedScope($employeeIdsQuery, 'pr');

        $employeeIds = $employeeIdsQuery
            ->groupBy('e.id')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->pluck('e.id');

        $slips = [];
        foreach ($employeeIds as $employeeId) {
            $payload = $this->buildPrintPayload((int) $employeeId, $request);
            if ($payload) {
                $slips[] = $payload['slip'];
            }
        }

        return $slips;
    }

    public function printSettings(): JsonResponse
    {
        return response()->json([
            'data' => $this->payslipPrintSettings(),
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'copy_label' => ['nullable', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'logo_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'generated_by_name' => ['nullable', 'string', 'max:255'],
            'generated_by_position' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['show_logo'] = $request->boolean('show_logo');

        if (!Schema::hasTable('payslip_print_settings')) {
            return response()->json([
                'status' => false,
                'message' => 'Please run the payslip print settings migration first.',
            ], 422);
        }

        $existing = PayslipPrintSetting::query()->first();
        if ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('payslip/logos', 'public');
            $validated['logo_path'] = 'storage/' . $path;
        }

        unset($validated['logo_file']);

        // Keep the existing database columns compatible while exposing the
        // clearer Generated By labels in the settings UI and print output.
        $validated['prepared_by_name'] = $validated['generated_by_name'] ?? null;
        $validated['prepared_by_position'] = $validated['generated_by_position'] ?? null;
        unset($validated['generated_by_name'], $validated['generated_by_position']);

        $setting = PayslipPrintSetting::query()->updateOrCreate(
            ['id' => $existing?->id ?? 1],
            array_merge($validated, [
                'created_by' => $existing?->created_by ?: $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ])
        );

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Updated payslip print settings.'
        );

        return response()->json([
            'status' => true,
            'message' => 'Payslip print settings saved.',
            'data' => $this->normalizePayslipPrintSettings($setting->toArray()),
        ]);
    }

    private function buildPrintPayload(int $employeeId, Request $request): ?array
    {
        $filters = $this->validatedFilters($request);

        $branchId     = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $month        = $filters['month'];
        $year         = $filters['year'];
        $periodId     = $filters['period_id'];
        $onHold       = $filters['on_hold'];

        $employee = DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->leftJoin('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->where('e.id', $employeeId)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->first([
                'e.id',
                'e.ecode',
                'e.dtrid',
                'e.bankacc',
                'e.dept',
                'e.empos',
                'e.lname',
                'e.fname',
                'e.mname',
                'b.name as branch_name',
                'b.address as branch_address',
                'd.name as department_name',
                'p.title as position_name',
                'sg.code as salary_grade_code',
                'sg.sgamount',
                'sg.sghalf',
                'sg.dayamt',
                'sg.base_days',
            ]);

        if (!$employee) {
            return null;
        }

        $releaseRowsQuery = DB::table('payrelease as pr')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $periodId)
            ->where('pr.onhold', $onHold);

        $this->applyCoverageScope($releaseRowsQuery, $filters, 'pr');
        $this->applyReleasedScope($releaseRowsQuery, 'pr');

        $releaseColumns = [
            'pr.paytype',
            'pr.payid',
            'pr.eeamt',
        ];
        if (Schema::hasColumn('payrelease', 'government_loan_id')) {
            $releaseColumns[] = 'pr.government_loan_id';
        }
        if (Schema::hasColumn('payrelease', 'leave_credit_monetization_id')) {
            $releaseColumns[] = 'pr.leave_credit_monetization_id';
        }
        $releaseRows = $releaseRowsQuery
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get($releaseColumns);

        if ($releaseRows->isEmpty()) {
            return null;
        }

        $benefitNames = DB::table('benefit')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $deductionNames = DB::table('deduction')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])
            ->all();

        $governmentLoanLabels = [];
        if (Schema::hasTable('government_loans')) {
            $governmentLoanIds = $releaseRows->pluck('government_loan_id')->filter()->unique()->values();
            if ($governmentLoanIds->isNotEmpty()) {
                $governmentLoanLabels = DB::table('government_loans as gl')
                    ->join('government_loan_agencies as ga', 'ga.id', '=', 'gl.government_loan_agency_id')
                    ->join('government_loan_types as gt', 'gt.id', '=', 'gl.government_loan_type_id')
                    ->whereIn('gl.id', $governmentLoanIds)
                    ->get(['gl.id', 'ga.code as agency_code', 'gt.name as loan_type'])
                    ->mapWithKeys(fn (object $loan): array => [
                        (int) $loan->id => trim((string) $loan->agency_code.' '.(string) $loan->loan_type),
                    ])
                    ->all();
            }
        }

        $earnings = [];
        $deductions = [];
        $otherCharges = [];
        $earningsTotal = 0.0;
        $deductionsTotal = 0.0;

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId   = (int) $row->payid;
            $amount  = round((float) ($row->eeamt ?? 0), 2);

            if (abs($amount) < 0.00001) {
                continue;
            }

            if ($payType === 1) {
                $this->pushLine($earnings, 'Basic Salary', $amount);
                $earningsTotal += $amount;
                continue;
            }

            if ($payType === 2) {
                $label = (int) ($row->leave_credit_monetization_id ?? 0) > 0
                    ? 'Leave Monetization'
                    : ($benefitNames[$payId] ?? 'Overtime-WD');
                $this->pushLine($earnings, $label, $amount);
                $earningsTotal += $amount;
                continue;
            }

            if ($payType === 3) {
                $label = (int) ($row->leave_credit_monetization_id ?? 0) > 0
                    ? 'Leave Monetization'
                    : ($benefitNames[$payId] ?? ('Benefit #' . $payId));
                $this->pushLine($earnings, $label, $amount);
                $earningsTotal += $amount;
                continue;
            }

            if (in_array($payType, [4,5,6,7], true)) {
                $governmentLoanId = (int) ($row->government_loan_id ?? 0);
                $label = $governmentLoanId > 0
                    ? ($governmentLoanLabels[$governmentLoanId] ?? 'Government Loan')
                    : ($deductionNames[$payId] ?? ('Deduction #' . $payId));
                $this->pushLine($deductions, $label, $amount);
                if (!$this->isGovernmentDeduction($label)) {
                    $this->pushLine($otherCharges, $label, $amount);
                }
                $deductionsTotal += $amount;
            }
        }

        $periodTitle = DB::table('payperiordrec')->where('id', $periodId)->value('title') ?? '';
        $periodDisplay = $this->legacyPeriodTitle($periodTitle, $month, $year);
        if (($filters['payroll_coverage_type'] ?? 'cutoff') !== 'cutoff') {
            $periodDisplay .= ' - ' . $this->coverageLabel((string) $filters['payroll_coverage_type'])
                . ' (' . ($filters['base_date_from'] ?? '') . ' to ' . ($filters['base_date_to'] ?? '') . ')';
        }

        [$coverageFrom, $coverageTo] = $this->resolveCoverageDates($filters, $month, $year, $periodId);
        $attendance = $this->buildAttendanceMetrics($employee, $coverageFrom, $coverageTo);

        $slip = [
            'employee_id' => (int) $employee->id,
            'employee_no' => $employee->ecode ?: ($employee->dtrid ?: $employee->id),
            'acct_no' => $employee->bankacc ?? '',
            'employee_name' => $this->formatEmployeeName($employee->lname ?? '', $employee->fname ?? '', $employee->mname ?? ''),
            'branch_name' => $employee->branch_name ?? '',
            'branch_address' => $employee->branch_address ?? '',
            'department_name' => $this->resolveDepartmentName($employee),
            'position_name' => $this->resolvePositionName($employee),
            'salary_grade_code' => $employee->salary_grade_code ?? '',
            'monthly_salary' => round((float) ($employee->sgamount ?? 0), 2),
            'semi_monthly_salary' => round((float) ($employee->sghalf ?? 0), 2),
            'daily_rate' => round((float) ($employee->dayamt ?? 0), 2),
            'base_days' => round((float) ($employee->base_days ?? 0), 2),
            'attendance' => $attendance,
            'pay_out_period' => $this->formatDateShort($coverageTo ?: now()->toDateString()),
            'cutoff_period' => $this->formatDateRange($coverageFrom, $coverageTo),
            'print_period' => $this->formatDateRangeLong($coverageFrom, $coverageTo),
            'period_display' => $periodDisplay,
            'earnings' => $earnings,
            'earnings_total' => round($earningsTotal, 2),
            'deductions' => $deductions,
            'deductions_total' => round($deductionsTotal, 2),
            'other_charges' => $otherCharges,
            'net_amount' => round($earningsTotal - $deductionsTotal, 2),
        ];

        return [
            'title' => 'Payslip',
            'slips' => [$slip],
            'slip' => $slip,
            'settings' => $this->payslipPrintSettings(),
        ];
    }

    private function buildAttendanceMetrics(object $employee, ?string $coverageFrom, ?string $coverageTo): array
    {
        $dateFrom = $coverageFrom ?: now()->startOfMonth()->toDateString();
        $dateTo = $coverageTo ?: now()->endOfMonth()->toDateString();
        $daysWorked = 0.0;
        $lateMinutes = 0;
        $undertimeMinutes = 0;
        $overtimeMinutes = 0;
        $overtimeHours = 0.0;
        $regularOvertimeHours = 0.0;
        $restDayOvertimeHours = 0.0;
        $nightShiftOvertimeHours = 0.0;
        $nightShiftHours = $this->nightDifferentialCalculator->hoursForEmployee($employee, $dateFrom, $dateTo);
        $regularHolidayOvertimeHours = 0.0;
        $specialHolidayOvertimeHours = 0.0;
        $regularHolidayRestDayHours = 0.0;
        $specialHolidayRestDayHours = 0.0;
        $regularHolidayWorkedHours = 0.0;
        $specialHolidayWorkedHours = 0.0;

        if (Schema::hasTable('evaltime') && Schema::hasTable('dtrrec')) {
            $evaluationRows = EvalTime::query()
                ->backedByFinalDtr()
                ->where('emdtrid', (int) ($employee->dtrid ?? 0))
                ->whereBetween('ddate', [$dateFrom, $dateTo])
                ->get(['nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm', 'otime']);

            // Keep the payslip's Days Worked value aligned with the payroll
            // engine: count actual punch pairs, exclude scheduled rest days,
            // and include worked holiday halves.
            $daysWorked = $this->payrollSalaryGenerationService->attendanceDays(
                (int) ($employee->dtrid ?? 0),
                $dateFrom,
                $dateTo
            );
            // Keep a legacy fallback for installations where the payroll
            // attendance tables are unavailable, without using it when the
            // schedule-aware calculation returns a valid value.
            if ($daysWorked <= 0.0 && $evaluationRows->isNotEmpty()) {
                $daysWorked = $this->attendanceCalculator->daysWorked($evaluationRows);
            }

            foreach ($evaluationRows as $row) {
                $lateMinutes += (int) ($row->nlateam ?? 0) + (int) ($row->nlatepm ?? 0);
                $undertimeMinutes += (int) ($row->nlateoutam ?? 0) + (int) ($row->nlateoutpm ?? 0);
                $overtimeMinutes += max(0, (int) ($row->otime ?? 0));
            }
        }

        // EvalTime contains the total OT minutes, while Ovtimerec contains the
        // selected benefit for each OT posting. Only rows with an emotadd
        // posting record are payroll-posted; unposted Ovtimerec rows must not
        // inflate the payslip's OT hours.
        if (Schema::hasTable('ovtimerec') && (int) ($employee->dtrid ?? 0) > 0) {
            $overtimeRecordsQuery = Ovtimerec::query()
                ->with('benefit:id,code,name')
                ->where('dtremid', (int) $employee->dtrid)
                ->whereBetween('ddate', [$dateFrom, $dateTo]);

            if (Schema::hasTable('emotadd') && Schema::hasColumn('emotadd', 'ot_row_key')) {
                $overtimeRecordsQuery->whereExists(function ($query) use ($dateFrom, $dateTo): void {
                    $query->selectRaw('1')
                        ->from('emotadd as posted_ot')
                        ->whereRaw("posted_ot.ot_row_key = CONCAT('ovtimerec-', ovtimerec.id)");

                    if (Schema::hasColumn('emotadd', 'basedatefr')) {
                        $query->whereDate('posted_ot.basedatefr', $dateFrom);
                    }
                    if (Schema::hasColumn('emotadd', 'basedateto')) {
                        $query->whereDate('posted_ot.basedateto', $dateTo);
                    }
                });
            }

            $overtimeRecords = $overtimeRecordsQuery->get(['ddate', 'benifid', 'nohrs']);

            foreach ($overtimeRecords as $record) {
                $hours = max(0.0, (float) ($record->nohrs ?? 0));
                if ($hours <= 0) {
                    continue;
                }

                $benefit = $record->benefit;
                $benefitText = strtolower(trim(($benefit->code ?? '') . ' ' . ($benefit->name ?? '')));
                $isRestDay = str_contains($benefitText, 'rest day')
                    || str_contains($benefitText, 'rd-')
                    || str_contains($benefitText, 'rd ');
                $isRegularHoliday = str_contains($benefitText, 'regular holiday')
                    || str_contains($benefitText, 'rh-')
                    || str_contains($benefitText, 'rh ');
                $isSpecialHoliday = str_contains($benefitText, 'special holiday')
                    || str_contains($benefitText, 'snw')
                    || str_contains($benefitText, 'sh-')
                    || str_contains($benefitText, 'sh ');
                $isNightShift = str_contains($benefitText, 'night')
                    || str_contains($benefitText, 'nsd');

                $overtimeHours += $hours;

                if ($isRegularHoliday && $isRestDay) {
                    $regularHolidayRestDayHours += $hours;
                } elseif ($isSpecialHoliday && $isRestDay) {
                    $specialHolidayRestDayHours += $hours;
                } elseif ($isRegularHoliday) {
                    $regularHolidayOvertimeHours += $hours;
                } elseif ($isSpecialHoliday) {
                    $specialHolidayOvertimeHours += $hours;
                } elseif ($isNightShift) {
                    $nightShiftOvertimeHours += $hours;
                } elseif ($isRestDay) {
                    $restDayOvertimeHours += $hours;
                } else {
                    $regularOvertimeHours += $hours;
                }
            }
        }

        // Keep the payslip useful for legacy rows that only have EvalTime OT
        // minutes and no corresponding Ovtimerec benefit record.
        if ($overtimeHours <= 0 && $overtimeMinutes > 0) {
            $overtimeHours = $overtimeMinutes / 60;
            $regularOvertimeHours = $overtimeHours;
        }

        // Holiday-worked HRS come from the final DTR time pairs. This keeps
        // the holiday columns connected to the same dates as the payslip.
        if (Schema::hasTable('holiday') && Schema::hasTable('dtrrec')) {
            $holidayQuery = DB::table('holiday')
                ->whereBetween('ddate', [$dateFrom, $dateTo]);

            if (Schema::hasColumn('holiday', 'branchhol')) {
                $holidayQuery->where(function ($query) use ($employee) {
                    $query->where('branchhol', 0)
                        ->orWhere('branchhol', (int) ($employee->branch ?? 0));
                });
            }

            $holidays = $holidayQuery->get(['ddate', 'holiday_type'])->keyBy(
                fn ($row) => (string) $row->ddate
            );

            if ($holidays->isNotEmpty()) {
                $dtrRows = DB::table('dtrrec')
                    ->where('emid', (int) ($employee->dtrid ?? 0))
                    ->whereBetween('dtrdate', [$dateFrom, $dateTo])
                    ->get(['dtrdate', 'amin', 'amout', 'pmin', 'pmout']);

                foreach ($dtrRows as $dtrRow) {
                    $holiday = $holidays->get((string) $dtrRow->dtrdate);
                    if (!$holiday) {
                        continue;
                    }

                    $workedMinutes = 0;
                    foreach ([['amin', 'amout'], ['pmin', 'pmout']] as [$in, $out]) {
                        $inTime = trim((string) ($dtrRow->{$in} ?? ''));
                        $outTime = trim((string) ($dtrRow->{$out} ?? ''));
                        if ($inTime === '' || $outTime === '') {
                            continue;
                        }

                        $inTimestamp = strtotime('2000-01-01 ' . $inTime);
                        $outTimestamp = strtotime('2000-01-01 ' . $outTime);
                        if ($inTimestamp !== false && $outTimestamp !== false && $outTimestamp > $inTimestamp) {
                            $workedMinutes += (int) round(($outTimestamp - $inTimestamp) / 60);
                        }
                    }

                    $workedHours = $workedMinutes / 60;
                    $holidayType = strtolower((string) ($holiday->holiday_type ?? ''));
                    if ($workedHours > 0 && $holidayType === 'regular') {
                        $regularHolidayWorkedHours += $workedHours;
                    } elseif ($workedHours > 0 && in_array($holidayType, ['special_non_working', 'company', 'other'], true)) {
                        $specialHolidayWorkedHours += $workedHours;
                    }
                }
            }
        }

        $leaveUsed = 0.0;
        if (Schema::hasTable('leaveconsume')) {
            $leaveUsed = (float) DB::table('leaveconsume')
                ->where('emid', (int) ($employee->id ?? 0))
                ->whereBetween('dateeffect', [$dateFrom, $dateTo])
                ->selectRaw('COALESCE(SUM(sl), 0) + COALESCE(SUM(vl), 0) as used')
                ->value('used');
        }

        $hourlyRate = round(((float) ($employee->dayamt ?? 0)) / 8, 4);

        return [
            'days_worked' => round($daysWorked, 2),
            'leave_used' => round($leaveUsed, 2),
            'late_minutes' => $lateMinutes,
            'undertime_minutes' => $undertimeMinutes,
            'overtime_hours' => round($overtimeHours, 2),
            'regular_overtime_hours' => round($regularOvertimeHours, 2),
            'rest_day_overtime_hours' => round($restDayOvertimeHours, 2),
            'overtime_per_hour' => $this->benefitHourlyRate($hourlyRate, ['R-OT']),
            'rest_day_overtime_per_hour' => $this->benefitHourlyRate($hourlyRate, ['RD-OT']),
            'night_shift_hours' => round($nightShiftHours, 2),
            'night_shift_overtime_hours' => round($nightShiftOvertimeHours, 2),
            'regular_holiday_hours' => 0.0,
            'regular_holiday_worked_hours' => round($regularHolidayWorkedHours, 2),
            'special_holiday_worked_hours' => round($specialHolidayWorkedHours, 2),
            'regular_holiday_overtime_hours' => round($regularHolidayOvertimeHours, 2),
            'special_holiday_overtime_hours' => round($specialHolidayOvertimeHours, 2),
            'regular_holiday_rest_day_hours' => round($regularHolidayRestDayHours, 2),
            'special_holiday_rest_day_hours' => round($specialHolidayRestDayHours, 2),
        ];
    }

    private function benefitHourlyRate(float $hourlyRate, array $codes): float
    {
        if ($hourlyRate <= 0 || !Schema::hasTable('benefit')) {
            return 0.0;
        }

        $ratePercent = (float) DB::table('benefit')
            ->whereIn('code', $codes)
            ->value('ratebeni');

        return round($hourlyRate * ($ratePercent / 100), 2);
    }

    private function pushLine(array &$bucket, string $label, float $amount): void
    {
        foreach ($bucket as &$line) {
            if ($line['label'] === $label) {
                $line['amount'] = round($line['amount'] + $amount, 2);
                return;
            }
        }

        $bucket[] = [
            'label' => $label,
            'amount' => round($amount, 2),
        ];
    }

    private function resolveDepartmentName(object $employee): string
    {
        $name = trim((string) ($employee->department_name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $departmentId = $employee->dept ?? null;
        if (!$departmentId) {
            return '';
        }

        $department = DepartmentModel::query()->find($departmentId);
        $attributes = $department?->getAttributes() ?? [];

        foreach (['name', 'department', 'description', 'title', 'code'] as $key) {
            $value = trim((string) ($attributes[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function resolvePositionName(object $employee): string
    {
        $name = trim((string) ($employee->position_name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $positionId = $employee->empos ?? null;
        if (!$positionId) {
            return '';
        }

        $position = EmployeePositionModel::query()->find($positionId);
        $attributes = $position?->getAttributes() ?? [];

        foreach (['title', 'name', 'position', 'description', 'code'] as $key) {
            $value = trim((string) ($attributes[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function payslipPrintSettings(): array
    {
        $defaults = $this->defaultPayslipPrintSettings();

        if (!Schema::hasTable('payslip_print_settings')) {
            return $this->normalizePayslipPrintSettings($defaults);
        }

        $setting = PayslipPrintSetting::query()->first();
        if (!$setting) {
            $setting = PayslipPrintSetting::query()->create($defaults);
        }

        return $this->normalizePayslipPrintSettings($setting->toArray());
    }

    private function defaultPayslipPrintSettings(): array
    {
        return [
            'company_name' => 'A&D GROUP INCORPORATED',
            'company_address' => 'Buenavista, Santiago City',
            'copy_label' => 'OFFICE COPY',
            'support_email' => 'hrsupport@adgi.ph',
            'show_logo' => true,
            'logo_path' => 'images/company-logo/dgi logo.png',
            'prepared_by_name' => 'MA. SOCORRO G. SOBERANO, RPm',
            'prepared_by_position' => 'HR/Payroll - Team Lead',
            'approved_by_name' => 'ATTY. ALYSSA DANICA L. TAN, CPA',
            'approved_by_position' => 'ADGI CHO - Managing Director',
        ];
    }

    private function normalizePayslipPrintSettings(array $settings): array
    {
        $merged = array_merge($this->defaultPayslipPrintSettings(), $settings);
        $merged['generated_by_name'] = array_key_exists('generated_by_name', $settings)
            ? $settings['generated_by_name']
            : ($settings['prepared_by_name'] ?? $merged['prepared_by_name']);
        $merged['generated_by_position'] = array_key_exists('generated_by_position', $settings)
            ? $settings['generated_by_position']
            : ($settings['prepared_by_position'] ?? $merged['prepared_by_position']);
        // Retain these aliases for older callers while current templates use
        // the clearer generated_by_* keys.
        $merged['prepared_by_name'] = $merged['generated_by_name'];
        $merged['prepared_by_position'] = $merged['generated_by_position'];
        $logoPath = trim((string) ($merged['logo_path'] ?? ''));
        $defaultLogoPath = $this->defaultPayslipPrintSettings()['logo_path'];

        if ($logoPath === '') {
            $logoPath = $defaultLogoPath;
        }

        $merged['show_logo'] = (bool) ($merged['show_logo'] ?? true);
        if ($logoPath === $defaultLogoPath) {
            $merged['logo_path'] = $defaultLogoPath;
            $merged['logo_url'] = asset($defaultLogoPath);
            $merged['logo_file_name'] = basename($defaultLogoPath);
        } else {
            $logo = $this->resolvePayslipLogo($logoPath);
            if ($logo === null) {
                $merged['logo_path'] = '';
                $merged['logo_url'] = '';
                $merged['logo_file_name'] = '';
            } else {
                $merged['logo_path'] = 'storage/' . self::PAYSLIP_LOGO_DIRECTORY . '/' . $logo['filename'];
                $merged['logo_url'] = asset($merged['logo_path']);
                $merged['logo_file_name'] = $logo['filename'];
            }
        }

        return $merged;
    }

    private function isGovernmentDeduction(string $label): bool
    {
        $normalized = strtolower($label);

        foreach (['sss', 'philhealth', 'pagibig', 'pag-ibig', 'withholding', 'tax'] as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function resolveCoverageDates(array $filters, int $month, int $year, int $periodId): array
    {
        if (!empty($filters['base_date_from']) && !empty($filters['base_date_to'])) {
            return [$filters['base_date_from'], $filters['base_date_to']];
        }

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        if ($periodId === 1) {
            return [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
            ];
        }

        if ($periodId === 2) {
            return [
                sprintf('%04d-%02d-16', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
            ];
        }

        return [
            sprintf('%04d-%02d-01', $year, $month),
            sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
        ];
    }

    private function formatDateShort(?string $date): string
    {
        if (!$date) {
            return '';
        }

        try {
            return date('d-M-y', strtotime($date));
        } catch (\Throwable) {
            return (string) $date;
        }
    }

    private function formatDateRange(?string $from, ?string $to): string
    {
        if (!$from || !$to) {
            return '';
        }

        $fromTimestamp = strtotime($from);
        $toTimestamp = strtotime($to);

        if (!$fromTimestamp || !$toTimestamp) {
            return trim($from . ' - ' . $to);
        }

        if (date('Y-m', $fromTimestamp) === date('Y-m', $toTimestamp)) {
            return date('F j', $fromTimestamp) . '-' . date('j, Y', $toTimestamp);
        }

        return date('F j, Y', $fromTimestamp) . ' - ' . date('F j, Y', $toTimestamp);
    }

    private function formatDateRangeLong(?string $from, ?string $to): string
    {
        if (!$from || !$to) {
            return '';
        }

        $fromTimestamp = strtotime($from);
        $toTimestamp = strtotime($to);

        if (!$fromTimestamp || !$toTimestamp) {
            return trim($from . ' - ' . $to);
        }

        return date('F j, Y', $fromTimestamp) . ' - ' . date('F j, Y', $toTimestamp);
    }

    private function legacyPeriodTitle(string $periodTitle, int $month, int $year): string
    {
        $monthName = strtoupper($this->monthName($month));
        $normalized = strtolower(trim($periodTitle));

        if (str_contains($normalized, '1st') || str_contains($normalized, 'first')) {
            return "Pay Slip - 1st Quincena {$monthName} {$year}";
        }

        if (str_contains($normalized, '2nd') || str_contains($normalized, 'second') || str_contains($normalized, '15th')) {
            return "Pay Slip - 2nd Quincena {$monthName} {$year}";
        }

        return "Pay Slip - {$periodTitle} {$monthName} {$year}";
    }

    private function validatedFilters(Request $request): array
    {
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');

        $rules = [
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
            'period_id'     => ['required', 'integer'],
            'on_hold'       => ['nullable', 'integer', 'in:0,1'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
        ];

        if (in_array($coverageType, ['weekly', 'custom'], true)) {
            $rules['base_date_from'] = ['required', 'date'];
            $rules['base_date_to'] = ['required', 'date', 'after_or_equal:base_date_from'];
        } else {
            $rules['base_date_from'] = ['nullable', 'date'];
            $rules['base_date_to'] = ['nullable', 'date', 'after_or_equal:base_date_from'];
        }

        $validated = $request->validate($rules);

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'month'         => (int) $validated['month'],
            'year'          => (int) $validated['year'],
            'period_id'     => (int) $validated['period_id'],
            'on_hold'       => (int) ($validated['on_hold'] ?? 0),
            'payroll_coverage_type' => $validated['payroll_coverage_type'] ?? 'cutoff',
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
        ];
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

    private function applyReleasedScope($query, string $alias = 'payrelease'): void
    {
        if (!Schema::hasColumn('payrelease', 'payrel')) {
            return;
        }

        $query->where("{$alias}.payrel", 1);
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cut-Off',
        };
    }

    private function formatEmployeeName(string $lname, string $fname, string $mname): string
    {
        $lname = trim($lname);
        $fname = trim($fname);
        $mname = trim($mname);
        $mi = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($lname . ', ' . $fname . $mi, ' ,');
    }

    private function formatEmployeeNameCenter(string $fname, string $mname, string $lname): string
    {
        $fname = trim($fname);
        $mname = trim($mname);
        $lname = trim($lname);
        $mi = $mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : '';

        return trim($fname . $mi . ' ' . $lname);
    }

    private function buildReportFilterSummary(
        ?int $branchId,
        ?int $departmentId,
        int $month,
        int $year,
        int $periodId,
        int $onHold,
        ?string $periodTitle = null,
        string $coverageType = 'cutoff',
        ?string $baseDateFrom = null,
        ?string $baseDateTo = null
    ): string {
        return 'month=' . $this->monthName($month)
            . ', year=' . $year
            . ', period=id=' . $periodId . ', title=' . ($periodTitle !== null && trim($periodTitle) !== '' ? trim($periodTitle) : 'Unknown')
            . ', ' . $this->formatBranchReference($branchId)
            . ', ' . $this->formatDepartmentReference($departmentId)
            . ', on_hold=' . ($onHold === 1 ? 'Yes' : 'No')
            . ', coverage=' . $this->coverageLabel($coverageType)
            . (($coverageType !== 'cutoff') ? ', from=' . ($baseDateFrom ?? 'N/A') . ', to=' . ($baseDateTo ?? 'N/A') : '');
    }

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'branch=All';
        }

        $branchName = ComBranch::query()
            ->where('id', $branchId)
            ->value('name');

        return 'branch=id=' . $branchId . ', name=' . (filled($branchName) ? trim((string) $branchName) : 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'department=All';
        }

        $departmentName = DepartmentModel::query()
            ->where('id', $departmentId)
            ->value('name');

        return 'department=id=' . $departmentId . ', name=' . (filled($departmentName) ? trim((string) $departmentName) : 'Unknown');
    }

    private function formatEmployeeReference(int $employeeId, string $employeeName): string
    {
        return 'id=' . $employeeId . ', name=' . (trim($employeeName) !== '' ? trim($employeeName) : 'Unknown');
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
            // Keep audit logging non-blocking for existing report behavior.
        }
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
}
