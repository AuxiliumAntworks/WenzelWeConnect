<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Resolves tariff-zone PLZ labels and their historical zone-model fallbacks. */
final class FreightZoneLabelService
{
    public static function normalizeRangeLabel(?string $label, ?string $from = '', ?string $to = ''): array {
        $label = trim((string)$label);
        $from = trim((string)$from);
        $to = trim((string)$to);

        // In der Ausgabe der Matrix keine wiederholten Präfixe wie „PLZ 80-85“ anzeigen.
        // Gewünscht ist: „74-75, 80-85“ statt „PLZ 80-85, PLZ 74-75“.
        $label = preg_replace('/\bPLZs?\b\s*[:：-]?\s*/iu', '', $label) ?? $label;
        $label = trim($label, " \t\n\n\n,;:-");

        if ($label === '') {
            if ($from !== '' && $to !== '' && $from !== $to) { $label = $from.'–'.$to; }
            elseif ($from !== '') { $label = $from; }
            elseif ($to !== '') { $label = $to; }
        }

        // Bindestrich für die Ausgabe vereinheitlichen.
        $label = preg_replace('/\s*[–—-]\s*/u', '-', $label) ?? $label;

        // Numerischen Sortierschlüssel aus Label oder PLZ-von ableiten.
        $sortSource = $from !== '' ? $from : $label;
        preg_match('/\d+/', $sortSource, $m);
        $sort = isset($m[0]) ? (int)$m[0] : 999999999;

        return ['label' => $label, 'sort' => $sort];
    }

    public static function forZones(PDO $pdo, array $zoneIds, ?callable $authorize = null): array {
        $zoneIds = array_values(array_unique(array_filter(array_map('intval', $zoneIds))));
        if (!$zoneIds) { return []; }
        if ($authorize !== null) {
            $query = $pdo->query('SELECT id,tariff_set_id FROM freight_tariff_zones WHERE id IN ('.implode(',', $zoneIds).')');
            $found = [];
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $zone) { $authorize('tariff', (int)$zone['tariff_set_id']); $found[(int)$zone['id']] = true; }
            foreach ($zoneIds as $zoneId) { if (!isset($found[$zoneId])) { throw new \DomainException('Erfasste Tarifzone fehlt.'); } }
        }
        try {
            $map = [];
            $missingZoneIds = [];

            if (\App\Core\DatabaseSchema::cachedColumns($pdo, 'freight_tariff_zone_plz_ranges')) {
                $in = implode(',', $zoneIds);
                $stmt = $pdo->query('SELECT zone_id, country_code, plz_from, plz_to, label, sort_order FROM freight_tariff_zone_plz_ranges WHERE zone_id IN ('.$in.') ORDER BY zone_id, plz_from, plz_to, sort_order');
                foreach (($stmt ? $stmt->fetchAll() : []) as $r) {
                    $zoneId = (int)($r['zone_id'] ?? 0);
                    if ($zoneId <= 0) { continue; }
                    $normalized = self::normalizeRangeLabel($r['label'] ?? '', $r['plz_from'] ?? '', $r['plz_to'] ?? '');
                    if ($normalized['label'] !== '') {
                        $key = mb_strtolower((string)$normalized['label']);
                        $map[$zoneId][$key] = $normalized + ['sort' => (int)($r['sort_order'] ?? 0)];
                    }
                }
                foreach ($zoneIds as $zoneId) {
                    if (!isset($map[$zoneId])) { $missingZoneIds[] = $zoneId; }
                }
            } else {
                $missingZoneIds = $zoneIds;
            }

            if ($missingZoneIds) {
                $zoneIdList = implode(',', array_unique($missingZoneIds));
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_zones') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_sets') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_plz_ranges')) {
                    // Nutzerauftrag 23.11.2026: angebotseigene Matrizen (Migration 538/539) führen ihre PLZ selbst; der
                    // Rückfall auf das zentrale Zonenmodell gilt nur noch für Altbestand ohne Eigentum.
                    $ownedOnly = \App\Services\FreightMatrixOwnership::ready($pdo) ? ' AND s.owner_offer_id IS NULL' : '';
                    $zoneRows = $pdo->query('SELECT z.id, z.zone_number, z.zone_name, s.zone_model_id FROM freight_tariff_zones z LEFT JOIN freight_tariff_sets s ON s.id=z.tariff_set_id WHERE z.id IN ('.$zoneIdList.')'.$ownedOnly.' ORDER BY z.id')->fetchAll() ?: [];
                    $modelZoneIds = [];
                    foreach ($zoneRows as $zoneRow) {
                        $zoneId = (int)($zoneRow['id'] ?? 0);
                        $zoneModelId = (int)($zoneRow['zone_model_id'] ?? 0);
                        if ($zoneId <= 0 || $zoneModelId <= 0) { continue; }
                        if ($authorize !== null) { $authorize('zone_model', $zoneModelId); }
                        $zoneNumber = (int)($zoneRow['zone_number'] ?? 0);
                        $zoneName = trim((string)($zoneRow['zone_name'] ?? ''));
                        $zoneNameVariants = array_values(array_unique(array_filter([
                            $zoneName,
                            $zoneName !== '' ? 'Zone '.$zoneName : '',
                            $zoneName !== '' ? preg_replace('/^zone\s+/iu', '', $zoneName) : '',
                        ], static fn($v) => $v !== '')));

                        $params = [':model_id' => $zoneModelId];
                        $where = ['zone_model_id=:model_id'];
                        if ($zoneNumber > 0) {
                            $where[] = 'zone_number=:zone_number';
                            $params[':zone_number'] = $zoneNumber;
                        }
                        if ($zoneNameVariants) {
                            $placeholders = [];
                            foreach ($zoneNameVariants as $idx => $variant) {
                                $key = ':zone_name_'.$idx;
                                $placeholders[] = $key;
                                $params[$key] = $variant;
                            }
                            $where[] = 'zone_name IN ('.implode(',', $placeholders).')';
                        }
                        $query = 'SELECT id FROM freight_zone_model_zones WHERE '.implode(' AND ', $where).' ORDER BY id DESC LIMIT 1';
                        $stmt = $pdo->prepare($query);
                        $stmt->execute($params);
                        $modelZoneId = (int)($stmt->fetchColumn() ?: 0);
                        if ($modelZoneId > 0) { $modelZoneIds[$zoneId] = $modelZoneId; }
                    }
                    if ($modelZoneIds) {
                        $modelZoneIdList = implode(',', array_unique(array_values($modelZoneIds)));
                        $rangesStmt = $pdo->query('SELECT zone_id, plz_from, plz_to, label, sort_order FROM freight_zone_model_plz_ranges WHERE zone_id IN ('.$modelZoneIdList.') ORDER BY zone_id, plz_from, plz_to, sort_order');
                        foreach (($rangesStmt ? $rangesStmt->fetchAll() : []) as $r) {
                            $modelZoneId = (int)($r['zone_id'] ?? 0);
                            if ($modelZoneId <= 0) { continue; }
                            $sourceZoneId = array_search($modelZoneId, $modelZoneIds, true);
                            if ($sourceZoneId === false) { continue; }
                            $normalized = self::normalizeRangeLabel($r['label'] ?? '', $r['plz_from'] ?? '', $r['plz_to'] ?? '');
                            if ($normalized['label'] !== '') {
                                $key = mb_strtolower((string)$normalized['label']);
                                $map[(int)$sourceZoneId][$key] = $normalized + ['sort' => (int)($r['sort_order'] ?? 0)];
                            }
                        }
                    }
                }
            }

            $out = [];
            foreach ($zoneIds as $zoneId) {
                $items = $map[$zoneId] ?? [];
                if (!$items) { continue; }
                uasort($items, static function(array $a, array $b): int {
                    return ($a['sort'] <=> $b['sort']) ?: strnatcasecmp((string)$a['label'], (string)$b['label']);
                });
                $out[$zoneId] = implode(', ', array_column($items, 'label'));
            }
            return $out;
        } catch (Throwable $error) {
            if ($authorize !== null) { throw $error; }
            return [];
        }
    }
}
