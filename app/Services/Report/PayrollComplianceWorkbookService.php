<?php

declare(strict_types=1);

namespace App\Services\Report;

use RuntimeException;
use ZipArchive;

class PayrollComplianceWorkbookService
{
    private const FIRST_DATA_ROW = 10;

    /** @var array<string, int> */
    private const DATA_STYLES = [
        'B' => 513, 'C' => 248, 'D' => 249, 'E' => 334, 'F' => 250, 'G' => 250,
        'H' => 251, 'I' => 251, 'J' => 252, 'K' => 253, 'L' => 253, 'M' => 254,
        'N' => 252, 'O' => 254, 'P' => 252, 'Q' => 254, 'R' => 252, 'S' => 252,
        'T' => 252, 'U' => 253, 'V' => 252, 'W' => 256, 'X' => 255, 'Y' => 252,
        'Z' => 255, 'AA' => 252, 'AB' => 255, 'AC' => 252, 'AD' => 255, 'AE' => 252,
        'AF' => 406, 'AG' => 252, 'AH' => 255, 'AI' => 252, 'AJ' => 255, 'AK' => 252,
        'AL' => 255, 'AM' => 252, 'AN' => 255, 'AO' => 252, 'AP' => 255, 'AQ' => 252,
        'AR' => 255, 'AS' => 252, 'AT' => 252, 'AU' => 256, 'AV' => 412, 'AW' => 412,
        'AX' => 412, 'AY' => 412, 'AZ' => 412, 'BA' => 412, 'BB' => 412, 'BC' => 412,
        'BD' => 412, 'BE' => 412, 'BF' => 412, 'BG' => 412, 'BH' => 256, 'BI' => 252,
        'BJ' => 252,
    ];

    /** @var array<string, string> */
    private const HEADERS = [
        'B' => 'ID-NO.', 'C' => 'Name', 'D' => 'ACCOUNT NO', 'E' => 'DEPARTMENT', 'F' => 'Position',
        'G' => 'Tagging', 'H' => 'Monthly', 'I' => 'Semi Monthly', 'J' => 'Daily Rate',
        'K' => 'Expected R- Days', 'L' => 'Days Worked', 'M' => 'Late', 'N' => "Late\n(-)",
        'O' => 'Undertime', 'P' => "Undertime\n(-)", 'Q' => "Paid Leaves Used\nin days",
        'R' => 'Paid Leaves (+)', 'S' => 'Earned Leave Credits 2026', 'T' => 'Remaining Leave Credits',
        'U' => 'Days Worked Adjustment', 'V' => 'Days Worked Adjustment (+)',
        'W' => 'Semi Net Monthly Basic Pay', 'X' => 'Regular Day Overtime',
        'Y' => 'Regular Day Overtime (+)', 'Z' => 'RD - Overtime', 'AA' => 'RD - Overtime (+)',
        'AB' => 'Regular Holiday', 'AC' => "Regular Holiday\n(+)" , 'AD' => 'RH Overtime',
        'AE' => 'RH Overtime (+)', 'AF' => 'SNW Holiday', 'AG' => 'SNW Holiday (+)',
        'AH' => 'SNW Overtime', 'AI' => 'SNW Overtime (+)', 'AJ' => 'RH x Rest day',
        'AK' => 'RH x Rest day (+)', 'AL' => 'SNW x Rest day', 'AM' => 'SNW x Rest day (+)',
        'AN' => 'Night Shift', 'AO' => 'Night Shift (+)', 'AP' => 'Night Shift Overtime',
        'AQ' => 'Night Shift Overtime (+)', 'AR' => 'Service Charge', 'AS' => 'Meal Allowance',
        'AT' => 'Adjustment (+)', 'AU' => 'Gross Compensation', 'AV' => 'SSS (-)', 'AW' => 'PHIC (-)',
        'AX' => 'HDMF (-)', 'AY' => 'SSS Salary Loan', 'AZ' => 'SSS Calamity Loan',
        'BA' => 'HDMF Salary Loan', 'BB' => 'HDMF Calamity Loan', 'BC' => 'Jewelry (-)',
        'BD' => 'VALE (-)', 'BE' => "Retention\n(-)", 'BF' => "CHARGES\n(-)",
        'BG' => 'Improper Uniform (-)', 'BH' => 'Net Pay', 'BI' => 'Allowance (+)',
        'BJ' => '13th month Pay',
    ];

    /** @var list<string> */
    private const NUMERIC_COLUMNS = [
        'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W',
        'X', 'Y', 'Z', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK',
        'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AV', 'AW', 'AX',
        'AY', 'AZ', 'BA', 'BB', 'BC', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ',
    ];

    public function create(array $payload): string
    {
        $template = resource_path('templates/payroll_compliance_detailed.xlsx');
        if (!is_file($template)) {
            throw new RuntimeException('Payroll compliance workbook template is missing.');
        }

        $target = tempnam(sys_get_temp_dir(), 'payroll_compliance_');
        if ($target === false || !copy($template, $target)) {
            throw new RuntimeException('Unable to prepare the payroll compliance workbook.');
        }

        $source = new ZipArchive();
        if ($source->open($template) !== true) {
            @unlink($target);
            throw new RuntimeException('Unable to read the payroll compliance workbook template.');
        }

        $styles = $source->getFromName('xl/styles.xml');
        $theme = $source->getFromName('xl/theme/theme1.xml');
        $source->close();

        if (!is_string($styles) || $styles === '') {
            @unlink($target);
            throw new RuntimeException('The payroll compliance workbook styles are unavailable.');
        }

        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::OVERWRITE) !== true) {
            @unlink($target);
            throw new RuntimeException('Unable to create the payroll compliance workbook.');
        }

        $logo = $this->resolveLogo($payload);
        $lastRow = $this->lastPrintableRow(count($payload['rows'] ?? []));
        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml($theme !== false, $logo));
        $zip->addFromString('_rels/.rels', $this->rootRelationshipsXml());
        $zip->addFromString('docProps/core.xml', $this->corePropertiesXml());
        $zip->addFromString('docProps/app.xml', $this->appPropertiesXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($lastRow));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml($theme !== false));
        $zip->addFromString('xl/styles.xml', $styles);
        if (is_string($theme) && $theme !== '') {
            $zip->addFromString('xl/theme/theme1.xml', $theme);
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($payload, $logo !== null));
        if ($logo !== null) {
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $this->worksheetRelationshipsXml());
            $zip->addFromString('xl/drawings/drawing1.xml', $this->drawingXml());
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $this->drawingRelationshipsXml($logo['extension']));
            $zip->addFromString('xl/media/logo.' . $logo['extension'], $logo['contents']);
        }
        $zip->close();

        return $target;
    }

    private function worksheetXml(array $payload, bool $hasLogo): string
    {
        $rows = array_values($payload['rows'] ?? []);
        $dataEnd = self::FIRST_DATA_ROW + max(count($rows), 1) - 1;
        $totalRow = $dataEnd + 2;
        $preparedLabelRow = $totalRow + 3;
        $preparedNameRow = $totalRow + 5;
        $preparedPositionRow = $totalRow + 6;
        $approvedLabelRow = $totalRow + 9;
        $approvedNameRow = $totalRow + 11;
        $approvedPositionRow = $totalRow + 12;
        $remarksLabelRow = $totalRow + 15;
        $remarksRow = $totalRow + 16;

        $sheetRows = $this->headerRows($payload, $hasLogo);

        if ($rows === []) {
            $sheetRows[] = $this->emptyDataRow(self::FIRST_DATA_ROW);
        } else {
            foreach ($rows as $index => $row) {
                $sheetRows[] = $this->dataRow(self::FIRST_DATA_ROW + $index, $row);
            }
        }

        $sheetRows[] = $this->totalRow($totalRow, $dataEnd, count($rows));
        $sheetRows[] = $this->textRow($preparedLabelRow, ['B' => ['PREPARED BY:', 446], 'AU' => ['VERIFIED BY:', 289]]);
        $sheetRows[] = $this->textRow($preparedNameRow, [
            'B' => [$payload['prepared_by_name'] ?? 'MA. SOCORRO G. SOBERANO, RPm', 306],
            'AU' => [$payload['verified_by_name'] ?? 'ATTY. ALYSSA DANICA L. TAN, CPA', 291],
        ]);
        $sheetRows[] = $this->textRow($preparedPositionRow, [
            'B' => [$payload['prepared_by_position'] ?? 'HR/PAYROLL - TEAM LEAD', 446],
            'AU' => [$payload['verified_by_position'] ?? 'ADGI CHO - MANAGING DIRECTOR', 296],
        ]);
        $sheetRows[] = $this->textRow($approvedLabelRow, ['B' => ['APPROVED BY:', 446]]);
        $sheetRows[] = $this->textRow($approvedNameRow, ['B' => [$payload['approved_by_name'] ?? 'AR. ARMANDO S. TAN/MS EDINA L. TAN', 306]]);
        $sheetRows[] = $this->textRow($approvedPositionRow, ['B' => [$payload['approved_by_position'] ?? 'PRESIDENT/VICE PRESIDENT', 446]]);
        $sheetRows[] = $this->textRow($remarksLabelRow, ['B' => ['REMARKS:', 431]]);
        $sheetRows[] = $this->textRow($remarksRow, ['B' => [$payload['remarks'] ?? 'Mandatory Contributions Alignment', 288]]);

        $merges = $this->headerMerges();
        $merges[] = "B{$preparedLabelRow}:D{$preparedLabelRow}";
        $merges[] = "B{$preparedPositionRow}:D{$preparedPositionRow}";
        $merges[] = "B{$approvedLabelRow}:D{$approvedLabelRow}";
        $merges[] = "B{$approvedPositionRow}:D{$approvedPositionRow}";

        $mergeXml = '<mergeCells count="' . count($merges) . '">'
            . implode('', array_map(fn (string $range) => '<mergeCell ref="' . $range . '"/>', $merges))
            . '</mergeCells>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="B2:BJ' . $remarksRow . '"/>'
            . '<sheetViews><sheetView showGridLines="0" view="pageBreakPreview" zoomScale="64" zoomScaleNormal="64" workbookViewId="0">'
            . '<pane xSplit="11" ySplit="9" topLeftCell="L10" activePane="bottomRight" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultColWidth="8.77734375" defaultRowHeight="10.5" customHeight="1"/>'
            . $this->columnsXml($payload)
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . '<autoFilter ref="B8:BJ' . $dataEnd . '"/>'
            . $mergeXml
            . '<printOptions horizontalCentered="1"/>'
            . '<pageMargins left="0.25" right="0.25" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="14" scale="18" fitToHeight="0" orientation="landscape" horizontalDpi="360" verticalDpi="360"/>'
            . ($hasLogo ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';
    }

    /** @return list<string> */
    private function headerRows(array $payload, bool $hasLogo): array
    {
        $period = (string) ($payload['register_period_label'] ?? $payload['period_label'] ?? '');
        $coverageEnd = (string) ($payload['coverage_end'] ?? '');
        $payOut = (string) ($payload['pay_out_period'] ?? $coverageEnd);

        $row8 = [];
        $row9 = [];
        foreach (self::HEADERS as $column => $label) {
            $style = match ($column) {
                'D' => 448,
                'G', 'H', 'I' => 454,
                'J', 'M', 'N', 'P', 'AC', 'AG', 'AT', 'BD', 'BE', 'BF', 'BH', 'BJ' => 455,
                'K', 'L', 'O', 'Q', 'R', 'U', 'V', 'W', 'AD', 'AE', 'AF', 'AH', 'AI', 'AJ', 'AK',
                'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AR', 'AS', 'AV', 'AW', 'AX', 'BC', 'BG', 'BI' => 452,
                'X', 'Y', 'Z', 'AA', 'AB' => 450,
                'AY', 'AZ', 'BA', 'BB' => 458,
                default => 447,
            };

            if ($column === 'S' || $column === 'T' || in_array($column, ['AZ', 'BB'], true)) {
                continue;
            }
            $row8[] = $this->inlineCell($column . '8', match ($column) {
                'AY' => 'SSS LOAN',
                'BA' => 'HDMF LOAN',
                default => $label,
            }, $style);
        }

        $reportYear = (int) ($payload['report_year'] ?? date('Y'));
        $row9[] = $this->inlineCell('S9', 'Earned Leave Credits ' . $reportYear, 433);
        $row9[] = $this->inlineCell('T9', self::HEADERS['T'], 433);
        foreach (['AY', 'AZ', 'BA', 'BB'] as $column) {
            $row9[] = $this->inlineCell($column . '9', self::HEADERS[$column], 433);
        }

        $labelColumn = $hasLogo ? 'C' : 'B';
        $valueColumn = $hasLogo ? 'D' : 'C';

        return [
            '<row r="2" ht="15" customHeight="1">' . $this->inlineCell($labelColumn . '2', (string) ($payload['company_name'] ?? 'A&D GROUP INCORPORATED'), 228) . '</row>',
            '<row r="3">' . $this->inlineCell($labelColumn . '3', (string) ($payload['register_title'] ?? 'Payroll Register'), 235) . '</row>',
            '<row r="4">' . $this->inlineCell($labelColumn . '4', 'Payroll Period:', 235) . $this->inlineCell($valueColumn . '4', $period, 235) . '</row>',
            '<row r="5">' . $this->inlineCell($labelColumn . '5', 'Pay out Period:', 235) . $this->inlineCell($valueColumn . '5', $payOut, 398) . '</row>',
            '<row r="8" ht="40" customHeight="1">' . implode('', $row8) . '</row>',
            '<row r="9" ht="32" customHeight="1">' . implode('', $row9) . '</row>',
        ];
    }

    private function dataRow(int $rowNumber, array $row): string
    {
        $deductionsOutsideBasic = (float) ($row['sss'] ?? 0)
            + (float) ($row['philhealth'] ?? 0)
            + (float) ($row['pagibig'] ?? 0)
            + (float) ($row['sss_salary_loan'] ?? 0)
            + (float) ($row['sss_calamity_loan'] ?? 0)
            + (float) ($row['hdmf_salary_loan'] ?? 0)
            + (float) ($row['hdmf_calamity_loan'] ?? 0)
            + (float) ($row['jewelry'] ?? 0)
            + (float) ($row['vale'] ?? 0)
            + (float) ($row['retention'] ?? 0)
            + (float) ($row['charges'] ?? 0)
            + (float) ($row['improper_uniform'] ?? 0)
            + (float) ($row['withholding_tax'] ?? 0)
            + (float) ($row['other_deductions'] ?? 0);

        $basicNet = (float) ($row['basic_salary'] ?? 0)
            - (float) ($row['late_deduction'] ?? 0)
            - (float) ($row['undertime_deduction'] ?? 0)
            - (float) ($row['absence_deduction'] ?? 0);

        $values = [
            'B' => $row['employee_id'] ?? '', 'C' => $row['full_name'] ?? '', 'D' => $row['account_no'] ?? '',
            'E' => $row['department'] ?? '', 'F' => $row['position'] ?? '', 'G' => $row['tagging'] ?? '',
            'H' => $row['monthly_salary'] ?? 0, 'I' => $row['semi_monthly_salary'] ?? 0,
            'J' => $row['daily_rate'] ?? 0, 'K' => $row['expected_days'] ?? null,
            'L' => $row['days_present'] ?? 0, 'M' => $row['late_minutes'] ?? null,
            'N' => -(float) ($row['late_deduction'] ?? 0), 'O' => $row['undertime_minutes'] ?? null,
            'P' => -(float) ($row['undertime_deduction'] ?? 0), 'Q' => $row['paid_leave_days'] ?? 0,
            'R' => $row['paid_leave_amount'] ?? 0, 'S' => $row['total_paid_leaves'] ?? 0,
            'T' => $row['remaining_leaves'] ?? 0, 'U' => $row['days_worked_adjustment'] ?? null,
            'V' => $row['days_worked_adjustment_amount'] ?? null, 'W' => $basicNet,
            'X' => $row['overtime_hours'] ?? null, 'Y' => $row['regular_overtime'] ?? 0,
            'Z' => $row['rest_day_overtime_hours'] ?? null,
            'AA' => ((float) ($row['rest_day_overtime'] ?? 0) + (float) ($row['rest_day_duty'] ?? 0)),
            'AB' => $row['regular_holiday_days'] ?? null, 'AC' => $row['regular_holiday'] ?? 0,
            'AD' => $row['regular_holiday_overtime_hours'] ?? null, 'AE' => $row['regular_holiday_overtime'] ?? 0,
            'AF' => $row['special_holiday_days'] ?? null, 'AG' => $row['special_holiday'] ?? 0,
            'AH' => $row['special_holiday_overtime_hours'] ?? null, 'AI' => $row['special_holiday_overtime'] ?? 0,
            'AJ' => $row['regular_holiday_rest_day_days'] ?? null, 'AK' => $row['regular_holiday_rest_day'] ?? 0,
            'AL' => $row['special_holiday_rest_day_days'] ?? null, 'AM' => $row['special_holiday_rest_day'] ?? 0,
            'AN' => $row['night_shift_hours'] ?? null, 'AO' => $row['night_shift'] ?? 0,
            'AP' => $row['night_shift_overtime_hours'] ?? null, 'AQ' => $row['night_shift_overtime'] ?? 0,
            'AR' => $row['service_charge'] ?? 0, 'AS' => $row['meal_allowance'] ?? 0,
            'AT' => ((float) ($row['adjustment'] ?? 0) + (float) ($row['benefits'] ?? 0) + (float) ($row['other_earnings'] ?? 0)),
            'AV' => -(float) ($row['sss'] ?? 0), 'AW' => -(float) ($row['philhealth'] ?? 0),
            'AX' => -(float) ($row['pagibig'] ?? 0), 'AY' => -(float) ($row['sss_salary_loan'] ?? 0),
            'AZ' => -(float) ($row['sss_calamity_loan'] ?? 0), 'BA' => -(float) ($row['hdmf_salary_loan'] ?? 0),
            'BB' => -(float) ($row['hdmf_calamity_loan'] ?? 0), 'BC' => -(float) ($row['jewelry'] ?? 0),
            'BD' => -(float) ($row['vale'] ?? 0), 'BE' => -(float) ($row['retention'] ?? 0),
            'BF' => -($deductionsOutsideBasic - (float) ($row['sss'] ?? 0) - (float) ($row['philhealth'] ?? 0)
                - (float) ($row['pagibig'] ?? 0) - (float) ($row['sss_salary_loan'] ?? 0)
                - (float) ($row['sss_calamity_loan'] ?? 0) - (float) ($row['hdmf_salary_loan'] ?? 0)
                - (float) ($row['hdmf_calamity_loan'] ?? 0) - (float) ($row['jewelry'] ?? 0)
                - (float) ($row['vale'] ?? 0) - (float) ($row['retention'] ?? 0)
                - (float) ($row['improper_uniform'] ?? 0)),
            'BG' => -(float) ($row['improper_uniform'] ?? 0),
            'BI' => ((float) ($row['allowances'] ?? 0) + (float) ($row['travel_allowance'] ?? 0)),
            'BJ' => $row['thirteenth_month'] ?? 0,
        ];

        $cells = [];
        foreach (self::DATA_STYLES as $column => $style) {
            $cell = $column . $rowNumber;
            if ($column === 'AU') {
                $cells[] = $this->formulaCell($cell, "SUM(W{$rowNumber},Y{$rowNumber},AA{$rowNumber},AC{$rowNumber},AE{$rowNumber},AG{$rowNumber},AI{$rowNumber},AK{$rowNumber},AM{$rowNumber},AO{$rowNumber},AQ{$rowNumber}:AT{$rowNumber})", $style);
            } elseif ($column === 'BH') {
                $cells[] = $this->formulaCell($cell, "SUM(AU{$rowNumber}:BG{$rowNumber},BI{$rowNumber})", $style);
            } elseif (in_array($column, ['B', 'C', 'D', 'E', 'F', 'G'], true)) {
                $cells[] = $this->inlineCell($cell, (string) ($values[$column] ?? ''), $style);
            } elseif (in_array($column, ['S', 'T'], true) && $values[$column] === null) {
                $cells[] = $this->inlineCell($cell, 'Not Initialized', $style);
            } elseif ($values[$column] === null) {
                $cells[] = $this->inlineCell($cell, '-', $style);
            } else {
                $cells[] = $this->numberCell($cell, (float) ($values[$column] ?? 0), $style);
            }
        }

        return '<row r="' . $rowNumber . '" ht="15" customHeight="1">' . implode('', $cells) . '</row>';
    }

    private function emptyDataRow(int $rowNumber): string
    {
        $cells = [];
        foreach (self::DATA_STYLES as $column => $style) {
            $cells[] = in_array($column, ['B', 'C', 'D', 'E', 'F', 'G'], true)
                ? $this->inlineCell($column . $rowNumber, '', $style)
                : $this->numberCell($column . $rowNumber, 0, $style);
        }

        return '<row r="' . $rowNumber . '">' . implode('', $cells) . '</row>';
    }

    private function totalRow(int $rowNumber, int $dataEnd, int $dataCount): string
    {
        $cells = [$this->inlineCell('F' . $rowNumber, 'TOTAL', 266)];
        foreach (self::NUMERIC_COLUMNS as $column) {
            if (in_array($column, ['H', 'I', 'J'], true)) {
                $cells[] = $this->inlineCell($column . $rowNumber, '-', 267);
            } elseif ($dataCount === 0) {
                $cells[] = $this->inlineCell($column . $rowNumber, '-', 267);
            } else {
                $cells[] = $this->formulaCell(
                    $column . $rowNumber,
                    "IF(COUNT({$column}10:{$column}{$dataEnd})=0,\"-\",SUBTOTAL(9,{$column}10:{$column}{$dataEnd}))",
                    267
                );
            }
        }

        return '<row r="' . $rowNumber . '" ht="18" customHeight="1">' . implode('', $cells) . '</row>';
    }

    /** @param array<string, array{0: mixed, 1: int}> $cells */
    private function textRow(int $rowNumber, array $cells): string
    {
        $xml = [];
        foreach ($cells as $column => [$value, $style]) {
            $xml[] = $this->inlineCell($column . $rowNumber, (string) $value, $style);
        }

        return '<row r="' . $rowNumber . '">' . implode('', $xml) . '</row>';
    }

    private function inlineCell(string $reference, string $value, int $style): string
    {
        $preserve = trim($value) !== $value || str_contains($value, "\n") ? ' xml:space="preserve"' : '';

        return '<c r="' . $reference . '" s="' . $style . '" t="inlineStr"><is><t' . $preserve . '>'
            . $this->xml($value) . '</t></is></c>';
    }

    private function numberCell(string $reference, float $value, int $style): string
    {
        $normalized = abs($value) < 0.0000001 ? '0' : rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return '<c r="' . $reference . '" s="' . $style . '"><v>' . $normalized . '</v></c>';
    }

    private function formulaCell(string $reference, string $formula, int $style): string
    {
        return '<c r="' . $reference . '" s="' . $style . '"><f>' . $this->xml($formula) . '</f></c>';
    }

    /** @return list<string> */
    private function headerMerges(): array
    {
        $vertical = [
            'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R',
            'U', 'V', 'W', 'X', 'Y', 'Z', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI',
            'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AV', 'AW',
            'AX', 'BC', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ',
        ];
        $merges = array_map(fn (string $column) => "{$column}8:{$column}9", $vertical);
        $merges[] = 'AY8:AZ8';
        $merges[] = 'BA8:BB8';

        return $merges;
    }

    private function columnsXml(array $payload): string
    {
        $accountHidden = ! (bool) ($payload['show_account_number'] ?? false) ? ' hidden="1"' : '';
        $taggingHidden = ! (bool) ($payload['show_tagging'] ?? false) ? ' hidden="1"' : '';

        return '<cols>'
            . '<col min="1" max="1" width="1.77734375" customWidth="1"/>'
            . '<col min="2" max="2" width="15" customWidth="1"/>'
            . '<col min="3" max="3" width="30.77734375" customWidth="1"/>'
            . '<col min="4" max="4" width="14.21875"' . $accountHidden . ' customWidth="1"/>'
            . '<col min="5" max="5" width="23.33203125" customWidth="1"/>'
            . '<col min="6" max="6" width="19.88671875" customWidth="1"/>'
            . '<col min="7" max="7" width="12.5546875"' . $taggingHidden . ' customWidth="1"/>'
            . '<col min="8" max="8" width="17.33203125" customWidth="1"/>'
            . '<col min="9" max="9" width="14.88671875" customWidth="1"/>'
            . '<col min="10" max="10" width="9.77734375" customWidth="1"/>'
            . '<col min="11" max="11" width="11.21875" customWidth="1"/>'
            . '<col min="12" max="12" width="9.77734375" customWidth="1"/>'
            . '<col min="13" max="13" width="7.33203125" customWidth="1"/>'
            . '<col min="14" max="14" width="12.109375" customWidth="1"/>'
            . '<col min="15" max="15" width="12.44140625" customWidth="1"/>'
            . '<col min="16" max="16" width="14" customWidth="1"/>'
            . '<col min="17" max="20" width="14" customWidth="1"/>'
            . '<col min="21" max="22" width="16.6640625" customWidth="1"/>'
            . '<col min="23" max="23" width="16.109375" customWidth="1"/>'
            . '<col min="24" max="24" width="13.5546875" customWidth="1"/>'
            . '<col min="25" max="25" width="14.77734375" customWidth="1"/>'
            . '<col min="26" max="27" width="13.88671875" customWidth="1"/>'
            . '<col min="28" max="28" width="10.5546875" customWidth="1"/>'
            . '<col min="29" max="29" width="14.77734375" customWidth="1"/>'
            . '<col min="30" max="30" width="11.44140625" customWidth="1"/>'
            . '<col min="31" max="31" width="13.33203125" customWidth="1"/>'
            . '<col min="32" max="32" width="10.44140625" customWidth="1"/>'
            . '<col min="33" max="33" width="14.77734375" customWidth="1"/>'
            . '<col min="34" max="34" width="14" customWidth="1"/>'
            . '<col min="35" max="44" width="11.109375" customWidth="1"/>'
            . '<col min="45" max="45" width="13.33203125" customWidth="1"/>'
            . '<col min="46" max="46" width="14.77734375" customWidth="1"/>'
            . '<col min="47" max="47" width="27.6640625" customWidth="1"/>'
            . '<col min="48" max="54" width="14.33203125" customWidth="1"/>'
            . '<col min="55" max="55" width="12.109375" customWidth="1"/>'
            . '<col min="56" max="56" width="15.77734375" customWidth="1"/>'
            . '<col min="57" max="57" width="15.33203125" customWidth="1"/>'
            . '<col min="58" max="58" width="14.33203125" customWidth="1"/>'
            . '<col min="59" max="59" width="13.5546875" customWidth="1"/>'
            . '<col min="60" max="60" width="16.21875" customWidth="1"/>'
            . '<col min="61" max="61" width="13.5546875" customWidth="1"/>'
            . '<col min="62" max="62" width="16.21875" customWidth="1"/>'
            . '</cols>';
    }

    private function lastPrintableRow(int $rowCount): int
    {
        $dataEnd = self::FIRST_DATA_ROW + max($rowCount, 1) - 1;

        return $dataEnd + 18;
    }

    private function contentTypesXml(bool $hasTheme, ?array $logo): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . ($logo !== null ? '<Default Extension="' . $logo['extension'] . '" ContentType="' . $logo['content_type'] . '"/>' : '')
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . ($logo !== null ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . ($hasTheme ? '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>' : '')
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    /** @return array{extension: string, content_type: string, contents: string}|null */
    private function resolveLogo(array $payload): ?array
    {
        if (! (bool) ($payload['show_logo'] ?? false)) {
            return null;
        }

        $relativePath = ltrim(str_replace('\\', '/', trim((string) ($payload['logo_path'] ?? ''))), '/');
        if ($relativePath === '') {
            return null;
        }

        $candidates = [public_path($relativePath)];
        if (str_starts_with($relativePath, 'storage/')) {
            $candidates[] = storage_path('app/public/' . substr($relativePath, strlen('storage/')));
        }

        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $path = $candidate;
                break;
            }
        }

        if ($path === null) {
            return null;
        }

        $image = @getimagesize($path);
        $mime = is_array($image) ? (string) ($image['mime'] ?? '') : '';
        $type = match ($mime) {
            'image/png' => ['extension' => 'png', 'content_type' => 'image/png'],
            'image/jpeg' => ['extension' => 'jpg', 'content_type' => 'image/jpeg'],
            default => null,
        };
        $contents = file_get_contents($path);

        if ($type === null || ! is_string($contents) || $contents === '') {
            return null;
        }

        return array_merge($type, ['contents' => $contents]);
    }

    private function worksheetRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';
    }

    private function drawingRelationshipsXml(string $extension): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.' . $extension . '"/>'
            . '</Relationships>';
    }

    private function drawingXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor><xdr:from><xdr:col>1</xdr:col><xdr:colOff>95250</xdr:colOff>'
            . '<xdr:row>1</xdr:row><xdr:rowOff>47625</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="952500" cy="523875"/><xdr:pic><xdr:nvPicPr>'
            . '<xdr:cNvPr id="2" name="Payroll Compliance Logo"/><xdr:cNvPicPr/></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="952500" cy="523875"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:ln><a:noFill/></a:ln></xdr:spPr>'
            . '</xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>';
    }

    private function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(int $lastRow): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView xWindow="0" yWindow="0" windowWidth="28800" windowHeight="15720"/></bookViews>'
            . '<sheets><sheet name="Detailed" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm.Print_Area" localSheetId="0">Detailed!$B$2:$BJ$' . $lastRow . '</definedName>'
            . '<definedName name="_xlnm.Print_Titles" localSheetId="0">Detailed!$8:$9</definedName></definedNames>'
            . '<calcPr calcId="191029" fullCalcOnLoad="1" forceFullCalc="1" calcMode="auto"/>'
            . '</workbook>';
    }

    private function workbookRelationshipsXml(bool $hasTheme): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . ($hasTheme ? '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>' : '')
            . '</Relationships>';
    }

    private function corePropertiesXml(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>HRMIS Payroll</dc:creator><cp:lastModifiedBy>HRMIS Payroll</cp:lastModifiedBy>'
            . '<dc:title>Payroll Compliance Detailed Register</dc:title>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private function appPropertiesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>HRMIS Payroll</Application><DocSecurity>0</DocSecurity><ScaleCrop>false</ScaleCrop>'
            . '<HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>1</vt:i4></vt:variant></vt:vector></HeadingPairs>'
            . '<TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>Detailed</vt:lpstr></vt:vector></TitlesOfParts>'
            . '</Properties>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
