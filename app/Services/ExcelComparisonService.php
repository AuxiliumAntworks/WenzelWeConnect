<?php
declare(strict_types=1);
namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use ZipArchive;

/** Read-only comparison. No extraction, formula evaluation, external requests or source storage. */
final class ExcelComparisonService
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;
    public const MAX_CELLS = 50000;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    public const SCOPE = 'Vergleich nach Blattname und Zellposition: Zellwerte, Datentypen und Formeln einschließlich gespeicherter Ergebnisse. Zahlen mit Excel-Genauigkeit (15 signifikante Stellen). Keine Neuberechnung. Formatierungen, Kommentare, Diagramme und Blattreihenfolge werden nicht verglichen. Datumswerte werden als gespeicherte Excel-Zahlen ausgegeben; das Datumssystem wird separat geprüft.';

    public function uploads(array $old, array $new): array
    {
        foreach (['Alte Datei' => $old, 'Neue Datei' => $new] as $label => $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException($label.': Upload fehlt oder wurde abgebrochen. Maximal 10 MB je Datei.');
            }
            if (!is_string($file['name'] ?? null) || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new InvalidArgumentException($label.': Bitte eine .xlsx-Datei ohne Makros verwenden.');
            }
            if (!is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
                throw new InvalidArgumentException($label.': Ungültiger Upload.');
            }
        }
        $report = $this->compare($old['tmp_name'], $new['tmp_name']);
        $report['old_name'] = mb_substr(basename(str_replace('\\', '/', $old['name'])), 0, 240);
        $report['new_name'] = mb_substr(basename(str_replace('\\', '/', $new['name'])), 0, 240);
        return $report;
    }

    public function compare(string $oldPath, string $newPath): array
    {
        $old = $this->read($oldPath);
        $new = $this->read($newPath);
        $changes = [];
        $counts = ['added' => 0, 'removed' => 0, 'changed' => 0, 'sheets_added' => 0, 'sheets_removed' => 0];
        $add = static function (string $sheet, string $cell, string $kind, string $before, string $after) use (&$changes): void {
            if (mb_strlen($before) > 32767 || mb_strlen($after) > 32767) { throw new InvalidArgumentException('Ein Zellinhalt ist zu lang für einen vollständigen Excel-Bericht.'); }
            $changes[] = ['sheet' => $sheet, 'cell' => $cell, 'kind' => $kind, 'old' => $before, 'new' => $after];
        };
        if ($old['date1904'] !== $new['date1904']) {
            $add('Arbeitsmappe', 'Datumssystem', 'Geändert', $old['date1904'] ? '1904' : '1900', $new['date1904'] ? '1904' : '1900');
        }
        $sheets = array_unique(array_merge(array_keys($old['sheets']), array_keys($new['sheets'])));
        foreach ($sheets as $sheet) {
            $before = $old['sheets'][$sheet] ?? [];
            $after = $new['sheets'][$sheet] ?? [];
            if (!array_key_exists($sheet, $old['sheets'])) {
                ++$counts['sheets_added'];
                $add((string)$sheet, '–', 'Blatt hinzugefügt', 'Nicht vorhanden', 'Vorhanden');
            } elseif (!array_key_exists($sheet, $new['sheets'])) {
                ++$counts['sheets_removed'];
                $add((string)$sheet, '–', 'Blatt entfernt', 'Vorhanden', 'Nicht vorhanden');
            }
            $cells = array_unique(array_merge(array_keys($before), array_keys($after)));
            usort($cells, static function (string $a, string $b): int {
                preg_match('/^([A-Z]+)([0-9]+)$/', $a, $am);
                preg_match('/^([A-Z]+)([0-9]+)$/', $b, $bm);
                return (int)$am[2] <=> (int)$bm[2] ?: self::column($am[1]) <=> self::column($bm[1]);
            });
            foreach ($cells as $cell) {
                $a = $before[$cell] ?? null;
                $b = $after[$cell] ?? null;
                if ($a === $b) { continue; }
                $key = $a === null ? 'added' : ($b === null ? 'removed' : 'changed');
                ++$counts[$key];
                $add((string)$sheet, $cell, ['added'=>'Hinzugefügt', 'removed'=>'Entfernt', 'changed'=>'Geändert'][$key], self::display($a), self::display($b));
            }
        }
        return ['changes' => $changes, 'counts' => $counts, 'old_sheets' => count($old['sheets']), 'new_sheets' => count($new['sheets'])];
    }

    private function read(string $path): array
    {
        if (!class_exists(ZipArchive::class)) { throw new InvalidArgumentException('Die PHP-Erweiterung ZipArchive ist nicht verfügbar.'); }
        $size = is_file($path) ? filesize($path) : false;
        if (!$size || $size > self::MAX_FILE_BYTES) { throw new InvalidArgumentException('Jede Excel-Datei darf höchstens 10 MB groß sein.'); }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) { throw new InvalidArgumentException('Die Datei ist keine lesbare .xlsx-Arbeitsmappe.'); }
        try {
            $total = 0; $entries = [];
            if ($zip->numFiles > 2000) { throw new InvalidArgumentException('Die Arbeitsmappe enthält zu viele Bestandteile (maximal 2.000).'); }
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) { throw new InvalidArgumentException('Beschädigtes Excel-Archiv.'); }
                $name = $stat['name'];
                $total += $stat['size'];
                if ($stat['size'] > 8 * 1024 * 1024 || $total > 32 * 1024 * 1024) { throw new InvalidArgumentException('Die entpackten Excel-Daten überschreiten die Grenze von 8 MB je Bestandteil oder 32 MB insgesamt.'); }
                if (isset($entries[$name]) || str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/') || !empty($stat['encryption_method'])) {
                    throw new InvalidArgumentException('Die Arbeitsmappe enthält unsichere, doppelte oder verschlüsselte Bestandteile.');
                }
                if (preg_match('~vbaProject|/activeX/|/embeddings/|macrosheets/~i', $name)) { throw new InvalidArgumentException('Arbeitsmappen mit Makros oder eingebetteten aktiven Inhalten werden nicht unterstützt.'); }
                $entries[$name] = true;
            }
            $types = $this->xml($zip, '[Content_Types].xml');
            if (stripos($types->saveXML(), 'macroEnabled') !== false) { throw new InvalidArgumentException('Excel-Dateien mit Makros werden nicht unterstützt.'); }
            $book = $this->xml($zip, 'xl/workbook.xml');
            $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
            $links = [];
            foreach ($rels->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship') as $rel) {
                $id = $rel->getAttribute('Id');
                if (isset($links[$id])) { throw new InvalidArgumentException('Doppelte Blattverknüpfung.'); }
                $links[$id] = $rel;
            }
            $shared = [];
            // Shared strings use their relationship target, not a guessed sheet filename.
            foreach ($links as $rel) {
                if ($rel->getAttribute('Type') === self::REL.'/sharedStrings') {
                    $strings = $this->xml($zip, $this->target($rel));
                    foreach ($strings->getElementsByTagNameNS(self::NS, 'si') as $item) {
                        if (count($shared) >= self::MAX_CELLS) { throw new InvalidArgumentException('Zu viele gemeinsame Excel-Texte (maximal 50.000).'); }
                        $shared[] = $this->richText($item);
                    }
                }
            }
            $xpath = new DOMXPath($book); $xpath->registerNamespace('s', self::NS);
            $sheetNodes = $xpath->query('/s:workbook/s:sheets/s:sheet');
            if (!$sheetNodes || $sheetNodes->length < 1 || $sheetNodes->length > 100) { throw new InvalidArgumentException('Die Datei muss 1 bis 100 Tabellenblätter im XLSX-Standardformat enthalten.'); }
            $sheets = []; $cellCount = 0; $textBytes = 0;
            foreach ($sheetNodes as $sheet) {
                $name = $sheet->getAttribute('name');
                $rel = $links[$sheet->getAttributeNS(self::REL, 'id')] ?? null;
                if ($name === '' || array_key_exists($name, $sheets) || !$rel || $rel->getAttribute('Type') !== self::REL.'/worksheet') {
                    throw new InvalidArgumentException('Blattnamen oder Blattverknüpfungen sind nicht eindeutig lesbar; reine Diagrammblätter werden nicht unterstützt.');
                }
                $doc = $this->xml($zip, $this->target($rel));
                if ($doc->documentElement?->localName !== 'worksheet' || $doc->documentElement?->namespaceURI !== self::NS) { throw new InvalidArgumentException('Ein Tabellenblatt enthält kein gültiges Worksheet.'); }
                $xp = new DOMXPath($doc); $xp->registerNamespace('s', self::NS);
                $nodes = $xp->query('/s:worksheet/s:sheetData/s:row/s:c');
                $cells = []; $seen = []; $masters = [];
                foreach ($nodes as $cell) {
                    if (++$cellCount > self::MAX_CELLS) { throw new InvalidArgumentException('Je Arbeitsmappe sind maximal 50.000 gespeicherte Zellen erlaubt.'); }
                    $ref = $cell->getAttribute('r');
                    if (!preg_match('/^([A-Z]{1,3})([1-9][0-9]{0,6})$/D', $ref, $m) || self::column($m[1]) > 16384 || (int)$m[2] > 1048576 || isset($seen[$ref])) {
                        throw new InvalidArgumentException('Das Tabellenblatt enthält ungültige oder doppelte Zellpositionen.');
                    }
                    $seen[$ref] = true;
                    $formula = $xp->query('s:f', $cell)->item(0);
                    if ($formula && $formula->getAttribute('t') === 'shared' && $formula->textContent !== '') {
                        $si = $formula->getAttribute('si');
                        if (isset($masters[$si])) { throw new InvalidArgumentException('Doppelte gemeinsame Formel.'); }
                        $masters[$si] = [$ref, $formula->textContent];
                    }
                }
                foreach ($nodes as $cell) {
                    $ref = $cell->getAttribute('r'); $type = $cell->getAttribute('t') ?: 'n';
                    $valueNode = $xp->query('s:v', $cell)->item(0);
                    $value = $valueNode?->textContent ?? '';
                    if ($type === 's') {
                        if (!ctype_digit($value) || !array_key_exists((int)$value, $shared)) { throw new InvalidArgumentException('Ein gemeinsamer Zelltext fehlt.'); }
                        $value = $shared[(int)$value]; $type = 'text';
                    } elseif ($type === 'inlineStr') {
                        $inline = $xp->query('s:is', $cell)->item(0);
                        $value = $inline instanceof DOMElement ? $this->richText($inline) : ''; $type = 'text';
                    } elseif ($type === 'str') { $type = 'text'; }
                    elseif (!in_array($type, ['n','b','e','d'], true)) { throw new InvalidArgumentException('Nicht unterstützter Excel-Zelltyp.'); }
                    if ($type === 'b' && !in_array($value, ['0', '1'], true)) { throw new InvalidArgumentException('Ungültiger Excel-Wahrheitswert.'); }
                    if ($type === 'n' && $value !== '') { $value = $this->number($value); }
                    $f = $xp->query('s:f', $cell)->item(0); $formula = '';
                    if ($f) {
                        $formula = $f->textContent;
                        $ft = $f->getAttribute('t');
                        if ($ft === 'shared') {
                            $master = $masters[$f->getAttribute('si')] ?? null;
                            if (!$master) { throw new InvalidArgumentException('Die gemeinsame Excel-Formel ist unvollständig.'); }
                            $formula = $this->shiftFormula($master[1], $master[0], $ref);
                        } elseif (!in_array($ft, ['', 'normal', 'array'], true)) { throw new InvalidArgumentException('Excel-Datentabellenformeln werden nicht unterstützt.'); }
                        if ($formula === '') { throw new InvalidArgumentException('Eine Excel-Formel ist leer.'); }
                        if ($ft === 'array') { $formula .= ' [Matrixbereich '.$f->getAttribute('ref').']'; }
                    }
                    $textBytes += strlen($value) + strlen($formula);
                    if ($textBytes > 4 * 1024 * 1024) { throw new InvalidArgumentException('Die aufgelösten Zellinhalte überschreiten 4 MB je Arbeitsmappe.'); }
                    if ($value === '' && !$f) { continue; } // Formatting-only cells equal absent cells.
                    $cells[$ref] = ['type'=>$type, 'value'=>$value, 'formula'=>$formula];
                }
                $sheets[$name] = $cells;
            }
            $pr = $xpath->query('/s:workbook/s:workbookPr')->item(0);
            return ['sheets'=>$sheets, 'date1904'=>$pr && in_array($pr->getAttribute('date1904'), ['1','true'], true)];
        } finally { $zip->close(); }
    }

    private function xml(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        if (!is_string($xml) || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) || str_contains($xml, "\0")) { throw new InvalidArgumentException('Ein Excel-XML-Bestandteil fehlt oder enthält nicht erlaubte Deklarationen.'); }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument();
            if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT) || $dom->doctype !== null) { throw new InvalidArgumentException('Die Excel-Datei enthält beschädigtes XML.'); }
            return $dom;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    private function target(DOMElement $rel): string
    {
        $target = $rel->getAttribute('Target');
        if ($rel->getAttribute('TargetMode') === 'External' || $target === '' || preg_match('~[\\\\:#?%]|(^|/)\.\.?(/|$)~', $target)) { throw new InvalidArgumentException('Die Arbeitsmappe enthält eine unzulässige interne Verknüpfung.'); }
        return str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
    }

    private function richText(DOMElement $element): string
    {
        $xp = new DOMXPath($element->ownerDocument); $xp->registerNamespace('s', self::NS);
        $value = '';
        foreach ($xp->query('s:t | s:r/s:t', $element) as $text) { $value .= $text->textContent; }
        return preg_replace_callback('/(?:_x[0-9A-Fa-f]{4}_)+/', static function ($match): string {
            preg_match_all('/_x([0-9A-Fa-f]{4})_/', $match[0], $codes);
            return mb_convert_encoding(pack('n*', ...array_map('hexdec', $codes[1])), 'UTF-8', 'UTF-16BE');
        }, $value);
    }

    private function number(string $value): string
    {
        if (!preg_match('/^([+-]?)([0-9]+)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]{1,4}))?$/D', $value, $m)) { throw new InvalidArgumentException('Ungültiger numerischer Excel-Zellwert.'); }
        $fraction = $m[3] ?? ''; $exponent = (int)($m[4] ?? 0) - strlen($fraction);
        $digits = ltrim($m[2].$fraction, '0');
        if ($digits === '') { return '0'; }
        // Excel numbers have 15 significant decimal digits. OOXML can include extra
        // binary floating-point serialization digits (e.g. 142.11000000000001).
        // Round the decimal coefficient directly, never by casting to PHP float;
        // this also preserves tiny values and avoids a blanket two-decimal tolerance.
        if (strlen($digits) > 15) {
            $roundUp = $digits[15] >= '5';
            $exponent += strlen($digits) - 15;
            $digits = substr($digits, 0, 15);
            if ($roundUp) {
                $index = strlen($digits) - 1;
                while ($index >= 0 && $digits[$index] === '9') {
                    $digits[$index--] = '0';
                }
                if ($index < 0) {
                    $digits = '1'.$digits;
                } else {
                    $digits[$index] = chr(ord($digits[$index]) + 1);
                }
            }
        }
        $trimmed = rtrim($digits, '0'); $exponent += strlen($digits) - strlen($trimmed);
        // Canonical decimal spelling for the normalized Excel value.
        if ($exponent >= 0 && strlen($trimmed) + $exponent <= 24) { return ($m[1] === '-' ? '-' : '').$trimmed.str_repeat('0', $exponent); }
        if ($exponent < 0 && $exponent >= -24) {
            $padded = str_pad($trimmed, -$exponent + 1, '0', STR_PAD_LEFT);
            return ($m[1] === '-' ? '-' : '').substr($padded, 0, $exponent).'.'.substr($padded, $exponent);
        }
        return ($m[1] === '-' ? '-' : '').$trimmed.'E'.$exponent;
    }

    private function shiftFormula(string $formula, string $origin, string $target): string
    {
        if ($origin === $target) { return $formula; }
        preg_match('/([A-Z]+)([0-9]+)/', $origin, $a); preg_match('/([A-Z]+)([0-9]+)/', $target, $b);
        $dx = self::column($b[1]) - self::column($a[1]); $dy = (int)$b[2] - (int)$a[2];
        // Preserve quoted strings, quoted sheet names and structured references verbatim.
        $parts = preg_split('/("(?:[^"]|"")*"|\'(?:[^\']|\'\')*\'|\[[^\]]*\])/', $formula, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) { continue; }
            $parts[$i] = preg_replace_callback('/(?<![A-Za-z0-9_.])([$]?)([A-Z]{1,3})([$]?)([1-9][0-9]*)(?![A-Za-z0-9_.(!])/i', static function ($m) use ($dx, $dy): string {
                $col = self::column(strtoupper($m[2])); if ($col > 16384) { return $m[0]; }
                $col += $m[1] === '$' ? 0 : $dx; $row = (int)$m[4] + ($m[3] === '$' ? 0 : $dy);
                if ($col < 1 || $col > 16384 || $row < 1 || $row > 1048576) { return '#REF!'; }
                $name = ''; while ($col > 0) { --$col; $name = chr(65 + $col % 26).$name; $col = intdiv($col, 26); }
                if (ctype_lower($m[2])) { $name = strtolower($name); }
                return $m[1].$name.$m[3].$row;
            }, $part);
            // Whole-column/row shared references require a full formula grammar; reject instead of silently miscomparing.
            if (preg_match('/(?:\$?[A-Z]{1,3}:\$?[A-Z]{1,3}|\$?[0-9]+:\$?[0-9]+)/i', $part)) {
                throw new InvalidArgumentException('Eine gemeinsame Formel verwendet ganze Zeilen oder Spalten. Bitte die Datei mit einzeln gespeicherten Formeln exportieren.');
            }
        }
        return implode('', $parts);
    }

    private static function column(string $name): int
    {
        $value = 0; foreach (str_split($name) as $letter) { $value = $value * 26 + ord($letter) - 64; } return $value;
    }

    private static function display(?array $cell): string
    {
        if ($cell === null) { return '∅ (leer)'; }
        $type = ['n'=>'Zahl', 'text'=>'Text', 'b'=>'Wahrheitswert', 'e'=>'Excel-Fehler', 'd'=>'Datum'][$cell['type']];
        $value = $cell['type'] === 'text' ? json_encode($cell['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $cell['value'];
        if ($cell['type'] === 'n') { $value = str_replace('.', ',', $value); }
        return ($cell['formula'] !== '' ? 'Formel: ='.$cell['formula']."\nGespeichertes Ergebnis: " : '').$type.': '.$value;
    }
}
