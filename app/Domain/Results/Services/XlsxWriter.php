<?php

namespace App\Domain\Results\Services;

use RuntimeException;
use ZipArchive;

/**
 * Minimal single-sheet .xlsx writer built on ZipArchive, so no extra Composer package is needed.
 *
 * A cell is a scalar (string, int, float, null) or [value, style] where style is one of the STYLE_* constants.
 * Text is always written as a string cell, so nothing a user typed can be evaluated as a formula.
 */
final class XlsxWriter
{
    public const STYLE_DEFAULT = 0;
    public const STYLE_HEADER = 1;
    public const STYLE_INPUT = 2;   // unlocked, light yellow: the only cells a teacher should edit
    public const STYLE_TITLE = 3;
    public const STYLE_BOX = 4;     // locked, bordered

    /**
     * @param  list<list<mixed>>  $rows  list position + 1 is the row number
     * @param  array<int, float|int>  $widths  1-based column number => width in characters
     * @param  list<array{range: string, type: string, max?: float|int, items?: string, message?: string}>  $validations  type: decimal|list
     * @return string path of a temporary .xlsx file; the caller deletes it
     */
    public static function write(string $sheetName, array $rows, array $widths = [], array $validations = [], int $freezeRows = 0, bool $protect = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the workbook.');
        }

        $name = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $sheetName) ?? 'Sheet1');
        $name = mb_substr($name === '' ? 'Sheet1' : $name, 0, 31);

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($name));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($rows, $widths, $validations, $freezeRows, $protect));
        if (! $zip->close()) {
            throw new RuntimeException('Could not write the workbook.');
        }

        return $path;
    }

    public static function column(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $number = intdiv($number - 1, 26);
        }

        return $letters;
    }

    private static function sheet(array $rows, array $widths, array $validations, int $freezeRows, bool $protect): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        $xml .= '<sheetViews><sheetView workbookViewId="0" tabSelected="1">';
        if ($freezeRows > 0) {
            $xml .= '<pane ySplit="'.$freezeRows.'" topLeftCell="A'.($freezeRows + 1).'" activePane="bottomLeft" state="frozen"/>';
        }
        $xml .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        if ($widths !== []) {
            ksort($widths);
            $xml .= '<cols>';
            foreach ($widths as $column => $width) {
                $xml .= '<col min="'.(int) $column.'" max="'.(int) $column.'" width="'.self::number((float) $width).'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach (array_values($rows) as $index => $cells) {
            $rowNumber = $index + 1;
            $xml .= '<row r="'.$rowNumber.'">';
            foreach (array_values($cells) as $position => $cell) {
                [$value, $style] = is_array($cell) ? [$cell[0] ?? null, (int) ($cell[1] ?? 0)] : [$cell, 0];
                $reference = self::column($position + 1).$rowNumber;
                $styleAttribute = $style > 0 ? ' s="'.$style.'"' : '';
                if ($value === null || $value === '') {
                    if ($style > 0) {
                        $xml .= '<c r="'.$reference.'"'.$styleAttribute.'/>';
                    }
                    continue;
                }
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$reference.'"'.$styleAttribute.'><v>'.self::number((float) $value).'</v></c>';
                    continue;
                }
                $xml .= '<c r="'.$reference.'"'.$styleAttribute.' t="inlineStr"><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($protect) {
            // No password: this only stops accidental edits to locked cells. Teachers can still unprotect it.
            $xml .= '<sheetProtection sheet="1" objects="1" scenarios="1"/>';
        }

        if ($validations !== []) {
            $xml .= '<dataValidations count="'.count($validations).'">';
            foreach ($validations as $validation) {
                $message = self::escape(mb_substr((string) ($validation['message'] ?? 'Invalid entry.'), 0, 200));
                $range = self::escape((string) $validation['range']);
                if (($validation['type'] ?? '') === 'decimal') {
                    $xml .= '<dataValidation type="decimal" operator="between" allowBlank="1" showErrorMessage="1" errorTitle="Invalid score" error="'.$message.'" sqref="'.$range.'">'
                        .'<formula1>0</formula1><formula2>'.self::number((float) ($validation['max'] ?? 100)).'</formula2></dataValidation>';
                } elseif (($validation['type'] ?? '') === 'list') {
                    $xml .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Invalid entry" error="'.$message.'" sqref="'.$range.'">'
                        .'<formula1>'.self::escape('"'.$validation['items'].'"').'</formula1></dataValidation>';
                }
            }
            $xml .= '</dataValidations>';
        }

        $xml .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" paperSize="9" fitToHeight="0"/>'
            .'</worksheet>';

        return $xml;
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');

        return $text === '' || $text === '-' ? '0' : $text;
    }

    private static function escape(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(string $name): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::escape($name).'" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function styles(): string
    {
        $border = '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF102744"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFFF7D6"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'.$border.'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1" applyProtection="1"><alignment horizontal="center"/><protection locked="0"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
