<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Gemeinsame Prüfung des Frachtmatriximports (Nutzerauftrag 09.11.2026, Konzept
 * _docs/frachtmatrix-import-vereinheitlichung-konzept.md, Schritt 2).
 *
 * Eingabe ist nur die Lage der Werte: Zellverweise („R3C2“) für Zonenköpfe, Zonenangaben,
 * Zeilenbezeichnungen, Hinweise und Preise. Die Bedeutung kommt ausschließlich aus dem
 * Formular (Preisbasis, Zonenangaben) und der gemeinsamen Zeilenregel. Werte werden nur
 * aus dem Raster gelesen, nie aus der Lagebeschreibung übernommen.
 *
 * Ergebnis ist ein Importergebnis im bestehenden Format von FreightMatrixImportSelection,
 * damit Vorschau und Speicherung (FreightMatrixImportService) unverändert bleiben.
 *
 * Umfang dieses Pakets: Zonen als Spalten. Zielorte/Länder als Zeilen, Zonenblöcke,
 * Bund-/Pakettarif und Fracht/Maut laufen weiter über die bestehenden Wege.
 *
 * Lagebeschreibung:
 *   zones:   [{header: "R1C2"|null, cells: ["R2C2", …]}, …]   Quellreihenfolge
 *   rows:    [{label: ["R5C1"(, "R5C2")], hint: "R5C9"|null}, …]
 *   prices:  [["R5C2", "R5C3"|null, …], …]                  je Zeile ein Eintrag je Zone
 *   ignored: [{cells: "R10C1:R14C7", reason: "…"}, …]        bewusst nicht importierte Zellen
 */
final class FreightMatrixLayoutImport
{
    public const BASES = ['FP', 'VP', 'PP', 'GW'];
    public const ZONE_KINDS = ['postal', 'text', 'none'];

    private array $errors = [];
    private array $warnings = [];
    private array $used = [];
    private array $ignored = [];

    public function __construct(private readonly FreightMatrixAiGrid $grid) {}

    public function validate(array $layout, string $basis, string $zoneKind): array
    {
        $this->errors = $this->warnings = $this->used = $this->ignored = [];
        if (!in_array($basis, self::BASES, true)) {
            throw new RuntimeException('Bitte Palettenpreise, Sendungspreise, Paketpreise oder Gewichtsabhängige Frachtmatrix auswählen.', 422);
        }
        if (!in_array($zoneKind, self::ZONE_KINDS, true)) {
            throw new RuntimeException('Bitte bei „Zonenangaben“ PLZ, Freitext oder „keine Zonenangaben“ auswählen.', 422);
        }
        $zonesIn = is_array($layout['zones'] ?? null) ? array_values($layout['zones']) : [];
        $rowsIn = is_array($layout['rows'] ?? null) ? array_values($layout['rows']) : [];
        $pricesIn = is_array($layout['prices'] ?? null) ? array_values($layout['prices']) : [];
        if (!$zonesIn || count($zonesIn) > 100) { return $this->failed('Erwartet werden 1 bis 100 Zonen.'); }
        if (!$rowsIn || count($rowsIn) > 500) { return $this->failed('Erwartet werden 1 bis 500 Preiszeilen.'); }
        foreach ((array)($layout['ignored'] ?? []) as $entry) {
            foreach ($this->range((string)($entry['cells'] ?? '')) as $key) { $this->ignored[$key] = true; }
        }

        [$zoneNumbers, $zoneColumns, $zoneCells, $headerRow] = $this->zones($zonesIn, $zoneKind);
        if ($this->errors) { return $this->result($basis, []); }
        $parsedRows = $this->rows($rowsIn, $headerRow, $zoneCells);
        if ($this->errors) { return $this->result($basis, []); }
        $prices = $this->prices($pricesIn, $parsedRows, $zoneNumbers, $zoneColumns);
        if ($this->errors) { return $this->result($basis, []); }
        $this->unassigned($zoneColumns, $zoneCells, $headerRow, $parsedRows, $prices);

        $result = $this->build($basis, $zoneKind, $zoneNumbers, $zoneCells, $parsedRows, $prices);
        return $result;
    }

    /** @return array{0:list<int>,1:array<int,int>,2:array<int,list<array{r:int,c:int,t:string}>>,3:int} */
    private function zones(array $zonesIn, string $zoneKind): array
    {
        $numbers = $columns = $cells = [];
        $headerRow = 0;
        $numbered = null;
        $lastCellColumn = 0;
        foreach ($zonesIn as $index => $zone) {
            $header = $zone['header'] ?? null;
            $headerCell = $header === null ? null : $this->cell((string)$header, 'Zonenkopf '.($index + 1));
            $number = $index + 1;
            if ($headerCell !== null) {
                $headerText = trim($headerCell['t']);
                $hasNumber = preg_match('/^(?:Zone|Z)\s*([1-9]\d{0,2})\s*:?$/iuD', $headerText, $match) === 1;
                if ($numbered !== null && $numbered !== $hasNumber) { $this->errors[] = 'Zonenköpfe müssen entweder alle oder keine Zonennummer tragen (R'.$headerCell['r'].'C'.$headerCell['c'].').'; }
                $numbered = $hasNumber;
                if ($hasNumber) { $number = (int)$match[1]; }
                if ($headerRow !== 0 && $headerCell['r'] !== $headerRow) { $this->errors[] = 'Alle Zonenköpfe müssen in derselben Zeile stehen (R'.$headerCell['r'].'C'.$headerCell['c'].').'; }
                $headerRow = $headerCell['r'];
            } elseif ($numbered === true) {
                $this->errors[] = 'Zone '.($index + 1).': Zonenkopf fehlt.';
            }
            if (in_array($number, $numbers, true) || ($numbers && $number <= max($numbers))) {
                $this->errors[] = 'Zone '.$number.': Zonennummern müssen eindeutig und aufsteigend sein.';
            }
            $zoneCellList = [];
            $cellColumn = null;
            $lastRow = $headerCell['r'] ?? 0;
            foreach ((array)($zone['cells'] ?? []) as $id) {
                $cell = $this->cell((string)$id, 'Zonenangabe Zone '.$number);
                if ($cell === null) { continue; }
                if (trim($cell['t']) === '') { $this->errors[] = 'Zone '.$number.': Zonenangabe R'.$cell['r'].'C'.$cell['c'].' ist leer.'; continue; }
                if ($cellColumn !== null && $cell['c'] !== $cellColumn) { $this->errors[] = 'Zone '.$number.': Zonenangaben müssen in einer Spalte stehen (R'.$cell['r'].'C'.$cell['c'].').'; }
                if ($cell['r'] <= $lastRow) { $this->errors[] = 'Zone '.$number.': Zonenangaben müssen unter dem Zonenkopf und in Quellreihenfolge stehen (R'.$cell['r'].'C'.$cell['c'].').'; }
                $cellColumn ??= $cell['c'];
                $lastRow = $cell['r'];
                $zoneCellList[] = $cell;
            }
            if ($cellColumn !== null) {
                // Bestätigte Quellform: der PLZ-Block darf gegenüber den Zonenköpfen versetzt sein, bleibt aber je Zone eine Spalte in Quellreihenfolge.
                if ($cellColumn <= $lastCellColumn) { $this->errors[] = 'Zone '.$number.': Die Spalten der Zonenangaben müssen in Zonenreihenfolge stehen.'; }
                $lastCellColumn = $cellColumn;
            }
            $column = $headerCell['c'] ?? $cellColumn;
            if ($column === null) { $this->errors[] = 'Zone '.$number.': Weder Zonenkopf noch Zonenangabe angegeben.'; continue; }
            if ($zoneKind === 'none' && $zoneCellList) { $this->errors[] = 'Zone '.$number.': Unter „keine Zonenangaben“ darf unter dem Zonenkopf nichts stehen (R'.$zoneCellList[0]['r'].'C'.$zoneCellList[0]['c'].').'; }
            if ($zoneKind !== 'none' && !$zoneCellList) { $this->errors[] = 'Zone '.$number.': Die Zonenangabe fehlt ('.($zoneKind === 'postal' ? 'PLZ' : 'Freitext').').'; }
            if ($zoneKind === 'postal') {
                foreach ($zoneCellList as $cell) {
                    if (!FreightMatrixZoneText::isPostal($cell['t']) || FreightMatrixZoneText::hasDescendingRange($cell['t'])) {
                        $this->errors[] = 'Zone '.$number.', R'.$cell['r'].'C'.$cell['c'].': „'.trim($cell['t']).'“ ist keine eindeutige PLZ.';
                    }
                }
            }
            if ($zoneKind === 'text') {
                foreach ($zoneCellList as $cell) {
                    if (!FreightMatrixZoneText::validLabel(FreightMatrixZoneText::label($cell['t']))) {
                        $this->errors[] = 'Zone '.$number.', R'.$cell['r'].'C'.$cell['c'].': Zonenbezeichnung ist ungültig (1 bis 120 Zeichen, ohne spitze Klammern).';
                    }
                }
            }
            $numbers[] = $number;
            $columns[$number] = $column;
            $cells[$number] = $zoneCellList;
        }
        if ($zoneKind === 'postal' && !$this->errors) { $this->overlaps($cells); }
        if ($zoneKind === 'none' && count($numbers) > 1 && !array_filter($zonesIn, static fn($zone): bool => ($zone['header'] ?? null) !== null)) {
            $this->errors[] = 'Ohne Zonenangaben benötigt jede Zone einen Zonenkopf.';
        }
        $firstZoneRow = $headerRow;
        foreach ($cells as $list) { foreach ($list as $cell) { $firstZoneRow = max($firstZoneRow, $cell['r']); } }
        return [$numbers, $columns, $cells, $firstZoneRow];
    }

    /** PLZ-Bereiche verschiedener Zonen dürfen sich nicht überschneiden. */
    private function overlaps(array $cells): void
    {
        $ranges = [];
        foreach ($cells as $zone => $list) {
            foreach ($list as $cell) {
                foreach (ZoneModelService::parsePostalCodeCell(self::postalText($cell['t'])) as $range) {
                    foreach ($ranges as $previous) {
                        if ($previous['zone'] !== $zone && self::overlap($previous, $range)) {
                            $this->errors[] = 'PLZ-Bereiche von Zone '.$previous['zone'].' und Zone '.$zone.' überschneiden sich (R'.$cell['r'].'C'.$cell['c'].').';
                            return;
                        }
                    }
                    $ranges[] = $range + ['zone'=>$zone];
                }
            }
        }
    }

    private static function overlap(array $a, array $b): bool
    {
        $width = max(strlen((string)$a['from']), strlen((string)$a['to']), strlen((string)$b['from']), strlen((string)$b['to']));
        return strcmp(str_pad((string)$a['from'], $width, '0'), str_pad((string)$b['to'], $width, '9')) <= 0
            && strcmp(str_pad((string)$b['from'], $width, '0'), str_pad((string)$a['to'], $width, '9')) <= 0;
    }

    private static function postalText(string $text): string
    {
        return trim(preg_replace('/(?<![\p{L}])PLZ\.?\s*/iu', '', ZoneModelService::cleanCell($text)) ?? $text);
    }

    /** @return list<array{r:int,label:string,cells:list<array>,hint:string,rule:array}> */
    private function rows(array $rowsIn, int $lastZoneRow, array $zoneCells): array
    {
        $rows = [];
        $lastRow = $lastZoneRow;
        foreach ($rowsIn as $index => $row) {
            $labelCells = [];
            foreach ((array)($row['label'] ?? []) as $id) {
                $cell = $this->cell((string)$id, 'Zeilenbezeichnung '.($index + 1));
                if ($cell !== null) { $labelCells[] = $cell; }
            }
            if (!$labelCells || count($labelCells) > 2) { $this->errors[] = 'Preiszeile '.($index + 1).': Erwartet werden eine oder zwei Zellen als Zeilenbezeichnung.'; continue; }
            $r = $labelCells[0]['r'];
            foreach ($labelCells as $cell) { if ($cell['r'] !== $r) { $this->errors[] = 'Preiszeile '.($index + 1).': Die Zeilenbezeichnung muss in einer Zeile stehen.'; } }
            if ($r <= $lastRow) { $this->errors[] = 'R'.$r.': Preiszeilen müssen unter den Zonenangaben und in Quellreihenfolge stehen.'; }
            $lastRow = $r;
            $label = trim(implode(' ', array_map(static fn(array $cell): string => trim($cell['t']), $labelCells)));
            $rule = FreightMatrixRowRule::parse($label);
            if (is_string($rule)) { $this->errors[] = 'R'.$r.': '.$rule; continue; }
            $hint = '';
            if (($row['hint'] ?? null) !== null) {
                $cell = $this->cell((string)$row['hint'], 'Hinweis R'.$r);
                if ($cell !== null) {
                    if ($cell['r'] !== $r) { $this->errors[] = 'R'.$r.': Der Hinweis muss in derselben Zeile stehen.'; }
                    $hint = FreightMatrixRowHint::clean($cell['t']);
                    if (($message = FreightMatrixRowHint::error($cell['t'])) !== null) { $this->errors[] = 'R'.$r.': '.$message; }
                }
            }
            $rows[] = ['r'=>$r, 'label'=>$label, 'cells'=>$labelCells, 'hint'=>$hint, 'rule'=>$rule];
        }
        return $rows;
    }

    /** @return list<array<int,?float>> */
    private function prices(array $pricesIn, array $rows, array $zoneNumbers, array $zoneColumns): array
    {
        if (count($pricesIn) !== count($rows)) { $this->errors[] = 'Für jede Preiszeile wird genau eine Preisreihe benötigt.'; return []; }
        $result = [];
        foreach ($rows as $index => $row) {
            $line = is_array($pricesIn[$index]) ? array_values($pricesIn[$index]) : [];
            if (count($line) !== count($zoneNumbers)) { $this->errors[] = 'R'.$row['r'].': Erwartet wird je Zone genau ein Preisfeld.'; continue; }
            $prices = [];
            foreach ($zoneNumbers as $offset => $zone) {
                $id = $line[$offset];
                if ($id === null) {
                    $text = (string)($this->grid->cells[$row['r']][$zoneColumns[$zone]] ?? '');
                    if (trim($text) !== '') { $this->errors[] = 'R'.$row['r'].', Zone '.$zone.': Das Preisfeld ist belegt, aber nicht zugeordnet.'; }
                    $prices[$zone] = null;
                    continue;
                }
                $cell = $this->cell((string)$id, 'Preis R'.$row['r'].' Zone '.$zone);
                if ($cell === null) { continue; }
                if ($cell['r'] !== $row['r'] || $cell['c'] !== $zoneColumns[$zone]) {
                    $this->errors[] = 'Preis R'.$cell['r'].'C'.$cell['c'].' liegt nicht am Schnittpunkt von Zeile R'.$row['r'].' und Zone '.$zone.'.';
                    continue;
                }
                $prices[$zone] = $this->price($cell);
            }
            $result[] = $prices;
        }
        return $result;
    }

    private function price(array $cell): ?float
    {
        $text = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $cell['t']));
        if ($text === '' || in_array($text, ['-', '–', '—'], true)) { return null; }
        $number = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $text) ?? '');
        if (preg_match('/^-?\d{1,3}\.\d{3}$/D', $number)) {
            $this->errors[] = 'R'.$cell['r'].'C'.$cell['c'].': Mehrdeutiger Betrag „'.$text.'“. Bitte Dezimalstellen ausdrücklich angeben.';
            return null;
        }
        if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/D', $number)) {
            $this->errors[] = 'R'.$cell['r'].'C'.$cell['c'].': Ungültiger Betrag „'.$text.'“.';
            return null;
        }
        if (!str_contains($number, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/D', $number)) { $number = str_replace(['.', ' '], '', $number); }
        $value = FreightMatrixParser::parsePrice(str_replace(' ', '', $number));
        if ($value === null || abs($value) > 99999999.99) {
            $this->errors[] = 'R'.$cell['r'].'C'.$cell['c'].': Betrag liegt außerhalb des zulässigen Bereichs.';
            return null;
        }
        return $value;
    }

    /** Jede Zahl im Tabellenbereich muss zugeordnet oder ausdrücklich als nicht importiert gekennzeichnet sein. */
    private function unassigned(array $zoneColumns, array $zoneCells, int $lastZoneRow, array $rows, array $prices): void
    {
        $rowsUsed = array_column($rows, 'r');
        $columns = array_values($zoneColumns);
        foreach ($rows as $row) { foreach ($row['cells'] as $cell) { $columns[] = $cell['c']; } }
        foreach ($zoneCells as $list) { foreach ($list as $cell) { $columns[] = $cell['c']; } }
        $top = min(array_merge([$lastZoneRow], ...array_map(static fn(array $list): array => array_column($list, 'r'), array_values($zoneCells))));
        foreach ($this->used as $key => $_) { [$r] = array_map('intval', explode(':', $key)); $top = min($top, $r); }
        $bottom = max($rowsUsed);
        $left = min($columns);
        $right = max($columns);
        $firstRow = min($rowsUsed);
        foreach ($this->grid->grid as $cell) {
            if ($cell['r'] < $top || $cell['r'] > $bottom || $cell['c'] < $left || $cell['c'] > $right) { continue; }
            $key = $cell['r'].':'.$cell['c'];
            if (isset($this->used[$key]) || isset($this->ignored[$key])) { continue; }
            $text = trim($cell['t']);
            // Trennzeilen eingefügter Markdown-Tabellen sind keine Daten.
            if (preg_match('/^:?-{3,}:?$/D', $text)) { continue; }
            if (preg_match('/\d/u', $text)) {
                $this->errors[] = 'Nicht zugeordnete Zahl in R'.$cell['r'].'C'.$cell['c'].': „'.$text.'“. Bitte zuordnen oder als nicht importiert kennzeichnen.';
            } elseif ($cell['r'] < $firstRow && $cell['r'] > $top && in_array($cell['c'], array_values($zoneColumns), true)) {
                // Freitext unter einem Zonenkopf ohne Zuordnung würde eine Zonenbezeichnung unbemerkt verkürzen.
                $this->errors[] = 'Nicht zugeordnete Zonenangabe in R'.$cell['r'].'C'.$cell['c'].': „'.$text.'“.';
            }
        }
    }

    private function build(string $basis, string $zoneKind, array $zoneNumbers, array $zoneCells, array $rows, array $prices): array
    {
        $rules = array_column($rows, 'rule');
        $kg = array_filter($rules, static fn(array $rule): bool => $rule['unit_kind'] === 'kg');
        $ldm = array_filter($rules, static fn(array $rule): bool => $rule['unit_kind'] === 'ldm');
        $tiers = array_filter($rules, static fn(array $rule): bool => $rule['prefix'] !== '' || $rule['kind'] === 'full_load');

        if (in_array($basis, ['PP', 'GW'], true)) {
            $built = $this->weightRows($basis, $rows, $prices);
            $schema = $basis === 'PP' ? 'parcel_weight_zones' : ($zoneKind === 'text' ? 'freight_weight_text_zones' : 'freight_weight_zones');
            $metadata = $basis === 'PP' ? ['is_parcel_shipping'=>1, 'preis'=>'Paketpreise je Paket und Gewichtsstaffel'] : ['preis'=>'Gesamtpreis je Sendung und Gewichtsstaffel'];
        } elseif ($kg) {
            $built = $this->palletWeightRows($basis, $zoneKind, $rows, $prices);
            $schema = 'pallet_weight_text_zones';
            $metadata = ['preis'=>'Preis je Lademittel und Gewichtsstaffel'];
        } elseif ($ldm) {
            $built = $this->loadingMeterRows($basis, $rows, $prices);
            $schema = 'loading_measure';
            $metadata = ['row_unit_label'=>'LDM', 'preis'=>$basis === 'FP' ? 'Palettenpreise' : 'Sendungspreise; unverändert je Sendung'];
        } elseif ($tiers) {
            [$built, $tierUnit] = $this->tierRows($basis, $zoneKind, $rows, $prices);
            $schema = $zoneKind === 'text' ? 'pallet_tier_text_zones' : 'pallet_tier_postal_zones';
            $metadata = ['preis'=>$basis === 'FP' ? 'Palettenpreise' : 'Gesamtpreise je Sendung / Palettenstaffel'] + ($tierUnit !== null ? ['tier_unit'=>$tierUnit] : []);
        } else {
            $built = $this->quantityRows($basis, $rows, $prices);
            $schema = 'simple_country_zones';
            $metadata = ['preis'=>$basis === 'FP' ? 'Palettenpreise' : 'Sendungspreise; unverändert je Sendung'];
        }
        if ($zoneKind === 'postal') {
            $height = max(array_map('count', $zoneCells));
            $plzRows = [];
            for ($i = 0; $i < $height; $i++) {
                $plzRows[] = array_map(static fn(int $zone): string => isset($zoneCells[$zone][$i]) ? self::postalText($zoneCells[$zone][$i]['t']) : '', $zoneNumbers);
            }
            $metadata['plz_rows'] = $plzRows;
        } elseif ($zoneKind === 'none') {
            // Wie der bestehende Paketimport ohne Geografie: leerer PLZ-Block, kein erfundener Bereich.
            $metadata['plz_rows'] = [];
        }
        $labels = [];
        if ($zoneKind === 'text') {
            // Nutzerentscheidung 09.11.2026: Zeilen einer Zone werden mit Komma verbunden.
            foreach ($zoneNumbers as $zone) {
                // 10.11.2026: auch Zeilenumbrüche innerhalb einer Zelle werden mit „, “ verbunden.
                $label = implode(', ', array_map(static fn(array $cell): string => FreightMatrixZoneText::label($cell['t']), $zoneCells[$zone]));
                if (!FreightMatrixZoneText::validLabel($label)) { $this->errors[] = 'Zone '.$zone.': Zonenbezeichnung ist länger als 120 Zeichen.'; }
                $labels[$zone] = $label;
            }
        }
        if ($labels && in_array($schema, FreightMatrixZoneText::SCHEMAS, true)) {
            // Diese Schemata gelten bereits als Textzonen; Kennzeichnung wie im bestehenden Import.
            $metadata['zone_labels'] = $labels;
            $labels = [];
        }
        $result = $this->result($basis, $built, $schema, $zoneNumbers, $metadata);
        return $labels ? FreightMatrixZoneText::apply($result, $labels) : $result;
    }

    /** PP/GW: Gewichtsobergrenzen; ohne Einheit gilt kg. */
    private function weightRows(string $basis, array $rows, array $prices): array
    {
        $built = [];
        $last = 0.0;
        $additionalSeen = false;
        foreach ($rows as $index => $row) {
            $rule = $row['rule'];
            if ($additionalSeen) { $this->errors[] = 'R'.$row['r'].': „je weitere 100 kg“ darf nur einmal am Ende stehen.'; }
            if ($rule['kind'] === 'additional_100kg') {
                if ($basis !== 'GW' || $index === 0) { $this->errors[] = 'R'.$row['r'].': „je weitere 100 kg“ ist nur am Ende einer gewichtsabhängigen Frachtmatrix zulässig.'; }
                $additionalSeen = true;
                $built[] = $this->row($row, $prices[$index], 'je weitere 100 kg', 1, 'FP', ['is_additional_weight'=>true, 'row_key'=>'je weitere 100 kg']);
                continue;
            }
            if ($rule['kind'] !== 'quantity' || !in_array($rule['unit_kind'], ['kg', 'none'], true) || $rule['prefix'] === 'ab'
                || ($rule['subject'] !== '' && $basis === 'PP')) {
                $this->errors[] = 'R'.$row['r'].': „'.$row['label'].'“ ist keine Gewichtsstaffel. Bei '.($basis === 'PP' ? 'Paketpreisen' : 'einer gewichtsabhängigen Frachtmatrix').' werden Zeilen wie „bis 30 kg“ erwartet.';
                continue;
            }
            $weight = (float)$rule['value'];
            if ($weight <= $last) { $this->errors[] = 'R'.$row['r'].': Gewichtsgrenzen müssen eindeutig und aufsteigend sein.'; }
            $last = $weight;
            $built[] = $this->row($row, $prices[$index], 'bis '.FreightMatrixRowRule::format($weight).' kg', 1, 'FP', ['weight_to_kg'=>$weight]);
        }
        $this->requirePrices($rows, $prices);
        return $built;
    }

    /** FP mit „Lademittel – N kg“: Preis je Lademittel mit Gewichtsgrenze (bisher nur mit Textzonen). */
    private function palletWeightRows(string $basis, string $zoneKind, array $rows, array $prices): array
    {
        if ($basis !== 'FP') { $this->errors[] = 'Gewichtsstaffeln je Lademittel sind nur mit „Palettenpreise“ zulässig. Für Sendungspreise je Gewicht bitte „Gewichtsabhängige Frachtmatrix“ wählen.'; return []; }
        if ($zoneKind !== 'text') { $this->errors[] = 'Gewichtsstaffeln je Lademittel werden bisher nur mit Freitextzonen gespeichert.'; return []; }
        $built = [];
        $last = 0.0;
        $subject = null;
        foreach ($rows as $index => $row) {
            $rule = $row['rule'];
            if ($rule['unit_kind'] !== 'kg' || $rule['subject'] === '' || $rule['prefix'] === 'ab') {
                $this->errors[] = 'R'.$row['r'].': Erwartet wird eine Gewichtsstaffel je Lademittel wie „EWP - 100 kg“.';
                continue;
            }
            if ($subject !== null && mb_strtolower($subject) !== mb_strtolower($rule['subject'])) { $this->errors[] = 'R'.$row['r'].': Eine Tabelle darf nur ein Lademittel enthalten.'; }
            $subject ??= $rule['subject'];
            $weight = (float)$rule['value'];
            if ($weight <= $last) { $this->errors[] = 'R'.$row['r'].': Gewichtsgrenzen müssen eindeutig und aufsteigend sein.'; }
            $last = $weight;
            $built[] = $this->row($row, $prices[$index], 'bis '.FreightMatrixRowRule::format($weight).' kg', 1, 'FP', ['weight_to_kg'=>$weight, 'info'=>$rule['subject']]);
        }
        $this->requirePrices($rows, $prices);
        return $built;
    }

    /** LDM ist ein Lademittel mit Dezimalmengen (E3). */
    private function loadingMeterRows(string $basis, array $rows, array $prices): array
    {
        $built = [];
        $last = 0.0;
        foreach ($rows as $index => $row) {
            $rule = $row['rule'];
            if ($rule['unit_kind'] !== 'ldm' || $rule['kind'] !== 'quantity') {
                $this->errors[] = 'R'.$row['r'].': Eine Tabelle darf nur ein Lademittel enthalten; erwartet wird eine Lademeterangabe wie „0,5 LDM“.';
                continue;
            }
            if ($rule['prefix'] !== '') {
                // Offen (Konzept O8): Speicherung und Angebotsberechnung von „bis/ab N LDM“ sind noch nicht geprüft.
                $this->errors[] = 'R'.$row['r'].': „'.$row['label'].'“: „bis“/„ab“ mit Lademetern wird noch nicht übernommen.';
                continue;
            }
            $value = (float)$rule['value'];
            if ($value <= 0 || $value <= $last) { $this->errors[] = 'R'.$row['r'].': Lademeterwerte müssen positiv, eindeutig und aufsteigend sein.'; }
            $last = $value;
            $position = count($built) + 1;
            $built[] = $this->row($row, $prices[$index], FreightMatrixRowRule::format($value).' LDM', $position, $basis === 'FP' ? 'FP' : 'VP', ['row_key'=>(string)$position, 'measure_value'=>round($value, 3), 'measure_unit'=>'LDM']);
        }
        return $built;
    }

    /** Mengen ohne „bis“/„ab“/Komplett: bestehende Mengenmatrix. */
    private function quantityRows(string $basis, array $rows, array $prices): array
    {
        $built = [];
        $unit = null;
        foreach ($rows as $index => $row) {
            $rule = $row['rule'];
            $quantity = (float)$rule['value'];
            if ($quantity !== floor($quantity) || $quantity < 1 || $quantity > 99999) { $this->errors[] = 'R'.$row['r'].': Mengen müssen ganze Zahlen ab 1 sein (Dezimalmengen nur bei Lademetern).'; continue; }
            $key = $rule['unit_kind'] === 'pallet' ? 'pal.' : mb_strtolower($rule['unit']);
            if ($key !== '' && $unit !== null && $unit !== $key) { $this->errors[] = 'R'.$row['r'].': Eine Tabelle darf nur ein Lademittel enthalten.'; }
            if ($key !== '') { $unit ??= $key; }
            $built[] = $this->row($row, $prices[$index], FreightMatrixCatalogService::priceRowLabel((int)$quantity, 'Lademittel'), (int)$quantity, $basis === 'FP' ? 'FP' : 'VP', ['row_key'=>(string)(int)$quantity]);
        }
        return $built;
    }

    /** „bis/ab N“ und Komplett: gleiche Regeln und Beschriftungen wie der bestehende Staffelimport. */
    private function tierRows(string $basis, string $zoneKind, array $rows, array $prices): array
    {
        if ($zoneKind === 'none') { $this->errors[] = 'Mengenstaffeln benötigt PLZ- oder Freitextzonen.'; return [[], null]; }
        $built = [];
        $last = 0;
        $fullLoadSeen = false;
        $tierUnit = null;
        // Nutzerentscheidung 26.11.2026: „je <Lademittel>“ in der Tabelle = ausdrückliche Kennzeichnung (sonst E15).
        $explicitPerUnit = (bool)array_filter($rows, static fn(array $row): bool => !empty($row['rule']['per_unit']));
        foreach ($rows as $index => $row) {
            $rule = $row['rule'];
            if ($rule['kind'] === 'full_load') { $quantity = 0; $prefix = ''; $pallet = true; $unit = ''; }
            else {
                $value = (float)$rule['value'];
                if ($value !== floor($value) || $value < 1 || $value > 99999) { $this->errors[] = 'R'.$row['r'].': Mengen müssen ganze Zahlen ab 1 sein (Dezimalmengen nur bei Lademetern).'; continue; }
                $quantity = (int)$value; $prefix = $rule['prefix']; $pallet = $rule['unit_kind'] === 'pallet'; $unit = $rule['unit'];
            }
            // Nutzerentscheidung 10.11.2026: „x Lademittel“ ist auch in Staffeltabellen für jede Menge zulässig.
            $exact = $prefix === '' && $quantity > 1;
            $definition = $exact
                ? ['label'=>$quantity.' Pal.', 'pallet_count'=>$quantity, 'spot_type'=>'piecegut', 'quantity'=>$quantity, 'price_up_to_quantity'=>'0']
                : ($prefix !== 'ab'
                ? FreightMatrixShipmentTierService::definition($quantity === 0 ? 'Komplett' : ($prefix === 'bis' ? 'bis ' : '').$quantity.' Pal.')
                : ['label'=>'ab '.$quantity.' Pal.', 'pallet_count'=>$quantity, 'spot_type'=>'piecegut', 'quantity'=>$quantity, 'price_up_to_quantity'=>'0']);
            if ($definition === null) { $this->errors[] = 'R'.$row['r'].': Ohne „bis“ ist in einer Staffeltabelle nur die Menge 1 zulässig („'.$row['label'].'“).'; continue; }
            $isFrom = $prefix === 'ab';
            $generic = $quantity > 0 && !$pallet;
            // Nutzerentscheidung 26.11.2026: „ab N“ in jeder Zeile (gilt bis zur nächsten Grenze); Mengen bleiben aufsteigend.
            if ($fullLoadSeen || ($quantity > 0 && $quantity <= $last)) {
                $this->errors[] = 'R'.$row['r'].': Mengengrenzen müssen eindeutig und aufsteigend sein; Komplettladung darf nur einmal am Ende stehen.';
            }
            if ($quantity === 0 && $basis === 'FP') { $this->errors[] = 'R'.$row['r'].': Komplettladung benötigt einen Sendungspreis, keinen Preis je Palette.'; }
            // Nutzerentscheidung 10.11.2026: „ab …“ auch bei Sendungspreisen; der Preis gilt je Lademittel und bleibt unverändert.
            if ($isFrom && !in_array($basis, ['FP', 'VP'], true)) { $this->errors[] = 'R'.$row['r'].': „ab …“ ist nur mit der Preisbasis „Palettenpreise“ oder „Sendungspreise“ (Preis je Lademittel) zulässig.'; }
            if ($quantity > 0) {
                $unitKey = $pallet ? 'pal.' : mb_strtolower($unit);
                if ($unitKey !== '' && $tierUnit !== null && $tierUnit['key'] !== $unitKey) { $this->errors[] = 'R'.$row['r'].': Lademittel „'.$unit.'“ weicht von „'.$tierUnit['unit'].'“ ab. Eine Tabelle darf nur ein Lademittel enthalten.'; }
                if ($unitKey !== '' && $tierUnit === null) { $tierUnit = ['key'=>$unitKey, 'unit'=>$unit, 'pallet'=>$pallet]; }
            }
            if ($quantity === 0) { $fullLoadSeen = true; } else { $last = $quantity; }
            $rowPrices = $prices[$index];
            foreach ($rowPrices as $zone => $price) {
                if ($price === null) { $this->errors[] = 'R'.$row['r'].', Zone '.$zone.': Fehlender oder ungültiger '.($generic && $basis === 'FP' ? 'Preis' : 'Sendungspreis').'.'; continue; }
                if ($basis !== 'FP' && !$isFrom && !$exact) { $rowPrices[$zone] = FreightMatrixShipmentTierService::total($definition, $price); }
            }
            $label = $generic ? trim(($prefix !== '' ? $prefix.' ' : '').$quantity.' '.$unit) : $definition['label'];
            // Sendungspreis-Tabelle: „ab N“ automatisch als „je Lademittel“ markieren (Nutzerentscheidung 10.11.2026),
            // außer die Tabelle kennzeichnet „je“ ausdrücklich (Nutzerentscheidung 26.11.2026).
            $perUnitRow = $explicitPerUnit ? !empty($rule['per_unit']) && $quantity > 0 : ($isFrom && $basis === 'VP');
            if ($perUnitRow) { $label = OfferFreightRowLabelService::withPerUnit($label, true); }
            $info = $perUnitRow ? ($isFrom ? 'Preis je Lademittel ab der angegebenen Menge' : ($prefix === 'bis' ? 'Preis je Lademittel bis zur angegebenen Menge' : 'Preis je Lademittel'))
                : ($exact ? '' : ($isFrom && $basis === 'VP' ? 'Sendungspreis ab der angegebenen Menge' : ($basis === 'FP'
                ? ($generic ? ($isFrom ? 'Preis je Lademittel ab der angegebenen Menge' : ($prefix === 'bis' ? 'Preis je Lademittel bis zur angegebenen Menge' : 'Preis je Lademittel')) : ($isFrom ? 'Preis je Palette ab der angegebenen Menge' : 'Preis je Palette bis zur angegebenen Menge'))
                : ($quantity === 0 ? 'Komplettladung' : ($definition['price_up_to_quantity'] === '1' ? 'Pauschalpreis bis zur angegebenen Menge' : ($generic ? 'Sendungspreis für ein Lademittel' : 'Sendungspreis für eine Palette'))))));
            $built[] = $this->row($row, $rowPrices, $label, $quantity, $basis === 'FP' ? 'FP' : 'VP', ['row_key'=>$label, 'info'=>$info] + ($generic ? ['tier_prefix'=>$prefix] : []));
        }
        return [$built, $tierUnit !== null && !$tierUnit['pallet'] ? $tierUnit['unit'] : null];
    }

    private function requirePrices(array $rows, array $prices): void
    {
        foreach ($rows as $index => $row) {
            foreach ($prices[$index] as $zone => $price) {
                if ($price === null) { $this->errors[] = 'R'.$row['r'].', Zone '.$zone.': Der Preis fehlt.'; }
            }
        }
    }

    private function row(array $row, array $prices, string $label, int $count, string $mode, array $extra = []): array
    {
        return array_replace([
            'line'=>$row['r'], 'row_key'=>(string)$count, 'pallet_count'=>$count,
            'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>$mode,
            'label'=>$label, 'weight_from_kg'=>null, 'weight_to_kg'=>null, 'info'=>'',
            'prices'=>$prices, 'hint'=>$row['hint'],
        ], $extra);
    }

    private function result(string $basis, array $rows, string $schema = '', array $zoneNumbers = [], array $metadata = []): array
    {
        $priceCount = 0;
        foreach ($rows as $row) { $priceCount += count(array_filter((array)$row['prices'], static fn($price): bool => $price !== null)); }
        if (!$rows && !$this->errors) { $this->errors[] = 'Keine Preiszeilen erkannt.'; }
        return [
            'ok'=>!$this->errors, 'errors'=>$this->errors, 'warnings'=>array_values(array_unique([...$this->warnings, 'Land und Lademittel werden aus den Importangaben übernommen.'])),
            'delimiter'=>'', 'country_code'=>'', 'zone_numbers'=>$zoneNumbers, 'rows'=>$rows,
            'row_count'=>count($rows), 'price_count'=>$priceCount, 'raw'=>'', 'schema'=>$schema,
            'uses_selected_matrix_country'=>true, 'price_basis'=>$basis, 'metadata'=>$metadata,
        ];
    }

    private function failed(string $message): array
    {
        $this->errors[] = $message;
        return $this->result('', []);
    }

    /** Liest eine Zelle per Verweis „R3C2“ aus dem Raster; jede Zelle darf nur einmal verwendet werden. */
    private function cell(string $id, string $context): ?array
    {
        if (!preg_match('/^R([1-9]\d{0,4})C([1-9]\d{0,3})$/D', $id, $match)) { $this->errors[] = $context.': ungültiger Zellverweis „'.$id.'“.'; return null; }
        $r = (int)$match[1];
        $c = (int)$match[2];
        if ($r > $this->grid->rowCount || $c > $this->grid->columnCount) { $this->errors[] = $context.': Zelle '.$id.' liegt außerhalb der Tabelle.'; return null; }
        $key = $r.':'.$c;
        if (isset($this->used[$key])) { $this->errors[] = $context.': Zelle '.$id.' wird mehrfach verwendet.'; return null; }
        $this->used[$key] = true;
        return ['r'=>$r, 'c'=>$c, 't'=>(string)($this->grid->cells[$r][$c] ?? '')];
    }

    /** @return list<string> Schlüssel „r:c“ für „R3C2“ oder „R3C1:R9C7“ */
    private function range(string $spec): array
    {
        if (!preg_match('/^R([1-9]\d{0,4})C([1-9]\d{0,3})(?::R([1-9]\d{0,4})C([1-9]\d{0,3}))?$/D', $spec, $m)) {
            $this->errors[] = 'Ungültiger Bereich nicht importierter Zellen „'.$spec.'“.';
            return [];
        }
        $r1 = (int)$m[1]; $c1 = (int)$m[2];
        $r2 = isset($m[3]) ? (int)$m[3] : $r1; $c2 = isset($m[4]) ? (int)$m[4] : $c1;
        if ($r2 < $r1 || $c2 < $c1 || ($r2 - $r1 + 1) * ($c2 - $c1 + 1) > 20000) { $this->errors[] = 'Ungültiger Bereich nicht importierter Zellen „'.$spec.'“.'; return []; }
        $keys = [];
        for ($r = $r1; $r <= $r2; $r++) { for ($c = $c1; $c <= $c2; $c++) { $keys[] = $r.':'.$c; } }
        return $keys;
    }
}
