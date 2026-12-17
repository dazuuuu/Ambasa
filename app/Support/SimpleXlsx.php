<?php

namespace App\Support;

/**
 * From-scratch, dependency-free .xlsx writer (same spirit as SimplePdf — no
 * Composer on this host). Builds the handful of XML parts a real Excel file
 * needs and zips them with the bundled ZipArchive extension.
 *
 * Two shapes are supported:
 *  - build(): a plain table (title, subtitle, header row, data rows) — used
 *    for manifests, customer lists, etc.
 *  - buildStatement(): a branded P&L-style financial statement — a dark
 *    green banded header row of columns (one per major office, plus a Total
 *    column), section headings ("Revenue", "Expenses"), line-item rows, and
 *    bold bordered total rows.
 */
class SimpleXlsx
{
    /**
     * @param string $title Company-branded title shown in row 1 (merged visually by just being long text in A1).
     * @param string $subtitle Shown in row 2 (route/date/bus line etc).
     * @param array<int,string> $headers Column headers (row 3).
     * @param array<int,array<int,string>> $rows Data rows from row 4 onward.
     */
    public static function build(string $title, string $subtitle, array $headers, array $rows): string
    {
        $sheetXml = self::plainSheetXml($title, $subtitle, $headers, $rows);

        return self::zip($sheetXml);
    }

    /**
     * @param string $company Company name (row 1 title).
     * @param string $dateLabel Shown as "Date: ..." (row 2).
     * @param array<int,string> $columns One column per major office (plus a Total column is added automatically).
     * @param array<int,array{heading:string, rows:array<int,array{0:string,1:array<int,float>}>, total_label:string, total_values:array<int,float>}> $sections
     * @param array<int,array{0:string,1:array<int,float>}> $netRows Final bold rows (e.g. "Income before tax", "Net Profit (Loss)").
     */
    public static function buildStatement(string $company, string $dateLabel, array $columns, array $sections, array $netRows = []): string
    {
        $sheetXml = self::statementSheetXml($company, $dateLabel, $columns, $sections, $netRows);

        return self::zip($sheetXml, count($columns) + 2);
    }

    private static function zip(string $sheetXml): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);

        $zip->addEmptyDir('_rels');
        $zip->addEmptyDir('xl');
        $zip->addEmptyDir('xl/_rels');
        $zip->addEmptyDir('xl/worksheets');

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
            '</Types>'
        );

        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>'
        );

        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '</Relationships>'
        );

        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
            '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>' .
            '</workbook>'
        );

        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $bytes = file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }

    /**
     * Style ids (cellXfs index), referenced by s="n" on each <c>:
     *  0 normal            1 title (16, bold, dark green)      2 band header (white bold on dark green fill)
     *  3 section heading (bold, dark green)                    4 row label (plain)
     *  5 row value (right-aligned)                             6 total label (bold, top border)
     *  7 total value (bold, right-aligned, top border)
     */
    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<fonts count="5">' .
            '<font><sz val="11"/><name val="Calibri"/></font>' .
            '<font><b/><sz val="16"/><name val="Calibri"/><color rgb="FF0B1624"/></font>' .
            '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>' .
            '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF14532D"/></font>' .
            '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFB91C1C"/></font>' .
            '</fonts>' .
            '<fills count="3">' .
            '<fill><patternFill patternType="none"/></fill>' .
            '<fill><patternFill patternType="gray125"/></fill>' .
            '<fill><patternFill patternType="solid"><fgColor rgb="FF14321F"/></patternFill></fill>' .
            '</fills>' .
            '<borders count="2">' .
            '<border><left/><right/><top/><bottom/><diagonal/></border>' .
            '<border><left/><right/><top style="thin"><color rgb="FF14321F"/></top><bottom/><diagonal/></border>' .
            '</borders>' .
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
            '<cellXfs count="9">' .
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .                                                    // 0 normal
            '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .                                      // 1 title
            '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>' .                        // 2 band header
            '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .                                      // 3 section heading
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .                                      // 4 row label
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right"/></xf>' . // 5 row value
            '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>' .                      // 6 total label
            '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>' . // 7 total value
            '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .
            '</cellXfs>' .
            '</styleSheet>';
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $rem = ($index - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private static function cell(int $col, int $row, string $value, int $style = 0): string
    {
        $ref = self::colLetter($col) . $row;
        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
    }

    private static function money(float $n): string
    {
        return number_format($n, 2);
    }

    private static function plainSheetXml(string $title, string $subtitle, array $headers, array $rows): string
    {
        $xmlRows = [];

        $xmlRows[] = '<row r="1">' . self::cell(0, 1, $title, 1) . '</row>';
        $xmlRows[] = '<row r="2">' . self::cell(0, 2, $subtitle, 0) . '</row>';

        $headerCells = [];
        foreach ($headers as $i => $h) {
            $headerCells[] = self::cell($i, 4, (string) $h, 2);
        }
        $xmlRows[] = '<row r="4">' . implode('', $headerCells) . '</row>';

        $rowNum = 5;
        foreach ($rows as $row) {
            $cells = [];
            foreach (array_values($row) as $i => $value) {
                $cells[] = self::cell($i, $rowNum, (string) $value, 0);
            }
            $xmlRows[] = '<row r="' . $rowNum . '">' . implode('', $cells) . '</row>';
            $rowNum++;
        }

        $colCount = max(count($headers), 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            self::colsXml($colCount) .
            '<sheetData>' . implode('', $xmlRows) . '</sheetData>' .
            '</worksheet>';
    }

    private static function statementSheetXml(string $company, string $dateLabel, array $columns, array $sections, array $netRows): string
    {
        $colCount = count($columns) + 1; // + Total column
        $xmlRows = [];

        $xmlRows[] = '<row r="1">' . self::cell(0, 1, $company, 1) . '</row>';
        $xmlRows[] = '<row r="2">' . self::cell(0, 2, 'Date: ' . $dateLabel, 0) . '</row>';

        $r = 4;
        $bandCells = [self::cell(0, $r, 'Profit & Loss Statement', 2)];
        foreach ($columns as $i => $col) {
            $bandCells[] = self::cell($i + 1, $r, (string) $col, 2);
        }
        $bandCells[] = self::cell($colCount, $r, 'Total', 2);
        $xmlRows[] = '<row r="' . $r . '">' . implode('', $bandCells) . '</row>';
        $r += 2;

        foreach ($sections as $section) {
            $red = !empty($section['expense']);
            $xmlRows[] = '<row r="' . $r . '">' . self::cell(0, $r, (string) $section['heading'], $red ? 8 : 3) . '</row>';
            $r++;

            foreach ($section['rows'] as [$label, $values]) {
                $cells = [self::cell(0, $r, (string) $label, $red ? 8 : 4)];
                $total = 0.0;
                foreach (array_values($values) as $i => $v) {
                    $cells[] = self::cell($i + 1, $r, self::money((float) $v), $red ? 8 : 5);
                    $total += (float) $v;
                }
                $cells[] = self::cell($colCount, $r, self::money($total), $red ? 8 : 5);
                $xmlRows[] = '<row r="' . $r . '">' . implode('', $cells) . '</row>';
                $r++;
            }

            $cells = [self::cell(0, $r, (string) $section['total_label'], $red ? 8 : 6)];
            $grandTotal = 0.0;
            foreach (array_values($section['total_values']) as $i => $v) {
                $cells[] = self::cell($i + 1, $r, self::money((float) $v), $red ? 8 : 7);
                $grandTotal += (float) $v;
            }
            $cells[] = self::cell($colCount, $r, self::money($grandTotal), $red ? 8 : 7);
            $xmlRows[] = '<row r="' . $r . '">' . implode('', $cells) . '</row>';
            $r += 2;
        }

        foreach ($netRows as [$label, $values]) {
            $cells = [self::cell(0, $r, (string) $label, 6)];
            $total = 0.0;
            foreach (array_values($values) as $i => $v) {
                $cells[] = self::cell($i + 1, $r, self::money((float) $v), 7);
                $total += (float) $v;
            }
            $cells[] = self::cell($colCount, $r, self::money($total), 7);
            $xmlRows[] = '<row r="' . $r . '">' . implode('', $cells) . '</row>';
            $r++;
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            self::colsXml($colCount + 1) .
            '<sheetData>' . implode('', $xmlRows) . '</sheetData>' .
            '</worksheet>';
    }

    private static function colsXml(int $colCount): string
    {
        $cols = '<cols>';
        for ($i = 0; $i < $colCount; $i++) {
            $width = $i === 0 ? 30 : 18;
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }
        $cols .= '</cols>';

        return $cols;
    }
}
