<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Tenancy\TenantOfferUrl;
use App\Services\ApplicationUrlService;
function urlAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,entry_domain TEXT,access_enabled INTEGER); CREATE TABLE tenant_workspace_releases(tenant_id INTEGER PRIMARY KEY,is_ready INTEGER); CREATE TABLE customers(id INTEGER PRIMARY KEY,tenant_id INTEGER); CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,customer_id INTEGER,hidden_at TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel.example.test',1),(2,'globalmind.example.test',1); INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1); INSERT INTO customers VALUES(1,1),(2,2); INSERT INTO offers VALUES(11,1,1,NULL),(22,2,2,NULL),(33,NULL,1,NULL),(44,1,2,NULL)");
$pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,PRIMARY KEY(tenant_id,customer_id)); INSERT INTO customer_tenant_relations SELECT tenant_id,id FROM customers');
$_ENV['APP_ENV']='production';
urlAssert(TenantOfferUrl::internal($pdo,11)==='https://wenzel.example.test/system/offers/show?id=11&tenant=1','Wenzel URL incorrect');
urlAssert(TenantOfferUrl::internal($pdo,22)==='https://globalmind.example.test/system/offers/show?id=22&tenant=2','Wrong tenant domain');
$pdo->exec("UPDATE app_tenants SET entry_domain='new.example.test' WHERE id=2");
urlAssert(str_starts_with(TenantOfferUrl::internal($pdo,22),'https://new.example.test/'),'Domain change not applied');
foreach([0,-1,999,33,44] as $id)urlAssert(TenantOfferUrl::internal($pdo,$id)==='','Invalid/unassigned/cross-customer offer accepted');
foreach([['offers','hidden_at=\'2026-09-21\'','hidden_at=NULL'],['app_tenants','access_enabled=0','access_enabled=1'],['tenant_workspace_releases','is_ready=0','is_ready=1'],['app_tenants','entry_domain=NULL',"entry_domain='wenzel.example.test'"],['app_tenants',"entry_domain='evil.test/path'","entry_domain='wenzel.example.test'"]] as [$table,$deny,$restore]){
 $pdo->exec("UPDATE $table SET $deny");urlAssert(TenantOfferUrl::internal($pdo,11)==='','Invalid link not suppressed: '.$deny);$pdo->exec("UPDATE $table SET $restore");urlAssert(TenantOfferUrl::internal($pdo,11)!=='','Positive control failed');
}
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['APP_URL']='https://wrong.example.test';
foreach([[],['HTTP_HOST'=>'attacker.example.test','HTTP_X_FORWARDED_HOST'=>'other.example.test','HTTP_X_FORWARDED_PROTO'=>'https'],['HTTP_HOST'=>'weconnect.global-mind.at']] as $server){
 urlAssert(ApplicationUrlService::offer($pdo,$server,11)==='http://127.0.0.1:8088/system/offers/show?id=11&tenant=1','Local bridge used live/configured/forged host');
}
urlAssert(ApplicationUrlService::offer(null,[],11)==='','Missing database fell back to global URL');
urlAssert(ApplicationUrlService::offer($pdo,[],44)==='','Bridge bypassed customer tenant check');
echo "Tenant offer URLs: configured domains, domain changes, disabled/hidden/unassigned objects, foreign customers, poisoned hosts and local-only destinations passed.\n";
