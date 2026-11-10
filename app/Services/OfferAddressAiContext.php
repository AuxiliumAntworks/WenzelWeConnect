<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Tenancy\LegacyOfferTenantGate;
use PDO;
use RuntimeException;

/** Authorizes a suggestion only; never updates an offer or exposes its data to the provider. */
final class OfferAddressAiContext
{
    public function requireEditable(PDO $pdo, int $offerId, int $blockId): void
    {
        if (!Auth::can('offers.edit')) { throw new RuntimeException('Zugriff verweigert.', 403); }
        // Paket C-II-b (W2): in the tenant offer path the offer and block must belong to the current tenant.
        LegacyOfferTenantGate::requireBlock($offerId, $blockId);
        $query = $pdo->prepare('SELECT * FROM offers WHERE id=:offer');
        $query->execute([':offer'=>$offerId]);
        $offer = $query->fetch(PDO::FETCH_ASSOC);
        if (!$offer) { throw new RuntimeException('Angebot oder Baustein nicht gefunden.', 404); }
        $query = $pdo->prepare('SELECT b.*, ob.code AS library_code, ob.name AS library_name, ob.block_type, ob.config_json FROM offer_block_instances b LEFT JOIN offer_blocks ob ON ob.id=b.block_id WHERE b.offer_id=:offer AND b.id=:block AND COALESCE(b.is_enabled,1)=1');
        $query->execute([':offer'=>$offerId, ':block'=>$blockId]);
        $block = $query->fetch(PDO::FETCH_ASSOC);
        if (!$block || OfferBlockEditorRegistry::kind($block) !== 'freight_spot') {
            throw new RuntimeException('Angebot oder Tagespreisbaustein nicht gefunden.', 404);
        }
        if (OfferEditLockService::isLocked($offer)) {
            throw new RuntimeException('Der Baustein ist derzeit für die Bearbeitung gesperrt. Bitte das Angebot erneut öffnen.', 409);
        }
    }
}
