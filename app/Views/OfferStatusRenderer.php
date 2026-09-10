<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferStatusService;

final class OfferStatusRenderer
{
    public static function badge(string $status, array $labels): string
    {
        $statusKey = OfferStatusService::key($status);
        if (!$labels) {
            foreach (OfferStatusService::defaults() as $row) { $labels[(string)$row[0]] = (string)$row[1]; }
        }
        $class = match ($statusKey) {
            'accepted','approved' => 'w-badge-active',
            'sent','delivered','downloaded','viewed','approval_pending','review','calculation','change_requested' => 'w-badge-locked',
            'rejected','expired','cancelled','archived' => 'w-badge-disabled',
            default => 'w-badge-inactive',
        };
        $label = OfferStatusService::label($status, $labels);
        return '<span class="uk-label '.$class.'">'.e($label !== '' ? $label : '—').'</span>';
    }

    public static function rows(array $offers, array $labels): array
    {
        foreach ($offers as &$offer) {
            $offer['status_key'] = OfferStatusService::key((string)($offer['status'] ?? 'draft'));
            $offer['status_html'] = self::badge((string)($offer['status'] ?? ''), $labels);
        }
        unset($offer);
        return $offers;
    }
}
