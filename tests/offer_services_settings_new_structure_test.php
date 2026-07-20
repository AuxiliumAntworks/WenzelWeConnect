<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/app/Http/Controller/OfferSettingsController.php');
$service = file_get_contents($root . '/app/Services/OfferServicesSettingsService.php');
$view = file_get_contents($root . '/app/Views/settings/services.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($controller, "(new OfferServicesSettingsService())->handle('/admin/settings/services')"), 'Neue Leistungsroute verwendet den Service nicht.');
$assert(str_contains($controller, "(new OfferServicesSettingsService())->handle('/admin/offers/services')"), 'Kompatibilitätsroute verwendet den Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('offers.services')"), 'Berechtigungsprüfung fehlt im Service.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt im Service.');
$assert(str_contains($service, "redirect(\$servicesReturnPath.'?saved=1')"), 'Routenabhängiger Rücksprung fehlt im Service.');
$assert(str_contains($service, "render('settings/services', get_defined_vars())"), 'Service rendert die neue View nicht.');
$assert(!str_contains($service, 'w-services-shell'), 'Umfangreiches Seiten-Markup liegt noch im Service.');
$assert(str_contains($view, 'w-services-shell'), 'Leistungsseiten-Markup fehlt in der View.');
$assert(!str_contains($legacy, 'function wenzel_offer_services_settings_dispatch'), 'Legacy-Dispatcher ist noch in public/index.php vorhanden.');

echo "offer services settings new structure test passed\n";
