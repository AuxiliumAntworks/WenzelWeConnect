<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Tenancy\TenantOfferResources;
function globalCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
final class GlobalCatalogPdo extends PDO{public int $queries=0;public function prepare(string $query,array $options=[]):PDOStatement|false{$this->queries++;return parent::prepare($query,$options);}}
$p=new GlobalCatalogPdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY);INSERT INTO app_tenants VALUES(1),(2);CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT);CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INT,tenant_id INT)');
foreach(TenantOfferResources::TABLES as$table)$p->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY,title TEXT)');
$r=new TenantOfferResources($p);$rows=[];
foreach(['service','block','block_template','structure_rule','zone_model']as$kind){
 $table=TenantOfferResources::TABLES[$kind];$p->exec("INSERT INTO $table VALUES(1,'Shared'),(2,'Shared without registry'),(3,'Legacy other owner')");
 $p->exec("INSERT INTO tenant_offer_resources VALUES('$kind',1,1),('$kind',3,2),('$kind',999,1)");
 $input=[['id'=>3,'title'=>'Third'],['id'=>2,'title'=>'Second'],['id'=>1,'title'=>'First'],['id'=>999,'title'=>'Orphan']];
 foreach([1,2]as$tenant){foreach([1,2,3]as$id)globalCheck($r->permitted($tenant,$kind,$id),'Global kind still requires grant');globalCheck($r->filter($tenant,$kind,$input)===array_slice($input,0,3),'Global filtering lost order/data or admitted missing source');}
 globalCheck(!$r->permitted(999,$kind,1)&&$r->filter(999,$kind,$input)===[],'Invalid tenant accepted');
 globalCheck(!$r->permitted(1,$kind,999),'Orphan registry became a catalog entry');
 $p->exec("INSERT INTO tenant_offer_resource_grants VALUES('$kind',1,2)");$before=$r->filter(2,$kind,$input);$p->exec('DELETE FROM tenant_offer_resource_grants');globalCheck($before===$r->filter(2,$kind,$input),'Obsolete grant revocation affects global kind');
 $p->exec("DELETE FROM tenant_offer_resources WHERE resource_kind='$kind'");globalCheck($before===$r->filter(2,$kind,$input),'Removing obsolete registry hides global catalog');
}
foreach(['company','template','text_template','tariff']as$kind){
 $table=TenantOfferResources::TABLES[$kind];$p->exec("INSERT INTO $table VALUES(1,'Private'),(2,'Unassigned')");$p->exec("INSERT INTO tenant_offer_resources VALUES('$kind',1,1)");
 globalCheck($r->permitted(1,$kind,1)&&!$r->permitted(2,$kind,1)&&!$r->permitted(1,$kind,2),'Private kind became global');
 $p->exec("INSERT INTO tenant_offer_resource_grants VALUES('$kind',1,2)");globalCheck($r->permitted(2,$kind,1),'Explicit private grant lost');$p->exec('DELETE FROM tenant_offer_resource_grants');globalCheck(!$r->permitted(2,$kind,1),'Private revocation ignored');
}
try{$r->permitted(1,'unknown',1);throw new RuntimeException('Unknown kind accepted');}catch(InvalidArgumentException){}
for($i=10;$i<1111;$i++){$p->exec("INSERT INTO offer_blocks VALUES($i,'Batch')");$rows[]=['id'=>$i];}
$p->queries=0;globalCheck($r->filter(2,'block',$rows)===$rows&&$p->queries===3,'Global batch lookup is not bounded at 500 IDs');
$p->queries=0;globalCheck($r->filter(2,'block',[])===[]&&$p->queries===0,'Empty global lookup queries database');
echo "Global catalog policy: five global kinds (zone models since C14), four protected kinds, registry/grant independence, missing source/tenant rejection, private grant revocation and 1101-row batching passed.\n";
