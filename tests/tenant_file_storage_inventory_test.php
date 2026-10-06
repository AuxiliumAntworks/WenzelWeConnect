<?php
declare(strict_types=1);
// Execute the real CLI against a synthetic filesystem and a strict read-only database double.
$root=sys_get_temp_dir().'/weconnect-file-inventory-'.bin2hex(random_bytes(6));
$remove=static function(string $path)use(&$remove):void{if(is_link($path)||is_file($path)){unlink($path);return;}foreach(scandir($path)?:[] as $name)if($name!=='.'&&$name!=='..')$remove($path.'/'.$name);rmdir($path);};
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
try{
    foreach(['tools','app/Core','storage/private-area','external','public/storage'] as $dir)mkdir($root.'/'.$dir,0700,true);
    copy(dirname(__DIR__).'/tools/inspect-tenant-file-storage.php',$root.'/tools/inspect-tenant-file-storage.php');
    file_put_contents($root.'/app/Core/Env.php','<?php namespace App\\Core; final class Env {public static function load(string $path):void{}}');
    file_put_contents($root.'/app/Core/Database.php', <<<'CODE'
<?php
namespace App\Core;
final class InventoryRows extends \PDOStatement {
 public function __construct(private array $rows){}
 public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
 public function fetchColumn(int $column=0):mixed{return $this->rows[0];}
}
final class InventoryPdo extends \PDO {
 private bool $readOnly=false;private bool $active=false;
 public function __construct(){}
 public function exec(string $statement):int|false{if($statement!=='SET TRANSACTION READ ONLY')throw new \RuntimeException('Unexpected SQL write');$this->readOnly=true;return 0;}
 public function beginTransaction():bool{if(!$this->readOnly)throw new \RuntimeException('Missing read-only mode');$this->active=true;return true;}
 public function rollBack():bool{$this->active=false;file_put_contents(dirname(__DIR__,2).'/rollback-proof','yes');return true;}
 public function inTransaction():bool{return $this->active;}
 public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):\PDOStatement|false{
  if(!$this->active||!$this->readOnly)throw new \RuntimeException('Read outside protected transaction');
  if($query==='SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')return new InventoryRows([
   ['TABLE_NAME'=>'tenant_files','COLUMN_NAME'=>'tenant_id','DATA_TYPE'=>'bigint'],
   ['TABLE_NAME'=>'tenant_files','COLUMN_NAME'=>'file_path','DATA_TYPE'=>'varchar'],
   ['TABLE_NAME'=>'tenant_files','COLUMN_NAME'=>'offer_id','DATA_TYPE'=>'bigint'],
   ['TABLE_NAME'=>'brand_files','COLUMN_NAME'=>'scope_id','DATA_TYPE'=>'bigint'],
   ['TABLE_NAME'=>'brand_files','COLUMN_NAME'=>'contents','DATA_TYPE'=>'longblob'],
   ['TABLE_NAME'=>'legacy_files','COLUMN_NAME'=>'logo_path','DATA_TYPE'=>'varchar'],
   ['TABLE_NAME'=>'ordinary_data','COLUMN_NAME'=>'name','DATA_TYPE'=>'varchar']]);
  return match($query){
   'SELECT `tenant_id` owner,COUNT(*) records FROM `tenant_files` GROUP BY `tenant_id`'=>new InventoryRows([['owner'=>1,'records'=>3],['owner'=>2,'records'=>4]]),
   'SELECT `scope_id` owner,COUNT(*) records FROM `brand_files` GROUP BY `scope_id`'=>new InventoryRows([['owner'=>0,'records'=>2]]),
   'SELECT COUNT(*) FROM `legacy_files`'=>new InventoryRows([5]),
   default=>throw new \RuntimeException('Unexpected query: '.$query)
  };
 }
}
final class Database{public static function pdo():\PDO{return new InventoryPdo();}}
CODE);
    file_put_contents($root.'/storage/private-area/confidential-customer-token.pdf','synthetic');
    file_put_contents($root.'/external/secret-name.txt','do not traverse');
    symlink($root.'/external',$root.'/storage/external-link');
    symlink($root.'/external/secret-name.txt',$root.'/storage/private-area/file-link');
    $lines=[];$exit=0;exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tools/inspect-tenant-file-storage.php').' 2>&1',$lines,$exit);
    $output=implode("\n",$lines);$assert($exit===0,$output);$report=json_decode($output,true,512,JSON_THROW_ON_ERROR);
    $assert($report['mode']==='read-only'&&is_file($root.'/rollback-proof'),'Read-only transaction was not rolled back.');
    $assert(count($report['database'])===3,'Only candidate file tables should be included.');
    $assert($report['database'][0]['counts']===[['owner'=>1,'records'=>3],['owner'=>2,'records'=>4]],'Tenant aggregation changed.');
    $assert($report['database'][0]['parent_columns']===['offer_id'],'Parent assignment metadata missing.');
    $assert($report['database'][1]['owner_column']==='scope_id'&&$report['database'][2]['owner_column']===null,'Scope/legacy detection changed.');
    $assert($report['directories']['storage']===['private-area'=>['files'=>1,'bytes'=>9]],'Symlinks followed or file aggregation changed.');
    foreach(['confidential-customer-token','secret-name','synthetic','do not traverse'] as $private)$assert(!str_contains($output,$private),'Inventory exposed file name/content.');
    echo "Read-only inventory: transaction, tenant/scope/legacy counts, parent metadata, symlink isolation and filename/content privacy passed.\n";
}finally{if(is_dir($root))$remove($root);}
