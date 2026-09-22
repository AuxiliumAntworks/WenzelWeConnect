<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/app/Http/Controller/OfferSettingsController.php');
$service = file_get_contents($root . '/app/Services/OfferServicesSettingsService.php');
$view = file_get_contents($root . '/app/Views/settings/services.php');
$catalog = file_get_contents($root.'/app/Services/OfferServiceCatalogService.php');
$options = file_get_contents($root.'/app/Services/OfferServiceOptionsService.php');
$legacy = file_get_contents($root . '/public/index.php');
$migration = file_get_contents($root . '/_database/migrations/253_offer_service_type.sql');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($controller, "(new OfferServicesSettingsService())->handle('/system/settings/services')"), 'Neue Leistungsroute verwendet den Service nicht.');
$assert(str_contains($controller, "(new OfferServicesSettingsService())->handle('/system/offers/services')"), 'Kompatibilitätsroute verwendet den Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('offers.services')"), 'Berechtigungsprüfung fehlt im Service.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt im Service.');
$assert(str_contains($service, "redirect(\$filteredRedirect(['saved'=>1]))"), 'Routenabhängiger Rücksprung mit Filtererhalt fehlt im Service.');
$assert(str_contains($service, "render('settings/services', get_defined_vars())"), 'Service rendert die neue View nicht.');
$assert(!str_contains($service, 'w-services-shell'), 'Umfangreiches Seiten-Markup liegt noch im Service.');
$assert(str_contains($view, 'w-services-shell'), 'Leistungsseiten-Markup fehlt in der View.');
$assert(!str_contains($legacy, 'function wenzel_offer_services_settings_dispatch'), 'Legacy-Dispatcher ist noch in public/index.php vorhanden.');
$assert(str_contains($catalog, "['warehouse','Lager','Lager-, Umschlag- und Kommissionierleistungen',40]"), 'Kategorie Lager wird nicht initialisiert.');
$assert(str_contains($options, 'OfferLogisticsContextService::freightTypeForChild'), 'Frachtart-Auflösung für Logistik-Gruppen fehlt.');
$assert(str_contains($options, 'function filterServicesByType'), 'Filter für Laufzeiten und Zusatzleistungen fehlt.');
$assert(str_contains($options, "\$services = self::filterServicesByType(\$services, \$isTransitTimeContext ? 'transit_time' : 'additional_service')"), 'Bausteine filtern Leistungen nicht nach Typkategorie.');
$assert(str_contains($service, "':service_type'=>\$serviceType"), 'Typkategorie wird nicht gespeichert.');
$assert(str_contains($view, 'name="service_type"'), 'Auswahl der Typkategorie fehlt in der Leistungsverwaltung.');
$assert(is_string($migration) && str_contains($migration, "ADD COLUMN service_type"), 'Migration für die Typkategorie fehlt.');
$assert(str_contains($service, "\$_GET['freight_type']"), 'Filter für Frachtarten fehlt im Service.');
$assert(str_contains($service, "\$_GET['type_category']"), 'Filter für Typkategorien fehlt im Service.');
$assert(str_contains($service, "\$_GET['sector']"), 'Filter für Sparten fehlt im Service.');
$assert(str_contains($view, 'name="freight_type"'), 'Frachtartenfilter fehlt in der Leistungsdatenbank.');
$assert(str_contains($view, 'name="type_category"'), 'Typkategoriefilter fehlt in der Leistungsdatenbank.');
$assert(str_contains($view, 'name="sector"'), 'Spartenfilter fehlt in der Leistungsdatenbank.');

echo "offer services settings new structure test passed\n";
