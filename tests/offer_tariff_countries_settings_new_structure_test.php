<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/app/Http/Controller/OfferSettingsController.php');
$service = file_get_contents($root . '/app/Services/OfferTariffCountrySettingsService.php');
$view = file_get_contents($root . '/app/Views/settings/tariff-countries.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($controller, '(new OfferTariffCountrySettingsService())->handle()'), 'Controller verwendet den Tarifländer-Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('offers.tariffs')"), 'Berechtigungsprüfung fehlt.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt.');
$assert(str_contains($service, "render('settings/tariff-countries'"), 'Neue View wird nicht gerendert.');
$assert(!str_contains($service, 'Länder zentral verwalten'), 'Seiten-Markup liegt noch im Service.');
$assert(str_contains($view, 'Länder zentral verwalten'), 'Seiten-Markup fehlt in der View.');
$assert(!str_contains($legacy, 'function wenzel_offer_tariff_countries_settings_dispatch'), 'Legacy-Dispatcher ist noch vorhanden.');

echo "offer tariff countries settings new structure test passed\n";
