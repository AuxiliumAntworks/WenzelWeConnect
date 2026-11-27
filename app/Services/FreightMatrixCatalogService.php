<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

final class FreightMatrixCatalogService
{
    public static function zonesForSet(PDO $pdo, int $setId): array {
        $stmt = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:id ORDER BY CAST(zone_number AS UNSIGNED) ASC, sort_order ASC, id ASC');
        $stmt->execute([':id'=>$setId]);
        return $stmt->fetchAll();
    }

    public static function requireReady(): void
    {
        if (self::tariffReady()) {
            return;
        }

        \App\Views\FreightMatrixReadinessView::render(self::missingTariffItems());
        exit;
    }

    /**
     * Sortierschlüssel nach Menge (Nutzerentscheidung 26.11.2026): führendes „ab“/„bis“ wird ignoriert, bei gleicher
     * Menge gilt exakt vor „bis“ vor „ab“. Bezeichnungen ohne Zahl (z. B. Komplett, „je weitere 100 kg“) folgen danach.
     */
    public static function rowSortToken(array $row): array {
        $label = trim((string)($row['row_label'] ?? $row['label'] ?? ''));
        $labelPlain = mb_strtolower(preg_replace('/\s+/', ' ', $label), 'UTF-8');
        if (preg_match('/^\s*(?:(ab|bis)\s+)?(\d+(?:[\.,]\d+)?)/iu', $label, $m)) {
            $rank = match (mb_strtolower($m[1] ?? '')) { 'bis' => 1, 'ab' => 2, default => 0 };
            return [0, (float)str_replace(',', '.', $m[2]), $rank, $labelPlain, (int)($row['sort_order'] ?? $row['sort'] ?? 0), (int)($row['id'] ?? 0)];
        }
        return [1, 999999999.0, 0, $labelPlain, (int)($row['sort_order'] ?? $row['sort'] ?? 0), (int)($row['id'] ?? 0)];
    }

    public static function compareRows(array $a, array $b): int {
        $ka = self::rowSortToken($a);
        $kb = self::rowSortToken($b);
        return ($ka[0] <=> $kb[0]) ?: ($ka[1] <=> $kb[1]) ?: ($ka[2] <=> $kb[2]) ?: strnatcasecmp((string)$ka[3], (string)$kb[3]) ?: ($ka[4] <=> $kb[4]) ?: ($ka[5] <=> $kb[5]);
    }

    public static function sortRowsByLabel(PDO $pdo, int $tariffSetId): void {
        if ($tariffSetId <= 0) { return; }
        $stmt = $pdo->prepare('SELECT id, row_label, sort_order FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id');
        $stmt->execute([':set_id'=>$tariffSetId]);
        $rows = $stmt->fetchAll();
        usort($rows, [\App\Services\FreightMatrixCatalogService::class, 'compareRows']);
        $upd = $pdo->prepare('UPDATE freight_tariff_price_rows SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND tariff_set_id=:set_id');
        $sort = 10;
        foreach ($rows as $row) { $upd->execute([':sort_order'=>$sort, ':id'=>(int)$row['id'], ':set_id'=>$tariffSetId]); $sort += 10; }
    }

    public static function missingTariffItems(?PDO $pdo = null): array {
        $missing = ['tables' => [], 'columns' => [], 'error' => null];
        try {
            $pdo ??= Database::pdo();
    
            $required = [
                'freight_tariff_sets' => ['id','name','country_code','zone_model_id','country_scope','tariff_basis','pallet_type_code','pallet_type_name','loading_equipment_code','loading_equipment_name','max_weight_from_kg','max_weight_to_kg','currency','is_active','is_default'],
                'freight_zone_models' => ['id','country_code','name','sender_location_label','is_active'],
                'freight_tariff_zones' => ['id','tariff_set_id','zone_number','zone_name'],
                'freight_tariff_price_rows' => ['id','tariff_set_id','pallet_count','row_label'],
                'freight_tariff_prices' => ['id','tariff_set_id','zone_id','price_row_id','net_price'],
                'offer_freight_tariff_lines' => ['id','offer_id','block_instance_id','tariff_set_id','zone_id','price_row_id','pallet_count','net_price','quantity','net_total'],
            ];
    
            foreach ($required as $table => $columns) {
                $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
                if (!$stmt || !$stmt->fetchColumn()) {
                    $missing['tables'][] = $table;
                    continue;
                }
    
                foreach ($columns as $column) {
                    // MariaDB/MySQL akzeptiert Platzhalter in SHOW-COLUMNS-Meta-Abfragen je nach Server/PDO-Modus nicht zuverlässig.
                    // Daher wird der LIKE-Wert sicher gequotet, statt über prepare()/execute() gebunden.
                    $safeTable = str_replace('`', '``', $table);
                    $stmt = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '` LIKE ' . $pdo->quote($column));
                    if (!$stmt || !$stmt->fetchColumn()) {
                        $missing['columns'][] = $table . '.' . $column;
                    }
                }
            }
        } catch (Throwable $e) {
            $missing['error'] = $e->getMessage();
        }
    
        return $missing;
    }

    public static function tariffReady(?PDO $pdo = null): bool {
        $missing = self::missingTariffItems($pdo);
        return empty($missing['tables']) && empty($missing['columns']) && empty($missing['error']);
    }

    public static function countryZonesReady(): bool {
        try {
            $pdo = Database::pdo();
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_country_zones') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_country_zone_plz_ranges');
        } catch (Throwable) { return false; }
    }

    public static function zoneModelsReady(): bool {
        try {
            $pdo = Database::pdo();
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_tariff_sets', 'zone_model_id');
        } catch (Throwable) { return false; }
    }

    public static function zoneModelLabel(array $set): string {
        $label = trim((string)($set['zone_model_name'] ?? ''));
        if ($label === '') { $label = trim((string)($set['country_scope'] ?? '')); }
        if ($label === '') { $label = 'Standard'; }
        $sender = trim((string)($set['zone_model_sender_location'] ?? ''));
        return $sender !== '' && stripos($label, $sender) === false ? ($label.' · '.$sender) : $label;
    }

    public static function zoneModelOptions(PDO $pdo, string $countryCode = ''): array {
        if (!self::zoneModelsReady()) { return []; }
        $countryCode = strtoupper(substr(trim($countryCode), 0, 2));
        if ($countryCode !== '') {
            $stmt = $pdo->prepare('SELECT * FROM freight_zone_models WHERE country_code=:country AND is_active=1 ORDER BY sort_order, name');
            $stmt->execute([':country'=>$countryCode]);
            return $stmt->fetchAll();
        }
        return $pdo->query('SELECT * FROM freight_zone_models WHERE is_active=1 ORDER BY country_code, sort_order, name')->fetchAll();
    }

    public static function ensureZoneModel(PDO $pdo, string $countryCode, string $name, string $senderLabel = '', string $description = ''): int {
        $countryCode = strtoupper(substr(trim($countryCode), 0, 2)) ?: 'AT';
        $name = trim($name) ?: ('Standard '.$countryCode);
        if (!self::zoneModelsReady()) { return 0; }
        $stmt = $pdo->prepare('SELECT id FROM freight_zone_models WHERE country_code=:country AND name=:name LIMIT 1');
        $stmt->execute([':country'=>$countryCode, ':name'=>$name]);
        $id = (int)$stmt->fetchColumn();
        if ($id > 0) { return $id; }
        $insert = $pdo->prepare('INSERT INTO freight_zone_models (country_code,name,sender_location_label,description,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:country,:name,:sender,:description,1,100,:uid,:uid,NOW(),NOW())');
        $insert->execute([':country'=>$countryCode, ':name'=>$name, ':sender'=>($senderLabel !== '' ? $senderLabel : null), ':description'=>($description !== '' ? $description : null), ':uid'=>current_user_id(),':created_by'=>current_user_id(),':updated_by'=>current_user_id()]);
        return (int)$pdo->lastInsertId();
    }

    public static function deletedZoneGuardReady(PDO $pdo): bool {
        // v425: \App\Core\DatabaseSchema::cachedTableExists() cached previously returned false values. When the guard table
        // was created lazily in the same request, the cached false caused the delete guard not
        // to be written. Result: the zone was deleted, then self::syncCountryZonesToSet()
        // recreated it immediately from the zone model/country source. Therefore this function
        // must verify the table without using the cached helper after CREATE TABLE.
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('freight_tariff_deleted_zones'));
            if ($stmt && $stmt->fetchColumn()) { return true; }
    
            $pdo->exec("CREATE TABLE IF NOT EXISTS freight_tariff_deleted_zones (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tariff_set_id INT UNSIGNED NOT NULL,
                zone_number INT UNSIGNED NOT NULL,
                zone_model_id INT UNSIGNED NULL,
                country_code CHAR(2) NULL,
                deleted_by INT UNSIGNED NULL,
                deleted_at DATETIME NOT NULL,
                UNIQUE KEY uq_freight_deleted_zone (tariff_set_id, zone_number),
                INDEX idx_freight_deleted_zone_model (zone_model_id, zone_number),
                INDEX idx_freight_deleted_zone_country (country_code, zone_number)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('freight_tariff_deleted_zones'));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function syncCountryZonesToSet(PDO $pdo, int $setId): void {
        if ($setId <= 0) { return; }
        $stmt = $pdo->prepare('SELECT id, country_code, zone_model_id, country_scope FROM freight_tariff_sets WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$setId]);
        $set = $stmt->fetch();
        if (!$set) { return; }
        $countryCode = strtoupper(trim((string)($set['country_code'] ?? '')));
        if ($countryCode === '') { return; }
    
        $zoneSource = 'country';
        $zones = [];
        $zoneModelId = (int)($set['zone_model_id'] ?? 0);
    
        // v422: Zuerst das konkrete Zonenmodell verwenden. Sonst werden gelöschte Matrix-Zonen
        // beim nächsten Öffnen aus den alten Länder-Zonen wieder automatisch angelegt.
        if ($zoneModelId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones')) {
            $modelZones = $pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=:model_id ORDER BY CAST(zone_number AS UNSIGNED) ASC, sort_order ASC, id ASC');
            $modelZones->execute([':model_id'=>$zoneModelId]);
            $zones = $modelZones->fetchAll();
            if ($zones) { $zoneSource = 'model'; }
        }
    
        // v423: Wenn eine Matrix explizit an ein Zonenmodell gebunden ist, darf NICHT
        // mehr auf die alten Länder-Zonen zurückgefallen werden. Genau dieser Fallback
        // hat gelöschte Zonen nach Speichern/Reload wieder erzeugt.
        if (!$zones && $zoneModelId <= 0 && self::countryZonesReady()) {
            $countryZones = $pdo->prepare('SELECT * FROM freight_country_zones WHERE country_code=:country ORDER BY CAST(zone_number AS UNSIGNED) ASC, sort_order ASC, id ASC');
            $countryZones->execute([':country'=>$countryCode]);
            $zones = $countryZones->fetchAll();
            $zoneSource = 'country';
        }
        if (!$zones) { return; }
    
        // v424: Gelöschte Matrix-Zonen dürfen beim Öffnen/Speichern nicht aus dem Zonenmodell
        // oder aus Länder-Zonen erneut synchronisiert werden. Das ist der Persistenz-Guard.
        $deletedZoneNumbers = [];
        if (self::deletedZoneGuardReady($pdo)) {
            $delStmt = $pdo->prepare('SELECT zone_number FROM freight_tariff_deleted_zones WHERE tariff_set_id=:set_id');
            $delStmt->execute([':set_id'=>$setId]);
            foreach ($delStmt->fetchAll() as $dz) { $deletedZoneNumbers[(int)$dz['zone_number']] = true; }
        }
    
        $findZone = $pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=:set_id AND zone_number=:zone_number LIMIT 1');
        $insertZone = $pdo->prepare('INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at) VALUES (:set_id,:zone_number,:zone_name,:description,:sort_order,NOW(),NOW())');
        $updateZone = $pdo->prepare('UPDATE freight_tariff_zones SET zone_name=:zone_name, description=:description, sort_order=:sort_order, updated_at=NOW() WHERE id=:id');
        $insertRange = $pdo->prepare('INSERT IGNORE INTO freight_tariff_zone_plz_ranges (zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone_id,:country_code,:plz_from,:plz_to,:label,:sort_order,NOW(),NOW())');
    
        $sort = 10;
        foreach ($zones as $cz) {
            $zoneNumber = (int)$cz['zone_number'];
            if ($zoneNumber <= 0) { continue; }
            if (isset($deletedZoneNumbers[$zoneNumber])) { continue; }
            $zoneName = trim((string)($cz['zone_name'] ?? '')) ?: ('Zone '.$zoneNumber);
            $description = (string)($cz['description'] ?? '');
            $sortOrder = $sort;
            $sort += 10;
    
            $findZone->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber]);
            $zoneId = (int)$findZone->fetchColumn();
            if ($zoneId <= 0) {
                $insertZone->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber, ':zone_name'=>$zoneName, ':description'=>$description, ':sort_order'=>$sortOrder]);
                $zoneId = (int)$pdo->lastInsertId();
            } else {
                $updateZone->execute([':id'=>$zoneId, ':zone_name'=>$zoneName, ':description'=>$description, ':sort_order'=>$sortOrder]);
            }
    
            if ($zoneSource === 'model' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_plz_ranges')) {
                $ranges = $pdo->prepare('SELECT * FROM freight_zone_model_plz_ranges WHERE zone_id=:id ORDER BY sort_order, plz_from, plz_to');
                $ranges->execute([':id'=>(int)$cz['id']]);
            } else {
                $ranges = $pdo->prepare('SELECT * FROM freight_country_zone_plz_ranges WHERE country_zone_id=:id ORDER BY sort_order, plz_from, plz_to');
                $ranges->execute([':id'=>(int)$cz['id']]);
            }
            foreach ($ranges->fetchAll() as $r) {
                $insertRange->execute([':zone_id'=>$zoneId, ':country_code'=>$countryCode, ':plz_from'=>$r['plz_from'], ':plz_to'=>$r['plz_to'], ':label'=>$r['label'], ':sort_order'=>$r['sort_order']]);
            }
        }
    }

    public static function syncCountryZonesToAllSets(PDO $pdo, string $countryCode): int {
        $countryCode = strtoupper(trim($countryCode));
        if ($countryCode === '' || !self::countryZonesReady()) { return 0; }
        $stmt = $pdo->prepare('SELECT id FROM freight_tariff_sets WHERE country_code=:country');
        $stmt->execute([':country'=>$countryCode]);
        $count = 0;
        foreach ($stmt->fetchAll() as $row) { self::syncCountryZonesToSet($pdo, (int)$row['id']); $count++; }
        return $count;
    }

    public static function weightClassLabel(array $set): string {
        $from = $set['max_weight_from_kg'] ?? null;
        $to = $set['max_weight_to_kg'] ?? ($set['max_weight_kg'] ?? null);
        $fromTxt = ($from !== null && $from !== '') ? rtrim(rtrim(number_format((float)$from, 2, ',', '.'), '0'), ',') : '0';
        if ($to !== null && $to !== '') {
            $toTxt = rtrim(rtrim(number_format((float)$to, 2, ',', '.'), '0'), ',');
            return $fromTxt.'–'.$toTxt.' kg';
        }
        return 'ab '.$fromTxt.' kg';
    }

    public static function loadingUnitCode(array $set): string {
        $code = trim((string)($set['loading_equipment_code'] ?? ''));
        if ($code === '') { $code = trim((string)($set['pallet_type_code'] ?? '')); }
        if ($code === '') { $code = trim((string)($set['tariff_basis'] ?? '')); }
        return $code !== '' ? $code : 'default';
    }

    public static function loadingUnitLabel(array $set): string {
        $label = trim((string)($set['loading_equipment_name'] ?? ''));
        if ($label === '') { $label = trim((string)($set['pallet_type_name'] ?? '')); }
        if ($label === '') { $label = trim((string)($set['loading_equipment_code'] ?? '')); }
        if ($label === '') { $label = trim((string)($set['pallet_type_code'] ?? '')); }
        return $label !== '' ? $label : 'Lademittel nicht definiert';
    }

    public static function loadingUnitShortLabel(PDO $pdo, array $set): string {
        $short = trim((string)($set['short_label'] ?? $set['loading_equipment_short_label'] ?? $set['pallet_type_short_label'] ?? ''));
        if ($short !== '') { return $short; }
        $code = self::loadingUnitCode($set);
        if ($code !== '' && $code !== 'default' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) {
            try {
                \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo);
                $stmt = $pdo->prepare('SELECT short_label, code FROM freight_pallet_types WHERE code=:code LIMIT 1');
                $stmt->execute([':code'=>$code]);
                $row = $stmt->fetch() ?: [];
                $short = trim((string)($row['short_label'] ?? ''));
                if ($short !== '') { return $short; }
                $short = trim((string)($row['code'] ?? ''));
                if ($short !== '') { return $short; }
            } catch (Throwable) {}
        }
        return $code !== '' && $code !== 'default' ? $code : self::loadingUnitLabel($set);
    }

    public static function priceRowLabel(int $number, string $loadingUnitLabel): string {
        $loadingUnitLabel = trim($loadingUnitLabel);
        if ($loadingUnitLabel === '') { $loadingUnitLabel = 'Lademittel'; }
        return max(1, $number).' '.$loadingUnitLabel;
    }

    public static function palletTypeSelectLabel(array $row): string {
        $name = trim((string)($row['name'] ?? ''));
        $code = trim((string)($row['code'] ?? ''));
        $short = trim((string)($row['short_label'] ?? ''));
        if ($name === '') { $name = $code !== '' ? $code : 'Lademittel'; }
        if ($short === '') { $short = $code; }
        $label = $name;
        if ($short !== '') { $label .= ' ('.$short.')'; }
        $width = trim((string)($row['width_cm'] ?? ''));
        $length = trim((string)($row['length_cm'] ?? ''));
        if ($width !== '' && $length !== '') {
            $fmt = static function(string $value): string {
                return rtrim(rtrim(number_format((float)$value, 2, ',', ''), '0'), ',');
            };
            $label .= ' * '.$fmt($width).' x '.$fmt($length);
        }
        return $label;
    }

    public static function classificationLabel(array $set): string {
        $country = strtoupper((string)($set['country_code'] ?? ''));
        $zoneModel = self::zoneModelLabel($set);
        $loadingUnit = self::loadingUnitLabel($set);
        $parts = [$country, $zoneModel, $loadingUnit, self::weightClassLabel($set)];
        return implode(' → ', array_filter($parts, static fn($v) => trim((string)$v) !== ''));
    }

    public static function filterValue(string $value): string {
        return trim(str_replace(["\r","\n"], '', $value));
    }

    public static function weightTierLabel(?float $from, ?float $to): string {
        $format = static fn(float $value): string => rtrim(rtrim(number_format($value, 3, ',', ''), '0'), ',');
        if ($from !== null && $to !== null) { return $format($from).'–'.$format($to).' kg'; }
        if ($from !== null) { return 'ab '.$format($from).' kg'; }
        if ($to !== null) { return 'bis '.$format($to).' kg'; }
        return '';
    }

    public static function templateRows(PDO $pdo, int $zoneModelId, string $loadUnitCode, int $priceRowCount, bool $includeWeightTiers = false): array {
        if ($zoneModelId <= 0) { throw new RuntimeException('Bitte ein Zonenmodell auswählen.'); }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_plz_ranges')) {
            throw new RuntimeException('Die Zonenmodell-Tabellen sind für den Excel-Download nicht vollständig vorhanden.');
        }
        $modelStmt = $pdo->prepare('SELECT * FROM freight_zone_models WHERE id=:id LIMIT 1');
        $modelStmt->execute([':id'=>$zoneModelId]);
        $model = $modelStmt->fetch();
        if (!$model) { throw new RuntimeException('Das ausgewählte Zonenmodell wurde nicht gefunden.'); }
        $zoneStmt = $pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=:id ORDER BY sort_order, zone_number, id');
        $zoneStmt->execute([':id'=>$zoneModelId]);
        $zones = $zoneStmt->fetchAll() ?: [];
        if (!$zones) { throw new RuntimeException('Das ausgewählte Zonenmodell enthält keine Zonen.'); }
    
        $rangeStmt = $pdo->prepare('SELECT plz_from, plz_to, label FROM freight_zone_model_plz_ranges WHERE zone_id=:zone_id ORDER BY sort_order, plz_from, plz_to, id');
        $rangesByZone = [];
        $maxRangeRows = 1;
        foreach ($zones as $zone) {
            $rangeStmt->execute([':zone_id'=>(int)$zone['id']]);
            $cells = [];
            foreach ($rangeStmt->fetchAll() ?: [] as $range) {
                $from = trim((string)($range['plz_from'] ?? ''));
                $to = trim((string)($range['plz_to'] ?? ''));
                $label = trim((string)($range['label'] ?? ''));
                $cell = ($from !== '' && $to !== '' && $from !== $to) ? ($from.'-'.$to) : ($from ?: $to);
                if ($cell === '' && $label !== '') { $cell = $label; }
                if ($cell !== '') { $cells[] = $cell; }
            }
            $rangesByZone[(int)$zone['id']] = $cells;
            $maxRangeRows = max($maxRangeRows, count($cells));
        }
    
        $rows = [];
        $countryHeader = strtoupper(substr((string)($model['country_code'] ?? ''), 0, 2)) ?: 'AT';
        if ($includeWeightTiers) {
            $header = [$countryHeader, 'Gewicht', 'Gewicht'];
            $subHeader = ['Anzahl', 'von', 'bis'];
            foreach ($zones as $zone) {
                $header[] = 'Zone '.(int)$zone['zone_number'];
                $subHeader[] = implode(', ', (array)($rangesByZone[(int)$zone['id']] ?? []));
            }
            $header[] = 'Info';
            $subHeader[] = '';
            $rows[] = $header;
            $rows[] = $subHeader;
        } else {
            $header = [$countryHeader];
            foreach ($zones as $zone) { $header[] = 'Zone '.(int)$zone['zone_number']; }
            $header[] = 'Info';
            $rows[] = $header;
        }
        if (!$includeWeightTiers) {
            for ($i = 0; $i < $maxRangeRows; $i++) {
                $row = ['PLZ'];
                foreach ($zones as $zone) {
                    $row[] = (string)($rangesByZone[(int)$zone['id']][$i] ?? '');
                }
                $row[] = '';
                $rows[] = $row;
            }
        }
        $loadUnitCode = trim($loadUnitCode) !== '' ? trim($loadUnitCode) : 'EUP';
        $loadUnitName = $loadUnitCode;
        $loadUnitShortLabel = $loadUnitCode;
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) {
            try {
                \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo);
                $loadUnitNameStmt = $pdo->prepare('SELECT name, short_label FROM freight_pallet_types WHERE code=:code LIMIT 1');
                $loadUnitNameStmt->execute([':code'=>$loadUnitCode]);
                $loadUnitRow = $loadUnitNameStmt->fetch() ?: [];
                $loadUnitName = trim((string)($loadUnitRow['name'] ?? $loadUnitCode));
                $loadUnitShortLabel = trim((string)($loadUnitRow['short_label'] ?? ''));
                if ($loadUnitShortLabel === '') { $loadUnitShortLabel = $loadUnitCode; }
            } catch (Throwable) {
                $loadUnitName = $loadUnitCode;
                $loadUnitShortLabel = $loadUnitCode;
            }
        }
        $priceRowCount = max(1, min(200, $priceRowCount));
        for ($i = 1; $i <= $priceRowCount; $i++) {
            $loadUnitCount = $includeWeightTiers ? 1 : $i;
            $row = [$includeWeightTiers ? (string)$loadUnitCount : self::priceRowLabel($loadUnitCount, $loadUnitShortLabel)];
            if ($includeWeightTiers) { $row[] = ''; $row[] = ''; }
            foreach ($zones as $_zone) { $row[] = ''; }
            $row[] = '';
            $rows[] = $row;
        }
        return [$rows, $model, count($zones)];
    }

}
