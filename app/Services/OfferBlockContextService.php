<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

/** Display context for an offer whose block-edit access has already been checked. */
final class OfferBlockContextService
{
    /** @return array{customer_id:int,offer_number:string,cover_intro_mode?:string} */
    public static function load(PDO $pdo, int $offerId): array
    {
        $empty = ['customer_id' => 0, 'offer_number' => ''];
        if ($offerId < 1) { return $empty; }
        try {
            $templateColumn = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offers', 'template_id') ? ',template_id' : '';
            $stmt = $pdo->prepare('SELECT customer_id,offer_number'.$templateColumn.' FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id' => $offerId]);
            $offer = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$offer) { return $empty; }
            return ['customer_id' => (int)$offer['customer_id'], 'offer_number' => trim((string)($offer['offer_number'] ?? '')), 'cover_intro_mode' => OfferPdfTemplateLayout::forOffer($pdo, $offer)];
        } catch (Throwable) {
            return $empty;
        }
    }
}
