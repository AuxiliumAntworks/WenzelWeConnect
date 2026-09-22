<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_services_test.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE app_tenants(id INT,code TEXT);INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other');
 CREATE TABLE offer_service_options(id INT,title TEXT);INSERT INTO offer_service_options VALUES(7,'Zusatz & Service');
 CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT);
 CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INT,tenant_id INT);");
$db->exec(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-services.sql'));
$data['service_options'][0]['linked_service_option_id']=7;$block['data_json']=json_encode($data);
$capture=new App\Tenancy\TenantOfferPdfServiceReferences($db);
$read=static function(int $tenant)use($db,$capture,$block){$db->beginTransaction();try{return $capture->capture($tenant,['blocks'=>[$block]]);}finally{$db->rollBack();}};
$first=$read(1);
try{$read(2);throw new RuntimeException('Foreign catalog accepted');}catch(DomainException){}
$db->exec("INSERT INTO tenant_offer_resource_grants VALUES('service',7,2)");documentAssert($read(2)['items']===$first['items'],'Explicit service grant failed');
$db->exec("DELETE FROM tenant_offer_resource_grants");
try{$read(2);throw new RuntimeException('Revoked grant accepted');}catch(DomainException){}
$db->exec("UPDATE offer_service_options SET title='Changed' WHERE id=7");
documentAssert($first['items'][7]['title']==='Zusatz & Service'&&$read(1)['items'][7]['title']==='Changed','Snapshot title mutated');
$linked=$services;$linked['content']['offer_block_instances'][4]=$block;$linked['service_references']=$first;
$html=$composer->compose($linked)['body_html'];documentAssert(str_contains($html,'zzgl. Zusatz &amp; Service'),'Captured reference label missing');
foreach(['tenant','id','missing'] as $case){$bad=$linked;
 if($case==='tenant')$bad['service_references']['tenant_id']=2;
 if($case==='id')$bad['service_references']['items'][7]['id']=8;
 if($case==='missing')unset($bad['service_references']);
 try{$renderer->render($sign($bad));throw new RuntimeException('Invalid captured link accepted');}catch(DomainException){}
}
$pdf=$renderer->render($sign($linked));documentAssert($guard->calls===0,'Linked price performed live reads');
if($path=getenv('TENANT_SERVICE_REFERENCES_TEST_PDF'))file_put_contents($path,$pdf);
echo "Linked service references: Wenzel migration, grants/revocation, immutable title, provenance, escaping and zero render reads passed.\n";
