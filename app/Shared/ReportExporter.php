<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Dependency-free CSV (UTF-8 BOM + CSV formula-injection safe) and native OOXML XLSX generator.
 * Works on any PHP 8.2+ runtime without requiring ext-zip or external Composer packages.
 */
final class ReportExporter
{
    /**
     * Generate UTF-8 CSV with Excel BOM and spreadsheet formula-injection neutralization.
     *
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     */
    public static function toCsv(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+b');
        if ($fp === false) {
            return '';
        }

        // UTF-8 BOM for clean Excel display
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, array_map([self::class, 'sanitizeCsvCell'], $headers), ',', '"', '\\');

        foreach ($rows as $row) {
            fputcsv($fp, array_map([self::class, 'sanitizeCsvCell'], $row), ',', '"', '\\');
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);
        return $csv === false ? '' : $csv;
    }

    /**
     * Generate a genuine, standard OOXML .xlsx spreadsheet binary in pure PHP.
     *
     * @param string $sheetTitle
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     */
    public static function toXlsx(string $sheetTitle, array $headers, array $rows): string
    {
        $cleanTitle = preg_replace('/[:\\\\\/?*\[\]]/', '', trim($sheetTitle)) ?: 'Laporan';
        $cleanTitle = mb_substr($cleanTitle, 0, 31);

        $sheetXml = self::buildWorksheetXml($headers, $rows);

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xmlEscape($cleanTitle) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';

        return self::buildStoreZip([
            '[Content_Types].xml' => $contentTypes,
            '_rels/.rels' => $rootRels,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $workbookRels,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ]);
    }

    /**
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     */
    private static function buildWorksheetXml(array $headers, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';

        $allRows = array_merge([$headers], $rows);
        foreach ($allRows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $xml .= '<row r="' . $rowNum . '">';
            foreach ($row as $cIdx => $val) {
                $colRef = self::columnLetter($cIdx) . $rowNum;
                if ($rIdx > 0 && (is_int($val) || is_float($val))) {
                    $xml .= '<c r="' . $colRef . '" t="n"><v>' . $val . '</v></c>';
                } else {
                    $str = self::sanitizeCsvCell($val);
                    $xml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . self::xmlEscape($str) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function sanitizeCsvCell(string|int|float|null $val): string
    {
        if ($val === null) {
            return '';
        }
        if (is_int($val) || is_float($val)) {
            return (string) $val;
        }
        // Neutralize spreadsheet formula injection on untrusted text
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $val;
        }
        return $val;
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index;
        while ($n >= 0) {
            $letter = chr(($n % 26) + 65) . $letter;
            $n = intdiv($n, 26) - 1;
        }
        return $letter;
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Minimal standards-compliant PKZIP archive builder (STORE method = 0).
     *
     * @param array<string, string> $entries path => binary content
     */
    private static function buildStoreZip(array $entries): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($entries as $name => $content) {
            $nameLen = strlen($name);
            $size = strlen($content);
            $crc = crc32($content) & 0xFFFFFFFF;

            // Local file header
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50, // signature
                20,         // version needed
                0x0800,     // UTF-8 flag
                0,          // method: STORE
                0,          // mod time
                0,          // mod date
                $crc,
                $size,
                $size,
                $nameLen,
                0           // extra len
            );
            $localData .= $localHeader . $name . $content;

            // Central directory header
            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, // signature
                20,         // version made by
                20,         // version needed
                0x0800,     // UTF-8 flag
                0,          // method: STORE
                0,          // mod time
                0,          // mod date
                $crc,
                $size,
                $size,
                $nameLen,
                0,          // extra len
                0,          // comment len
                0,          // disk number
                0,          // internal attrs
                0,          // external attrs
                $offset
            );
            $centralDir .= $centralHeader . $name;

            $offset += strlen($localHeader) + $nameLen + $size;
            $count++;
        }

        // End of central directory record
        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            $offset,
            0
        );

        return $localData . $centralDir . $eocd;
    }
}
