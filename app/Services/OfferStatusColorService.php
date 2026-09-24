<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferStatusColorService
{
    public const SETTING = 'offer_status_colors_json';

    public static function defaultColor(string $status): string
    {
        return match (OfferStatusService::key($status)) {
            'downloaded' => '#2563eb',
            'accepted', 'approved' => '#82bc21',
            'sent', 'delivered', 'viewed', 'approval_pending', 'review', 'calculation', 'change_requested' => '#f59e0b',
            'rejected', 'expired', 'cancelled', 'archived' => '#6b7280',
            default => '#d1d5db',
        };
    }

    public static function color(string $status, array $colors = []): string
    {
        $value = $colors[OfferStatusService::key($status)] ?? null;
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value)
            ? strtolower($value) : self::defaultColor($status);
    }

    public static function textColor(string $background): string
    {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($background, $offset, 2)) / 255;
            $channels[] = $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        return $luminance > 0.179 ? '#000000' : '#ffffff';
    }

    public static function load(PDO $pdo): array
    {
        $colors = json_decode(OfferSettingStore::get($pdo, self::SETTING, '{}'), true);
        return is_array($colors) ? $colors : [];
    }

    public static function save(PDO $pdo, array $input): void
    {
        if (!isset($input['status_color'])) { return; }
        $colors = self::load($pdo);
        foreach ((array)($input['status_key'] ?? []) as $index => $rawKey) {
            $key = OfferStatusService::key((string)$rawKey);
            if ($key === '') { $key = OfferStatusService::key((string)($input['label'][$index] ?? '')); }
            if ($key === '' || trim((string)($input['label'][$index] ?? '')) === '') { continue; }
            $colors[$key] = self::color($key, [$key => $input['status_color'][$index] ?? null]);
        }
        OfferSettingStore::save($pdo, self::SETTING, json_encode($colors, JSON_THROW_ON_ERROR), 'json', 'Angebotsstatusfarben');
    }
}
