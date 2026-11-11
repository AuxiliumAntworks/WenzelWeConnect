<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Regel-Erkennung für den Frachtmatriximport im Angebot („Matrix importieren“).
 * Nutzerentscheidungen 10.11.2026 (_manual/frachtmatrix-regel-erkennung.md): feste Regeln in PHP, ohne KI.
 * Greift nur, wenn kein bestehender Parser die Tabelle erkennt.
 *
 *   R1  Zonen ohne „Zone N“ werden von links nach rechts nummeriert.
 *   R2  Der Inhalt der Kopfzellen (auch mehrzeilig, auch über mehrere Kopfzeilen) ist die Zonenangabe.
 *   R3  Stehen die Staffeln im Kopf und die Ziele in den Zeilen, wird die Tabelle gedreht.
 *   R4  Staffeln ohne Einheit: Einheit aus dem Formular (gemeinsame Zeilenregel, FreightMatrixLayoutImport).
 *   R5  Titel, Eckfeld, Fußzeilen und Sammelüberschriften wie „PLZ“ werden nicht importiert.
 *   R6  Passt die Tabelle nicht, gibt es eine verständliche Meldung statt eines Ergebnisses.
 *   Zeilen mit verschiedenen Lademitteln ohne Menge: nur die Zeile zum gewählten Lademittel.
 *
 * Die Bedeutung bestimmen Formular (Preisbasis, Zonenangaben, Lademittel) und die gemeinsame
 * Prüfung FreightMatrixLayoutImport; diese Klasse ermittelt nur die Lage und normalisiert die Tabelle.
 * Preise werden unverändert als Zelltext übernommen und dort geprüft.
 */
final class FreightMatrixRuleRecognizer
{
    private const GENERIC_HEADER = '/^(?:PLZ|Postleitzahl(?:en)?|Zonen?|Ziel(?:e|gebiete?)?|Regionen?|Empfänger|Bundesl(?:and|änder))\.?:?$/iuD';
    private const PRICE = '/^(?:€|EUR)?\s*-?(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?\s*(?:€|EUR)?$/iuD';
    private const PLACEHOLDER = '/^[-–—]$/uD';

    /** @var array<int,array<int,string>> */
    private array $cells = [];
    /** @var list<string> */
    private array $notes = [];
    /** @var array<string,string> Zellverweis der normalisierten Tabelle → Excel-Bezug der Quelle */
    private array $sourceRef = [];
    /** @var array<int,string> Zeile der normalisierten Tabelle → Beschreibung der Quellzeile */
    private array $sourceRow = [];

    /**
     * @param array{code?:string,name?:string,short_label?:string} $loadUnit gewähltes Lademittel aus dem Formular
     * @param string $zoneKind 'postal'|'text'|'none' aus dem Formular; leer = bestehende Regel (alle PLZ → PLZ, sonst Freitext)
     * @return array{applicable:bool,ok:bool,result:?array,errors:list<string>,notes:list<string>,canonical:string,zone_kind:string,transposed:bool}
     */
    public static function recognize(string $input, string $basis, string $zoneKind, array $loadUnit): array
    {
        return (new self())->run($input, $basis, $zoneKind, $loadUnit);
    }

    private function run(string $input, string $basis, string $zoneKind, array $loadUnit): array
    {
        try { $grid = new FreightMatrixAiGrid($input); }
        catch (RuntimeException $e) { return $this->outcome(false, [$e->getMessage()]); }
        $this->cells = $grid->cells;

        // Preisbereich: längster zusammenhängender Block von Zeilen mit Preisen.
        $counts = [];
        for ($r = 1; $r <= $grid->rowCount; $r++) {
            $counts[$r] = 0;
            for ($c = 1; $c <= $grid->columnCount; $c++) { if ($this->isPrice($this->text($r, $c))) { $counts[$r]++; } }
        }
        $max = $counts ? max($counts) : 0;
        if ($max === 0) { return $this->outcome(false, ['Keine Preise erkannt.']); }
        $threshold = max(1, (int)ceil($max / 2));
        $runs = [];
        $start = null;
        for ($r = 1; $r <= $grid->rowCount + 1; $r++) {
            $isData = ($counts[$r] ?? 0) >= $threshold;
            if ($isData && $start === null) { $start = $r; }
            if (!$isData && $start !== null) { $runs[] = [$start, $r - 1]; $start = null; }
        }
        usort($runs, static fn(array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));
        [$top, $bottom] = $runs[0];
        foreach (array_slice($runs, 1) as [$from, $to]) {
            if ($to - $from >= 1) {
                return $this->outcome(true, ['Die Tabelle enthält mehrere Preisbereiche (Zeilen '.$top.'–'.$bottom.' und '.$from.'–'.$to.'). Bitte jeden Bereich einzeln importieren.']);
            }
        }
        $dataRows = range($top, $bottom);

        // Preisspalten: überwiegend Beträge; führende reine Ganzzahl-Spalten sind Zeilenbezeichnungen (z. B. „50“ kg, „1“ Pal.).
        $priceColumns = [];
        for ($c = 1; $c <= $grid->columnCount; $c++) {
            $hits = $filled = 0;
            foreach ($dataRows as $r) {
                $t = $this->text($r, $c);
                if ($t === '') { continue; }
                $filled++;
                if ($this->isPrice($t) || preg_match(self::PLACEHOLDER, $t)) { $hits++; }
            }
            if ($filled > 0 && $hits >= (int)ceil(count($dataRows) / 2) && $hits / $filled >= 0.9) { $priceColumns[] = $c; }
        }
        while (count($priceColumns) > 1 && $this->isIntegerColumn($priceColumns[0], $dataRows)) { array_shift($priceColumns); }
        if (!$priceColumns) { return $this->outcome(false, ['Keine Preisspalten erkannt.']); }
        for ($i = 1; $i < count($priceColumns); $i++) {
            if ($priceColumns[$i] !== $priceColumns[$i - 1] + 1) {
                return $this->outcome(true, ['Die Preisspalten sind durch die Spalte '.self::column($priceColumns[$i - 1] + 1).' unterbrochen. Bitte die Tabelle ohne Zwischenspalten vorbereiten.']);
            }
        }
        $first = $priceColumns[0];
        $last = end($priceColumns);
        $labelColumns = [];
        for ($c = 1; $c < $first; $c++) {
            foreach ($dataRows as $r) { if ($this->text($r, $c) !== '') { $labelColumns[] = $c; break; } }
        }
        if (!$labelColumns) { return $this->outcome(true, ['Links der Preise fehlen die Zeilenbezeichnungen (z. B. „1 Pal.“, „bis 30 kg“ oder die Zonen).']); }
        for ($c = $last + 1; $c <= $grid->columnCount; $c++) {
            foreach ($dataRows as $r) { if ($this->text($r, $c) !== '') { $this->notes[] = 'Spalte '.self::column($c).' rechts der Preise wurde nicht importiert.'; break; } }
        }
        $this->noteOutside($top, $bottom, $labelColumns, $priceColumns);

        // Kopfzeilen je Preisspalte (R2), Sammelüberschriften entfallen (R5).
        $headers = [];
        foreach ($priceColumns as $c) { $headers[$c] = $this->headerLines($c, $top); }
        $rowLabel = fn(int $r): string => trim(implode(' ', array_filter(array_map(fn(int $c): string => self::oneLine($this->text($r, $c)), $labelColumns), static fn(string $t): bool => $t !== '')));

        $tierHeader = true;
        foreach ($priceColumns as $c) {
            $joined = self::tierText(implode(' ', array_column($headers[$c], 't')));
            if ($joined === '' || !self::isTier($joined)) { $tierHeader = false; break; }
        }
        $tierRows = count(array_filter($dataRows, fn(int $r): bool => self::isTier(self::tierText($rowLabel($r)))));

        if ($tierHeader && $tierRows < (int)ceil(count($dataRows) / 2)) {
            // R3: Ziele in Zeilen, Staffeln im Kopf.
            if (count($labelColumns) > 1) {
                return $this->outcome(true, ['Ziele in Zeilen mit mehreren Bezeichnungsspalten (z. B. Land und Code) werden nicht erkannt. Bitte die Tabelle vorbereiten: je Ziel eine Spalte mit Zonen- oder PLZ-Angaben im Kopf und je Staffel eine Zeile (z. B. „bis 5 kg“, „1 Pal.“).']);
            }
            $labelColumn = $labelColumns[0];
            $this->noteHeaderCorner($top, $labelColumns);
            $zones = [];
            foreach ($dataRows as $r) {
                $lines = $this->lines($this->text($r, $labelColumn), $r, $labelColumn);
                $zones[] = ['lines'=>$lines, 'source'=>$r];
            }
            $tiers = [];
            foreach ($priceColumns as $c) {
                $tiers[] = ['label'=>self::tierText(implode(' ', array_column($headers[$c], 't'))), 'ref'=>self::column($c).implode('/', array_unique(array_column($headers[$c], 'r'))), 'prices'=>array_map(fn(int $r): array => ['t'=>$this->text($r, $c), 'ref'=>self::column($c).$r], $dataRows)];
            }
            return $this->finish($basis, $zoneKind, $zones, $tiers, true);
        }

        $this->noteHeaderCorner($top, $labelColumns);
        $zones = [];
        foreach ($priceColumns as $c) { $zones[] = ['lines'=>$headers[$c], 'source'=>$c]; }
        $tiers = [];
        foreach ($dataRows as $r) {
            $tiers[] = ['label'=>$rowLabel($r), 'ref'=>self::column($labelColumns[0]).$r, 'prices'=>array_map(fn(int $c): array => ['t'=>$this->text($r, $c), 'ref'=>self::column($c).$r], $priceColumns)];
        }
        if ($tierRows === 0) {
            // Zeilen mit Lademitteln ohne Menge (z. B. „Euro Pal“, „Container“): nur die Zeile zum gewählten Lademittel.
            $matches = array_values(array_filter($tiers, static fn(array $tier): bool => self::matchesLoadUnit($tier['label'], $loadUnit)));
            $unitName = trim((string)($loadUnit['name'] ?? $loadUnit['code'] ?? ''));
            if (count($matches) !== 1) {
                return $this->outcome(true, [(count($matches) === 0
                    ? 'Keine Zeile passt zum gewählten Lademittel „'.$unitName.'“'
                    : 'Mehrere Zeilen passen zum gewählten Lademittel „'.$unitName.'“')
                    .' (Zeilen: '.implode(', ', array_map(static fn(array $tier): string => '„'.$tier['label'].'“', $tiers)).'). Erwartet werden Zeilen wie „1 Pal.“ oder „bis 3 Pal.“ oder je Lademittel genau eine Zeile.']);
            }
            foreach ($tiers as $tier) {
                if ($tier !== $matches[0]) { $this->notes[] = 'Zeile „'.$tier['label'].'“ ('.$tier['ref'].') gehört zu einem anderen Lademittel und wurde nicht importiert.'; }
            }
            $short = trim((string)($loadUnit['short_label'] ?? '')) ?: $unitName;
            $matches[0]['label'] = '1 '.$short;
            $tiers = $matches;
        }
        return $this->finish($basis, $zoneKind, $zones, $tiers, false);
    }

    /** Normalisierte Tabelle aufbauen und mit der gemeinsamen Prüfung auswerten. */
    private function finish(string $basis, string $zoneKind, array $zones, array $tiers, bool $transposed): array
    {
        $allNumbered = $zones !== [] && !array_filter($zones, static fn(array $zone): bool => !isset($zone['lines'][0]) || !preg_match('/^(?:Zone|Z)\s*\d{1,3}$/iuD', $zone['lines'][0]['t']));
        foreach ($zones as $index => $zone) {
            if ($allNumbered) {
                preg_match('/(\d{1,3})$/', $zone['lines'][0]['t'], $m);
                $zones[$index]['number'] = (int)$m[1];
                $zones[$index]['lines'] = array_slice($zone['lines'], 1);
            } else {
                // R1: von links nach rechts (gedreht: von oben nach unten) nummerieren; vorhandene „Zone N“-Zeilen entfallen.
                $zones[$index]['number'] = $index + 1;
                $zones[$index]['lines'] = array_values(array_filter($zone['lines'], static fn(array $line): bool => !preg_match('/^(?:Zone|Z)\s*\d{1,3}$/iuD', $line['t'])));
            }
        }
        $all = array_merge(...array_map(static fn(array $zone): array => array_column($zone['lines'], 't'), $zones));
        if ($zoneKind === '') {
            // Bestehende Regel vom 09.11.2026: nur eindeutige PLZ → PLZ, sonst die ganze Tabelle als Freitext.
            $zoneKind = !$all ? 'none' : (array_filter($all, static fn(string $t): bool => !FreightMatrixZoneText::isPostal($t) || FreightMatrixZoneText::hasDescendingRange($t)) ? 'text' : 'postal');
        }

        $rows = [['']];
        $height = max(array_map(static fn(array $zone): int => count($zone['lines']), $zones));
        foreach ($zones as $zone) { $rows[0][] = 'Zone '.$zone['number']; }
        for ($i = 0; $i < $height; $i++) {
            $line = [''];
            foreach ($zones as $zone) { $line[] = $zone['lines'][$i]['t'] ?? ''; }
            $rows[] = $line;
        }
        foreach ($tiers as $tier) {
            $line = [$tier['label']];
            foreach ($tier['prices'] as $price) { $line[] = $price['t']; }
            $rows[] = $line;
        }
        $canonical = implode("\n", array_map(static fn(array $row): string => implode("\t", array_map([self::class, 'tsv'], $row)), $rows));

        $layout = ['zones'=>[], 'rows'=>[], 'prices'=>[]];
        foreach ($zones as $z => $zone) {
            $column = $z + 2;
            $cells = [];
            foreach ($zone['lines'] as $i => $line) { $cells[] = 'R'.($i + 2).'C'.$column; $this->sourceRef['R'.($i + 2).'C'.$column] = $line['ref']; }
            $layout['zones'][] = ['header'=>'R1C'.$column, 'cells'=>$cells];
        }
        foreach ($tiers as $t => $tier) {
            $r = $height + 2 + $t;
            $this->sourceRow[$r] = $tier['ref'];
            $this->sourceRef['R'.$r.'C1'] = $tier['ref'];
            $layout['rows'][] = ['label'=>['R'.$r.'C1'], 'hint'=>null];
            $prices = [];
            foreach ($tier['prices'] as $z => $price) {
                $id = 'R'.$r.'C'.($z + 2);
                $this->sourceRef[$id] = $price['ref'];
                $prices[] = trim($price['t']) === '' ? null : $id;
            }
            $layout['prices'][] = $prices;
        }
        try {
            $result = (new FreightMatrixLayoutImport(new FreightMatrixAiGrid($canonical)))->validate($layout, $basis, $zoneKind);
        } catch (Throwable $e) {
            return $this->outcome(true, [$e->getMessage()], $canonical, $zoneKind, $transposed);
        }
        if ($transposed) { array_unshift($this->notes, 'Die Tabelle wurde gedreht: Ziele aus den Zeilen sind Zonen, die Staffeln stammen aus dem Tabellenkopf.'); }
        if (empty($result['ok'])) {
            return $this->outcome(true, array_map([$this, 'sourceMessage'], (array)($result['errors'] ?? [])), $canonical, $zoneKind, $transposed);
        }
        $result['warnings'] = array_values(array_unique([...(array)($result['warnings'] ?? []), ...$this->notes]));
        $result['recognition'] = 'rules';
        return ['applicable'=>true, 'ok'=>true, 'result'=>$result, 'errors'=>[], 'notes'=>$this->notes, 'canonical'=>$canonical, 'zone_kind'=>$zoneKind, 'transposed'=>$transposed];
    }

    private function outcome(bool $applicable, array $errors, string $canonical = '', string $zoneKind = '', bool $transposed = false): array
    {
        return ['applicable'=>$applicable, 'ok'=>false, 'result'=>null, 'errors'=>array_values($errors), 'notes'=>$this->notes, 'canonical'=>$canonical, 'zone_kind'=>$zoneKind, 'transposed'=>$transposed];
    }

    /** Fehlermeldungen der gemeinsamen Prüfung auf Zellen der Quelltabelle (Excel-Bezug) umschreiben. */
    private function sourceMessage(string $message): string
    {
        $message = preg_replace_callback('/R(\d+)C(\d+)/', fn(array $m): string => 'Zelle '.($this->sourceRef[$m[0]] ?? $m[0]), $message) ?? $message;
        return preg_replace_callback('/^R(\d+)(?=[:,])/', fn(array $m): string => 'Zeile '.($this->sourceRow[(int)$m[1]] ?? $m[0]), $message) ?? $message;
    }

    /** @return list<array{t:string,ref:string,r:int}> */
    private function headerLines(int $c, int $top): array
    {
        $lines = [];
        for ($r = 1; $r < $top; $r++) {
            foreach ($this->lines($this->text($r, $c), $r, $c) as $line) { $lines[] = $line; }
        }
        return $lines;
    }

    /** Zellinhalt in Zeilen; Sammelüberschriften wie „PLZ“ entfallen (R5). */
    private function lines(string $text, int $r, int $c): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $line)) ?? $line);
            if ($line === '') { continue; }
            if (preg_match(self::GENERIC_HEADER, $line)) { $this->notes[] = 'Überschrift „'.$line.'“ ('.self::column($c).$r.') wurde nicht als Zonenangabe übernommen.'; continue; }
            $out[] = ['t'=>$line, 'ref'=>self::column($c).$r, 'r'=>$r];
        }
        return $out;
    }

    private function noteHeaderCorner(int $top, array $labelColumns): void
    {
        foreach ($labelColumns as $c) {
            for ($r = 1; $r < $top; $r++) {
                $t = self::oneLine($this->text($r, $c));
                if ($t !== '') { $this->notes[] = 'Text „'.mb_strimwidth($t, 0, 60, '…').'“ ('.self::column($c).$r.') wurde nicht importiert; Land und Lademittel kommen aus dem Formular.'; }
            }
        }
    }

    private function noteOutside(int $top, int $bottom, array $labelColumns, array $priceColumns): void
    {
        foreach ($this->cells as $r => $row) {
            if ($r <= $bottom) { continue; }
            foreach ($row as $c => $t) {
                if (trim($t) !== '') { $this->notes[] = 'Text unter der Tabelle („'.mb_strimwidth(self::oneLine($t), 0, 60, '…').'“, '.self::column($c).$r.') wurde nicht importiert.'; break; }
            }
        }
        for ($r = 1; $r < $top; $r++) {
            foreach ($this->cells[$r] ?? [] as $c => $t) {
                if (trim($t) !== '' && !in_array($c, $labelColumns, true) && !in_array($c, $priceColumns, true)) { $this->notes[] = 'Text „'.mb_strimwidth(self::oneLine($t), 0, 60, '…').'“ ('.self::column($c).$r.') wurde nicht importiert.'; }
            }
        }
    }

    private function text(int $r, int $c): string
    {
        return trim((string)($this->cells[$r][$c] ?? ''));
    }

    private function isPrice(string $text): bool
    {
        $text = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $text));
        return $text !== '' && preg_match(self::PRICE, $text) === 1 && preg_match('/\d/', $text) === 1;
    }

    /** Spalte nur aus Ganzzahlen ohne Währung, aufsteigend: Mengen- oder Gewichtsangaben, keine Preise. */
    private function isIntegerColumn(int $c, array $rows): bool
    {
        $last = null;
        foreach ($rows as $r) {
            $t = $this->text($r, $c);
            if ($t === '') { continue; }
            if (!preg_match('/^\d{1,6}$/D', $t)) { return false; }
            if ($last !== null && (int)$t <= $last) { return false; }
            $last = (int)$t;
        }
        return $last !== null;
    }

    private static function isTier(string $label): bool
    {
        if ($label === '') { return false; }
        $rule = FreightMatrixRowRule::parse($label);
        return is_array($rule) && ($rule['kind'] !== 'quantity' || $rule['prefix'] !== '' || $rule['unit_kind'] !== 'none' || preg_match('/^\d+$/D', $label) === 1);
    }

    /** Staffeltext ohne Zusatz „(je IBC)“: Die Preisbasis legt das Formular fest. */
    private static function tierText(string $text): string
    {
        $text = preg_replace('/\(\s*(?:je|pro)\b[^)]*\)?/iu', ' ', $text) ?? $text;
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private static function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** Lademittel-Zeile („Euro Pal“) passt zum gewählten Lademittel (Code, Name oder Kurzbezeichnung). */
    public static function matchesLoadUnit(string $label, array $loadUnit): bool
    {
        $norm = static fn(string $t): string => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($t)) ?? '';
        $l = $norm($label);
        if (mb_strlen($l) < 2) { return false; }
        foreach (['code', 'name', 'short_label'] as $key) {
            $v = $norm((string)($loadUnit[$key] ?? ''));
            if ($v === '') { continue; }
            if ($l === $v) { return true; }
            if (mb_strlen($l) >= 4 && mb_strlen($v) >= 4 && (str_starts_with($v, $l) || str_contains($v, $l) || str_contains($l, $v))) { return true; }
        }
        return false;
    }

    private static function tsv(string $cell): string
    {
        return preg_match('/[\t\n\r"]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
    }

    private static function column(int $index): string
    {
        $name = '';
        while ($index > 0) { $index--; $name = chr(65 + $index % 26).$name; $index = intdiv($index, 26); }
        return $name;
    }
}
