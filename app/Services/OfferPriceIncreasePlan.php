<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;

/**
 * Nutzerauftrag 11.11.2026: Preiserhöhung je Angebot, Paket 1 (numerisch gespeicherte Preise).
 * Berechnet aus dem aktuellen Angebotsstand die Vorschau und die neuen Werte, schreibt selbst nichts.
 * Regeln: Prozentsatz je Art; kaufmännisch auf 2 Nachkommastellen; %-Angaben, „auf Anfrage“ und Preise 0 bleiben unverändert;
 * €-Mindestwerte werden erhöht, auch bei Prozent-Leistungen (Nutzerentscheidung 11.11.2026).
 * Läuft vor der Schreibtransaktion, weil der Leistungskatalog beim Lesen Schemaprüfungen (DDL) ausführen kann.
 */
final class OfferPriceIncreasePlan
{
    public const ARTS = [
        'freight' => 'Frachtmatrizen',
        'swap_fees' => 'Tauschgebühren',
        'additional_services' => 'Zusatzleistungen und Zuschläge',
        'transit' => 'Laufzeiten',
        // Paket 2 (Nutzerauftrag 11.11.2026): Beträge in Textzellen
        'svs' => 'SVS-Versicherung',
        'lvs' => 'LVS-Versicherung',
        'additional_costs' => 'Mehrkosten',
        'oversize' => 'Übermaße und Gewichtsüberschreitungen',
        // Paket 3 (Nutzerauftrag 11.11.2026): Tagespreise, Maut je Relation mit eigenem Satz
        'spot' => 'Stückgut/Teil-/Komplettladung',
        'spot_toll' => 'Maut (Tagespreise)',
        // Nutzerauftrag 18.11.2026: Lagerlogistik als eigene Art (alle Positionen mit Preis, alle Mandanten)
        'warehouse' => 'Lagerlogistik',
    ];
    private const TEXT_ARTS = ['svs', 'lvs', 'additional_costs', 'oversize'];
    public const MAX_BASIS_POINTS = 10000;

    /** „3“, „2,5“, „2.75“ → Basispunkte (250 = 2,5 %); leer → null. */
    public static function basisPoints(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException('Ungültiger Prozentsatz.');
        }
        $value = str_replace([' ', "\u{00A0}", '%'], '', trim((string)$value));
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException('Bitte einen Prozentsatz mit höchstens zwei Nachkommastellen angeben.');
        }
        $bp = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        if ($bp <= 0 || $bp > self::MAX_BASIS_POINTS) {
            throw new InvalidArgumentException('Der Prozentsatz muss größer als 0 und höchstens 100 sein.');
        }
        return $bp;
    }

    /** @return array<string,int> nur Arten mit Prozentsatz */
    public static function percentsFromInput(mixed $input): array
    {
        $result = [];
        foreach (is_array($input) ? $input : [] as $art => $value) {
            if (!is_string($art) || !isset(self::ARTS[$art])) {
                throw new InvalidArgumentException('Unbekannte Preisart.');
            }
            $bp = self::basisPoints($value);
            if ($bp !== null) {
                $result[$art] = $bp;
            }
        }
        return $result;
    }

    public static function percentLabel(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',').' %';
    }

    /** Dezimalwert in Zehntausendstel; null bei Text, leer oder negativ. */
    public static function units(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = str_replace([' ', "\u{00A0}"], '', trim((string)$value));
        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,4}))?$/', $value, $m)) {
            return null;
        }
        return (int)$m[1] * 10000 + (int)str_pad($m[2] ?? '', 4, '0');
    }

    /** Neuer Preis kaufmännisch auf 2 Nachkommastellen („1.15“); null, wenn nicht erhöhbar (Text, 0). */
    public static function increase(mixed $value, int $bp): ?string
    {
        $units = self::units($value);
        if ($units === null || $units === 0) {
            return null;
        }
        $cents = intdiv($units * (10000 + $bp) + 500000, 1000000);
        return intdiv($cents, 100).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function money(mixed $value): string
    {
        $units = self::units($value);
        if ($units === null) {
            return trim((string)$value);
        }
        $decimals = $units % 100 === 0 ? 2 : ($units % 10 === 0 ? 3 : 4);
        return '€ '.number_format($units / 10000, $decimals, ',', '.');
    }

    /** Aktueller Stand der betroffenen Bausteine und Frachtzeilen (optional gesperrt für die Schreibtransaktion). */
    public static function load(PDO $pdo, int $offerId, bool $forUpdate = false): array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $blockStmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.config_json, ob.block_type,
            ob.default_data_json AS library_default_data_json, ob.default_content AS library_default_content, ob.group_code AS library_group_code
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=? AND obi.is_enabled=1 ORDER BY obi.id'.$lock);
        $blockStmt->execute([$offerId]);
        $blocks = [];
        foreach ($blockStmt->fetchAll(PDO::FETCH_ASSOC) as $block) {
            if (self::blockKinds($block) !== []) {
                $blocks[(int)$block['id']] = $block;
            }
        }
        $lineStmt = $pdo->prepare('SELECT l.id, l.block_instance_id, l.tariff_set_id, l.zone_id, l.price_row_id, l.quantity, l.net_price, l.net_total, l.from_text, l.to_text
            FROM offer_freight_tariff_lines l LEFT JOIN offer_block_instances b ON b.id=l.block_instance_id AND b.offer_id=l.offer_id
            WHERE l.offer_id=? AND (l.block_instance_id IS NULL OR b.is_enabled=1) ORDER BY l.block_instance_id, l.tariff_set_id, l.sort_order, l.id'.$lock);
        $lineStmt->execute([$offerId]);
        $titleStmt = $pdo->prepare('SELECT obi.id, obi.display_number, obi.title, ob.name AS library_name FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=?');
        $titleStmt->execute([$offerId]);
        $titles = [];
        foreach ($titleStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $titles[(int)$row['id']] = self::blockLabel($row);
        }
        // Gültigkeit der verwendeten Tarifsätze (für Matrizen ohne eigene Gültigkeit, Nutzerentscheidung 11.11.2026).
        $setIds = [];
        foreach ($blocks as $block) {
            $data = json_decode((string)($block['data_json'] ?? ''), true);
            if (is_array($data) && (int)($data['freight_tariff_set_id'] ?? 0) > 0) { $setIds[(int)$data['freight_tariff_set_id']] = true; }
        }
        $lines = $lineStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($lines as $line) { if ((int)($line['tariff_set_id'] ?? 0) > 0) { $setIds[(int)$line['tariff_set_id']] = true; } }
        $tariffSets = [];
        if ($setIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_sets')) {
            $ids = array_keys($setIds);
            $setStmt = $pdo->prepare('SELECT id, valid_from, valid_to FROM freight_tariff_sets WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
            $setStmt->execute($ids);
            foreach ($setStmt->fetchAll(PDO::FETCH_ASSOC) as $set) { $tariffSets[(int)$set['id']] = ['valid_from' => $set['valid_from'], 'valid_to' => $set['valid_to']]; }
        }
        $offerStmt = $pdo->prepare('SELECT valid_from, valid_until FROM offers WHERE id=?'.$lock);
        $offerStmt->execute([$offerId]);
        $offer = $offerStmt->fetch(PDO::FETCH_ASSOC) ?: ['valid_from' => null, 'valid_until' => null];
        return ['offer_id' => $offerId, 'offer' => $offer, 'blocks' => $blocks, 'freight' => $lines, 'titles' => $titles, 'tariff_sets' => $tariffSets];
    }

    /** Hash über alle Werte, aus denen der Plan entsteht; ändert sich bei jeder Bearbeitung dazwischen. */
    public static function fingerprint(array $state): string
    {
        $blocks = [];
        foreach ($state['blocks'] as $id => $block) {
            $blocks[] = [(int)$id, (string)($block['content'] ?? ''), (string)($block['data_json'] ?? ''),
                (string)($block['library_default_data_json'] ?? ''), (string)($block['library_default_content'] ?? '')];
        }
        $lines = array_map(static fn(array $l): array => [(int)$l['id'], (int)($l['block_instance_id'] ?? 0), (int)($l['tariff_set_id'] ?? 0),
            (string)$l['quantity'], (string)$l['net_price'], (string)$l['net_total']], $state['freight']);
        $offer = [(string)($state['offer']['valid_from'] ?? ''), (string)($state['offer']['valid_until'] ?? '')];
        $sets = $state['tariff_sets'] ?? [];
        ksort($sets);
        return hash('sha256', json_encode([$blocks, $lines, $offer, $sets], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** @return list<string> Arten mit mindestens einem erhöhbaren Preis */
    public static function availableArts(array $state): array
    {
        $plan = self::build($state, array_fill_keys(array_keys(self::ARTS), 100));
        return array_keys(array_filter($plan['counts']));
    }

    /**
     * @param array<string,int> $percents Basispunkte je Art
     * @return array{targets: list<array>, changes: array<string, list<array>>, counts: array<string,int>}
     */
    public static function build(array $state, array $percents, bool $extendValidity = false): array
    {
        $targets = [];
        $changes = array_fill_keys(array_keys(self::ARTS), []);
        $validity = [];
        $matrices = [];
        if ($extendValidity) {
            self::offerValidity($state, $targets, $validity);
        }
        if (isset($percents['freight'])) {
            self::freightTargets($state, $percents['freight'], $targets, $changes['freight'], $matrices);
        }
        foreach ($state['blocks'] as $id => $block) {
            $data = json_decode((string)($block['data_json'] ?? ''), true);
            $data = is_array($data) ? $data : [];
            $content = (string)($block['content'] ?? '');
            $before = ['content' => $content, 'data_json' => (string)($block['data_json'] ?? '')];
            $label = $state['titles'][(int)$id] ?? self::blockLabel($block);
            $changed = false;
            $kinds = self::blockKinds($block);
            if (in_array('swap_fees', $kinds, true) && isset($percents['swap_fees'])) {
                $changed = self::swapFees($block, $label, $percents['swap_fees'], $content, $data, $changes['swap_fees']) || $changed;
            }
            if (in_array('additional_services', $kinds, true) && isset($percents['additional_services'])) {
                $changed = self::additionalServices($block, $label, $percents['additional_services'], $data, $changes['additional_services']) || $changed;
            }
            if (in_array('transit', $kinds, true) && isset($percents['transit'])) {
                $changed = self::transit($block, $label, $percents['transit'], $data, $changes['transit']) || $changed;
            }
            if (in_array('warehouse', $kinds, true) && isset($percents['warehouse'])) {
                $changed = self::warehouse($label, $percents['warehouse'], $data, $changes['warehouse']) || $changed;
            }
            if (in_array('spot', $kinds, true) && (isset($percents['spot']) || isset($percents['spot_toll']))) {
                $changed = self::spot($label, $percents['spot'] ?? null, $percents['spot_toll'] ?? null, $data, $changes['spot'], $changes['spot_toll']) || $changed;
            }
            $syncSet = 0;
            if ($extendValidity && in_array('matrix_validity', $kinds, true)) {
                $setId = (int)($data['freight_tariff_set_id'] ?? 0);
                if ($setId <= 0) {
                    foreach ($state['freight'] as $line) {
                        if ((int)($line['block_instance_id'] ?? 0) === (int)$id && (int)($line['tariff_set_id'] ?? 0) > 0) { $setId = (int)$line['tariff_set_id']; break; }
                    }
                }
                if (self::matrixValidity($label, $data, $validity, $state['tariff_sets'][$setId] ?? [])) {
                    $changed = true;
                    $syncSet = $setId;
                }
            }
            foreach (self::TEXT_ARTS as $art) {
                if (in_array($art, $kinds, true) && isset($percents[$art])) {
                    $changed = self::textScale($block, $label, $percents[$art], $data, $changes[$art]) || $changed;
                }
            }
            if ($changed) {
                $targets[] = ['type' => 'block', 'block_id' => (int)$id, 'sync_tariff_set_id' => $syncSet, 'before' => $before, 'after' => [
                    'content' => $content,
                    'data_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
                ]];
            }
        }
        $counts = array_map(static fn(array $rows): int => count(array_filter($rows, static fn(array $r): bool => $r['new'] !== null)), $changes);
        return ['targets' => $targets, 'changes' => $changes, 'counts' => $counts, 'validity' => $validity, 'freight_matrices' => $matrices];
    }

    /** „2026-01-01“ → „2027-01-01“; 29.02. wird zum 28.02. (Nutzerentscheidung 11.11.2026). */
    public static function plusYear(?string $date): ?string
    {
        $date = trim((string)$date);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) {
            return null;
        }
        $year = (int)$m[1] + 1;
        $day = (int)$m[3];
        if ((int)$m[2] === 2 && $day === 29) {
            $day = 28;
        }
        return sprintf('%04d-%02d-%02d', $year, (int)$m[2], $day);
    }

    private static function dateLabel(?string $date): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$date, $m) ? $m[3].'.'.$m[2].'.'.$m[1] : '';
    }

    private static function offerValidity(array $state, array &$targets, array &$rows): void
    {
        $before = ['valid_from' => $state['offer']['valid_from'] ?? null, 'valid_until' => $state['offer']['valid_until'] ?? null];
        $after = $before;
        foreach (['valid_from' => 'Gültig von', 'valid_until' => 'Gültig bis'] as $field => $label) {
            $new = self::plusYear($before[$field]);
            if ($new !== null) {
                $after[$field] = $new;
                $rows[] = ['block' => 'Angebot', 'position' => $label, 'old' => self::dateLabel($before[$field]), 'new' => self::dateLabel($new), 'note' => ''];
            }
        }
        if ($after !== $before) {
            $targets[] = ['type' => 'offer', 'block_id' => 0, 'before' => $before, 'after' => $after];
        }
    }

    /**
     * Gültigkeit einer Frachtmatrix: eigene Gültigkeit (Bausteindaten) bzw. – ohne eigene – die geerbte des Tarifsatzes, die dann
     * +1 Jahr als eigene Gültigkeit im Angebot gespeichert wird (Tarifsatz bleibt unverändert; Nutzerentscheidung 11.11.2026).
     */
    private static function matrixValidity(string $label, array &$data, array &$rows, array $tariffSet = []): bool
    {
        $changed = false;
        foreach (['freight_matrix_basis_valid_from' => ['Matrix gültig von', 'valid_from'], 'freight_matrix_basis_valid_to' => ['Matrix gültig bis', 'valid_to']] as $key => [$position, $setKey]) {
            $own = trim((string)($data[$key] ?? ''));
            $source = $own !== '' ? $own : (string)($tariffSet[$setKey] ?? '');
            $new = self::plusYear($source);
            if ($new !== null) {
                $rows[] = ['block' => $label, 'position' => $position, 'old' => self::dateLabel($source), 'new' => self::dateLabel($new), 'note' => $own === '' ? 'bisher vom Tarifsatz, wird im Angebot gespeichert' : ''];
                $data[$key] = $new;
                $changed = true;
            }
        }
        return $changed;
    }

    /**
     * Paket 3: Tagespreise. Positionspreise bzw. – bei Gesamtpreis je Relation – der Gesamtpreis (Einzelpreise werden im
     * gleichen Verhältnis neu abgeleitet, 6 Nachkommastellen wie bisher). Maut je Relation mit eigenem Satz. Alle Arten
     * einschließlich „Sonstige“ (Nutzerentscheidungen 11.11.2026).
     */
    private static function spot(string $label, ?int $bp, ?int $tollBp, array &$data, array &$rows, array &$tollRows): bool
    {
        $spotRows = is_array($data['spot_rows'] ?? null) ? $data['spot_rows'] : [];
        $typeLabels = ['ltl' => 'Teilladung', 'piecegut' => 'Stückgut', 'ftl' => 'Komplettladung', 'other' => 'Sonstige'];
        $changed = false;
        $doneTotals = [];
        $doneTolls = [];
        foreach ($spotRows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $relationKey = (string)($row['relation_uid'] ?? '').'|'.(string)($row['price_package'] ?? '').'|'.$i;
            $relation = trim(implode(' → ', array_filter([
                trim(($row['sender_country'] ?? '').' '.($row['sender_zip'] ?? '')),
                trim(($row['recipient_country'] ?? '').' '.($row['recipient_zip'] ?? '')),
            ])));
            $type = $typeLabels[strtolower((string)($row['spot_type'] ?? ''))] ?? 'Sonstige';
            $relationLabel = $type.($relation !== '' ? ' '.$relation : '');
            $uid = (string)($row['relation_uid'] ?? '');
            if ($bp !== null) {
                $total = trim((string)($row['relation_total_price'] ?? ''));
                if (($row['relation_price_mode'] ?? '') === 'total' && $total !== '') {
                    $newTotal = self::increase($total, $bp);
                    if ($newTotal !== null) {
                        $oldUnits = self::units($total);
                        $priceUnits = self::units($row['price'] ?? '');
                        if ($priceUnits !== null && $oldUnits) {
                            $scaled = $priceUnits * (int)str_replace('.', '', $newTotal) / ($oldUnits / 100);
                            $spotRows[$i]['price'] = rtrim(rtrim(number_format($scaled / 10000, 6, '.', ''), '0'), '.');
                        }
                        $spotRows[$i]['relation_total_price'] = $newTotal;
                        $key = $uid.'|total|'.$total;
                        if ($uid === '' || !isset($doneTotals[$key])) {
                            $rows[] = self::row($label, $relationLabel.' – Gesamtpreis der Relation', $total, $newTotal);
                            $doneTotals[$key] = true;
                        }
                        $changed = true;
                    }
                } else {
                    $new = self::increase($row['price'] ?? '', $bp);
                    $position = $relationLabel.' – '.trim((string)($row['quantity'] ?? '').' '.($row['loading_unit_label'] ?? $row['description'] ?? ''));
                    if ($new !== null) {
                        $rows[] = self::row($label, $position, $row['price'], $new);
                        $spotRows[$i]['price'] = $new;
                        $changed = true;
                    } elseif (trim((string)($row['price'] ?? '')) !== '') {
                        $rows[] = self::row($label, $position, $row['price'], null, 'unverändert (kein Preis)');
                    }
                }
            }
            if ($tollBp !== null && trim((string)($row['relation_toll'] ?? '')) !== '') {
                $newToll = self::increase($row['relation_toll'], $tollBp);
                if ($newToll !== null) {
                    $key = $uid.'|toll|'.$row['relation_toll'];
                    if ($uid === '' || !isset($doneTolls[$key])) {
                        $tollRows[] = self::row($label, $relationLabel.' – Mautkosten', $row['relation_toll'], $newToll);
                        $doneTolls[$key] = true;
                    }
                    $spotRows[$i]['relation_toll'] = $newToll;
                    $changed = true;
                }
            }
        }
        if ($changed) {
            $data['spot_rows'] = $spotRows;
        }
        return $changed;
    }

    /** @return list<string> */
    private static function blockKinds(array $block): array
    {
        $kinds = [];
        if (OfferSwapFeeService::applies($block)) {
            $kinds[] = 'swap_fees';
        }
        if (OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $kinds[] = 'additional_services';
        }
        if (OfferServiceSections::ownsOptionalTransit($block)) {
            $kinds[] = 'transit';
        }
        if (OfferBlockEditorRegistry::kind($block) === 'freight_spot') {
            $kinds[] = 'spot';
        }
        if (OfferBlockEditorRegistry::kind($block) === 'warehouse_logistics') {
            $kinds[] = 'warehouse';
        }
        if (OfferBlockEditorRegistry::isFreightMatrix($block)) {
            $kinds[] = 'matrix_validity';
        }
        if (OfferSvsProhibitedCustomerService::applies($block)) {
            $kinds[] = 'svs';
        } elseif (OfferLvsProhibitedCustomerService::applies($block)) {
            $kinds[] = 'lvs';
        } elseif (OfferBlockEditorRegistry::isLengthSurcharge($block)) {
            $kinds[] = 'oversize';
        } elseif (OfferBlockEditorRegistry::isAdditionalCosts($block)) {
            $kinds[] = 'additional_costs';
        }
        return $kinds;
    }

    private static function blockLabel(array $block): string
    {
        $title = trim((string)($block['title'] ?? '')) ?: trim((string)($block['library_name'] ?? '')) ?: 'Baustein';
        $number = trim((string)($block['display_number'] ?? ''));
        return $number !== '' ? $number.' '.$title : $title;
    }

    private static function row(string $block, string $position, mixed $old, ?string $new, string $note = ''): array
    {
        return ['block' => $block, 'position' => $position, 'old' => self::money($old), 'new' => $new === null ? null : self::money($new), 'note' => $note];
    }

    /**
     * Nutzerauftrag 18.11.2026: Lagerlogistik-Preise sind Freitext und erscheinen so im PDF („EUR 1,75“). Neuer Preis im deutschen
     * Format, kaufmännisch gerundet mit den bisherigen Nachkommastellen, mindestens 2 (2,947 → 3,035). „€“/„EUR“ im Feld wird
     * erkannt und entfernt (das PDF setzt „EUR“ davor). Null, wenn kein Preis (Text, leer, 0).
     */
    public static function increaseDecimalText(mixed $value, int $bp): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $clean = trim(str_ireplace(['€', 'EUR'], '', (string)$value));
        $units = self::units($clean);
        if ($units === null || $units === 0) {
            return null;
        }
        $normalized = str_replace([' ', "\u{00A0}"], '', $clean);
        $normalized = str_contains($normalized, ',') ? str_replace(['.', ','], ['', '.'], $normalized) : $normalized;
        $decimals = max(2, strlen(explode('.', $normalized)[1] ?? ''));
        $divisor = 10000 * 10 ** (4 - $decimals);
        $scaled = intdiv($units * (10000 + $bp) + intdiv($divisor, 2), $divisor);
        $factor = 10 ** $decimals;
        return number_format(intdiv($scaled, $factor), 0, ',', '.').','.str_pad((string)($scaled % $factor), $decimals, '0', STR_PAD_LEFT);
    }

    /**
     * Lagerlogistik-Positionen (warehouse_modules). Wirksam ist die erste Quelle mit Positionen (OfferWarehouseService::effectiveData:
     * zuerst oberste Ebene, dann Container „warehouse“ …); gleichlautende Kopien in den Containern werden mitgeführt.
     * Altformat ohne Positionen: die drei Kostenfelder direkt.
     */
    private static function warehouse(string $label, int $bp, array &$data, array &$rows): bool
    {
        $paths = [];
        foreach ([[], ['warehouse'], ['warehouse_data'], ['lagerlogistik']] as $path) {
            $node = $data;
            foreach ($path as $key) { $node = is_array($node[$key] ?? null) ? $node[$key] : null; }
            if (is_array($node) && is_array($node['warehouse_modules'] ?? null) && $node['warehouse_modules']) { $paths[] = $path; }
        }
        if (!$paths) {
            $changed = false;
            foreach (['warehouse_cost_value' => 'Lagerkosten', 'warehouse_inbound_cost_value' => 'Einlagerung', 'warehouse_outbound_cost_value' => 'Auslagerung'] as $key => $position) {
                if (trim((string)($data[$key] ?? '')) === '') { continue; }
                $new = self::increaseDecimalText($data[$key], $bp);
                $rows[] = self::warehouseRow($label, $position, (string)$data[$key], $new);
                if ($new !== null) { $data[$key] = $new; $changed = true; }
            }
            return $changed;
        }
        $get = static function (array $data, array $path): array { foreach ($path as $key) { $data = $data[$key]; } return $data['warehouse_modules']; };
        $effective = $get($data, $paths[0]);
        $modules = $effective;
        $changed = false;
        foreach ($modules as $i => $module) {
            if (!is_array($module) || trim((string)($module['price_value'] ?? '')) === '') { continue; }
            $normalized = OfferWarehouseService::normalizeModule($module, (int)$i);
            $unit = OfferWarehouseCatalogService::moduleUnitLabel($normalized['type'], $normalized['unit']);
            $position = implode(' – ', array_filter([$normalized['title'], $normalized['storage_type'], $unit], static fn($v): bool => trim((string)$v) !== ''));
            $new = self::increaseDecimalText($module['price_value'], $bp);
            $rows[] = self::warehouseRow($label, $position, (string)$module['price_value'], $new, empty($normalized['is_active']) ? 'Position nicht aktiv' : '');
            if ($new !== null) { $modules[$i]['price_value'] = $new; $changed = true; }
        }
        if ($changed) {
            foreach ($paths as $path) {
                if ($get($data, $path) !== $effective) { continue; }
                $ref = &$data;
                foreach ($path as $key) { $ref = &$ref[$key]; }
                $ref['warehouse_modules'] = $modules;
                unset($ref);
            }
        }
        return $changed;
    }

    private static function warehouseRow(string $label, string $position, string $old, ?string $new, string $note = ''): array
    {
        $old = trim(str_ireplace(['€', 'EUR'], '', $old));
        return ['block' => $label, 'position' => $position, 'old' => self::units($old) === null ? $old : '€ '.$old,
            'new' => $new === null ? null : '€ '.$new, 'note' => $new === null ? 'unverändert (kein Preis)' : $note];
    }

    /** Nutzerwunsch 11.11.2026: Vorschau als Matrix je Frachtmatrix (Zeilen = Preiszeilen, Spalten = Zonen, je Zelle bisher/neu). */
    private static function freightTargets(array $state, int $bp, array &$targets, array &$rows, array &$matrices = []): void
    {
        $groups = [];
        foreach ($state['freight'] as $line) {
            $key = (int)($line['block_instance_id'] ?? 0).':'.(int)($line['tariff_set_id'] ?? 0);
            $groups[$key][] = $line;
        }
        foreach ($groups as $key => $lines) {
            [$blockId, $setId] = array_map('intval', explode(':', $key));
            $label = $state['titles'][$blockId] ?? 'Frachtmatrix';
            $updates = [];
            $matrix = ['block' => $label, 'columns' => [], 'rows' => []];
            foreach ($lines as $line) {
                $position = trim(implode(' · ', array_filter([trim((string)$line['from_text']), trim((string)$line['to_text'])])));
                $new = self::increase($line['net_price'], $bp);
                $rowKey = (int)($line['price_row_id'] ?? 0) > 0 ? 'r'.(int)$line['price_row_id'] : 't'.trim((string)$line['from_text']);
                $colKey = (int)($line['zone_id'] ?? 0) > 0 ? 'z'.(int)$line['zone_id'] : 't'.trim((string)$line['to_text']);
                $matrix['columns'][$colKey] ??= trim((string)$line['to_text']);
                $matrix['rows'][$rowKey] ??= ['label' => trim((string)$line['from_text']), 'cells' => []];
                $matrix['rows'][$rowKey]['cells'][$colKey] = ['old' => self::money($line['net_price']), 'new' => $new === null ? null : self::money($new)];
                if ($new === null) {
                    $rows[] = self::row($label, $position, $line['net_price'], null, 'unverändert (kein Preis)');
                    continue;
                }
                $quantityUnits = self::units($line['quantity']) ?? 10000;
                $newCents = (int)str_replace('.', '', $new);
                $total = intdiv($newCents * $quantityUnits + 5000, 10000);
                $updates[] = ['id' => (int)$line['id'], 'net_price' => $new,
                    'net_total' => intdiv($total, 100).'.'.str_pad((string)($total % 100), 2, '0', STR_PAD_LEFT)];
                $rows[] = self::row($label, $position, $line['net_price'], $new);
            }
            $matrices[] = $matrix;
            if ($updates) {
                $targets[] = ['type' => 'freight', 'block_id' => $blockId, 'tariff_set_id' => $setId, 'lines' => $updates,
                    'before' => array_map(static fn(array $l): array => [(int)$l['id'], (string)$l['net_price'], (string)$l['net_total']], $lines)];
            }
        }
    }

    private static function swapFees(array $block, string $label, int $bp, string &$content, array &$data, array &$rows): bool
    {
        $state = OfferSwapFeeService::editorStateForBlock($block);
        if (!$state['rows']) {
            return false;
        }
        $changed = false;
        foreach ($state['rows'] as $i => $row) {
            $new = self::increase($row['price'], $bp);
            $position = trim($row['loading_unit'].($row['note'] !== '' ? ' ('.$row['note'].')' : ''));
            $rows[] = self::row($label, $position, $row['price'], $new, $state['suggested'] ? 'aus dem bisherigen Text erkannt' : '');
            if ($new !== null) {
                $state['rows'][$i]['price'] = $new;
                $changed = true;
            }
        }
        if ($changed) {
            $content = OfferSwapFeeService::compose($state['rows'], $state['text']);
            $data[OfferSwapFeeService::KEY] = ['rows' => $state['rows'], 'text' => $state['text'], 'content_sha256' => hash('sha256', $content)];
        }
        return $changed;
    }

    /** Erhöht die Betragspreise einer Leistungsliste; Prozent- und Anfragepreise bleiben. */
    private static function increaseItems(array $items, string $label, int $bp, array &$rows, string $note = ''): array
    {
        $modes = OfferServiceOptionsService::priceModes();
        $changed = false;
        foreach ($items as $i => $item) {
            if (!is_array($item)) {
                continue;
            }
            $mode = strtolower(trim((string)($item['price_mode'] ?? 'absolute')));
            $title = trim((string)($item['title'] ?? '')) ?: 'Leistung';
            $position = $title.(isset($modes[$mode]) ? ' – '.$modes[$mode] : '');
            if ($mode === 'on_request') {
                $rows[] = self::row($label, $position, 'auf Anfrage', null, 'unverändert (auf Anfrage)');
                continue;
            }
            // Nutzerentscheidung 11.11.2026: €-Mindestwerte werden erhöht, auch bei Prozent-Leistungen; der Prozentsatz selbst nie.
            $minimum = self::increase($item['minimum_value'] ?? '', $bp);
            if ($minimum !== null) {
                $rows[] = self::row($label, $position.' – Mindestwert', $item['minimum_value'], $minimum, $note);
                $items[$i]['minimum_value'] = $minimum;
                $changed = true;
            }
            if (OfferServiceOptionsService::isPercentage($mode)) {
                $rows[] = ['block' => $label, 'position' => $position, 'old' => str_replace('.', ',', trim((string)($item['price_value'] ?? ''))).' %', 'new' => null, 'note' => 'unverändert (Prozentangabe)'];
                continue;
            }
            $new = self::increase($item['price_value'] ?? '', $bp);
            if ($new === null) {
                if (trim((string)($item['price_value'] ?? '')) !== '') {
                    $rows[] = self::row($label, $position, $item['price_value'], null, 'unverändert (kein Preis)');
                }
                continue;
            }
            $rows[] = self::row($label, $position, $item['price_value'], $new, $note);
            $items[$i]['price_value'] = $new;
            $changed = true;
        }
        return [$items, $changed];
    }

    private static function additionalServices(array $block, string $label, int $bp, array &$data, array &$rows): bool
    {
        $note = '';
        if (OfferServiceOptionsService::additionalServicesUseOfferSnapshot($data)) {
            $items = is_array($data['service_options'] ?? null) ? $data['service_options'] : [];
        } else {
            // Bisher live aus dem Katalog: wird mit der Erhöhung als Angebotskopie gespeichert (wie „Übernehmen“).
            $items = OfferServiceOptionsService::additionalServicesSnapshotForBlock($block);
            $note = 'wird als Angebotskopie gespeichert';
        }
        [$items, $changed] = self::increaseItems($items, $label, $bp, $rows, $note);
        if ($changed) {
            $data['service_options'] = array_values($items);
            if ($note !== '') {
                $data['editor'] = 'service_options';
                $data['additional_services_offer_specific'] = true;
                $data['service_options_offer_specific'] = true;
                $data['service_options_source'] = 'offer_snapshot';
            }
        }
        return $changed;
    }

    /**
     * Paket 2: Beträge in Staffel-/Tabellenzellen. Quelle sind die wirksamen Zeilen (inkl. Bausteinstandard); geänderte Zeilen
     * werden im Angebot gespeichert. Gesperrte Versicherungen (Verbotskunde) bleiben unberührt.
     */
    private static function textScale(array $block, string $label, int $bp, array &$data, array &$rows): bool
    {
        if (!empty($data['svs_prohibited_customer']) || !empty($data['lvs_prohibited_customer'])) {
            return false;
        }
        $table = OfferBlockEditorRegistry::kind($block) === 'table';
        $rowsKey = $table ? 'table_rows' : 'scale_rows';
        $headersKey = $table ? 'table_headers' : 'scale_headers';
        $effective = OfferBlockDataService::effectiveInstanceData($block);
        $cells = is_array($effective[$rowsKey] ?? null) ? $effective[$rowsKey] : [];
        $headers = is_array($effective[$headersKey] ?? null) ? array_values($effective[$headersKey]) : [];
        $changed = false;
        foreach ($cells as $r => $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $c => $cell) {
                if (!is_string($cell) || $cell === '') {
                    continue;
                }
                $header = is_string($headers[$c] ?? null) ? $headers[$c] : '';
                $result = OfferPriceIncreaseText::increaseCell($cell, $bp, OfferPriceIncreaseText::thresholdHeader($header));
                if ($result['changed'] === 0 && $result['thresholds'] === 0) {
                    continue;
                }
                $position = 'Zeile '.((int)$r + 1).($header !== '' ? ' · '.$header : '');
                if ($result['changed'] === 0) {
                    $rows[] = ['block' => $label, 'position' => $position, 'old' => $cell, 'new' => null, 'note' => 'unverändert (Grenzwert)'];
                    continue;
                }
                $new = OfferPriceIncreaseText::text($result);
                $rows[] = ['block' => $label, 'position' => $position, 'old' => $cell, 'new' => $new, 'segments' => $result['segments'],
                    'note' => $result['thresholds'] > 0 ? 'Grenzwerte unverändert' : ''];
                $cells[$r][$c] = $new;
                $changed = true;
            }
        }
        if ($changed) {
            $data[$rowsKey] = $cells;
            // Spaltenköpfe bleiben unverändert (Ausgabe wie bisher).
            $data[$table ? 'table_rows_touched' : 'scale_rows_touched'] = true;
        }
        return $changed;
    }

    private static function transit(array $block, string $label, int $bp, array &$data, array &$rows): bool
    {
        $stored = is_array($data['additional_transit_options'] ?? null);
        $items = $stored ? $data['additional_transit_options'] : OfferAdditionalTransitService::forEditing($block, $data);
        [$items, $changed] = self::increaseItems($items, $label, $bp, $rows, $stored ? '' : 'wird im Angebot gespeichert');
        if ($changed) {
            $data['additional_transit_options'] = array_values($items);
        }
        return $changed;
    }
}
