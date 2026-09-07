<?php
declare(strict_types=1);

namespace App\Services;


final class FreightLoadingTypeService
{
    public static function normalize(?string $value, string $default = 'side'): string {
        $normalized = strtolower(trim((string)$value));
        return match ($normalized) {
            'define', 'please_define', 'bitte definieren', 'nicht definiert', 'zu definieren', 'noch zu definieren' => 'define',
            'side', 'seitlich', 'seitliche beladung', 'seitenbeladung' => 'side',
            'rear', 'heck', 'heckbeladung' => 'rear',
            'side_rear', 'side-rear', 'both', 'seiten- und heckbeladung', 'seiten- und heckbeladung möglich', 'seiten- und heckbeladungsmöglich', 'seiten- und heckbeladung moeglich' => 'side_rear',
            'crane', 'kran', 'kranbeladung' => 'crane',
            'other', 'sonstige', 'sonstiges' => 'other',
            default => $default,
        };
    }

    public static function label(?string $value, ?string $otherDescription = null): string {
        return match (\App\Services\FreightLoadingTypeService::normalize($value)) {
            'define' => 'nicht definiert',
            'rear' => 'Heckbeladung',
            'side_rear' => 'Seiten- und Heckbeladung möglich',
            'crane' => 'Kranbeladung',
            'other' => trim((string)$otherDescription) !== '' ? 'Sonstiges: '.trim((string)$otherDescription) : 'Sonstiges',
            default => 'seitliche Beladung',
        };
    }
}
