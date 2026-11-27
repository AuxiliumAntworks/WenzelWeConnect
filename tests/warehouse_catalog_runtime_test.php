<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use App\Core\Database;
use App\Services\SettingsReader;
use App\Services\TenantWarehouseCatalogReader;
use App\Services\OfferWarehouseCatalogService as Catalog;
use App\Services\OfferWarehouseService as Warehouse;
use App\Views\OfferWarehouseRenderer as Renderer;

function warehouseRuntimeAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
$_ENV['TENANT_OFFER_READS']='0';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER); CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); CREATE TABLE tenant_warehouse_catalogs(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER); CREATE TABLE test_blocks(id INTEGER PRIMARY KEY,data_json TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(7,'wenzel'),(12,'other'),(13,'unconfigured')");
$values = [
    'locations_json'=>'[{"name":"Testlager","order_email":"warehouse@example.invalid","order_email_name":"Testlagerteam"}]',
    'services_json'=>'["Mandantenservice"]',
    'module_types_text'=>"storage | Lagerkosten | Lagerung\nother_self | Selbstabholung | Selbstabholung\npicture | Fotodokumentation | Fotodokumentation\nlabel | Belabelung der Ware | Belabelung der Ware",
    'unit_options_text'=>"storage | per_week_per_loading_unit | je Woche je Lademittel\npicture | per_picture | je Foto\nlabel | per_label | je Etikett",
    'storage_types_text'=>'Regallager | Test-Regallager',
];
$insert=$pdo->prepare('INSERT INTO tenant_warehouse_catalogs VALUES(?,?,1)');
$insert->execute([7,json_encode($values,JSON_THROW_ON_ERROR)]);
$foreign=$values;$foreign['module_types_text']='foreign | Fremde Leistung';$foreign['unit_options_text']='foreign | flat | fremd';
$insert->execute([12,json_encode($foreign,JSON_THROW_ON_ERROR)]);
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['warehouse_logistics_module_types_text','legacy | Alter Katalog']);
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['warehouse_logistics_locations_json','[{"name":"Testlager","order_email":"warehouse@example.invalid","order_email_name":"Bestand"}]']);
warehouseRuntimeAssert(SettingsReader::offer($pdo,'warehouse_logistics_module_types_text')===$values['module_types_text'],'Runtime still reads the stale global catalog instead of saved tenant settings.');
warehouseRuntimeAssert(SettingsReader::offer($pdo,'warehouse_logistics_module_types_text','',12)===$foreign['module_types_text'],'Explicit tenant catalog leaked.');
warehouseRuntimeAssert(!isset(Catalog::moduleDefinitions()['foreign'])&&!isset(Catalog::moduleDefinitions()['legacy']),'Workspace/foreign/global catalog leaked into operational Wenzel path.');
warehouseRuntimeAssert(!TenantWarehouseCatalogReader::contains('warehouse_logistics_locations_json')&&!TenantWarehouseCatalogReader::contains('warehouse_logistics_services_json'),'Unrelated warehouse settings were redirected.');
// Grundmandant GM-3a (26.11.2026): storage types come from the tenant catalog as well.
warehouseRuntimeAssert(TenantWarehouseCatalogReader::contains('warehouse_logistics_storage_types_text'),'Storage types must come from the tenant catalog.');
$initial=['warehouse_location'=>'Testlager','warehouse_modules'=>[['type'=>'storage','title'=>'Bestehender Vertrag','unit'=>'per_week_per_loading_unit','price_value'=>'1,83','description'=>'Unverändert']]];
$form=Renderer::formHtml($initial);
foreach(['Selbstabholung','Fotodokumentation','Belabelung der Ware','warehouse@example.invalid','Bestehender Vertrag','1,83'] as $text) warehouseRuntimeAssert(str_contains($form,$text),'Editor missing: '.$text);
warehouseRuntimeAssert(str_contains($form,'data-warehouse-definitions=')&&str_contains($form,'per_picture'),'Dynamic new module options lost tenant definitions.');
$post=['warehouse_location'=>'Testlager','warehouse_module_type'=>['storage','picture','label','other_self'],'warehouse_module_title'=>['Bestehender Vertrag','','',''],'warehouse_module_unit'=>['per_week_per_loading_unit','per_picture','per_label','flat'],'warehouse_module_price_value'=>['1,83','0','2,50',''],'warehouse_module_description'=>['Unverändert','Foto','Etikett','Abholung']];
$saved=Warehouse::dataFromPost($post,$initial);
$pdo->prepare('INSERT INTO test_blocks VALUES(1,?)')->execute([json_encode(['warehouse'=>$saved],JSON_THROW_ON_ERROR)]);
$loaded=Warehouse::effectiveData(json_decode($pdo->query('SELECT data_json FROM test_blocks WHERE id=1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR));
warehouseRuntimeAssert(array_column($loaded['warehouse_modules'],'type')===['storage','picture','label','other_self'],'Save/reload replaced custom types.');
warehouseRuntimeAssert(array_column($loaded['warehouse_modules'],'price_value')===['1,83','0','2,50',''],'Save/reload changed prices.');
warehouseRuntimeAssert($loaded['warehouse_modules'][0]['title']==='Bestehender Vertrag'&&$loaded['warehouse_modules'][0]['description']==='Unverändert','Existing module data changed.');
foreach(['Fotodokumentation','Belabelung der Ware','Selbstabholung','je Foto','je Etikett','EUR 0','EUR 2,50'] as $text) warehouseRuntimeAssert(str_contains(Renderer::pdfHtml($loaded),$text),'PDF lost saved module: '.$text);
warehouseRuntimeAssert(str_contains(Renderer::formHtml($loaded),'Fotodokumentation'),'Reload editor lost custom selection.');
foreach([0,13,999] as $tenant) { try { SettingsReader::offer($pdo,'warehouse_logistics_module_types_text','',$tenant); throw new RuntimeException('Missing tenant accepted'); } catch(DomainException) {} }
$pdo->exec("UPDATE tenant_warehouse_catalogs SET values_json='invalid' WHERE tenant_id=12");TenantWarehouseCatalogReader::forget($pdo);
try { SettingsReader::offer($pdo,'warehouse_logistics_module_types_text','',12);throw new RuntimeException('Invalid tenant catalog fell back'); } catch(DomainException) {}
$legacy=new PDO('sqlite::memory:');$legacy->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');$legacy->exec("INSERT INTO offer_settings VALUES('warehouse_logistics_module_types_text','old | Compatibility',1)");
warehouseRuntimeAssert(SettingsReader::offer($legacy,'warehouse_logistics_module_types_text')==='old | Compatibility','Pre-migration compatibility broken.');
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
try { SettingsReader::offer($legacy,'warehouse_logistics_module_types_text'); throw new RuntimeException('Tenant mode accepted legacy fallback'); } catch(DomainException) {}
$_ENV['TENANT_OFFER_READS']='0';
echo "Warehouse runtime: tenant source, form/new-module catalog, save/reload, PDF, isolation and legacy compatibility passed.\n";
