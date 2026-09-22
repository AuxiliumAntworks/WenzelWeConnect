<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\SeaFreightSettingsService;
use App\Services\SeaFreightOfferService;

function checkSeaSettings(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY, code TEXT, name TEXT, config_json TEXT, default_data_json TEXT, is_active INTEGER, deleted_at TEXT, updated_by INTEGER, updated_at TEXT)');
$pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY, data_json TEXT)');
$initial = ['text_align'=>'right', 'amount'=>'42', 'sea_freight'=>SeaFreightOfferService::emptyData('2026-10-01')];
$initial['sea_freight']['relations'][0]['origin_place'] = 'Graz';
$initial['sea_freight']['custom_preserved_key'] = 'bleibt';
$json = json_encode($initial, JSON_UNESCAPED_UNICODE);
$insert = $pdo->prepare('INSERT INTO offer_blocks VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL)');
$insert->execute([1, 'sea.freight', 'Seefracht Österreich', '{}', $json, 1, null]);
$insert->execute([2, 'sea.custom', 'Andere Seefracht', '{"editor":"sea_freight"}', $json, 0, null]);
$insert->execute([3, 'free.text', 'Text', '{"editor":"text"}', '{}', 1, null]);
$insert->execute([4, 'sea.freight', 'Gelöscht', '{}', $json, 0, '2026-09-10']);
$pdo->prepare('INSERT INTO offer_block_instances VALUES (1, ?)')->execute([$json]);
$service = new SeaFreightSettingsService();
checkSeaSettings(array_column($service->blocks($pdo), 'id') === [2, 1], 'Only non-deleted sea blocks, including inactive ones, in name order');
$load = fn() => $pdo->query('SELECT * FROM offer_blocks WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$post = [
    'revision'=>$service->revision($load()),
    'sea_carrier_options_present'=>1, 'sea_incoterm_definitions_present'=>1,
    'sea_default_incoterm_legend_setting_present'=>1, 'sea_extra_definitions_present'=>1,
    'sea_carrier_options'=>[['name'=>'Österreich Carrier'], ['name'=>'österreich carrier']],
    'sea_incoterm_definitions'=>[['code'=>'fca', 'description'=>'Frei Frachtführer', 'origin_enabled'=>'1'], ['code'=>'DAP', 'description'=>'Geliefert benannter Ort', 'destination_enabled'=>'1']],
    'sea_extra_definitions'=>[['code'=>'zoll', 'title'=>'Zollgebühr', 'value'=>'45', 'mode'=>'flat', 'unit'=>'EUR']],
];
$service->save($pdo, 1, $post, 7);
$saved = json_decode($load()['default_data_json'], true);
checkSeaSettings($saved['text_align'] === 'right' && $saved['amount'] === '42', 'Unrelated defaults preserved');
checkSeaSettings($saved['sea_freight']['relations'] === $initial['sea_freight']['relations'], 'Default relations preserved');
checkSeaSettings($saved['sea_freight']['custom_preserved_key'] === 'bleibt', 'Unknown sea keys preserved');
checkSeaSettings($saved['sea_freight']['show_incoterm_legend_pdf'] === false, 'Unchecked legend saved');
checkSeaSettings($saved['sea_freight']['carrier_options'] === ['Österreich Carrier'], 'Umlauts and duplicate normalization');
checkSeaSettings($saved['sea_freight']['incoterm_definitions']['FCA']['destination_enabled'] === false, 'Origin and destination flags saved independently');
checkSeaSettings($saved['sea_freight']['extra_definitions']['zoll']['title'] === 'Zollgebühr', 'Cost roundtrip');
checkSeaSettings((int)$load()['updated_by'] === 7, 'Updated user recorded');
checkSeaSettings($pdo->query('SELECT default_data_json FROM offer_blocks WHERE id=2')->fetchColumn() === $json, 'Other library block unchanged');
checkSeaSettings($pdo->query('SELECT data_json FROM offer_block_instances WHERE id=1')->fetchColumn() === $json, 'Existing offer snapshot unchanged');
checkSeaSettings(SeaFreightOfferService::definitionsFromBlock($load())['zoll']['title'] === 'Zollgebühr', 'New snapshots read maintained library costs');
checkSeaSettings(SeaFreightOfferService::catalogsFromBlock($load())['carrier_options'] === ['Österreich Carrier'], 'New snapshots read maintained catalogs');
try { $service->save($pdo, 1, $post, 7); throw new LogicException('Stale form accepted'); }
catch (DomainException $expected) { checkSeaSettings(str_contains($expected->getMessage(), 'inzwischen'), 'Stale form rejected'); }
foreach ([3, 4, 999] as $invalidId) {
    try { $service->save($pdo, $invalidId, $post, 7); throw new LogicException('Invalid block accepted'); }
    catch (DomainException $expected) { checkSeaSettings(str_contains($expected->getMessage(), 'nicht gefunden'), 'Invalid block rejected'); }
}
$post['revision'] = $service->revision($load());
unset($post['sea_extra_definitions'], $post['sea_carrier_options'], $post['sea_incoterm_definitions']);
$service->save($pdo, 1, $post, 7);
$empty = $service->defaults($load());
foreach (['extra_definitions', 'carrier_options'] as $key) {
    checkSeaSettings($empty[$key] === [], 'Removing all rows persists an empty catalog: '.$key);
}
checkSeaSettings($empty['incoterm_definitions'] === SeaFreightOfferService::incotermDefinitions(), 'Empty incoterm list retains established default fallback');
$post['revision'] = $service->revision($load());
$post['sea_default_show_incoterm_legend_pdf'] = 1;
$service->save($pdo, 1, $post, 7);
checkSeaSettings($service->defaults($load())['show_incoterm_legend_pdf'] === true, 'Legend can be enabled again');
$post['revision'] = $service->revision($load());
unset($post['sea_extra_definitions_present']);
try { $service->save($pdo, 1, $post, 7); throw new LogicException('Partial form accepted'); }
catch (DomainException $expected) { checkSeaSettings(str_contains($expected->getMessage(), 'unvollständig'), 'Partial form rejected'); }

function page_start(...$args): void {}
function page_end(): void {}
function alert_saved(): void {}
$blocks=$service->blocks($pdo); $selectedBlock=$load(); $defaults=$service->defaults($selectedBlock); $revision=$service->revision($selectedBlock); $error='';
ob_start(); require __DIR__.'/../app/Views/settings/sea-freight.php'; $html=ob_get_clean();
foreach (['Carrier', 'Abgangs- und Zielarten', 'Separate Kosten', 'Incoterm-Legende', 'name="_csrf"', 'name="block_id"', 'name="revision"', 'Seefracht-Einstellungen speichern'] as $needle) {
    checkSeaSettings(str_contains($html, $needle), 'Settings page contains '.$needle);
}
$root=dirname(__DIR__);
$oldView=file_get_contents($root.'/app/Views/settings/blocks.php');
$oldSave=file_get_contents($root.'/app/Services/OfferBlockCatalogActionService.php');
checkSeaSettings(!str_contains($oldView, 'costSettingsHtml'), 'No catalog controls in block settings');
checkSeaSettings(!str_contains($oldSave, "\$_POST['sea_"), 'General block saving cannot replace sea settings');
$routes=file_get_contents($root.'/app/Http/routes.php');
foreach (['get', 'post'] as $method) {
    checkSeaSettings(str_contains($routes, "\$router->{$method}('/system/settings/sea-freight', [\\App\\Http\\Controller\\SeaFreightSettingsController::class, 'index'], 'offers.blocks');"), 'Explicit route access rule: '.$method);
}
$controller=file_get_contents($root.'/app/Http/Controller/SeaFreightSettingsController.php');
checkSeaSettings(strpos($controller, '\\csrf_check();') < strpos($controller, '$service->save('), 'CSRF before mutation');
echo "sea_freight_settings_test: OK\n";
