<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\{OfferWarehouseService as Warehouse,OfferWarehouseLocations as Locations,OfferWarehouseCatalogService as Catalog};
use App\Views\OfferWarehouseRenderer as Renderer;
function multiAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$_ENV['TENANT_OFFER_READS']='0';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); CREATE TABLE tenant_warehouse_catalogs(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER); CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER); CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,data_json TEXT,sort_order INTEGER,is_enabled INTEGER)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
$internal=[['name'=>'Lager A','order_email'=>'a@example.invalid','order_email_name'=>'Team A','delivery_hours'=>['mon'=>[['from'=>'07:00','to'=>'12:00']]]],['name'=>'Lager B','order_email'=>'b@example.invalid','order_email_name'=>'','delivery_hours'=>['tue'=>[]]]];
$external=[['name'=>'Lager A','address'=>'Externe Straße 5, 8010 Graz, Österreich','delivery_hours'=>['fri'=>[['from'=>'10:00','to'=>'14:00']]]],['name'=>'Extern <Lang>','address'=>'Straße & Halle 12','delivery_hours'=>null]];
$values=['locations_json'=>json_encode($internal,JSON_THROW_ON_ERROR),'external_locations_json'=>json_encode($external,JSON_THROW_ON_ERROR),'services_json'=>'[]','module_types_text'=>'storage | Lagerkosten','unit_options_text'=>'storage | flat | pauschal','storage_types_text'=>''];
$q=$pdo->prepare('INSERT INTO tenant_warehouse_catalogs VALUES(?,?,1)');$q->execute([1,json_encode($values,JSON_THROW_ON_ERROR)]);$foreign=$values;$foreign['locations_json']='[{"name":"Fremd","order_email":"foreign@example.invalid"}]';$q->execute([2,json_encode($foreign,JSON_THROW_ON_ERROR)]);
$legacy=['warehouse_location'=>'Lager A','warehouse_order_email'=>'saved-a@example.invalid','warehouse_modules'=>[['type'=>'storage','title'=>'Vertrag','unit'=>'flat','price_value'=>'99,50']]];
$post=['warehouse_locations_present'=>'1','warehouse_locations'=>['Lager A','Lager B'],'warehouse_external_locations'=>['Lager A','Extern <Lang>'],'warehouse_email_pdf'=>['Lager A'],'warehouse_email_contact'=>['Lager B']];
$saved=Warehouse::dataFromPost($post,$legacy);
multiAssert(count($saved['warehouse_locations'])===2&&count($saved['warehouse_external_locations'])===2,'Multiple choices lost');
multiAssert($saved['warehouse_locations'][0]['order_email']==='saved-a@example.invalid','Saved mail changed');
multiAssert($saved['warehouse_locations'][1]['order_email_name']==='Auftragsbuchung Lager B','Default mail name lost');
$pdo->prepare('INSERT INTO offer_block_instances VALUES(1,10,?,1,1)')->execute([json_encode(['warehouse'=>$saved],JSON_THROW_ON_ERROR)]);
$loaded=Warehouse::effectiveData(json_decode($pdo->query('SELECT data_json FROM offer_block_instances WHERE id=1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR));
multiAssert($loaded==$saved,'Saved selection changed on reload');
$partial=Warehouse::dataFromPost(['warehouse_notes'=>'Späterer Hinweis'],$saved);multiAssert($partial['warehouse_locations']===$saved['warehouse_locations']&&$partial['warehouse_external_locations']===$saved['warehouse_external_locations'],'Old/partial form erased choices');
try{Warehouse::dataFromPost(['warehouse_location'=>'Lager B'],$saved);throw new RuntimeException('Old changed selection silently erased other choices');}catch(DomainException){}
$pdo->beginTransaction();$catalog=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);$pdo->commit();
$html=Renderer::pdfHtml($loaded,$catalog);
foreach(['saved-a@example.invalid','07:00–12:00','10:00–14:00','geschlossen','Externe Straße 5','Extern &lt;Lang&gt;','Straße &amp; Halle 12','99,50'] as $text)multiAssert(str_contains($html,$text),'Missing PDF value '.$text);
multiAssert(!str_contains($html,'b@example.invalid')&&substr_count($html,'Anlieferzeiten:')===3,'PDF display switch/hours grouping incorrect');
$contacts=App\Services\OfferContactDataService::warehouseBookingContacts(10,$pdo,true,$catalog);multiAssert(array_column($contacts,'email')===['b@example.invalid'],'Contact display switch not independent');
foreach(['warehouse_locations'=>['Fremd'],'warehouse_external_locations'=>['Fremd']] as $key=>$bad){try{Warehouse::dataFromPost(array_replace($post,[$key=>$bad]),$saved);throw new RuntimeException('Foreign selection accepted');}catch(InvalidArgumentException){}}
$clear=Warehouse::dataFromPost(['warehouse_locations_present'=>1],$saved);
multiAssert($clear['warehouse_locations']===[]&&$clear['warehouse_external_locations']===[]&&$clear['warehouse_location']===''&&$clear['warehouse_order_email']==='','Clear selection resurrected old scalar');
$block=['block_code'=>'warehouse.logistics','data_json'=>json_encode(['warehouse'=>$clear],JSON_THROW_ON_ERROR),'library_default_data_json'=>json_encode(['warehouse'=>$saved],JSON_THROW_ON_ERROR)];
$effective=App\Services\OfferBlockDataService::effectiveInstanceData($block);
multiAssert($effective['warehouse']['warehouse_locations']===[]&&$effective['warehouse']['warehouse_external_locations']===[],'Template defaults resurrected removed choices');
multiAssert(!str_contains(Renderer::pdfHtml($effective,$catalog),'Auftragsmail:'),'Empty selection showed a default mail');
$pdo->exec("UPDATE tenant_warehouse_catalogs SET values_json='{}' WHERE tenant_id=1");App\Services\TenantWarehouseCatalogReader::forget($pdo);
multiAssert(Renderer::pdfHtml($saved,$catalog)===$html,'Captured output depended on live settings');
echo "PASS: two independent multi-selections, same-name categories, save/reload, both mail switches, clearing, old forms, template defaults, tenant isolation and captured PDF.\n";
