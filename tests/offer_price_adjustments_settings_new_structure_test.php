<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root . '/app/Http/Controller/OfferSettingsController.php');
$service = file_get_contents($root . '/app/Services/OfferPriceAdjustmentSettingsService.php');
$view = file_get_contents($root . '/app/Views/settings/price-adjustments.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(str_contains($controller, '(new OfferPriceAdjustmentSettingsService())->handle()'), 'Controller verwendet den Preiswartungs-Service nicht.');
$assert(str_contains($service, "Auth::requirePermission('offers.price_adjustments')"), 'Berechtigungsprüfung fehlt.');
$assert(str_contains($service, 'csrf_check();'), 'CSRF-Prüfung fehlt.');
$assert(str_contains($service, "lastInsertIdForTable('price_adjustment_runs')"), 'Audit-sichere ID-Ermittlung fehlt.');
$assert(!str_contains($service, '$pdo->lastInsertId()'), 'Unsichere lastInsertId-Verwendung ist noch vorhanden.');
$assert(!str_contains($service, "':created_by'=>current_user_id()"), 'Überzähliger SQL-Parameter created_by ist noch vorhanden.');
$assert(!str_contains($service, "':updated_by'=>current_user_id()"), 'Überzähliger SQL-Parameter updated_by ist noch vorhanden.');
$assert(str_contains($service, "render('settings/price-adjustments'"), 'Neue View wird nicht gerendert.');
$assert(!str_contains($service, 'Preiserhöhung vorbereiten'), 'Seiten-Markup liegt noch im Service.');
$assert(str_contains($view, 'Preiserhöhung vorbereiten'), 'Preiswartungs-Markup fehlt in der View.');
$assert(!str_contains($legacy, 'function wenzel_offer_price_adjustments_settings_dispatch'), 'Legacy-Dispatcher ist noch vorhanden.');

echo "offer price adjustments settings new structure test passed\n";
