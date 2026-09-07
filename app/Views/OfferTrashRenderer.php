<?php
declare(strict_types=1);

namespace App\Views;

final class OfferTrashRenderer
{
    public static function badge(array $offer): string
    {
        if (empty($offer['hidden_at'])) { return ''; }
        return (new ViewRenderer())->render('offers/trash-badge', [
            'hiddenAt' => date('d.m.Y H:i', (int)strtotime((string)$offer['hidden_at'])),
            'hiddenBy' => trim((string)($offer['hidden_by_name'] ?? '')),
            'reason' => trim((string)($offer['hidden_reason'] ?? '')),
        ]);
    }

    public static function actionError(bool $restore, int $offerId, string $message): string
    {
        return (new ViewRenderer())->render('offers/trash-action-error', compact('restore', 'offerId', 'message'));
    }
}
