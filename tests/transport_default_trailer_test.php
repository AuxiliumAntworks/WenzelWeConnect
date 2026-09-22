<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\TransportVehicleService;
use App\Views\ViewRenderer;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new OfferFoundationTestPdo();
$pdo->exec('CREATE TABLE transport_vehicles (id INTEGER PRIMARY KEY, name TEXT, vehicle_type TEXT, is_active INTEGER)');
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO transport_vehicles VALUES (1,'Megatrailer <Test>','trailer',1),(2,'Planentrailer','trailer',1),(3,'Inaktiv','trailer',0),(4,'Anhänger','anhanger',1)");
$service = new TransportVehicleService($pdo);
$assert($service->defaultTrailer() === null && $service->defaultTrailerName() === 'Standard-Planentrailer', 'Unset default must retain fallback.');
$service->saveDefaultTrailer('1');
$assert($service->defaultTrailerName() === 'Megatrailer <Test>', 'Selected default not saved/read.');
foreach ([3,4,999,-1,[], 'wrong', '1.5'] as $invalid) {
    try { $service->saveDefaultTrailer($invalid); throw new RuntimeException('Invalid default accepted'); } catch (InvalidArgumentException) {}
    $assert((int)$service->defaultTrailer()['id'] === 1, 'Invalid selection changed default.');
}
$view = new ViewRenderer();
$renderPosition = static fn(array $position): string => $view->render('offers/spot/ftl-position', ['relationIndex'=>0, 'positionIndex'=>0, 'position'=>$position, 'defaultTrailerName'=>$service->defaultTrailerName()]);
$html = $renderPosition([]);
$assert(str_contains($html, 'value="Megatrailer &lt;Test&gt;"'), 'New position did not use/escape the selected default.');
$assert(str_contains($renderPosition(['trailer'=>'Gespeicherter Trailer']), 'value="Gespeicherter Trailer"'), 'Default overwrote saved trailer.');
// Render the actual settings page: selection, active-trailer filtering and CSRF form.
if (!function_exists('page_start')) { function page_start(...$args): void {} }
if (!function_exists('page_end')) { function page_end(): void {} }
$form = ['id'=>'0','vehicle_type'=>'trailer','is_active'=>'1'];
$rows = array_map(static fn(array $row): array => $row + array_fill_keys(['length_cm','width_cm','height_cm','payload_kg','rear_width_cm','rear_height_cm','side_width_cm','side_height_cm'], '0'), $service->all());
$settingsHtml = $view->render('tools/transport-vehicles', ['form'=>$form,'rows'=>$rows,'error'=>'','unavailable'=>false,'defaultTrailerId'=>1]);
$dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$settingsHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//select[@name="default_trailer_id"]/option')->length === 3, 'Only active trailers and reset belong in default selection.');
$assert($xpath->query('//select[@name="default_trailer_id"]/option[@selected]')->item(0)->getAttribute('value') === '1', 'Settings page lost saved selection.');
$assert($xpath->query('//form[input[@name="action" and @value="save_default_trailer"]]')->length === 1, 'Independent standard settings form missing.');
$service->saveDefaultTrailer(2);
$assert($service->defaultTrailerName() === 'Planentrailer', 'Changing default used stale cached value.');
$pdo->exec("UPDATE transport_vehicles SET name='Neuer Name' WHERE id=2");
$assert($service->defaultTrailerName() === 'Neuer Name', 'Renamed catalog trailer not reflected in new defaults.');
$pdo->exec('UPDATE transport_vehicles SET is_active=0 WHERE id=2');
$assert($service->defaultTrailer() === null && $service->defaultTrailerName() === 'Standard-Planentrailer', 'Inactive default should fall back.');
$service->saveDefaultTrailer(1);
$pdo->exec("UPDATE transport_vehicles SET vehicle_type='anhanger' WHERE id=1");
$assert($service->defaultTrailer() === null, 'Changed vehicle type still selected.');
$service->saveDefaultTrailer(0);
$assert($service->defaultTrailerName() === 'Standard-Planentrailer', 'Reset default failed.');
$missing = new TransportVehicleService(new OfferFoundationTestPdo());
$assert($missing->defaultTrailerName() === 'Standard-Planentrailer', 'Missing settings table must not break offer editor.');
try { $missing->saveDefaultTrailer(0); throw new RuntimeException('Missing table silently accepted a save'); } catch (InvalidArgumentException) {}
$routes = file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
$assert(str_contains($routes, "post('/system/tools/transport-vehicles', [TransportVehicleController::class, 'index'], 'transport.manage')"), 'Default must remain behind transport.manage.');
$controller = file_get_contents(dirname(__DIR__).'/app/Http/Controller/TransportVehicleController.php');
$assert(strpos($controller, '\\csrf_check()') < strpos($controller, 'saveDefaultTrailer('), 'Default save must check CSRF.');
echo "transport default trailer test passed\n";
