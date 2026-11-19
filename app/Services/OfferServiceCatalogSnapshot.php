<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Nutzerauftrag 11.11.2026: Katalogdaten der Laufzeiten, Zusatzleistungen und Zuschläge werden beim Anlegen und
 * Speichern eines Bausteins im Angebot gespeichert (falls noch keine Kopie besteht). Gespeichert wird der
 * vollständige Leistungskatalog als unveränderte Katalogzeilen; Empfängerland, Logistikgruppe und
 * Stückgutbereich filtern weiterhin bei Anzeige und PDF wie bisher. Spätere Katalogänderungen wirken nicht mehr
 * auf das Angebot. Bausteine ohne Kopie (Bestand) lesen bis zum nächsten Speichern unverändert live.
 */
final class OfferServiceCatalogSnapshot
{
    public const KEY = 'service_catalog_snapshot';

    public static function applies(array $block): bool
    {
        return OfferServiceOptionsService::isTransitTimeBlock($block) || OfferServiceOptionsService::isAdditionalServicesBlock($block);
    }

    public static function has(array $data): bool
    {
        return self::fromData($data) !== null;
    }

    /** @return ?array{version:int,captured_at:string,services:list<array<string,mixed>>} */
    public static function fromData(array $data): ?array
    {
        $snapshot = $data[self::KEY] ?? null;
        if (!is_array($snapshot) || !is_array($snapshot['services'] ?? null) || !array_is_list($snapshot['services'])) {
            return null;
        }
        return $snapshot;
    }

    /**
     * Vollständiger Leistungskatalog (alle Typen, aktiv und inaktiv): Der Zusatzleistungs-Baustein enthält auch die
     * weiteren Laufzeiten, die Suche nach der gewählten Laufzeit berücksichtigt bisher auch inaktive Einträge.
     */
    public static function capture(array $block): ?array
    {
        if (!self::applies($block) || !OfferServiceCatalogService::tableReady()) {
            return null;
        }
        $services = array_values(array_filter(
            OfferServiceCatalogService::centralServices(false),
            static fn($service): bool => is_array($service) && (int)($service['id'] ?? 0) > 0
        ));
        return ['version' => 1, 'captured_at' => date('c'), 'services' => $services];
    }

    /** Ergänzt die Kopie nur, wenn sie fehlt; bestehende Kopien bleiben unverändert. */
    public static function withSnapshot(array $block, array $data): array
    {
        if (self::has($data) || !self::applies($block)) {
            return $data;
        }
        $snapshot = self::capture($block);
        if ($snapshot !== null) {
            $data[self::KEY] = $snapshot;
        }
        return $data;
    }

    /** Katalogzeilen aus der Angebotskopie, ohne Kopie unverändert live aus dem Zentralkatalog. */
    public static function services(array $data, bool $activeOnly = true): array
    {
        $snapshot = self::fromData($data);
        if ($snapshot === null) {
            return OfferServiceCatalogService::centralServices($activeOnly);
        }
        $services = array_values(array_filter($snapshot['services'], 'is_array'));
        return $activeOnly
            ? array_values(array_filter($services, static fn(array $service): bool => (int)($service['is_active'] ?? 1) === 1))
            : $services;
    }

    public static function byId(array $data, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        if (self::fromData($data) === null) {
            return OfferServiceCatalogService::byId($id);
        }
        foreach (self::services($data, false) as $service) {
            if ((int)($service['id'] ?? 0) === $id) {
                return $service;
            }
        }
        return null;
    }

    /** Gespeicherte Bausteindaten eines Datensatzes (data_json), unabhängig von gefilterten Lesewegen. */
    public static function dataOf(array $block): array
    {
        $data = json_decode((string)($block['data_json'] ?? ''), true);
        return is_array($data) ? $data : [];
    }
}
