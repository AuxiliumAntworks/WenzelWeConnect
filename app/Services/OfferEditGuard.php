<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class OfferEditGuard
{
    public function evaluate(PDO $pdo,int $offerId,array $offer,string $method): array
    {
        if($offerId<=0)return ['state'=>'open','offer'=>$offer];
        if($method!=='POST'&&!\wenzel_offer_status_is_edit_locked((string)($offer['status']??'draft'))){\wenzel_handle_sent_edit_unlock_param($pdo,$offerId);$stmt=$pdo->prepare('SELECT * FROM offers WHERE id=:id');$stmt->execute([':id'=>$offerId]);$offer=$stmt->fetch()?:$offer;}
        if(\wenzel_offer_status_is_edit_locked((string)($offer['status']??'draft')))return ['state'=>'status_locked','offer'=>$offer,'reason'=>\wenzel_offer_edit_lock_reason($offer)];
        if(\wenzel_offer_sent_edit_is_locked($offer))return ['state'=>'sent_locked','offer'=>$offer,'reason'=>'Dieses Angebot wurde bereits an den Kunden übermittelt.'];
        return ['state'=>'open','offer'=>$offer];
    }
}
