<?php

namespace App\Helpers;

use RuntimeException;
use ZipArchive;

/**
 * Small dependency-free report encoders. No Eloquent, services or storage records.
 * Exports use the exact authorization-filtered headers/rows passed by Controller.
 */
final class MessReportExport
{
    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Native Office Open XML workbook (.xlsx), no Composer package required.
     *
     * @param list<string> $headers
     * @param list<list<string>> $rows
     */
    public static function xlsx(string $title, string $subtitle, array $headers, array $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is needed for Excel downloads.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'home_mess_xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('Cannot prepare temporary Excel export.');
        }

        $zip = new ZipArchive();
        try {
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create Excel workbook.');
            }

            $columnCount = max(1, count($headers));
            $lastCol = self::excelColumn($columnCount);
            $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .'<sheetFormatPr defaultRowHeight="16"/>'
                .'<cols><col min="1" max="'.$columnCount.'" width="20" customWidth="1"/></cols>'
                .'<sheetData>';

            $lines = [
                1 => [$title],
                2 => [$subtitle],
                3 => ['Exported '.now('Asia/Dhaka')->format('Y-m-d H:i').' Asia/Dhaka'],
                5 => $headers,
            ];

            foreach ($rows as $i => $row) {
                $lines[$i + 6] = $row;
            }

            foreach ($lines as $rowNumber => $cells) {
                $sheet .= '<row r="'.$rowNumber.'">';
                foreach ($cells as $columnNumber => $value) {
                    $reference = self::excelColumn($columnNumber + 1).$rowNumber;
                    $value = (string) ($value ?? '');
                    $style = $rowNumber === 5 ? ' s="1"' : '';
                    // Numeric monetary cells remain numeric; labels are inline strings
                    // (not formulas), so imported values cannot execute spreadsheet code.
                    if ($rowNumber > 5 && preg_match('/\A-?(?:0|[1-9]\d*)(?:\.\d+)?\z/D', $value)) {
                        $sheet .= '<c r="'.$reference.'"'.$style.'><v>'
                            .self::xml($value).'</v></c>';
                    } else {
                        $sheet .= '<c r="'.$reference.'" t="inlineStr"'.$style.'><is><t>'
                            .self::xml($value).'</t></is></c>';
                    }
                }
                $sheet .= '</row>';
            }
            $sheet .= '</sheetData>'
                .'<autoFilter ref="A5:'.$lastCol.max(5, count($rows) + 5).'"/>'
                .'</worksheet>';

            $zip->addFromString('[Content_Types].xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>');
            $zip->addFromString('_rels/.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>');
            $zip->addFromString('xl/workbook.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Home Mess Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>');
            $zip->addFromString('xl/styles.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
                .'<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill>'
                .'<fill><patternFill patternType="gray125"/></fill>'
                .'<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                .'</styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);

            if (! $zip->close()) {
                throw new RuntimeException('Excel workbook could not be completed.');
            }

            $bytes = file_get_contents($tmp);
            if ($bytes === false) {
                throw new RuntimeException('Excel file could not be read.');
            }

            return $bytes;
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    private static function excelColumn(int $column): string
    {
        $result = '';
        do {
            $column--;
            $result = chr(65 + ($column % 26)).$result;
            $column = intdiv($column, 26);
        } while ($column > 0);

        return $result;
    }

    /**
     * Portable text-based PDF. Uses built-in PDF fonts, without external binaries.
     * Non-ASCII names are transliterated for the PDF; XLSX preserves Unicode.
     */
    public static function pdf(string $title, string $subtitle, array $headers, array $rows): string
    {
        $lines = [
            self::ascii($title),
            self::ascii($subtitle),
            'Exported: '.now('Asia/Dhaka')->format('Y-m-d H:i').' Asia/Dhaka',
            str_repeat('-', 86),
        ];

        foreach ($rows as $rowNumber => $row) {
            $pieces = [];
            foreach ($headers as $i => $header) {
                $pieces[] = self::ascii((string) $header).': '.self::ascii((string) ($row[$i] ?? ''));
            }
            $text = implode('    |    ', $pieces);
            $wrapped = explode("\n", wordwrap($text, 88, "\n", true));
            $lines[] = '#'.($rowNumber + 1).'  '.array_shift($wrapped);
            foreach ($wrapped as $continued) {
                $lines[] = '      '.$continued;
            }
            $lines[] = '';
        }

        if ($rows === []) {
            $lines[] = 'No records available for this period and access scope.';
        }

        $chunks = array_chunk($lines, 48);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pageRefs = [];
        foreach ($chunks as $i => $pageLines) {
            $pageId = 4 + $i * 2;
            $contentId = $pageId + 1;
            $pageRefs[] = $pageId.' 0 R';

            $commands = "BT\n/F1 10 Tf\n";
            $y = 800;
            foreach ($pageLines as $line) {
                $safe = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
                $commands .= "1 0 0 1 40 {$y} Tm ({$safe}) Tj\n";
                $y -= 15;
            }
            $commands .= "ET\n";

            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
                .' /Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$contentId] = '<< /Length '.strlen($commands)." >>\nstream\n"
                .$commands."endstream";
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageRefs)
            .'] /Count '.count($chunks).' >>';
        ksort($objects, SORT_NUMERIC);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)
            ." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }

    private static function ascii(string $value): string
    {
        $converted = function_exists('iconv')
            ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : false;

        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $value);
        }

        return (string) $converted;
    }
}
