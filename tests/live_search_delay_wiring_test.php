<?php
declare(strict_types=1);

// Nutzerauftrag 26.11.2026: Alle Livesuchen mit Serversuche verwenden die eingestellte Verzögerung
// (data-live-search-delay am <html>-Element), keine fest codierten Wartezeiten mehr. Statische Prüfung ohne Datenbank.
$root = dirname(__DIR__);
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };
$read = static fn(string $path): string => (string)file_get_contents($root.'/'.$path);
$expr = '(Number(document.documentElement.dataset.liveSearchDelay)||300)';

// Datei => Anzahl erwarteter Verwendungen
$uses = [
    'public/assets/admin/company-picker.js' => 2,
    'public/assets/admin/offer-create-livesearch.js' => 2,
    'public/assets/admin/customer-document-livesearch.js' => 1,
    'public/assets/admin/lead-mail-create.js' => 1,
    'public/assets/admin/tender-portals.js' => 1,
    'public/assets/admin/wemail-assignment.js' => 1,
    'public/assets/admin/lead-detail-workspace-v1442.js' => 3,
    'app/Views/TenderRenderer.php' => 1,
    'public/assets/admin/newsletters.js' => 1,
    'public/assets/admin/customer-list.js' => 1,
    'public/assets/admin/workspace.js' => 1,
    'public/assets/admin/route-distance.js' => 1,
    'public/assets/admin/customer-creation-validation.js' => 1,
];
foreach ($uses as $file => $count) {
    $source = $read($file);
    $check(substr_count($source, $expr) === $count, "$file verwendet die Einstellung {$count}×");
}
// Keine fest codierten Suchverzögerungen mehr
$legacy = [
    'public/assets/admin/company-picker.js' => 'setTimeout(search, 180)',
    'public/assets/admin/offer-create-livesearch.js' => ', 180)',
    'public/assets/admin/customer-document-livesearch.js' => 'setTimeout(search, 180)',
    'public/assets/admin/lead-mail-create.js' => 'setTimeout(search, 180)',
    'public/assets/admin/tender-portals.js' => '},180);',
    'public/assets/admin/wemail-assignment.js' => 'loadLeads(false); }, 200)',
    'public/assets/admin/lead-detail-workspace-v1442.js' => ',220)',
    'app/Views/TenderRenderer.php' => 'setTimeout(searchContacts,220)',
    'public/assets/admin/newsletters.js' => 'setTimeout(searchSystemRecipients,220)',
    'public/assets/admin/customer-list.js' => '}, 220);',
    'public/assets/admin/workspace.js' => '}, 220);',
    'public/assets/admin/route-distance.js' => '},260);',
    'public/assets/admin/customer-creation-validation.js' => 'search(current), 400)',
];
foreach ($legacy as $file => $needle) $check(!str_contains($read($file), $needle), "$file ohne alte feste Wartezeit");

// Layout gibt den Wert aus dem Service aus
$layout = $read('app/Admin/Layout.php');
$check(str_contains($layout, 'LiveSearchDelaySettings::delay(') && str_contains($layout, '<html lang="de" data-live-search-delay="\' . (int)$liveSearchDelay . \'">'), 'Layout setzt data-live-search-delay');

// Route, Controller, Katalog
$routes = $read('app/Http/routes.php');
foreach (['get', 'post'] as $method) {
    $check(str_contains($routes, "\$router->$method('/system/settings/live-search', [\\App\\Http\\Controller\\LiveSearchSettingsController::class, 'index'], Router::LOGIN);"), "Route $method registriert");
}
$controller = $read('app/Http/Controller/LiveSearchSettingsController.php');
$check(str_contains($controller, 'SysadminAccess::allows($pdo, $actor)') && str_contains($controller, '\csrf_check()')
    && str_contains($controller, 'isViewAsActive()') && str_contains($controller, 'isImpersonating()'), 'Controller prüft Sysadmin, CSRF und Ansichtswechsel');
$service = $read('app/Services/LiveSearchDelaySettings.php');
$check(str_contains($service, 'SysadminAccess::allows($pdo, $actor, true)') && str_contains($service, 'beginTransaction'), 'Service prüft Sysadmin in der Transaktion');
$catalog = $read('app/Admin/SettingsNavigationCatalog.php');
$check(substr_count($catalog, "'/system/settings/live-search'") === 2, 'Katalog: Eintrag und Sysadmin-Filter');
$check(str_contains($catalog, "['/system/settings/live-search','Livesuche','Wartezeit der Livesuchen für alle Mandanten festlegen.','search']"), 'Katalogeintrag in Gruppe System');

// Zuverlässige Asset-Versionen für die beiden vorher fest versionierten Dateien
$check(str_contains($read('app/Views/customers/index.php'), "customer-list.js?v='.substr((string)hash_file('sha256'"), 'customer-list.js mit Inhaltsversion');
$check(str_contains($read('app/Views/tenders/portals/index.php'), "tender-portals.js?v=<?= e(substr((string)hash_file('sha256'"), 'tender-portals.js mit Inhaltsversion');

if ($failures > 0) { fwrite(STDERR, "$failures Fehler\n"); exit(1); }
echo "live_search_delay_wiring_test: OK\n";
