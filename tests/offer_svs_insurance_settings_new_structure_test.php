<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/app/Http/Controller/OfferSettingsController.php');
$service = file_get_contents($root . '/app/Services/OfferSvsInsuranceSettingsService.php');
$view = file_get_contents($root . '/app/Views/settings/svs-insurance.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($controller, '(new OfferSvsInsuranceSettingsService())->handle()'), 'Controller verwendet den SVS-Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('offers.blocks')"), 'Berechtigungsprüfung fehlt im SVS-Service.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt im SVS-Service.');
$assert(str_contains($service, "render('settings/svs-insurance'"), 'SVS-Service rendert die neue View nicht.');
$assert(!str_contains($service, 'SVS-Preisstaffel'), 'Seiten-Markup liegt noch im SVS-Service.');
$assert(str_contains($view, 'SVS-Preisstaffel'), 'SVS-Markup fehlt in der View.');
$assert(!str_contains($legacy, 'function wenzel_offer_svs_insurance_settings_dispatch'), 'Legacy-SVS-Dispatcher ist noch vorhanden.');

echo "offer svs insurance settings new structure test passed\n";
