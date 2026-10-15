<?php
declare(strict_types=1);

namespace App\Views;

use App\Http\OfferEditAccess;
use App\Services\OfferEditLockService;
use App\Services\OfferStatusService;

final class OfferEditLockRenderer
{
    public static function warning(int $offerId, array $offer, string $requestUri, bool $withActions = true, ?array $actionRights = null): string
    {
        $statusLocked = $offer && OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft'));
        $reason = $offer ? OfferEditLockService::reason($offer) : 'gesperrter Status';
        $allowOverride = !$statusLocked && OfferEditLockService::isSentLocked($offer)
            && ($actionRights === null || !empty($actionRights['sent_edit.unlock']));
        $overrideUrl = OfferEditAccess::withParam($requestUri, 'confirm_sent_block_edit', '1');
        return (new ViewRenderer())->render('offers/edit-lock-warning', compact('offerId', 'reason', 'withActions', 'allowOverride', 'overrideUrl', 'actionRights'));
    }

    public static function page(int $offerId, array $offer, string $requestUri): string
    {
        $warningHtml = self::warning($offerId, $offer, $requestUri);
        return (new ViewRenderer())->render('offers/block-locked', compact('offerId', 'warningHtml'));
    }
}
