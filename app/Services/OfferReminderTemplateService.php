<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferReminderTemplateService
{
    public static function sales(string $template, array $offer, array $user = [], array $sales = [], ?PDO $pdo = null, array $server = []): string {
        $text = \App\Services\OfferMailTemplateService::plain($template, $offer, $user);
        $map = [
            '{sales.name}' => (string)($sales['name'] ?? $offer['sales_name'] ?? ''),
            '{sales.email}' => (string)($sales['email'] ?? $offer['sales_email'] ?? ''),
            '{offer.sent_at}' => (string)($offer['sent_at'] ?? ''),
            '{offer.reminder_days}' => (string)($offer['sales_reminder_days'] ?? ''),
            '{offer.url}' => \App\Services\ApplicationUrlService::offer($pdo, $server, (int)($offer['id'] ?? 0)),
        ];
        return strtr($text, $map);
    }

    public static function customer(PDO $pdo, string $template, array $offer, array $user = [], array $server = []): string {
        $text = \App\Services\OfferMailTemplateService::plain($template, $offer, $user);
        $map = [
            '{offer.sent_at}' => (string)($offer['sent_at'] ?? ''),
            '{offer.reminder_days}' => (string)($offer['customer_reminder_days'] ?? ''),
            '{offer.url}' => is_callable([\App\Services\OfferPortalTokenService::class, 'url']) ? \App\Services\OfferPortalTokenService::url($pdo, (int)($offer['id'] ?? 0), $server) : \App\Services\ApplicationUrlService::offer($pdo, $server, (int)($offer['id'] ?? 0)),
        ];
        return strtr($text, $map);
    }
}
