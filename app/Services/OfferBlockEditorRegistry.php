<?php

declare(strict_types=1);

namespace App\Services;

final class OfferBlockEditorRegistry
{
    public static function labels(): array
    {
        return [
            'free_text' => 'Freitext',
            'scale' => 'Staffel',
            'table' => 'Tabelle',
            'destination' => 'Destinationen',
            'service_options' => 'Laufzeiten / Leistungen',
            'freight_spot' => 'Frachtkosten Spot',
            'logistics_group' => 'Überbaustein Logistik-Leistungen',
            'contact_group' => 'Überbaustein Kontakt',
            'contact_placeholder' => 'Kontakt-Platzhalter',
            'warehouse_logistics' => 'Lagerlogistik',
            'intermodal_route' => 'Intermodale Zustellung',
            'sea_freight' => 'Seefracht',
        ];
    }

    public static function label(string $kind): string
    {
        return self::labels()[$kind] ?? $kind;
    }

    public static function options(): array
    {
        return array_replace(self::labels(), [
            'scale' => 'Staffel / Staffelangaben',
            'contact_placeholder' => 'Kontakt-Platzhalter / gesperrt',
        ]);
    }
}
