<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class OfferLoadingImportContextService
{
    public function load(PDO $pdo, int $offerId, int $blockId): array
    {
        // Paket C-II-b (W2): own tenant check of the service; offer and block must belong to the current tenant.
        \App\Tenancy\LegacyOfferTenantGate::requireBlock($offerId, $blockId);
        $query = $pdo->prepare('SELECT o.customer_id FROM offers o JOIN offer_block_instances b ON b.offer_id=o.id WHERE o.id=:offer AND b.id=:block AND COALESCE(b.is_enabled,1)=1');
        $query->execute([':offer'=>$offerId, ':block'=>$blockId]);
        $customerId = $query->fetchColumn();
        if ($customerId === false) { throw new RuntimeException('Angebot oder Baustein nicht gefunden.', 404); }
        $addresses = SpotPriceRequestService::customerMasterAddresses($pdo, (int)$customerId);
        // Only address fields are needed, never contacts, prices or internal customer notes.
        $addresses = array_map(static fn(array $address): array => array_intersect_key($address, array_flip(['name','street','country','zip','city'])), $addresses);
        return ['catalog'=>LoadEquipmentCatalogService::labels($pdo), 'addresses'=>array_values($addresses)];
    }
}
