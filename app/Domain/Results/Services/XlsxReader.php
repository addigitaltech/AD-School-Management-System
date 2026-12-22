<?php

namespace App\Domain\Results\Services;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use ZipArchive;

/**
 * Reads the first worksheet of an .xlsx file into text cells, using only PHP's built-in zip and XML support.
 * It never evaluates formulas, and it refuses macro-enabled, password-protected, oversized or DOCTYPE-bearing files.
 */
final class XlsxReader
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const MAX_ENTRIES = 80;
    private const MAX_ENTRY_BYTES = 8_000_000;
    private const MAX_TOTAL_BYTES = 25_000_000;
    private const MAX_ROWS = 2000;

    /** @return array<int, array<int, string>> row number => (column number => cell text), both 1-based */
    public static function read(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('That file is not a valid Excel (.xlsx) workbook.');
        }

        try {
            self::guard($zip);

            $sheetPath = self::firstSheetPath($zip);
            $sheetXml = self::part($zip, $sheetPath);
            if ($sheetXml === null) {
                throw new InvalidArgumentException('The workbook has no readable worksheet.');
            }
            $shared = self::sharedStrings($zip);

            $dom = self::dom($sheetXml);
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('m', self::MAIN);

            $grid = [];
            foreach ($xpath->query('//m:sheetData/m:row/m:c') as $cell) {
                $reference = strtoupper((string) $cell->getAttribute('r'));
                if (! preg_match('/^([A-Z]{1,3})(\d{1,7})$/', $reference, $match)) {
                    continue;
                }
                $row = (int) $match[2];
                if ($row > self::MAX_ROWS) {
                    throw new InvalidArgumentException('The sheet has more than '.self::MAX_ROWS.' rows. Download a fresh sheet and try again.');
                }
                $column = self::columnNumber($match[1]);
                $type = (string) $cell->getAttribute('t');

                $text = '';
                if ($type === 'inlineStr') {
                    foreach ($xpath->query('./m:is/m:t | ./m:is/m:r/m:t', $cell) as $node) {
                        $text .= $node->textContent;
                    }
                } else {
                    $valueNode = $xpath->query('./m:v', $cell)->item(0);
                    $raw = $valueNode ? (string) $valueNode->textContent : '';
                    $text = match ($type) {
                        's' => $shared[(int) $raw] ?? '',
                        'e' => '',
                        default => $raw,
                    };
                }
                if ($text !== '') {
                    $grid[$row][$column] = $text;
                }
            }

            return $grid;
        } finally {
            $zip->close();
        }
    }

    private static function guard(ZipArchive $zip): void
    {
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new InvalidArgumentException('That file is not a valid Excel (.xlsx) workbook.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                throw new InvalidArgumentException('That file is not a valid Excel (.xlsx) workbook.');
            }
            $name = strtolower((string) $stat['name']);
            if (str_contains($name, 'vbaproject') || str_ends_with($name, '.bin')) {
                throw new InvalidArgumentException('Macro-enabled workbooks are not accepted. Save the sheet as a normal .xlsx file.');
            }
            if ((int) ($stat['encryption_method'] ?? 0) !== 0) {
                throw new InvalidArgumentException('Password-protected workbooks are not accepted. Remove the password and save again.');
            }
            $size = (int) $stat['size'];
            $total += $size;
            if ($size > self::MAX_ENTRY_BYTES || $total > self::MAX_TOTAL_BYTES) {
                throw new InvalidArgumentException('The workbook is too large to read safely.');
            }
        }
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbook = self::part($zip, 'xl/workbook.xml');
        $relationships = self::part($zip, 'xl/_rels/workbook.xml.rels');
        if ($workbook === null || $relationships === null) {
            return $fallback;
        }

        $workbookXpath = new DOMXPath(self::dom($workbook));
        $workbookXpath->registerNamespace('m', self::MAIN);
        $sheet = $workbookXpath->query('//m:sheets/m:sheet')->item(0);
        if (! $sheet) {
            return $fallback;
        }
        $relationshipId = $sheet->getAttributeNS(self::REL, 'id');

        $relationshipXpath = new DOMXPath(self::dom($relationships));
        $relationshipXpath->registerNamespace('p', self::PKG_REL);
        foreach ($relationshipXpath->query('//p:Relationship') as $relationship) {
            if ($relationship->getAttribute('Id') === $relationshipId) {
                $target = ltrim((string) $relationship->getAttribute('Target'), '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return $fallback;
    }

    /** @return array<int, string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::part($zip, 'xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }
        $xpath = new DOMXPath(self::dom($xml));
        $xpath->registerNamespace('m', self::MAIN);
        $strings = [];
        foreach ($xpath->query('//m:sst/m:si') as $index => $item) {
            $text = '';
            foreach ($xpath->query('./m:t | ./m:r/m:t', $item) as $node) {
                $text .= $node->textContent;
            }
            $strings[$index] = $text;
        }

        return $strings;
    }

    private static function part(ZipArchive $zip, string $name): ?string
    {
        $content = $zip->getFromName($name);

        return $content === false ? null : $content;
    }

    private static function dom(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new InvalidArgumentException('The workbook contains unsupported content.');
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new InvalidArgumentException('The workbook is damaged and could not be read.');
        }

        return $document;
    }

    private static function columnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = $number * 26 + (ord($letter) - 64);
        }

        return $number;
    }
}
