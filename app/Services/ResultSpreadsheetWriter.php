<?php

namespace App\Services;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/** A small, streaming XLSX writer for the subject result register. */
class ResultSpreadsheetWriter
{
    private const HEADERS = ['Roll no.', 'Student name', 'Status', 'Marks', 'Maximum', 'Pass mark', 'Percent (%)', 'Grade', 'Outcome', 'Remarks', 'Last update'];

    public function write(string $path, array $details, iterable $students): void
    {
        $sheetPath = tempnam(sys_get_temp_dir(), 'eduminio-results-sheet-');
        if ($sheetPath === false) {
            throw new RuntimeException('Unable to prepare the result spreadsheet.');
        }

        try {
            $xml = new XMLWriter;
            if (! $xml->openUri($sheetPath)) {
                throw new RuntimeException('Unable to write the result spreadsheet.');
            }
            $xml->startDocument('1.0', 'UTF-8', 'yes');
            $xml->startElement('worksheet');
            $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $xml->startElement('sheetPr');
            $xml->startElement('pageSetUpPr');
            $xml->writeAttribute('fitToPage', '1');
            $xml->endElement();
            $xml->endElement();
            $xml->startElement('sheetViews');
            $xml->startElement('sheetView');
            $xml->writeAttribute('workbookViewId', '0');
            $xml->writeAttribute('showGridLines', '0');
            $xml->startElement('pane');
            $xml->writeAttribute('ySplit', '8');
            $xml->writeAttribute('topLeftCell', 'A9');
            $xml->writeAttribute('activePane', 'bottomLeft');
            $xml->writeAttribute('state', 'frozen');
            $xml->endElement();
            $xml->endElement();
            $xml->endElement();

            $xml->startElement('cols');
            foreach ([16, 27, 18, 12, 13, 14, 13, 12, 20, 37, 22] as $index => $width) {
                $xml->startElement('col');
                $xml->writeAttribute('min', (string) ($index + 1));
                $xml->writeAttribute('max', (string) ($index + 1));
                $xml->writeAttribute('width', (string) $width);
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
            }
            $xml->endElement();

            $xml->startElement('sheetData');
            $titleCells = [];
            $noteCells = [];
            for ($index = 0; $index < 11; $index++) {
                $titleCells[$this->column($index)] = [$index === 0 ? 'Subject results' : null, 1];
                $noteCells[$this->column($index)] = [$index === 0 ? 'One row per student. Blank marks and grades mean results have not been entered.' : null, 3];
            }
            $this->row($xml, 1, $titleCells, 34);
            $this->row($xml, 2, ['A' => ['School', 2], 'B' => [$details['school'], 3], 'D' => ['Academic year', 2], 'E' => [$details['year'], 3], 'G' => ['Exam', 2], 'H' => [$details['exam'], 3]], 25);
            $this->row($xml, 3, ['A' => ['Exam date', 2], 'B' => [$details['date'], 3], 'D' => ['Class', 2], 'E' => [$details['class'], 3], 'G' => ['Section', 2], 'H' => [$details['section'], 3]], 25);
            $this->row($xml, 4, ['A' => ['Subject', 2], 'B' => [$details['subject'], 3], 'D' => ['Maximum', 2], 'E' => [$details['maximum'], 3], 'G' => ['Pass mark', 2], 'H' => [$details['passing'], 3]], 25);
            $this->row($xml, 6, $noteCells, 25);
            $headers = [];
            foreach (self::HEADERS as $index => $heading) {
                $headers[$this->column($index)] = [$heading, 4];
            }
            $this->row($xml, 8, $headers, 31);

            $line = 9;
            foreach ($students as $student) {
                $cells = [];
                foreach (array_values($student) as $index => $value) {
                    $cells[$this->column($index)] = [$value, $line % 2 === 0 ? 6 : 5, in_array($index, [3, 4, 5, 6], true) && $value !== null];
                }
                $this->row($xml, $line++, $cells, 22);
            }
            $xml->endElement();

            $xml->startElement('mergeCells');
            $xml->writeAttribute('count', '6');
            foreach (['A1:K1', 'B2:C2', 'H2:K2', 'H3:K3', 'B4:C4', 'A6:K6'] as $range) {
                $xml->startElement('mergeCell');
                $xml->writeAttribute('ref', $range);
                $xml->endElement();
            }
            $xml->endElement();
            $xml->startElement('autoFilter');
            $xml->writeAttribute('ref', 'A8:K'.max(8, $line - 1));
            $xml->endElement();
            $xml->startElement('pageMargins');
            foreach (['left' => '0.25', 'right' => '0.25', 'top' => '0.4', 'bottom' => '0.4', 'header' => '0.2', 'footer' => '0.2'] as $key => $value) {
                $xml->writeAttribute($key, $value);
            }
            $xml->endElement();
            $xml->startElement('pageSetup');
            $xml->writeAttribute('orientation', 'landscape');
            $xml->writeAttribute('paperSize', '9');
            $xml->writeAttribute('fitToWidth', '1');
            $xml->writeAttribute('fitToHeight', '0');
            $xml->endElement();
            $xml->endElement();
            $xml->endDocument();
            $xml->flush();

            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to package the result spreadsheet.');
            }
            $zip->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>
XML);
            $zip->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>
XML);
            $zip->addFromString('xl/workbook.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Results" sheetId="1" r:id="rId1"/></sheets></workbook>
XML);
            $zip->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>
XML);
            $zip->addFromString('xl/styles.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="4"><font><sz val="11"/><name val="Calibri"/><color rgb="FF17324D"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF17324D"/></font><font><b/><sz val="19"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAF5F2"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFDDE9E6"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/><xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>
XML);
            $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
            if (! $zip->close()) {
                throw new RuntimeException('Unable to finish the result spreadsheet.');
            }
        } finally {
            @unlink($sheetPath);
        }
    }

    private function row(XMLWriter $xml, int $number, array $cells, int $height): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $number);
        $xml->writeAttribute('ht', (string) $height);
        $xml->writeAttribute('customHeight', '1');
        foreach ($cells as $column => $cell) {
            $this->cell($xml, $column.$number, $cell[0], $cell[1], $cell[2] ?? false);
        }
        $xml->endElement();
    }

    private function cell(XMLWriter $xml, string $reference, mixed $value, int $style, bool $numeric): void
    {
        $xml->startElement('c');
        $xml->writeAttribute('r', $reference);
        $xml->writeAttribute('s', (string) $style);
        if ($value === null || $value === '') {
            $xml->endElement();

            return;
        }
        if ($numeric) {
            $xml->writeElement('v', (string) $value);
        } else {
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->writeElement('t', (string) $value);
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function column(int $index): string
    {
        return chr(65 + $index);
    }
}
