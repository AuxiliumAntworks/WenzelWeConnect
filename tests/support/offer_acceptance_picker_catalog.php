<?php
declare(strict_types=1);
// Real reader SQL and policy; unrelated workflow/auth dependencies are explicit fixture doubles.
namespace App\Services {
 final class OfferBlockReadinessService {static function blocks(\PDO $p):bool{return true;}static function editor(\PDO $p):bool{return false;}}
 final class OfferValidationService {static function checklist(int $id):array{return [];}}
 final class FreightMatrixCatalogService {static function tariffReady():bool{return false;}}
 final class OfferBlockOrderingService {static function prepareInstances(array $rows):array{return $rows;}static function sortTemplates(array $rows,mixed ...$args):array{return $rows;}}
 final class OfferBlockSectorService {static function forBlocks(\PDO $p,array $rows):array{$r=[];foreach($rows as $row)$r[$row['id']]=['picker_label'=>$row['sector_name']];return $r;}}
}
namespace App\Tenancy {
 final class OfferReadMode {static function enabled():bool{return true;}}
 final class TenantOfferAccess {function __construct(\PDO $p){}function offer(int $actor,int $tenant,int $offer,string $action):array{if([$actor,$tenant,$offer,$action]!==[1,1,9,'view'])throw new \DomainException('Synthetic access denied');return [];}}
 final class TenantOfferResources {function __construct(\PDO $p){}function filter(int $tenant,string $kind,array $rows):array{return array_values(array_filter($rows,fn($r)=>$kind!=='block'||$r['id']!==106));}}
}
namespace {
 if($baseline=getenv('ACCEPTANCE_CATALOG_BASELINE')){
  require $baseline.'/app/Services/OfferShowDataService.php';
  require $baseline.'/app/Tenancy/TenantOfferBlockCatalog.php';
 }
 require dirname(__DIR__,2).'/vendor/autoload.php';
 final class PickerCatalogPdo extends \PDO {
  public array $sql=[];
  private ?string $database=null;
  function __construct(){
   $options=[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC];
   if(getenv('ACCEPTANCE_PICKER_MARIADB')!=='1'){parent::__construct('sqlite::memory:',null,null,$options);return;}
   $uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
   if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new \RuntimeException('Isolated synthetic database required.');
   parent::__construct('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',$options);
   $server=parent::query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
   if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new \RuntimeException('Unsafe database.');
   $this->database='weconnect_acceptance_picker_'.bin2hex(random_bytes(6));
   parent::exec('CREATE DATABASE `'.$this->database.'` CHARACTER SET utf8mb4');parent::exec('USE `'.$this->database.'`');
  }
  function __destruct(){if($this->database!==null){if($this->inTransaction())$this->rollBack();parent::exec('DROP DATABASE `'.$this->database.'`');}}

  function query(string $query,?int $fetchMode=null,mixed ...$args):\PDOStatement|false{$this->sql[]=$query;return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
  function prepare(string $query,array $options=[]):\PDOStatement|false{$this->sql[]=$query;return parent::prepare($query,$options);}
 }
 function acceptancePickerCatalog(string $mode,bool $sectors=true):array {
  $p=new PickerCatalogPdo();
  $p->exec('CREATE TABLE offer_items(id INT,offer_id INT,sort_order INT); CREATE TABLE offers(id INT); CREATE TABLE offer_block_instances(id INT,offer_id INT,block_id INT,is_enabled INT,sort_order INT); CREATE TABLE offer_block_categories(id INT,name TEXT); CREATE TABLE offer_block_groups(code TEXT,name TEXT); CREATE TABLE offer_blocks(id INT,category_id INT,name TEXT,code TEXT,description TEXT,block_type TEXT,group_code TEXT,default_display_number TEXT,default_title TEXT,sort_order INT,is_active INT,config_json TEXT,default_data_json TEXT,default_content TEXT,is_required INT)');
  if($sectors)$p->exec("ALTER TABLE offer_blocks ADD sector_code TEXT DEFAULT 'general'; CREATE TABLE offer_block_sectors(code TEXT,name TEXT,sort_order INT); INSERT INTO offer_block_sectors VALUES('general','Allgemein',10)");
  $p->exec("INSERT INTO offer_block_categories VALUES(1,'Kontakt'); INSERT INTO offer_block_groups VALUES('acceptance_signature','Schriftliche Angebotsannahme'); INSERT INTO offer_block_groups VALUES('warehouse','Lagerlogistik')");
  $insert=$p->prepare('INSERT INTO offer_blocks(id,category_id,name,code,description,block_type,group_code,default_display_number,default_title,sort_order,is_active,config_json,default_data_json) VALUES(?,1,?,?,?,\'text\',?,\'\',?,10,?, ?,\'{}\')');
  foreach([[102,'warehouse.logistics','Lagerleistungen','warehouse',1,'{}'],[105,'custom.acceptance_signature.annahme','Schriftliche Angebotsannahme','acceptance_signature',1,'{"editor":"acceptance_signature"}'],[106,'custom.acceptance_signature.gesperrt','Nicht freigegeben','acceptance_signature',1,'{"editor":"acceptance_signature"}'],[107,'custom.acceptance_signature.inaktiv','Inaktiv','acceptance_signature',0,'{"editor":"acceptance_signature"}']] as [$id,$code,$name,$group,$active,$config])$insert->execute([$id,$name,$code,'Synthetischer Katalog',$group,$name,$active,$config]);
  // Optional: library structure area and standard numbers as maintained in production.
  if(getenv('PICKER_FIXTURE_STRUCTURE')==='1')$p->exec("ALTER TABLE offer_blocks ADD structure_area_key TEXT; UPDATE offer_blocks SET structure_area_key='contact_acceptance' WHERE id=105; UPDATE offer_blocks SET structure_area_key='warehouse_logistics',default_display_number='3.2' WHERE id=102");
  $p->exec('CREATE TABLE offer_structure_rules(id INT,area_key TEXT,label TEXT,parent_key TEXT,sort_order INT,numbering_enabled INT,is_superblock INT,is_active INT)');
  $insert=$p->prepare('INSERT INTO offer_structure_rules VALUES(?,?,?,?,?,?,?,?)');
  foreach(App\Services\OfferStructureService::defaultRules() as $i=>$rule)$insert->execute([$i+1,$rule['area_key'],$rule['label'],$rule['parent_key']??'',$rule['sort_order'],$rule['numbering_enabled'],$rule['is_superblock'],$rule['is_active']]);
  $p->sql=[];$p->beginTransaction();
  if($mode==='tenant')$rows=(new App\Tenancy\TenantOfferBlockCatalog($p))->available(1,1,9);
  else{$result=(new App\Services\OfferShowDataService())->sections($p,9);if($result['sectionErrors'])throw new \RuntimeException(implode('; ',$result['sectionErrors']));$rows=$result['availableBlocks'];}
  $p->rollBack();
  $queries=$p->sql;
  foreach($rows as &$row)$row['requires_service_group']=!App\Services\OfferServiceGroupPolicy::isGeneral($row);unset($row);
  return ['rows'=>$rows,'queries'=>$queries,'catalog_queries'=>count(array_filter($queries,fn($sql)=>str_contains($sql,'FROM offer_blocks b JOIN')))];
 }
 if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
  echo json_encode(acceptancePickerCatalog($argv[1]??'legacy',($argv[2]??'1')==='1'),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }
}
