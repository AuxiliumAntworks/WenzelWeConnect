<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

final class SpreadsheetWorkbookService
{
    public const MAX_FILE_SIZE = 20 * 1024 * 1024;
    private const MAX_UNCOMPRESSED_SIZE = 120 * 1024 * 1024;

    public function storeUpload(array $file, string $token): array
    {
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Die Excel-Datei konnte nicht hochgeladen werden.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size < 1 || $size > self::MAX_FILE_SIZE) {
            throw new RuntimeException('Die Datei muss zwischen 1 Byte und 20 MB groß sein.');
        }
        $name = (string)($file['name'] ?? 'Import.xlsx');
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('Bitte eine Excel-Datei im Format .xlsx hochladen.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new RuntimeException('Die temporäre Upload-Datei fehlt.');
        }
        $this->assertSafeWorkbook($tmp);

        $relativeDir = 'customer_reconciliation/'.$token;
        $directory = $this->storageRoot().'/'.$relativeDir;
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Der Importordner konnte nicht angelegt werden.');
        }
        $target = $directory.'/source.xlsx';
        if (!move_uploaded_file($tmp, $target) && !copy($tmp, $target)) {
            throw new RuntimeException('Die Excel-Datei konnte nicht gespeichert werden.');
        }

        return [
            'original_filename' => $this->safeFilename($name),
            'source_path' => $relativeDir.'/source.xlsx',
            'absolute_path' => $target,
            'file_size' => filesize($target) ?: $size,
            'sha256' => hash_file('sha256', $target),
        ];
    }

    public function inspect(string $path): array
    {
        $this->assertSafeWorkbook($path);
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Die Excel-Datei kann nicht geöffnet werden.');
        }
        try {
            $shared = $this->sharedStrings($zip);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if (!is_string($xml)) {
                throw new RuntimeException('Das erste Tabellenblatt fehlt.');
            }
            $rows = $this->parseRows($xml, $shared);
        } finally {
            $zip->close();
        }

        $headerRow = $this->suggestHeaderRow($rows);
        return [
            'rows' => $rows,
            'header_row' => $headerRow,
            'headers' => $this->headersForRow($rows[$headerRow] ?? []),
            'preview' => array_slice($rows, 0, 15, true),
        ];
    }

    public function appendResults(string $source, string $target, int $headerRow, array $results): void
    {
        if (!copy($source, $target)) {
            throw new RuntimeException('Die Ergebnisdatei konnte nicht erstellt werden.');
        }
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            throw new RuntimeException('Die Ergebnisdatei kann nicht bearbeitet werden.');
        }
        try {
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if (!is_string($xml)) {
                throw new RuntimeException('Das erste Tabellenblatt fehlt.');
            }
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Das Tabellenblatt ist beschädigt.');
            }
            $sheetData = $dom->getElementsByTagName('sheetData')->item(0);
            if (!$sheetData instanceof DOMElement) {
                throw new RuntimeException('Das Tabellenblatt enthält keine Daten.');
            }
            $maxColumn = $this->maxColumnIndex($sheetData);
            $headers = ['In WeConnect', 'Trefferstatus', 'WeConnect-Kundennummer', 'Gefundener Firmenname', 'Übereinstimmung', 'Abgleichgrund', 'Tag zugewiesen', 'Hinweis'];
            $this->appendToRow($dom, $sheetData, $headerRow, $maxColumn, $headers);
            foreach ($results as $rowNumber => $values) {
                $this->appendToRow($dom, $sheetData, (int)$rowNumber, $maxColumn, array_values($values));
            }
            $lastColumn = self::columnName($maxColumn + count($headers));
            $lastRow = max($headerRow, ...array_map('intval', array_keys($results ?: [$headerRow => []])));
            $dimension = $dom->getElementsByTagName('dimension')->item(0);
            if ($dimension instanceof DOMElement) {
                $dimension->setAttribute('ref', 'A1:'.$lastColumn.$lastRow);
            }
            $filter = $dom->getElementsByTagName('autoFilter')->item(0);
            if ($filter instanceof DOMElement) {
                $filter->setAttribute('ref', 'A'.$headerRow.':'.$lastColumn.$lastRow);
            }
            $zip->addFromString('xl/worksheets/sheet1.xml', $dom->saveXML() ?: $xml);
        } finally {
            $zip->close();
        }
    }

    public function absolutePath(string $relativePath): string
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..') || !str_starts_with($relativePath, 'customer_reconciliation/')) {
            throw new RuntimeException('Ungültiger Speicherpfad.');
        }
        return $this->storageRoot().'/'.$relativePath;
    }

    private function storageRoot(): string
    {
        return dirname(__DIR__, 2).'/storage';
    }

    private function assertSafeWorkbook(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Die Datei ist keine gültige .xlsx-Arbeitsmappe.');
        }
        $total = 0;
        $hasWorkbook = false;
        $hasSheet = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entry = (string)($stat['name'] ?? '');
            $total += (int)($stat['size'] ?? 0);
            if ($total > self::MAX_UNCOMPRESSED_SIZE) {
                $zip->close();
                throw new RuntimeException('Die entpackten Excel-Daten sind zu groß.');
            }
            if (str_contains($entry, '..') || str_starts_with($entry, '/')) {
                $zip->close();
                throw new RuntimeException('Die Arbeitsmappe enthält unsichere Dateipfade.');
            }
            $hasWorkbook = $hasWorkbook || $entry === 'xl/workbook.xml';
            $hasSheet = $hasSheet || $entry === 'xl/worksheets/sheet1.xml';
            if (str_ends_with(strtolower($entry), 'vbaproject.bin')) {
                $zip->close();
                throw new RuntimeException('Excel-Dateien mit Makros werden nicht unterstützt.');
            }
        }
        $zip->close();
        if (!$hasWorkbook || !$hasSheet) {
            throw new RuntimeException('Die Arbeitsmappe enthält kein lesbares erstes Tabellenblatt.');
        }
    }

    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (!is_string($xml)) {
            return [];
        }
        $dom = new DOMDocument();
        if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            return [];
        }
        $strings = [];
        foreach ($dom->getElementsByTagName('si') as $item) {
            $value = '';
            foreach ($item->getElementsByTagName('t') as $text) {
                $value .= $text->textContent;
            }
            $strings[] = $value;
        }
        return $strings;
    }

    private function parseRows(string $xml, array $shared): array
    {
        $dom = new DOMDocument();
        if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Das Tabellenblatt ist beschädigt.');
        }
        $rows = [];
        foreach ($dom->getElementsByTagName('row') as $row) {
            if (!$row instanceof DOMElement) {
                continue;
            }
            $rowNumber = (int)$row->getAttribute('r');
            if ($rowNumber < 1) {
                continue;
            }
            $values = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }
                preg_match('/^[A-Z]+/', $cell->getAttribute('r'), $match);
                $column = self::columnIndex($match[0] ?? 'A');
                $type = $cell->getAttribute('t');
                $value = '';
                if ($type === 'inlineStr') {
                    foreach ($cell->getElementsByTagName('t') as $text) {
                        $value .= $text->textContent;
                    }
                } else {
                    $node = $cell->getElementsByTagName('v')->item(0);
                    $value = $node ? $node->textContent : '';
                    if ($type === 's') {
                        $value = $shared[(int)$value] ?? '';
                    }
                }
                $values[$column] = trim($value);
            }
            if ($values !== []) {
                ksort($values);
                $rows[$rowNumber] = $values;
            }
        }
        return $rows;
    }

    private function suggestHeaderRow(array $rows): int
    {
        $keywords = ['firma', 'firmenname', 'unternehmen', 'company', 'name', 'aussteller', 'kunde', 'kundennummer', 'uid', 'ort', 'city'];
        $bestRow = (int)(array_key_first($rows) ?? 1);
        $bestScore = -1;
        foreach (array_slice($rows, 0, 30, true) as $rowNumber => $values) {
            $score = 0;
            foreach ($values as $value) {
                $normalized = mb_strtolower(trim((string)$value));
                if (in_array($normalized, $keywords, true)) {
                    $score += 3;
                } elseif ($normalized !== '') {
                    $score++;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = (int)$rowNumber;
            }
        }
        return $bestRow;
    }

    private function headersForRow(array $row): array
    {
        $headers = [];
        foreach ($row as $column => $value) {
            $headers[(int)$column] = trim((string)$value) ?: 'Spalte '.self::columnName((int)$column);
        }
        return $headers;
    }

    private function maxColumnIndex(DOMElement $sheetData): int
    {
        $max = 1;
        foreach ($sheetData->getElementsByTagName('c') as $cell) {
            if ($cell instanceof DOMElement && preg_match('/^[A-Z]+/', $cell->getAttribute('r'), $match)) {
                $max = max($max, self::columnIndex($match[0]));
            }
        }
        return $max;
    }

    private function appendToRow(DOMDocument $dom, DOMElement $sheetData, int $rowNumber, int $startColumn, array $values): void
    {
        $row = null;
        foreach ($sheetData->getElementsByTagName('row') as $candidate) {
            if ($candidate instanceof DOMElement && (int)$candidate->getAttribute('r') === $rowNumber) {
                $row = $candidate;
                break;
            }
        }
        if (!$row instanceof DOMElement) {
            $row = $dom->createElement('row');
            $row->setAttribute('r', (string)$rowNumber);
            $sheetData->appendChild($row);
        }
        $style = '';
        $cells = $row->getElementsByTagName('c');
        if ($cells->length > 0) {
            $last = $cells->item($cells->length - 1);
            $style = $last instanceof DOMElement ? $last->getAttribute('s') : '';
        }
        foreach ($values as $offset => $value) {
            $cell = $dom->createElement('c');
            $cell->setAttribute('r', self::columnName($startColumn + $offset + 1).$rowNumber);
            $cell->setAttribute('t', 'inlineStr');
            if ($style !== '') {
                $cell->setAttribute('s', $style);
            }
            $inline = $dom->createElement('is');
            $text = $dom->createElement('t');
            $text->appendChild($dom->createTextNode(mb_substr((string)$value, 0, 32767)));
            $inline->appendChild($text);
            $cell->appendChild($inline);
            $row->appendChild($cell);
        }
    }

    private static function columnIndex(string $name): int
    {
        $index = 0;
        foreach (str_split($name) as $character) {
            $index = $index * 26 + ord($character) - 64;
        }
        return max(1, $index);
    }

    private static function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26);
        }
        return $name;
    }

    private function safeFilename(string $name): string
    {
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', basename($name)) ?: 'Import.xlsx';
        return mb_substr($name, 0, 240);
    }
}
