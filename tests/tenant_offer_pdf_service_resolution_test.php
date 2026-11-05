<?php
declare(strict_types=1);
// Decision C11 (2026-11-04): catalog-referenced services are resolved for the tenant PDF like the existing PDF and bound
// to the captured block state. Synthetic SQLite data only.
require __DIR__.'/../app/bootstrap.php';

use App\Tenancy\TenantOfferPdfServiceResolution;

function resolutionAssert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
function resolutionThrows(callable $fn,string $needle,string $message): void
{
    try{$fn();}catch(\Throwable $error){resolutionAssert(str_contains($error->getMessage(),$needle),$message.' ('.$error->getMessage().')');return;}
    resolutionAssert(false,$message.' (no exception)');
}

$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'second')");
$pdo->exec('CREATE TABLE offer_service_options(id INTEGER PRIMARY KEY,title TEXT)');
$pdo->exec("INSERT INTO offer_service_options VALUES(1,'Next Day'),(2,'Avisierung')");
$pdo->exec('CREATE TABLE offer_blocks(id INTEGER PRIMARY KEY,name TEXT,code TEXT,block_type TEXT,config_json TEXT,default_data_json TEXT,default_content TEXT,group_code TEXT)');
$pdo->exec('CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,block_id INTEGER,block_code TEXT,group_code TEXT,data_json TEXT,is_enabled INTEGER,sort_order INTEGER,document_sort_order INTEGER,structure_parent_id INTEGER,updated_at TEXT)');
$pdo->exec("INSERT INTO offer_block_instances VALUES
 (5,7,NULL,'surcharge.transit_time','','{\"selected_service_id\":1,\"service_options\":[{\"title\":\"\"}]}',1,10,10,NULL,'2026-11-04 08:00:00'),
 (6,7,NULL,'surcharge.additional_services','','{}',1,20,20,NULL,'2026-11-04 08:00:00'),
 (8,7,NULL,'custom.text','','{}',0,30,30,NULL,'2026-11-04 08:00:00')");

// Rule: transit time always reads the catalog; additional services until they were adopted into the offer.
resolutionAssert(TenantOfferPdfServiceResolution::referencesCatalog(['block_code'=>'surcharge.transit_time'],[]),'Transit block must resolve');
resolutionAssert(TenantOfferPdfServiceResolution::referencesCatalog(['block_code'=>'surcharge.additional_services'],[]),'Live additional services must resolve');
resolutionAssert(!TenantOfferPdfServiceResolution::referencesCatalog(['block_code'=>'surcharge.additional_services'],['service_options_source'=>'offer_snapshot']),'Adopted additional services keep their saved state');
resolutionAssert(!TenantOfferPdfServiceResolution::referencesCatalog(['block_code'=>'custom.text'],[]),'Other blocks are untouched');

// Resolution runs before the transaction (the existing catalog code may run DDL). Offer 9 has no blocks.
$resolver=new TenantOfferPdfServiceResolution($pdo);
$pdo->beginTransaction();
resolutionThrows(fn()=>$resolver->resolve(9),'before the snapshot transaction','Resolution inside the snapshot transaction must be refused');
$pdo->rollBack();
resolutionAssert($resolver->resolve(9)===['fingerprint'=>TenantOfferPdfServiceResolution::fingerprint([]),'blocks'=>[]],'Offer without blocks resolves nothing');

$rows=$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
$content=['offer_block_instances'=>$rows];
$empty=['fingerprint'=>TenantOfferPdfServiceResolution::fingerprint(array_reverse($rows))];
resolutionAssert($empty['fingerprint']===TenantOfferPdfServiceResolution::fingerprint($rows),'Fingerprint independent of row order');
$transit=[['id'=>1,'title'=>'Next Day','transit_time'=>'gemäß Vereinbarung','service_type'=>'transit_time','included'=>true,'price_value'=>'','countries'=>[]]];
$resolution=['fingerprint'=>$empty['fingerprint'],'blocks'=>[5=>$transit]];

resolutionThrows(fn()=>$resolver->bind(2,$content,$resolution),'requires snapshot transaction','Binding outside the transaction must be refused');

$pdo->beginTransaction();
$before=json_encode($content);
$bound=$resolver->bind(2,$content,$resolution);
resolutionAssert(json_encode($content)===$before,'Captured content must stay unchanged (approval/delivery hashes)');
resolutionAssert(array_keys($bound)===[5],'Only resolved blocks are bound');
$data=json_decode($bound[5],true);
resolutionAssert($data['service_options']===$transit,'Resolved transit items bound to the block');
resolutionAssert($data['service_options_source']==='offer_snapshot'&&$data['tenant_pdf_service_source']==='catalog','Resolved block marked as captured catalog state');
resolutionAssert((int)$data['selected_service_id']===1,'Existing block data kept');
$stand=['service_resolution'=>$bound];
resolutionAssert(TenantOfferPdfServiceResolution::row($stand,$rows[0])['data_json']===$bound[5],'Structure row uses the bound data');
resolutionAssert(TenantOfferPdfServiceResolution::row($stand,$rows[1])===$rows[1]&&TenantOfferPdfServiceResolution::row([],$rows[0])===$rows[0],'Other rows and stands without resolution unchanged');
resolutionThrows(fn()=>TenantOfferPdfServiceResolution::row(['service_resolution'=>[5=>['x']]],$rows[0]),'Ungültiger Leistungsstand','Invalid bound data refused');
$items=(new App\Tenancy\TenantOfferPdfServices())->items(['id'=>5,'block_code'=>'surcharge.transit_time'],$data);
resolutionAssert($items[0]['title']==='Next Day','Tenant PDF accepts the resolved transit item');

// Parallel change between resolution and snapshot: abort instead of mixing states.
$changed=$content;$changed['offer_block_instances'][1]['updated_at']='2026-11-04 08:00:01';
resolutionThrows(fn()=>$resolver->bind(2,$changed,$resolution),'während der PDF-Erstellung geändert','Changed block state must abort');
$changed=$content;$changed['offer_block_instances'][2]['data_json']='{"x":1}';
resolutionThrows(fn()=>$resolver->bind(2,$changed,$resolution),'während der PDF-Erstellung geändert','Change in a disabled block must abort, too');

// Unknown service reference: refused like any other unavailable offer resource.
$unknown=['fingerprint'=>$empty['fingerprint'],'blocks'=>[5=>[['id'=>99,'title'=>'Unbekannt']]]];
resolutionThrows(fn()=>$resolver->bind(2,$content,$unknown),'nicht freigegeben','Unknown service must be refused');
$pdo->rollBack();

echo "tenant_offer_pdf_service_resolution_test OK\n";
