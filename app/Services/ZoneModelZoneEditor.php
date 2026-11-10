<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/**
 * Nutzerauftrag 09.11.2026: edit one zone of a global zone model together with its PLZ ranges.
 * Only zone model tables are written; tariff sets and offers keep their own copies.
 * Errors are keyed by form field ("zone_number", "zone_name", "ranges.<key>.plz_from", "_form").
 */
final class ZoneModelZoneEditor
{
    public const MAX_RANGES = 500;
    private const PLZ_PATTERN = '/^[0-9A-Za-z](?:[0-9A-Za-z \-]{0,18}[0-9A-Za-z])?$/D';

    /** Content revision of a zone as loaded on the page; detects parallel changes before saving. */
    public static function revision(array $zone, array $ranges): string
    {
        $rangeParts = [];
        foreach ($ranges as $range) {
            $rangeParts[(int)$range['id']] = [(string)$range['plz_from'], (string)$range['plz_to'], (string)($range['label'] ?? ''), (int)$range['sort_order']];
        }
        ksort($rangeParts);
        return hash('sha256', json_encode([(int)$zone['id'], (int)$zone['zone_number'], (string)$zone['zone_name'], (string)($zone['description'] ?? ''), (int)$zone['sort_order'], $rangeParts], JSON_THROW_ON_ERROR));
    }

    public static function rangeLabel(string $from, string $to): string
    {
        return 'PLZ '.($from === $to || $to === '' ? $from : $from.'-'.$to);
    }

    /** @return array{values: array, errors: array<string,string>} normalized input in submission order */
    public static function normalize(array $input): array
    {
        $errors = [];
        $text = static fn($value): string => is_string($value) || is_int($value) ? trim((string)$value) : '';
        $values = [
            'zone_id' => max(0, (int)$text($input['zone_id'] ?? 0)),
            'revision' => $text($input['revision'] ?? ''),
            'zone_number' => $text($input['zone_number'] ?? ''),
            'zone_name' => $text($input['zone_name'] ?? ''),
            'description' => $text($input['description'] ?? ''),
            'sort_order' => $text($input['sort_order'] ?? ''),
            'ranges' => [],
            'deleted_range_ids' => [],
        ];
        if (!preg_match('/^[1-9][0-9]{0,3}$/D', $values['zone_number'])) $errors['zone_number'] = 'Bitte eine Zonennummer von 1 bis 9999 eingeben.';
        if ($values['zone_name'] === '') $errors['zone_name'] = 'Bitte einen Zonennamen eingeben.';
        elseif (mb_strlen($values['zone_name']) > 180) $errors['zone_name'] = 'Der Zonenname darf höchstens 180 Zeichen lang sein.';
        if (mb_strlen($values['description']) > 1000) $errors['description'] = 'Die Beschreibung darf höchstens 1000 Zeichen lang sein.';
        if ($values['sort_order'] === '') $values['sort_order'] = '100';
        if (!preg_match('/^[0-9]{1,6}$/D', $values['sort_order'])) $errors['sort_order'] = 'Bitte eine Sortierung von 0 bis 999999 eingeben.';
        foreach ((array)($input['deleted_range_ids'] ?? []) as $id) {
            if (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id)) $values['deleted_range_ids'][(int)$id] = (int)$id;
        }
        $values['deleted_range_ids'] = array_values($values['deleted_range_ids']);
        $rows = is_array($input['ranges'] ?? null) ? $input['ranges'] : [];
        if (count($rows) > self::MAX_RANGES) {
            $errors['_form'] = 'Höchstens '.self::MAX_RANGES.' PLZ-Bereiche je Zone.';
            $rows = array_slice($rows, 0, self::MAX_RANGES, true);
        }
        $seen = [];
        foreach ($rows as $key => $row) {
            if (!is_array($row) || !preg_match('/^[a-z0-9]{1,20}$/D', (string)$key)) continue;
            $range = [
                'key' => (string)$key,
                'id' => max(0, (int)$text($row['id'] ?? 0)),
                'plz_from' => $text($row['plz_from'] ?? ''),
                'plz_to' => $text($row['plz_to'] ?? ''),
                'label' => $text($row['label'] ?? ''),
            ];
            if ($range['id'] > 0 && in_array($range['id'], $values['deleted_range_ids'], true)) continue;
            if ($range['id'] === 0 && $range['plz_from'] === '' && $range['plz_to'] === '' && $range['label'] === '') continue;
            $prefix = 'ranges.'.$range['key'].'.';
            if ($range['plz_from'] === '') $errors[$prefix.'plz_from'] = 'Bitte „PLZ von“ eingeben.';
            elseif (!preg_match(self::PLZ_PATTERN, $range['plz_from'])) $errors[$prefix.'plz_from'] = 'Nur Ziffern, Buchstaben, Leerzeichen und Bindestrich (höchstens 20 Zeichen).';
            if ($range['plz_to'] === '') $errors[$prefix.'plz_to'] = 'Bitte „PLZ bis“ eingeben.';
            elseif (!preg_match(self::PLZ_PATTERN, $range['plz_to'])) $errors[$prefix.'plz_to'] = 'Nur Ziffern, Buchstaben, Leerzeichen und Bindestrich (höchstens 20 Zeichen).';
            if (mb_strlen($range['label']) > 180) $errors[$prefix.'label'] = 'Die Bezeichnung darf höchstens 180 Zeichen lang sein.';
            $pair = mb_strtolower($range['plz_from'])."\0".mb_strtolower($range['plz_to']);
            if ($range['plz_from'] !== '' && $range['plz_to'] !== '' && isset($seen[$pair]) && !isset($errors[$prefix.'plz_from'])) {
                $errors[$prefix.'plz_from'] = 'Dieser PLZ-Bereich ist in der Zone bereits enthalten.';
            }
            $seen[$pair] = true;
            $values['ranges'][] = $range;
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /** @return array{ok: bool, zone_id: int, values: array, errors: array<string,string>} */
    public static function save(PDO $pdo, int $modelId, array $input): array
    {
        $normalized = self::normalize($input);
        $values = $normalized['values'];
        $errors = $normalized['errors'];
        if ($errors) return self::result(false, 0, $values, $errors);
        $now = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            if (!self::modelExists($pdo, $modelId)) { $errors['_form'] = 'Das Zonenmodell ist nicht mehr vorhanden.'; $pdo->rollBack(); return self::result(false, 0, $values, $errors); }
            $zoneId = (int)$values['zone_id'];
            if ($zoneId > 0) {
                $zone = self::zone($pdo, $modelId, $zoneId);
                if ($zone === null) { $errors['_form'] = 'Die Zone wurde inzwischen gelöscht. Bitte die Seite neu laden.'; $pdo->rollBack(); return self::result(false, 0, $values, $errors); }
                if (!hash_equals(self::revision($zone, self::ranges($pdo, $zoneId)), $values['revision'])) {
                    $errors['_form'] = 'Die Zone wurde inzwischen geändert. Ihre Eingaben sind erhalten; bitte die Seite neu laden und erneut eintragen.';
                    $pdo->rollBack(); return self::result(false, 0, $values, $errors);
                }
            }
            $duplicate = $pdo->prepare('SELECT 1 FROM freight_zone_model_zones WHERE zone_model_id=:model AND zone_number=:number AND id<>:id');
            $duplicate->execute([':model' => $modelId, ':number' => (int)$values['zone_number'], ':id' => $zoneId]);
            if ($duplicate->fetchColumn()) { $errors['zone_number'] = 'Diese Zonennummer ist im Zonenmodell bereits vergeben.'; $pdo->rollBack(); return self::result(false, 0, $values, $errors); }
            $zoneData = [':number' => (int)$values['zone_number'], ':name' => $values['zone_name'], ':description' => $values['description'] !== '' ? $values['description'] : null, ':sort' => (int)$values['sort_order'], ':now' => $now];
            if ($zoneId > 0) {
                $pdo->prepare('UPDATE freight_zone_model_zones SET zone_number=:number,zone_name=:name,description=:description,sort_order=:sort,updated_at=:now WHERE id=:id AND zone_model_id=:model')
                    ->execute($zoneData + [':id' => $zoneId, ':model' => $modelId]);
            } else {
                // Native prepares (production): every named placeholder exactly once.
                $pdo->prepare('INSERT INTO freight_zone_model_zones (zone_model_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES (:model,:number,:name,:description,:sort,:created,:now)')
                    ->execute($zoneData + [':model' => $modelId, ':created' => $now]);
                // AuditedPDO writes change logs after the INSERT; take the id of this table (shared project pattern).
                $zoneId = (int)($pdo instanceof \App\Core\AuditedPDO && $pdo->auditEnabled() ? $pdo->lastInsertIdForTable('freight_zone_model_zones') : $pdo->lastInsertId());
            }
            $existing = [];
            foreach (self::ranges($pdo, $zoneId) as $row) $existing[(int)$row['id']] = $row;
            foreach ($values['deleted_range_ids'] as $id) {
                if (!isset($existing[$id])) continue; // already removed elsewhere
                $pdo->prepare('DELETE FROM freight_zone_model_plz_ranges WHERE id=:id AND zone_id=:zone')->execute([':id' => $id, ':zone' => $zoneId]);
            }
            $position = 0;
            foreach ($values['ranges'] as $range) {
                $position += 10;
                $label = $range['label'] !== '' ? $range['label'] : self::rangeLabel($range['plz_from'], $range['plz_to']);
                $params = [':zone' => $zoneId, ':from' => $range['plz_from'], ':to' => $range['plz_to'], ':label' => $label, ':sort' => $position, ':now' => $now];
                if ($range['id'] > 0) {
                    if (!isset($existing[$range['id']])) {
                        $errors['ranges.'.$range['key'].'.plz_from'] = 'Dieser PLZ-Bereich wurde inzwischen entfernt. Bitte die Seite neu laden.';
                        $pdo->rollBack(); return self::result(false, 0, $values, $errors);
                    }
                    $pdo->prepare('UPDATE freight_zone_model_plz_ranges SET plz_from=:from,plz_to=:to,label=:label,sort_order=:sort,updated_at=:now WHERE id=:id AND zone_id=:zone')->execute($params + [':id' => $range['id']]);
                } else {
                    $pdo->prepare('INSERT INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:from,:to,:label,:sort,:created,:now)')->execute($params + [':created' => $now]);
                }
            }
            $pdo->commit();
            return self::result(true, $zoneId, $values, $errors);
        } catch (Throwable $failure) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Zonenmodell-Zone speichern fehlgeschlagen: '.$failure->getMessage());
            $errors['_form'] = 'Die Zone konnte nicht gespeichert werden (z. B. doppelter PLZ-Bereich). Ihre Eingaben sind erhalten.';
            return self::result(false, 0, $values, $errors);
        }
    }

    private static function result(bool $ok, int $zoneId, array $values, array $errors): array
    {
        return ['ok' => $ok, 'zone_id' => $zoneId, 'values' => $values, 'errors' => $errors];
    }

    /** Deletes a zone of the model including its PLZ ranges. */
    public static function delete(PDO $pdo, int $modelId, int $zoneId): bool
    {
        $pdo->beginTransaction();
        try {
            if (self::zone($pdo, $modelId, $zoneId) === null) { $pdo->rollBack(); return false; }
            $pdo->prepare('DELETE FROM freight_zone_model_plz_ranges WHERE zone_id=:zone')->execute([':zone' => $zoneId]);
            $pdo->prepare('DELETE FROM freight_zone_model_zones WHERE id=:zone AND zone_model_id=:model')->execute([':zone' => $zoneId, ':model' => $modelId]);
            $pdo->commit();
            return true;
        } catch (Throwable $failure) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Zonenmodell-Zone löschen fehlgeschlagen: '.$failure->getMessage());
            return false;
        }
    }

    private static function modelExists(PDO $pdo, int $modelId): bool
    {
        $stmt = $pdo->prepare('SELECT id FROM freight_zone_models WHERE id=:id'.self::lock($pdo));
        $stmt->execute([':id' => $modelId]);
        return (bool)$stmt->fetchColumn();
    }

    private static function zone(PDO $pdo, int $modelId, int $zoneId): ?array
    {
        $stmt = $pdo->prepare('SELECT id,zone_number,zone_name,description,sort_order FROM freight_zone_model_zones WHERE id=:id AND zone_model_id=:model'.self::lock($pdo));
        $stmt->execute([':id' => $zoneId, ':model' => $modelId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function ranges(PDO $pdo, int $zoneId): array
    {
        $stmt = $pdo->prepare('SELECT id,plz_from,plz_to,label,sort_order FROM freight_zone_model_plz_ranges WHERE zone_id=:zone LIMIT '.(self::MAX_RANGES * 2));
        $stmt->execute([':zone' => $zoneId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function lock(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    }
}
