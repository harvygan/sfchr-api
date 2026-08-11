<?php

declare(strict_types=1);

namespace App\Services\Report;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class RetentionReportLayoutSpec
{
    public const TEMPLATE_PATH = 'resources/templates/retention_payroll_deduction_summary_template.xlsx';
    public const DETAIL_START_ROW = 6;
    public const DETAIL_END_ROW = 18;
    public const TOTAL_ROW = 19;
    public const FOOTER_END_ROW = 33;
    public const DETAIL_ROW_HEIGHT_PT = 15.6;

    public static function detailCapacity(): int
    {
        return self::DETAIL_END_ROW - self::DETAIL_START_ROW + 1;
    }

    public static function columnWidths(): array
    {
        $sheet = self::templateSheet();
        $widths = [];
        foreach (['B', 'C', 'D', 'E'] as $column) {
            $widths[$column] = (float) $sheet->getColumnDimension($column)->getWidth();
        }
        return $widths;
    }

    public static function columnPercentages(): array
    {
        $total = array_sum(self::columnWidths());
        $percentages = [];
        foreach (self::columnWidths() as $column => $width) {
            $percentages[$column] = round($width / $total * 100, 4);
        }
        return $percentages;
    }

    public static function asArray(): array
    {
        $sheet = self::templateSheet();
        $rowHeights = [];
        for ($row = 1; $row <= self::FOOTER_END_ROW; $row++) {
            $rowHeights[$row] = self::rowHeight($sheet, $row);
        }

        return [
            'capacity' => self::detailCapacity(),
            'detail_row_height' => $rowHeights[self::DETAIL_START_ROW],
            'detail_row_heights' => array_slice($rowHeights, self::DETAIL_START_ROW - 1, self::detailCapacity(), true),
            'column_widths' => self::columnWidths(),
            'column_percentages' => self::columnPercentages(),
            'row_heights' => $rowHeights,
            'top_row_height' => $rowHeights[1],
            'company_title_height' => $rowHeights[2],
            'report_title_height' => $rowHeights[3],
            'before_table_gap' => $rowHeights[4],
            'table_header_height' => $rowHeights[5],
            'total_row_height' => $rowHeights[self::TOTAL_ROW],
            'before_prepared_gap' => self::sumRows($rowHeights, 20, 21),
            'signature_label_height' => $rowHeights[22],
            'label_to_name_gap' => self::sumRows($rowHeights, 23, 24),
            'name_height' => $rowHeights[25],
            'position_height' => $rowHeights[26],
            'prepared_to_reviewed_gap' => self::sumRows($rowHeights, 27, 28),
            'reviewed_label_to_name_gap' => self::sumRows($rowHeights, 30, 31),
        ];
    }

    private static function templateSheet(): Worksheet
    {
        static $sheet;
        if (!$sheet instanceof Worksheet) {
            $book = IOFactory::load(dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . self::TEMPLATE_PATH);
            $sheet = $book->getSheetByName('RETENTION');
        }
        return $sheet;
    }

    private static function rowHeight(Worksheet $sheet, int $row): float
    {
        $height = (float) $sheet->getRowDimension($row)->getRowHeight();
        if ($height > 0) {
            return round($height, 1);
        }
        $default = (float) $sheet->getDefaultRowDimension()->getRowHeight();
        return round($default > 0 ? $default : 14.4, 1);
    }

    private static function sumRows(array $rowHeights, int $start, int $end): float
    {
        return array_sum(array_slice($rowHeights, $start, $end - $start + 1, true));
    }
}
