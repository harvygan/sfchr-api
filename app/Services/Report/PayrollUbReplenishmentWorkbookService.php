<?php

declare(strict_types=1);

namespace App\Services\Report;

use RuntimeException;
use ZipArchive;

class PayrollUbReplenishmentWorkbookService
{
    private const FIRST_DATA_ROW = 7;

    public function create(array $payload): string
    {
        $template = resource_path('templates/payroll_compliance_detailed.xlsx');
        if (! is_file($template)) {
            throw new RuntimeException('Payroll workbook template is missing.');
        }

        $target = tempnam(sys_get_temp_dir(), 'ub_replenishment_');
        if ($target === false) {
            throw new RuntimeException('Unable to prepare the UB replenishment workbook.');
        }

        $source = new ZipArchive();
        if ($source->open($template) !== true) {
            @unlink($target);
            throw new RuntimeException('Unable to read the payroll workbook template.');
        }

        $styles = $source->getFromName('xl/styles.xml');
        $theme = $source->getFromName('xl/theme/theme1.xml');
        $source->close();

        if (! is_string($styles) || $styles === '') {
            @unlink($target);
            throw new RuntimeException('The payroll workbook styles are unavailable.');
        }

        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::OVERWRITE) !== true) {
            @unlink($target);
            throw new RuntimeException('Unable to create the UB replenishment workbook.');
        }

        $lastRow = $this->lastPrintableRow(count($payload['rows'] ?? []));
        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(is_string($theme) && $theme !== ''));
        $zip->addFromString('_rels/.rels', $this->rootRelationshipsXml());
        $zip->addFromString('docProps/core.xml', $this->corePropertiesXml());
        $zip->addFromString('docProps/app.xml', $this->appPropertiesXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($lastRow));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml(is_string($theme) && $theme !== ''));
        $zip->addFromString('xl/styles.xml', $styles);
        if (is_string($theme) && $theme !== '') {
            $zip->addFromString('xl/theme/theme1.xml', $theme);
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($payload));
        $zip->close();

        return $target;
    }

    private function worksheetXml(array $payload): string
    {
        $rows = array_values($payload['rows'] ?? []);
        $dataCount = count($rows);
        $dataEnd = self::FIRST_DATA_ROW + max($dataCount, 1) - 1;
        $summaryStart = $dataEnd + 1;
        $salaryRow = $summaryStart;
        $holdRow = $summaryStart + 1;
        $totalRow = $summaryStart + 2;
        $preparedLabelRow = $totalRow + 3;
        $preparedNameRow = $totalRow + 6;
        $preparedPositionRow = $totalRow + 7;
        $reviewedLabelRow = $totalRow + 10;
        $reviewedNameRow = $totalRow + 13;
        $reviewedPositionRow = $totalRow + 14;

        $sheetRows = [
            '<row r="3" ht="23.4" customHeight="1">' . $this->inlineCell('B3', (string) ($payload['company_name'] ?? 'A&D GROUP INCORPORATED'), 481) . '</row>',
            '<row r="4" ht="23.4" customHeight="1">' . $this->inlineCell('B4', (string) ($payload['period_label'] ?? ''), 509) . '</row>',
            '<row r="5">' . $this->blankStyledCells(5, ['B' => 343, 'C' => 425, 'D' => 425, 'E' => 425, 'F' => 425, 'G' => 425, 'H' => 425]) . '</row>',
            '<row r="6" ht="44.4" customHeight="1">'
                . $this->inlineCell('B6', 'AGI NO.', 347)
                . $this->inlineCell('C6', 'NAME', 347)
                . $this->inlineCell('D6', 'DEPARTMENT', 347)
                . $this->inlineCell('E6', 'ACCOUNT NUMBER', 347)
                . $this->inlineCell('F6', 'POSITION', 347)
                . $this->inlineCell('G6', 'TOTAL SALARY', 347)
                . $this->inlineCell('H6', "TOTAL SALARY AMOUNT\nPER DEPARTMENT", 348)
                . '</row>',
        ];

        $merges = ['B3:H3', 'B4:H4'];
        if ($rows === []) {
            $sheetRows[] = $this->emptyDataRow(self::FIRST_DATA_ROW);
        } else {
            $groups = $this->departmentGroups($rows);
            foreach ($rows as $index => $row) {
                $rowNumber = self::FIRST_DATA_ROW + $index;
                $group = $groups[$index];
                $groupAmount = array_sum(array_map(
                    static fn (array $member): float => (float) ($member['total'] ?? 0),
                    array_slice($rows, $group['start'], $group['end'] - $group['start'] + 1)
                ));
                $groupTotal = $group['start'] === $index
                    ? $this->formulaCell(
                        'H' . $rowNumber,
                        'SUM(G' . (self::FIRST_DATA_ROW + $group['start']) . ':G' . (self::FIRST_DATA_ROW + $group['end']) . ')',
                        478,
                        $groupAmount
                    )
                    : '';

                $sheetRows[] = '<row r="' . $rowNumber . '">'
                    . $this->inlineCell('B' . $rowNumber, (string) ($row['employee_code'] ?? ''), 349)
                    . $this->inlineCell('C' . $rowNumber, (string) ($row['employee_name'] ?? ''), 349)
                    . $this->inlineCell('D' . $rowNumber, (string) ($row['department'] ?? ''), 350)
                    . $this->inlineCell('E' . $rowNumber, (string) ($row['acct_no'] ?? ''), 350)
                    . $this->inlineCell('F' . $rowNumber, (string) ($row['position'] ?? ''), 350)
                    . $this->numberCell('G' . $rowNumber, (float) ($row['total'] ?? 0), 351)
                    . $groupTotal
                    . '</row>';

                if ($group['start'] === $index && $group['end'] > $index) {
                    $merges[] = 'H' . $rowNumber . ':H' . (self::FIRST_DATA_ROW + $group['end']);
                }
            }
        }

        $payrollTotal = array_sum(array_map(static fn (array $row): float => (float) ($row['total'] ?? 0), $rows));
        $normalFormula = (int) ($payload['on_hold'] ?? 0) === 0 && $dataCount > 0 ? "SUM(G7:G{$dataEnd})" : null;
        $holdFormula = (int) ($payload['on_hold'] ?? 0) === 1 && $dataCount > 0 ? "SUM(G7:G{$dataEnd})" : null;
        $normalAmount = $normalFormula === null ? 0.0 : $payrollTotal;
        $holdAmount = $holdFormula === null ? 0.0 : $payrollTotal;
        $sheetRows[] = $this->summaryRow($salaryRow, 'ADGI TOTAL SALARY', $normalFormula, $normalAmount, false);
        $sheetRows[] = $this->summaryRow(
            $holdRow,
            'ADGI HOLD SALARY',
            $holdFormula,
            $holdAmount,
            ! (bool) ($payload['show_hold_salary_row'] ?? false)
        );
        $sheetRows[] = '<row r="' . $totalRow . '">'
            . $this->blankStyledCells($totalRow, ['B' => 352, 'C' => 352, 'D' => 352])
            . $this->inlineCell('E' . $totalRow, 'TOTAL', 353)
            . $this->blankStyledCells($totalRow, ['F' => 424, 'G' => 424])
            . $this->formulaCell('H' . $totalRow, "SUM(H{$salaryRow}:H{$holdRow})", 356, $payrollTotal)
            . '</row>';

        $sheetRows[] = $this->textRow($preparedLabelRow, [
            'B' => ['Prepared by:', 343], 'F' => ['Released by:', 343],
        ]);
        $sheetRows[] = $this->textRow($preparedNameRow, [
            'B' => [$payload['prepared_by_name'] ?? 'Ma. Socorro G. Soberano, RPm', 344],
            'F' => [$payload['released_by_name'] ?? 'Ericka C. Villanueva', 344],
        ]);
        $sheetRows[] = $this->textRow($preparedPositionRow, [
            'B' => [$payload['prepared_by_position'] ?? 'HR/Payroll - Team Lead', 345],
            'F' => [$payload['released_by_position'] ?? 'Treasury & Finance - Team Lead', 345],
        ]);
        $sheetRows[] = $this->textRow($reviewedLabelRow, [
            'B' => ['Reviewed by:', 343], 'F' => ['Approved by:', 343],
        ]);
        $sheetRows[] = $this->textRow($reviewedNameRow, [
            'B' => [$payload['reviewed_by_name'] ?? 'Atty. Alyssa L. Danica Tan, CPA', 344],
            'F' => [$payload['approved_by_name'] ?? 'Ar. Armando S. Tan / Edina L. Tan', 344],
        ]);
        $sheetRows[] = $this->textRow($reviewedPositionRow, [
            'B' => [$payload['reviewed_by_position'] ?? 'ADGI CHO - Managing Director', 345],
            'F' => [$payload['approved_by_position'] ?? 'President/Vice President', 345],
        ]);

        $mergeXml = '<mergeCells count="' . count($merges) . '">'
            . implode('', array_map(static fn (string $range) => '<mergeCell ref="' . $range . '"/>', $merges))
            . '</mergeCells>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="B3:H' . $reviewedPositionRow . '"/>'
            . '<sheetViews><sheetView showGridLines="0" view="normal" workbookViewId="0">'
            . '<pane ySplit="6" topLeftCell="B7" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols><col min="2" max="2" width="12" customWidth="1"/>'
            . '<col min="3" max="3" width="26.88671875" customWidth="1"/>'
            . '<col min="4" max="4" width="33.33203125" customWidth="1"/>'
            . '<col min="5" max="5" width="25.21875" customWidth="1"/>'
            . '<col min="6" max="6" width="21.6640625" customWidth="1"/>'
            . '<col min="7" max="7" width="16.88671875" customWidth="1"/>'
            . '<col min="8" max="8" width="17.77734375" customWidth="1"/></cols>'
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . '<autoFilter ref="B6:H' . $dataEnd . '"/>'
            . $mergeXml
            . '<printOptions horizontalCentered="1"/>'
            . '<pageMargins left="0.79" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="portrait" fitToWidth="1" fitToHeight="0" scale="58"/>'
            . '</worksheet>';
    }

    /** @return array<int, array{start: int, end: int}> */
    private function departmentGroups(array $rows): array
    {
        $groups = [];
        $start = 0;
        $count = count($rows);

        for ($index = 0; $index < $count; $index++) {
            $nextIsDifferent = $index === $count - 1
                || (string) ($rows[$index + 1]['department'] ?? '') !== (string) ($rows[$index]['department'] ?? '');
            if (! $nextIsDifferent) {
                continue;
            }
            for ($member = $start; $member <= $index; $member++) {
                $groups[$member] = ['start' => $start, 'end' => $index];
            }
            $start = $index + 1;
        }

        return $groups;
    }

    private function emptyDataRow(int $row): string
    {
        return '<row r="' . $row . '">'
            . $this->blankStyledCells($row, ['B' => 349, 'C' => 349, 'D' => 350, 'E' => 350, 'F' => 350, 'G' => 351, 'H' => 478])
            . '</row>';
    }

    private function summaryRow(int $row, string $label, ?string $formula, float $cachedAmount, bool $hidden): string
    {
        return '<row r="' . $row . '"' . ($hidden ? ' hidden="1"' : '') . '>'
            . $this->blankStyledCells($row, ['B' => 399, 'C' => 399, 'D' => 399])
            . $this->inlineCell('E' . $row, $label, 422)
            . $this->blankStyledCells($row, ['F' => 420, 'G' => 421])
            . ($formula === null ? $this->numberCell('H' . $row, $cachedAmount, 423) : $this->formulaCell('H' . $row, $formula, 423, $cachedAmount))
            . '</row>';
    }

    /** @param array<string, array{0: mixed, 1: int}> $cells */
    private function textRow(int $row, array $cells): string
    {
        $xml = '';
        foreach ($cells as $column => [$value, $style]) {
            $xml .= $this->inlineCell($column . $row, (string) $value, $style);
        }

        return '<row r="' . $row . '">' . $xml . '</row>';
    }

    /** @param array<string, int> $styles */
    private function blankStyledCells(int $row, array $styles): string
    {
        $cells = '';
        foreach ($styles as $column => $style) {
            $cells .= '<c r="' . $column . $row . '" s="' . $style . '"/>';
        }

        return $cells;
    }

    private function inlineCell(string $reference, string $value, int $style): string
    {
        $preserve = trim($value) !== $value || str_contains($value, "\n") ? ' xml:space="preserve"' : '';

        return '<c r="' . $reference . '" s="' . $style . '" t="inlineStr"><is><t' . $preserve . '>'
            . $this->xml($value) . '</t></is></c>';
    }

    private function numberCell(string $reference, float $value, int $style): string
    {
        $number = abs($value) < 0.0000001 ? '0' : rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return '<c r="' . $reference . '" s="' . $style . '"><v>' . $number . '</v></c>';
    }

    private function formulaCell(string $reference, string $formula, int $style, float $cachedValue = 0): string
    {
        $number = abs($cachedValue) < 0.0000001
            ? '0'
            : rtrim(rtrim(number_format($cachedValue, 6, '.', ''), '0'), '.');

        return '<c r="' . $reference . '" s="' . $style . '"><f>' . $this->xml($formula) . '</f><v>' . $number . '</v></c>';
    }

    private function lastPrintableRow(int $rowCount): int
    {
        return self::FIRST_DATA_ROW + max($rowCount, 1) - 1 + 16;
    }

    private function contentTypesXml(bool $hasTheme): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . ($hasTheme ? '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>' : '')
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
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
            . '<bookViews><workbookView xWindow="0" yWindow="0" windowWidth="19000" windowHeight="12000"/></bookViews>'
            . '<sheets><sheet name="UB REPLENISHMENT" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm.Print_Area" localSheetId="0">\'UB REPLENISHMENT\'!$B$3:$H$' . $lastRow . '</definedName>'
            . '<definedName name="_xlnm.Print_Titles" localSheetId="0">\'UB REPLENISHMENT\'!$6:$6</definedName></definedNames>'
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
            . '<dc:title>UB Replenishment</dc:title>'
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
            . '<TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>UB REPLENISHMENT</vt:lpstr></vt:vector></TitlesOfParts>'
            . '</Properties>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
