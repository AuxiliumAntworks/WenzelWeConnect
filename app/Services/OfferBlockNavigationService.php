<?php
declare(strict_types=1);

namespace App\Services;

final class OfferBlockNavigationService
{
    public static function previousUrl(int $offerId, int $previousId): string
    {
        return $previousId > 0
            ? '/system/offers/block-edit/?offer_id='.$offerId.'&id='.$previousId.'&saved=1'
            : '/system/offers/show?id='.$offerId.'&saved=1';
    }

    public static function nextUrl(int $offerId, int $blockId, int $nextId, bool $freightStep = false, bool $saved = false, bool $completed = false): string
    {
        if ($freightStep) {
            return '/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockId.($saved ? '&saved=1' : '');
        }
        if ($nextId > 0) {
            return '/system/offers/block-edit/?offer_id='.$offerId.'&id='.$nextId
                .($saved ? '&saved=1&from_previous=1&previous_id='.$blockId : '')
                .($completed ? '&previous_completed=1' : '');
        }
        return '/system/offers/show?id='.$offerId
            .($saved ? '&saved=1&last_block=1' : '')
            .($completed ? '&block_completed=1' : '');
    }
}
