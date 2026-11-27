<?php

declare(strict_types=1);

namespace App\Services;

final class OfferBlockEditorRegistry
{
    public static function labels(): array
    {
        return [
            'free_text' => 'Freitext',
            'acceptance_signature' => 'Unterschriftenblock',
            'scale' => 'Staffel',
            'table' => 'Tabelle',
            'destination' => 'Destinationen',
            'service_options' => 'Laufzeiten / Leistungen',
            'freight_spot' => 'Frachtkosten Spot',
            'ftl_price_list' => 'Komplettladung-Preisliste',
            'logistics_group' => 'Überbaustein Logistik-Leistungen',
            'contact_group' => 'Überbaustein Kontakt',
            'contact_placeholder' => 'Kontakt-Platzhalter',
            'warehouse_logistics' => 'Lagerlogistik',
            'intermodal_route' => 'Komplettladung intermodal',
            'sea_freight' => 'Seefracht',
            'special_transport' => 'Projekt- u. Sondertransporte',
            'interleaf' => 'Zwischenblatt',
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

    /** Zwischenblatt: eigene PDF-Seite mit großer Überschrift ohne Nummer und Freitext. */
    public static function isInterleaf(array $block): bool {
        return (OfferBlockDataService::config($block)['editor'] ?? '') === 'interleaf';
    }

    public static function isFuelSurcharge(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
        return $code === 'surcharge.fuel';
    }

    public static function isAdditionalCosts(array $block): bool {
        return (new OfferStructureLayout([]))->area($block) === 'charges_extra';
    }

    public static function isLengthSurcharge(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
        return $code === 'surcharge.length';
    }

    // Shared PDF row spacing: data-rows-compact in offers/pdf/styles.php.
    public static function hasCompactPdfRows(array $block): bool {
        return self::isAdditionalCosts($block) || in_array(self::codeValue($block), [
            'surcharge.svs', 'custom.text.lvs_versicherung',
            'surcharge.fuel', 'surcharge.length',
            'custom.text.lade_entladebedingungen',
        ], true);
    }

    // Reuse the shared first-column PDF padding rule; other columns stay unchanged.
    public static function hasFlushLeftPdfRows(array $block): bool {
        return self::isAdditionalCosts($block) || in_array(self::codeValue($block), [
            'surcharge.fuel', 'surcharge.length', 'surcharge.svs',
            'custom.text.lade_entladebedingungen',
        ], true);
    }

    public static function isContactPlaceholder(array $block): bool {
        if (method_exists(self::class, 'isContactGroup') && self::isContactGroup($block)) { return false; }
        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? $block['library_code'] ?? '')));
        $type = strtolower(trim((string)($block['block_type'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
        $name = strtolower(trim((string)($block['name'] ?? $block['library_name'] ?? $block['title'] ?? '')));
        $config = \App\Services\OfferBlockDataService::config($block);
        $editor = strtolower(trim((string)($config['editor'] ?? '')));

        if (in_array($editor, ['contact_placeholder','placeholder_contact','system_contact','locked_contact'], true)) {
            return true;
        }
        if ($type === 'contact') {
            return true;
        }
        if (in_array($group, ['contact','contacts','company_contact','wenzel_contact','contact_persons','ansprechpartner','booking_contact','booking_contacts'], true)) {
            return true;
        }
        if (in_array($code, [
            'contact','kontakt','wenzel.contact','wenzel_contact','company.contact','company_contact',
            'wenzel.company_contact','wenzel.booking_contact_placeholder','wenzel.contact_placeholder','wenzel.contact_persons_placeholder'
        ], true)) {
            return true;
        }
        if ((str_contains($code, 'contact') || str_contains($code, 'kontakt')) && !str_contains($code, 'customer')) {
            return true;
        }
        if ((str_contains($name, 'kontakt') || str_contains($name, 'contact') || str_contains($name, 'ansprechpartner')) && (str_contains($name, 'wenzel') || str_contains($name, 'firmen') || $type === 'contact')) {
            return true;
        }
        return false;
    }

    public static function contactPlaceholderDefaultSource(array $block): string {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? $block['library_code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
        $name = strtolower(trim((string)($block['name'] ?? $block['library_name'] ?? $block['title'] ?? '')));

        // Harte fachliche Trennung:
        // Kontakt = Wenzel-Firmendaten, Ansprechpartner = alle Ansprechpartner nach Abteilungen.
        if ($code === 'wenzel.booking_contact_placeholder' || in_array($group, ['booking_contact','booking_contacts','order_booking','auftragsbuchung'], true) || str_contains($name, 'auftragsbuchung')) {
            return 'booking_contact';
        }
        if ($code === 'wenzel.contact_persons_placeholder' || in_array($group, ['contact_persons','ansprechpartner'], true) || str_contains($name, 'ansprechpartner')) {
            return 'contact_persons';
        }
        if ($code === 'wenzel.contact_placeholder' || in_array($group, ['contact','company_contact','corporate_contact','wenzel_company_contact'], true) || str_contains($name, 'kontakt')) {
            return 'company_contact';
        }
        return 'company_contact';
    }

    public static function isContactGroup(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? $block['library_code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
        $name = strtolower(trim((string)($block['name'] ?? $block['library_name'] ?? $block['title'] ?? '')));
        $config = \App\Services\OfferBlockDataService::config($block);
        $editor = strtolower(trim((string)($config['editor'] ?? '')));
        return in_array($editor, ['contact_group','contacts_group','kontakt_gesamt','ueberbaustein_kontakt'], true)
            || in_array($code, ['wenzel.contact_group','contact.group','contacts.group','kontakt.gesamt','wenzel.kontakt_gesamt'], true)
            || in_array($group, ['contact_group','contacts_group','kontakt_gesamt','gesamt_kontakt'], true)
            || (str_contains($name, 'gesamtkontakt') || str_contains($name, 'gesamt-kontakt') || str_contains($name, 'kontakt gesamt'));
    }

    public static function kind(array $block): string {
        $configuredEditor = OfferBlockDataService::config($block)['editor'] ?? '';
        if ($configuredEditor === 'acceptance_signature') {
            return 'acceptance_signature';
        }
        // Nutzerauftrag 10.11.2026: Zwischenblatt nur über den ausdrücklich gespeicherten Editortyp.
        if ($configuredEditor === 'interleaf') {
            return 'interleaf';
        }
        if (self::isContactGroup($block)) {
            return 'contact_group';
        }
        if (self::isContactPlaceholder($block)) {
            return 'contact_placeholder';
        }
        $earlyCode = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        if (in_array($earlyCode, ['warehouse.logistics','logistics.warehouse','lagerlogistik'], true)) { return 'warehouse_logistics'; }
        if (in_array($earlyCode, ['intermodal.delivery','intermodal.route','logistics.intermodal','intermodale.zustellung'], true)) { return 'intermodal_route'; }
        if (in_array($earlyCode, ['sea.freight','seafreight.offer','seefracht.angebot'], true)) { return 'sea_freight'; }
        // Nutzerauftrag 26.11.2026: Baustein „Projekt- u. Sondertransporte“.
        if ($earlyCode === \App\Services\SpecialTransportOfferService::CODE) { return 'special_transport'; }
        if (in_array($earlyCode, ['wenzel.contact_group','contact.group','contacts.group','kontakt.gesamt'], true)) {
            return 'contact_group';
        }
        if (in_array($earlyCode, ['logistics.services','logistics.bundle','logistik.leistungen'], true)) {
            return 'logistics_group';
        }
        if ($earlyCode === 'freight.ftl_price_list') { return 'ftl_price_list'; }
        if ($earlyCode === 'freight.spot' || $earlyCode === 'freight_costs.spot') {
            return 'freight_spot';
        }
        if ($earlyCode === 'surcharge.svs') {
            return 'scale';
        }
        if (self::isFuelSurcharge($block)) {
            return 'scale';
        }
        $config = \App\Services\OfferBlockDataService::config($block);
        $editor = strtolower(trim((string)($config['editor'] ?? '')));
        if (in_array($editor, ['warehouse_logistics','warehouse','lagerlogistik'], true)) { return 'warehouse_logistics'; }
        if (in_array($editor, ['intermodal_route','intermodal','intermodale_zustellung'], true)) { return 'intermodal_route'; }
        if (in_array($editor, ['sea_freight','seafreight','seefracht'], true)) { return 'sea_freight'; }
        if ($editor === \App\Services\SpecialTransportOfferService::EDITOR) { return 'special_transport'; }
        if (in_array($editor, ['destination','destinationen','destinations'], true)) {
            return 'destination';
        }
        if (in_array($editor, ['service_options','services','leistungen','laufzeiten'], true)) {
            return 'service_options';
        }
        if (in_array($editor, ['free_text','text','freitext'], true)) {
            return 'free_text';
        }
        if (in_array($editor, ['scale','staffel'], true)) {
            return 'scale';
        }
        if ($editor === 'ftl_price_list') { return 'ftl_price_list'; }
        if (in_array($editor, ['freight_spot','spot_freight','spot'], true)) {
            return 'freight_spot';
        }
        if (in_array($editor, ['logistics_group','logistics_bundle','logistik_leistungen','ueberbaustein_logistik'], true)) {
            return 'logistics_group';
        }
        if (in_array($editor, ['contact_group','contacts_group','kontakt_gesamt','ueberbaustein_kontakt'], true)) {
            return 'contact_group';
        }
        if (in_array($editor, ['table','tabelle'], true)) {
            return 'table';
        }
        $code = strtolower((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? ''));
        if (in_array($code, ['intermodal.delivery','intermodal.route','logistics.intermodal'], true) || str_contains($code, 'intermodal')) {
            return 'intermodal_route';
        }
        if ($code === 'sea.freight' || str_contains($code, 'sea.freight')) {
            return 'sea_freight';
        }
        if ($code === 'freight.spot' || str_contains($code, 'freight.spot')) {
            return 'freight_spot';
        }
        if ($code === 'logistics.services' || str_contains($code, 'logistics.bundle') || str_contains($code, 'logistik.leistungen')) {
            return 'logistics_group';
        }
        if ($code === 'wenzel.contact_group' || $code === 'contact.group' || str_contains($code, 'kontakt.gesamt')) {
            return 'contact_group';
        }
        if (str_contains($code, 'destination')) {
            return 'destination';
        }
        if (in_array($code, ['surcharge.transit_time','transit_time'], true) || str_contains($code, 'laufzeit') || str_contains($code, 'transit_time')) {
            return 'service_options';
        }
        // Zusatzleistungen verwenden seit v151 dieselbe zentrale Leistungsdatenbasis wie Laufzeiten.
        // Bestehende Datenbanken können ältere Baustein-Konfigurationen ohne config_json enthalten;
        // deshalb muss die Erkennung zusätzlich über den Baustein-Code erfolgen. Ohne diese
        // Fallback-Erkennung wird der Baustein im PDF als Freitext behandelt und die automatisch
        // erzeugten Zusatzleistungen werden nicht ausgegeben.
        if (in_array($code, ['surcharge.additional_services','additional_services'], true) || str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung')) {
            return 'service_options';
        }
        if (str_contains($code, '.scale') || str_contains($code, 'staffel')) {
            return 'scale';
        }
        if (str_contains($code, '.table') || str_contains($code, 'tabelle')) {
            return 'table';
        }
        return 'free_text';
    }

    public static function isFreightMatrix(array $block): bool {
        // v229: Die Erkennung darf nicht an einem einzigen technischen Code hängen.
        // In alten Angeboten/Bausteinen können Name, Titel, Gruppe oder Code unterschiedlich lauten.
        $detectedKind = self::kind($block);
        // Nutzerauftrag 12.11.2026: Eine Leistungsgruppe (Logistik-Leistungen) ist nie ein Frachtbaustein,
        // auch wenn ihr Titel z. B. „Frachtkosten DEU“ lautet (alle Mandanten).
        if ($detectedKind === 'acceptance_signature' || $detectedKind === 'destination' || $detectedKind === 'freight_spot' || $detectedKind === 'ftl_price_list' || $detectedKind === 'logistics_group') {
            return false;
        }

        $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
        $blockType = strtolower(trim((string)($block['block_type'] ?? '')));
        $groupCode = strtolower(trim((string)($block['group_code'] ?? $block['library_group_code'] ?? '')));
        $libName = strtolower(trim((string)($block['library_name'] ?? '')));
        $title = strtolower(trim((string)($block['title'] ?? '')));
        $haystack = $code.' '.$blockType.' '.$groupCode.' '.$libName.' '.$title;

        foreach ([
            'freight.tariff_matrix',
            'freight.table',
            'freight.costs',
            'freight_costs',
            'freight_matrix',
            'tariff_matrix',
            'frachtkosten',
            'frachtmatrix',
            'fracht matrix',
            'transportkosten'
        ] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        if (str_contains($haystack, 'freight') && (str_contains($haystack, 'tariff') || str_contains($haystack, 'matrix') || str_contains($haystack, 'cost'))) {
            return true;
        }
        if (str_contains($haystack, 'fracht') && (str_contains($haystack, 'kosten') || str_contains($haystack, 'matrix') || str_contains($haystack, 'tarif'))) {
            return true;
        }

        return false;
    }

    public static function codeValue(array $block): string {
        // Keep the instance/code fallback used by service options; library_code
        // is intentionally only considered by the classifiers that used it before.
        return strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
    }

    public static function isLogisticsGroup(array $block): bool {
        return self::kind($block) === 'logistics_group';
    }

    public static function isDestination(array $block): bool {
        return self::kind($block) === 'destination';
    }

    public static function isTransitTime(array $block): bool {
        if (self::kind($block) !== 'service_options') { return false; }
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
        $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['title'] ?? ''))));
        if ($group === 'services_additioal' || $group === 'services_additional' || str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung') || str_contains($name, 'zusatzleistung')) { return false; }
        return in_array($code, ['surcharge.transit_time','transit_time'], true)
            || $group === 'timetable'
            || str_contains($code, 'transit_time')
            || str_contains($code, 'laufzeit')
            || str_contains($name, 'laufzeit');
    }

    public static function isAdditionalServices(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
        $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['title'] ?? ''))));
        if ($group === 'services_additioal' || $group === 'services_additional') { return true; }
        if ($code === OfferServiceSections::SURCHARGE_CODE || in_array($code, ['surcharge.additional_services','additional_services'], true)) { return true; }
        if (str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung') || str_contains($name, 'zusatzleistung')) { return true; }
        return false;
    }

    public static function isFreightSpot(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
        if ($code === 'freight.spot' || $code === 'freight_costs.spot' || str_contains($code, 'freight.spot')) { return true; }
        if ($group === 'freight_spot' || str_contains($group, 'freight_spot')) { return true; }
        if (self::kind($block) === 'freight_spot') { return true; }
        return false;
    }
}
