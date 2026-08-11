<?php

declare(strict_types=1);

namespace App\Services\Report;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RetentionReportWorkbookService
{
    public function create(string $title, array $headers, array $rows, array $settings = [], ?float $total = null): string
    {
        $book = $this->buildSpreadsheet($title, $headers, $rows, $settings, $total);

        $path = tempnam(sys_get_temp_dir(), 'hrmis_retention_') . '.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $book->disconnectWorksheets();
        return $path;
    }

    public function buildSpreadsheet(string $title, array $headers, array $rows, array $settings = [], ?float $total = null): Spreadsheet
    {
        $book = IOFactory::load(dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . RetentionReportLayoutSpec::TEMPLATE_PATH);
        while ($book->getSheetCount() > 1) $book->removeSheetByIndex($book->getSheetCount() - 1);
        $sheet = $book->getSheetByName('RETENTION') ?: $book->getActiveSheet();
        $sheet->setTitle('RETENTION');
        $this->replaceStaticValues($sheet, $title, $settings);

        $detailRows = array_values($rows);
        $capacity = RetentionReportLayoutSpec::detailCapacity();
        $extra = max(0, count($detailRows) - $capacity);
        if ($extra > 0) $sheet->insertNewRowBefore(RetentionReportLayoutSpec::TOTAL_ROW, $extra);

        $detailEnd = RetentionReportLayoutSpec::DETAIL_END_ROW + $extra;
        foreach (range(RetentionReportLayoutSpec::DETAIL_START_ROW, $detailEnd) as $row) $this->clearRow($sheet, $row);
        foreach ($detailRows as $offset => $item) {
            $row = RetentionReportLayoutSpec::DETAIL_START_ROW + $offset;
            if ($row > RetentionReportLayoutSpec::DETAIL_START_ROW) $sheet->duplicateStyle($sheet->getStyle('B' . RetentionReportLayoutSpec::DETAIL_START_ROW . ':E' . RetentionReportLayoutSpec::DETAIL_START_ROW), 'B' . $row . ':E' . $row);
            $sheet->fromArray([[$item[0] ?? '', $item[1] ?? '', $item[2] ?? '', (float) ($item[3] ?? 0)]], null, 'B' . $row);
            $sheet->getStyle('E' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $totalRow = RetentionReportLayoutSpec::TOTAL_ROW + $extra;
        $sheet->getCell('D' . $totalRow)->setValue('TOTAL');
        $sheet->getCell('E' . $totalRow)->setValue((float) ($total ?? 0));
        $sheet->getStyle('E' . $totalRow)->getNumberFormat()->setFormatCode('#,##0.00');
        $this->setSignatories($sheet, $settings, $extra);
        $sheet->getPageSetup()->setPrintArea('B1:E' . (RetentionReportLayoutSpec::FOOTER_END_ROW + $extra));
        $sheet->setShowGridlines(false);

        return $book;
    }

    private function replaceStaticValues(Worksheet $sheet, string $title, array $settings): void
    {
        $sheet->getCell('B2')->setValue($settings['company_name'] ?? 'A&D GROUP INCORPORATED');
        $sheet->getCell('B3')->setValue($title);
    }

    private function setSignatories(Worksheet $sheet, array $settings, int $extra): void
    {
        $rows = [
            ['label' => 'B22', 'name' => 'B25', 'position' => 'B26', 'prefix' => 'prepared'],
            ['label' => 'D22', 'name' => 'D25', 'position' => 'D26', 'prefix' => 'checked'],
            ['label' => 'B29', 'name' => 'B32', 'position' => 'B33', 'prefix' => 'reviewed'],
            ['label' => 'D29', 'name' => 'D32', 'position' => 'D33', 'prefix' => 'approved'],
        ];
        foreach ($rows as $block) {
            foreach (['label', 'name', 'position'] as $part) {
                $row = (int) preg_replace('/\D/', '', $block[$part]) + $extra;
                $column = preg_replace('/\d/', '', $block[$part]);
                $key = $block['prefix'] . '_' . $part;
                $default = $part === 'label'
                    ? ucfirst($block['prefix']) . ' by:'
                    : '';
                $sheet->getCell($column . $row)->setValue($settings[$key] ?? $default);
            }
        }
    }

    private function clearRow(Worksheet $sheet, int $row): void
    {
        foreach (['B', 'C', 'D', 'E'] as $column) {
            $cell = $sheet->getCell($column . $row);
            $cell->setValue(null);
        }
    }
}
