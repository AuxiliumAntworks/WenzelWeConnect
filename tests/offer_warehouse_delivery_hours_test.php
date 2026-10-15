<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\OfferWarehouseDeliveryHours as Hours;
use App\Services\OfferWarehouseCatalogService as Catalog;
use App\Views\OfferWarehouseRenderer as Renderer;
function hoursAssert(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$_ENV['TENANT_OFFER_READS']='0';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); CREATE TABLE tenant_warehouse_catalogs(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER); CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');
$pdo->exec("INSERT INTO app_tenants VALUES(7,'wenzel'),(12,'other')");
$hours=['mon'=>[['from'=>'13:00','to'=>'16:30'],['from'=>'07:00','to'=>'12:00']],'tue'=>[],'wed'=>null,'thu'=>[['from'=>'08:00','to'=>'17:00']],'fri'=>[['from'=>'08:00','to'=>'12:00']]];
$location=['name'=>'Testlager <A>','order_email'=>'catalog@example.invalid','order_email_name'=>'Lager','delivery_hours'=>$hours];
$locations=json_encode([$location],JSON_THROW_ON_ERROR);
$values=['locations_json'=>$locations,'services_json'=>'[]','module_types_text'=>'storage | Lagerkosten','unit_options_text'=>'storage | flat | pauschal','storage_types_text'=>''];
$q=$pdo->prepare('INSERT INTO tenant_warehouse_catalogs VALUES(?,?,1)');$q->execute([7,json_encode($values,JSON_THROW_ON_ERROR)]);
$foreign=$values;$foreign['locations_json']=json_encode([array_replace($location,['delivery_hours'=>['mon'=>[['from'=>'23:00','to'=>'23:59']]]])],JSON_THROW_ON_ERROR);$q->execute([12,json_encode($foreign,JSON_THROW_ON_ERROR)]);
$expected="Montag: 07:00–12:00, 13:00–16:30 Uhr\nDienstag: geschlossen\nDonnerstag: 08:00–17:00 Uhr\nFreitag: 08:00–12:00 Uhr";
hoursAssert(Hours::text(' testlager <a> ')===$expected,'Selected location or tenant/time formatting incorrect');
hoursAssert(Hours::text('Missing')===''&&Hours::text('')==='','Unknown/empty selection acquired another warehouse');
$parsed=Catalog::locationRowsFromJson($locations);
hoursAssert($parsed[0]['delivery_hours']['mon'][0]['from']==='07:00','Snapshot parser lost delivery hours');
$pdo->beginTransaction();$captured=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(7,['blocks'=>[['block_code'=>'warehouse.logistics']]]);$pdo->commit();
hoursAssert(Hours::text($location['name'],$captured)===$expected,'Captured catalog lost hours');
$data=['warehouse_location'=>$location['name'],'warehouse_order_email'=>'saved@example.invalid','warehouse_notes'=>"Hinweis <script>\nzweite Zeile",'warehouse_modules'=>[]];
$html=Renderer::pdfHtml($data,$captured);
foreach(['Anlieferzeiten:','Montag:</td><td class="warehouse-delivery-windows">07:00–12:00, 13:00–16:30 Uhr','Dienstag:</td><td class="warehouse-delivery-windows">geschlossen','saved@example.invalid','Testlager &lt;A&gt;','Hinweis &lt;script&gt;'] as $text)hoursAssert(str_contains($html,$text),'Missing/unsafe PDF text: '.$text);
hoursAssert(!str_contains($html,'Mittwoch:')&&!str_contains($html,'23:59')&&!str_contains($html,'catalog@example.invalid'),'Unspecified day/foreign hours/order mail leaked');
$before=$captured;unset($before['locations'][0]['delivery_hours']);$oldHtml=Renderer::pdfHtml($data,$before);
hoursAssert(!str_contains($oldHtml,'Anlieferzeiten:'),'Old snapshot acquired live hours');
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);$row=$xp->query('//tr[td/strong[text()="Anlieferzeiten:"]]');hoursAssert($row->length===1,'Expected exactly one hours row');$row->item(0)->parentNode->removeChild($row->item(0));
$oldDom=new DOMDocument();$oldDom->loadHTML('<?xml encoding="UTF-8">'.$oldHtml,LIBXML_NOERROR|LIBXML_NOWARNING);hoursAssert($dom->saveHTML()===$oldDom->saveHTML(),'Unrelated layout/content changed');
$pdo->exec("UPDATE tenant_warehouse_catalogs SET values_json='invalid' WHERE tenant_id=7");
hoursAssert(Renderer::pdfHtml($data,$captured)===$html,'Frozen output changed after live settings mutation');
App\Services\TenantWarehouseCatalogReader::forget($pdo);
try{Hours::text($location['name']);throw new RuntimeException('Invalid live data accepted');}catch(DomainException){}
$bad=$captured;$bad['locations'][0]['delivery_hours']=['mon'=>[['from'=>'<img>','to'=>'16:00']]];
try{App\Tenancy\TenantOfferPdfWarehouseCatalog::validateResolved($bad,7);throw new RuntimeException('Invalid hours accepted');}catch(DomainException){}
try{App\Tenancy\TenantOfferPdfWarehouseCatalog::validateResolved($captured,12);throw new RuntimeException('Foreign snapshot accepted');}catch(DomainException){}
$empty=$captured;$empty['locations'][0]['delivery_hours']=App\Services\WarehouseDeliveryHours::normalize(null);hoursAssert(Renderer::pdfHtml($data,$empty)===$oldHtml,'Unspecified schedule changed old layout');
$closed=$captured;$closed['locations'][0]['delivery_hours']=array_fill_keys(array_keys(App\Services\WarehouseDeliveryHours::DAYS),[]);
hoursAssert(substr_count(Hours::text($location['name'],$closed),'geschlossen')===5,'Closed schedule omitted');
$legacy=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$legacy->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');
$legacy->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['warehouse_logistics_locations_json',$locations]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$legacy);
hoursAssert(Hours::text($location['name'])===$expected,'Legacy locations lost hours');
echo "PASS: tenant selection, captured hours, immutable historical/empty output, escaping, state distinctions and unchanged surrounding markup.\n";
