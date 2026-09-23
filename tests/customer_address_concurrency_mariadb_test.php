<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Services/CustomerAddressDeleteService.php';
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Unsafe runtime');
check(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Wrong local instance');
$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';$user=posix_getpwuid($uid)['name'];
function connectTest():PDO {global $dsn,$user;return new PDO($dsn,$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
$pdo=connectTest();$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
check(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Not isolated synthetic MariaDB');
if(($argv[1]??'')==='worker'){
 $database=$argv[2];check((bool)preg_match('/^weconnect_address_race_test_[a-f0-9]{12}$/D',$database),'Invalid database');
 $pdo->exec('USE `'.$database.'`');$pdo->exec('SET innodb_lock_wait_timeout=5');
 echo $pdo->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();
 try{if($argv[3]==='delete')(new App\Services\CustomerAddressDeleteService($pdo))->delete(1,10);else { $sql=match($argv[3]){'insert_mssql'=>'INSERT INTO mssql_address_number_errors(id,customer_address_id) VALUES(1,10)','insert_import'=>'INSERT INTO shippingnet_company_import_rows(id,customer_address_id) VALUES(1,10)','insert_sender'=>'INSERT INTO customer_routes(id,sender_customer_address_id) VALUES(1,10)','insert_recipient'=>'INSERT INTO customer_routes(id,recipient_customer_address_id) VALUES(1,10)','insert_pickup'=>'INSERT INTO customer_request_access_tokens(id,pickup_address_id) VALUES(1,10)','insert_delivery'=>'INSERT INTO customer_request_access_tokens(id,delivery_address_id) VALUES(1,10)',default=>'INSERT INTO offers VALUES(1,2,10)'};$pdo->exec($sql); }echo json_encode(['result'=>'ok'])."\n";}
 catch(Throwable $e){echo json_encode(['result'=>'rejected','code'=>$e instanceof PDOException?($e->errorInfo[1]??0):0,'message'=>$e->getMessage()])."\n";}
 exit;
}
function startWorker(string $database,string $mode):array {
 $process=proc_open([PHP_BINARY,__FILE__,'worker',$database,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 check(is_resource($process),'Worker failed');fclose($pipes[0]);stream_set_timeout($pipes[1],8);
 $id=(int)fgets($pipes[1]);check($id>0,'Worker connection missing');return [$process,$pipes,$id];
}
function awaitLock(PDO $db,int $connection):void {
 $q=$db->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id=?');
 $until=microtime(true)+3;do{$q->execute([$connection]);if((int)$q->fetchColumn()>0)return;usleep(20000);}while(microtime(true)<$until);
 global $worker;
 $diagnostic='';if($worker){stream_set_blocking($worker[1][1],false);$diagnostic=stream_get_contents($worker[1][1]);}
 throw new RuntimeException('Expected concurrent lock wait was not observed. Worker: '.$diagnostic.' State: '.json_encode($db->query('SELECT ID,STATE FROM information_schema.PROCESSLIST WHERE ID='.(int)$connection)->fetchAll()));
}
function finishWorker(array $worker):array {
 [$process,$pipes]=$worker;$line=fgets($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 check($exit===0&&$line!==false,'Worker failed: '.$errors);return json_decode($line,true,512,JSON_THROW_ON_ERROR);
}
$target=$argv[1]??'offers';check(in_array($target,['offers','pickup','delivery','sender','recipient','import','mssql'],true),'Invalid target');
$route=in_array($target,['sender','recipient'],true);
$table=$target==='mssql'?'mssql_address_number_errors':($target==='import'?'shippingnet_company_import_rows':($target==='offers'?'offers':($route?'customer_routes':'customer_request_access_tokens')));
$column=in_array($target,['offers','import','mssql'],true)?'customer_address_id':$target.($route?'_customer_address_id':'_address_id');
$insert=$target==='offers'?'INSERT INTO offers VALUES(1,2,10)':"INSERT INTO $table(id,$column) VALUES(1,10)";
$mode=$target==='offers'?'insert':'insert_'.$target;
$database='weconnect_address_race_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$database.'`');$worker=null;
try{
 $pdo->exec('USE `'.$database.'`');
 $pdo->exec('CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY,customer_id INT) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
 $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,customer_address_id INT UNSIGNED,FOREIGN KEY(customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
 $pdo->exec('INSERT INTO customer_addresses VALUES(10,1)');
 if($target==='mssql')require __DIR__.'/support/mssql_address_migration_cases.php';
 if($target==='import'){
  $pdo->exec('CREATE TABLE shippingnet_company_import_rows(id INT PRIMARY KEY,customer_address_id INT UNSIGNED NULL,source_json TEXT NULL) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
  $migration=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-import-address-links.sql');
  $pdo->exec("INSERT INTO shippingnet_company_import_rows VALUES(99,99999,'synthetic-history')");
  try{$pdo->exec($migration);throw new RuntimeException('Invalid import reference accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Unexpected import migration failure');}
  check($pdo->query('SELECT source_json FROM shippingnet_company_import_rows WHERE id=99')->fetchColumn()==='synthetic-history','Failed migration changed source history');
  $pdo->exec('DELETE FROM shippingnet_company_import_rows');
  $pdo->exec("INSERT INTO shippingnet_company_import_rows VALUES(99,NULL,'synthetic-history')");$pdo->exec($migration);
  check($pdo->query('SELECT source_json FROM shippingnet_company_import_rows WHERE id=99')->fetchColumn()==='synthetic-history','Migration changed history without address');
  try{$pdo->exec('UPDATE shippingnet_company_import_rows SET customer_address_id=99999 WHERE id=99');throw new RuntimeException('Invalid import update accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Wrong import update rejection');}
  $pdo->exec('DELETE FROM shippingnet_company_import_rows');
 }
 if($route){
  $pdo->exec('CREATE TABLE customer_routes(id INT PRIMARY KEY,sender_customer_address_id INT UNSIGNED NULL,recipient_customer_address_id INT UNSIGNED NULL) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
  $migration=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-route-address-links.sql');
  $pdo->exec("INSERT INTO customer_routes(id,$column) VALUES(99,99999)");
  try{$pdo->exec($migration);throw new RuntimeException('Orphan route migration accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Unexpected route migration failure');}
  $pdo->exec('DELETE FROM customer_routes');$pdo->exec($migration);
  $pdo->exec('INSERT INTO customer_routes(id) VALUES(99)');
  try{$pdo->exec("UPDATE customer_routes SET $column=99999 WHERE id=99");throw new RuntimeException('Orphan route update accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Wrong route update rejection');}
  $pdo->exec('DELETE FROM customer_routes');
 }
 if(in_array($target,['pickup','delivery'],true)){
  $pdo->exec('CREATE TABLE customer_request_access_tokens(id INT PRIMARY KEY,pickup_address_id INT UNSIGNED NULL,delivery_address_id INT UNSIGNED NULL) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
  $migration=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-access-address-links.sql');
  $pdo->exec('INSERT INTO customer_request_access_tokens VALUES(99,99999,NULL)');
  try{$pdo->exec($migration);throw new RuntimeException('Orphan migration accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Unexpected migration failure: '.$e->getMessage());}
  $pdo->exec('DELETE FROM customer_request_access_tokens');$pdo->exec($migration);
  $pdo->exec('INSERT INTO customer_request_access_tokens(id,pickup_address_id,delivery_address_id) VALUES(99,0,NULL)');
  $sentinel=$pdo->query('SELECT pickup_address_id,pickup_address_reference_id,delivery_address_reference_id FROM customer_request_access_tokens WHERE id=99')->fetch();
  check((int)$sentinel['pickup_address_id']===0&&$sentinel['pickup_address_reference_id']===null&&$sentinel['delivery_address_reference_id']===null,'Main address contract changed');
  try{$pdo->exec("UPDATE customer_request_access_tokens SET $column=99999 WHERE id=99");throw new RuntimeException('Orphan update accepted');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1452,'Wrong update rejection');}
  $pdo->exec("UPDATE customer_request_access_tokens SET $column=10 WHERE id=99");
  try{$pdo->exec('DELETE FROM customer_addresses WHERE id=10');throw new RuntimeException('Referenced address deleted directly');}catch(PDOException $e){check(($e->errorInfo[1]??0)===1451,'Wrong delete restriction');}
  $pdo->exec('DELETE FROM customer_request_access_tokens');
 }
 // Freeze optimizer statistics in the tiny fixture; the test targets row locks, not auto-recalculation.
 $pdo->query('ANALYZE TABLE customer_addresses,offers,'.$table)->fetchAll();
 // Writer wins: deletion waits, then sees the committed reference and rejects.
 $pdo->beginTransaction();$pdo->exec($insert);
 $worker=startWorker($database,'delete');awaitLock($pdo,$worker[2]);$pdo->commit();
 $result=finishWorker($worker);$worker=null;
 check($result['result']==='rejected'&&str_contains($result['message'],$target==='offers'?'Angebote':($route?'Routen':($target==='import'?'Importhistorie':($target==='mssql'?'verknüpfte Datensätze':'Kundenzugänge')))),'Deletion missed committed foreign-tenant reference');
 check((int)$pdo->query("SELECT $column FROM $table")->fetchColumn()===10,'SET NULL silently detached offer');
 $pdo->exec("DELETE FROM $table");
 // Rolled-back writer leaves no reference: the waiting deletion can succeed.
 $pdo->beginTransaction();$pdo->exec($insert);
 $worker=startWorker($database,'delete');awaitLock($pdo,$worker[2]);$pdo->rollBack();
 $result=finishWorker($worker);$worker=null;
 check($result['result']==='ok','Rolled-back reference prevented deletion');
 check((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn()===0,'Rollback case retained unused address');
 $pdo->exec('INSERT INTO customer_addresses VALUES(10,1)');
 // Deleter wins: pause the real service after it locks the parent and checks references.
 $deleting=new class($dsn,$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]) extends PDO {
  public $beforeDelete;
  public function prepare(string $query,array $options=[]):PDOStatement|false {
   if(str_starts_with($query,'DELETE FROM customer_addresses'))($this->beforeDelete)();
   return parent::prepare($query,$options);
  }
 };
 $deleting->exec('USE `'.$database.'`');
 $deleting->beforeDelete=function()use(&$worker,$database,$pdo,$mode){$worker=startWorker($database,$mode);awaitLock($pdo,$worker[2]);};
 (new App\Services\CustomerAddressDeleteService($deleting))->delete(1,10);
 $result=finishWorker($worker);$worker=null;
 check($result['result']==='rejected'&&$result['code']===1452,'Late writer created an orphan or failed for unrelated reason');
 check((int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn()===0,'Orphan offer survived');
 check((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn()===0,'Unused address not deleted');
 echo "MariaDB concurrency ($target): observed lock waits; writer-first preserves reference, delete-first rejects orphan, existing reference intact.\n";
}finally{
 if($pdo->inTransaction())$pdo->rollBack();
 if(isset($deleting)&&$deleting->inTransaction())$deleting->rollBack();
 if($worker){proc_terminate($worker[0]);foreach($worker[1] as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($worker[0]);}
 $pdo->exec('DROP DATABASE `'.$database.'`');
}
