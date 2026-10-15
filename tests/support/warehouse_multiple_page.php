<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
 foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1></div><div class="wc-page-header__actions"><a class="wc-button wc-button--secondary wc-page-header__back" href="/offer">Zurück zur Übersicht</a></div></header>';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$db=getenv('WAREHOUSE_MULTI_BROWSER_DB');if(!$db||!str_starts_with($db,'/private/tmp/weconnect-warehouse-multiple-')||is_link($db))throw new RuntimeException('Synthetic DB path required');
$pdo=new PDO('sqlite:'.$db,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);$_ENV['TENANT_OFFER_READS']='0';
$pdo->exec('CREATE TABLE IF NOT EXISTS app_tenants(id INTEGER PRIMARY KEY,code TEXT);CREATE TABLE IF NOT EXISTS tenant_warehouse_catalogs(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER);CREATE TABLE IF NOT EXISTS offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);CREATE TABLE IF NOT EXISTS browser_offer(id INTEGER PRIMARY KEY,data_json TEXT)');
if(!$pdo->query('SELECT COUNT(*) FROM app_tenants')->fetchColumn()||$path==='/reset'){
 $pdo->exec("DELETE FROM app_tenants;DELETE FROM tenant_warehouse_catalogs;DELETE FROM browser_offer;DELETE FROM offer_settings;INSERT INTO app_tenants VALUES(1,'wenzel')");
 $hours=['mon'=>[['from'=>'07:00','to'=>'12:00'],['from'=>'13:00','to'=>'16:00']],'tue'=>[]];
 $locations=[['name'=>'Lager Werndorf','order_email'=>'werndorf@example.invalid','order_email_name'=>'Team Werndorf','delivery_hours'=>$hours],['name'=>'Lager St. Michael in Obersteiermark mit sehr langer Standortbezeichnung','order_email'=>'stmichael@example.invalid','order_email_name'=>'Team St. Michael','delivery_hours'=>$hours]];
 $external=[['name'=>'Externer Lagerort Nord mit sehr langer Standortbezeichnung','address'=>'Teststraße 123, Halle Nord, 1234 Musterort, Österreich','delivery_hours'=>$hours],['name'=>'Externer Lagerort Süd','address'=>'Musterstraße 8, 9876 Teststadt, Deutschland','delivery_hours'=>null]];
 $values=['locations_json'=>json_encode($locations),'external_locations_json'=>json_encode($external),'services_json'=>'[]','module_types_text'=>'storage | Lagerkosten','unit_options_text'=>'storage | flat | pauschal','storage_types_text'=>''];
 if(isset($_GET['baseline']))unset($values['external_locations_json']);
 $pdo->prepare('INSERT INTO tenant_warehouse_catalogs VALUES(1,?,1)')->execute([json_encode($values)]);
 $pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['warehouse_logistics_locations_json',$values['locations_json']]);
 $data=['warehouse_location'=>'Lager Werndorf','warehouse_order_email'=>'werndorf@example.invalid','warehouse_modules'=>[['type'=>'storage','title'=>'Lagerung','unit'=>'flat','price_value'=>'125,00']]];
 $pdo->prepare('INSERT INTO browser_offer VALUES(1,?)')->execute([json_encode($data)]);
 if($path==='/reset'){echo 'reset';return;}
}
$values=json_decode($pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=1')->fetchColumn(),true);
$data=json_decode($pdo->query('SELECT data_json FROM browser_offer WHERE id=1')->fetchColumn(),true);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  if($path==='/settings'){
   $values['locations_json']=json_encode(App\Services\WarehouseDeliveryHours::fromPayload((string)($_POST['locations_payload']??'')));
   if(array_key_exists('external_locations_payload',$_POST))$values['external_locations_json']=json_encode(App\Services\ExternalWarehouseLocations::fromJson((string)$_POST['external_locations_payload']));
   $pdo->prepare('UPDATE tenant_warehouse_catalogs SET values_json=?,revision=revision+1 WHERE tenant_id=1')->execute([json_encode($values)]);
  }else{
   $data=App\Services\OfferWarehouseService::dataFromPost($_POST,App\Services\OfferWarehouseService::effectiveData($data));
   $pdo->prepare('UPDATE browser_offer SET data_json=? WHERE id=1')->execute([json_encode($data)]);
  }
  header('Location: '.$path.'?saved=1');return;
 }catch(Throwable $e){http_response_code(422);echo e($e->getMessage());return;}
}
if($path==='/state'){header('Content-Type: application/json');echo json_encode(['offer'=>$data,'catalog'=>$values]);return;}
if($path==='/settings'){
 $tenantName='Synthetischer Mandant';$tenantId=1;$revision=1;$configured=true;$error='';$history=[];
 $locations=App\Services\WarehouseDeliveryHours::locationsFromJson($values['locations_json']);$externalLocations=App\Services\ExternalWarehouseLocations::fromJson($values['external_locations_json']??'[]');$services=[];$moduleTypesText=$values['module_types_text'];$unitOptionsText=$values['unit_options_text'];$storageTypesText='';
 require dirname(__DIR__,2).'/app/Views/settings/warehouse-logistics.php';return;
}
page_start('Baustein bearbeiten');
echo '<form method="post"><div class="uk-grid-small" uk-grid>'.App\Views\OfferWarehouseRenderer::formHtml($data).'</div><button class="uk-button w-primary uk-margin-top" type="submit">Speichern</button></form>';
page_end();
