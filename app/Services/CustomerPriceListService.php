<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerPriceListService
{
    public static function isReady(PDO $pdo): bool
    {
        return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_price_lists') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_price_list_items');
    }

    /** @return list<array<string,mixed>> */
    public static function forCustomer(PDO $pdo, int $customerId): array
    {
        if ($customerId < 1 || !self::isReady($pdo)) { return []; }
        $stmt = $pdo->prepare('SELECT p.*,o.offer_number,o.title AS offer_title,(SELECT COUNT(*) FROM customer_price_list_items i WHERE i.price_list_id=p.id AND i.is_active=1) AS item_count FROM customer_price_lists p JOIN offers o ON o.id=p.source_offer_id WHERE p.customer_id=:customer_id ORDER BY p.version_no DESC,p.id DESC');
        $stmt->execute([':customer_id' => $customerId]);
        $lists=$stmt->fetchAll() ?: [];
        $itemsStmt=$pdo->prepare('SELECT id,price_list_id,title,description,unit_label,unit_price,currency FROM customer_price_list_items WHERE price_list_id=:id AND is_active=1 ORDER BY sort_order,id');
        foreach($lists as &$list){$itemsStmt->execute([':id'=>(int)$list['id']]);$list['items']=$itemsStmt->fetchAll()?:[];}
        unset($list);
        return $lists;
    }

    /** @return list<array<string,mixed>> */
    public static function offerOptions(PDO $pdo, int $customerId): array
    {
        if ($customerId < 1 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers')) { return []; }
        $stmt = $pdo->prepare("SELECT id,offer_number,title,status,offer_date,valid_until,currency FROM offers WHERE customer_id=:customer_id AND status NOT IN ('cancelled','archived') ORDER BY COALESCE(offer_date,'1000-01-01') DESC,id DESC");
        $stmt->execute([':customer_id' => $customerId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return list<array<string,mixed>> */
    public static function usageForOffer(PDO $pdo, int $offerId): array
    {
        if ($offerId < 1 || !self::isReady($pdo)) { return []; }
        $stmt=$pdo->prepare('SELECT id,customer_id,version_no,name,status,created_at,activated_at FROM customer_price_lists WHERE source_offer_id=:offer_id ORDER BY version_no DESC,id DESC');
        $stmt->execute([':offer_id'=>$offerId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function generateFromOffer(PDO $pdo, int $customerId, int $offerId, int $userId): int
    {
        if (!self::isReady($pdo)) { throw new RuntimeException('Die Preislisten-Migration 306 wurde noch nicht ausgeführt.'); }
        $offerStmt = $pdo->prepare('SELECT id,customer_id,offer_number,title,currency,offer_date,valid_until FROM offers WHERE id=:id AND customer_id=:customer_id LIMIT 1');
        $offerStmt->execute([':id' => $offerId, ':customer_id' => $customerId]);
        $offer = $offerStmt->fetch();
        if (!$offer) { throw new RuntimeException('Das gewählte Angebot gehört nicht zu diesem Kunden.'); }
        $items = self::offerItems($pdo, $offerId, (string)($offer['currency'] ?? 'EUR'));
        if (!$items) { throw new RuntimeException('Das Angebot enthält keine preislich verwertbaren Positionen.'); }

        $pdo->beginTransaction();
        try {
            $versionStmt = $pdo->prepare('SELECT COALESCE(MAX(version_no),0)+1 FROM customer_price_lists WHERE customer_id=:customer_id FOR UPDATE');
            $versionStmt->execute([':customer_id' => $customerId]);
            $version = max(1, (int)$versionStmt->fetchColumn());
            $name = 'Preisliste '.(string)$offer['offer_number'].' · Version '.$version;
            $insert = $pdo->prepare('INSERT INTO customer_price_lists (customer_id,source_offer_id,version_no,name,currency,status,valid_from,valid_to,created_by,created_at,updated_at) VALUES (:customer_id,:source_offer_id,:version_no,:name,:currency,"draft",:valid_from,:valid_to,:created_by,NOW(),NOW())');
            $insert->execute([
                ':customer_id' => $customerId,
                ':source_offer_id' => $offerId,
                ':version_no' => $version,
                ':name' => $name,
                ':currency' => strtoupper((string)($offer['currency'] ?: 'EUR')),
                ':valid_from' => $offer['offer_date'] ?: null,
                ':valid_to' => $offer['valid_until'] ?: null,
                ':created_by' => $userId ?: null,
            ]);
            $priceListId = (int)$pdo->lastInsertId();
            $itemInsert = $pdo->prepare('INSERT INTO customer_price_list_items (price_list_id,source_type,source_id,service_code,title,description,unit_label,unit_price,currency,sort_order,is_active,created_at) VALUES (:price_list_id,:source_type,:source_id,:service_code,:title,:description,:unit_label,:unit_price,:currency,:sort_order,1,NOW())');
            foreach ($items as $sort => $item) {
                $itemInsert->execute([
                    ':price_list_id' => $priceListId,
                    ':source_type' => $item['source_type'], ':source_id' => $item['source_id'],
                    ':service_code' => $item['service_code'], ':title' => $item['title'],
                    ':description' => $item['description'], ':unit_label' => $item['unit_label'],
                    ':unit_price' => $item['unit_price'], ':currency' => $item['currency'], ':sort_order' => ($sort + 1) * 10,
                ]);
            }
            $pdo->commit();
            return $priceListId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function activate(PDO $pdo, int $customerId, int $priceListId, int $userId): void
    {
        if (!self::isReady($pdo)) { throw new RuntimeException('Die Preislisten-Funktion ist noch nicht verfügbar.'); }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id FROM customer_price_lists WHERE id=:id AND customer_id=:customer_id AND status IN ("draft","active") FOR UPDATE');
            $stmt->execute([':id' => $priceListId, ':customer_id' => $customerId]);
            if (!$stmt->fetchColumn()) { throw new RuntimeException('Die Preisliste ist ungültig oder bereits archiviert.'); }
            $pdo->prepare('UPDATE customer_price_lists SET status="archived",updated_at=NOW() WHERE customer_id=:customer_id AND status="active" AND id<>:id')->execute([':customer_id' => $customerId, ':id' => $priceListId]);
            $pdo->prepare('UPDATE customer_price_lists SET status="active",activated_by=:user_id,activated_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':user_id' => $userId ?: null, ':id' => $priceListId]);
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_request_access_tokens') && isset(\App\Core\DatabaseSchema::cachedColumns($pdo, 'customer_request_access_tokens')['price_list_id'])) {
                $pdo->prepare('UPDATE customer_request_access_tokens SET price_list_id=:price_list_id,updated_at=NOW() WHERE customer_id=:customer_id AND delivery_input_mode IN ("price_list","both")')->execute([':price_list_id'=>$priceListId,':customer_id'=>$customerId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function configureAccess(PDO $pdo, int $customerId, string $accessType, string $mode, ?int $priceListId): void
    {
        $mode = in_array($mode, ['time_window', 'price_list', 'both'], true) ? $mode : 'time_window';
        if ($mode !== 'time_window') {
            if (!$priceListId || !self::activeBelongsToCustomer($pdo, $priceListId, $customerId)) {
                throw new RuntimeException('Bitte eine aktive Preisliste dieses Kunden auswählen.');
            }
        } else { $priceListId = null; }
        $stmt = $pdo->prepare('UPDATE customer_request_access_tokens SET delivery_input_mode=:mode,price_list_id=:price_list_id,updated_at=NOW() WHERE customer_id=:customer_id AND access_type=:access_type');
        $stmt->execute([':mode' => $mode, ':price_list_id' => $priceListId, ':customer_id' => $customerId, ':access_type' => $accessType]);
    }

    /** @return array{list:array<string,mixed>,items:list<array<string,mixed>>}|null */
    public static function activeSelection(PDO $pdo, int $priceListId, int $customerId): ?array
    {
        if ($priceListId < 1 || !self::isReady($pdo)) { return null; }
        $stmt = $pdo->prepare('SELECT * FROM customer_price_lists WHERE id=:id AND customer_id=:customer_id AND status="active" LIMIT 1');
        $stmt->execute([':id' => $priceListId, ':customer_id' => $customerId]);
        $list = $stmt->fetch();
        if (!$list) { return null; }
        $itemsStmt = $pdo->prepare('SELECT * FROM customer_price_list_items WHERE price_list_id=:id AND is_active=1 ORDER BY sort_order,id');
        $itemsStmt->execute([':id' => $priceListId]);
        return ['list' => $list, 'items' => $itemsStmt->fetchAll() ?: []];
    }

    /** @return list<array<string,mixed>> */
    public static function selectedSnapshots(array $availableItems, mixed $submittedIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($submittedIds) ? $submittedIds : []), static fn(int $id): bool => $id > 0)));
        $allowed = array_fill_keys($ids, true);
        $result = [];
        foreach ($availableItems as $item) {
            $id = (int)($item['id'] ?? 0);
            if (!isset($allowed[$id])) { continue; }
            $quantity = 1.0;
            $price = (float)($item['unit_price'] ?? 0);
            $result[] = [
                'price_list_id' => (int)$item['price_list_id'], 'price_list_item_id' => $id,
                'service_code' => (string)$item['service_code'], 'title' => (string)$item['title'],
                'description' => (string)($item['description'] ?? ''), 'quantity' => $quantity,
                'unit_label' => (string)($item['unit_label'] ?? ''), 'unit_price' => $price,
                'line_total' => $price * $quantity, 'currency' => (string)($item['currency'] ?? 'EUR'),
            ];
        }
        return $result;
    }

    private static function activeBelongsToCustomer(PDO $pdo, int $priceListId, int $customerId): bool
    {
        if (!self::isReady($pdo)) { return false; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_price_lists WHERE id=:id AND customer_id=:customer_id AND status="active"');
        $stmt->execute([':id' => $priceListId, ':customer_id' => $customerId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** @return list<array<string,mixed>> */
    private static function offerItems(PDO $pdo, int $offerId, string $currency): array
    {
        $out = [];
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_items')) {
            $stmt = $pdo->prepare('SELECT id,title,description,unit,unit_price,sort_order FROM offer_items WHERE offer_id=:offer_id AND item_type IN ("position","optional") AND unit_price IS NOT NULL ORDER BY sort_order,id');
            $stmt->execute([':offer_id' => $offerId]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $title = trim((string)$row['title']);
                if ($title === '') { continue; }
                $out[] = ['source_type'=>'offer_item','source_id'=>(int)$row['id'],'service_code'=>'offer-item-'.(int)$row['id'],'title'=>$title,'description'=>(string)($row['description'] ?? ''),'unit_label'=>(string)($row['unit'] ?? ''),'unit_price'=>(float)$row['unit_price'],'currency'=>$currency];
            }
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_tariff_lines')) {
            $stmt = $pdo->prepare('SELECT id,route_label,from_text,to_text,note,net_price,pallet_count,sort_order FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND net_price IS NOT NULL ORDER BY sort_order,id');
            $stmt->execute([':offer_id' => $offerId]);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $route = trim(implode(' → ', array_values(array_filter([(string)($row['from_text'] ?? ''), (string)($row['to_text'] ?? '')], static fn(string $v): bool => trim($v) !== ''))));
                $title = trim((string)($row['route_label'] ?? '')) ?: ($route ?: 'Frachtleistung');
                $description = trim(($route !== '' && $route !== $title ? $route."\n" : '').(string)($row['note'] ?? ''));
                $out[] = ['source_type'=>'freight_line','source_id'=>(int)$row['id'],'service_code'=>'freight-line-'.(int)$row['id'],'title'=>$title,'description'=>$description,'unit_label'=>((int)($row['pallet_count'] ?? 0) > 0 ? 'je '.(int)$row['pallet_count'].' Palette(n)' : 'je Sendung'),'unit_price'=>(float)$row['net_price'],'currency'=>$currency];
            }
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
            $stmt = $pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1 AND data_json IS NOT NULL ORDER BY sort_order,id');
            $stmt->execute([':offer_id' => $offerId]);
            foreach ($stmt->fetchAll() ?: [] as $block) {
                $data = json_decode((string)$block['data_json'], true);
                foreach ((array)($data['service_options'] ?? []) as $index => $item) {
                    if (!is_array($item)) { continue; }
                    $title = trim((string)($item['title'] ?? ''));
                    $rawPrice = str_replace(',', '.', trim((string)($item['price_value'] ?? '')));
                    $mode = strtolower((string)($item['price_mode'] ?? 'absolute'));
                    $customKind = OfferServiceCustomParameter::kind($mode);
                    if ($customKind !== 'eur' && !in_array($mode, ['absolute','per_booking','per_aviso','per_time_slot_booking','per_sms','per_package','absolute_collection','man_15','man_30','man_hour'], true)) { continue; }
                    if ($title === '' || !is_numeric($rawPrice)) { continue; }
                    $customTexts = $customKind === 'eur' ? OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null) : [];
                    if ($customKind === 'eur' && !isset($customTexts[$mode])) throw new \DomainException('Textstand des eigenen Leistungsparameters fehlt.');
                    $unit = $customKind === 'eur' ? $customTexts[$mode]['unit'] : ['absolute'=>'je Lieferung','per_booking'=>'je Buchung','per_aviso'=>'je Aviso','per_sms'=>'je SMS','per_package'=>'je Paket','absolute_collection'=>'des einzuhebenden Betrags','per_time_slot_booking'=>'je Zeitfensterbuchung','man_15'=>'je Mann / 15 Min.','man_30'=>'je Mann / 30 Min.','man_hour'=>'je Mann / Stunde'][$mode];
                    $out[] = ['source_type'=>'offer_service','source_id'=>(int)$block['id'],'service_code'=>'offer-service-'.(int)$block['id'].'-'.(int)$index,'title'=>$title,'description'=>(string)($item['description'] ?? ''),'unit_label'=>$unit,'unit_price'=>(float)$rawPrice,'currency'=>$currency];
                }
            }
        }
        return $out;
    }
}
