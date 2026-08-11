<?php

declare(strict_types=1);

namespace App\Services\Report;

final class PayrollLetterLayoutSpec
{
    public const TABLE_COLUMNS = ['D', 'E', 'F', 'G', 'H', 'I', 'J'];
    public const REFERENCE_PRINT_LAST_ROW = 58;
    public const REFERENCE_DETAIL_START_ROW = 18;
    public const REFERENCE_DETAIL_END_ROW = 38;

    public static function definition(): array
    {
        $widths = [
            // Deterministic runtime widths preserve the reference budget while
            // giving dynamic IDs, names, positions, and accounts more room.
            'D' => 4.75,
            'E' => 20.00,
            'F' => 32.50,
            'G' => 24.00,
            'H' => 26.00,
            'I' => 16.00,
            'J' => 7.50,
        ];
        $total = array_sum($widths);

        $pdfWidths = array_map(static fn (float $width): string => number_format($width / $total * 100, 4) . '%', $widths);
        return [
            'columns' => self::TABLE_COLUMNS,
            'widths' => $widths,
            'pdf_widths' => $pdfWidths,
            'pdf_logo_width' => number_format(($widths['D'] + $widths['E']) / $total * 100, 4) . '%',
            'header' => ['logo_box' => 'D2:E5', 'company' => 'E2', 'address' => 'E3', 'contact' => 'E4'],
            'flow' => ['date' => 'D7:E7', 'subject' => 'D9:D10', 'recipient' => 'D12', 'body' => 'D14', 'table_header' => 'D17:J17'],
            'reference_detail_capacity' => self::REFERENCE_DETAIL_END_ROW - self::REFERENCE_DETAIL_START_ROW + 1,
            'print_last_row' => self::REFERENCE_PRINT_LAST_ROW,
        ];
    }
}
