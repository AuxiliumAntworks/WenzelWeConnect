<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/CustomerController.php');
$service = (string)file_get_contents($root.'/app/Services/CustomerOfferAnalysisService.php');
$view = (string)file_get_contents($root.'/app/Views/customers/offer-analysis.php');
$customerView = (string)file_get_contents($root.'/app/Views/customers/show.php');
$css = (string)file_get_contents($root.'/public/assets/admin/customer-offer-analysis.css');
$migration = (string)file_get_contents($root.'/_database/migrations/302_customer_offer_analytics_permission.sql');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, $message.PHP_EOL); exit(1); }
};

$assert(str_contains($routes, "\$router->get('/admin/customers/offer-analysis', [CustomerController::class, 'offerAnalysis'], 'offers.analytics');"), 'Berechtigte Route für Angebotsauswertung fehlt.');
$assert(str_contains($controller, "Auth::requirePermission('offers.analytics')"), 'Berechtigungsprüfung im CustomerController fehlt.');
$assert(str_contains($service, "Auth::requirePermission('offers.analytics')"), 'Berechtigungsprüfung im Auswertungsservice fehlt.');
$assert(str_contains($controller, "Auth::requirePermission('customers.view')") && str_contains($service, "Auth::requirePermission('customers.view')"), 'Kundensichtrecht muss zusätzlich erforderlich sein.');
$assert(str_contains($migration, "'offers.analytics'"), 'Konfigurierbare Berechtigung fehlt in der Migration.');
$assert(str_contains($migration, "'admin', 'superadmin', 'sysadmin'"), 'Initiale Admin-Rollenzuweisung fehlt.');
$assert(str_contains($customerView, "Auth::can('offers.analytics')") && str_contains($customerView, '/admin/customers/offer-analysis?customer_id='), 'Berechtigter Einstieg im Angebots-Tab fehlt.');

foreach (['single', 'years', 'periods', 'q1', 'q2', 'q3', 'q4'] as $needle) {
    $assert(str_contains($service, "'{$needle}'"), "Auswahl {$needle} fehlt.");
}
$assert(str_contains($service, "trim((string)(\$offer['sent_at'] ?? '')) !== ''"), 'Versandzeitpunkt wird nicht als Kohortenbasis verwendet.');
$assert(str_contains($service, "'accepted'"), 'Gewonnene Angebote werden nicht ausgewertet.');
$assert(str_contains($service, "'rejected'"), 'Verlorene Angebote werden nicht ausgewertet.');
$assert(str_contains($service, "'Ohne Grundangabe'"), 'Fallback für fehlenden Ablehnungsgrund fehlt.');
$assert(str_contains($view, 'Gewonnen / verloren') && str_contains($view, 'wc-offer-analysis__pie'), 'Tortendiagramm für gewonnen/verloren fehlt.');
$assert(str_contains($css, 'conic-gradient'), 'Tortendiagramm wird nicht als Kreisdiagramm gezeichnet.');
$assert(str_contains($view, 'Angebote im Zeitraum') && str_contains($view, 'Verloren nach Grund'), 'Balkendiagramme für Zeitraum und Gründe fehlen.');
$assert(substr_count($view, 'Balkendiagramm') >= 2, 'Beide Balkendiagramm-Bereiche müssen gekennzeichnet sein.');
$assert(str_contains($view, "\$rate((int)\$dataset['won'], (int)\$dataset['decided'])"), 'Prozentwert gewonnen/verloren in der Tortenlegende fehlt.');
$assert(str_contains($view, "\$rate((int)\$dataset[\$key], (int)\$dataset['total'])"), 'Prozentwert neben den absoluten Zeitraumzahlen fehlt.');
$assert(str_contains($view, "\$rate(\$count, (int)\$dataset['lost'])"), 'Prozentwert neben den Ablehnungsgründen fehlt.');
$assert(str_contains($view, 'Entwürfe sowie lediglich angelegte oder freigegebene Angebote sind ausgeschlossen'), 'Fachliche Vergleichsbasis wird nicht erklärt.');

if (!function_exists('wenzel_offer_status_key')) {
    function wenzel_offer_status_key(string $value): string { return strtolower(trim($value)); }
}
require_once $root.'/app/Services/CustomerOfferAnalysisService.php';
$q4 = \App\Services\CustomerOfferAnalysisService::range(2025, 'q4');
$assert($q4['start'] === '2025-10-01' && $q4['end'] === '2026-01-01', 'Q4-Grenzen sind nicht jahresübergreifend korrekt.');
$assert(!\App\Services\CustomerOfferAnalysisService::isSentCohort(['status'=>'draft','sent_at'=>null]), 'Entwurf darf nicht in die Versandkohorte gelangen.');
$assert(\App\Services\CustomerOfferAnalysisService::isSentCohort(['status'=>'archived','sent_at'=>'2025-03-04 10:00:00']), 'Versendetes, später archiviertes Angebot fehlt in der Kohorte.');
$assert(\App\Services\CustomerOfferAnalysisService::cohortDate(['sent_at'=>'2025-03-04 10:00:00','accepted_at'=>'2025-05-01 09:00:00']) === '2025-03-04', 'Kohorte muss nach Versand- und nicht nach Ergebnisdatum gebildet werden.');

echo "customer offer analysis test passed\n";
