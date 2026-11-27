<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/**
 * Nutzerauftrag 23.11.2026 (_manual/frachtmatrix-angebotsgebunden.md): jede Frachtmatrix gehört genau einem
 * Angebotsbaustein. Zonen, PLZ, Zeilen, Preise sowie Zonenmodell-Name/-Absendeort und Paketversand-Kennzeichen
 * stehen in der Matrix selbst; zentrale Zonenmodelle und Länderzonen werden nicht mehr gelesen oder geschrieben.
 * Kopierwege (Angebot duplizieren, Leistungsgruppe kopieren, Logistik wiederverwenden) legen eine eigene Kopie an.
 */
final class FreightMatrixOwnership
{
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo, 'freight_tariff_sets', 'owner_offer_id');
    }

    /** Eigentum einer neu angelegten Matrix setzen (nach Migration 538). */
    public static function assign(PDO $pdo, int $setId, int $offerId, int $blockInstanceId): void
    {
        if ($setId <= 0 || $offerId <= 0 || !self::ready($pdo)) { return; }
        $pdo->prepare('UPDATE freight_tariff_sets SET owner_offer_id=:offer, owner_block_instance_id=:block WHERE id=:id')
            ->execute([':offer' => $offerId, ':block' => $blockInstanceId > 0 ? $blockInstanceId : null, ':id' => $setId]);
    }

    /** Zonenmodell-Angaben als Kopie in der Matrix (statt Live-Bezug auf ein zentrales Zonenmodell). */
    public static function storeZoneInfo(PDO $pdo, int $setId, string $zoneModelName, string $senderLocation, bool $parcelShipping): void
    {
        if ($setId <= 0 || !self::ready($pdo)) { return; }
        $pdo->prepare('UPDATE freight_tariff_sets SET zone_model_name=:name, zone_model_sender_location=:sender, is_parcel_shipping=:parcel WHERE id=:id')
            ->execute([
                ':name' => self::limit($zoneModelName, 180),
                ':sender' => self::limit($senderLocation, 180),
                ':parcel' => $parcelShipping ? 1 : 0,
                ':id' => $setId,
            ]);
    }

    /**
     * SELECT-Teil für Zonenmodell-Name/-Absendeort einer Matrix (Alias s, Zonenmodell-Join zm): Altbestand zeigt wie bisher
     * das (nicht mehr gepflegte, damit unveränderliche) Zonenmodell, neue angebotseigene Matrizen ihre kopierten Angaben.
     */
    public static function zoneSelect(PDO $pdo): string
    {
        return self::ready($pdo)
            ? 'COALESCE(zm.name, s.zone_model_name) AS zone_model_name, COALESCE(zm.sender_location_label, s.zone_model_sender_location) AS zone_model_sender_location'
            : 'zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location';
    }

    /** @return array{owned:bool,zone_model_name:string,zone_model_sender_location:string,is_parcel_shipping:bool} */
    public static function zoneInfo(PDO $pdo, int $setId): array
    {
        $empty = ['owned' => false, 'zone_model_name' => '', 'zone_model_sender_location' => '', 'is_parcel_shipping' => false];
        if ($setId <= 0 || !self::ready($pdo)) { return $empty; }
        $stmt = $pdo->prepare('SELECT owner_offer_id, zone_model_name, zone_model_sender_location, is_parcel_shipping FROM freight_tariff_sets WHERE id=:id');
        $stmt->execute([':id' => $setId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return $empty; }
        return [
            'owned' => $row['owner_offer_id'] !== null,
            'zone_model_name' => trim((string)($row['zone_model_name'] ?? '')),
            'zone_model_sender_location' => trim((string)($row['zone_model_sender_location'] ?? '')),
            'is_parcel_shipping' => (int)($row['is_parcel_shipping'] ?? 0) === 1,
        ];
    }

    /**
     * Schreibzugriffe des Editors nur auf die Matrix des eigenen Bausteins. Matrizen ohne Eigentum (Altbestand vor
     * Migration 539) bleiben bis zur Migration bearbeitbar wie bisher.
     */
    public static function assertEditable(PDO $pdo, int $setId, int $offerId, int $blockInstanceId): void
    {
        if ($setId <= 0 || !self::ready($pdo)) { return; }
        $stmt = $pdo->prepare('SELECT owner_offer_id, owner_block_instance_id FROM freight_tariff_sets WHERE id=:id');
        $stmt->execute([':id' => $setId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new RuntimeException('Frachtmatrix wurde nicht gefunden.'); }
        if ($row['owner_offer_id'] === null) { return; }
        $ownerBlock = (int)($row['owner_block_instance_id'] ?? 0);
        if ((int)$row['owner_offer_id'] !== $offerId || ($ownerBlock > 0 && $blockInstanceId > 0 && $ownerBlock !== $blockInstanceId)) {
            throw new RuntimeException('Diese Frachtmatrix gehört zu einem anderen Angebot.');
        }
    }

    /**
     * Eigene Kopie einer Matrix für einen Zielbaustein (Kopf, Zonen, PLZ, Zeilen, Preise).
     * @return array{set_id:int,zones:array<int,int>,rows:array<int,int>} alte → neue IDs
     */
    public static function copy(PDO $pdo, int $sourceSetId, int $offerId, int $blockInstanceId, ?int $actorId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id');
        $stmt->execute([':id' => $sourceSetId]);
        $set = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$set) { throw new RuntimeException('Frachtmatrix für die Kopie wurde nicht gefunden.'); }
        $columns = DatabaseSchema::cachedColumns($pdo, 'freight_tariff_sets');
        unset($set['id']);
        $set['matrix_key'] = 'offer_import_copy_'.date('Ymd_His').'_'.bin2hex(random_bytes(4));
        $set['is_default'] = 0;
        $set['created_by'] = $actorId;
        $set['updated_by'] = $actorId;
        $set['created_at'] = date('Y-m-d H:i:s');
        $set['updated_at'] = date('Y-m-d H:i:s');
        if (isset($columns['owner_offer_id'])) {
            $set['owner_offer_id'] = $offerId;
            $set['owner_block_instance_id'] = $blockInstanceId > 0 ? $blockInstanceId : null;
            $set['source_offer_matrix_id'] = null;
            $set['migrated_from_tariff_set_id'] = null;
        }
        $newSetId = self::insert($pdo, 'freight_tariff_sets', array_intersect_key($set, $columns));

        $zoneMap = [];
        $zoneColumns = DatabaseSchema::cachedColumns($pdo, 'freight_tariff_zones');
        $zones = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:id ORDER BY id');
        $zones->execute([':id' => $sourceSetId]);
        foreach ($zones->fetchAll(PDO::FETCH_ASSOC) as $zone) {
            $old = (int)$zone['id'];
            unset($zone['id']);
            $zone['tariff_set_id'] = $newSetId;
            if (array_key_exists('migrated_from_zone_id', $zone)) { $zone['migrated_from_zone_id'] = null; }
            $zoneMap[$old] = self::insert($pdo, 'freight_tariff_zones', array_intersect_key($zone, $zoneColumns));
        }
        if ($zoneMap) {
            $ranges = $pdo->prepare('SELECT * FROM freight_tariff_zone_plz_ranges WHERE zone_id IN ('.implode(',', array_map('intval', array_keys($zoneMap))).') ORDER BY id');
            $ranges->execute();
            $rangeColumns = DatabaseSchema::cachedColumns($pdo, 'freight_tariff_zone_plz_ranges');
            foreach ($ranges->fetchAll(PDO::FETCH_ASSOC) as $range) {
                unset($range['id']);
                $range['zone_id'] = $zoneMap[(int)$range['zone_id']];
                self::insert($pdo, 'freight_tariff_zone_plz_ranges', array_intersect_key($range, $rangeColumns));
            }
        }

        $rowMap = [];
        $rowColumns = DatabaseSchema::cachedColumns($pdo, 'freight_tariff_price_rows');
        $rows = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY id');
        $rows->execute([':id' => $sourceSetId]);
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $old = (int)$row['id'];
            unset($row['id']);
            $row['tariff_set_id'] = $newSetId;
            foreach (['source_offer_matrix_row_id', 'migrated_from_price_row_id'] as $origin) {
                if (array_key_exists($origin, $row)) { $row[$origin] = null; }
            }
            $rowMap[$old] = self::insert($pdo, 'freight_tariff_price_rows', array_intersect_key($row, $rowColumns));
        }

        $prices = $pdo->prepare('SELECT price_row_id, zone_id, net_price, currency FROM freight_tariff_prices WHERE tariff_set_id=:id ORDER BY id');
        $prices->execute([':id' => $sourceSetId]);
        $insertPrice = $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at) VALUES (:set, :row, :zone, :price, :currency, NOW(), NOW())');
        foreach ($prices->fetchAll(PDO::FETCH_ASSOC) as $price) {
            $row = $rowMap[(int)$price['price_row_id']] ?? 0;
            $zone = $zoneMap[(int)$price['zone_id']] ?? 0;
            if ($row <= 0 || $zone <= 0) { continue; }
            $insertPrice->execute([':set' => $newSetId, ':row' => $row, ':zone' => $zone, ':price' => $price['net_price'], ':currency' => $price['currency']]);
        }

        // Mandantenzuordnung: Mandant des Zielangebots, sonst wie die Quelle.
        if (DatabaseSchema::cachedTableExists($pdo, 'tenant_offer_resources')) {
            $tenant = 0;
            if (DatabaseSchema::cachedHasColumn($pdo, 'offers', 'tenant_id')) {
                $offerTenant = $pdo->prepare('SELECT tenant_id FROM offers WHERE id=:id');
                $offerTenant->execute([':id' => $offerId]);
                $tenant = (int)($offerTenant->fetchColumn() ?: 0);
            }
            if ($tenant <= 0) {
                $owner = $pdo->prepare("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=:id");
                $owner->execute([':id' => $sourceSetId]);
                $tenant = (int)($owner->fetchColumn() ?: 0);
            }
            if ($tenant > 0) {
                $pdo->prepare("INSERT INTO tenant_offer_resources (resource_kind, resource_id, owner_tenant_id) VALUES ('tariff', :id, :tenant)")
                    ->execute([':id' => $newSetId, ':tenant' => $tenant]);
            }
        }
        return ['set_id' => $newSetId, 'zones' => $zoneMap, 'rows' => $rowMap];
    }

    /**
     * Nach einem Kopierweg (Angebot duplizieren, Leistungsgruppe kopieren, Logistik wiederverwenden): verweist der
     * Zielbaustein auf eine Matrix, die nicht ihm gehört, erhält er eine eigene Kopie; Preiszeilen, Abbild,
     * Zonenaufschläge und Bausteindaten des Zielbausteins werden auf die Kopie umgestellt. Preise und Inhalte bleiben gleich.
     * Muss innerhalb der Transaktion des Kopierwegs laufen. @return int neue Matrix-ID oder 0
     */
    public static function detachCopiedBlock(PDO $pdo, int $offerId, int $blockInstanceId, ?int $actorId): int
    {
        if ($offerId <= 0 || $blockInstanceId <= 0 || !self::ready($pdo)) { return 0; }
        $blockStmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id AND offer_id=:offer');
        $blockStmt->execute([':id' => $blockInstanceId, ':offer' => $offerId]);
        $raw = $blockStmt->fetchColumn();
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $setId = is_array($data) ? (int)($data['freight_tariff_set_id'] ?? 0) : 0;
        if ($setId <= 0) { return 0; }
        $ownerStmt = $pdo->prepare('SELECT owner_offer_id, owner_block_instance_id FROM freight_tariff_sets WHERE id=:id');
        $ownerStmt->execute([':id' => $setId]);
        $owner = $ownerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$owner) { return 0; }
        if ((int)($owner['owner_offer_id'] ?? 0) === $offerId && (int)($owner['owner_block_instance_id'] ?? 0) === $blockInstanceId) { return 0; }

        $copy = self::copy($pdo, $setId, $offerId, $blockInstanceId, $actorId);
        $newSetId = $copy['set_id'];
        $scope = ['offer' => $offerId, 'block' => $blockInstanceId, 'old' => $setId];

        $updRow = $pdo->prepare('UPDATE offer_freight_tariff_lines SET price_row_id=:new WHERE offer_id=:offer AND block_instance_id=:block AND tariff_set_id=:old AND price_row_id=:from');
        foreach ($copy['rows'] as $from => $to) { $updRow->execute([':new' => $to, ':from' => $from] + self::named($scope)); }
        $updZone = $pdo->prepare('UPDATE offer_freight_tariff_lines SET zone_id=:new WHERE offer_id=:offer AND block_instance_id=:block AND tariff_set_id=:old AND zone_id=:from');
        foreach ($copy['zones'] as $from => $to) { $updZone->execute([':new' => $to, ':from' => $from] + self::named($scope)); }
        $pdo->prepare('UPDATE offer_freight_tariff_lines SET tariff_set_id=:new WHERE offer_id=:offer AND block_instance_id=:block AND tariff_set_id=:old')
            ->execute([':new' => $newSetId] + self::named($scope));

        if (DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) {
            $matrices = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer AND block_instance_id=:block AND source_tariff_set_id=:old');
            $matrices->execute(self::named($scope));
            $matrixIds = array_map('intval', $matrices->fetchAll(PDO::FETCH_COLUMN));
            if ($matrixIds) {
                $in = implode(',', $matrixIds);
                $snapRow = $pdo->prepare('UPDATE offer_freight_matrix_rows SET source_price_row_id=:new WHERE offer_matrix_id IN ('.$in.') AND source_price_row_id=:from');
                foreach ($copy['rows'] as $from => $to) { $snapRow->execute([':new' => $to, ':from' => $from]); }
                $snapZone = $pdo->prepare('UPDATE offer_freight_matrix_cells SET source_zone_id=:new WHERE offer_matrix_id IN ('.$in.') AND source_zone_id=:from');
                foreach ($copy['zones'] as $from => $to) { $snapZone->execute([':new' => $to, ':from' => $from]); }
                $pdo->prepare('UPDATE offer_freight_matrices SET source_tariff_set_id=:new WHERE id IN ('.$in.')')->execute([':new' => $newSetId]);
            }
        }
        if (DatabaseSchema::cachedTableExists($pdo, 'offer_freight_price_adjustments')) {
            $pdo->prepare('UPDATE offer_freight_price_adjustments SET tariff_set_id=:new WHERE offer_id=:offer AND block_instance_id=:block AND tariff_set_id=:old')
                ->execute([':new' => $newSetId] + self::named($scope));
        }
        $data['freight_tariff_set_id'] = $newSetId;
        $pdo->prepare('UPDATE offer_block_instances SET data_json=:data WHERE id=:id AND offer_id=:offer')
            ->execute([':data' => json_encode($data, JSON_UNESCAPED_UNICODE), ':id' => $blockInstanceId, ':offer' => $offerId]);
        return $newSetId;
    }

    /** Alle Frachtbausteine eines Angebots nach einem Kopierweg ablösen. @param list<int>|null $blockIds */
    public static function detachCopiedOffer(PDO $pdo, int $offerId, ?array $blockIds, ?int $actorId): void
    {
        if ($offerId <= 0 || !self::ready($pdo)) { return; }
        $stmt = $pdo->prepare("SELECT id FROM offer_block_instances WHERE offer_id=:offer AND data_json LIKE '%freight_tariff_set_id%'");
        $stmt->execute([':offer' => $offerId]);
        $filter = $blockIds === null ? null : array_flip(array_map('intval', $blockIds));
        foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $blockId) {
            if ($filter !== null && !isset($filter[$blockId])) { continue; }
            self::detachCopiedBlock($pdo, $offerId, $blockId, $actorId);
        }
    }

    /** @return array<string,int> */
    private static function named(array $scope): array
    {
        return [':offer' => $scope['offer'], ':block' => $scope['block'], ':old' => $scope['old']];
    }

    /** PLZ-Bereiche aus der Importdatei direkt in die Matrixzone schreiben (ersetzt die bisherigen Bereiche der Zone). */
    public static function replaceZoneRanges(PDO $pdo, int $zoneId, string $countryCode, array $ranges): void
    {
        if ($zoneId <= 0) { return; }
        $pdo->prepare('DELETE FROM freight_tariff_zone_plz_ranges WHERE zone_id=:id')->execute([':id' => $zoneId]);
        $insert = $pdo->prepare('INSERT INTO freight_tariff_zone_plz_ranges (zone_id, country_code, plz_from, plz_to, label, sort_order, created_at, updated_at) VALUES (:zone, :country, :from, :to, :label, :sort, NOW(), NOW())');
        $sort = 10;
        foreach ($ranges as $range) {
            $from = self::limit((string)($range['from'] ?? ''), 12);
            $to = self::limit((string)($range['to'] ?? $from), 12);
            if ($from === '') { continue; }
            $label = trim((string)($range['label'] ?? ''));
            $insert->execute([':zone' => $zoneId, ':country' => $countryCode !== '' ? $countryCode : 'AT', ':from' => $from, ':to' => $to !== '' ? $to : $from, ':label' => $label !== '' ? self::limit($label, 120) : null, ':sort' => $sort]);
            $sort += 10;
        }
    }

    private static function insert(PDO $pdo, string $table, array $values): int
    {
        $cols = array_keys($values);
        $marks = array_map(static fn(string $c): string => ':'.$c, $cols);
        $pdo->prepare('INSERT INTO '.$table.' ('.implode(',', $cols).') VALUES ('.implode(',', $marks).')')
            ->execute(array_combine($marks, array_values($values)));
        $id = method_exists($pdo, 'lastInsertIdForTable') ? $pdo->lastInsertIdForTable($table) : $pdo->lastInsertId();
        if ((int)$id <= 0) { $id = $pdo->lastInsertId(); }
        if ((int)$id <= 0) { throw new RuntimeException('Kopie der Frachtmatrix konnte nicht gespeichert werden ('.$table.').'); }
        return (int)$id;
    }

    private static function limit(string $value, int $length): string
    {
        $value = trim($value);
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
    }
}
