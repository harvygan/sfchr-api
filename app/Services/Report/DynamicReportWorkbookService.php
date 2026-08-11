<?php

declare(strict_types=1);

namespace App\Services\Report;

use Illuminate\Support\Str;
use ZipArchive;

class DynamicReportWorkbookService
{
    public function create(string $title, array $headers, array $rows, array $meta = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hrmis_report_') . '.xlsx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $this->esc($title) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" applyFont="1"/></cellXfs></styleSheet>');
        $all = array_merge([[$title]], !empty($meta) ? [array_values($meta)] : [], [$headers], $rows);
        $width = count($headers);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols>';
        for ($i = 1; $i <= $width; $i++) $xml .= '<col min="' . $i . '" max="' . $i . '" width="18" bestFit="1" customWidth="1"/>';
        $xml .= '</cols><sheetData>';
        foreach ($all as $r => $values) { $xml .= '<row r="' . ($r + 1) . '">'; foreach (array_values($values) as $c => $value) { $ref = $this->column($c + 1) . ($r + 1); $style = ($r === 0 || (!empty($meta) && $r === 2)) ? ' s="1"' : ''; $xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t>' . $this->esc((string) $value) . '</t></is></c>'; } $xml .= '</row>'; }
        $last = max(1, count($all));
        $xml .= '</sheetData><autoFilter ref="A' . (count($meta) ? '3' : '2') . ':' . $this->column($width) . $last . '"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/><pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml); $zip->close(); return $path;
    }

    private function column(int $number): string { $out = ''; while ($number > 0) { $number--; $out = chr(65 + ($number % 26)) . $out; $number = intdiv($number, 26); } return $out; }
    private function esc(string $value): string { return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
}
