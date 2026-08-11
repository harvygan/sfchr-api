<?php

declare(strict_types=1);

namespace App\Services\Report;

use XMLWriter;
use ZipArchive;

/** Generates a standalone LEAVES worksheet from the approved payroll template. */
class LeaveTemplateWorkbookService
{
    private int $titleStyleId = 342;

    public function create(array $payload): string
    {
        $template = base_path('resources/templates/payroll_compliance_detailed.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'hrmis_leaves_') . '.xlsx';
        $headers = $payload['headers'];
        $rows = $payload['rows'];
        $lastColumn = $this->column(1 + count($headers));
        $lastRow = 4 + count($rows);

        $source = new ZipArchive();
        if ($source->open($template) !== true) {
            throw new \RuntimeException('Unable to open the Leave report template.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $source->close();
            throw new \RuntimeException('Unable to create the Leave report workbook.');
        }
        foreach (['_rels/.rels', 'xl/styles.xml', 'xl/theme/theme1.xml', 'docProps/core.xml', 'xl/printerSettings/printerSettings3.bin'] as $name) {
            $contents = $source->getFromName($name);
            if ($contents === false) {
                $source->close(); $zip->close();
                throw new \RuntimeException("Required template part is missing: {$name}");
            }
            $zip->addFromString($name, $name === 'xl/styles.xml' ? $this->stylesXml($contents) : $contents);
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($lastColumn, $lastRow));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml());
        $zip->addFromString('docProps/app.xml', $this->appPropertiesXml());
        $zip->addFromString('xl/worksheets/sheet3.xml', $this->worksheetXml($payload, $lastColumn, $lastRow));
        $zip->addFromString('xl/worksheets/_rels/sheet3.xml.rels', $this->worksheetRelationshipsXml());
        $zip->close();
        $source->close();

        return $path;
    }

    private function worksheetXml(array $payload, string $lastColumn, int $lastRow): string
    {
        $headers = $payload['headers']; $rows = $payload['rows']; $writer = new XMLWriter();
        $writer->openMemory(); $writer->startDocument('1.0', 'UTF-8'); $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $writer->startElement('sheetPr'); $writer->startElement('pageSetUpPr'); $writer->writeAttribute('fitToPage', '1'); $writer->endElement(); $writer->endElement();
        $writer->startElement('dimension'); $writer->writeAttribute('ref', 'B2:' . $lastColumn . $lastRow); $writer->endElement();
        $writer->startElement('sheetViews'); $writer->startElement('sheetView'); $writer->writeAttribute('view', 'pageBreakPreview'); $writer->writeAttribute('workbookViewId', '0'); $writer->endElement(); $writer->endElement();
        $writer->startElement('sheetFormatPr'); $writer->writeAttribute('defaultRowHeight', '14.4'); $writer->endElement();
        $this->writeColumns($writer, count($headers)); $writer->startElement('sheetData');
        $this->writeRow($writer, 2, [$payload['company_name']], [(string) $this->titleStyleId], [], 36);
        $heading = trim((string) ($payload['settings']['report_title'] ?? '')); $subtitle = trim((string) ($payload['settings']['subtitle'] ?? ''));
        if ($heading !== '' || $subtitle !== '') $this->writeRow($writer, 3, [$heading !== '' ? $heading : $subtitle], ['339']);
        $this->writeRow($writer, 4, $headers, array_fill(0, count($headers), '339'));
        foreach ($rows as $index => $row) {
            $styles = ['335', '331', '331'];
            $styles = array_merge($styles, array_fill(0, max(0, count($headers) - 3), '396'));
            if (count($headers) >= 2) $styles[count($headers) - 2] = '331';
            if (count($headers) >= 1) $styles[count($headers) - 1] = '340';
            $this->writeRow($writer, 5 + $index, $row, $styles, [2]);
        }
        $writer->endElement();
        $writer->startElement('mergeCells'); $writer->writeAttribute('count', '1'); $writer->startElement('mergeCell'); $writer->writeAttribute('ref', 'B2:' . $lastColumn . '2'); $writer->endElement(); $writer->endElement();
        $writer->startElement('printOptions'); $writer->writeAttribute('horizontalCentered', '0'); $writer->endElement();
        $writer->startElement('pageMargins'); foreach (['left'=>'0.33','right'=>'0.7','top'=>'0.75','bottom'=>'0.75','header'=>'0.3','footer'=>'0.3'] as $key=>$value) $writer->writeAttribute($key, $value); $writer->endElement();
        $writer->startElement('pageSetup'); $writer->writeAttribute('paperSize', '14'); $writer->writeAttribute('orientation', 'landscape'); $writer->writeAttribute('fitToWidth', '1'); $writer->writeAttribute('fitToHeight', '0'); $writer->writeAttribute('r:id', 'rId1'); $writer->endElement();
        $writer->endElement(); $writer->endDocument(); return $writer->outputMemory();
    }

    private function writeColumns(XMLWriter $writer, int $count): void
    {
        $writer->startElement('cols'); $widths = [10.1, 23.4, 17.9];
        for ($i=0; $i<$count; $i++) { $writer->startElement('col'); $writer->writeAttribute('min',(string)($i+2)); $writer->writeAttribute('max',(string)($i+2)); $writer->writeAttribute('width',(string)($widths[$i] ?? 21.3)); $writer->writeAttribute('customWidth','1'); $writer->endElement(); }
        $writer->endElement();
    }

    private function writeRow(XMLWriter $writer, int $row, array $values, array $styles, array $numericIndexes=[], ?float $height=null): void
    {
        $writer->startElement('row'); $writer->writeAttribute('r',(string)$row);
        if ($height !== null) { $writer->writeAttribute('ht', (string) $height); $writer->writeAttribute('customHeight', '1'); }
        foreach (array_values($values) as $index=>$value) {
            $writer->startElement('c'); $writer->writeAttribute('r',$this->column($index+2).$row); $writer->writeAttribute('s',(string)($styles[$index] ?? '331'));
            if (in_array($index,$numericIndexes,true) && $value !== '' && is_numeric($value)) { $writer->writeAttribute('t','n'); $writer->writeElement('v',(string)(int)$value); }
            else { $writer->writeAttribute('t','inlineStr'); $writer->startElement('is'); $writer->startElement('t'); $writer->text($this->xmlSafe((string)$value)); $writer->endElement(); $writer->endElement(); }
            $writer->endElement();
        }
        $writer->endElement();
    }

    private function xmlSafe(string $value): string { return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',$value) ?? ''; }
    private function stylesXml(string $contents): string
    {
        $dom = new \DOMDocument();
        if (!@$dom->loadXML($contents)) throw new \RuntimeException('Unable to read Leave template styles.');
        $xpath = new \DOMXPath($dom); $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $cellXfs = $xpath->query('/x:styleSheet/x:cellXfs')->item(0); $source = $xpath->query('/x:styleSheet/x:cellXfs/x:xf')->item(342);
        if (!$cellXfs || !$source) throw new \RuntimeException('Leave template title style is missing.');
        $title = $source->cloneNode(true); $alignment = null;
        foreach ($title->childNodes as $child) if ($child instanceof \DOMElement && $child->localName === 'alignment') { $alignment = $child; break; }
        if (!$alignment) { $alignment = $dom->createElementNS('http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'alignment'); $title->appendChild($alignment); }
        $alignment->setAttribute('horizontal', 'left'); $alignment->setAttribute('vertical', 'center'); $alignment->setAttribute('wrapText', '1'); $alignment->removeAttribute('indent');
        $this->titleStyleId = $cellXfs->getElementsByTagNameNS('http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'xf')->length;
        $cellXfs->appendChild($title); $cellXfs->setAttribute('count', (string) ($this->titleStyleId + 1));
        return $dom->saveXML() ?: $contents;
    }
    private function column(int $number): string { $out=''; while($number>0){$number--; $out=chr(65+($number%26)).$out; $number=intdiv($number,26);} return $out; }
    private function contentTypesXml(): string { return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="bin" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.printerSettings"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>'; }
    private function workbookXml(string $lastColumn, int $lastRow): string { return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets><sheet name="LEAVES" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Area" localSheetId="0">LEAVES!$A$1:$'.$lastColumn.'$'.$lastRow.'</definedName></definedNames><calcPr calcId="181029"/></workbook>'; }
    private function workbookRelationshipsXml(): string { return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/></Relationships>'; }
    private function worksheetRelationshipsXml(): string { return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/printerSettings" Target="../printerSettings/printerSettings3.bin"/></Relationships>'; }
    private function appPropertiesXml(): string { return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>Microsoft Excel</Application><HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>1</vt:i4></vt:variant></vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>LEAVES</vt:lpstr></vt:vector></TitlesOfParts><AppVersion>16.0300</AppVersion></Properties>'; }
}
