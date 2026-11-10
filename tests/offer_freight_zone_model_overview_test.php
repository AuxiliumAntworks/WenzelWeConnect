<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: zone model overview under "Weitere Einstellungen" on the offer freight page (sysadmin only).
function zoneOverviewCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
spl_autoload_register(static function (string $class): void { if (str_starts_with($class, 'App\\')) { $f = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($f)) require $f; } });
use App\Services\OfferFreightZoneModelOverview as Overview;

// Zone model precedence equals the matrix basis on the freight page.
zoneOverviewCheck(Overview::zoneModelId([], ['zone_model_id'=>23]) === 23, 'Tariff set zone model expected');
zoneOverviewCheck(Overview::zoneModelId(['freight_matrix_basis_zone_model_id'=>'7'], ['zone_model_id'=>23]) === 7, 'Stored block basis must win');
zoneOverviewCheck(Overview::zoneModelId(['freight_matrix_basis_zone_model_id'=>''], ['zone_model_id'=>23]) === 0, 'Explicitly cleared basis must stay empty');
zoneOverviewCheck(Overview::zoneModelId([], null) === 0, 'No matrix, no model');

// Rendered page: service with real queries, partial inside the existing accordion.
$render = static function (string $query): DOMXPath {
    $code = 'parse_str('.var_export($query, true).',$_GET);require '.var_export(__DIR__.'/support/offer_freight_texts_page.php', true).';';
    $process = proc_open([PHP_BINARY, '-r', $code], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    zoneOverviewCheck(proc_close($process) === 0 && $errors === '', $query.': '.$errors);
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    return new DOMXPath($dom);
};
$x = $render('state=filled');
zoneOverviewCheck($x->query('//*[@data-freight-zone-model]')->length === 0, 'Overview must not render without sysadmin data');

$x = $render('state=filled&zone_model=full');
$panel = $x->query('//details[@id="freight-text-settings"]//div[@class="wc-accordion__body"]//*[@data-freight-zone-model]');
zoneOverviewCheck($panel->length === 1, 'Overview must sit inside "Weitere Einstellungen"');
zoneOverviewCheck(str_contains($x->query('.//h4', $panel->item(0))->item(0)->textContent, 'AT_AT_8402_WERNDORF'), 'Zone model name missing');
zoneOverviewCheck(str_contains($panel->item(0)->textContent, 'Österreich · 8402 Werndorf'), 'Country name and sender missing');
$link = $x->query('.//a[@href="/system/settings/zone-models?edit=23"]', $panel->item(0));
zoneOverviewCheck($link->length === 1 && $link->item(0)->getAttribute('target') === '_blank' && $link->item(0)->getAttribute('rel') === 'noopener', 'Edit link (new tab) missing');
$rows = [];
foreach ($x->query('.//tbody/tr', $panel->item(0)) as $tr) { $rows[] = array_map(static fn(DOMNode $td): string => trim($td->textContent), iterator_to_array($x->query('td', $tr))); }
zoneOverviewCheck($rows === [['1','Zone 1','8000-8999'],['2','Zone 2','2000-2999, 70-79'],['3','Zone 3 ohne PLZ','Keine PLZ-Bereiche']], 'Zone rows wrong: '.json_encode($rows, JSON_UNESCAPED_UNICODE));
zoneOverviewCheck($x->query('.//td[not(@data-label)]', $panel->item(0))->length === 0, 'Mobile labels missing');
zoneOverviewCheck($x->query('//*[@name][ancestor::*[@data-freight-zone-model]]')->length === 0, 'Overview must not add form fields');

$x = $render('state=filled&zone_model=nolink');
zoneOverviewCheck($x->query('//*[@data-freight-zone-model]//a')->length === 0, 'Link must be hidden where the settings route is closed');
zoneOverviewCheck($x->query('//*[@data-freight-zone-model]//tbody/tr')->length === 3, 'Zones still visible without link');

$x = $render('state=filled&zone_model=empty');
zoneOverviewCheck(str_contains($x->query('//*[@data-freight-zone-model]')->item(0)->textContent, 'Dieses Zonenmodell enthält keine Zonen.'), 'Empty state missing');
zoneOverviewCheck(str_contains($x->query('//*[@data-freight-zone-model]')->item(0)->textContent, 'inaktiv'), 'Inactive marker missing');

$x = $render('state=no-matrix&zone_model=none');
$none = $x->query('//*[@data-freight-zone-model]')->item(0);
zoneOverviewCheck($none !== null && str_contains($none->textContent, 'kein Zonenmodell zugeordnet'), 'No-model state missing');
zoneOverviewCheck($x->query('//*[@data-freight-zone-model]//a[@href="/system/settings/zone-models"]')->length === 1, 'Overview link missing');
zoneOverviewCheck($x->query('//*[@data-freight-zone-model]//table')->length === 0, 'No table without model');

// Comparison with the matrix PLZ and copy action.
$x = $render('state=filled&zone_sync=open');
$rows = [];
foreach ($x->query('//*[@data-zone-comparison]//tbody/tr') as $tr) $rows[] = $tr->getAttribute('data-zone-status');
zoneOverviewCheck($rows === ['change','same','same','same','same','same','no_model_zone'], 'Comparison rows wrong: '.json_encode($rows));
$sync = $x->query('//form[@data-zone-plz-sync][@action="/system/offers/freight/zone-plz-sync"]');
zoneOverviewCheck($sync->length === 1 && str_contains($sync->item(0)->textContent, '(1 Zone)'), 'Sync action missing');
foreach (['offer_id','block_instance_id','tariff_set_id','revision','_csrf'] as $name) zoneOverviewCheck($x->query('//form[@data-zone-plz-sync]//input[@name="'.$name.'"]')->length === 1, 'Sync field missing: '.$name);
zoneOverviewCheck($x->query('//form//form')->length === 0, 'Nested forms');
zoneOverviewCheck(str_contains($sync->item(0)->getAttribute('onsubmit'), 'confirm('), 'Confirmation missing');
$x = $render('state=filled&zone_sync=locked');
zoneOverviewCheck($x->query('//form[@data-zone-plz-sync]')->length === 0 && str_contains($x->query('//*[@data-zone-plz-blocked]')->item(0)->textContent, 'nicht mehr offen'), 'Locked offer must show reason without action');
$x = $render('state=filled&zone_sync=tenant');
zoneOverviewCheck($x->query('//form[@data-zone-plz-sync]')->length === 0 && $x->query('//*[@data-zone-plz-blocked]')->length === 1, 'Closed route must hide action');
$x = $render('state=filled&zone_sync=same');
zoneOverviewCheck($x->query('//form[@data-zone-plz-sync]')->length === 0 && str_contains($x->query('//*[@data-freight-zone-model]')->item(0)->textContent, 'keine Übernahme nötig'), 'Identical state wrong');
$x = $render('state=filled&zone_sync=failed');
zoneOverviewCheck(str_contains($x->query('//*[@data-freight-zone-model]//*[@role="alert"]')->item(0)->textContent, 'inzwischen geändert'), 'Failure message missing');

// Controller gate: only active global sysadmins, only together with the existing "Weitere Einstellungen".
$controller = file_get_contents(__DIR__.'/../app/Http/Controller/OfferSettingsController.php');
zoneOverviewCheck(preg_match('/\$freightZoneModel = is_array\(\$freightTexts\) && !Auth::viewAsRoleId\(\) && Auth::isSysadmin\(\)/', $controller) === 1, 'Sysadmin gate missing');
$syncController = file_get_contents(__DIR__.'/../app/Http/Controller/OfferFreightZoneSyncController.php');
zoneOverviewCheck(str_contains($syncController, 'Auth::viewAsRoleId() || !Auth::isSysadmin($actor)') && str_contains($syncController, 'LegacyOfferTenantGate::requireBlock'), 'Sync controller gate missing');
$routes = file_get_contents(__DIR__.'/../app/Http/routes.php');
zoneOverviewCheck(str_contains($routes, "\$router->post('/system/offers/freight/zone-plz-sync', [OfferFreightZoneSyncController::class, 'apply'], 'offers.edit');"), 'Sync route must be POST-only and not tenant-ready');
echo "PASS freight zone model overview: precedence, real query order/labels, accordion placement, new-tab link, closed route, empty/inactive/no-model, mobile labels, sysadmin gate.\n";
