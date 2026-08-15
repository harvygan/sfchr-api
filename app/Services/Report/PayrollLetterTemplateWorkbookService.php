<?php

declare(strict_types=1);

namespace App\Services\Report;

use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Populates the dedicated golden Letter workbook. The template owns layout;
 * this service owns values and dynamic rows only.
 */
class PayrollLetterTemplateWorkbookService
{
    private const DYNAMIC_START_ROW = 18;
    private const DYNAMIC_END_ROW = 38;
    private const ORIGINAL_TOTALS_ROW = 40;
    private const ORIGINAL_ATM_TOTAL_ROW = 43;
    private const ORIGINAL_CLOSING_ROW = 45;

    public function create(array $payload): string
    {
        $workbook = IOFactory::load(resource_path('templates/payroll_approval_letter_template.xlsx'));
        $sheet = $workbook->getSheetByName('LETTER');
        if (! $sheet instanceof Worksheet) {
            throw new \RuntimeException('The golden payroll Letter template does not contain LETTER.');
        }

        $this->applyTableGeometry($sheet);
        $this->ensureTextLayoutRanges($sheet);
        $this->populateStaticValues($sheet, $payload);
        $layout = $this->populateDynamicRows($sheet, $payload);
        $this->applyFinalDataBorders($sheet, $layout);
        $this->populateTotalsAndSignatures($sheet, $payload, $layout);
        $this->replaceConfiguredLogo($sheet, $payload['settings'] ?? []);

        $printLastRow = max(58, (int) $layout['footerStartRow'] + 12);
        $pageSetup = $sheet->getPageSetup();
        $referenceScale = $pageSetup->getScale() ?? 100;
        $pageSetup->setScale(null, false)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setFitToPage(true)
            ->setRowsToRepeatAtTopByStartAndEnd(17, 17);
        $sheet->getPageSetup()->setPrintArea('D2:J' . $printLastRow);
        $this->reserveFinalClosingPage($sheet, $layout, $referenceScale);
        $sheet->getSheetView()->setView('normal');
        $sheet->setShowGridlines(false);
        $sheet->setSelectedCell('D2');
        $workbook->setActiveSheetIndex(0);

        $target = tempnam(sys_get_temp_dir(), 'payroll_letter_') . '.xlsx';
        IOFactory::createWriter($workbook, 'Xlsx')->save($target);
        return $target;
    }

    private function populateStaticValues(Worksheet $sheet, array $payload): void
    {
        $settings = $payload['settings'] ?? [];
        $this->setString($sheet, 'E2', $this->withTemplateIndent($sheet, 'E2', (string) ($settings['company_name'] ?? 'A&D GROUP INCORPORATED')));
        $this->setString($sheet, 'E3', $this->withTemplateIndent($sheet, 'E3', $this->displayLine($settings['address'] ?? '', 'Office:')));
        $this->setString($sheet, 'E4', $this->withTemplateIndent($sheet, 'E4', $this->contactLine($settings)));
        $this->setString($sheet, 'D7', (string) ($payload['letter_date'] ?? ''));

        $subject = 'Subject: ' . (string) ($payload['subject'] ?? '');
        [$first, $second] = $this->splitSubject($subject);
        $this->setString($sheet, 'D9', $first);
        $this->setString($sheet, 'D10', $second);
        $this->setString($sheet, 'D12', 'To: ' . (string) ($settings['recipient'] ?? ''));
        $this->setString($sheet, 'D14', (string) ($payload['body'] ?? ''));
    }

    private function populateDynamicRows(Worksheet $sheet, array $payload): array
    {
        $this->normalizeEmployeeTemplateRow($sheet);
        $groups = [];
        foreach (array_values($payload['rows'] ?? []) as $row) {
            $groups[(string) ($row['department'] ?? 'Unassigned')][] = $row;
        }
        $renderPlan = $this->buildRenderPlan($groups);
        $dynamicRows = count($renderPlan);
        $capacity = self::DYNAMIC_END_ROW - self::DYNAMIC_START_ROW + 1;
        $extraRows = max(0, $dynamicRows - $capacity);

        if ($extraRows > 0) {
            // Keep the original spacer row 39 immediately before the shifted totals.
            $sheet->insertNewRowBefore(39, $extraRows);
        }

        $dynamicEndRow = self::DYNAMIC_END_ROW + $extraRows;
        $this->clearDynamicMerges($sheet, $dynamicEndRow);
        for ($row = self::DYNAMIC_START_ROW; $row <= self::DYNAMIC_END_ROW + $extraRows; $row++) {
            $this->clearValues($sheet, $row);
        }

        $rowNumber = self::DYNAMIC_START_ROW;
        $sequence = 1;
        $usedRows = [];
        foreach ($renderPlan as $item) {
            if ($item['type'] === 'department') {
                $sheet->mergeCells("D{$rowNumber}:J{$rowNumber}");
                $this->copyApprovedRowStyle($sheet, 18, $rowNumber);
                $this->setString($sheet, "D{$rowNumber}", 'DEPARTMENT: ' . $item['department']);
                $usedRows[$rowNumber] = 'department';
                $rowNumber++;
                continue;
            }

            $row = $item['employee'];
            $this->copyApprovedRowStyle($sheet, 19, $rowNumber);
            $this->setString($sheet, "D{$rowNumber}", (string) $sequence++);
            $this->setString($sheet, "E{$rowNumber}", (string) ($row['employee_no'] ?? ''));
            $this->setString($sheet, "F{$rowNumber}", (string) ($row['employee_name'] ?? ''));
            $this->setString($sheet, "G{$rowNumber}", (string) ($row['position'] ?? ''));
            $this->setString($sheet, "H{$rowNumber}", (string) ($row['account_no'] ?? ''));
            $this->setNumeric($sheet, "I{$rowNumber}", (float) ($row['amount'] ?? 0));
            $this->setString($sheet, "J{$rowNumber}", (string) ($payload['thru'] ?? 'ATM'));
            $this->adjustLongDetailRow($sheet, $rowNumber, $row);
            $usedRows[$rowNumber] = 'employee';
            $rowNumber++;
        }

        if ($rowNumber > self::DYNAMIC_START_ROW) {
            $sheet->getStyle("I" . self::DYNAMIC_START_ROW . ":I" . ($rowNumber - 1))
                ->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $protectedRows = [$rowNumber, $rowNumber + 1];
        for ($row = self::DYNAMIC_START_ROW; $row <= self::DYNAMIC_END_ROW; $row++) {
            if (! array_key_exists($row, $usedRows) && ! in_array($row, $protectedRows, true)) {
                $this->clearUnusedRowFormatting($sheet, $row);
            }
        }

        return [
            'extraRows' => $extraRows,
            'lastDataRow' => $rowNumber - 1,
            'totalsStartRow' => $rowNumber,
            'totalsEndRow' => $rowNumber + 1,
            'footerStartRow' => max(self::ORIGINAL_CLOSING_ROW + $extraRows, $rowNumber + 5),
            'usedRows' => $usedRows,
        ];
    }

    private function buildRenderPlan(array $groups): array
    {
        $plan = [];
        foreach ($groups as $department => $employees) {
            $plan[] = ['type' => 'department', 'department' => $department];
            foreach ($employees as $employee) {
                $plan[] = ['type' => 'employee', 'employee' => $employee];
            }
        }
        return $plan;
    }

    private function clearDynamicMerges(Worksheet $sheet, int $dynamicEndRow): void
    {
        foreach ($sheet->getMergeCells() as $range) {
            if (! preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $range, $match)) {
                continue;
            }
            $startRow = (int) $match[2];
            $endRow = (int) $match[4];
            if ($startRow <= $dynamicEndRow && $endRow >= self::DYNAMIC_START_ROW) {
                $sheet->unmergeCells($range);
            }
        }
    }

    private function populateTotalsAndSignatures(Worksheet $sheet, array $payload, array $layout): void
    {
        $extraRows = (int) $layout['extraRows'];
        $settings = $payload['settings'] ?? [];
        $totalsStartRow = (int) $layout['totalsStartRow'];
        $footerStartRow = (int) $layout['footerStartRow'];
        $totalRow = $totalsStartRow;
        $atmRow = $totalsStartRow + 1;
        $fixedTotalStartRow = self::ORIGINAL_TOTALS_ROW + $extraRows;
        $fixedTotalEndRow = self::ORIGINAL_ATM_TOTAL_ROW + $extraRows;

        $this->clearOriginalTotals($sheet, $fixedTotalStartRow, $fixedTotalEndRow, [$totalRow, $atmRow]);
        $this->renderTotals($sheet, $totalRow, $atmRow, (float) ($payload['total'] ?? 0), (string) ($payload['thru'] ?? 'ATM'), $fixedTotalStartRow, $fixedTotalEndRow);

        $this->setString($sheet, 'D' . $footerStartRow, (string) ($settings['closing'] ?? 'Thank you.'));
        $this->setString($sheet, 'D' . ($footerStartRow + 2), (string) ($settings['prepared_by_label'] ?? 'Prepared by:'));
        $this->setString($sheet, 'D' . ($footerStartRow + 5), (string) ($settings['prepared_by_name'] ?? ''));
        $this->setString($sheet, 'D' . ($footerStartRow + 6), (string) ($settings['prepared_by_position'] ?? ''));
        $this->setString($sheet, 'D' . ($footerStartRow + 8), (string) ($settings['reviewed_by_label'] ?? 'Reviewed by:'));
        $this->setString($sheet, 'G' . ($footerStartRow + 8), (string) ($settings['approved_by_label'] ?? 'Approved by:'));
        $this->setString($sheet, 'D' . ($footerStartRow + 11), (string) ($settings['reviewed_by_name'] ?? ''));
        $this->setString($sheet, 'D' . ($footerStartRow + 12), (string) ($settings['reviewed_by_position'] ?? ''));
        $this->setString($sheet, 'G' . ($footerStartRow + 11), (string) ($settings['approved_by_name'] ?? ''));
        $this->setString($sheet, 'G' . ($footerStartRow + 12), (string) ($settings['approved_by_position'] ?? ''));
    }

    private function ensureTextLayoutRanges(Worksheet $sheet): void
    {
        foreach (['E2:J2', 'E3:J3', 'E4:J4', 'D9:J9', 'D10:J10', 'D12:J12', 'D14:J14', 'D50:F50', 'D51:F51', 'D56:F56', 'D57:F57', 'G56:J56', 'G57:J57'] as $range) {
            if (! in_array($range, $sheet->getMergeCells(), true)) {
                $sheet->mergeCells($range);
            }
            [$start] = explode(':', $range);
            $sheet->getStyle($start)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
        }
    }

    private function renderTotals(Worksheet $sheet, int $grandTotalRow, int $atmTotalRow, float $amount, string $thru, int $grandStyleRow, int $atmStyleRow): void
    {
        foreach ([$grandTotalRow, $atmTotalRow] as $row) {
            $this->clearTotalDestination($sheet, $row);
        }

        $this->copyTotalRowStyle($sheet, $grandStyleRow, $grandTotalRow);
        $this->copyTotalRowStyle($sheet, $atmStyleRow, $atmTotalRow);

        foreach ([[$grandTotalRow, 'GRAND TOTAL SALARY'], [$atmTotalRow, 'TOTAL ' . $thru . ' SALARY']] as [$row, $label]) {
            $sheet->mergeCells("G{$row}:H{$row}");
            $this->setString($sheet, "G{$row}", $label);
            $this->setNumeric($sheet, "I{$row}", $amount);
            $sheet->getStyle("G{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false)
                ->setIndent(0);
            $sheet->getStyle("I{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false)
                ->setShrinkToFit(true)
                ->setIndent(0);
            $sheet->getStyle("J{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false)
                ->setIndent(0);
            $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
            $this->applyTotalRowBorders($sheet, $row);
        }
    }

    private function clearTotalDestination(Worksheet $sheet, int $row): void
    {
        foreach ($sheet->getMergeCells() as $range) {
            if (preg_match('/^[A-Z]+(\d+):[A-Z]+(\d+)$/', $range, $match)
                && (int) $match[1] <= $row && (int) $match[2] >= $row) {
                $sheet->unmergeCells($range);
            }
        }
        $this->clearValues($sheet, $row);
        $this->clearUnusedRowFormatting($sheet, $row);
    }

    private function clearOriginalTotals(Worksheet $sheet, int $startRow, int $endRow, array $keepRows): void
    {
        foreach (range($startRow, $endRow) as $row) {
            if (in_array($row, $keepRows, true)) {
                continue;
            }
            $this->clearValues($sheet, $row);
            $this->clearUnusedRowFormatting($sheet, $row);
        }
    }

    private function copyTotalRowStyle(Worksheet $sheet, int $sourceRow, int $targetRow): void
    {
        foreach (['G', 'H', 'I', 'J'] as $column) {
            $sheet->duplicateStyle($sheet->getStyle($column . $sourceRow), $column . $targetRow);
        }
        $height = $sheet->getRowDimension($sourceRow)->getRowHeight();
        if ($height > 0) {
            $sheet->getRowDimension($targetRow)->setRowHeight($height);
        }
        $sheet->getStyle('I' . $targetRow)->getNumberFormat()->setFormatCode('#,##0.00');
    }

    private function applyFinalDataBorders(Worksheet $sheet, array $layout): void
    {
        $this->reinforceTableHeaderBorders($sheet);
        $this->applyHeaderGeometry($sheet);
        foreach ($layout['usedRows'] as $row => $type) {
            if ($type === 'department') {
                $this->applyDepartmentRowBorders($sheet, (int) $row);
            } else {
                $this->applyDetailRowBorders($sheet, (int) $row);
            }
        }

    }

    private function applyTotalRowBorders(Worksheet $sheet, int $row): void
    {
        foreach (['G', 'H', 'I', 'J'] as $column) {
            $this->setBorder($sheet, $column . $row, 'top', Border::BORDER_THIN);
            $this->setBorder($sheet, $column . $row, 'bottom', Border::BORDER_THIN);
        }
        $this->setBorder($sheet, 'G' . $row, 'left', Border::BORDER_THIN);
        $this->setBorder($sheet, 'G' . $row, 'right', Border::BORDER_NONE);
        $this->setBorder($sheet, 'H' . $row, 'left', Border::BORDER_NONE);
        $this->setBorder($sheet, 'H' . $row, 'right', Border::BORDER_THIN);
        $this->setBorder($sheet, 'I' . $row, 'left', Border::BORDER_THIN);
        $this->setBorder($sheet, 'I' . $row, 'right', Border::BORDER_NONE);
        $this->setBorder($sheet, 'J' . $row, 'left', Border::BORDER_NONE);
        $this->setBorder($sheet, 'J' . $row, 'right', Border::BORDER_THIN);
    }

    private function copyApprovedRowStyle(Worksheet $sheet, int $sourceRow, int $targetRow): void
    {
        if ($sourceRow === $targetRow) return;
        $sheet->duplicateStyle($sheet->getStyle("D{$sourceRow}:J{$sourceRow}"), "D{$targetRow}:J{$targetRow}");
        $height = $sheet->getRowDimension($sourceRow)->getRowHeight();
        if ($height > 0) $sheet->getRowDimension($targetRow)->setRowHeight($height);
    }

    private function clearValues(Worksheet $sheet, int $row): void
    {
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            $sheet->getCell($column . $row)->setValue(null);
        }
    }

    private function clearUnusedRowFormatting(Worksheet $sheet, int $row): void
    {
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            $sheet->getStyle($column . $row)->applyFromArray([
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_NONE],
                    'right' => ['borderStyle' => Border::BORDER_NONE],
                    'bottom' => ['borderStyle' => Border::BORDER_NONE],
                    'left' => ['borderStyle' => Border::BORDER_NONE],
                ],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE],
                'numberFormat' => ['formatCode' => 'General'],
            ]);
        }
    }

    private function reinforceTableHeaderBorders(Worksheet $sheet): void
    {
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            $this->setAllThinBorders($sheet, $column . '17');
        }
    }

    private function applyDetailRowBorders(Worksheet $sheet, int $row): void
    {
        // Employee rows inherit the complete approved style from row 19.
        // Long values are sized during population; no per-row normalization is
        // needed after the source style has been normalized once.
    }

    private function normalizeEmployeeTemplateRow(Worksheet $sheet): void
    {
        if ($sheet->getRowDimension(19)->getRowHeight() < 18) {
            $sheet->getRowDimension(19)->setRowHeight(18);
        }
        $sheet->getStyle('D19:E19')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(false)
            ->setShrinkToFit(false)
            ->setIndent(0);
        $sheet->getStyle('F19:G19')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true)
            ->setShrinkToFit(false)
            ->setIndent(0);
        $sheet->getStyle('H19')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(false)
            ->setShrinkToFit(true)
            ->setIndent(0);
        $sheet->getStyle('I19')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(false)
            ->setShrinkToFit(false)
            ->setIndent(0);
        $sheet->getStyle('J19')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true)
            ->setShrinkToFit(false)
            ->setIndent(0);
    }

    private function reserveFinalClosingPage(Worksheet $sheet, array $layout, int $referenceScale): void
    {
        $lastContentRow = (int) $layout['footerStartRow'] + 12;
        $lastDataRow = (int) $layout['lastDataRow'];
        if ($lastDataRow < self::DYNAMIC_START_ROW || $lastContentRow <= 17) {
            return;
        }

        $pageSetup = $sheet->getPageSetup();
        $margins = $sheet->getPageMargins();
        $paperHeight = $pageSetup->getOrientation() === PageSetup::ORIENTATION_LANDSCAPE ? 8.5 : 11.0;
        $printableHeight = ($paperHeight - $margins->getTop() - $margins->getBottom()) * 72;
        $workbookHeight = $printableHeight / max(0.1, $referenceScale / 100);

        $totalDocumentHeight = $this->rowHeightSum($sheet, 2, $lastContentRow);
        if ($totalDocumentHeight <= $workbookHeight) {
            return;
        }

        $closingHeight = $this->rowHeightSum($sheet, (int) $layout['totalsStartRow'], $lastContentRow);
        $finalPageBudget = $workbookHeight - $this->rowHeight($sheet, 17) - $closingHeight;
        if ($finalPageBudget <= 0) {
            return;
        }

        $employeeHeight = 0.0;
        $finalPageStart = $lastDataRow + 1;
        for ($row = $lastDataRow; $row >= self::DYNAMIC_START_ROW; $row--) {
            $nextHeight = $employeeHeight + $this->rowHeight($sheet, $row);
            if ($nextHeight > $finalPageBudget) {
                break;
            }
            $employeeHeight = $nextHeight;
            $finalPageStart = $row;
        }

        if (($layout['usedRows'][$finalPageStart] ?? null) === 'employee'
            && ($layout['usedRows'][$finalPageStart - 1] ?? null) === 'department'
            && $employeeHeight + $this->rowHeight($sheet, $finalPageStart - 1) <= $finalPageBudget) {
            $finalPageStart--;
        } elseif (($layout['usedRows'][$finalPageStart] ?? null) === 'employee'
            && ($layout['usedRows'][$finalPageStart - 1] ?? null) === 'department'
            && $finalPageStart < $lastDataRow) {
            // Keep at least one employee with a department heading when the
            // heading itself cannot fit in the reserved final-page budget.
            $finalPageStart++;
        }

        if ($finalPageStart > self::DYNAMIC_START_ROW) {
            // A row break is written as the last row on the preceding page.
            $sheet->setBreak('A' . ($finalPageStart - 1), Worksheet::BREAK_ROW);
        }
    }

    private function rowHeightSum(Worksheet $sheet, int $startRow, int $endRow): float
    {
        $height = 0.0;
        for ($row = $startRow; $row <= $endRow; $row++) {
            $height += $this->rowHeight($sheet, $row);
        }
        return $height;
    }

    private function rowHeight(Worksheet $sheet, int $row): float
    {
        $height = $sheet->getRowDimension($row)->getRowHeight();
        return $height > 0 ? $height : 15.0;
    }

    private function applyDepartmentRowBorders(Worksheet $sheet, int $row): void
    {
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $column) {
            $this->setBorder($sheet, $column . $row, 'top', Border::BORDER_THIN);
            $this->setBorder($sheet, $column . $row, 'bottom', Border::BORDER_THIN);
            $this->setBorder($sheet, $column . $row, 'left', $column === 'D' ? Border::BORDER_THIN : Border::BORDER_NONE);
            $this->setBorder($sheet, $column . $row, 'right', $column === 'J' ? Border::BORDER_THIN : Border::BORDER_NONE);
        }
        $sheet->getStyle('D' . $row)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true)
            ->setIndent(0);
        if ($sheet->getRowDimension($row)->getRowHeight() < 18) {
            $sheet->getRowDimension($row)->setRowHeight(18);
        }
    }

    private function applyTableGeometry(Worksheet $sheet): void
    {
        foreach (PayrollLetterLayoutSpec::definition()['widths'] as $column => $width) {
            $sheet->getColumnDimension($column)->setAutoSize(false)->setWidth($width);
        }
        foreach (PayrollLetterLayoutSpec::TABLE_COLUMNS as $column) {
            $sheet->getStyle($column . '17')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false)
                ->setShrinkToFit(false)
                ->setIndent(0);
        }
        // 32pt remains readable after the reference 73% print scale.
        $sheet->getRowDimension(17)->setRowHeight(32);
        $referenceFont = $sheet->getStyle('D17')->getFont();
        foreach (PayrollLetterLayoutSpec::TABLE_COLUMNS as $column) {
            $font = $sheet->getStyle($column . '17')->getFont();
            $font
                ->setName($referenceFont->getName())
                ->setSize($referenceFont->getSize())
                ->setBold($referenceFont->getBold())
                ->setItalic($referenceFont->getItalic());
            if ($referenceFont->getColor() !== null) {
                $font->setColor(clone $referenceFont->getColor());
            }
        }
    }

    private function applyHeaderGeometry(Worksheet $sheet): void
    {
        foreach (PayrollLetterLayoutSpec::TABLE_COLUMNS as $column) {
            $sheet->getStyle($column . '17')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false)
                ->setShrinkToFit(false)
                ->setIndent(0);
        }
    }

    private function setAllThinBorders(Worksheet $sheet, string $cell): void
    {
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $this->setBorder($sheet, $cell, $side, Border::BORDER_THIN);
        }
    }

    private function setBorder(Worksheet $sheet, string $cell, string $side, string $style): void
    {
        $border = $sheet->getStyle($cell)->getBorders();
        $border->{'get' . ucfirst($side)}()->setBorderStyle($style)->getColor()->setARGB('FF000000');
    }

    private function replaceConfiguredLogo(Worksheet $sheet, array $settings): void
    {
        if (array_key_exists('show_logo', $settings) && ! (bool) $settings['show_logo']) {
            $drawings = $sheet->getDrawingCollection();
            foreach (array_keys($drawings->getArrayCopy()) as $key) unset($drawings[$key]);
            return;
        }
        $path = $this->resolveLogoPath($settings);
        if (! $path || ! @getimagesize($path)) return;
        $drawings = $sheet->getDrawingCollection();
        $original = $drawings->count() > 0 ? $drawings[0] : null;
        if (! $original instanceof Drawing) return;
        $x = $original->getCoordinates();
        $offsetX = $original->getOffsetX();
        $offsetY = $original->getOffsetY();
        $boxWidth = $original->getWidth();
        $boxHeight = $original->getHeight();
        foreach (array_keys($drawings->getArrayCopy()) as $key) unset($drawings[$key]);
        $dimensions = getimagesize($path);
        $scale = min($boxWidth / $dimensions[0], $boxHeight / $dimensions[1]);
        $drawing = new Drawing();
        $drawing->setName('Company logo');
        $drawing->setDescription('Company logo');
        $drawing->setPath($path);
        $drawing->setCoordinates($x);
        $drawing->setOffsetX($offsetX);
        $drawing->setOffsetY($offsetY);
        $drawing->setResizeProportional(false);
        $drawing->setWidthAndHeight(max(1, (int) floor($dimensions[0] * $scale)), max(1, (int) floor($dimensions[1] * $scale)));
        $drawing->setWorksheet($sheet);
    }

    private function resolveLogoPath(array $settings): ?string
    {
        $path = $settings['logo_path'] ?? null;
        if ($path && Storage::disk('public')->exists($path)) return Storage::disk('public')->path($path);
        $fallback = public_path('images/company-logo/dgi logo.png');
        return is_readable($fallback) ? $fallback : null;
    }

    private function withTemplateIndent(Worksheet $sheet, string $cell, string $value): string
    {
        $existing = (string) $sheet->getCell($cell)->getValue();
        preg_match('/^\s*/', $existing, $match);
        return ($match[0] ?? '') . $value;
    }

    private function displayLine(mixed $value, string $prefix): string
    {
        $value = trim((string) $value);
        if ($value === '') return '';
        return str_starts_with(strtolower($value), strtolower($prefix)) ? $value : $prefix . ' ' . $value;
    }

    private function contactLine(array $settings): string
    {
        $parts = [];
        if (($settings['show_contact_number'] ?? false) && trim((string) ($settings['contact_number'] ?? '')) !== '') $parts[] = $this->displayLine($settings['contact_number'], 'Contact:');
        if (($settings['show_email'] ?? false) && trim((string) ($settings['email'] ?? '')) !== '') $parts[] = $this->displayLine($settings['email'], 'Email:');
        return implode('   ', $parts);
    }

    private function setString(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $this->sanitizeXmlText($value), DataType::TYPE_STRING);
    }

    private function setNumeric(Worksheet $sheet, string $cell, float $value): void
    {
        $sheet->setCellValue($cell, $value);
    }

    private function adjustLongDetailRow(Worksheet $sheet, int $row, array $data): void
    {
        $longest = max(mb_strlen((string) ($data['employee_name'] ?? '')), mb_strlen((string) ($data['position'] ?? '')));
        if ($longest > 28) $sheet->getRowDimension($row)->setRowHeight(28);
    }

    private function sanitizeXmlText(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    }

    private function splitSubject(string $subject): array
    {
        if (mb_strlen($subject) <= 105) return [$subject, ''];
        $cut = mb_strrpos(mb_substr($subject, 0, 105), ' ');
        $cut = $cut === false ? 105 : $cut;
        return [mb_substr($subject, 0, $cut), ltrim(mb_substr($subject, $cut))];
    }
}
