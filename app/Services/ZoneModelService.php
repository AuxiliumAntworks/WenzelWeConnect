<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

final class ZoneModelService
{
    public static function cleanCell($v): string {
        $s = (string)$v;
        $s = str_replace("\xEF\xBB\xBF", '', $s);
        $s = str_replace(["\xC2\xA0", "\r", "\n", "\t"], [' ', ' ', ' ', ' '], $s);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    public static function normalizePostalCodeRanges(array $ranges): array {
        $items = [];
        foreach ($ranges as $r) {
            $from = preg_replace('/\D+/', '', (string)($r['from'] ?? ''));
            $to = preg_replace('/\D+/', '', (string)($r['to'] ?? $from));
            if ($from === '') { continue; }
            if ($to === '') { $to = $from; }
            if ((int)$to < (int)$from) { [$from, $to] = [$to, $from]; }
            $width = max(strlen($from), strlen($to));
            $items[] = [
                'from_int' => (int)$from,
                'to_int' => (int)$to,
                'width' => $width,
            ];
        }
        if (!$items) { return []; }
        usort($items, fn($a,$b) => ($a['from_int'] <=> $b['from_int']) ?: ($a['to_int'] <=> $b['to_int']) ?: ($a['width'] <=> $b['width']));
        $merged = [];
        foreach ($items as $it) {
            $lastIndex = count($merged) - 1;
            if ($lastIndex >= 0 && $merged[$lastIndex]['width'] === $it['width'] && $it['from_int'] <= ($merged[$lastIndex]['to_int'] + 1)) {
                if ($it['to_int'] > $merged[$lastIndex]['to_int']) {
                    $merged[$lastIndex]['to_int'] = $it['to_int'];
                }
                continue;
            }
            $merged[] = $it;
        }
        $out = [];
        foreach ($merged as $m) {
            $from = str_pad((string)$m['from_int'], (int)$m['width'], '0', STR_PAD_LEFT);
            $to = str_pad((string)$m['to_int'], (int)$m['width'], '0', STR_PAD_LEFT);
            $out[] = ['from'=>$from, 'to'=>$to, 'label'=>'PLZ '.($from===$to?$from:($from.'-'.$to))];
        }
        return $out;
    }

    public static function postalCodeTokenBounds(string $token): array {
        $token = strtolower(trim($token));
        if ($token === '') { return ['', '']; }
        if (str_contains($token, 'x')) {
            $from = preg_replace('/x/i', '0', $token) ?? '';
            $to = preg_replace('/x/i', '9', $token) ?? '';
            return [$from, $to];
        }
        $digits = preg_replace('/\D+/', '', $token) ?? '';
        return [$digits, $digits];
    }

    public static function parsePostalCodeCell($text): array {
        $text = self::cleanCell($text);
        if ($text === '') return [];
        $text = preg_replace('/\bPLZ\.?\b|\bPlz\.?\b/u', '', $text);
        $out = [];
        if (preg_match_all('/(\d{1,5}x{0,5}|\d{2,5})(?:\s*[-–—]\s*(\d{1,5}x{0,5}|\d{2,5}))?/iu', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                [$from, $fromUpper] = self::postalCodeTokenBounds((string)$hit[1]);
                if (isset($hit[2]) && trim((string)$hit[2]) !== '') {
                    [, $to] = self::postalCodeTokenBounds((string)$hit[2]);
                } else {
                    $to = $fromUpper;
                }
                $out[] = ['from'=>$from, 'to'=>$to, 'label'=>'PLZ '.($from===$to?$from:($from.'-'.$to))];
            }
        }
        return self::normalizePostalCodeRanges($out);
    }

    public static function zoneSignature(array $parsed): string {
        $parts = [];
        $textOnly = !array_filter(array_column($parsed['zones'], 'ranges'));
        foreach ($parsed['zones'] as $zn=>$z) {
            $ranges = [];
            foreach (self::normalizePostalCodeRanges($z['ranges'] ?? []) as $r) {
                $width = max(strlen((string)$r['from']), strlen((string)$r['to']));
                $ranges[] = str_pad((string)$r['from'], $width, '0', STR_PAD_LEFT).'-'.str_pad((string)$r['to'], $width, '0', STR_PAD_LEFT);
            }
            sort($ranges);
            $textName = self::cleanCell($z['name'] ?? '');
            $parts[] = (int)$zn.':'.($textOnly && !$ranges && $textName !== '' && $textName !== 'Zone '.(int)$zn
                ? 'text:'.json_encode($textName, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : implode(',', $ranges));
        }
        sort($parts); return implode('|', $parts);
    }

    public static function requiredTablesReady(PDO $pdo): bool {
        foreach (['freight_zone_models','freight_zone_model_zones','freight_zone_model_plz_ranges','freight_tariff_zone_plz_ranges','freight_pallet_types'] as $table) {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $table)) { return false; }
        }
        return true;
    }

    public static function missingTables(PDO $pdo): array {
        $missing = [];
        // v465: Vollstaendige Importstruktur pruefen. Bisher wurden nur Zonenmodell-/
        // Lademittel-Tabellen geprueft; fehlende Zieltabellen konnten spaeter zu 500ern
        // oder FK-Fehlern fuehren.
        foreach ([
            'freight_countries',
            'freight_pallet_types',
            'freight_zone_models',
            'freight_zone_model_zones',
            'freight_zone_model_plz_ranges',
            'freight_tariff_sets',
            'freight_tariff_zones',
            'freight_tariff_zone_plz_ranges',
            'freight_tariff_price_rows',
            'freight_tariff_prices'
        ] as $table) {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $table)) { $missing[] = $table; }
        }
        return $missing;
    }

    public static function rowExists(PDO $pdo, string $table, int $id): bool {
        if ($id <= 0) { return false; }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) { return false; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE id=:id');
        $stmt->execute([':id'=>$id]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function findIdByCountryAndName(PDO $pdo, string $country, string $name): int {
        $stmt = $pdo->prepare('SELECT id FROM freight_zone_models WHERE country_code=:country AND name=:name ORDER BY id DESC LIMIT 1');
        $stmt->execute([':country'=>$country, ':name'=>$name]);
        return (int)$stmt->fetchColumn();
    }

    public static function ensureContent(PDO $pdo, int $modelId, array $parsed): void {
        if ($modelId <= 0) { throw new RuntimeException('Ungültige Zonenmodell-ID.'); }
        foreach ($parsed['zones'] as $zn=>$z) {
            $zoneNumber = (int)$zn;
            $findZoneModelZone = $pdo->prepare('SELECT id FROM freight_zone_model_zones WHERE zone_model_id=:m AND zone_number=:n ORDER BY id DESC LIMIT 1');
            $findZoneModelZone->execute([':m'=>$modelId, ':n'=>$zoneNumber]);
            $zoneId = (int)$findZoneModelZone->fetchColumn();
            if ($zoneId <= 0) {
                $pdo->prepare('INSERT INTO freight_zone_model_zones (zone_model_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES (:m,:n,:name,NULL,:sort,NOW(),NOW())')
                    ->execute([':m'=>$modelId, ':n'=>$zoneNumber, ':name'=>$z['name'] ?: 'Zone '.$zoneNumber, ':sort'=>$zoneNumber*10]);
                $findZoneModelZone->execute([':m'=>$modelId, ':n'=>$zoneNumber]);
                $zoneId = (int)$findZoneModelZone->fetchColumn();
            }
            if ($zoneId <= 0) { throw new RuntimeException('Zone '.$zoneNumber.' konnte im Zonenmodell nicht angelegt/gefunden werden.'); }
            $i=10;
            foreach ($z['ranges'] as $r) {
                $pdo->prepare('INSERT IGNORE INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:z,:f,:t,:l,:s,NOW(),NOW())')
                    ->execute([':z'=>$zoneId, ':f'=>$r['from'], ':t'=>$r['to'], ':l'=>$r['label'], ':s'=>$i]);
                $i+=10;
            }
        }
    }

    public static function createFromImport(PDO $pdo, array $parsed, string $name): int {
        $missing = self::missingTables($pdo);
        if ($missing) { throw new RuntimeException('Datenbankstruktur für den Import unvollständig. Fehlende Tabellen: '.implode(', ', $missing)); }
        $name = trim($name) ?: ('Import '.$parsed['country'].' '.date('Y-m-d H:i'));
    
        // Wichtig: Zonenmodell zuerst wiederverwenden. Die DB hat UNIQUE(country_code, name).
        // Ein vorhandenes Modell darf den Import nicht abbrechen, sondern wird als Basis genutzt.
        $modelId = self::findIdByCountryAndName($pdo, (string)$parsed['country'], $name);
        if ($modelId > 0 && !empty($parsed['text_zones'])) {
            // Exact text matches were already resolved by findMatching. A name collision
            // must not append regions to, or reinterpret, an unrelated existing model.
            throw new RuntimeException('Der Name des neuen Textzonenmodells ist bereits vergeben. Bitte einen eindeutigen Absendeort verwenden.');
        }
        if ($modelId <= 0) {
            $uid = current_user_id() ?: null;
            try {
                $senderLabel = trim((string)($parsed['sender_location_label'] ?? ''));
                $ins = $pdo->prepare('INSERT INTO freight_zone_models (country_code,name,sender_location_label,description,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:country,:name,:sender,:desc,1,100,:created_by,:updated_by,NOW(),NOW())');
                $ins->execute([':country'=>$parsed['country'], ':name'=>$name, ':sender'=>($senderLabel !== '' ? $senderLabel : $name), ':desc'=>'Aus Frachtmatrix-Import angelegtes zentrales Zonenmodell.', ':created_by'=>$uid, ':updated_by'=>$uid]);
                $modelId = (int)$pdo->lastInsertId();
            } catch (PDOException $e) {
                // 23000/1062 = paralleler/alter vorhandener Datensatz. Danach sauber nachladen.
                if ((string)$e->getCode() !== '23000' && strpos($e->getMessage(), '1062') === false) { throw $e; }
                if (!empty($parsed['text_zones'])) { throw new RuntimeException('Das Textzonenmodell wurde zwischenzeitlich angelegt. Bitte den Import erneut prüfen.', 0, $e); }
                $modelId = self::findIdByCountryAndName($pdo, (string)$parsed['country'], $name);
            }
        }
        if ($modelId <= 0 || !self::rowExists($pdo, 'freight_zone_models', $modelId)) {
            $modelId = self::findIdByCountryAndName($pdo, (string)$parsed['country'], $name);
        }
        if ($modelId <= 0) { throw new RuntimeException('Zonenmodell wurde nicht korrekt angelegt oder gefunden.'); }
    
        self::ensureContent($pdo, $modelId, $parsed);
        return $modelId;
    }

    public static function payloadFromValidation(array $validation, string $senderLocation = ''): array {
        $countryCode = strtoupper(trim((string)($validation['country_code'] ?? '')));
        $zoneNumbers = array_values(array_map('intval', (array)($validation['zone_numbers'] ?? [])));
        $plzRows = (array)($validation['metadata']['plz_rows'] ?? []);
        $senderLocation = trim($senderLocation);
        $zones = [];
        foreach ($zoneNumbers as $zoneNumber) {
            if ($zoneNumber <= 0) { continue; }
            $zones[$zoneNumber] = ['number'=>$zoneNumber, 'name'=>'Zone '.$zoneNumber, 'ranges'=>[]];
        }
        if (in_array(($validation['schema'] ?? ''), ['pallet_weight_text_zones', 'pallet_tier_text_zones', 'freight_weight_text_zones'], true)) {
            $labels = (array)($validation['metadata']['zone_labels'] ?? []);
            if ($countryCode === '' || !$zones || count($labels) !== count($zones)) { return []; }
            foreach ($zones as $zoneNumber => &$zone) {
                $zone['name'] = self::cleanCell($labels[$zoneNumber] ?? '');
                if ($zone['name'] === '') { return []; }
            }
            unset($zone);
            ksort($zones);
            return ['country'=>$countryCode, 'zones'=>$zones, 'sender_location_label'=>$senderLocation, 'text_zones'=>true];
        }
        if ($countryCode === '' || !$zones || !$plzRows) { return []; }
        foreach ($plzRows as $plzRow) {
            foreach ($zoneNumbers as $pos => $zoneNumber) {
                $cell = (string)($plzRow[$pos] ?? '');
                foreach (self::parsePostalCodeCell($cell) as $range) {
                    $zones[$zoneNumber]['ranges'][] = $range;
                }
            }
        }
        $hasRanges = false;
        foreach ($zones as $zoneNumber => $zone) {
            $zones[$zoneNumber]['ranges'] = self::normalizePostalCodeRanges((array)($zone['ranges'] ?? []));
            if ($zones[$zoneNumber]['ranges']) { $hasRanges = true; }
        }
        if (!$hasRanges) { return []; }
        ksort($zones);
        return ['country'=>$countryCode, 'zones'=>$zones, 'sender_location_label'=>$senderLocation];
    }

    public static function findMatching(PDO $pdo, array $parsed): ?array {
        if (empty($parsed['country']) || empty($parsed['zones'])) return null;
        if (!self::requiredTablesReady($pdo)) { return null; }
        $target = self::zoneSignature($parsed);
        $sender = mb_strtolower(trim((string)($parsed['sender_location_label'] ?? '')));
        $senderKey = self::senderKey((string)($parsed['sender_location_label'] ?? ''));
        preg_match_all('/\d+/', (string)($parsed['sender_location_label'] ?? ''), $senderNumberMatches);
        $senderNumbers = array_values(array_unique($senderNumberMatches[0] ?? []));
        $requiredZoneNumbers = array_values(array_map('intval', array_keys((array)$parsed['zones'])));
        sort($requiredZoneNumbers);
        $stmt = $pdo->prepare('SELECT * FROM freight_zone_models WHERE country_code=:country AND is_active=1 ORDER BY sort_order,name,id');
        $stmt->execute([':country'=>$parsed['country']]);
        $signatureMatches = [];
        $senderZoneMatches = [];
        foreach ($stmt->fetchAll() as $model) {
            $zonesStmt = $pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=:id ORDER BY zone_number');
            $zonesStmt->execute([':id'=>$model['id']]); $zones = [];
            foreach ($zonesStmt->fetchAll() as $z) {
                $rs = $pdo->prepare('SELECT * FROM freight_zone_model_plz_ranges WHERE zone_id=:z ORDER BY plz_from,plz_to');
                $rs->execute([':z'=>$z['id']]);
                $ranges=[]; foreach($rs->fetchAll() as $r){ $ranges[]=['from'=>$r['plz_from'],'to'=>$r['plz_to'],'label'=>$r['label'] ?? '']; }
                $zones[(int)$z['zone_number']] = ['number'=>(int)$z['zone_number'], 'name'=>(string)($z['zone_name'] ?? ''), 'ranges'=>$ranges];
            }
            $modelZoneNumbers = array_values(array_map('intval', array_keys($zones)));
            sort($modelZoneNumbers);
            $modelSenderKey = self::senderKey((string)($model['sender_location_label'] ?? ''));
            $modelNameKey = self::senderKey((string)($model['name'] ?? ''));
            if (empty($parsed['text_zones']) && array_filter(array_column($zones, 'ranges')) && $requiredZoneNumbers && $modelZoneNumbers === $requiredZoneNumbers && $senderKey !== '') {
                $senderLooksSame = $modelSenderKey === $senderKey || str_contains($modelSenderKey, $senderKey) || str_contains($modelNameKey, $senderKey);
                if (!$senderLooksSame && $senderNumbers) {
                    foreach ($senderNumbers as $senderNumber) {
                        if ($senderNumber !== '' && (str_contains($modelSenderKey, $senderNumber) || str_contains($modelNameKey, $senderNumber))) {
                            $senderLooksSame = true;
                            break;
                        }
                    }
                }
                if ($senderLooksSame) { $senderZoneMatches[] = $model; }
            }
            $sig = self::zoneSignature(['zones'=>$zones]);
            if ($sig !== $target) { continue; }
            $signatureMatches[] = $model;
            if ($sender !== '') {
                $modelSender = mb_strtolower(trim((string)($model['sender_location_label'] ?? '')));
                if ($modelSender === $sender) { return $model; }
            }
            if ($senderKey !== '') {
                if ($modelSenderKey === $senderKey || str_contains($modelSenderKey, $senderKey) || str_contains($modelNameKey, $senderKey)) {
                    return $model;
                }
            }
        }
        if (count($signatureMatches) === 1) { return $signatureMatches[0]; }
        if (count($senderZoneMatches) === 1) { return $senderZoneMatches[0]; }
        return null;
    }

    public static function senderKey(string $senderLocation): string {
        $senderLocation = strtoupper(trim($senderLocation));
        $senderLocation = strtr($senderLocation, ['Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS','ä'=>'AE','ö'=>'OE','ü'=>'UE']);
        $senderLocation = preg_replace('/[^A-Z0-9]+/', '_', $senderLocation) ?? '';
        $senderLocation = trim($senderLocation, '_');
        return $senderLocation;
    }

    public static function firstPostalCode(array $parsed): string {
        $first = '';
        foreach ((array)($parsed['zones'] ?? []) as $zone) {
            foreach ((array)($zone['ranges'] ?? []) as $range) {
                $candidate = preg_replace('/\D+/', '', (string)($range['from'] ?? '')) ?? '';
                if ($candidate !== '' && ($first === '' || (int)$candidate < (int)$first)) { $first = $candidate; }
            }
        }
        return $first;
    }

    public static function suggestedName(array $parsed): string {
        $country = strtoupper(trim((string)($parsed['country'] ?? '')));
        $senderKey = self::senderKey((string)($parsed['sender_location_label'] ?? ''));
        $firstPlz = self::firstPostalCode($parsed);
        $zoneCount = count((array)($parsed['zones'] ?? []));
        $parts = array_filter([$country, $senderKey, $firstPlz], static fn($v) => trim((string)$v) !== '');
        $prefix = $parts ? implode('_', $parts) : ('Import '.$country);
        return trim($prefix.'_'.($zoneCount > 0 ? $zoneCount : 0).' Zonen');
    }

    public static function detectOrCreate(PDO $pdo, int $setId, array $validation, bool $createMissingZones, string $senderLocation = ''): array {
        $parsed = self::payloadFromValidation($validation, $senderLocation);
        if (!$parsed) { return ['zone_model_id'=>0, 'action'=>'none']; }
        if (!self::requiredTablesReady($pdo)) { return ['zone_model_id'=>0, 'action'=>'missing_tables']; }
        if (trim((string)($parsed['sender_location_label'] ?? '')) === '') { return ['zone_model_id'=>0, 'action'=>'sender_missing']; }
    
        $match = self::findMatching($pdo, $parsed);
        $action = 'matched';
        if (!$match && $createMissingZones) {
            $name = self::suggestedName($parsed);
            if (self::findIdByCountryAndName($pdo, (string)($parsed['country'] ?? ''), $name) > 0) {
                $name .= '_' . substr(sha1(self::zoneSignature($parsed)), 0, 6);
            }
            $modelId = self::createFromImport($pdo, $parsed, $name);
            $match = ['id'=>$modelId, 'name'=>$name];
            $action = 'created';
        }
        $modelId = (int)($match['id'] ?? 0);
        if ($modelId > 0) {
            $pdo->prepare('UPDATE freight_tariff_sets SET zone_model_id=:zone_model_id, updated_by=:uid, updated_at=NOW() WHERE id=:id')
                ->execute([':zone_model_id'=>$modelId, ':uid'=>current_user_id(), ':id'=>$setId]);
        }
        return ['zone_model_id'=>$modelId, 'action'=>$modelId > 0 ? $action : 'not_found'];
    }

}
