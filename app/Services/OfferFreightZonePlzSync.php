<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/**
 * Nutzerauftrag 09.11.2026: copy the PLZ ranges of the zone model into the tariff set of one offer freight matrix,
 * matched by zone number. Prices, matrix rows/cells and zone names stay untouched.
 * Decisions: only active global sysadmins (checked by the caller and again here), only open offers
 * (OfferEditLockService), only if the tariff set is used exclusively by this offer block.
 */
final class OfferFreightZonePlzSync
{
    private const MAX_RANGES = 5000;

    /** @return array{rows: list<array>, extra_model_zones: list<int>, changes: int, revision: string, blockers: list<string>} */
    public static function preview(PDO $pdo, int $offerId, int $blockId, int $tariffSetId, int $zoneModelId): array
    {
        $comparison = self::compare($pdo, $tariffSetId, $zoneModelId);
        $comparison['blockers'] = self::blockers($pdo, $offerId, $blockId, $tariffSetId, self::offer($pdo, $offerId, false));
        return $comparison;
    }

    /** @return array{ok: bool, message: string, changed: int} */
    public static function apply(PDO $pdo, int $actor, int $offerId, int $blockId, int $tariffSetId, string $revision): array
    {
        $pdo->beginTransaction();
        try {
            if (!\App\Auth\SysadminAccess::allows($pdo, $actor, self::locking($pdo))) return self::fail($pdo, 'Nur aktive globale Sysadmins dürfen PLZ übernehmen.');
            $offer = self::offer($pdo, $offerId, true);
            $set = self::tariffSet($pdo, $tariffSetId);
            if ($set === null) return self::fail($pdo, 'Der Tarifsatz ist nicht mehr vorhanden.');
            $zoneModelId = OfferFreightZoneModelOverview::zoneModelId(OfferBlockInstanceService::data($pdo, $blockId), $set);
            $blockers = self::blockers($pdo, $offerId, $blockId, $tariffSetId, $offer);
            if ($blockers) return self::fail($pdo, $blockers[0]);
            $comparison = self::compare($pdo, $tariffSetId, $zoneModelId);
            if (!hash_equals($comparison['revision'], $revision)) return self::fail($pdo, 'Matrix-PLZ oder Zonenmodell wurden inzwischen geändert. Bitte den Vergleich prüfen und erneut übernehmen.');
            if ($comparison['changes'] === 0) return self::fail($pdo, 'Keine abweichenden PLZ vorhanden.');
            foreach ($comparison['rows'] as $row) {
                if ($row['status'] !== 'change') continue;
                foreach ($row['model_ranges'] as $range) {
                    if (mb_strlen($range['plz_from']) > 12 || mb_strlen($range['plz_to']) > 12) return self::fail($pdo, 'Zone '.$row['zone_number'].': PLZ mit mehr als 12 Zeichen kann der Tarifsatz nicht speichern.');
                    if (mb_strlen($range['label']) > 120) return self::fail($pdo, 'Zone '.$row['zone_number'].': Bezeichnung mit mehr als 120 Zeichen kann der Tarifsatz nicht speichern.');
                }
            }
            $now = date('Y-m-d H:i:s');
            $country = strtoupper(substr((string)($set['country_code'] ?? ''), 0, 2)) ?: 'AT';
            $delete = $pdo->prepare('DELETE FROM freight_tariff_zone_plz_ranges WHERE zone_id=:zone');
            $insert = $pdo->prepare('INSERT INTO freight_tariff_zone_plz_ranges (zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:country,:from,:to,:label,:sort,:created,:now)'); // each placeholder once (native prepares)
            $changed = [];
            foreach ($comparison['rows'] as $row) {
                if ($row['status'] !== 'change') continue;
                $delete->execute([':zone' => $row['tariff_zone_id']]);
                $position = 0;
                foreach ($row['model_ranges'] as $range) {
                    $position += 10;
                    $insert->execute([':zone' => $row['tariff_zone_id'], ':country' => $country, ':from' => $range['plz_from'], ':to' => $range['plz_to'], ':label' => $range['label'] !== '' ? $range['label'] : null, ':sort' => $position, ':created' => $now, ':now' => $now]);
                }
                $changed[] = $row['zone_number'];
            }
            \App\Core\Audit::log('offer.freight_zone_plz_synced', $actor, 'offer', (string)$offerId, ['block_instance_id' => $blockId, 'tariff_set_id' => $tariffSetId, 'zone_model_id' => $zoneModelId, 'zones' => $changed]);
            $pdo->commit();
            return ['ok' => true, 'message' => '', 'changed' => count($changed)];
        } catch (Throwable $failure) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('PLZ-Übernahme aus Zonenmodell fehlgeschlagen: '.$failure->getMessage());
            return ['ok' => false, 'message' => 'Die PLZ konnten nicht übernommen werden. Es wurde nichts geändert.', 'changed' => 0];
        }
    }

    /** Reasons that forbid the copy; empty list = allowed. */
    public static function blockers(PDO $pdo, int $offerId, int $blockId, int $tariffSetId, ?array $offer): array
    {
        $reasons = [];
        if ($offer === null) return ['Das Angebot ist nicht vorhanden.'];
        if (OfferEditLockService::isLocked($offer)) {
            $reason = OfferEditLockService::reason($offer);
            $reasons[] = 'Das Angebot ist nicht mehr offen'.($reason !== '' ? ' ('.$reason.')' : '').'. PLZ werden nur bei offenen Angeboten übernommen.';
        }
        $usage = $pdo->prepare('SELECT offer_id,block_instance_id FROM offer_freight_tariff_lines WHERE tariff_set_id=:set
            UNION SELECT offer_id,block_instance_id FROM offer_freight_matrices WHERE source_tariff_set_id=:set2');
        $usage->execute([':set' => $tariffSetId, ':set2' => $tariffSetId]);
        $own = false; $foreign = [];
        foreach ($usage->fetchAll(PDO::FETCH_ASSOC) as $use) {
            if ((int)$use['offer_id'] === $offerId && (int)$use['block_instance_id'] === $blockId) $own = true;
            else $foreign[(int)$use['offer_id']] = (int)$use['offer_id'];
        }
        if (!$own) $reasons[] = 'Der Tarifsatz gehört nicht zur Matrix dieses Bausteins.';
        if ($foreign) {
            $numbers = self::offerNumbers($pdo, array_values($foreign));
            $reasons[] = 'Der Tarifsatz wird auch von anderen Angeboten bzw. Bausteinen verwendet ('.implode(', ', $numbers).'). Eine Übernahme würde diese mitändern und ist deshalb gesperrt.';
        }
        return $reasons;
    }

    /** @return array{rows: list<array>, extra_model_zones: list<int>, changes: int, revision: string} */
    public static function compare(PDO $pdo, int $tariffSetId, int $zoneModelId): array
    {
        $tariffZones = $pdo->prepare('SELECT id,zone_number,zone_name FROM freight_tariff_zones WHERE tariff_set_id=:set ORDER BY sort_order,zone_number,id');
        $tariffZones->execute([':set' => $tariffSetId]);
        $tariffZones = $tariffZones->fetchAll(PDO::FETCH_ASSOC);
        $current = [];
        if ($tariffZones) {
            $ids = implode(',', array_map(static fn(array $zone): int => (int)$zone['id'], $tariffZones));
            foreach ($pdo->query('SELECT zone_id,plz_from,plz_to,label FROM freight_tariff_zone_plz_ranges WHERE zone_id IN ('.$ids.') ORDER BY zone_id,sort_order,plz_from,plz_to,id LIMIT '.self::MAX_RANGES)->fetchAll(PDO::FETCH_ASSOC) as $range) {
                $current[(int)$range['zone_id']][] = self::range($range);
            }
        }
        $model = [];
        if ($zoneModelId > 0) {
            $stmt = $pdo->prepare('SELECT z.zone_number,r.plz_from,r.plz_to,r.label FROM freight_zone_model_zones z LEFT JOIN freight_zone_model_plz_ranges r ON r.zone_id=z.id WHERE z.zone_model_id=:model ORDER BY z.zone_number,r.sort_order,r.plz_from,r.plz_to,r.id LIMIT '.self::MAX_RANGES);
            $stmt->execute([':model' => $zoneModelId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $number = (int)$row['zone_number'];
                $model[$number] ??= [];
                if ($row['plz_from'] !== null) $model[$number][] = self::range($row);
            }
        }
        $rows = []; $changes = 0; $seen = [];
        foreach ($tariffZones as $zone) {
            $number = (int)$zone['zone_number'];
            $seen[$number] = true;
            $currentRanges = $current[(int)$zone['id']] ?? [];
            $modelRanges = $model[$number] ?? null;
            $status = $modelRanges === null ? 'no_model_zone' : ($modelRanges === [] ? 'model_empty' : (self::same($currentRanges, $modelRanges) ? 'same' : 'change'));
            if ($status === 'change') $changes++;
            $rows[] = ['tariff_zone_id' => (int)$zone['id'], 'zone_number' => $number, 'zone_name' => (string)$zone['zone_name'], 'current_ranges' => $currentRanges, 'model_ranges' => $modelRanges ?? [], 'status' => $status];
        }
        $extra = array_values(array_diff(array_keys($model), array_keys($seen)));
        sort($extra);
        return ['rows' => $rows, 'extra_model_zones' => $extra, 'changes' => $changes, 'revision' => hash('sha256', json_encode([$tariffSetId, $zoneModelId, $rows, $extra], JSON_THROW_ON_ERROR))];
    }

    /** Display text of a range list, as used in the matrix header. */
    public static function labels(array $ranges): string
    {
        $labels = [];
        foreach ($ranges as $range) {
            $label = FreightZoneLabelService::normalizeRangeLabel($range['label'], $range['plz_from'], $range['plz_to'])['label'];
            if ($label !== '' && !in_array($label, $labels, true)) $labels[] = $label;
        }
        return implode(', ', $labels);
    }

    private static function range(array $row): array
    {
        return ['plz_from' => trim((string)$row['plz_from']), 'plz_to' => trim((string)$row['plz_to']), 'label' => trim((string)($row['label'] ?? ''))];
    }

    private static function same(array $a, array $b): bool
    {
        $key = static function (array $ranges): array { $keys = array_map(static fn(array $r): string => json_encode([$r['plz_from'], $r['plz_to'], $r['label']], JSON_THROW_ON_ERROR), $ranges); sort($keys); return $keys; };
        return $key($a) === $key($b);
    }

    private static function offer(PDO $pdo, int $offerId, bool $lock): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id'.($lock ? self::lockClause($pdo) : ''));
        $stmt->execute([':id' => $offerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function tariffSet(PDO $pdo, int $tariffSetId): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id'.self::lockClause($pdo));
        $stmt->execute([':id' => $tariffSetId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function offerNumbers(PDO $pdo, array $offerIds): array
    {
        $offerIds = array_slice($offerIds, 0, 20);
        $rows = $pdo->query('SELECT id,offer_number FROM offers WHERE id IN ('.implode(',', array_map('intval', $offerIds)).')')->fetchAll(PDO::FETCH_ASSOC);
        $numbers = [];
        foreach ($rows as $row) $numbers[] = trim((string)($row['offer_number'] ?? '')) !== '' ? (string)$row['offer_number'] : '#'.(int)$row['id'];
        return $numbers ?: array_map(static fn(int $id): string => '#'.$id, $offerIds);
    }

    private static function fail(PDO $pdo, string $message): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => $message, 'changed' => 0];
    }

    private static function locking(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite';
    }

    private static function lockClause(PDO $pdo): string
    {
        return self::locking($pdo) ? ' FOR UPDATE' : '';
    }
}
