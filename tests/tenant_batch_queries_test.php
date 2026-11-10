<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void { if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
final class BatchPdo extends PDO {
    public int $prepares=0; public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false { $this->prepares++;$this->queries[]=$query;return parent::prepare($query,$options); }
}
function batchAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$pdo=new BatchPdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY);CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INTEGER,owner_tenant_id INTEGER);CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INTEGER,tenant_id INTEGER)');
$rows=[];
for($id=1;$id<=100;$id++){$pdo->exec("INSERT INTO offer_templates VALUES($id);INSERT INTO tenant_offer_resources VALUES('template',$id,1)");$rows[]=['id'=>$id,'label'=>'Row '.$id];}
$resources=new App\Tenancy\TenantOfferResources($pdo);
$pdo->prepares=0;batchAssert($resources->filter(1,'template',$rows)===$rows,'Own resources changed');batchAssert($pdo->prepares===1,'Resource N+1 returned');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('template',2,2)");
batchAssert($resources->filter(2,'template',$rows)===[$rows[1]],'Explicit grant not honored');
$pdo->exec('DELETE FROM tenant_offer_resource_grants');batchAssert($resources->filter(2,'template',$rows)===[],'Revoked grant cached');
$pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,internal_note TEXT)');
foreach($rows as $row)$pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,{$row['id']},'Private')");
$pdo->prepares=0;$relation=new App\Tenancy\TenantCustomerRelation($pdo);$own=$relation->overlayMany($rows,1);
batchAssert($pdo->prepares===1&&count($own)===100&&$own[99]['internal_note']==='Private','Relation N+1 or lost result');
$foreign=$relation->overlayMany([['id'=>1,'internal_note'=>'Legacy secret']],2);
batchAssert($foreign[0]['internal_note']===null&&!$foreign[0]['tenant_relation_exists'],'Legacy fallback exposed');
$pdo->prepares=0;batchAssert($relation->overlayMany([],1)===[]&&$resources->filter(1,'template',[])===[]&&$pdo->prepares===0,'Empty input queried DB');
$pdo->exec('CREATE TABLE freight_tariff_sets(id INTEGER PRIMARY KEY); CREATE TABLE freight_tariff_zones(id INTEGER PRIMARY KEY,tariff_set_id INTEGER); CREATE TABLE freight_tariff_price_rows(id INTEGER PRIMARY KEY,tariff_set_id INTEGER); CREATE TABLE offer_freight_tariff_lines(id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,zone_id INTEGER,price_row_id INTEGER,tariff_set_id INTEGER)');
$pdo->exec("INSERT INTO freight_tariff_sets VALUES(1);INSERT INTO freight_tariff_zones VALUES(1,1);INSERT INTO freight_tariff_price_rows VALUES(1,1);INSERT INTO tenant_offer_resources VALUES('tariff',1,1)");
for($i=0;$i<100;$i++)$pdo->exec('INSERT INTO offer_freight_tariff_lines(offer_id,zone_id,price_row_id,tariff_set_id) VALUES(10,1,1,1)');
$pdo->queries=[];$pdo->beginTransaction();$clone=new App\Tenancy\TenantOfferCloneChildren($pdo);$clone->copy(1,10,20,[],1);$pdo->commit();
batchAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=20')->fetchColumn()===100,'Clone rows lost');
$parents=array_filter($pdo->queries,static fn(string $sql):bool=>str_starts_with($sql,'SELECT id,tariff_set_id FROM freight_tariff_'));
// Tariff resources use their own query since the shared catalog tariff rule (09.11.2026); still one batch query.
$grants=array_filter($pdo->queries,static fn(string $sql):bool=>str_starts_with($sql,'SELECT r.resource_id')||str_starts_with($sql,'SELECT item.id FROM freight_tariff_sets'));
batchAssert(count($parents)===2&&count($grants)===1,'Clone reference N+1 returned');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=2 WHERE resource_kind='tariff'");
$pdo->beginTransaction();try{$clone->copy(1,10,30,[],1);throw new RuntimeException('Clone reused stale grant');}catch(DomainException){}finally{$pdo->rollBack();}
batchAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=30')->fetchColumn()===0,'Rejected clone wrote rows');
echo "100-line clone: two parent queries, one resource query, permission refresh and rollback passed.\n";
echo "Batch resource/relation lookups: 100 rows in one query each, grants/revocation, empty lists and private overlay passed.\n";
