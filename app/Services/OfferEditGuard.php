<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class OfferEditGuard
{
    public function evaluate(PDO $pdo, int $offerId, array $offer, string $method): array
    {
        if ($offerId <= 0) { return ['state'=>'open', 'offer'=>$offer]; }
        if ($method !== 'POST' && !OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft'))) {
            $statement = $pdo->prepare('SELECT * FROM offers WHERE id=:id');
            $statement->execute([':id'=>$offerId]);
            $offer = $statement->fetch() ?: $offer;
        }
        if (OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft'))) {
            return ['state'=>'status_locked', 'offer'=>$offer, 'reason'=>OfferEditLockService::reason($offer)];
        }
        if (OfferEditLockService::isSentLocked($offer)) {
            return ['state'=>'sent_locked', 'offer'=>$offer, 'reason'=>'Dieses Angebot wurde bereits an den Kunden übermittelt.'];
        }
        return ['state'=>'open','offer'=>$offer];
    }
}
