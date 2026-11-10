<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Validated source context for a price request started in a SPOT block. */
final class OfferBlockPriceRequestService
{
    public static function load(PDO $pdo, array $input): ?array
    {
        $offerId = (int)($input['source_offer_id'] ?? 0);
        $blockId = (int)($input['source_block_instance_id'] ?? 0);
        if ($offerId === 0 && $blockId === 0) return null;
        // Paket C-II-b2: in the tenant path the SPOT block must belong to the tenant's offer (edit right on the offer).
        if (\App\Tenancy\LegacyOfferTenantGate::active()) {
            try { \App\Tenancy\LegacyOfferTenantGate::requireBlock($offerId, $blockId); }
            catch (\RuntimeException $error) { throw new \DomainException($error->getMessage(), 0, $error); }
        }
        $stmt = $pdo->prepare('SELECT obi.*, ob.code AS library_code, ob.name AS library_name, ob.block_type, ob.config_json, o.customer_id, o.customer_contact_id FROM offer_block_instances obi JOIN offers o ON o.id=obi.offer_id LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.id=:block AND obi.offer_id=:offer AND obi.is_enabled=1');
        $stmt->execute([':block'=>$blockId, ':offer'=>$offerId]);
        $block = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$block || OfferBlockEditorRegistry::kind($block) !== 'freight_spot') {
            throw new \DomainException('Der SPOT-Baustein ist für dieses Angebot nicht verfügbar.');
        }
        $data = json_decode((string)($block['data_json'] ?? '{}'), true);
        return self::prefill($block, is_array($data) ? $data : []);
    }

    public static function prefill(array $block, array $data): array
    {
        $rows = OfferFreightSpotService::filterBusinessRows(OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []));
        // An existing offer price is not a new dispatcher response.
        foreach ($rows as &$row) {
            $row['price'] = '';
            $row['relation_total_price'] = '';
            $row['price_up_to_quantity'] = '';
        }
        unset($row);
        $ltl = OfferFreightSpotService::ltlGroups($rows);
        $ftl = OfferFreightSpotService::ftlGroups($rows);
        return [
            'offer_id'=>(int)$block['offer_id'], 'block_instance_id'=>(int)$block['id'],
            'customer_id'=>(int)($block['customer_id'] ?? 0), 'contact_id'=>(int)($block['customer_contact_id'] ?? 0),
            'type'=>$ltl ? (string)$ltl[0]['spot_type'] : ($ftl ? 'ftl' : 'ltl'),
            'ltl'=>$ltl, 'ftl'=>$ftl,
            'loading_date_from'=>(string)($data['spot_service_date_from'] ?? ''),
            'loading_date_to'=>(string)($data['spot_service_date_to'] ?? ''),
            'transit_time'=>(string)($data['spot_transit_time'] ?? ''),
            'note'=>(string)($data['spot_service_description'] ?? ''),
        ];
    }
}
