<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function structureAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$rules=App\Services\OfferStructureService::defaultRules();
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1],'parties'=>['recipient'=>['id'=>9]],
 'structure_rules'=>$rules,'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9],
 'offer_block_instances'=>[
 ['id'=>30,'offer_id'=>7,'title'=>'Fracht','block_code'=>'freight.matrix','structure_parent_id'=>20,'sort_order'=>30],
 ['id'=>20,'offer_id'=>7,'title'=>'Logistik','block_code'=>'logistics.services','sort_order'=>20],
 ['id'=>10,'offer_id'=>7,'title'=>'Deckblatt','block_code'=>'cover.customer','sort_order'=>10],
 ['id'=>40,'offer_id'=>7,'title'=>'Mehrkosten','block_code'=>'costs.additional','structure_area'=>'charges_extra','sort_order'=>40],
 ['id'=>50,'offer_id'=>7,'title'=>'Hidden','is_enabled'=>0,'sort_order'=>50]]]];
$guard=new class extends PDO {public int $calls=0;public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Unexpected live query');}
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Unexpected live query');}
 public function exec(string $query):int|false{$this->calls++;throw new LogicException('Unexpected database mutation');}};
$property=new ReflectionProperty(App\Core\Database::class,'pdo');$property->setValue(null,$guard);
$service=new App\Tenancy\TenantOfferPdfStructure();$result=$service->build($stand);
structureAssert($guard->calls===0,'Structure used live rules or schema repair');
structureAssert(array_column($result['blocks'],'id')===[10,20,30,40],'Document hierarchy/order changed');
structureAssert($result['numbers'][20]==='1'&&$result['numbers'][30]==='1.1'&&$result['numbers'][40]==='2','Numbering did not use canonical units');
structureAssert($result['freight_block_ids']===[30],'Freight render order incorrect');
$other=$stand;foreach($other['structure_rules'] as &$rule)if($rule['area_key']==='charges_extra')$rule['sort_order']=1;unset($rule);
$changed=$service->build($other);
structureAssert(array_column($changed['blocks'],'id')===[10,40,20,30],'Explicit structure rules ignored');
structureAssert($service->build($stand)===$result,'Rules leaked between stands');
$library=$stand;$library['content']['offer_block_instances'][0]['block_id']=11;unset($library['content']['offer_block_instances'][0]['block_code']);
$library['catalogs']['block'][11]=['id'=>11,'code'=>'freight.matrix','name'=>'Fracht','default_data_json'=>'{}'];
structureAssert($service->build($library)['freight_block_ids']===[30],'Captured library metadata ignored');
foreach(['missing_rules','foreign','duplicate','catalog','json','parent','revoked_area'] as $case){
 $bad=$case==='catalog'?$library:$stand;
 if($case==='missing_rules')unset($bad['structure_rules']);
 if($case==='foreign')$bad['content']['offer_block_instances'][0]['offer_id']=99;
 if($case==='duplicate')$bad['content']['offer_block_instances'][]=$bad['content']['offer_block_instances'][0];
 if($case==='catalog')unset($bad['catalogs']);
 if($case==='revoked_area')$bad['structure_rules']=array_values(array_filter($bad['structure_rules'],static fn($r)=>$r['area_key']!=='road_freight'));
 if($case==='parent')$bad['content']['offer_block_instances'][0]['structure_parent_id']=999;
 if($case==='json')$bad['content']['offer_block_instances'][0]['data_json']='broken';
 try{$service->build($bad);throw new RuntimeException('Invalid structure accepted: '.$case);}catch(DomainException){}
}
// 27.11.2026 (Wenzel-Umschaltung): Kopierte Angebote verweisen teils auf Bausteine des Quellangebots; wie der bisherige
// Weg werden unbekannte Kind-IDs ignoriert. Ein Selbstbezug bleibt unzulässig.
$copied=$stand;$copied['content']['offer_block_instances'][1]['data_json']='{"logistics_child_ids":[999]}';
structureAssert(is_array($service->build($copied)['blocks']??null),'Unknown copied child reference not ignored');
$self=$stand;$selfId=(int)$self['content']['offer_block_instances'][1]['id'];$self['content']['offer_block_instances'][1]['data_json']=json_encode(['logistics_child_ids'=>[$selfId]]);
try{$service->build($self);throw new RuntimeException('Self child reference accepted');}catch(DomainException){}
structureAssert($guard->calls===0,'Failure path used live database');
echo "Captured PDF structure: canonical hierarchy/numbering, explicit rule isolation, catalog hydration, invalid stands and zero reads/writes passed.\n";
