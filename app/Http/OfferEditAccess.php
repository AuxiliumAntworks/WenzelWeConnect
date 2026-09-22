<?php
declare(strict_types=1);

namespace App\Http;

use App\Services\OfferEditLockService;
use App\Views\OfferEditLockRenderer;
use PDO;

/** Request coordination; route/controller access checks remain upstream. */
final class OfferEditAccess
{
    public static function confirmed(array $query, array $post): bool
    {
        return (string)($query['confirm_sent_block_edit'] ?? $post['confirm_sent_block_edit'] ?? $query['confirm_sent_edit'] ?? $post['confirm_sent_edit'] ?? '') === '1';
    }

    public static function withParam(string $uri, string $key, string $value): string
    {
        if ($uri === '') { $uri = '/system/offers'; }
        $parts = parse_url($uri);
        $path = (string)($parts['path'] ?? '/system/offers');
        $query = [];
        if (!empty($parts['query'])) { parse_str((string)$parts['query'], $query); }
        $query[$key] = $value;
        return $path.'?'.http_build_query($query);
    }

    public static function withoutConfirmation(string $uri): string
    {
        if ($uri === '') { return '/system/offers'; }
        $parts = parse_url($uri);
        $path = (string)($parts['path'] ?? '/system/offers');
        $query = [];
        if (!empty($parts['query'])) { parse_str((string)$parts['query'], $query); }
        unset($query['confirm_sent_block_edit'], $query['confirm_sent_edit']);
        return $path.($query ? '?'.http_build_query($query) : '');
    }

    public static function handleUnlock(PDO $pdo, int $offerId): void
    {
        if ($offerId <= 0 || !self::confirmed($_GET, $_POST)) { return; }
        OfferEditLockService::unlock($pdo, $offerId, \current_user_id());
        redirect(self::withoutConfirmation((string)($_SERVER['REQUEST_URI'] ?? '')));
    }

    public static function blockPage(PDO $pdo, int $offerId): never
    {
        $offer = OfferEditLockService::warningOffer($pdo, $offerId);
        echo OfferEditLockRenderer::page($offerId, $offer, (string)($_SERVER['REQUEST_URI'] ?? ''));
        exit;
    }
}
