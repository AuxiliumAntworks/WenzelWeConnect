<?php
declare(strict_types=1);
namespace App\Tenancy;

/**
 * Shared catalogues of the base tenant ("Grundmandant", Konzept 25.11.2026, decisions G1/G2/G5 and GM1-E1..E4).
 *
 * The base tenant is the neutral level "tenant 0" (no app_tenants row). Its catalogues are shared by every tenant.
 * They are maintained with the existing global catalogue permissions (checked by the router per route) in every
 * workspace whose business area is released; the legacy owner no longer has a special position here. Pages listed
 * here are tenant-ready and show the shared-catalogue notice (GM1-E2).
 */
final class TenantBaseCatalog
{
    /** Catalogue page => business area that must be released in the workspace (GM1-E1). */
    public const PAGES = [
        // Angebote
        '/system/settings/block-groups'=>'offers', '/system/offers/block-groups'=>'offers',
        '/system/settings/services'=>'offers', '/system/offers/services'=>'offers',
        '/system/settings/service-categories'=>'offers', '/system/settings/service-parameters'=>'offers',
        '/system/offers/svs-insurance'=>'offers',
        '/system/settings/fuel-surcharges'=>'offers', '/system/offers/surcharges'=>'offers',
        '/system/settings/tariff-countries'=>'offers', '/system/offers/tariff-countries'=>'offers',
        '/system/settings/country-regions'=>'offers',
        '/system/settings/block-templates'=>'offers', '/system/offers/block-templates'=>'offers',
        '/system/settings/blocks'=>'offers', '/system/offers/blocks'=>'offers', '/system/settings/block-service-group'=>'offers',
        '/system/settings/sectors'=>'offers', '/system/settings/offer-structure'=>'offers',
        '/system/settings/package-sizes'=>'offers', '/system/settings/weight-classes'=>'offers',
        '/system/settings/freight-price-units'=>'offers', '/system/settings/bulkiness-units'=>'offers',
        '/system/settings/intermodal-terminals'=>'offers', '/system/settings/offer-statuses'=>'offers',
        // Nutzerentscheidung 26.11.2026: Katalog „Projekt- u. Sondertransporte“ wie die Bausteinpflege.
        '/system/settings/special-transport'=>'offers',
        '/system/settings/offer-rejection-reasons'=>'offers', '/system/settings/global-variables'=>'offers',
        '/system/settings/mail-footers'=>'offers',
        // Ausschreibungen
        '/system/settings/tender-categories'=>'tenders', '/system/settings/tender-statuses'=>'tenders',
        // Kundendaten. Abteilungen und Kontaktrollen (/system/settings/departments, /contact-roles) are not listed: their
        // routes share ContactSettingsController::index with the whole internal-contact administration (all POST actions),
        // so opening them would open contact writes for further tenants (Befund 25.11.2026, Rückfrage beim Nutzer).
        '/system/settings/customer-types'=>'customers',
        // Leads: opens with the released business area „Leads“.
        '/system/settings/lead-statuses'=>'leads',
    ];

    public static function area(string $path): ?string
    {
        return self::PAGES[self::normalize($path)] ?? null;
    }

    public static function isCatalog(string $path): bool
    {
        return isset(self::PAGES[self::normalize($path)]);
    }

    private static function normalize(string $path): string
    {
        $path = (string)(parse_url($path, PHP_URL_PATH) ?: '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
